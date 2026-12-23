<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Caminhos de Santiago oficiais: textos, pontos (o que ver e avisos) e um
 * plano de etapas por modo, a pé e de bicicleta. Cada plano é uma rota
 * (`itineraries`) da conta do james; quem o quer fazer fica com uma cópia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caminhos', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('starts_at');
            $table->string('ends_at');
            $table->text('summary');
            $table->string('best_season')->nullable();
            // [{title, body, source_label?, source_url?}]
            $table->jsonb('story');
            // {foot: [{title, body, ...}], bike: [...]}
            $table->jsonb('guide');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('caminho_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caminho_id')->constrained()->cascadeOnDelete();
            // highlight = o que ver; alert = aviso.
            $table->string('kind', 16);
            // foot | bike; null = os dois modos.
            $table->string('mode', 16)->nullable();
            $table->string('title');
            $table->text('body');
            $table->string('category', 64)->nullable();
            $table->string('source_url', 500)->nullable();
            // Um aviso ou desvio que ninguém confirmou no terreno.
            $table->boolean('confirmed')->default(true);
            $table->timestamps();

            $table->index(['caminho_id', 'kind']);
        });

        DB::statement('ALTER TABLE caminho_points ADD COLUMN location geometry(Point, 4326) NOT NULL');

        Schema::table('itineraries', function (Blueprint $table) {
            // Plano oficial de um Caminho, um por modo.
            $table->foreignId('caminho_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('mode', 16)->nullable();
            // Cópia de um plano oficial.
            $table->foreignId('source_itinerary_id')->nullable()->constrained('itineraries')->nullOnDelete();
            $table->date('starts_on')->nullable();

            $table->unique(['caminho_id', 'mode']);
        });
    }

    public function down(): void
    {
        Schema::table('itineraries', function (Blueprint $table) {
            $table->dropUnique(['caminho_id', 'mode']);
            $table->dropConstrainedForeignId('source_itinerary_id');
            $table->dropConstrainedForeignId('caminho_id');
            $table->dropColumn(['mode', 'starts_on']);
        });

        Schema::dropIfExists('caminho_points');
        Schema::dropIfExists('caminhos');
    }
};
