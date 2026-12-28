<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Começar uma rota: entrada `start` no feed, com a hora da partida. Cada pessoa
 * tem no máximo uma por rota.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('itinerary_entries', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable()->after('type');
        });

        DB::statement("CREATE UNIQUE INDEX itinerary_entries_start_unique ON itinerary_entries (itinerary_id, user_id) WHERE type = 'start'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX itinerary_entries_start_unique');
        DB::table('itinerary_entries')->where('type', 'start')->delete();

        Schema::table('itinerary_entries', function (Blueprint $table) {
            $table->dropColumn('started_at');
        });
    }
};
