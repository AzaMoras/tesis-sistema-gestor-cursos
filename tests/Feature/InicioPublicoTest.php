<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class InicioPublicoTest extends TestCase
{
    use RefreshDatabase;

    public function test_inicio_es_publico_y_muestra_la_landing_sin_oferta_ficticia(): void
    {
        $this->get(route('inicio'))
            ->assertOk()
            ->assertViewIs('publico.inicio')
            ->assertSee('Aprende algo nuevo.')
            ->assertSee('FORMACIÓN 100 % VIRTUAL')
            ->assertSee('Aula Verde es un proyecto académico para gestionar cursos e inscripciones de capacitación 100 % virtual.')
            ->assertSee('Las instituciones participantes pueden organizar su oferta de cursos en la plataforma.')
            ->assertSee('Todavía no hay cursos publicados.')
            ->assertSee('canales oficiales de contacto')
            ->assertDontSee('Diseño web desde cero')
            ->assertDontSee('64 % completado')
            ->assertSee('href="'.url('/login').'"', false);
    }

    public function test_enlaces_de_la_landing_resuelven_y_sus_anclas_existen(): void
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$this->get('/')->assertOk()->getContent());
        $xpath = new DOMXPath($document);
        $links = $xpath->query('//a[@href and not(starts-with(@href, "mailto:") or starts-with(@href, "tel:"))]');
        self::assertGreaterThan(10, $links->length);

        foreach ($links as $link) {
            $href = $link->getAttribute('href');
            $path = parse_url($href, PHP_URL_PATH) ?: '/';
            self::assertContains($path, ['/', '/cursos', '/login', '/register'], $href);
            $fragment = parse_url($href, PHP_URL_FRAGMENT);
            if ($fragment !== null) {
                self::assertSame(1, $xpath->query('//*[@id="'.$fragment.'"]')->length, $href);
            }
            $this->get($path)->assertOk();
        }
    }

    public function test_contacto_muestra_datos_configurados_con_destinos_validos(): void
    {
        config(['institucional.contacto' => [
            'correo' => 'contacto+prueba@example.test',
            'telefono' => '+1 (202) 555-0100',
            'horario' => 'Lunes, 09:00 a 12:00',
            'zona_horaria' => 'America/Mexico_City',
            'canal_privacidad' => 'Canal <interno> de prueba',
        ]]);

        $this->get(route('inicio'))->assertOk()
            ->assertSee('href="mailto:contacto%2Bprueba@example.test"', false)
            ->assertSee('href="tel:+12025550100"', false)
            ->assertSee('+1 (202) 555-0100')
            ->assertSee('Lunes, 09:00 a 12:00 (America/Mexico_City)')
            ->assertSee('Canal <interno> de prueba')
            ->assertDontSee('Canal <interno> de prueba', false)
            ->assertDontSee('están pendientes de confirmación');
    }

    public function test_contacto_omite_campos_ausentes_y_destinos_invalidos(): void
    {
        config(['institucional.contacto' => [
            'correo' => 'contacto@example.test',
            'telefono' => 'javascript:alert(1)',
            'zona_horaria' => 'America/Mexico_City',
        ]]);

        $this->get(route('inicio'))->assertOk()
            ->assertSee('href="mailto:contacto@example.test"', false)
            ->assertDontSee('href="tel:', false)
            ->assertDontSee('javascript:alert(1)')
            ->assertDontSee('Horario de atención')
            ->assertDontSee('America/Mexico_City')
            ->assertDontSee('Solicitudes de privacidad')
            ->assertSee('Consultar el catálogo')
            ->assertSee('Consultar el proceso');
    }

    public function test_contacto_con_correo_invalido_y_telefono_en_blanco_conserva_la_orientacion(): void
    {
        config([
            'institucional.contacto.correo' => 'javascript:alert(1)',
            'institucional.contacto.telefono' => '   ',
        ]);

        $this->get(route('inicio'))->assertOk()
            ->assertSee('Los canales oficiales de contacto y los horarios de atención institucional están pendientes de confirmación.')
            ->assertDontSee('javascript:alert(1)')
            ->assertDontSee('href="mailto:', false)
            ->assertDontSee('href="tel:', false)
            ->assertSee('Consultar el catálogo')
            ->assertSee('Consultar el proceso');
    }

    public function test_selector_de_tema_esta_fuera_del_menu_y_recursos_existen(): void
    {
        $document = new DOMDocument;
        @$document->loadHTML($this->get('/')->assertOk()->getContent());
        $xpath = new DOMXPath($document);
        $selector = '//button[@data-theme-toggle]';
        self::assertSame(1, $xpath->query($selector)->length);
        self::assertSame(1, $xpath->query($selector.'[@type="button" and @aria-pressed="false" and @hidden and not(@aria-label) and not(ancestor::details)]')->length);
        self::assertSame(1, $xpath->query($selector.'/span[@data-theme-label and normalize-space(.)="Modo oscuro"]')->length);
        self::assertSame(1, $xpath->query($selector.'/*[local-name()="svg" and @aria-hidden="true" and @focusable="false"]')->length);
        self::assertSame(1, $xpath->query('//head/script[@src="'.asset('js/tema-publico.js').'" and not(@defer) and not(@async)]')->length);
        self::assertFileExists(public_path('js/tema-publico.js'));
        self::assertFileExists(public_path('css/tesis-ui.css'));
        self::assertFileExists(public_path('images/estudio-virtual.jpg'));
    }

    public function test_menu_movil_conserva_enlaces_nativos_y_precede_las_acciones_del_encabezado(): void
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$this->get(route('inicio'))->assertOk()->getContent());
        $xpath = new DOMXPath($document);
        $menu = '//nav/details[@data-public-mobile-menu and not(@open)]';
        $acciones = $menu.'/following-sibling::div[@class="header-actions"]';

        self::assertSame(1, $xpath->query($menu.'/summary[@aria-label][not(@tabindex)]')->length);
        self::assertSame(1, $xpath->query($menu.'//a[@href="'.route('inicio').'" and @aria-current="page"]')->length);
        self::assertSame(1, $xpath->query($menu.'//a[@href="'.route('cursos.index').'"]')->length);
        foreach (['como-funciona', 'contacto'] as $fragmento) {
            self::assertSame(1, $xpath->query($menu.'//a[@href="'.route('inicio').'#'.$fragmento.'"]')->length);
            self::assertSame(1, $xpath->query('//main//section[@id="'.$fragmento.'"]')->length);
        }
        foreach (['login', 'register'] as $ruta) {
            self::assertSame(1, $xpath->query($acciones.'//a[@href="'.route($ruta).'"]')->length);
        }
        self::assertSame(1, $xpath->query($acciones.'//button[@data-theme-toggle]')->length);
        self::assertSame(1, $xpath->query('//script[@defer and @src="'.asset('js/navegacion-publica.js').'"]')->length);
        self::assertFileExists(public_path('js/navegacion-publica.js'));
    }

    public function test_demostraciones_publicas_siguen_disponibles(): void
    {
        $this->get('/_demo-tesis')->assertOk()->assertViewIs('tesis.inicio');
        $this->get('/_demo-tesis/cursos')->assertOk()->assertViewIs('tesis.catalogo');
    }

    public function test_acceso_funcional_es_visible_y_separado_del_tema(): void
    {
        $document = new DOMDocument;
        @$document->loadHTML($this->get('/')->assertOk()->getContent());
        $xpath = new DOMXPath($document);

        self::assertSame(0, $xpath->query('//button[@disabled and @aria-describedby="acceso-publico-estado"]')->length);
        self::assertSame(1, $xpath->query('//a[contains(@href, "/login") and not(ancestor::details)]')->length);
    }

    public function test_componente_de_acceso_usa_una_ruta_nominal_cuando_esta_disponible(): void
    {
        // Ruta aislada de esta prueba; no implementa autenticación en la aplicación.
        Route::get('/acceso-prueba', fn () => 'Acceso de prueba')->name('login');
        Route::getRoutes()->refreshNameLookups();

        $this->blade('<x-acceso-publico />')
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('Iniciar sesión')
            ->assertDontSee('disabled')
            ->assertDontSee('Próximamente');
        $this->get(route('login'))->assertOk();
    }

    public function test_paneles_privados_siguen_exigiendo_autenticacion(): void
    {
        foreach (['/_demo-tesis/estudiante', '/_demo-tesis/estudiante/1', '/_demo-tesis/privado', '/_demo-tesis/privado/1'] as $path) {
            $this->get($path)->assertRedirect(route('login'));
            $this->getJson($path)->assertUnauthorized();
        }
    }

    public function test_registro_publico_disponible_y_validado(): void
    {
        $this->get('/register')->assertOk()->assertViewIs('auth.register');
        $this->post('/register', [])->assertSessionHasErrors(['name', 'email', 'password']);
    }

    public function test_navegacion_identifica_inicio_como_pagina_activa(): void
    {
        $response = $this->get(route('inicio'))->assertOk();
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new DOMXPath($document);

        $activo = 'contains(concat(" ", normalize-space(@class), " "), " is-active ")';

        foreach (['desktop-links', 'mobile-links'] as $grupo) {
            $enlaces = '//nav//div[@class="'.$grupo.'"]//a';
            $inicio = $enlaces.'[@href="'.route('inicio').'"]';
            self::assertSame(1, $xpath->query($inicio)->length, $grupo);
            self::assertSame(1, $xpath->query($inicio.'[@aria-current="page" and '.$activo.']')->length, $grupo);
            self::assertSame(0, $xpath->query($enlaces.'[@href!="'.route('inicio').'" and (@aria-current or '.$activo.')]')->length, $grupo);
            self::assertSame(1, $xpath->query($enlaces.'[@href="'.route('cursos.index').'"]')->length, $grupo);
        }

        $catalogo = '//footer//ul[@class="footer-links"]/li/a[@href="'.route('cursos.index').'"]';
        self::assertSame(1, $xpath->query($catalogo.'[not(@aria-current) and not('.$activo.')]')->length);
    }

    public function test_inicio_organiza_modalidades_pasos_y_orientacion_en_secciones(): void
    {
        $response = $this->get(route('inicio'))->assertOk();
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new DOMXPath($document);

        foreach (['modalidades', 'beneficios', 'como-funciona', 'cursos', 'contacto'] as $id) {
            $seccion = $xpath->query('//main//section[@id="'.$id.'"]');
            self::assertSame(1, $seccion->length, $id);
            $titulo = $seccion->item(0)->getAttribute('aria-labelledby');
            self::assertSame(1, $xpath->query('.//h2[@id="'.$titulo.'"]', $seccion->item(0))->length, $id);
        }

        $modalidades = $xpath->query('//section[@id="modalidades"]//article/h3');
        self::assertSame(2, $modalidades->length);
        self::assertSame('Aprendizaje autogestionado', $modalidades->item(0)->textContent);
        self::assertSame('Con instructor', $modalidades->item(1)->textContent);
        self::assertStringContainsString('según las fechas y condiciones del curso', $modalidades->item(0)->parentNode->textContent);
        self::assertStringContainsString('cuando se programen, dependen de cada edición', $modalidades->item(1)->parentNode->textContent);

        $pasos = $xpath->query('//section[@id="como-funciona"]//ol/li/h3');
        self::assertSame(4, $pasos->length);
        foreach (['Explora los cursos', 'Accede a tu cuenta', 'Confirma tu inscripción', 'Comienza a aprender'] as $indice => $titulo) {
            self::assertSame($titulo, $pasos->item($indice)->textContent);
        }
        self::assertSame(
            'Cuando el aula esté disponible, ábrela desde Mis cursos para consultar los módulos y sus materiales externos.',
            $xpath->evaluate('string(//section[@id="como-funciona"]//ol/li[last()]/p)')
        );

        $contacto = '//section[@id="contacto"]';
        self::assertSame(1, $xpath->query('//*[@id="contacto"]')->length);
        self::assertStringContainsString(
            'Los canales oficiales de contacto y los horarios de atención institucional están pendientes de confirmación.',
            $xpath->evaluate('normalize-space('.$contacto.')')
        );
        self::assertSame(0, $xpath->query($contacto.'//form')->length);
        // Mientras el bloque muestra el aviso de datos pendientes, no ofrece canales de atención.
        self::assertSame(0, $xpath->query($contacto.'//a[starts-with(@href, "mailto:") or starts-with(@href, "tel:")]')->length);
        self::assertSame(1, $xpath->query($contacto.'//a[@href="'.route('cursos.index').'"]')->length);
        self::assertSame(1, $xpath->query($contacto.'//a[@href="#como-funciona"]')->length);
        self::assertSame(1, $xpath->query('//nav//div[@class="desktop-links"]/a[@href="'.route('inicio').'#contacto"]')->length);
        self::assertSame(1, $xpath->query('//footer//a[@href="'.route('inicio').'#contacto"]')->length);
    }
}
