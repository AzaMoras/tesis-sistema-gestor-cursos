<?php

namespace App\Http\Controllers;

use App\Services\AdministracionUsuariosService;
use App\Services\ConsultaAdministracionInstitucional;
use App\Services\GestionOfertaService;
use App\Services\PanelInstitucional;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PanelInstitucionalController extends Controller
{
    public function __construct(private readonly PanelInstitucional $panel) {}

    public function instituciones(Request $request): View
    {
        return view('gestion.instituciones', ['contextos' => $this->panel->contextos($request->user())]);
    }

    public function mostrar(Request $request, ConsultaAdministracionInstitucional $consulta, GestionOfertaService $oferta, AdministracionUsuariosService $usuarios): View
    {
        $institucion = $request->attributes->get('institucion_autorizada');
        $contexto = $this->panel->contexto($request->user(), $institucion);
        abort_unless($contexto['oferta'] || $contexto['usuarios'], 403);
        $resumen = $contexto['usuarios'] ? $consulta->resumen($institucion->id) : null;
        $academico = $contexto['oferta'] ? [
            'cursos' => $oferta->consulta('cursos', $institucion->id)->count(),
            'ediciones' => $oferta->consulta('ediciones', $institucion->id)->where('estado', config('operacion.publicacion.ediciones'))->count(),
            'grupos' => $oferta->consulta('grupos', $institucion->id)->where('estado', config('operacion.publicacion.grupos'))->count(),
        ] : null;
        $altaDisponible = $contexto['usuarios'] && $usuarios->altaPersonalDisponible();

        return view('gestion.panel', compact('institucion', 'contexto', 'resumen', 'academico', 'altaDisponible'));
    }
}
