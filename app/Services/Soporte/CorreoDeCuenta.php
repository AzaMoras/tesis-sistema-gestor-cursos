<?php

namespace App\Services\Soporte;

final class CorreoDeCuenta
{
    public function __construct(private readonly CuotasRecuperacion $cuotas) {}

    public function reservarEntrega(string $flujo, array $adicionales = []): bool
    {
        // Las claves históricas de recuperación conservan las reservas ya contabilizadas.
        $presupuestos = [];
        foreach (['cinco-minutos' => 300, 'hora' => 3600, 'seis-horas' => 21600, 'dia' => 86400] as $ventana => $segundos) {
            $ajuste = 'entregas_'.str_replace('-', '_', $ventana);
            $recuperaciones = 'entrega-'.$ventana;
            $invitaciones = 'invitaciones:entrega-'.$ventana;
            $verificaciones = 'verificacion:entrega-'.$ventana;
            $clave = match ($flujo) {
                'recuperacion' => $recuperaciones,
                'invitaciones' => $invitaciones,
                'verificacion' => $verificaciones,
            };
            $configuracion = $flujo === 'verificacion' ? 'auth.verification' : $flujo;
            $adicionales[$clave] = [config($configuracion.'.'.$ajuste), $segundos];
            $presupuestos[] = [config('correo_cuentas.'.$ajuste), $segundos, [$recuperaciones, $invitaciones, $verificaciones]];
        }

        return $this->cuotas->reservar($adicionales, $presupuestos);
    }

    public static function origenPublico(): ?string
    {
        $origen = rtrim((string) config('app.url'), '/');
        $partes = parse_url($origen);
        if (! $partes || empty($partes['host']) || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($partes))
            || ! in_array($partes['scheme'] ?? null, app()->isProduction() ? ['https'] : ['http', 'https'], true)) {
            return null;
        }

        return $origen;
    }
}
