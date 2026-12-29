<?php

namespace Tests\Feature;

use App\Services\Soporte\OrigenSolicitud;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ServiceTestCase;

class LimitesPorOrigenTest extends ServiceTestCase
{
    #[DataProvider('parejas')]
    public function test_la_clave_agrupa_ipv6_por_red_y_distingue_ipv4(string $una, string $otra, bool $misma): void
    {
        $clave = fn (string $ip): string => OrigenSolicitud::clave(Request::create('/', server: ['REMOTE_ADDR' => $ip]));

        $this->assertSame($misma, $clave($una) === $clave($otra));
    }

    public static function parejas(): array
    {
        return [
            'misma red IPv6' => ['2001:db8:1:2::1', '2001:db8:1:2:a:b:c:d', true],
            'redes IPv6 vecinas' => ['2001:db8:1:2::1', '2001:db8:1:3::1', false],
            'IPv4 vecinas' => ['192.0.2.1', '192.0.2.2', false],
        ];
    }

    public function test_cambiar_de_direccion_dentro_de_la_red_no_evita_el_limite_de_registro(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2::{$i}"])
                ->post('/register')->assertStatus($i <= 5 ? 302 : 429);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1'])->post('/register')->assertStatus(302);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->post('/register')->assertStatus(302);
    }

    public function test_cambiar_de_direccion_no_evita_el_limite_de_acceso_por_correo(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2::{$i}"])
                ->post('/login', ['email' => 'nadie@example.test', 'password' => 'incorrecta'])
                ->assertStatus($i <= 5 ? 302 : 429);
        }
    }

    public function test_las_cabeceras_falsificadas_no_cambian_el_origen(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::1'])
                ->post('/register', [], [
                    'X-Forwarded-For' => "2001:db8:9:{$i}::1",
                    'X-Real-IP' => "198.51.100.{$i}",
                    'Forwarded' => "for=198.51.100.{$i}",
                ])->assertStatus($i <= 5 ? 302 : 429);
        }
    }
}
