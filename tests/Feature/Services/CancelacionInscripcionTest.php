<?php

namespace Tests\Feature\Services;

use App\Models\Bitacora;
use App\Models\Evaluacion;
use App\Models\Inscripcion;
use App\Models\Instructor;
use App\Models\User;
use App\Services\InscripcionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Support\ServiceTestCase;

class CancelacionInscripcionTest extends ServiceTestCase
{
    public function test_el_propietario_libera_el_ultimo_cupo_y_solo_se_audita_la_primera_cancelacion(): void
    {
        $this->grupo->forceFill(['cupo_maximo' => 1])->save();
        $inscripcion = $this->enrollment(['acceso_inicia_at' => now()->subDay(), 'acceso_vence_at' => now()->addDays(7)]);
        $otro = $this->participant();
        $tercero = $this->participant();
        $service = $this->app->make(InscripcionService::class);
        $this->rejects(fn () => $service->inscribir($otro->usuario, $this->institucion->id, $otro->id, $this->grupo->id), ValidationException::class, 'cupo');

        $cancelada = $this->cancelar($inscripcion, motivo: '  Cambio de horario.  ');
        self::assertSame('cancelada', $cancelada->estado);
        self::assertTrue($cancelada->fecha_cancelacion->eq(now()));
        self::assertTrue($cancelada->fecha_inscripcion->eq($inscripcion->fecha_inscripcion));
        self::assertTrue($cancelada->acceso_inicia_at->eq($inscripcion->acceso_inicia_at));
        self::assertTrue($cancelada->acceso_vence_at->eq($inscripcion->acceso_vence_at));
        $this->assertDatabaseCount('inscripciones', 1);

        $this->travel(1)->minute();
        $this->rejects(fn () => $this->cancelar($inscripcion, motivo: 'Segundo motivo.'), ValidationException::class, 'inscripcion');
        self::assertTrue($inscripcion->fresh()->fecha_cancelacion->eq($cancelada->fecha_cancelacion));
        $auditoria = Bitacora::query()->where('accion', 'inscripciones.cancelar')->sole();
        self::assertSame($this->participante->user_id, $auditoria->usuario_id);
        self::assertSame($this->institucion->id, $auditoria->institucion_id);
        self::assertSame('inscripciones', $auditoria->entidad);
        self::assertSame($inscripcion->id, $auditoria->registro_id);
        self::assertTrue($auditoria->fecha_accion->eq($cancelada->fecha_cancelacion));
        self::assertSame([
            'motivo' => 'Cambio de horario.',
            'estado_anterior' => 'confirmada',
            'estado_nuevo' => 'cancelada',
        ], $auditoria->detalles_json);

        self::assertSame('confirmada', $service->inscribir($otro->usuario, $this->institucion->id, $otro->id, $this->grupo->id)->estado);
        $this->rejects(fn () => $service->inscribir($tercero->usuario, $this->institucion->id, $tercero->id, $this->grupo->id), ValidationException::class, 'cupo');
        $this->assertDatabaseCount('inscripciones', 2);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_el_personal_autorizado_libera_una_reserva_vigente_y_conserva_el_pago_pendiente(): void
    {
        $this->grant($this->admin, 'inscripciones.gestionar');
        $this->grupo->forceFill(['cupo_maximo' => 1])->save();
        $inscripcion = $this->pendingEnrollment();
        $pago = $this->payment($inscripcion)->fresh();
        $otro = $this->participant();
        $service = $this->app->make(InscripcionService::class);
        $this->rejects(fn () => $service->inscribir($otro->usuario, $this->institucion->id, $otro->id, $this->grupo->id), ValidationException::class, 'cupo');

        $cancelada = $this->cancelar($inscripcion, $this->admin);

        self::assertSame('cancelada', $cancelada->estado);
        self::assertNull($cancelada->reserva_vence_at);
        self::assertSame('100.00', $cancelada->precio_acordado);
        self::assertSame($pago->getRawOriginal(), $pago->fresh()->getRawOriginal());
        $this->assertDatabaseCount('pagos', 1);
        $auditoria = Bitacora::query()->where('accion', 'inscripciones.cancelar')->sole();
        self::assertSame($this->admin->id, $auditoria->usuario_id);
        self::assertSame('pendiente_pago', $auditoria->detalles_json['estado_anterior']);
        self::assertSame('pendiente_pago', $service->inscribir($otro->usuario, $this->institucion->id, $otro->id, $this->grupo->id)->estado);
    }

    public function test_autorizacion_exige_cuenta_activa_y_propiedad_o_permiso_en_la_institucion_del_recurso(): void
    {
        $inscripcion = $this->enrollment();
        $otro = $this->participant();
        $externo = $this->userWithRole('administrador', $this->otraInstitucion);
        $privilegioAjeno = $this->userWithRole('coordinador');
        $this->grant($externo, 'inscripciones.gestionar', $this->otraInstitucion);
        $this->assign($privilegioAjeno, 'administrador', $this->otraInstitucion);

        foreach ([$otro->usuario, $externo, $privilegioAjeno] as $actor) {
            $this->rejects(fn () => $this->cancelar($inscripcion, $actor), AuthorizationException::class);
        }
        $service = $this->app->make(InscripcionService::class);
        $this->rejects(fn () => $service->cancelar($externo, $this->otraInstitucion->id, $inscripcion->id, 'Solicitud.'), ModelNotFoundException::class);

        $propietario = $this->participante->usuario;
        User::query()->whereKey($propietario->id)->update(['estado_cuenta' => 'pendiente']);
        $this->rejects(fn () => $this->cancelar($inscripcion, $propietario), AuthorizationException::class);
        self::assertSame('confirmada', $inscripcion->fresh()->estado);
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_un_instructor_con_permiso_solo_gestiona_cancelaciones_en_su_grupo_asignado(): void
    {
        $inscripcion = $this->enrollment();
        $usuario = $this->userWithRole('instructor');
        $this->grant($usuario, 'inscripciones.gestionar', role: 'instructor');
        $instructor = $this->record(Instructor::class, ['user_id' => $usuario->id, 'especialidad' => 'Capacitación virtual',
            'estado_validacion' => 'validado', 'validado_por' => $this->admin->id]);

        $this->rejects(fn () => $this->cancelar($inscripcion, $usuario), AuthorizationException::class);
        $this->record(\App\Models\GrupoInstructor::class, ['instructor_id' => $instructor->id,
            'grupo_id' => $this->grupo->id, 'fecha_asignacion' => now()->subDay()]);

        self::assertSame('cancelada', $this->cancelar($inscripcion, $usuario)->estado);
    }

    public function test_rechaza_estados_invalidos_motivos_vacios_y_motivos_demasiado_largos(): void
    {
        $inscripcion = $this->enrollment(['estado' => 'vencida']);
        $this->rejects(fn () => $this->cancelar($inscripcion), ValidationException::class, 'inscripcion');
        $inscripcion->forceFill(['estado' => 'confirmada'])->save();

        foreach ([" \n\t ", str_repeat('á', 4001)] as $motivo) {
            $this->rejects(fn () => $this->cancelar($inscripcion, motivo: $motivo), ValidationException::class, 'motivo');
        }
        self::assertSame('confirmada', $inscripcion->fresh()->estado);
        self::assertNull($inscripcion->fresh()->fecha_cancelacion);
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_bloquea_cancelaciones_con_historial_academico_o_pagos_ya_revisados(): void
    {
        $academica = $this->enrollment();
        $entrega = $this->submission($academica)->fresh();
        $evaluacion = $this->record(Evaluacion::class, [
            'entrega_id' => $entrega->id, 'calificado_por' => $this->admin->id,
            'calificacion' => '80.00', 'fecha_evaluacion' => now(),
        ])->fresh();
        $pagada = $this->enrollment(['precio_acordado' => '100.00'], participant: $this->participant());
        $pago = $this->payment($pagada, ['estado' => 'verificado', 'verificado_por' => $this->admin->id, 'fecha_pago' => now()])->fresh();

        $this->rejects(fn () => $this->cancelar($academica), ValidationException::class, 'inscripcion');
        $this->rejects(fn () => $this->cancelar($pagada, $pagada->participante->usuario), ValidationException::class, 'inscripcion');
        self::assertSame('confirmada', $academica->fresh()->estado);
        self::assertSame('confirmada', $pagada->fresh()->estado);
        self::assertSame($entrega->getRawOriginal(), $entrega->fresh()->getRawOriginal());
        self::assertSame($evaluacion->getRawOriginal(), $evaluacion->fresh()->getRawOriginal());
        self::assertSame($pago->getRawOriginal(), $pago->fresh()->getRawOriginal());
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_un_fallo_en_bitacora_revierte_la_cancelacion_y_conserva_la_reserva(): void
    {
        $inscripcion = $this->pendingEnrollment()->fresh();
        Event::listen('eloquent.creating: '.Bitacora::class, fn () => throw new RuntimeException('Fallo de bitácora.'));

        $error = $this->rejects(fn () => $this->cancelar($inscripcion), RuntimeException::class);

        self::assertSame('Fallo de bitácora.', $error->getMessage());
        self::assertSame($inscripcion->getRawOriginal(), $inscripcion->fresh()->getRawOriginal());
        $this->assertDatabaseCount('bitacora', 0);
    }

    private function cancelar(Inscripcion $inscripcion, ?User $actor = null, string $motivo = 'Solicitud de cancelación.'): Inscripcion
    {
        return $this->app->make(InscripcionService::class)
            ->cancelar($actor ?? $this->participante->usuario, $this->institucion->id, $inscripcion->id, $motivo);
    }
}
