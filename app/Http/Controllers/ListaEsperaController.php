<?php

namespace App\Http\Controllers;

use App\Models\ListaEspera;
use App\Services\InscripcionService;
use App\Services\ListaEsperaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class ListaEsperaController extends Controller
{
    public function index(Request $request, InscripcionService $inscripciones): View
    {
        $participante = $inscripciones->perfilParticipante($request->user());
        $solicitudes = ListaEspera::where('participante_id', $participante->id)
            ->with('grupo.edicion.curso')->latest('id')->paginate(15);

        return view('participante.lista-espera', compact('solicitudes'));
    }

    public function solicitar(Request $request, int $curso, int $grupo, ListaEsperaService $espera): RedirectResponse
    {
        try {
            $espera->solicitar($request->user(), $curso, $grupo);
        } catch (ValidationException $error) {
            return redirect(route('cursos.show', $curso).'#grupo-'.$grupo)->withErrors($error->errors())
                ->withInput(['grupo_confirmado' => $grupo]);
        }

        return redirect()->route('lista-espera.index')->with('status', 'Consulta el estado de tu solicitud.');
    }

    public function decidir(Request $request, int $solicitud, ListaEsperaService $espera): RedirectResponse
    {
        $datos = $request->validate(['decision' => ['required', Rule::in(['aceptar', 'rechazar'])]]);
        $estado = $espera->decidir($request->user(), $solicitud, $datos['decision'] === 'aceptar');

        return redirect()->route('lista-espera.index')->with('status', match ($estado) {
            ListaEspera::ACEPTADA => 'Oferta aceptada. Consulta tu inscripción en Mis cursos.',
            ListaEspera::RECHAZADA => 'Oferta rechazada. El lugar se liberó.',
            ListaEspera::VENCIDA => 'La oferta venció y ya no reserva un lugar.',
            default => 'La solicitud no tiene una oferta vigente.',
        });
    }
}
