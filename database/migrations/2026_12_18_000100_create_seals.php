<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Carimbos: o "gosto" do james, em entradas do feed, comentários, rotas e trilhos.
 * Substitui os gostos das entradas (itinerary_entry_likes), que passam para aqui.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('sealable');
            $table->timestamps();

            $table->unique(['sealable_type', 'sealable_id', 'user_id']);
        });

        DB::statement(<<<'SQL'
            INSERT INTO seals (user_id, sealable_type, sealable_id, created_at, updated_at)
            SELECT l.user_id, 'entry', l.itinerary_entry_id, l.created_at, l.updated_at
            FROM itinerary_entry_likes l
            JOIN itinerary_entries e ON e.id = l.itinerary_entry_id
            -- Carimbos nas próprias entradas deixam de existir.
            WHERE l.user_id <> e.user_id
            SQL);

        Schema::dropIfExists('itinerary_entry_likes');
    }

    public function down(): void
    {
        Schema::create('itinerary_entry_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['itinerary_entry_id', 'user_id']);
        });

        DB::statement(<<<'SQL'
            INSERT INTO itinerary_entry_likes (itinerary_entry_id, user_id, created_at, updated_at)
            SELECT s.sealable_id, s.user_id, s.created_at, s.updated_at
            FROM seals s JOIN itinerary_entries e ON e.id = s.sealable_id
            WHERE s.sealable_type = 'entry'
            SQL);

        Schema::dropIfExists('seals');
    }
};
