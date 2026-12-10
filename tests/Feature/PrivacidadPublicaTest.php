<?php

namespace Tests\Feature;

use App\Models\CategoriaCurso;
use App\Models\Curso;
use App\Models\Institucion;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacidadPublicaTest extends TestCase
{
    use RefreshDatabase;

    public function test_aviso_deshabilitado_no_expone_borrador_ni_enlaces_publicos(): void
    {
        self::assertFalse(config('institucional.privacidad.habilitado'));

        $this->get('/aviso-de-privacidad')->assertNotFound()
            ->assertDontSee('pendiente de revisión y aprobación institucional');

        foreach (['inicio', 'cursos.index', 'register', 'login'] as $pagina) {
            $this->get(route($pagina))->assertOk()
                ->assertDontSee('href="'.route('privacidad').'"', false);
        }
    }

    public function test_aviso_habilitado_usa_el_layout_y_marca_su_ruta_actual(): void
    {
        config(['institucional.privacidad.habilitado' => true]);

        foreach (['inicio', 'privacidad'] as $pagina) {
            $respuesta = $this->get(route($pagina))->assertOk();
            $documento = new DOMDocument;
            @$documento->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent());
            $xpath = new DOMXPath($documento);
            $activo = 'contains(concat(" ", normalize-space(@class), " "), " is-active ")';

            foreach (['//nav/div[@class="desktop-links"]', '//nav/details/div[@class="mobile-links"]', '//footer'] as $ubicacion) {
                $enlace = $ubicacion.'//a[@href="'.route('privacidad').'"]';
                self::assertSame(1, $xpath->query($enlace)->length, $ubicacion);
                $estado = $pagina === 'privacidad'
                    ? '[@aria-current="page" and '.$activo.']'
                    : '[not(@aria-current) and not('.$activo.')]';
                self::assertSame(1, $xpath->query($enlace.$estado)->length, $ubicacion);
            }

            if ($pagina === 'privacidad') {
                $respuesta->assertViewIs('publico.privacidad')
                    ->assertSee('El contenido del aviso de privacidad está pendiente de revisión y aprobación institucional.');
                self::assertSame(1, $xpath->query('//h1')->length);
                self::assertSame(1, $xpath->query('//main')->length);
                self::assertSame(1, $xpath->query('//main[@id="contenido-principal"]//h1[normalize-space(.)="Aviso de privacidad"]')->length);
                self::assertSame(1, $xpath->query('//main//a[@href="'.route('inicio').'" and normalize-space(.)="Volver al inicio"]')->length);
                self::assertSame(1, $xpath->query('//footer//a[@href="'.route('cursos.index').'"]')->length);
                self::assertSame(1, $xpath->query('//nav//button[@data-theme-toggle and not(ancestor::details)]')->length);
            }
        }

        $this->get(route('cursos.index'))->assertOk();
    }

    public function test_navegacion_compartida_enlaza_al_contacto_y_respeta_el_estado_de_cada_pagina(): void
    {
        $institucion = new Institucion;
        $institucion->forceFill(['nombre' => 'Institución de prueba', 'slug' => 'navegacion', 'estado' => 'activa'])->save();
        $categoria = new CategoriaCurso;
        $categoria->forceFill(['institucion_id' => $institucion->id, 'nombre' => 'Categoría de prueba', 'slug' => 'navegacion', 'estado' => 'activa'])->save();
        $curso = new Curso;
        $curso->forceFill([
            'institucion_id' => $institucion->id,
            'categoria_id' => $categoria->id,
            'titulo' => 'Curso de prueba',
            'descripcion' => 'Descripción de prueba',
            'objetivos' => 'Objetivos de prueba',
            'estado' => 'publicado',
        ])->save();

        config(['institucional.privacidad.habilitado' => true]);

        $inicio = route('inicio');
        $catalogo = route('cursos.index');
        $privacidad = route('privacidad');
        $detalle = route('cursos.show', $curso);
        $paginas = [
            $catalogo => $catalogo,
            $detalle => null,
            route('register') => null,
            route('login') => null,
            $privacidad => $privacidad,
        ];

        foreach ($paginas as $url => $actual) {
            $respuesta = $this->get($url)->assertOk();
            if ($url === $catalogo) {
                $respuesta->assertSee('href="'.$detalle.'"', false);
            }
            $documento = new DOMDocument;
            @$documento->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent());
            $xpath = new DOMXPath($documento);

            foreach (['//nav/div[@class="desktop-links"]', '//nav/details/div[@class="mobile-links"]', '//footer'] as $ubicacion) {
                $enlaces = $ubicacion.'//a';
                foreach ([$inicio.'#contacto', $catalogo, $privacidad] as $destino) {
                    self::assertSame(1, $xpath->query($enlaces.'[@href="'.$destino.'"]')->length, $url.' '.$ubicacion.' '.$destino);
                }
                $marcados = $xpath->query($enlaces.'[@aria-current]');
                self::assertSame($actual === null ? 0 : 1, $marcados->length, $url.' '.$ubicacion);
                if ($actual !== null) {
                    self::assertSame($actual, $marcados->item(0)->getAttribute('href'));
                    self::assertSame('page', $marcados->item(0)->getAttribute('aria-current'));
                }
            }
        }
    }

    public function test_sesion_autenticada_no_elude_la_disponibilidad_del_aviso(): void
    {
        $this->actingAs(User::factory()->create(['estado_cuenta' => 'activa']));
        $aviso = route('privacidad');
        $borrador = 'pendiente de revisión y aprobación institucional';

        $this->get($aviso)->assertNotFound()->assertDontSee($borrador);
        $this->get(route('inicio'))->assertOk()->assertDontSee('href="'.$aviso.'"', false);

        config(['institucional.privacidad.habilitado' => true]);
        $this->get($aviso)->assertOk()->assertViewIs('publico.privacidad')->assertSee($borrador);

        config(['institucional.privacidad.habilitado' => false]);
        $this->get($aviso)->assertNotFound()->assertDontSee($borrador);
        $this->get(route('inicio'))->assertOk()
            ->assertDontSee('href="'.$aviso.'"', false)
            ->assertSee('href="'.route('inicio').'#contacto"', false)
            ->assertSee('href="'.route('cursos.index').'"', false);
    }
}
