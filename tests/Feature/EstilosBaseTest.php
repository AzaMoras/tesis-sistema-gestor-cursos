<?php

namespace Tests\Feature;

use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\Requisito;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InscripcionPublicaTestCase;

/**
 * Comprobaciones estructurales: marcado generado, hojas enlazadas y reglas declaradas.
 * No miden la apariencia; esta se verifica aparte en un navegador.
 */
final class EstilosBaseTest extends InscripcionPublicaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['operacion.pagos_simulados' => true, 'operacion.requisitos_documentales' => true]);
    }

    public function test_reportes_reutiliza_los_indicadores_y_conserva_la_actualizacion_de_ocupacion(): void
    {
        $this->reserva();
        $xpath = $this->documento($this->personal('reportes.consultar'), $this->gestion('reportes'));

        $this->assertSame(1, $xpath->query('//main/div[@class="gestion"]/h1[normalize-space(.)="Reportes"]')->length);
        $indicadores = '//dl[@class="panel-indicadores"]/div[contains(@class, "panel-indicador")]';
        $this->assertSame(5, $xpath->query($indicadores.'[dt and dd]')->length);
        $this->assertSame(1, $xpath->query('//dd[@data-total-ocupados]')->length);
        $this->assertSame(1, $xpath->query('('.$indicadores.')[2]/dd[@data-total-ocupados]')->length);
        $this->assertSame(1, $xpath->query('//button[@type="button" and @data-actualizar-ocupacion and @hidden]')->length);
        $this->assertSame(1, $xpath->query('//p[@data-estado-ocupacion and @role="status"]')->length);
        $this->assertSame(1, $xpath->query('//a[contains(@href, "/reportes") and contains(., "CSV")]')->length);

        // El mensaje queda fuera de la cabecera flexible para no desplazar el botón.
        $this->assertSame(1, $xpath->query('//div[@class="panel-subcabecera" and .//button[@data-actualizar-ocupacion]]/following-sibling::*[1][self::p and @data-estado-ocupacion]')->length);

        // En pantallas pequeñas el encabezado visible de cada celda se obtiene de data-label.
        $this->assertGreaterThan(0, $xpath->query('//td[@data-label]')->length);
        $this->assertSame(0, $xpath->query('//td[not(@data-label) or @data-label=""]')->length);
        $this->assertStringContainsString('.panel-tabla td[data-label]::before { content: attr(data-label); content: attr(data-label) / ""; }', $this->css('panel-admin'));
        // Los roles explícitos conservan la tabla aunque la hoja cambie display.
        $this->assertSame(0, $xpath->query('//table[not(@role="table")] | //table//tr[not(@role="row")] | //table//th[not(@role="columnheader")] | //table//td[not(@role="cell")]')->length);
    }

    public function test_los_formularios_del_participante_existen_y_enlazan_sus_estilos(): void
    {
        $evidencias = '/cursos/'.$this->curso->id.'/requisitos-de-inscripcion';
        $formularios = '//main//form[contains(concat(" ", @class, " "), " auth-form ")]';
        $this->assertSame(0, $this->documento($this->usuario, $evidencias)->query($formularios)->length);

        $inscripcion = $this->reserva();
        $requisito = Requisito::forceCreate(['institucion_id' => $this->institucion->id, 'nombre' => 'Ejercicio previo',
            'descripcion' => 'Adjunta la resolución.', 'requiere_documento' => true, 'estado' => 'activo']);
        DB::table('curso_requisito')->insert(['curso_id' => $this->curso->id, 'requisito_id' => $requisito->id, 'obligatorio' => true]);

        foreach ([
            '/mis-cursos/'.$inscripcion->id.'/pago-simulado' => [route('pagos.simulados.registrar', $inscripcion), 'input[@type="checkbox" and @name="confirmacion"]'],
            $evidencias => [route('requisitos.entregar', [$this->curso, $requisito]), 'input[@type="file" and @name="evidencia" and @required and @id=//label/@for]'],
        ] as $ruta => [$accion, $campo]) {
            $xpath = $this->documento($this->usuario, $ruta);
            $this->assertSame(1, $xpath->query('//head/link[@rel="stylesheet" and @href="'.asset('css/auth.css').'"]')->length, $ruta);
            $formulario = $formularios.'[@method="POST" and @action="'.$accion.'"]';
            $this->assertSame(1, $xpath->query($formulario)->length, $ruta);
            $this->assertSame(1, $xpath->query($formulario.'//'.$campo)->length, $ruta);
            $this->assertSame(1, $xpath->query($formulario.'//button[@type="submit"]')->length, $ruta);
        }
        $this->assertSame(1, $xpath->query($formularios.'[@enctype="multipart/form-data"]')->length);
    }

    public function test_los_filtros_de_revision_agrupan_etiqueta_y_campo_y_conservan_el_estado(): void
    {
        $inscripcion = $this->reserva();
        Pago::forceCreate(['inscripcion_id' => $inscripcion->id, 'referencia_interna' => Str::uuid()->toString(),
            'metodo' => 'simulado', 'estado' => 'rechazado', 'monto' => '180.00', 'moneda' => 'MXN']);
        foreach (['pagos-simulados' => 'pagos.verificar', 'evidencias-requisitos' => 'requisitos.revisar'] as $seccion => $permiso) {
            $xpath = $this->documento($this->personal($permiso), $this->gestion($seccion).'?estado=rechazado');
            $campo = '//form[@class="gestion-filtros"]/div[label[@for="estado"]]/select[@id="estado" and @name="estado"]';
            $this->assertSame(3, $xpath->query($campo.'/option')->length, $seccion);
            $this->assertSame(1, $xpath->query($campo.'/option[@selected and @value="rechazado"]')->length, $seccion);
        }
    }

    public function test_las_hojas_declaran_la_base_y_excluyen_las_casillas(): void
    {
        $base = $this->css('tesis-ui');
        foreach (['h1, h2, h3, h4) { font-weight: 800;', 'ul:not([class])) { list-style: disc;', 'select, textarea, input:not('] as $regla) {
            $this->assertStringContainsString($regla, $base);
        }

        $formularios = $this->css('auth');
        $this->assertStringContainsString('.auth-form input:not(:where([type="checkbox"],[type="radio"])){width:100%', $formularios);
        $this->assertStringNotContainsString('.auth-form input{', $formularios);
    }

    private function css(string $hoja): string
    {
        return file_get_contents(public_path('css/'.$hoja.'.css'));
    }

    private function documento(User $actor, string $ruta): DOMXPath
    {
        $documento = new DOMDocument;
        @$documento->loadHTML('<?xml encoding="UTF-8">'.$this->actingAs($actor)->get($ruta)->assertOk()->getContent());

        return new DOMXPath($documento);
    }

    private function gestion(string $seccion): string
    {
        return '/gestion/'.$this->institucion->id.'/'.$seccion;
    }

    private function reserva(): Inscripcion
    {
        $this->edicion->forceFill(['precio' => '180.00'])->save();
        $this->actingAs($this->usuario)
            ->post('/cursos/'.$this->curso->id.'/grupos/'.$this->grupo->id.'/reserva-pago', ['confirmacion' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();

        return Inscripcion::sole();
    }

    private function personal(string $clave): User
    {
        $usuario = User::factory()->create(['estado_cuenta' => 'activa']);
        $rol = Rol::where('clave', 'administrador')->first()
            ?? Rol::forceCreate(['clave' => 'administrador', 'nombre' => 'Administrador']);
        $permiso = Permiso::where('clave', $clave)->first()
            ?? Permiso::forceCreate(['clave' => $clave, 'descripcion' => 'Permiso de ensayo']);
        DB::table('rol_permiso')->insertOrIgnore(['rol_id' => $rol->id, 'permiso_id' => $permiso->id]);
        UsuarioRol::forceCreate(['user_id' => $usuario->id, 'rol_id' => $rol->id, 'institucion_id' => $this->institucion->id]);

        return $usuario;
    }
}
