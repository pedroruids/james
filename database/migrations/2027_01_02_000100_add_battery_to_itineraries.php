<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bicicleta elétrica com que se faz a rota, para avisar dos dias em que a
 * bateria não chega. Sem bateria, a bicicleta não é elétrica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('itineraries', function (Blueprint $table) {
            $table->unsignedSmallInteger('battery_wh')->nullable();
            // eco | tour | turbo
            $table->string('battery_assist', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('itineraries', function (Blueprint $table) {
            $table->dropColumn(['battery_wh', 'battery_assist']);
        });
    }
};
