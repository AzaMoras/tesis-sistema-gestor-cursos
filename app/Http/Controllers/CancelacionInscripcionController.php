<?php

namespace App\Http\Controllers;

use App\Models\Inscripcion;
use App\Services\GestionOfertaService;
use App\Services\InscripcionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CancelacionInscripcionController extends Controller
{
    public function __construct(private GestionOfertaService $oferta, private InscripcionService $inscripciones) {}

    public function confirmar(Request $request): Response
    {
        [$inscripcion, $institucionId, $formulario, $regreso] = $this->contexto($request);
        $bloqueo = null;
        try {
            $this->inscripciones->inscripcionParaCancelar($request->user(), $institucionId, $inscripcion->id);
        } catch (ValidationException $error) {
            $bloqueo = $error->errors()['inscripcion'][0];
        }

        return response()->view('inscripciones.cancelar', compact('inscripcion', 'formulario', 'regreso', 'bloqueo'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function guardar(Request $request): RedirectResponse
    {
        [$inscripcion, $institucionId, $formulario, $regreso] = $this->contexto($request);
        try {
            $entrada = $request->all();
            if (array_diff(array_keys($entrada), ['_token', 'confirmacion', 'motivo']) !== []) {
                throw ValidationException::withMessages(['solicitud' => 'La solicitud contiene campos no permitidos. Vuelve a confirmar la cancelación.']);
            }
            $datos = Validator::make($entrada, [
                'confirmacion' => ['required', 'accepted'],
                'motivo' => ['required', 'string'],
            ], [
                'confirmacion.required' => 'Confirma que deseas cancelar la inscripción.',
                'confirmacion.accepted' => 'Confirma que deseas cancelar la inscripción.',
                'motivo.required' => 'Escribe el motivo de la cancelación.',
                'motivo.string' => 'Escribe el motivo de la cancelación como texto.',
            ])->validate();

            $this->inscripciones->cancelar($request->user(), $institucionId, $inscripcion->id, $datos['motivo']);
        } catch (ValidationException $error) {
            if ($request->expectsJson()) {
                throw $error;
            }

            $motivo = $request->input('motivo');

            return redirect($formulario)->withErrors($error->errors())->withInput([
                'motivo' => is_string($motivo) ? mb_substr($motivo, 0, InscripcionService::MAX_MOTIVO_CANCELACION) : '',
            ]);
        }

        return redirect($regreso)->with('status', 'La inscripción fue cancelada y se conserva en el historial.');
    }

    private function contexto(Request $request): array
    {
        $id = filter_var($request->route('inscripcion'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        $institucion = $request->attributes->get('institucion_autorizada');
        if ($request->route('institucion') !== null) {
            $grupoId = filter_var($request->route('registro'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if($grupoId === false, 404);
            $grupo = $this->oferta->consulta('grupos', $institucion->id)->findOrFail($grupoId);
            $inscripcion = $grupo->inscripciones()->with('participante.usuario')->findOrFail($id);
            $inscripcion->setRelation('grupo', $grupo);

            return [$inscripcion, $institucion->id,
                route('gestion.grupos.inscripciones.cancelar', [$institucion->id, $grupo->id, $id]),
                route('gestion.grupos.show', [$institucion->id, $grupo->id]).'#inscripciones-grupo'];
        }

        $participante = $request->user()->participante()->first();
        abort_unless($participante, 403, 'Tu cuenta no tiene un perfil de participante activo.');
        $inscripcion = Inscripcion::query()->where('participante_id', $participante->id)
            ->with('grupo.edicion.curso')->findOrFail($id);
        $curso = $inscripcion->grupo?->edicion?->curso;
        abort_unless($curso, 404);

        return [$inscripcion, $curso->institucion_id, route('inscripciones.cancelar', $id), route('mis-cursos')];
    }
}
