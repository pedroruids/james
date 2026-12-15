<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rotas ("itineraries"): agrupam um ou mais tracks, como etapas de vários
 * dias ou tracks opcionais/variantes, e têm um feed de entradas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('itineraries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('activity_type', 32)->index();
            $table->string('visibility', 16)->default('public')->index();
            $table->timestamps();
        });

        Schema::create('itinerary_tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_id')->constrained()->cascadeOnDelete();
            $table->foreignId('track_id')->constrained()->restrictOnDelete();
            // stage = etapa principal; optional = track opcional/variante.
            $table->string('kind', 16)->default('stage');
            $table->unsignedInteger('position');
            $table->unsignedSmallInteger('day')->nullable();
            $table->string('name')->nullable();
            // Um track opcional pode ser alternativa a uma etapa concreta.
            $table->foreignId('alternative_to_id')->nullable()
                ->constrained('itinerary_tracks')->nullOnDelete();
            $table->timestamps();

            $table->index(['itinerary_id', 'position']);
        });

        Schema::create('itinerary_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // note | poi | photo
            $table->string('type', 16);
            $table->text('body')->nullable();
            $table->foreignId('poi_id')->nullable()->constrained()->nullOnDelete();
            $table->string('photo_disk', 32)->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamps();

            $table->index(['itinerary_id', 'created_at']);
        });

        DB::statement('ALTER TABLE itinerary_entries ADD COLUMN location geometry(Point, 4326)');
    }

    public function down(): void
    {
        Schema::dropIfExists('itinerary_entries');
        Schema::dropIfExists('itinerary_tracks');
        Schema::dropIfExists('itineraries');
    }
};
