<?php

namespace App\Http\Controllers;

use App\Http\Requests\RestablecerContrasenaRequest;
use App\Http\Requests\SolicitarRecuperacionRequest;
use App\Services\RecuperacionContrasena;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Timebox;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

final class RecuperacionContrasenaController extends Controller
{
    public function solicitar(): View
    {
        return view('auth.solicitar-recuperacion');
    }

    public function enviar(SolicitarRecuperacionRequest $request, RecuperacionContrasena $recuperacion, Timebox $tiempo): RedirectResponse
    {
        $tiempo->call(function () use ($request, $recuperacion): void {
            try {
                $recuperacion->solicitar($request->validated('email'));
            } catch (Throwable) {
                report(new RuntimeException('No se pudo encolar una solicitud de recuperación.'));
            }
        }, 100_000);

        return redirect()->route('password.request', status: 303)
            ->with('status', 'Si podemos procesar la solicitud, recibirás un correo con instrucciones.');
    }

    public function nuevaContrasena(): View
    {
        return view('auth.restablecer-contrasena');
    }

    public function restablecer(RestablecerContrasenaRequest $request, RecuperacionContrasena $recuperacion, Timebox $tiempo): RedirectResponse
    {
        $correcto = $tiempo->call(function () use ($request, $recuperacion): bool {
            try {
                return $recuperacion->restablecer(
                    $request->validated('email'), $request->validated('codigo'), $request->validated('password'),
                );
            } catch (Throwable) {
                report(new RuntimeException('No se pudo completar un restablecimiento de contraseña.'));

                return false;
            }
        }, 350_000);

        if (! $correcto) {
            return redirect()->route('password.reset', status: 303)->withInput($request->only('email'))
                ->withErrors(['codigo' => 'No pudimos restablecer la contraseña con esos datos. Vuelve a abrir el enlace o solicita uno nuevo.']);
        }

        // Conserva el curso seleccionado por el servidor en la sesión de invitado.
        $request->session()->forget('url.intended');
        $request->session()->regenerate(true);

        return redirect()->route('login', status: 303)->with('status', 'Tu contraseña se actualizó. Inicia sesión con la nueva contraseña.');
    }
}
