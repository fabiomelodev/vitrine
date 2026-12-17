<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Canais de divulgação: o código (slug) vai no link, ex.: exibomais.com.br/?utm_source=instagram.
        Schema::create('acquisition_channels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('slug', 30)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('acquisition_channels')->insert(array_map(
            fn (array $channel): array => $channel + ['is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            [
                ['name' => 'Instagram', 'slug' => 'instagram'],
                ['name' => 'WhatsApp', 'slug' => 'whatsapp'],
                ['name' => 'Facebook', 'slug' => 'facebook'],
                ['name' => 'TikTok', 'slug' => 'tiktok'],
                ['name' => 'Google', 'slug' => 'google'],
                ['name' => 'YouTube', 'slug' => 'youtube'],
            ],
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('acquisition_channels');
    }
};
