<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConfiguracionOrigenTest extends TestCase
{
    public function test_cada_escucha_publica_de_nginx_tiene_su_par_ipv6(): void
    {
        preg_match_all('/^    listen (?!127\.|\[)(\d+.*);$/m', $this->nginx(), $ipv4);
        preg_match_all('/^    listen \[::\]:(\d+.*);$/m', $this->nginx(), $ipv6);

        self::assertCount(4, $ipv4[1]);
        self::assertSame($ipv4[1], $ipv6[1]);
    }

    public function test_los_limites_de_nginx_siguen_en_observacion_y_no_hay_proxies_de_confianza(): void
    {
        self::assertStringContainsString("limit_req_dry_run on;\n    limit_conn_dry_run on;", $this->nginx());
        self::assertDoesNotMatchRegularExpression('/set_real_ip_from|real_ip_header|proxy_protocol/', $this->nginx());
    }

    #[DataProvider('direcciones')]
    public function test_nginx_cuenta_ipv6_por_red(string $direccion, ?string $red): void
    {
        self::assertSame($red, $this->red($direccion));
    }

    public static function direcciones(): array
    {
        return [
            'completa' => ['2001:db8:1:2:a:b:c:d', '2001:db8:1:2:'],
            'comprimida en el equipo' => ['2001:db8:1:2::1', '2001:db8:1:2:'],
            'cuarto grupo cero' => ['2001:db8:1:0:a:b:c:d', '2001:db8:1:'],
            'cuarto grupo cero comprimido' => ['2001:db8:1::1', '2001:db8:1:'],
            'grupos tercero y cuarto cero' => ['2001:db8::a:b:c:d', '2001:db8:'],
            'IPv4 conserva la dirección' => ['192.0.2.1', null],
        ];
    }

    public function test_solo_nginx_usa_la_red_con_ipv6_y_mariadb_permanece_interna(): void
    {
        $compose = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 2).'/compose.prod.yaml'));

        self::assertSame(1, substr_count($compose, 'enable_ipv6: true'));
        self::assertSame(1, substr_count($compose, "\n      edge:\n"));
        self::assertSame(1, substr_count($compose, 'ports:'));
        self::assertStringContainsString("  edge:\n    enable_ipv6: true\n", $compose);
        self::assertStringContainsString("  database:\n    internal: true\n", $compose);
        self::assertMatchesRegularExpression('/\n  db:\n(?:    .*\n)*    networks: \[database\]\n/', $compose);
    }

    /** Aplica las expresiones del mapa en su orden, como hace Nginx. */
    private function red(string $direccion): ?string
    {
        preg_match('/map \$remote_addr \$aula_origen \{(.*?)^\}/ms', $this->nginx(), $mapa);
        preg_match_all('/"~(.+)" \$aula_red;/', $mapa[1], $expresiones);
        self::assertCount(3, $expresiones[1]);

        foreach ($expresiones[1] as $expresion) {
            if (preg_match('/'.$expresion.'/', $direccion, $partes) === 1) {
                return $partes['aula_red'];
            }
        }

        return null;
    }

    private function nginx(): string
    {
        return str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 2).'/nginx/production.conf'));
    }
}
