<?php

namespace App\Http\Controllers;

use App\Notifications\AvisoAcademico;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AvisosAcademicosController extends Controller
{
    public function index(Request $request): Response
    {
        $avisos = $request->user()->notifications()->where('type', AvisoAcademico::class)->paginate(15);

        return response()->view('participante.avisos', compact('avisos'))->header('Cache-Control', 'private, no-store');
    }

    public function leer(Request $request, string $aviso): RedirectResponse
    {
        $request->user()->notifications()->where('type', AvisoAcademico::class)->findOrFail($aviso)->markAsRead();

        return redirect()->route('avisos.index');
    }
}
