<?php

namespace Tests\Feature;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class VistasDemoTesisTest extends TestCase
{
    public function test_prototipos_disponibles_fuera_de_produccion(): void
    {
        self::assertTrue(config('operacion.vistas_demo_tesis'));
        self::assertSame([
            '_demo-tesis',
            '_demo-tesis/cursos',
            '_demo-tesis/estudiante/{institucion?}',
            '_demo-tesis/privado/{institucion?}',
        ], $this->rutasRegistradas());
        $this->get('/_demo-tesis')->assertOk();
    }

    public function test_prototipos_no_se_registran_si_estan_deshabilitados(): void
    {
        config(['operacion.vistas_demo_tesis' => false]);

        self::assertSame([], $this->rutasRegistradas());
    }

    public function test_configuracion_deshabilita_por_defecto_en_produccion_y_respeta_la_indicacion_expresa(): void
    {
        $casos = [
            [['APP_ENV' => 'production'], false],
            [['APP_ENV' => 'production', 'TESIS_VISTAS_DEMO_ENABLED' => 'true'], true],
            [['APP_ENV' => 'local'], true],
            [['APP_ENV' => 'testing', 'TESIS_VISTAS_DEMO_ENABLED' => 'false'], false],
            [['APP_ENV' => 'production', 'TESIS_VISTAS_DEMO_ENABLED' => '1'], false],
        ];

        foreach ($casos as [$variables, $esperado]) {
            self::assertSame($esperado, $this->configuracionCon($variables)['vistas_demo_tesis'], json_encode($variables));
        }
    }

    /** @return list<string> */
    private function rutasRegistradas(): array
    {
        $original = Route::getFacadeRoot();
        $router = new Router($this->app['events'], $this->app);
        Route::swap($router);

        try {
            require base_path('routes/tesis_vistas_demo.php');

            return array_map(fn ($ruta) => $ruta->uri(), $router->getRoutes()->getRoutes());
        } finally {
            Route::swap($original);
        }
    }

    /** @param array<string, string> $variables */
    private function configuracionCon(array $variables): array
    {
        $previos = [];
        foreach (['APP_ENV', 'TESIS_VISTAS_DEMO_ENABLED'] as $clave) {
            $previos[$clave] = [$_ENV[$clave] ?? null, $_SERVER[$clave] ?? null, getenv($clave)];
            if (array_key_exists($clave, $variables)) {
                $_ENV[$clave] = $_SERVER[$clave] = $variables[$clave];
                putenv($clave.'='.$variables[$clave]);
            } else {
                unset($_ENV[$clave], $_SERVER[$clave]);
                putenv($clave);
            }
        }

        try {
            return require config_path('operacion.php');
        } finally {
            foreach ($previos as $clave => [$env, $server, $getenv]) {
                if ($env === null) {
                    unset($_ENV[$clave]);
                } else {
                    $_ENV[$clave] = $env;
                }
                if ($server === null) {
                    unset($_SERVER[$clave]);
                } else {
                    $_SERVER[$clave] = $server;
                }
                putenv($getenv === false ? $clave : $clave.'='.$getenv);
            }
        }
    }
}
