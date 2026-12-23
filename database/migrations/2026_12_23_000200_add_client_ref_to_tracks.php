<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Identificador dado pela app móvel a cada gravação: reenviar a mesma não a duplica.
        Schema::table('tracks', function (Blueprint $table) {
            $table->uuid('client_ref')->nullable();
            $table->unique(['user_id', 'client_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'client_ref']);
            $table->dropColumn('client_ref');
        });
    }
};
