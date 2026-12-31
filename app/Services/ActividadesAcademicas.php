<?php

namespace App\Services;

use App\Models\Actividad;
use App\Models\ActividadVersion;
use App\Models\Entrega;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\User;
use App\Notifications\AvisoAcademico;
use App\Services\Soporte\AuditoriaService;
use App\Services\Soporte\AutorizacionInstitucional;
use App\Services\Soporte\PoliticaEvaluacion;
use App\Services\Soporte\UrlMaterial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;

final class ActividadesAcademicas
{
    public const TIPOS = ['practica' => 'Práctica formativa', 'evaluable' => 'Actividad evaluable', 'final' => 'Evaluación final del módulo'];

    public function __construct(
        private AutorizacionInstitucional $acceso,
        private VigenciaAccesoService $vigencia,
        private AuditoriaService $auditoria,
        private ConstanciaService $constancias,
    ) {}

    public function contexto(User $actor, int $institucion, int $grupoId, bool $bloquear = false): array
    {
        $usuario = $bloquear ? $this->acceso->usuarioBloqueado($actor, $institucion) : $this->acceso->usuario($actor, $institucion);
        $roles = $bloquear ? $this->acceso->rolesBloqueados($usuario, $institucion) : $usuario->rolesEnInstitucion($institucion)->pluck('roles.clave');
        $permisos = $bloquear ? $this->acceso->permisosBloqueados($roles) : $usuario->permisosEnInstitucion($institucion)->pluck('clave');
        $personal = $roles->intersect(['administrador', 'coordinador'])->isNotEmpty();
        $grupo = $this->acceso->grupo($institucion, $grupoId, $bloquear);
        $docente = $roles->contains('instructor') && $grupo->instructores()->where('instructores.user_id', $actor->id)
            ->where('instructores.estado_validacion', 'validado')->wherePivot('fecha_asignacion', '<=', now())
            ->when($bloquear, fn ($consulta) => $consulta->sharedLock())->first(['instructores.id']);
        $gestiona = ($personal && $permisos->contains('cursos.gestionar')) || ($docente && $permisos->contains('actividades.gestionar'));
        $califica = ($personal || $docente) && $permisos->contains('evaluaciones.calificar');
        abort_unless($gestiona || $califica, 403);

        return compact('grupo', 'gestiona', 'califica');
    }

    public function consulta(Grupo $grupo): Builder
    {
        return Actividad::query()->deCurso($grupo->edicion->curso_id)->where('grupo_id', $grupo->id)
            ->whereIn('estado', ['borrador_academico', 'publicada', 'archivada']);
    }

