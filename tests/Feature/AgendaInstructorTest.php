<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\GrupoInstructor;
use App\Models\Instructor;
use App\Models\Sesion;
use App\Models\User;
use Tests\Support\ServiceTestCase;

class AgendaInstructorTest extends ServiceTestCase
{
    public function test_consulta_solo_grupos_asignados_y_sesiones_propias_en_la_institucion(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6));
        $cuenta = $this->userWithRole('instructor');
        $instructor = $this->perfil($cuenta);
        $otro = $this->perfil($this->userWithRole('instructor'));
        $this->asignar($this->grupo, $instructor, 'Grupo propio');
        $ajeno = $this->group($this->otraInstitucion);
        $this->asignar($ajeno, $instructor, 'Grupo de otra institución');
        $sinAsignacion = $this->group();
        $sinAsignacion->edicion->forceFill(['modalidad' => 'acompanada'])->save();

        $sesion = $this->sesion($this->grupo, 'Sesión propia', $instructor, 'https://meet.google.com/propia');
        $this->sesion($this->grupo, 'Sesión de otro instructor', $otro, 'https://meet.google.com/ajena');
        $this->sesion($this->grupo, 'Sesión sin responsable', null, 'https://meet.google.com/legado');
        $this->sesion($ajeno, 'Sesión de otra institución', $instructor, 'https://meet.google.com/institucion');
        $this->sesion($sinAsignacion, 'Sesión sin asignación', $instructor, 'https://meet.google.com/sinasignacion');

        $this->actingAs($cuenta)->get('/mi-cuenta')->assertOk()->assertSee('Agenda del instructor');
        $this->get(route('agenda.instituciones'))->assertOk()->assertSee($this->url(), false)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get($this->url())->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Grupo propio')->assertSee('Sesión propia')
            ->assertSee('06/12/2026 12:00')->assertSee('Hora de Ciudad de México')->assertDontSee('America/Mexico_City')
            ->assertSee('https://meet.google.com/propia')->assertSee('referrerpolicy="no-referrer"', false)
            ->assertDontSee('Grupo de otra institución')->assertDontSee('https://meet.google.com/ajena')
            ->assertDontSee('https://meet.google.com/legado')->assertDontSee('https://meet.google.com/institucion')
            ->assertDontSee('https://meet.google.com/sinasignacion');
        $this->get($this->url().'?estado=realizada')->assertOk()->assertDontSee('Sesión propia');
        self::assertArrayNotHasKey('enlace_virtual', $sesion->toArray());
        self::assertSame('18:00', $sesion->fresh()->inicio_at->format('H:i'));
    }

    public function test_revocacion_perfil_pendiente_y_ambito_institucional_restringen_la_agenda(): void
    {
        $cuenta = $this->userWithRole('instructor');
        $instructor = $this->perfil($cuenta);
        $periodo = $this->asignar($this->grupo, $instructor, 'Grupo revocable');
        $this->sesion($this->grupo, 'Sesión reservada', $instructor, 'https://meet.google.com/reservada');

        $this->get($this->url())->assertRedirect('/login');
        $this->grant($this->admin, 'cursos.gestionar');
        $this->actingAs($this->admin)->get($this->url())->assertForbidden();
        $this->actingAs($cuenta)->get(route('agenda.show', $this->otraInstitucion->id))->assertForbidden();
        $instructor->forceFill(['estado_validacion' => 'pendiente'])->save();
        $this->get($this->url())->assertForbidden()->assertDontSee('https://meet.google.com/reservada');
        $instructor->forceFill(['estado_validacion' => 'validado'])->save();
        $periodo->forceFill(['finalizada_at' => now()])->save();
        $this->get($this->url())->assertOk()->assertSee('No tienes grupos asignados')
            ->assertDontSee('Grupo revocable')->assertDontSee('https://meet.google.com/reservada');
        $cuenta->forceFill(['estado_cuenta' => 'inactiva'])->save();
        $this->get($this->url())->assertForbidden();
        $cuenta->forceFill(['estado_cuenta' => 'activa'])->save();
        $cuenta->rolesEnInstitucion($this->institucion->id)->detach();
        $this->get($this->url())->assertForbidden();
    }

    private function perfil(User $cuenta): Instructor
    {
        return $this->record(Instructor::class, [
            'user_id' => $cuenta->id, 'especialidad' => 'Mentoría', 'estado_validacion' => 'validado',
        ]);
    }

    private function asignar(Grupo $grupo, Instructor $instructor, string $codigo): GrupoInstructor
    {
        $grupo->update(['codigo' => $codigo]);
        $grupo->edicion->forceFill(['modalidad' => 'acompanada'])->save();

        return $this->record(GrupoInstructor::class, [
            'grupo_id' => $grupo->id, 'instructor_id' => $instructor->id, 'fecha_asignacion' => now()->subDay(),
        ]);
    }

    private function sesion(Grupo $grupo, string $titulo, ?Instructor $instructor, string $enlace): Sesion
    {
        return $this->record(Sesion::class, [
            'grupo_id' => $grupo->id, 'titulo' => $titulo, 'instructor_id' => $instructor?->id,
            'inicio_at' => now()->setTime(18, 0), 'fin_at' => now()->setTime(19, 0), 'enlace_virtual' => $enlace,
        ]);
    }

    private function url(): string
    {
        return route('agenda.show', $this->institucion->id);
    }
}
