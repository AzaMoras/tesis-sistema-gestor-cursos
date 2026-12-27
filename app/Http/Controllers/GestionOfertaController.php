<?php

namespace App\Http\Controllers;

use App\Http\Requests\AsignarInstructorRequest;
use App\Http\Requests\FinalizarAsignacionInstructorRequest;
use App\Models\Inscripcion;
use App\Services\AsignacionInstructorService;
use App\Services\ConsultaInstructoresGrupoService;
use App\Services\GestionOfertaService;
use App\Services\InscripcionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GestionOfertaController extends Controller
{
    public function __construct(private GestionOfertaService $oferta) {}

    private function contexto(Request $request): array
    {
        $institucion = $request->attributes->get('institucion_autorizada');
        $this->oferta->autorizar($request->user(), $institucion->id);

        return [$institucion, $request->route('tipo')];
    }

    public function index(Request $request)
    {
        [$institucion, $tipo] = $this->contexto($request);
        $filtros = $request->validate(['q' => ['nullable', 'string', 'max:180'], 'estado' => ['nullable', Rule::in(['activa', 'borrador', 'publicado', 'abierta', 'inactiva'])]]);
        $registros = $this->oferta->consulta($tipo, $institucion->id)
            ->when($filtros['q'] ?? null, fn ($q, $texto) => $q->where(match ($tipo) {
                'categorias' => 'nombre', 'cursos' => 'titulo', 'ediciones' => 'clave', 'grupos' => 'codigo',
            }, 'like', '%'.$texto.'%'))
            ->when($filtros['estado'] ?? null, fn ($q, $estado) => $q->where('estado', $estado))
            ->orderByDesc('id')->paginate(15)->withQueryString();

        $puedeGestionarInscripciones = $tipo === 'grupos'
            && $request->user()->permisosEnInstitucion($institucion->id)->where('permisos.clave', 'inscripciones.gestionar')->exists();

        return view('gestion.index', compact('institucion', 'tipo', 'registros', 'puedeGestionarInscripciones'))->with('oferta', $this->oferta);
    }

    public function formulario(Request $request, InscripcionService $inscripciones, ConsultaInstructoresGrupoService $consultaInstructores)
    {
        [$institucion, $tipo] = $this->contexto($request);
        $id = $request->route('registro');
        $registro = $id !== null ? $this->oferta->consulta($tipo, $institucion->id)->findOrFail($id) : null;
        $soloLectura = (bool) $request->route('solo_lectura', false);
        $puedeEditar = ! $registro || $this->oferta->editable($tipo, $registro);
        $editable = $puedeEditar && ! $soloLectura;
        $puedeDesactivar = $soloLectura && $this->oferta->estadoDesactivable($tipo, $registro);
        $cursoPublicado = $tipo === 'cursos' && $registro?->estado === config('operacion.publicacion.cursos');
        $camposCurso = $cursoPublicado ? $this->oferta->camposGeneralesCurso($registro) : null;
        $datos = $registro ? $this->oferta->datosDe($tipo, $registro) : [];
        $padres = match ($tipo) {
            'cursos' => $this->oferta->consulta('categorias', $institucion->id)->where('estado', 'activa')->get(),
            'ediciones' => $this->oferta->consulta('cursos', $institucion->id)->when(! $registro, fn ($q) => $q->where('estado', '!=', 'inactiva'))->get(),
            'grupos' => $this->oferta->consulta('ediciones', $institucion->id)->when(! $registro, fn ($q) => $q->where('estado', '!=', 'inactiva'))->get(),
            default => collect(),
        };

        $instructoresGrupo = null;
        $historialInstructores = null;
        $periodoASustituir = null;
        $filtrosInstructores = [];
        if ($soloLectura && $tipo === 'grupos' && $registro->edicion->modalidad === 'acompanada') {
            $filtrosInstructores = $request->validate([
                'nombre_instructor' => ['nullable', 'string', 'max:180'],
                'instructores' => ['nullable', Rule::in(['elegibles', 'asignados', 'historial'])],
                'sustituir' => ['nullable', 'integer', 'min:1'],
            ]);
            $filtro = $filtrosInstructores['instructores'] ?? 'elegibles';
            $nombre = $filtrosInstructores['nombre_instructor'] ?? null;
            if ($filtro === 'historial') {
                $historialInstructores = $consultaInstructores->historial($registro, $nombre);
            } else {
                if ($filtro === 'elegibles' && isset($filtrosInstructores['sustituir'])) {
                    $periodoASustituir = $registro->periodosInstructor()->whereNull('finalizada_at')
                        ->with('instructor.usuario')->findOrFail($filtrosInstructores['sustituir']);
                }
                $instructoresGrupo = $consultaInstructores->consultar($registro, $nombre, $filtro === 'asignados', $periodoASustituir?->id);
            }
        }

        $vista = view('gestion.formulario', compact('institucion', 'tipo', 'registro', 'editable', 'datos', 'padres', 'soloLectura', 'puedeEditar', 'puedeDesactivar', 'cursoPublicado', 'camposCurso', 'instructoresGrupo', 'historialInstructores', 'periodoASustituir', 'filtrosInstructores'));
        if ($tipo !== 'grupos' || ! $soloLectura
            || ! $request->user()->permisosEnInstitucion($institucion->id)->where('permisos.clave', 'inscripciones.gestionar')->exists()) {
            return $vista;
        }

        $estadosInscripcion = ['confirmada' => 'Confirmada', 'pendiente_pago' => 'Pendiente de pago', 'cancelada' => 'Cancelada'];
        $filtrosInscripcion = $request->validate([
            'q' => ['nullable', 'string', 'max:180'],
            'estado' => ['nullable', Rule::in(array_keys($estadosInscripcion))],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $inscripcionesGrupo = $registro->inscripciones()->with('participante.usuario:id,name')
            ->when(isset($filtrosInscripcion['q']), fn ($query) => $query->whereHas(
                'participante.usuario', fn ($usuario) => $usuario->where('name', 'like', '%'.$filtrosInscripcion['q'].'%'),
            ))
            ->when($filtrosInscripcion['estado'] ?? null, fn ($query, $estado) => $query->where('estado', $estado))
            ->orderByDesc('id')->paginate(12)->appends($filtrosInscripcion)->fragment('inscripciones-grupo');
        $cancelables = $inscripcionesGrupo->getCollection()->filter(
            fn (Inscripcion $inscripcion) => $inscripciones->puedeCancelar($request->user(), $institucion->id, $inscripcion),
        )->modelKeys();

        $puedeEmitirConstancia = $request->user()->permisosEnInstitucion($institucion->id)->where('clave', 'constancias.emitir')->exists();

        return $vista->with(compact('inscripcionesGrupo', 'estadosInscripcion', 'filtrosInscripcion', 'cancelables', 'puedeEmitirConstancia'));
    }

    public function guardar(Request $request)
    {
        [$institucion, $tipo] = $this->contexto($request);
        $this->oferta->guardar($request->user(), $institucion->id, $tipo, $request->route('registro'), $request->all());

        return redirect()->route('gestion.'.$tipo.'.index', $institucion->id)->with('status', 'Registro guardado correctamente.');
    }

    public function asignarInstructor(AsignarInstructorRequest $request, AsignacionInstructorService $asignaciones): RedirectResponse
    {
        $institucion = $request->attributes->get('institucion_autorizada');
        $grupo = (int) $request->route('registro');
        $asignaciones->asignar($request->user(), $institucion->id, $grupo, (int) $request->validated('instructor_id'));

        return redirect()->route('gestion.grupos.show', [
            $institucion->id, $grupo, 'instructores' => 'asignados',
        ])->with('status', 'Instructor asignado correctamente.');
    }

    public function finalizarInstructor(FinalizarAsignacionInstructorRequest $request, AsignacionInstructorService $asignaciones): RedirectResponse
    {
        $institucion = $request->attributes->get('institucion_autorizada')->id;
        $grupo = (int) $request->route('registro');
        $sustituto = $request->validated('instructor_id');
        $asignaciones->finalizar(
            $request->user(), $institucion, $grupo, (int) $request->route('periodo'),
            $request->validated('motivo_finalizacion'), $sustituto === null ? null : (int) $sustituto,
        );

        return redirect()->route('gestion.grupos.show', [
            $institucion, $grupo, 'instructores' => 'asignados',
        ])->with('status', $sustituto === null ? 'Asignación finalizada correctamente.' : 'Instructor sustituido correctamente.');
    }

    public function publicar(Request $request)
    {
        [$institucion, $tipo] = $this->contexto($request);
        $this->oferta->publicar($request->user(), $institucion->id, $tipo, (int) $request->route('registro'));

        return redirect()->route('gestion.'.$tipo.'.index', $institucion->id)->with('status', 'Transición realizada correctamente.');
    }

    public function desactivar(Request $request): RedirectResponse
    {
        [$institucion, $tipo] = $this->contexto($request);
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'max:4000'],
            'confirmacion' => ['accepted'],
        ], [
            'motivo.required' => 'Escribe el motivo de la desactivación.',
            'motivo.string' => 'El motivo debe ser texto.',
            'motivo.max' => 'El motivo puede tener hasta 4000 caracteres.',
            'confirmacion.accepted' => 'Confirma que deseas desactivar el registro.',
        ]);

        $registro = (int) $request->route('registro');
        $this->oferta->desactivar($request->user(), $institucion->id, $tipo, $registro, $datos['motivo']);

        return redirect()->route('gestion.'.$tipo.'.show', [$institucion->id, $registro])
            ->with('status', 'Registro desactivado correctamente.');
    }
}