    public function guardar(User $actor, int $institucion, int $grupoId, ?int $id, array $datos): void
    {
        DB::transaction(function () use ($actor, $institucion, $grupoId, $id, $datos): void {
            ['grupo' => $grupo, 'gestiona' => $gestiona] = $this->contexto($actor, $institucion, $grupoId, true);
            abort_unless($gestiona, 403);
            $modulo = $grupo->edicion->curso->modulos()->findOrFail($datos['modulo_id']);
            $actividad = $id ? $this->consulta($grupo)->lockForUpdate()->findOrFail($id) : new Actividad;
            $publicada = $actividad->estado === 'publicada';
            $actual = $publicada ? $this->versionPublicadaBloqueada($actividad) : null;
            $obligatoria = (bool) ($datos['obligatoria'] ?? false);
            if ($publicada) {
                if (! isset($datos['version_base']) || (int) $datos['version_base'] !== ($actual?->id ?? 0)) {
                    $this->rechazar('actividad', 'La versión publicada cambió. Recarga el formulario antes de publicar.');
                }
                if ((int) $actividad->modulo_id !== $modulo->id || $actividad->tipo !== $datos['tipo']
                    || ($actual?->obligatoria ?? (bool) ($actividad->configuracion_json['obligatoria'] ?? false)) !== $obligatoria) {
                    $this->rechazar('actividad', 'Las revisiones conservan el módulo, el tipo y la obligatoriedad de la actividad.');
                }
            } else {
                if (isset($datos['version_base']) || ($actividad->exists && $actividad->estado !== 'borrador_academico')) {
                    $this->rechazar('actividad', 'Solo se pueden editar borradores o publicar una revisión de una actividad vigente.');
                }
                $actividad->forceFill([
                    'grupo_id' => $grupoId, 'modulo_id' => $modulo->id,
                    'titulo' => $datos['titulo'], 'tipo' => $datos['tipo'], 'estado' => 'borrador_academico',
                ])->save();
            }
            $version = $this->guardarVersion($actividad, [
                'titulo' => $datos['titulo'], 'instrucciones' => $datos['instrucciones'], 'formato' => $datos['formato'],
                'criterios' => $datos['criterios'] ?? null, 'obligatoria' => $obligatoria,
                'puntaje_maximo' => $actual?->puntaje_maximo ?? $actividad->puntaje_maximo ?? 100,
                'ponderacion' => $actual?->ponderacion ?? $actividad->ponderacion ?? 0,
                'intentos_maximos' => $datos['tipo'] === 'practica' ? 65535 : ($datos['intentos'] ?? 3),
                'plazo_dias' => $datos['plazo_dias'] ?? null,
                'minutos' => (int) ($datos['minutos'] ?? 30),
            ], $datos['preguntas'] ?? []);
            if ($publicada) {
                $this->publicar($actor, $institucion, $grupo, $actividad, $version, $actual?->id);
            } else {
                $this->auditoria->registrar($actor, $institucion, 'actividades.guardar', $actividad, ['grupo_id' => $grupoId]);
            }
        }, 3);
    }

    private function guardarVersion(Actividad $actividad, array $campos, array $preguntas): ActividadVersion
    {
        $version = $actividad->versionBorrador()->lockForUpdate()->first() ?? $actividad->versiones()->make();
        $version->forceFill($campos)->save();
        $anteriores = DB::table('actividad_preguntas')->where('version_id', $version->id);
        DB::table('actividad_opciones')->whereIn('pregunta_id', (clone $anteriores)->select('id'))->delete();
        $anteriores->delete();
        foreach ($preguntas as $indice => $pregunta) {
            $id = DB::table('actividad_preguntas')->insertGetId([
                'version_id' => $version->id, 'posicion' => $indice + 1, 'enunciado' => $pregunta['enunciado'],
            ]);
            DB::table('actividad_opciones')->insert(array_map(fn ($letra, $posicion) => [
                'pregunta_id' => $id, 'posicion' => $posicion, 'texto' => $pregunta[$letra],
                'correcta' => (int) $pregunta['correcta'] === $posicion,
            ], ['a', 'b', 'c'], [1, 2, 3]));
        }

        return $version;
    }

    private function versionDesdeConfiguracion(Actividad $actividad): ActividadVersion
    {
        $configuracion = validator($actividad->configuracion_json ?? [], [
            'instrucciones' => ['required', 'string', 'max:10000'],
            'formato' => ['required', 'in:texto,enlace,archivo,cuestionario'], 'criterios' => ['nullable', 'string', 'max:4000'],
            'obligatoria' => ['sometimes', 'boolean'], 'minutos' => ['sometimes', 'integer', 'between:1,180'],
        ])->validate();
        $preguntas = $configuracion['formato'] === 'cuestionario'
            ? $this->validarPreguntas($actividad->configuracion_json['preguntas'] ?? []) : [];

        return $this->guardarVersion($actividad, $configuracion + [
            'obligatoria' => false, 'minutos' => 30,
        ] + $actividad->only(['titulo', 'puntaje_maximo', 'ponderacion', 'intentos_maximos', 'plazo_dias']), $preguntas);
    }

