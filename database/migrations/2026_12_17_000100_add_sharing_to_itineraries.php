<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Partilha de rotas: visibilidade por link (`share_token`), feed só para
 * convidados, convidados (`itinerary_members`) e links de convite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('itineraries', function (Blueprint $table) {
            // route = quem vê a rota vê o feed; members = só o dono e os convidados.
            $table->string('feed_visibility', 16)->default('route')->after('visibility');
            // Chave do link das rotas "por link".
            $table->string('share_token', 64)->nullable()->unique()->after('feed_visibility');
        });

        Schema::create('itinerary_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // viewer | editor (escreve no feed)
            $table->string('role', 16)->default('viewer');
            $table->foreignId('invited_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['itinerary_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('itinerary_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('role', 16)->default('viewer');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('uses')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itinerary_invites');
        Schema::dropIfExists('itinerary_members');

        Schema::table('itineraries', function (Blueprint $table) {
            $table->dropColumn(['feed_visibility', 'share_token']);
        });
    }
};
