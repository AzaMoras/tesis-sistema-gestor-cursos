<?php

namespace App\Http\Controllers;

use App\Models\Entrega;
use App\Services\ActividadesAcademicas;
use App\Services\ConstanciaService;
use App\Services\EvaluacionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Symfony\Component\HttpFoundation\Response;

final class ActividadesAcademicasController extends Controller
{
    public function __construct(private ActividadesAcademicas $academico) {}

    public function gestion(Request $request, int $institucion, int $grupo): Response
    {
        $contexto = $this->academico->contexto($request->user(), $institucion, $grupo);
        $actividades = $this->academico->consulta($contexto['grupo'])->with(['modulo', 'versionPublicada'])
            ->when($request->filled('q'), function ($consulta) use ($request) {
                $filtros = $request->validate(['q' => ['required', 'string', 'max:180']]);

                $busqueda = '%'.$filtros['q'].'%';

                return $consulta->where(fn ($actividad) => $actividad
                    ->whereHas('versionPublicada', fn ($version) => $version->where('titulo', 'like', $busqueda))
                    ->orWhere(fn ($original) => $original->doesntHave('versionPublicada')->where('titulo', 'like', $busqueda)));
            })->latest('id')->paginate(15)->withQueryString();
        $borrador = $request->filled('editar') && $contexto['gestiona']
            ? $this->academico->consulta($contexto['grupo'])->whereIn('estado', ['borrador_academico', 'publicada'])
                ->with(['versionPublicada', 'versionBorrador'])->findOrFail(
                $request->validate(['editar' => ['required', 'integer', 'min:1']])['editar']
            ) : null;

        return $this->vista('academico.actividades', $contexto + compact('institucion', 'actividades', 'borrador'));
    }

