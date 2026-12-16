<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('itinerary_entries', function (Blueprint $table) {
            // Entrada ligada a um track concreto da rota (dia ou variante).
            $table->foreignId('itinerary_track_id')->nullable()->after('user_id')
                ->constrained('itinerary_tracks')->nullOnDelete();
            $table->string('title')->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('itinerary_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('itinerary_track_id');
            $table->dropColumn('title');
        });
    }
};
