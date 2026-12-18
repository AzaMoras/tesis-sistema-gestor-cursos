<?php

namespace App\Notifications;

use App\Models\Grupo;
use App\Models\Inscripcion;
use Illuminate\Notifications\Notification;

final class AvisoAcademico extends Notification
{
    public function __construct(private string $mensaje, private int $inscripcion) {}

    public function via(): array
    {
        return ['database'];
    }

    public function toArray(): array
    {
        return ['mensaje' => $this->mensaje, 'inscripcion' => $this->inscripcion];
    }

    public static function avisar(Inscripcion $inscripcion, string $mensaje): void
    {
        $usuario = $inscripcion->participante?->usuario;
        if ($usuario?->estado_cuenta === 'activa') {
            $usuario->notify(new self($mensaje, $inscripcion->id));
        }
    }

    public static function avisarGrupo(Grupo $grupo, string $mensaje): void
    {
        $grupo->inscripciones()->where('estado', 'confirmada')->whereNull('fecha_cancelacion')
            ->with('participante.usuario')->eachById(function (Inscripcion $inscripcion) use ($mensaje): void {
                self::avisar($inscripcion, $mensaje);
            });
    }
}