    public function validarPreguntas(mixed $preguntas): array
    {
        return validator(['preguntas' => $preguntas], [
            'preguntas' => ['required', 'array', 'list', 'min:1', 'max:10'],
            'preguntas.*' => ['array:enunciado,a,b,c,correcta'],
            'preguntas.*.enunciado' => ['required', 'string', 'max:500'],
            'preguntas.*.a' => ['required', 'string', 'max:250'], 'preguntas.*.b' => ['required', 'string', 'max:250'],
            'preguntas.*.c' => ['required', 'string', 'max:250'], 'preguntas.*.correcta' => ['required', 'integer', 'between:1,3'],
        ])->validate()['preguntas'];
    }

    private function versionPublicadaBloqueada(Actividad $actividad): ?ActividadVersion
    {
        return $actividad->versiones()->whereNotNull('publicada_at')->latest('id')->sharedLock()->first();
    }

    private function publicar(User $actor, int $institucion, Grupo $grupo, Actividad $actividad, ActividadVersion $version, ?int $anterior = null): void
    {
        if ((float) $version->puntaje_maximo !== 100.0) {
            $this->rechazar('actividad', 'Las actividades se califican de 0 a 100 puntos.');
        }
        $version->forceFill(['publicada_at' => now()])->save();
        $actividad->forceFill(['estado' => 'publicada'])->save();
        $this->auditoria->registrar($actor, $institucion, 'actividades.publicar', $actividad, [
            'grupo_id' => $grupo->id, 'version_id' => $version->id, 'version_anterior_id' => $anterior,
        ]);
        AvisoAcademico::avisarGrupo($grupo, 'Se publicó una actividad de tu grupo.');
    }

    public function cambiarEstado(User $actor, int $institucion, int $grupoId, int $id, string $accion): void
    {
        DB::transaction(function () use ($actor, $institucion, $grupoId, $id, $accion): void {
            ['grupo' => $grupo, 'gestiona' => $gestiona] = $this->contexto($actor, $institucion, $grupoId, true);
            abort_unless($gestiona, 403);
            $actividad = $this->consulta($grupo)->lockForUpdate()->findOrFail($id);
            $publicar = $accion === 'publicar';
            if ($actividad->estado !== ($publicar ? 'borrador_academico' : 'publicada')) {
                $this->rechazar('actividad', 'La actividad ya cambió de estado.');
            }
            if ($publicar && $actividad->tipo === 'final'
                && $this->consulta($grupo)->where('modulo_id', $actividad->modulo_id)
                    ->where('tipo', 'final')->where('estado', 'publicada')->lockForUpdate()->first(['id'])) {
                $this->rechazar('actividad', 'Este módulo ya tiene una evaluación final publicada.');
            }
            if ($publicar) {
                $version = $actividad->versionBorrador()->lockForUpdate()->first() ?? $this->versionDesdeConfiguracion($actividad);
                if ($actividad->tipo !== 'final' && $version->obligatoria && $this->constancias->publicacionRetiraAcreditacion($grupo, $actividad)) {
                    $this->rechazar('actividad', 'Publicar esta actividad como obligatoria retiraría una acreditación del módulo en este grupo.');
                }
                $this->publicar($actor, $institucion, $grupo, $actividad, $version);

                return;
            }
            if (($actividad->tipo === 'final' || $actividad->esObligatoria())
                && $grupo->inscripciones()->exists()) {
                $this->rechazar('actividad', 'Los criterios de acreditación de un grupo con inscripciones se conservan.');
            }
            $actividad->estado = 'archivada';
            $actividad->save();
            $this->auditoria->registrar($actor, $institucion, 'actividades.'.$accion, $actividad, ['grupo_id' => $grupoId]);
        }, 3);
    }

    public function inscripcionPropia(User $actor, int $id): Inscripcion
    {
        $inscripcion = Inscripcion::query()->whereHas('participante', fn ($perfil) => $perfil->where('user_id', $actor->id))
            ->with('grupo.edicion.curso')->findOrFail($id);
        $institucion = $inscripcion->grupo?->edicion?->curso?->institucion_id;
        abort_unless($institucion, 404);
        $this->acceso->usuario($actor, $institucion);

        return $this->acceso->inscripcion($institucion, $id);
    }

