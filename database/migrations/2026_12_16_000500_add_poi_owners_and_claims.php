<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pois', function (Blueprint $table) {
            // Quem gere a ficha (dono do albergue, café...), depois de aprovado.
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('opening_hours', 500)->nullable();
        });

        Schema::create('poi_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poi_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('message');
            $table->string('status', 16)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poi_claims');
        Schema::table('pois', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
            $table->dropColumn('opening_hours');
        });
    }
};
