<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('auctions')) {
            return;
        }

        Schema::table('auctions', function (Blueprint $table) {
            if (! Schema::hasColumn('auctions', 'launch_mode')) {
                $table->string('launch_mode', 20)->default('IMMEDIATE');
            }

            if (! Schema::hasColumn('auctions', 'duration_minutes')) {
                $table->unsignedInteger('duration_minutes')->default(15);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('auctions')) {
            return;
        }

        Schema::table('auctions', function (Blueprint $table) {
            $columnsToDrop = [];

            if (Schema::hasColumn('auctions', 'launch_mode')) {
                $columnsToDrop[] = 'launch_mode';
            }

            if (Schema::hasColumn('auctions', 'duration_minutes')) {
                $columnsToDrop[] = 'duration_minutes';
            }

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
