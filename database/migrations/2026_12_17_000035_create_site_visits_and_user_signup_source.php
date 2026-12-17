<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Origem dos cadastros: visitas anônimas ao site da plataforma e de onde veio cada conta nova.
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            // Código anônimo do visitante (muda todo dia, não guarda IP): no máximo uma visita por pessoa por dia.
            $table->string('visitor', 16);
            $table->string('source', 32);
            $table->string('landing', 120)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['date', 'visitor']);
            $table->index(['date', 'source']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('signup_source', 32)->nullable()->after('terms_accepted_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('signup_source');
        });

        Schema::dropIfExists('site_visits');
    }
};
