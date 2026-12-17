<?php

namespace App\Http\Controllers;

use App\Services\AgendaInstructorService;
use App\Services\GestionOfertaService;
use App\Services\SesionVirtualService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CuentaController extends Controller
{
    public function __invoke(Request $request, GestionOfertaService $oferta, AgendaInstructorService $agenda, SesionVirtualService $sesiones): View
    {
        $usuario = $request->user();
        $puedeGestionar = $oferta->institucionesAutorizadas($usuario)->isNotEmpty();
        $mostrarAgenda = $agenda->instituciones($usuario)->isNotEmpty();
        $mostrarAsistencia = $sesiones->institucionesAsistencia($usuario)->isNotEmpty();
        $participante = $usuario->participante;
        $mostrarMisCursos = false;

        if ($participante) {
            $roles = $usuario->roles()->pluck('roles.clave');
            $esPersonal = $roles->intersect(['administrador', 'coordinador', 'recepcion', 'instructor'])->isNotEmpty();
            $mostrarMisCursos = ! $esPersonal
                || $roles->contains('participante')
                || $participante->inscripciones()->exists();
        }

        return view('auth.cuenta', compact('usuario', 'puedeGestionar', 'mostrarMisCursos', 'mostrarAgenda', 'mostrarAsistencia'));
    }
}
