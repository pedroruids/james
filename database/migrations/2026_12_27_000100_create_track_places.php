<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sítios que cada pessoa junta a um trilho (dela ou de outra), para os levar
 * no aparelho ou numa rota. Só quem os juntou os vê.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('track_places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Sem POI: um sítio marcado à mão.
            $table->foreignId('poi_id')->nullable()->constrained()->nullOnDelete();
            // sleep | eat | visit
            $table->string('kind', 16);
            $table->string('name');
            $table->timestamps();

            $table->unique(['track_id', 'user_id', 'poi_id']);
        });

        DB::statement('ALTER TABLE track_places ADD COLUMN location geometry(Point, 4326) NOT NULL');

        // Última vez que se foram buscar ao OpenStreetMap os sítios à volta do trilho.
        Schema::table('tracks', function (Blueprint $table) {
            $table->timestamp('pois_searched_at')->nullable();
            // Pedido por alguém e ainda sem resposta: volta a tentar-se em segundo plano.
            $table->timestamp('pois_requested_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('tracks', fn (Blueprint $table) => $table->dropColumn(['pois_searched_at', 'pois_requested_at']));
        Schema::dropIfExists('track_places');
    }
};
