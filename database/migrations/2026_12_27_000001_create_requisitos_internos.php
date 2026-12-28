<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requisitos_internos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requisito_id')->constrained('requisitos', indexName: 'ri_requisito_fk')->restrictOnDelete();
            $table->foreignId('grupo_origen_id')->constrained('grupos', indexName: 'ri_grupo_fk')->restrictOnDelete();
            $table->foreignId('modulo_origen_id')->nullable()->constrained('modulos_curso', indexName: 'ri_modulo_fk')->restrictOnDelete();
            $table->unique(['requisito_id', 'grupo_origen_id'], 'ri_requisito_grupo_uq');
        });

        Schema::create('requisito_interno_versiones', function (Blueprint $table): void {
            $table->foreignId('requisito_interno_id')->constrained('requisitos_internos', indexName: 'riv_interno_fk')->restrictOnDelete();
            $table->foreignId('actividad_version_id')->constrained('actividad_versiones', indexName: 'riv_actividad_version_fk')->restrictOnDelete();
            $table->primary(['requisito_interno_id', 'actividad_version_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('requisito_interno_versiones')->exists() || DB::table('requisitos_internos')->exists()) {
            throw new RuntimeException('La reversión perdería prerrequisitos internos. Conserva la configuración y prepara su recuperación antes de revertir.');
        }

        Schema::dropIfExists('requisito_interno_versiones');
        Schema::dropIfExists('requisitos_internos');
    }
};
