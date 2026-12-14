<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('version_acceso')->default(0);
        });
    }

    public function down(): void
    {
        if (DB::table('users')->where('version_acceso', '>', 0)->exists()) {
            throw new RuntimeException('Existen revocaciones de acceso. La reversión requiere preservar la invalidez de esas sesiones.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('version_acceso');
        });
    }
};
