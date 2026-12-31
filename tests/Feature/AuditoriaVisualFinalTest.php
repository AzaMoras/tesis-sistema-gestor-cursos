<?php

namespace Tests\Feature;

use App\Models\Instructor;
use App\Models\Sesion;
use App\Services\SuperadministradoresService;
use Tests\Support\ServiceTestCase;

/**
 * Verificaciones de regresión para la Issue #37 (auditoría visual y accesibilidad final).
 */
final class AuditoriaVisualFinalTest extends ServiceTestCase
{
    public function test_componente_sesion_virtual_respeta_jerarquia_de_encabezados(): void
    {
        $mentor = $this->userWithRole('instructor');
        $perfil = $this->record(Instructor::class, [
            'user_id' => $mentor->id,
            'estado_validacion' => 'validado',
            'especialidad' => 'Mentoría',
        ]);
        $sesion = $this->record(Sesion::class, [
            'grupo_id' => $this->grupo->id,
            'instructor_id' => $perfil->id,
            'titulo' => 'Sesión de bienvenida',
            'estado' => 'programada',
            'inicio_at' => now()->addDay(),
            'fin_at' => now()->addDay()->addHour(),
            'enlace_virtual' => 'https://meet.example.com/sesion-37',
        ]);

        $porDefecto = $this->blade('<x-sesion-virtual :sesion="$sesion" />', ['sesion' => $sesion]);
        $porDefecto->assertSee('<h3>Sesión de bienvenida</h3>', false);

        $nivelDos = $this->blade('<x-sesion-virtual :sesion="$sesion" :nivel-encabezado="2" />', ['sesion' => $sesion]);
        $nivelDos->assertSee('<h2>Sesión de bienvenida</h2>', false);
        $nivelDos->assertDontSee('<h3>Sesión de bienvenida</h3>', false);
    }

    public function test_pie_publico_refleja_inscripciones_gratuitas_y_pago_simulado(): void
    {
        $vista = $this->blade("@include('partials.pie-publico')");
        $vista->assertDontSee('solo se admiten inscripciones gratuitas habilitadas');
        $vista->assertSee('inscripción gratuita o con pago simulado');
    }

    public function test_layout_panel_incluye_clase_logout_button_y_controles_tema(): void
    {
        $clave = 'Aa1!'.bin2hex(random_bytes(16));
        $superadmin = app(SuperadministradoresService::class)
            ->inicializar('Super Admin 37', 'super37@example.test', $clave, $clave);

        $respuesta = $this->actingAs($superadmin)->get(route('superadministracion.inicio'));
        $respuesta->assertOk();
        $respuesta->assertSee('class="btn btn-outline logout-button"', false);
        $respuesta->assertSee('class="btn btn-outline panel-tema"', false);
    }

    public function test_tablas_moviles_ocultan_etiquetas_duplicadas_a_lectores_de_pantalla(): void
    {
        $clave = 'Aa1!'.bin2hex(random_bytes(16));
        $superadmin = app(SuperadministradoresService::class)
            ->inicializar('Super Admin Tabla 37', 'supertabla37@example.test', $clave, $clave);

        $respuesta = $this->actingAs($superadmin)->get(route('superadministracion.cuentas.index'));
        $respuesta->assertOk();
        $respuesta->assertSee('<span class="panel-columna" aria-hidden="true">', false);
        $respuesta->assertDontSee('<span class="panel-columna">', false);
    }

    public function test_hojas_de_estilo_contienen_correcciones_issue_37(): void
    {
        $aula = file_get_contents(public_path('css/aula.css'));
        $this->assertNotFalse($aula);
        $this->assertStringContainsString('.aula-migas a,.aula-pie a,.aula>nav a{display:inline-flex;align-items:center;min-height:24px}', $aula);
        $this->assertStringContainsString('.aula>p,.aula-modulo p{margin-block:10px}', $aula);

        $catalogo = file_get_contents(public_path('css/catalogo.css'));
        $this->assertNotFalse($catalogo);
        $this->assertStringContainsString('.catalogo-contenido > :is(p, h2, ul, form) { margin-block: 14px; }', $catalogo);

        $panel = file_get_contents(public_path('css/panel-admin.css'));
        $this->assertNotFalse($panel);
        $this->assertStringContainsString('flex: 0 0 20px; width: 20px; height: 20px; min-height: 20px;', $panel);
        $this->assertStringContainsString('.panel-cabecera .panel-tema { min-width: 144px; justify-content: center; }', $panel);
        $this->assertStringContainsString('.panel-cabecera .panel-tema { min-width: 96px; padding-inline: 8px; gap: 5px; font-size: .82rem; }', $panel);
    }
}
