<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trilhos carregados entram no feed: entrada `track` sem rota, ligada ao trilho.
 * Os trilhos que já existem ganham a sua entrada (com a data do trilho), menos
 * os que são etapas ou variantes de rotas (Caminhos importados, editor).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('itinerary_entries', function (Blueprint $table) {
            $table->foreignId('itinerary_id')->nullable()->change();
            $table->foreignId('track_id')->nullable()->after('itinerary_track_id')
                ->constrained()->cascadeOnDelete();
            $table->unique('track_id');
        });

        DB::statement(<<<'SQL'
            INSERT INTO itinerary_entries (user_id, type, title, track_id, created_at, updated_at)
            SELECT t.user_id, 'track', t.name, t.id, t.created_at, t.created_at FROM tracks t
            WHERE NOT EXISTS (SELECT 1 FROM itinerary_tracks it WHERE it.track_id = t.id)
            SQL);
    }

    public function down(): void
    {
        DB::table('itinerary_entries')->whereNull('itinerary_id')->delete();

        Schema::table('itinerary_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('track_id');
            $table->foreignId('itinerary_id')->nullable(false)->change();
        });
    }
};
