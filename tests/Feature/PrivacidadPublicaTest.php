<?php

namespace Tests\Feature;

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
                self::assertSame(1, $xpath->query('//main[@id="contenido-principal"]//h1[normalize-space(.)="Aviso de privacidad"]')->length);
                self::assertSame(1, $xpath->query('//main//a[@href="'.route('inicio').'" and normalize-space(.)="Volver al inicio"]')->length);
                self::assertSame(1, $xpath->query('//footer//a[@href="'.route('cursos.index').'"]')->length);
                self::assertSame(1, $xpath->query('//nav//button[@data-theme-toggle and not(ancestor::details)]')->length);
            }
        }

        $this->get(route('cursos.index'))->assertOk();
    }
}
