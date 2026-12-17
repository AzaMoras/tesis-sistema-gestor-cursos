<?php

namespace App\Http\Controllers;

use App\Http\Requests\SesionVirtualRequest;
use App\Models\Sesion;
use App\Services\AsistenciaVirtualService;
use App\Services\GestionOfertaService;
use App\Services\SesionVirtualService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SesionVirtualController extends Controller
{
    public function __construct(private SesionVirtualService $sesiones) {}

    public function directorioAsistencia(Request $request, GestionOfertaService $oferta): Response
    {
        $instituciones = $this->sesiones->institucionesAsistencia($request->user());
        abort_if($instituciones->isEmpty(), 403, 'Se requiere autorización institucional para registrar asistencia.');
        $filtros = $request->validate(['institucion' => ['nullable', 'integer', 'min:1'], 'q' => ['nullable', 'string', 'max:180']]);
        $institucion = isset($filtros['institucion']) ? $instituciones->firstWhere('id', (int) $filtros['institucion']) : $instituciones->first();
        abort_unless($institucion, 403, 'No tienes autorización de asistencia en esta institución.');
        $grupos = $oferta->consulta('grupos', $institucion->id)
            ->whereHas('edicion', fn ($edicion) => $edicion->where('modalidad', 'acompanada'))
            ->when($filtros['q'] ?? null, fn ($consulta, $texto) => $consulta->where('codigo', 'like', '%'.$texto.'%'))
            ->orderBy('codigo')->orderBy('id')->paginate(15)->appends($filtros);

        return response()->view('academico.asistencia-institucional', compact('instituciones', 'institucion', 'grupos', 'filtros'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, int $institucion, int $grupo): Response
    {
        $contexto = $this->sesiones->contexto($request->user(), $institucion, $grupo);
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:180'],
            'estado' => ['nullable', Rule::in(array_keys(Sesion::ESTADOS))],
        ]);
        $sesionesGrupo = $contexto['grupo']->sesiones()->whereIn('estado', array_keys(Sesion::ESTADOS))
            ->when(! $contexto['gestionaGrupo'] && ! ($contexto['personal'] && $contexto['asistencia']),
                fn ($consulta) => $consulta->where('instructor_id', $contexto['responsable']->id))
            ->when($filtros['q'] ?? null, fn ($consulta, $texto) => $consulta->where('titulo', 'like', '%'.$texto.'%'))
            ->when($filtros['estado'] ?? null, fn ($consulta, $estado) => $consulta->where('estado', $estado))
            ->latest('inicio_at')->orderByDesc('id')->paginate(15)->appends($filtros);
        $puedeGestionar = $this->sesiones->puedeGestionar($contexto);
        $candidatos = $contexto['gestionaGrupo'] ? $this->sesiones->candidatos($contexto['grupo'])->with('usuario')->get() : collect();

        return $this->vista($contexto + compact('institucion', 'sesionesGrupo', 'filtros', 'puedeGestionar', 'candidatos'));
    }

    public function detalle(Request $request, int $institucion, int $grupo, int $sesion): Response
    {
        $contexto = $this->sesiones->contexto($request->user(), $institucion, $grupo);
        $sesion = $this->sesiones->sesionVisible($contexto, $sesion);
        $puedeGestionar = $this->sesiones->puedeGestionar($contexto, $sesion);
        $puedeRegistrar = $this->sesiones->puedeRegistrar($contexto, $sesion);
        $mostrarEnlace = $contexto['gestionaGrupo'] || (int) $sesion->instructor_id === $contexto['responsable']?->id;
        $candidatos = $contexto['gestionaGrupo'] && $sesion->estado === 'programada' && $sesion->inicio_at->isFuture()
            ? $this->sesiones->candidatos($contexto['grupo'])->whereKeyNot($sesion->instructor_id ?? 0)->with('usuario')->get() : collect();
        $motivo = $this->sesiones->motivoCancelacion($institucion, $sesion);
        $inscripciones = $puedeRegistrar ? $contexto['grupo']->inscripciones()->with([
            'participante.usuario', 'asistencias' => fn ($consulta) => $consulta->where('sesion_id', $sesion->id),
        ])->orderBy('id')->paginate(15, ['*'], 'pagina_asistencia') : null;

        return $this->vista($contexto + compact('institucion', 'sesion', 'puedeGestionar', 'puedeRegistrar', 'mostrarEnlace', 'candidatos', 'motivo', 'inscripciones'));
    }

    public function guardar(SesionVirtualRequest $request): RedirectResponse
    {
        $institucion = (int) $request->route('institucion');
        $grupo = (int) $request->route('grupo');
        $sesion = $request->route('sesion');
        $accion = $request->route('accion');
        $guardada = $this->sesiones->cambiar($request->user(), $institucion, $grupo, $sesion === null ? null : (int) $sesion, $accion, $request->datos());

        return redirect()->route('sesiones.detalle', [$institucion, $grupo, $guardada->id])->with('status', match ($accion) {
            'programar' => 'Sesión programada.',
            'editar' => 'Sesión actualizada.',
            'transferir' => 'Sesión transferida.',
            'cancelar' => 'Sesión cancelada.',
            'realizar' => 'Sesión marcada como realizada.',
        });
    }

    public function asistencia(Request $request, int $institucion, int $grupo, int $sesion, AsistenciaVirtualService $asistencias): RedirectResponse
    {
        $corregir = $request->routeIs('sesiones.asistencia.corregir');
        $datos = $request->validate([
            'inscripcion_id' => ['required', 'integer', 'min:1'],
            'estado' => ['required', Rule::in(AsistenciaVirtualService::ESTADOS)],
            'motivo' => [$corregir ? 'required' : 'prohibited', 'string', 'max:500'],
        ]);
        $inscripcion = (int) $datos['inscripcion_id'];
        try {
            $asistencias->guardar($request->user(), $institucion, $grupo, $sesion, $inscripcion, $datos['estado'], $datos['motivo'] ?? null, $corregir);
        } catch (ValidationException $error) {
            if ($request->expectsJson() || ! isset($error->errors()['inscripcion_id'])) {
                throw $error;
            }

            $url = route('sesiones.detalle', [$institucion, $grupo, $sesion,
                'pagina_asistencia' => max(1, $request->integer('pagina_asistencia', 1)),
            ]);

            return redirect($url.'#asistencia-'.$inscripcion)
                ->withErrors($error->errors(), 'asistenciaFila')
                ->with('inscripcion_asistencia_error', $inscripcion);
        }

        return redirect()->route('sesiones.detalle', [$institucion, $grupo, $sesion])->with('status', 'Asistencia guardada.');
    }

    private function vista(array $datos): Response
    {
        return response()->view('academico.sesiones', $datos)->header('Cache-Control', 'private, no-store');
    }
}
