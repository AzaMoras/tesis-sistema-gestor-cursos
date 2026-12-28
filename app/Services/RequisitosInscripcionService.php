<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\EvidenciaRequisito;
use App\Models\Inactivo;
use App\Models\Institucion;
use App\Models\Participante;
use App\Models\ParticipanteRequisito;
use App\Models\Requisito;
use App\Models\User;
use App\Services\Soporte\AuditoriaService;
use App\Services\Soporte\AutorizacionInstitucional;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class RequisitosInscripcionService
{
    public const REVISAR = 'requisitos.revisar';

    public function __construct(
        private readonly GestionOfertaService $oferta,
        private readonly InscripcionService $inscripciones,
        private readonly AutorizacionInstitucional $acceso,
        private readonly AuditoriaService $auditoria,
        private readonly CatalogoCursosService $catalogo,
        private readonly AcreditacionesInternas $acreditaciones,
    ) {}

    public function cursoEditable(User $actor, int $institucion, int $id): Curso
    {
        $this->oferta->autorizar($actor, $institucion);

        return $this->oferta->consulta('cursos', $institucion)->findOrFail($id);
    }

    public function agregar(User $actor, int $institucion, int $id, array $datos): Requisito
    {
        $this->oferta->autorizar($actor, $institucion);

        return DB::transaction(function () use ($actor, $institucion, $id, $datos): Requisito {
            Institucion::where('estado', 'activa')->whereKey($institucion)->lockForUpdate()->firstOrFail();
            $this->oferta->autorizar($actor, $institucion);
            $curso = $this->oferta->consulta('cursos', $institucion)->lockForUpdate()->findOrFail($id);
            if ($curso->estado === 'inactiva') {
                throw ValidationException::withMessages(['requisito' => 'No puedes añadir requisitos a un curso inactivo.']);
            }
            if ($this->oferta->tieneInscripciones($curso, true)) {
                throw ValidationException::withMessages(['requisito' => 'El curso ya tiene historial de inscripciones. Sus requisitos quedan protegidos.']);
            }
            $grupoOrigen = $datos['grupo_origen_id'] ?? null;
            $moduloOrigen = $datos['modulo_origen_id'] ?? null;
            if (($grupoOrigen !== null && $datos['requiere_documento']) || ($grupoOrigen === null && $moduloOrigen !== null)) {
                throw ValidationException::withMessages(['grupo_origen_id' => 'Selecciona un origen interno sin evidencia documental o usa la revisión de documentos.']);
            }
            if ($grupoOrigen === null && $datos['requiere_documento']) {
                abort_unless(config('operacion.requisitos_documentales') === true, 404);
            }
            if ($grupoOrigen === null && $datos['obligatorio'] && ! $datos['requiere_documento']) {
                throw ValidationException::withMessages(['requiere_documento' => 'Un requisito obligatorio necesita una vía de validación disponible.']);
            }
            $requisito = Requisito::forceCreate([
                'institucion_id' => $institucion, 'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'], 'requiere_documento' => $datos['requiere_documento'], 'estado' => 'activo',
            ]);
            DB::table('curso_requisito')->insert([
                'curso_id' => $curso->id, 'requisito_id' => $requisito->id, 'obligatorio' => $datos['obligatorio'],
            ]);
            $detalles = ['curso_id' => $curso->id];
            if ($grupoOrigen !== null) {
                $detalles += $this->acreditaciones->agregarOrigen($requisito, $curso, $grupoOrigen, $moduloOrigen);
            }
            $this->auditoria->registrar($actor, $institucion, 'requisitos.configurar', $requisito, $detalles);

            return $requisito;
        }, 3);
    }

    public function agregarAlternativa(User $actor, int $institucion, int $curso, int $requisito, array $datos): void
    {
        $this->ampliar($actor, $institucion, $curso, $requisito, 'requisitos.agregar_alternativa', $datos['motivo'],
            fn (Curso $destino, Requisito $registro) => $this->acreditaciones->agregarOrigen(
                $registro, $destino, $datos['grupo_origen_id'], $datos['modulo_origen_id'] ?? null
            ));
    }

    public function autorizarRevisiones(User $actor, int $institucion, int $curso, int $requisito, int $alternativa, array $datos): void
    {
        $this->ampliar($actor, $institucion, $curso, $requisito, 'requisitos.autorizar_revisiones', $datos['motivo'],
            function (Curso $destino, Requisito $registro) use ($alternativa, $datos): array {
                $origen = $registro->internos()->lockForUpdate()->findOrFail($alternativa);
                $nuevas = $this->acreditaciones->autorizarRevisiones($registro, $destino, $origen, $datos['actividad_version_ids']);

                return $nuevas === [] ? [] : ['alternativa_id' => $origen->id, 'versiones' => $nuevas];
            });
    }

    private function ampliar(User $actor, int $institucion, int $curso, int $requisito, string $accion, string $motivo, Closure $operacion): void
    {
        $this->oferta->autorizar($actor, $institucion);
        DB::transaction(function () use ($actor, $institucion, $curso, $requisito, $accion, $motivo, $operacion): void {
            Institucion::where('estado', 'activa')->whereKey($institucion)->lockForUpdate()->firstOrFail();
            $this->oferta->autorizar($actor, $institucion);
            $destino = $this->oferta->consulta('cursos', $institucion)->lockForUpdate()->findOrFail($curso);
            $registro = $destino->requisitos()->where('requisitos.institucion_id', $institucion)
                ->where('requisitos.estado', 'activo')->where('requisitos.requiere_documento', false)
                ->lockForUpdate()->findOrFail($requisito);
            if ($destino->estado === 'inactiva' || ! $registro->internos()->sharedLock()->first()) {
                throw ValidationException::withMessages(['requisito' => 'Solo se pueden ampliar requisitos internos de cursos activos.']);
            }

            $detalles = $operacion($destino, $registro);
            if ($detalles !== []) {
                $this->auditoria->registrar($actor, $institucion, $accion, $registro, [
                    'curso_id' => $destino->id, 'motivo' => $motivo,
                ] + $detalles);
            }
        }, 3);
    }

    public function cursoPublico(User $actor, int $id): Curso
    {
        abort_unless(config('operacion.requisitos_documentales') === true, 404);
        $curso = $this->catalogo->cursos()->findOrFail($id);
        $this->inscripciones->perfilParticipante($actor);
        abort_if(Inactivo::suspensionesDeAcceso($curso->institucion_id, $actor->id)->exists(), 403);

        return $curso;
    }

    public function entregar(User $actor, int $cursoId, int $requisitoId, UploadedFile $archivo): EvidenciaRequisito
    {
        validator(['evidencia' => $archivo], ['evidencia' => ['required', File::types(['pdf', 'jpg', 'jpeg', 'png'])->max(5 * 1024)]])->validate();
        $formato = match ($archivo->getMimeType()) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => throw ValidationException::withMessages(['evidencia' => 'Adjunta un PDF, JPG o PNG.']),
        };
        $ruta = null;
        try {
            return DB::transaction(function () use ($actor, $cursoId, $requisitoId, $archivo, $formato, &$ruta): EvidenciaRequisito {
                $usuario = User::whereKey($actor->id)->where('estado_cuenta', 'activa')->lockForUpdate()->firstOrFail();
                $curso = $this->cursoPublico($usuario, $cursoId);
                $participante = $this->inscripciones->perfilParticipante($usuario, true);
                $requisito = $curso->requisitos()->where('requisitos.institucion_id', $curso->institucion_id)
                    ->where('requisitos.estado', 'activo')->where('requisitos.requiere_documento', true)->findOrFail($requisitoId);
                $llave = ['participante_id' => $participante->id, 'requisito_id' => $requisito->id];
                $anterior = ParticipanteRequisito::where($llave)->lockForUpdate()->first();
                if ($anterior && ($anterior->estado !== 'rechazado'
                    || ($anterior->ruta_evidencia && ! EvidenciaRequisito::where($llave)->where('ruta', $anterior->ruta_evidencia)->exists()))) {
                    throw ValidationException::withMessages(['evidencia' => 'El requisito ya tiene un registro vigente o histórico que debe revisar la institución.']);
                }
                $directorio = 'requisitos/'.$curso->institucion_id.'/'.$participante->id;
                $ruta = Storage::disk('local')->putFileAs($directorio, $archivo, Str::uuid().'.'.$formato);
                if (! $ruta) {
                    throw new RuntimeException('No se pudo guardar la evidencia privada.');
                }
                $evidencia = EvidenciaRequisito::forceCreate($llave + [
                    'curso_id' => $curso->id, 'ruta' => $ruta, 'formato' => $formato, 'bytes' => $archivo->getSize(), 'estado' => 'pendiente',
                ]);
                DB::table('participante_requisito')->updateOrInsert($llave, [
                    'estado' => 'pendiente', 'ruta_evidencia' => $ruta, 'revisado_por' => null, 'fecha_validacion' => null,
                ]);
                $this->auditoria->registrar($actor, $curso->institucion_id, 'requisitos.entregar_evidencia', $evidencia);

                return $evidencia;
            });
        } catch (Throwable $error) {
            if ($ruta && ! EvidenciaRequisito::where('ruta', $ruta)->exists()) {
                Storage::disk('local')->delete($ruta);
            }

            throw $error;
        }
    }

    public function consulta(User $actor, int $institucion): Builder
    {
        abort_unless(config('operacion.requisitos_documentales') === true, 404);
        $this->acceso->usuario($actor, $institucion, self::REVISAR);

        return EvidenciaRequisito::query()->whereHas('curso', fn (Builder $q) => $q->deInstitucion($institucion))
            ->whereHas('requisito', fn (Builder $q) => $q->where('institucion_id', $institucion));
    }

    public function descargar(User $actor, int $institucion, int $id): StreamedResponse
    {
        $evidencia = $this->consulta($actor, $institucion)->findOrFail($id);
        abort_unless(preg_match('/^requisitos\/'.$institucion.'\/'.$evidencia->participante_id.'\/[0-9a-f-]{36}\.(pdf|jpg|png)$/D', $evidencia->ruta)
            && Storage::disk('local')->exists($evidencia->ruta), 404);

        return Storage::disk('local')->download($evidencia->ruta, 'evidencia-'.$evidencia->id.'.'.$evidencia->formato, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function revisar(User $actor, int $institucion, int $id, string $estado, string $motivo): void
    {
        DB::transaction(function () use ($actor, $institucion, $id, $estado, $motivo): void {
            $consulta = $this->consulta($actor, $institucion);
            $referencia = $consulta->findOrFail($id);
            Participante::whereKey($referencia->participante_id)->lockForUpdate()->firstOrFail();
            $evidencia = $consulta->lockForUpdate()->findOrFail($id);
            if ($evidencia->estado === $estado) {
                return;
            }
            $llave = ['participante_id' => $evidencia->participante_id, 'requisito_id' => $evidencia->requisito_id];
            $vigente = ParticipanteRequisito::where($llave)->lockForUpdate()->firstOrFail();
            if ($evidencia->estado !== 'pendiente' || $vigente->ruta_evidencia !== $evidencia->ruta
                || ! in_array($estado, ['validado', 'rechazado'], true)) {
                throw ValidationException::withMessages(['evidencia' => 'La evidencia ya se revisó o dejó de ser la versión vigente.']);
            }
            if (! Storage::disk('local')->exists($evidencia->ruta)) {
                throw ValidationException::withMessages(['evidencia' => 'El archivo no está disponible para revisión.']);
            }
            $evidencia->forceFill(['estado' => $estado, 'revisado_por' => $actor->id, 'motivo_revision' => $motivo, 'revisado_at' => now()])->save();
            DB::table('participante_requisito')->where($llave)->update([
                'estado' => $estado, 'revisado_por' => $actor->id, 'fecha_validacion' => $estado === 'validado' ? now() : null,
            ]);
            $this->auditoria->registrar($actor, $institucion, 'requisitos.revisar_evidencia', $evidencia, ['estado' => $estado]);
        }, 3);
    }
}
