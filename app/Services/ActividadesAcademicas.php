<?php

namespace App\Services;

use App\Models\Actividad;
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
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;

final class ActividadesAcademicas
{
    public const TIPOS = ['practica' => 'Práctica formativa', 'evaluable' => 'Actividad evaluable', 'final' => 'Evaluación final del módulo'];

    public function __construct(
        private AutorizacionInstitucional $acceso,
        private VigenciaAccesoService $vigencia,
        private AuditoriaService $auditoria,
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
        return Actividad::query()->where('curso_id', $grupo->edicion->curso_id)->where('grupo_id', $grupo->id)
            ->whereIn('estado', ['borrador_academico', 'publicada', 'archivada']);
    }

    public function guardar(User $actor, int $institucion, int $grupoId, ?int $id, array $datos): void
    {
        DB::transaction(function () use ($actor, $institucion, $grupoId, $id, $datos): void {
            ['grupo' => $grupo, 'gestiona' => $gestiona] = $this->contexto($actor, $institucion, $grupoId, true);
            abort_unless($gestiona, 403);
            $modulo = $grupo->edicion->curso->modulos()->findOrFail($datos['modulo_id']);
            $actividad = $id ? $this->consulta($grupo)->lockForUpdate()->findOrFail($id) : new Actividad;
            if ($actividad->exists && $actividad->estado !== 'borrador_academico') {
                $this->rechazar('actividad', 'Solo se pueden editar los borradores.');
            }
            $actividad->forceFill([
                'curso_id' => $grupo->edicion->curso_id, 'grupo_id' => $grupoId, 'modulo_id' => $modulo->id,
                'titulo' => $datos['titulo'], 'tipo' => $datos['tipo'], 'estado' => 'borrador_academico',
                'puntaje_maximo' => 100, 'intentos_maximos' => $datos['tipo'] === 'practica' ? 65535 : ($datos['intentos'] ?? 3),
                'plazo_dias' => $datos['plazo_dias'] ?? null,
                'configuracion_json' => [
                    'instrucciones' => $datos['instrucciones'], 'formato' => $datos['formato'],
                    'criterios' => $datos['criterios'] ?? null, 'obligatoria' => (bool) ($datos['obligatoria'] ?? false),
                    'minutos' => (int) ($datos['minutos'] ?? 30),
                    'preguntas' => $datos['preguntas'] ?? [],
                ],
            ])->save();
            $this->auditoria->registrar($actor, $institucion, 'actividades.guardar', $actividad, ['grupo_id' => $grupoId]);
        }, 3);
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
            if (! $publicar && ($actividad->tipo === 'final' || $actividad->configuracion_json['obligatoria'])
                && $grupo->inscripciones()->exists()) {
                $this->rechazar('actividad', 'Los criterios de acreditación de un grupo con inscripciones se conservan.');
            }
            $actividad->estado = $publicar ? 'publicada' : 'archivada';
            $actividad->save();
            $this->auditoria->registrar($actor, $institucion, 'actividades.'.$accion, $actividad, ['grupo_id' => $grupoId]);
            if ($publicar) {
                AvisoAcademico::avisarGrupo($grupo, 'Se publicó una actividad de tu grupo.');
            }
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

    public function entregar(User $actor, int $id, int $actividadId, ?string $respuesta, ?UploadedFile $archivo, array $opciones = []): void
    {
        $referencia = $this->inscripcionPropia($actor, $id);
        $institucion = $referencia->grupo->edicion->curso->institucion_id;
        $ruta = null;
        try {
            DB::transaction(function () use ($actor, $id, $actividadId, $respuesta, $archivo, $opciones, $institucion, &$ruta): void {
                $this->acceso->usuarioBloqueado($actor, $institucion);
                $inscripcion = $this->vigencia->exigirPuedeIniciar($actor, $institucion, $id);
                $actividad = $this->consulta($inscripcion->grupo)->where('estado', 'publicada')
                    ->lockForUpdate()->findOrFail($actividadId);
                $this->exigirPlazo($actividad, $inscripcion);
                $ultimo = $actividad->entregas()->where('inscripcion_id', $id)->latest('numero_intento')->lockForUpdate()->first();
                $intentos = $ultimo?->numero_intento ?? 0;
                $final = $actividad->tipo === 'final';
                if (! $final && $intentos >= $actividad->intentos_maximos) {
                    $this->rechazar('actividad', 'Se agotaron los intentos disponibles.');
                }
                if ($final && ($ultimo?->estado !== 'en_curso'
                    || ! $this->politica($actividad)->dentroDelPlazo($ultimo->fecha_entrega, now()))) {
                    $this->rechazar('actividad', 'Inicia un intento válido antes de enviar la evaluación final.');
                }
                $formato = $actividad->configuracion_json['formato'];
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
                $entrega = $final ? $ultimo : new Entrega;
                $metadatos = $final ? $ultimo->respuestas_json : [];
                $respuestas = match ($formato) {
                    'archivo' => [],
                    'cuestionario' => ['opciones' => $opciones],
                    default => [$formato => $respuesta],
                };
                $entrega->forceFill([
                    'actividad_id' => $actividad->id, 'inscripcion_id' => $id, 'numero_intento' => $final ? $intentos : $intentos + 1,
                    'fecha_entrega' => now(), 'estado' => 'enviada', 'ruta_evidencia' => $ruta,
                    'respuestas_json' => $metadatos + $respuestas,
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
        $preguntas = $actividad->configuracion_json['preguntas'];
        if ($preguntas === [] || array_keys($opciones) !== array_keys($preguntas)) {
            $this->rechazar('opciones', 'Responde todas las preguntas para enviar el cuestionario.');
        }
        $aciertos = 0;
        foreach ($preguntas as $indice => $pregunta) {
            if ((int) $opciones[$indice] === (int) $pregunta['correcta']) {
                $aciertos++;
            }
        }
        $calificacion = number_format(100 * $aciertos / count($preguntas), 2, '.', '');
        $evaluacion = $entrega->evaluacion()->forceCreate([
            'calificacion' => $calificacion, 'tipo_calificacion' => 'automatica', 'fecha_evaluacion' => now(),
            'retroalimentacion' => sprintf('Respuestas correctas: %d de %d.', $aciertos, count($preguntas)),
        ]);
        $this->auditoria->registrar($actor, $institucion, 'evaluaciones.calificar_automatico', $evaluacion, ['calificacion' => $calificacion]);
        AvisoAcademico::avisar($entrega->inscripcion, 'Ya está disponible el resultado de tu cuestionario.');
    }

    public function iniciarFinal(User $actor, int $id, int $actividadId): void
    {
        $referencia = $this->inscripcionPropia($actor, $id);
        $institucion = $referencia->grupo->edicion->curso->institucion_id;
        DB::transaction(function () use ($actor, $id, $actividadId, $institucion): void {
            $this->acceso->usuarioBloqueado($actor, $institucion);
            $inscripcion = $this->vigencia->exigirPuedeIniciar($actor, $institucion, $id);
            $actividad = $this->consulta($inscripcion->grupo)->where('estado', 'publicada')->where('tipo', 'final')
                ->lockForUpdate()->findOrFail($actividadId);
            $this->exigirPlazo($actividad, $inscripcion);
            $minimo = $inscripcion->grupo->edicion->calificacion_minima;
            if ($minimo === null) {
                $this->rechazar('actividad', 'La edición requiere una calificación mínima configurada.');
            }
            $previos = $actividad->entregas()->where('inscripcion_id', $id)->with('evaluacion')
                ->latest('numero_intento')->lockForUpdate()->get();
            $ultimo = $previos->first();
            $politica = $this->politica($actividad);
            $ahora = CarbonImmutable::now();
            if ($ultimo?->estado === 'en_curso' && $politica->dentroDelPlazo($ultimo->fecha_entrega, $ahora)) {
                return;
            }
            $aprobo = $previos->contains(fn ($intento) => $intento->evaluacion && $intento->evaluacion->calificacion >= $minimo);
            if ($aprobo || ($ultimo?->numero_intento ?? 0) >= 65535) {
                $this->rechazar('actividad', 'La evaluación no admite otro intento.');
            }
            if ($ultimo?->estado === 'enviada' && ! $ultimo->evaluacion) {
                $this->rechazar('actividad', 'Espera la revisión del último intento antes de iniciar otro.');
            }
            $ciclo = (int) ($ultimo?->respuestas_json['ciclo'] ?? 1);
            $cantidad = $previos->where('respuestas_json.ciclo', $ciclo)->count();
            if (! $politica->puedeAbrirIntento('final', $cantidad)) {
                $cierre = $ultimo->evaluacion?->fecha_evaluacion ?? $politica->fechaLimite($ultimo->fecha_entrega);
                $requisitos = $this->consulta($inscripcion->grupo)->where('estado', 'publicada')->where('modulo_id', $actividad->modulo_id)
                    ->where('tipo', '!=', 'final')->get()->filter(fn ($act) => $act->configuracion_json['obligatoria'] ?? false)->modelKeys();
                $completadas = $inscripcion->entregas()->whereIn('actividad_id', $requisitos)
                    ->where('fecha_entrega', '>', $cierre)->whereHas('evaluacion', fn ($resultado) => $resultado->where('calificacion', '>=', $minimo))
                    ->get()->groupBy('actividad_id')->map(fn ($grupo) => $grupo->sortByDesc('fecha_entrega')->first()->fecha_entrega);
                if (! $politica->puedeAbrirNuevoCiclo($cantidad, false, $cierre, $requisitos, $completadas->all(), $ahora)) {
                    $this->rechazar('actividad', 'Completa y acredita las actividades de reforzamiento después del cierre del ciclo.');
                }
                $ciclo++;
            }
            if ($ultimo?->estado === 'en_curso') {
                $ultimo->forceFill(['estado' => 'vencida'])->save();
            }
            $intento = new Entrega;
            $intento->forceFill([
                'actividad_id' => $actividadId, 'inscripcion_id' => $id, 'numero_intento' => ($ultimo?->numero_intento ?? 0) + 1,
                'estado' => 'en_curso', 'fecha_entrega' => $ahora, 'respuestas_json' => [
                    'inicio' => $ahora->toIso8601String(), 'ciclo' => $ciclo, 'limite' => $politica->fechaLimite($ahora)->toIso8601String(),
                ],
            ])->save();
            $this->auditoria->registrar($actor, $institucion, 'evaluaciones.iniciar', $intento, ['actividad_id' => $actividadId, 'ciclo' => $ciclo]);
        }, 3);
    }

    private function politica(Actividad $actividad): PoliticaEvaluacion
    {
        return PoliticaEvaluacion::resolver(['intentosPorCiclo' => $actividad->intentos_maximos, 'minutos' => (int) ($actividad->configuracion_json['minutos'] ?? 30)]);
    }

    private function exigirPlazo(Actividad $actividad, Inscripcion $inscripcion): void
    {
        if ($actividad->plazo_dias && now()->gte($inscripcion->acceso_inicia_at->copy()->addDays($actividad->plazo_dias))) {
            $this->rechazar('actividad', 'El plazo de esta actividad terminó.');
        }
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
