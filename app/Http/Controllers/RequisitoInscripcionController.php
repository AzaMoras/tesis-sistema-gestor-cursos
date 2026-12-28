<?php

namespace App\Http\Controllers;

use App\Models\ActividadVersion;
use App\Models\EvidenciaRequisito;
use App\Models\Institucion;
use App\Services\AcreditacionesInternas;
use App\Services\RequisitosInscripcionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class RequisitoInscripcionController extends Controller
{
    public function __construct(private readonly RequisitosInscripcionService $servicio) {}

    public function configurar(Request $request, Institucion $institucion, int $curso, AcreditacionesInternas $acreditaciones): View
    {
        $registro = $this->servicio->cursoEditable($request->user(), $institucion->id, $curso);
        $registro->load(['requisitos' => fn ($consulta) => $consulta
            ->where('requisitos.institucion_id', $institucion->id)
            ->withCount(['cursos' => fn ($cursos) => $cursos->withTrashed()])
            ->with([
                'internos.grupo.edicion' => fn ($edicion) => $edicion->withTrashed(),
                'internos.grupo.edicion.curso' => fn ($origen) => $origen->withTrashed()->deInstitucion($institucion->id),
                'internos.modulo',
                'internos.versiones.actividad',
            ])]);
        $actividades = $registro->requisitos->flatMap->internos->flatMap->versiones->pluck('actividad_id')->unique();
        $revisiones = ActividadVersion::whereIn('actividad_id', $actividades)->where('publicada_at', '<=', now())
            ->orderBy('publicada_at')->orderBy('id')->get(['id', 'actividad_id', 'publicada_at'])->groupBy('actividad_id');

        return view('gestion.requisitos-curso', [
            'institucion' => $institucion,
            'curso' => $registro,
            'gruposOrigen' => $acreditaciones->gruposConfigurables($registro),
            'revisiones' => $revisiones,
        ]);
    }

    public function agregar(Request $request, Institucion $institucion, int $curso): RedirectResponse
    {
        $this->servicio->cursoEditable($request->user(), $institucion->id, $curso);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:160'],
            'descripcion' => ['required', 'string', 'max:4000'],
            'requiere_documento' => ['required', 'boolean'],
            'obligatorio' => ['required', 'boolean'],
            'grupo_origen_id' => ['nullable', 'integer', 'min:1'],
            'modulo_origen_id' => ['nullable', 'integer', 'min:1'],
            'requisito_id' => ['prohibited'],
            'actividad_version_ids' => ['prohibited'],
        ]);
        $this->servicio->agregar($request->user(), $institucion->id, $curso, $datos);

        return redirect()->route('gestion.requisitos.curso', [$institucion, $curso])->with('status', 'Requisito incorporado al curso.');
    }

    public function agregarAlternativa(Request $request, Institucion $institucion, int $curso, int $requisito): RedirectResponse
    {
        $this->servicio->cursoEditable($request->user(), $institucion->id, $curso);
        $datos = $request->validate([
            'grupo_origen_id' => ['required', 'integer', 'min:1'],
            'modulo_origen_id' => ['nullable', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:4000'],
        ]);
        $this->servicio->agregarAlternativa($request->user(), $institucion->id, $curso, $requisito, $datos);

        return redirect()->route('gestion.requisitos.curso', [$institucion, $curso])->with('status', 'Alternativa autorizada.');
    }

    public function autorizarRevisiones(Request $request, Institucion $institucion, int $curso, int $requisito, int $alternativa): RedirectResponse
    {
        $this->servicio->cursoEditable($request->user(), $institucion->id, $curso);
        $datos = $request->validate([
            'actividad_version_ids' => ['required', 'array', 'list'],
            'actividad_version_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'motivo' => ['required', 'string', 'max:4000'],
        ]);
        $this->servicio->autorizarRevisiones($request->user(), $institucion->id, $curso, $requisito, $alternativa, $datos);

        return redirect()->route('gestion.requisitos.curso', [$institucion, $curso])->with('status', 'Revisiones compatibles guardadas.');
    }

    public function propios(Request $request, int $curso): View
    {
        $registro = $this->servicio->cursoPublico($request->user(), $curso);
        $requisitos = $registro->requisitos()->where('requisitos.institucion_id', $registro->institucion_id)
            ->where('requisitos.estado', 'activo')->where('requisitos.requiere_documento', true)->get();
        $evidencias = EvidenciaRequisito::where('participante_id', $request->user()->participante->id)
            ->where('curso_id', $curso)->whereIn('requisito_id', $requisitos->modelKeys())->latest('id')->get()->groupBy('requisito_id');

        return view('participante.requisitos-curso', ['curso' => $registro, 'requisitos' => $requisitos, 'evidencias' => $evidencias]);
    }

    public function entregar(Request $request, int $curso, int $requisito): RedirectResponse
    {
        $this->servicio->cursoPublico($request->user(), $curso);
        $datos = $request->validate(['evidencia' => ['required', 'file']]);
        $this->servicio->entregar($request->user(), $curso, $requisito, $datos['evidencia']);

        return redirect()->route('requisitos.propios', $curso)->with('status', 'Evidencia registrada para revisión.');
    }

    public function revisarListado(Request $request, Institucion $institucion): View
    {
        $consulta = $this->servicio->consulta($request->user(), $institucion->id);
        $filtros = $request->validate(['estado' => ['nullable', Rule::in(['pendiente', 'validado', 'rechazado'])]]);
        $estado = $filtros['estado'] ?? 'pendiente';
        $evidencias = $consulta->where('estado', $estado)->with(['curso', 'requisito'])->latest('id')->paginate(15)->withQueryString();

        return view('gestion.revisar-requisitos', compact('institucion', 'evidencias', 'estado'));
    }

    public function descargar(Request $request, Institucion $institucion, int $evidencia): StreamedResponse
    {
        return $this->servicio->descargar($request->user(), $institucion->id, $evidencia);
    }

    public function revisar(Request $request, Institucion $institucion, int $evidencia): RedirectResponse
    {
        $this->servicio->consulta($request->user(), $institucion->id)->findOrFail($evidencia);
        $datos = $request->validate([
            'estado' => ['required', Rule::in(['validado', 'rechazado'])],
            'motivo' => ['required', 'string', 'max:4000'],
            'confirmacion' => ['required', 'accepted'],
        ]);
        $this->servicio->revisar($request->user(), $institucion->id, $evidencia, $datos['estado'], $datos['motivo']);

        return redirect()->route('gestion.requisitos.evidencias', $institucion)->with('status', 'Revisión registrada.');
    }
}
