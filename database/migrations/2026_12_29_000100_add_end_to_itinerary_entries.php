<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Terminar uma rota, no último dia ou antes: entrada `end` no feed, com a hora
 * e, se a pessoa quiser, o motivo (`body`). Cada pessoa tem no máximo uma por rota.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('itinerary_entries', function (Blueprint $table) {
            $table->timestamp('ended_at')->nullable()->after('started_at');
        });

        DB::statement("CREATE UNIQUE INDEX itinerary_entries_end_unique ON itinerary_entries (itinerary_id, user_id) WHERE type = 'end'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX itinerary_entries_end_unique');
        DB::table('itinerary_entries')->where('type', 'end')->delete();

        Schema::table('itinerary_entries', function (Blueprint $table) {
            $table->dropColumn('ended_at');
        });
    }
};