    public function entregar(User $actor, int $id, int $actividadId, int $intentoId, ?string $respuesta, ?UploadedFile $archivo, array $opciones): void
    {
        $referencia = $this->inscripcionPropia($actor, $id);
        $institucion = $referencia->grupo->edicion->curso->institucion_id;
        $ruta = null;
        try {
            DB::transaction(function () use ($actor, $id, $actividadId, $intentoId, $respuesta, $archivo, $opciones, $institucion, &$ruta): void {
                $this->acceso->usuarioBloqueado($actor, $institucion);
                $inscripcion = $this->vigencia->exigirPuedeIniciar($actor, $institucion, $id);
                $actividad = $this->consulta($inscripcion->grupo)->whereIn('estado', ['publicada', 'archivada'])
                    ->lockForUpdate()->findOrFail($actividadId);
                $entrega = $actividad->entregas()->where('inscripcion_id', $id)
                    ->latest('numero_intento')->lockForUpdate()->first();
                if ($entrega?->id !== $intentoId || ! $entrega->intentoAbierto()) {
                    $this->rechazar('actividad', 'Inicia un intento válido antes de enviar la actividad.');
                }
                $version = $entrega->versionActividad()->sharedLock()->first();
                $entrega->setRelation('versionActividad', $version);
                if ($version === null && ($actividad->tipo !== 'final'
                    || ($actividad->plazo_dias && now()->gte($this->plazoActividad($inscripcion, $actividad->plazo_dias))))) {
                    $this->rechazar('actividad', 'El intento histórico no está vigente o su plazo no se puede comprobar.');
                }
                $formato = $version?->formato ?? $actividad->configuracion_json['formato'] ?? null;
                if (! in_array($formato, ['texto', 'enlace', 'archivo', 'cuestionario'], true)) {
                    $this->rechazar('actividad', 'No se puede comprobar el formato del intento.');
                }
                if (($formato === 'archivo') !== ($archivo !== null) || (in_array($formato, ['texto', 'enlace'], true) && blank($respuesta))
                    || ($formato === 'enlace' && ! UrlMaterial::segura($respuesta))) {
                    $this->rechazar('respuesta', 'Entrega el tipo de evidencia solicitado. Los enlaces deben usar HTTPS.');
                }
                if ($archivo) {
                    $ruta = $archivo->store('entregas-academicas', ['disk' => 'local', 'visibility' => 'private']);
                    if ($ruta === false) {
                        $this->rechazar('archivo', 'No se pudo guardar la evidencia.');
                    }
                }
                $respuestas = match ($formato) {
                    'archivo' => [],
                    'cuestionario' => $version ? [] : ['opciones' => $opciones],
                    default => [$formato => $respuesta],
                };
                $entrega->forceFill([
                    'fecha_entrega' => now(), 'estado' => 'enviada', 'ruta_evidencia' => $ruta,
                    'respuestas_json' => ($entrega->respuestas_json ?? []) + $respuestas,
                ])->save();
                $this->auditoria->registrar($actor, $institucion, 'entregas.enviar', $entrega, ['actividad_id' => $actividadId, 'numero_intento' => $entrega->numero_intento]);
                if ($formato === 'cuestionario') {
                    $this->calificarCuestionario($actor, $institucion, $actividad, $entrega, $opciones);
                }
            });
        } catch (\Throwable $error) {
            if ($ruta) {
                Storage::disk('local')->delete($ruta);
            }
            throw $error;
        }
    }

