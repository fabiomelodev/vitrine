<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Ícone quadrado da loja: favicon, ícone do celular e imagem do link compartilhado.
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('icon_path')->nullable()->after('logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn('icon_path');
        });
    }
};