    public function guardar(Request $request, int $institucion, int $grupo, ?int $actividad = null): RedirectResponse
    {
        $this->academico->contexto($request->user(), $institucion, $grupo);
        $datos = $request->validate([
            'modulo_id' => ['required', 'integer', 'min:1'], 'titulo' => ['required', 'string', 'max:180'],
            'instrucciones' => ['required', 'string', 'max:10000'], 'criterios' => ['nullable', 'string', 'max:4000'],
            'tipo' => ['required', Rule::in(array_keys(ActividadesAcademicas::TIPOS))],
            'formato' => ['required', Rule::in(['texto', 'enlace', 'archivo', 'cuestionario'])],
            'intentos' => ['nullable', 'integer', 'between:1,3'],
            'minutos' => ['nullable', 'integer', 'between:1,180'],
            'plazo_dias' => ['nullable', 'integer', 'between:1,365'],
            'obligatoria' => ['nullable', 'boolean'],
            'version_base' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);
        if ($datos['formato'] === 'cuestionario') {
            $preguntas = collect($request->validate(['preguntas' => ['required', 'array', 'list', 'max:10']])['preguntas'])
                ->filter(fn ($pregunta) => is_array($pregunta) && filled($pregunta['enunciado'] ?? null))->values()->all();
            $datos['preguntas'] = $this->academico->validarPreguntas($preguntas);
        }
        $this->academico->guardar($request->user(), $institucion, $grupo, $actividad, $datos);

        return redirect()->route('academico.actividades', [$institucion, $grupo])->with('status',
            isset($datos['version_base']) ? 'Nueva versión publicada.' : 'Borrador guardado.');
    }

    public function cambiar(Request $request, int $institucion, int $grupo, int $actividad, string $accion): RedirectResponse
    {
        $this->academico->cambiarEstado($request->user(), $institucion, $grupo, $actividad, $accion);

        return redirect()->route('academico.actividades', [$institucion, $grupo])->with('status', 'Estado actualizado.');
    }

    public function entregas(Request $request, int $institucion, int $grupo, int $actividad): Response
    {
        $contexto = $this->academico->contexto($request->user(), $institucion, $grupo);
        abort_unless($contexto['califica'], 403);
        $actividad = $this->academico->consulta($contexto['grupo'])->findOrFail($actividad);
        $entregas = $actividad->entregas()->whereHas('inscripcion', fn ($consulta) => $consulta->where('grupo_id', $grupo))
            ->with(['evaluacion', 'versionActividad', 'inscripcion.participante.usuario:id,name'])->latest('id')->paginate(15);

        return $this->vista('academico.entregas', $contexto + compact('institucion', 'actividad', 'entregas'));
    }

    public function calificar(Request $request, int $institucion, int $grupo, int $actividad, int $entrega, EvaluacionService $evaluaciones): RedirectResponse
    {
        $this->entregaPersonal($request, $institucion, $grupo, $actividad, $entrega);
        $datos = $request->validate(['calificacion' => ['required', 'decimal:0,2', 'between:0,100'], 'retroalimentacion' => ['nullable', 'string', 'max:4000']]);
        $evaluaciones->registrar($request->user(), $institucion, $entrega, (string) $datos['calificacion'], $datos['retroalimentacion'] ?? null);

        return redirect()->route('academico.entregas', [$institucion, $grupo, $actividad])->with('status', 'Resultado guardado.');
    }

    public function participante(Request $request, int $inscripcion, ConstanciaService $constancias): Response
    {
        $inscripcion = $this->academico->inscripcionPropia($request->user(), $inscripcion);
        $actividades = $this->academico->consulta($inscripcion->grupo)->with(['modulo', 'versionPublicada'])
            ->where(fn ($consulta) => $consulta->where('estado', 'publicada')
                ->orWhere(fn ($historial) => $historial->where('estado', 'archivada')->whereHas('entregas', fn ($entregas) => $entregas->where('inscripcion_id', $inscripcion->id))))
            ->latest('id')->paginate(8);
        $entregas = $inscripcion->entregas()->whereIn('actividad_id', $actividades->getCollection()->modelKeys())
            ->with(['evaluacion', 'versionActividad'])->latest('numero_intento')->get()->groupBy('actividad_id');
        $avance = $constancias->avance($inscripcion);
        $vigente = $inscripcion->estado === 'confirmada' && $inscripcion->fecha_cancelacion === null
            && $inscripcion->acceso_inicia_at?->lte(now())
            && ($inscripcion->acceso_vence_at === null || $inscripcion->acceso_vence_at->gt(now()));

        return $this->vista('participante.actividades', compact('inscripcion', 'actividades', 'entregas', 'vigente', 'avance'));
    }

    public function entregar(Request $request, int $inscripcion, int $actividad): RedirectResponse
    {
        $datos = $request->validate([
            'respuesta' => ['nullable', 'string', 'max:20000'],
            'archivo' => ['nullable', File::types(['pdf', 'jpg', 'jpeg', 'png'])->max('5mb')],
            'intento_id' => ['required', 'integer', 'min:1'],
            'opciones' => ['nullable', 'array', 'max:10'],
            'opciones.*' => ['required', 'integer', 'between:1,3'],
        ]);
        $this->academico->entregar($request->user(), $inscripcion, $actividad, (int) $datos['intento_id'],
            $datos['respuesta'] ?? null, $datos['archivo'] ?? null, $datos['opciones'] ?? []);

        return redirect()->route('aula.actividades', $inscripcion)->with('status', 'Entrega recibida.');
    }

    public function iniciar(Request $request, int $inscripcion, int $actividad): RedirectResponse
    {
        $this->academico->iniciar($request->user(), $inscripcion, $actividad);

        return redirect()->route('aula.actividades', $inscripcion);
    }

    public function descargarPersonal(Request $request, int $institucion, int $grupo, int $actividad, int $entrega): Response
    {
        return $this->descargar($this->entregaPersonal($request, $institucion, $grupo, $actividad, $entrega));
    }

    public function descargarPropia(Request $request, int $inscripcion, int $entrega): Response
    {
        $propia = $this->academico->inscripcionPropia($request->user(), $inscripcion);

        return $this->descargar($propia->entregas()->findOrFail($entrega));
    }

    public function emitir(Request $request, int $institucion, int $grupo, int $inscripcion, ConstanciaService $constancias): RedirectResponse
    {
        $constancias->emitir($request->user(), $institucion, $grupo, $inscripcion);

        $puedeVerGrupo = $request->user()->permisosEnInstitucion($institucion)
            ->where('permisos.clave', 'cursos.gestionar')->exists();
        $destino = $puedeVerGrupo ? route('gestion.grupos.show', [$institucion, $grupo]) : route('cuenta');

        return redirect()->to($destino)->with('status', 'Constancia interna emitida.');
    }

    public function constancia(Request $request, int $inscripcion, ConstanciaService $constancias): Response
    {
        $propia = $this->academico->inscripcionPropia($request->user(), $inscripcion);
        $constancia = $constancias->obtenerExistente($request->user(), $propia->grupo->edicion->curso->institucion_id, $inscripcion);
        $ruta = $constancia?->ruta_pdf;
        abort_unless($constancia?->estado === 'emitida' && preg_match('~^constancias/[a-f0-9-]+\.pdf$~D', $ruta)
            && Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->download($ruta, $constancia->folio.'.pdf', [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function entregaPersonal(Request $request, int $institucion, int $grupo, int $actividad, int $entrega): Entrega
    {
        $contexto = $this->academico->contexto($request->user(), $institucion, $grupo);
        abort_unless($contexto['califica'], 403);
        $actividad = $this->academico->consulta($contexto['grupo'])->findOrFail($actividad);

        return $actividad->entregas()->whereHas('inscripcion', fn ($consulta) => $consulta->where('grupo_id', $grupo))->findOrFail($entrega);
    }

    private function descargar(Entrega $entrega): Response
    {
        $ruta = $entrega->ruta_evidencia;
        abort_unless($ruta && preg_match('~^entregas-academicas/[A-Za-z0-9]+\.(pdf|jpg|jpeg|png)$~D', $ruta)
            && Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->download($ruta, 'evidencia-'.basename($ruta), [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function vista(string $vista, array $datos): Response
    {
        return response()->view($vista, $datos)->header('Cache-Control', 'private, no-store');
    }
}
