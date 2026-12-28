<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O que cada pessoa fez de uma rota: liga um trilho gravado (ou um GPX) ao dia.
 * As publicações ganham `client_ref`, para a app as reenviar sem duplicar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('itinerary_recordings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_id')->constrained()->cascadeOnDelete();
            $table->foreignId('itinerary_track_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('track_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index(['itinerary_id', 'itinerary_track_id']);
        });

        Schema::table('itinerary_entries', function (Blueprint $table) {
            $table->uuid('client_ref')->nullable();
            $table->unique(['user_id', 'client_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('itinerary_entries', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'client_ref']);
            $table->dropColumn('client_ref');
        });

        Schema::dropIfExists('itinerary_recordings');
    }
};
