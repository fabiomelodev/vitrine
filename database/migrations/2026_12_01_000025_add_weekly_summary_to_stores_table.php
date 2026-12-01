<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->boolean('weekly_summary')->default(true)->after('notify_new_orders');
            $table->timestamp('weekly_summary_sent_at')->nullable()->after('weekly_summary');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['weekly_summary', 'weekly_summary_sent_at']);
        });
    }
};
