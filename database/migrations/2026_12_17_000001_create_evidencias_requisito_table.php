<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidencias_requisito', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('participante_id')->constrained('participantes')->restrictOnDelete();
            $table->foreignId('requisito_id')->constrained('requisitos')->restrictOnDelete();
            $table->foreignId('curso_id')->constrained('cursos')->restrictOnDelete();
            $table->string('ruta', 250)->unique();
            $table->string('formato', 5);
            $table->unsignedInteger('bytes');
            $table->string('estado', 25)->default('pendiente');
            $table->foreignId('revisado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('motivo_revision')->nullable();
            $table->timestamp('revisado_at')->nullable();
            $table->timestamps();
            $table->index(['participante_id', 'requisito_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evidencias_requisito');
    }
};
