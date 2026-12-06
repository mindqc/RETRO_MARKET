<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add soft-delete column (deleted_at) to auctions so ended auctions older than
     * 7 days can be pruned without violating foreign keys from orders.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('auctions', 'deleted_at')) {
            Schema::table('auctions', function (Blueprint $table) {
                $table->softDeletesTz();
                $table->index(['deleted_at', 'status', 'closed_at'], 'idx_auctions_soft_delete_status_closed_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('auctions', 'deleted_at')) {
            Schema::table('auctions', function (Blueprint $table) {
                $table->dropIndex('idx_auctions_soft_delete_status_closed_at');
                $table->dropSoftDeletesTz();
            });
        }
    }
};
