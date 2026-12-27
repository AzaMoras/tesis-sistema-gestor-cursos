<?php

namespace App\Services;

use App\Models\Actividad;
use App\Models\Constancia;
use App\Models\Entrega;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\User;
use App\Notifications\AvisoAcademico;
use App\Services\Soporte\AuditoriaService;
use App\Services\Soporte\AutorizacionInstitucional;
use App\Services\Soporte\PdfConstancia;
use App\Services\Soporte\ReglasOperacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ConstanciaService
{
    public function __construct(
        private readonly AutorizacionInstitucional $acceso,
        private readonly EvaluacionService $evaluaciones,
        private readonly ReglasOperacion $reglas,
        private readonly VigenciaAccesoService $vigencia,
        private readonly AuditoriaService $auditoria,
    ) {}

    /** Diagnóstico: no equivale a acreditar ni a emitir un documento. */
    public function comprobarElegibilidad(User $actor, int $institucionId, int $inscripcionId): array
    {
        $this->acceso->usuario($actor, $institucionId, 'constancias.emitir');
        $inscripcion = $this->acceso->inscripcion($institucionId, $inscripcionId);
        $this->acceso->participante($institucionId, $inscripcion->participante_id);
        $avance = $this->avance($inscripcion);
        if ($avance['configurado']) {
            return $avance;
        }
        $desglose = $this->evaluaciones->desgloseParaConstancia($actor, $institucionId, $inscripcionId);
        $motivos = $desglose['pendientes'];
        $estadoConfirmada = $this->reglas->estadoOpcional('inscripcion.confirmada');
        if ($estadoConfirmada === null) {
            $motivos[] = 'Definir el estado inscripcion.confirmada para comprobar la inscripción.';
        } elseif ($inscripcion->estado !== $estadoConfirmada || $inscripcion->fecha_inscripcion === null) {
            $motivos[] = 'La inscripción no está confirmada.';
        }
        $faltantes = 0;
        foreach ($desglose['actividades'] as $actividad) {
            if (! array_filter($actividad['intentos'], fn (array $intento): bool => $intento['calificacion'] !== null)) {
                $faltantes++;
            }
        }
        if ($faltantes > 0) {
            $motivos[] = 'Hay '.$faltantes.' actividades sin una evaluación registrada.';
        }

        $sesiones = $inscripcion->grupo->sesiones()->get();
        $asistencias = $inscripcion->asistencias()->get();
        $sesionesValidas = $sesiones->modelKeys();
        if ($asistencias->contains(fn ($asistencia): bool => ! in_array((int) $asistencia->sesion_id, $sesionesValidas, true)
            || $asistencia->fecha_registro->gt(now()))) {
            $motivos[] = 'El expediente tiene asistencias de otro grupo o con fechas inconsistentes.';
        }
        $motivos[] = 'Definir los estados de sesiones y asistencias que cuentan para el porcentaje y los casos sin sesiones.';
        $motivos[] = 'Definir las condiciones de finalización, el folio y la generación real del PDF antes de emitir.';
        $existente = $inscripcion->constancia()->first();

        return [
            'inscripcion_id' => $inscripcionId,
            'elegible' => false,
            'requiere_definiciones' => true,
            'motivos' => array_values(array_unique($motivos)),
            'calificacion_final' => null,
            'porcentaje_asistencia' => null,
            'calificacion_minima' => $inscripcion->grupo->edicion->calificacion_minima,
            'asistencia_minima' => $inscripcion->grupo->edicion->asistencia_minima,
            'sesiones_por_estado' => $sesiones->countBy('estado')->all(),
            'asistencias_por_estado' => $asistencias->countBy('estado')->all(),
            'constancia_existente_id' => $existente?->getKey(),
            'desglose_academico' => $desglose,
        ];
    }

    public function obtenerExistente(User $actor, int $institucionId, int $inscripcionId): ?Constancia
    {
        $actor = $this->acceso->usuario($actor, $institucionId);
        $inscripcion = $this->acceso->inscripcion($institucionId, $inscripcionId);
        $participante = $this->acceso->participante($institucionId, $inscripcion->participante_id);
        $this->acceso->exigirPropietarioOPermiso($actor, $institucionId, $participante, 'constancias.emitir');

        return $inscripcion->constancia()->first();
    }

    public function avance(Inscripcion $inscripcion): array
    {
        $grupo = $inscripcion->grupo;
        $edicion = $grupo->edicion;
        $actividades = $edicion->curso->modulos()->where('obligatorio', true)->orderBy('orden')
            ->with(['actividades' => fn ($consulta) => $consulta->where('estado', 'publicada')
                ->deCurso($edicion->curso_id)->where('grupo_id', $grupo->id)->with('versionPublicada')])
            ->get();
        $configurado = $actividades->contains(fn ($modulo) => $modulo->actividades->isNotEmpty());
        $resultados = $inscripcion->entregas()->where('estado', 'enviada')
            ->whereIn('actividad_id', $actividades->flatMap(fn ($modulo) => $modulo->actividades->modelKeys()))
            ->with('evaluacion')->get()->groupBy('actividad_id');
        $minimo = $edicion->calificacion_minima;
        $modulos = [];
        foreach ($actividades as $modulo) {
            $modulos[] = ['titulo' => $modulo->titulo] + $this->resultadoModulo($modulo->actividades, $resultados, $inscripcion, $minimo);
        }
        $completo = $modulos !== [] && collect($modulos)->every('acreditado', true);
        $motivos = [];
        if ($minimo === null || ! $completo) {
            $motivos[] = 'Falta configurar los criterios o acreditar todos los módulos obligatorios.';
        }
        if ($inscripcion->estado !== 'confirmada' || ! $inscripcion->fecha_inscripcion || $inscripcion->fecha_cancelacion) {
            $motivos[] = 'La inscripción debe estar confirmada.';
        }
        $asistencia = null;
        if ($edicion->modalidad === 'acompanada' && $edicion->asistencia_minima > 0) {
            $sesiones = $grupo->sesiones()->where('estado', 'realizada')->where('fin_at', '<=', now())->get()
                ->filter(fn ($sesion) => $this->vigencia->eraElegible($inscripcion, $edicion->curso->institucion_id, $sesion->inicio_at));
            if ($sesiones->isNotEmpty()) {
                $presentes = $inscripcion->asistencias()->whereIn('sesion_id', $sesiones->modelKeys())
                    ->where('estado', 'presente')->where('fecha_registro', '<=', now())->count();
                $asistencia = 100 * $presentes / $sesiones->count();
            }
            if ($asistencia === null || $asistencia < $edicion->asistencia_minima) {
                $motivos[] = 'Falta cumplir el mínimo de asistencia en las sesiones realizadas durante la vigencia.';
            }
        }
        $calificacion = $completo ? collect($modulos)->avg('calificacion') : null;

        return [
            'configurado' => $configurado, 'modulos' => $modulos, 'motivos' => $motivos,
            'elegible' => $configurado && $motivos === [], 'requiere_definiciones' => ! $configurado,
            'calificacion_final' => $calificacion === null ? null : round($calificacion, 2),
            'porcentaje_asistencia' => $asistencia === null ? null : round($asistencia, 2),
        ];
    }

    /** La publicación mantiene bloqueados el grupo y la edición mientras comprueba el historial vigente. */
    public function publicacionRetiraAcreditacion(Grupo $grupo, Actividad $nueva): bool
    {
        $minimo = $grupo->edicion->calificacion_minima;
        $modulo = $grupo->edicion->curso->modulos()->where('obligatorio', true)->sharedLock()->find($nueva->modulo_id);
        if ($minimo === null || ! $modulo) {
            return false;
        }
        $actividades = $modulo->actividades()->deCurso($grupo->edicion->curso_id)->where('grupo_id', $grupo->id)
            ->where('estado', 'publicada')->with(['versionPublicada' => fn ($consulta) => $consulta->sharedLock()])->sharedLock()->get();
        if ($actividades->where('tipo', 'final')->count() !== 1) {
            return false;
        }
        $entregas = Entrega::query()->join('inscripciones', 'inscripciones.id', '=', 'entregas.inscripcion_id')
            ->where('inscripciones.grupo_id', $grupo->id)->where('entregas.estado', 'enviada')
            ->whereIn('entregas.actividad_id', [...$actividades->modelKeys(), $nueva->id])
            ->with([
                'inscripcion' => fn ($consulta) => $consulta->sharedLock(),
                'evaluacion' => fn ($consulta) => $consulta->sharedLock(),
            ])->sharedLock()->get(['entregas.*'])->groupBy('inscripcion_id');

        return $entregas->contains(function ($intentos) use ($actividades, $nueva, $minimo): bool {
            $inscripcion = $intentos->first()->inscripcion;
            $resultados = $intentos->groupBy('actividad_id');
            if (! $this->resultadoModulo($actividades, $resultados, $inscripcion, $minimo)['acreditado']) {
                return false;
            }
            $calificacion = $this->mejorCalificacion($resultados->get($nueva->id, collect()), $inscripcion);

            return $calificacion === null || $calificacion < $minimo;
        });
    }

    private function resultadoModulo(Collection $actividades, Collection $resultados, Inscripcion $inscripcion, ?string $minimo): array
    {
        $finales = $actividades->where('tipo', 'final');
        $final = $finales->count() === 1 ? $finales->first() : null;
        $calificacion = $final ? $this->mejorCalificacion($resultados->get($final->id, collect()), $inscripcion) : null;
        $obligatorias = $actividades->filter(fn ($actividad) => $actividad->tipo !== 'final' && $actividad->esObligatoria());
        $acreditado = $minimo !== null && $calificacion !== null && $calificacion >= $minimo
            && $obligatorias->every(function ($actividad) use ($resultados, $inscripcion, $minimo): bool {
                $mejor = $this->mejorCalificacion($resultados->get($actividad->id, collect()), $inscripcion);

                return $mejor !== null && $mejor >= $minimo;
            });

        return compact('calificacion', 'acreditado');
    }

    private function mejorCalificacion(Collection $entregas, Inscripcion $inscripcion): ?float
    {
        $mejor = $entregas->filter(fn ($entrega) => $entrega->numero_intento > 0 && $inscripcion->fecha_inscripcion
            && $entrega->fecha_entrega->gte($inscripcion->fecha_inscripcion) && $entrega->evaluacion
            && $entrega->evaluacion->fecha_evaluacion->gte($entrega->fecha_entrega)
            && $entrega->evaluacion->fecha_evaluacion->lte(now())
            && $entrega->evaluacion->calificacion >= 0 && $entrega->evaluacion->calificacion <= 100)
            ->max('evaluacion.calificacion');

        return $mejor === null ? null : (float) $mejor;
    }

    public function emitir(User $actor, int $institucion, int $grupo, int $id): Constancia
    {
        $ruta = null;
        try {
            return DB::transaction(function () use ($actor, $institucion, $grupo, $id, &$ruta): Constancia {
                $usuario = $this->acceso->usuarioBloqueado($actor, $institucion);
                $roles = $this->acceso->rolesBloqueados($usuario, $institucion);
                abort_unless($roles->intersect(['administrador', 'coordinador'])->isNotEmpty()
                    && $this->acceso->permisosBloqueados($roles)->contains('constancias.emitir'), 403);
                $inscripcion = $this->acceso->inscripcion($institucion, $id, true);
                abort_unless((int) $inscripcion->grupo_id === $grupo, 404);
                $existente = $inscripcion->constancia()->lockForUpdate()->first();
                if ($existente) {
                    return $existente;
                }
                $avance = $this->avance($inscripcion);
                if (! $avance['elegible']) {
                    throw ValidationException::withMessages(['constancia' => $avance['motivos'] ?: ['El expediente académico aún no permite emitir una constancia.']]);
                }
                $curso = $inscripcion->grupo->edicion->curso;
                $codigo = Str::random(40);
                $folio = 'AV-'.now()->format('Y').'-'.strtoupper(Str::random(16));
                $ruta = 'constancias/'.Str::uuid().'.pdf';
                $fecha = now();
                $pdf = PdfConstancia::generar([
                    'Participante: '.$inscripcion->participante->usuario->name,
                    'Curso: '.$curso->titulo, 'Institución: '.$curso->institucion->nombre,
                    'Fecha de emisión: '.$fecha->format('d/m/Y'),
                    'Calificación final: '.number_format($avance['calificacion_final'], 2).' %',
                    'Asistencia: '.($avance['porcentaje_asistencia'] === null ? 'No requerida' : number_format($avance['porcentaje_asistencia'], 2).' %'),
                    'Folio: '.$folio, 'Código de verificación: '.$codigo,
                ]);
                if (! Storage::disk('local')->put($ruta, $pdf, ['visibility' => 'private'])) {
                    throw new \RuntimeException('No se pudo guardar la constancia.');
                }
                $constancia = $inscripcion->constancia()->forceCreate([
                    'folio' => $folio, 'codigo_verificacion' => $codigo, 'calificacion_final' => $avance['calificacion_final'],
                    'porcentaje_asistencia' => $avance['porcentaje_asistencia'] ?? 0,
                    'ruta_pdf' => $ruta, 'fecha_emision' => $fecha, 'estado' => 'emitida',
                ]);
                $this->auditoria->registrar($actor, $institucion, 'constancias.emitir', $constancia, ['inscripcion_id' => $id, 'folio' => $folio]);
                AvisoAcademico::avisar($inscripcion, 'Tu constancia interna está disponible para descargar.');

                return $constancia;
            });
        } catch (\Throwable $error) {
            if ($ruta) {
                Storage::disk('local')->delete($ruta);
            }
            throw $error;
        }
    }
}
