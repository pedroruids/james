<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Avisos oficiais de mau tempo e de incêndio (trocados por inteiro de cada vez que se
 * leem), os municípios a que o IPMA os prende, quem já foi avisado na véspera e o
 * tempo habitual em cada ponto dos Caminhos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('municipalities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Código do município (DICO), só no continente: é por ele que vem o risco de incêndio.
            $table->string('dico', 4)->nullable()->unique();
            // Área de aviso do IPMA: um distrito, ou parte de um arquipélago.
            $table->string('area', 3)->index();
            $table->geometry('geom', subtype: 'multipolygon', srid: 4326);

            $table->spatialIndex('geom');
        });

        Schema::create('weather_warnings', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20)->index();
            $table->string('kind', 20);
            $table->string('level', 10);
            $table->string('area');
            $table->text('text')->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->geometry('geom', subtype: 'multipolygon', srid: 4326);

            $table->spatialIndex('geom');
        });

        Schema::create('weather_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('itinerary_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'itinerary_id', 'date']);
        });

        Schema::create('climates', function (Blueprint $table) {
            $table->id();
            $table->decimal('lat', 4, 1);
            $table->decimal('lon', 5, 1);
            $table->jsonb('months');
            $table->timestamps();

            $table->unique(['lat', 'lon']);
        });

        $this->municipalities();
    }

    public function down(): void
    {
        Schema::dropIfExists('climates');
        Schema::dropIfExists('weather_notices');
        Schema::dropIfExists('weather_warnings');
        Schema::dropIfExists('municipalities');
    }

    /** Limites da CAOP 2020 (Direção-Geral do Território), simplificados a ~200 m. */
    private function municipalities(): void
    {
        $lines = gzfile(database_path('data/municipios.jsonl.gz'), FILE_IGNORE_NEW_LINES) ?: [];

        foreach ($lines as $line) {
            $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            DB::insert(<<<'SQL'
                INSERT INTO municipalities (name, dico, area, geom)
                VALUES (?, ?, ?, ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)), 3)))
                SQL, [$row['name'], $row['dico'], $row['area'], json_encode($row['geometry'])]);
        }
    }
};
