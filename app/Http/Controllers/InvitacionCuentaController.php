<?php

namespace App\Http\Controllers;

use App\Services\InvitacionesCuenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class InvitacionCuentaController extends Controller
{
    public function formulario(): View
    {
        return view('auth.aceptar-invitacion');
    }

    public function aceptar(Request $request, InvitacionesCuenta $invitaciones): RedirectResponse
    {
        try {
            $datos = $request->validate([
                'codigo' => ['required', 'string', 'size:64', 'regex:/\A[a-f0-9]{64}\z/'],
                'password' => ['required', 'string', 'max:72'],
                'password_confirmation' => ['required', 'string', 'max:72'],
            ], ['codigo.*' => 'Escribe el código de la invitación.']);
            if (! $invitaciones->aceptar($datos['codigo'], $datos['password'], $datos['password_confirmation'])) {
                throw ValidationException::withMessages(['codigo' => 'La invitación no está disponible. Pide un nuevo enlace al administrador.']);
            }
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('invitaciones.aceptar'));
        }

        $request->session()->forget('url.intended');
        $request->session()->regenerate(true);

        return redirect()->route('login', status: 303)->with('status', 'Tu cuenta está activa. Inicia sesión con tu contraseña.');
    }
}
