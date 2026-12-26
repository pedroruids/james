<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paragens planeadas numa rota: onde dormir (com lembrete para reservar),
 * onde comer e o que visitar. Só as veem o dono e os convidados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('itinerary_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_id')->constrained()->cascadeOnDelete();
            $table->foreignId('itinerary_track_id')->nullable()->constrained()->nullOnDelete();
            // Sem POI: um sítio marcado à mão, só desta rota.
            $table->foreignId('poi_id')->nullable()->constrained()->nullOnDelete();
            // sleep | eat | visit
            $table->string('kind', 16);
            $table->string('name');
            $table->text('note')->nullable();
            // todo = por reservar; done = reservado; null = não precisa.
            $table->string('booking', 16)->nullable();
            $table->date('remind_on')->nullable()->index();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['itinerary_id', 'itinerary_track_id']);
        });

        DB::statement('ALTER TABLE itinerary_stops ADD COLUMN location geometry(Point, 4326)');
    }

    public function down(): void
    {
        Schema::dropIfExists('itinerary_stops');
    }
};
