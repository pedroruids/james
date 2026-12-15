<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('activity_type', 32)->index();
            $table->string('visibility', 16)->default('public')->index();

            // Ficheiro original (GPX/FIT) tal como foi carregado.
            $table->string('source_format', 8);
            $table->string('source_disk', 32);
            $table->string('source_path');

            // Estatísticas calculadas na importação.
            $table->unsignedInteger('points_count');
            $table->double('distance_m');
            $table->double('elevation_gain_m')->nullable();
            $table->double('elevation_loss_m')->nullable();
            $table->double('min_elevation_m')->nullable();
            $table->double('max_elevation_m')->nullable();
            $table->unsignedInteger('duration_s')->nullable();
            $table->timestamp('started_at')->nullable();

            $table->timestamps();
        });

        // Linha 3D (lon, lat, altitude) em WGS84. Sem altitude, Z = 0 e as
        // estatísticas de altimetria ficam a null.
        DB::statement('ALTER TABLE tracks ADD COLUMN geom geometry(LineStringZ, 4326) NOT NULL');
        DB::statement('CREATE INDEX tracks_geom_gist ON tracks USING GIST (geom)');
    }

    public function down(): void
    {
        Schema::dropIfExists('tracks');
    }
};
