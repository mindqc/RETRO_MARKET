<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('platform_settings')
            ->where('key', 'anti_sniping_trigger_window_demo_sec')
            ->update([
                'value' => '10',
                'description' => 'Khung giờ kích hoạt Anti-sniping Demo Mode (10 giây cuối theo ADR-05)',
                'updated_at' => now(),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('platform_settings')
            ->where('key', 'anti_sniping_trigger_window_demo_sec')
            ->update([
                'value' => '30',
                'description' => 'Khung giờ kích hoạt Anti-sniping Demo Mode (30 giây cuối theo ADR-05)',
                'updated_at' => now(),
            ]);
    }
};