    private function calificarCuestionario(User $actor, int $institucion, Actividad $actividad, Entrega $entrega, array $opciones): void
    {
        $version = $entrega->versionActividad;
        $preguntas = $version?->preguntas(bloquear: true) ?? array_map(fn ($pregunta) => $pregunta + [
            'opciones' => [1 => $pregunta['a'], 2 => $pregunta['b'], 3 => $pregunta['c']],
        ], $this->validarPreguntas($actividad->configuracion_json['preguntas'] ?? []));
        if ($preguntas === [] || array_diff_key($preguntas, $opciones) || array_diff_key($opciones, $preguntas)) {
            $this->rechazar('opciones', 'Responde todas las preguntas de la versión de este intento.');
        }
        $aciertos = 0;
        $filas = [];
        foreach ($preguntas as $indice => $pregunta) {
            if (! array_key_exists($opciones[$indice], $pregunta['opciones'])) {
                $this->rechazar('opciones', 'Una opción no corresponde a la pregunta del intento.');
            }
            if ((int) $opciones[$indice] === (int) $pregunta['correcta']) {
                $aciertos++;
            }
            $filas[] = ['entrega_id' => $entrega->id, 'pregunta_id' => $indice, 'opcion' => $opciones[$indice]];
        }
        if ($version) {
            DB::table('entrega_respuestas')->insert($filas);
        }
        $calificacion = number_format(($version?->puntaje_maximo ?? 100) * $aciertos / count($preguntas), 2, '.', '');
        $evaluacion = $entrega->evaluacion()->forceCreate([
            'calificacion' => $calificacion, 'tipo_calificacion' => 'automatica', 'fecha_evaluacion' => now(),
            'retroalimentacion' => sprintf('Respuestas correctas: %d de %d.', $aciertos, count($preguntas)),
        ]);
        $this->auditoria->registrar($actor, $institucion, 'evaluaciones.calificar_automatico', $evaluacion, ['calificacion' => $calificacion]);
        AvisoAcademico::avisar($entrega->inscripcion, 'Ya está disponible el resultado de tu cuestionario.');
    }

    public function iniciar(User $actor, int $id, int $actividadId): void
    {
        $referencia = $this->inscripcionPropia($actor, $id);
        $institucion = $referencia->grupo->edicion->curso->institucion_id;
        DB::transaction(function () use ($actor, $id, $actividadId, $institucion): void {
            $this->acceso->usuarioBloqueado($actor, $institucion);
            $inscripcion = $this->vigencia->exigirPuedeIniciar($actor, $institucion, $id);
            $actividad = $this->consulta($inscripcion->grupo)->where('estado', 'publicada')
                ->lockForUpdate()->findOrFail($actividadId);
            $ahora = CarbonImmutable::now();
            $intentos = $actividad->entregas()->where('inscripcion_id', $id)->latest('numero_intento')->lockForUpdate();
            $ultimo = (clone $intentos)->first();
            if ($ultimo?->intentoAbierto()) {
                return;
            }
            $version = $this->versionPublicadaBloqueada($actividad);
            if (! $version) {
                // Captura la configuración vigente para intentos nuevos sin atribuirla a entregas históricas.
                $version = $this->versionDesdeConfiguracion($actividad);
                $version->forceFill(['publicada_at' => $ahora])->save();
            }
            $limite = $this->plazoActividad($inscripcion, $version->plazo_dias);
            if ($limite !== null && $ahora->gte($limite)) {
                $this->rechazar('actividad', 'El plazo de esta actividad terminó.');
            }
            $ordinal = ($ultimo?->numero_intento ?? 0) + 1;
            if ($ordinal > 65535 || ($actividad->tipo !== 'final' && $ordinal > $version->intentos_maximos)) {
                $this->rechazar('actividad', 'Se agotaron los intentos disponibles.');
            }
            $metadatos = ['inicio' => $ahora->toIso8601String()];
            if ($actividad->tipo === 'final') {
                $metadatos['ciclo'] = $this->cicloFinal($actividad, $inscripcion, $intentos->with([
                    'evaluacion' => fn ($consulta) => $consulta->sharedLock(),
                    'versionActividad' => fn ($consulta) => $consulta->sharedLock(),
                ])->get(), $ahora);
                $fin = $this->politica($version)->fechaLimite($ahora);
                if ($limite === null || $fin->lt($limite)) {
                    $limite = $fin;
                }
            }
            if ($limite !== null) {
                $metadatos['limite'] = $limite->toIso8601String();
            }
            if ($ultimo?->estado === 'en_curso') {
                $ultimo->forceFill(['estado' => 'vencida'])->save();
            }
            $intento = $actividad->entregas()->forceCreate([
                'inscripcion_id' => $id, 'actividad_version_id' => $version->id, 'numero_intento' => $ordinal,
                'estado' => 'en_curso', 'fecha_entrega' => $ahora, 'respuestas_json' => $metadatos,
            ]);
            $this->auditoria->registrar($actor, $institucion, 'evaluaciones.iniciar', $intento, [
                'actividad_id' => $actividadId, 'version_id' => $version->id, 'ciclo' => $metadatos['ciclo'] ?? null,
            ]);
        }, 3);
    }

