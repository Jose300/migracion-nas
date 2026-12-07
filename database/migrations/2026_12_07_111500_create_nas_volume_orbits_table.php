<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nas_volume_orbits', function (Blueprint $table) {
            $table->id();
            $table->string('volume_name', 50)->index(); // Ej: volume4, volume2
            $table->string('volume_path', 255); // Ej: /volume4/dae-Volumen4_Respaldo_IPS/RAWDATA PRINCIPAL
            $table->string('subfolder', 150)->index(); // Subcarpeta (satélite o carpeta contenedora)
            $table->string('orbit_name', 150)->index(); // Nombre de la órbita
            $table->unsignedInteger('synology_files_count')->default(0);
            $table->unsignedBigInteger('synology_size_bytes')->default(0);
            $table->boolean('exists_in_inspur')->default(false)->index();
            $table->unsignedInteger('inspur_files_count')->default(0);
            $table->unsignedBigInteger('inspur_size_bytes')->default(0);
            $table->string('inspur_path', 255)->nullable();
            $table->string('status', 30)->default('pending')->index(); // identical, size_mismatch, missing_in_inspur
            $table->timestamp('scanned_at')->nullable();
            $table->timestamps();

            $table->unique(['volume_name', 'subfolder', 'orbit_name'], 'nas_vol_sub_orbit_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nas_volume_orbits');
    }
};
