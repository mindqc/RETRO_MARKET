<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('disputes') && ! Schema::hasColumn('disputes', 'video_url')) {
            Schema::table('disputes', function (Blueprint $table) {
                $table->string('video_url', 500)->nullable()->after('buyer_description');
            });
        }

        if (DB::getDriverName() === 'pgsql' && Schema::hasTable('disputes')) {
            DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS chk_disputes_opened_status;');
            DB::statement(
                "ALTER TABLE disputes ADD CONSTRAINT chk_disputes_opened_status CHECK (opened_at_order_status IN ('SHIPPED', 'SHIPPING', 'DELIVERED', 'COMPLETED'));"
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql' && Schema::hasTable('disputes')) {
            DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS chk_disputes_opened_status;');
            DB::statement(
                "ALTER TABLE disputes ADD CONSTRAINT chk_disputes_opened_status CHECK (opened_at_order_status IN ('SHIPPED', 'DELIVERED'));"
            );
        }

        if (Schema::hasTable('disputes') && Schema::hasColumn('disputes', 'video_url')) {
            Schema::table('disputes', function (Blueprint $table) {
                $table->dropColumn('video_url');
            });
        }
    }
};
