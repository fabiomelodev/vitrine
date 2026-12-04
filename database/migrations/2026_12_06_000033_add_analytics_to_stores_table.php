<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Pixel da Meta e Google Analytics 4 de cada loja (opcionais, preenchidos pelo lojista).
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('meta_pixel_id', 30)->nullable()->after('instagram');
            $table->string('ga_measurement_id', 30)->nullable()->after('meta_pixel_id');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['meta_pixel_id', 'ga_measurement_id']);
        });
    }
};
