<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poi_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('icon')->nullable();
            $table->string('group', 32)->index(); // dormir, comer, ver, serviços...
            $table->timestamps();
        });

        Schema::create('pois', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poi_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->double('elevation_m')->nullable();
            $table->string('address')->nullable();
            $table->string('website')->nullable();
            $table->string('phone', 32)->nullable();
            // admin = carregado pela equipa; community = contribuído por utilizadores.
            $table->string('source', 16)->default('community');
            $table->string('status', 16)->default('pending')->index();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE pois ADD COLUMN location geometry(Point, 4326) NOT NULL');
        DB::statement('CREATE INDEX pois_location_gist ON pois USING GIST (location)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pois');
        Schema::dropIfExists('poi_categories');
    }
};
