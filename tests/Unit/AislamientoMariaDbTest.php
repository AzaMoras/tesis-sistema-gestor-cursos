<?php

namespace Tests\Unit;

use Tests\TestCase;

class AislamientoMariaDbTest extends TestCase
{
    /** SQLite no reproduce el error 1020. Lo comprueba scripts/probar-concurrencia-cancelacion.php. */
    public function test_la_conexion_de_mariadb_lee_siempre_lo_ultimo_confirmado(): void
    {
        $configuracion = require config_path('database.php');

        self::assertSame('READ COMMITTED', $configuracion['connections']['mariadb']['isolation_level']);
    }
}