    private function cicloFinal(Actividad $actividad, Inscripcion $inscripcion, Collection $previos, CarbonImmutable $ahora): int
    {
        $minimo = $inscripcion->grupo->edicion->calificacion_minima;
        if ($minimo === null) {
            $this->rechazar('actividad', 'La edición requiere una calificación mínima configurada.');
        }
        $ultimo = $previos->first();
        if ($previos->contains(fn ($intento) => $intento->evaluacion && $intento->evaluacion->calificacion >= $minimo)) {
            $this->rechazar('actividad', 'La evaluación no admite otro intento.');
        }
        if ($ultimo?->estado === 'enviada' && ! $ultimo->evaluacion) {
            $this->rechazar('actividad', 'Espera la revisión del último intento antes de iniciar otro.');
        }
        $ciclo = (int) ($ultimo?->respuestas_json['ciclo'] ?? 1);
        $delCiclo = $previos->where('respuestas_json.ciclo', $ciclo);
        $primero = $delCiclo->last()?->versionActividad ?? $actividad;
        $politica = $this->politica($primero);
        if ($politica->puedeAbrirIntento('final', $delCiclo->count())) {
            return $ciclo;
        }
        $cierre = $ultimo->evaluacion?->fecha_evaluacion ?? $ultimo->limiteIntento() ?? $politica->fechaLimite($ultimo->fecha_entrega);
        $requisitos = $this->consulta($inscripcion->grupo)->where('estado', 'publicada')->where('modulo_id', $actividad->modulo_id)
            ->where('tipo', '!=', 'final')->with('versionPublicada')->get()->filter->esObligatoria()->modelKeys();
        $completadas = $inscripcion->entregas()->whereIn('actividad_id', $requisitos)
            ->where('fecha_entrega', '>', $cierre)->whereHas('evaluacion', fn ($resultado) => $resultado->where('calificacion', '>=', $minimo))
            ->get()->groupBy('actividad_id')->map(fn ($grupo) => $grupo->sortByDesc('fecha_entrega')->first()->fecha_entrega);
        if (! $politica->puedeAbrirNuevoCiclo($delCiclo->count(), false, $cierre, $requisitos, $completadas->all(), $ahora)) {
            $this->rechazar('actividad', 'Completa y acredita las actividades de reforzamiento después del cierre del ciclo.');
        }

        return $ciclo + 1;
    }

    private function politica(Actividad|ActividadVersion $actividad): PoliticaEvaluacion
    {
        $minutos = $actividad instanceof ActividadVersion ? $actividad->minutos : (int) ($actividad->configuracion_json['minutos'] ?? 30);

        return PoliticaEvaluacion::resolver(['intentosPorCiclo' => $actividad->intentos_maximos, 'minutos' => $minutos]);
    }

    private function plazoActividad(Inscripcion $inscripcion, ?int $dias): ?CarbonImmutable
    {
        return $dias ? $inscripcion->acceso_inicia_at->toImmutable()->addDays($dias) : null;
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
