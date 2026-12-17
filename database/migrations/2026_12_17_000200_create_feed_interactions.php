<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Interação no feed: comentários e gostos nas entradas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('itinerary_entry_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['itinerary_entry_id', 'created_at']);
        });

        Schema::create('itinerary_entry_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['itinerary_entry_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itinerary_entry_likes');
        Schema::dropIfExists('itinerary_entry_comments');
    }
};
