<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Troços de um trilho feito no editor: desenhados à mão ou
        // reutilizados de outro trilho (entre duas frações da linha).
        Schema::create('track_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('kind', 16); // drawn | reused
            $table->foreignId('source_track_id')->nullable()->constrained('tracks')->nullOnDelete();
            $table->double('from_fraction')->nullable();
            $table->double('to_fraction')->nullable();
            $table->unsignedInteger('points_count');
            $table->double('distance_m');
            $table->timestamps();

            $table->unique(['track_id', 'position']);
            $table->index('source_track_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('track_segments');
    }
};
