<?php

namespace App\Http\Controllers;

use App\Models\Institucion;
use App\Services\InscripcionService;
use App\Services\PagoSimuladoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PagoSimuladoController extends Controller
{
    public function __construct(private readonly PagoSimuladoService $pagos) {}

    public function reservar(Request $request, int $curso, int $grupo, InscripcionService $inscripciones): RedirectResponse
    {
        $this->habilitado();
        try {
            validator($request->only('confirmacion'), ['confirmacion' => ['required', 'accepted']])->validate();
            $inscripcion = $inscripciones->reservarPagoSimulado($request->user(), $curso, $grupo);
        } catch (ValidationException $error) {
            return redirect(route('cursos.show', $curso).'#grupo-'.$grupo)->withErrors($error->errors())
                ->withInput(['grupo_confirmado' => $grupo, 'confirmacion' => $request->boolean('confirmacion')]);
        }

        return redirect()->route('pagos.simulados.mostrar', $inscripcion)->with('status', 'Reserva creada. Registra el pago simulado antes de que venza.');
    }

    public function mostrar(Request $request, int $inscripcion): View
    {
        $this->habilitado();
        $registro = $this->pagos->inscripcionPropia($request->user(), $inscripcion);
        $historial = $registro->pagos()->where('metodo', PagoSimuladoService::METODO)->latest('id')->get();

        return view('participante.pago-simulado', [
            'inscripcion' => $registro, 'historial' => $historial, 'referencia' => Str::uuid()->toString(),
        ]);
    }

    public function registrar(Request $request, int $inscripcion): RedirectResponse
    {
        $this->habilitado();
        $this->pagos->inscripcionPropia($request->user(), $inscripcion);
        $datos = $request->validate(['confirmacion' => ['required', 'accepted'], 'referencia' => ['required', 'uuid']]);
        $this->pagos->registrar($request->user(), $inscripcion, $datos['referencia']);

        return redirect()->route('pagos.simulados.mostrar', $inscripcion)->with('status', 'Registro simulado consultable en el historial.');
    }

    public function revisarListado(Request $request, Institucion $institucion): View
    {
        $this->habilitado();
        $consulta = $this->pagos->consulta($request->user(), $institucion->id);
        $filtros = $request->validate(['estado' => ['nullable', Rule::in(['pendiente', 'verificado', 'rechazado'])]]);
        $estado = $filtros['estado'] ?? 'pendiente';
        $pagos = $consulta->where('estado', $estado)->with('inscripcion.grupo.edicion.curso')
            ->latest('id')->paginate(15)->withQueryString();

        return view('gestion.pagos-simulados', compact('institucion', 'pagos', 'estado'));
    }

    public function revisar(Request $request, Institucion $institucion, int $pago): RedirectResponse
    {
        $this->habilitado();
        $this->pagos->consulta($request->user(), $institucion->id)->findOrFail($pago);
        $datos = $request->validate([
            'decision' => ['required', Rule::in(['aprobar', 'rechazar'])],
            'motivo' => ['required', 'string', 'max:4000'],
            'confirmacion' => ['required', 'accepted'],
        ]);
        $this->pagos->revisar($request->user(), $institucion->id, $pago, $datos['decision'] === 'aprobar', $datos['motivo']);

        return redirect()->route('gestion.pagos-simulados', $institucion)->with('status', 'Revisión registrada.');
    }

    private function habilitado(): void
    {
        abort_unless(config('operacion.pagos_simulados') === true, 404);
    }
}
