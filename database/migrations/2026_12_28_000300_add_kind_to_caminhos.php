<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * As Grandes Rotas (GR) vivem com os Caminhos de Santiago: mesmas páginas,
 * outro grupo na lista e sem credencial nem Compostela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('caminhos', function (Blueprint $table) {
            // santiago | gr
            $table->string('kind', 16)->default('santiago');
        });
    }

    public function down(): void
    {
        Schema::table('caminhos', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
