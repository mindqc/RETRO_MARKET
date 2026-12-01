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
        DB::statement('ALTER TABLE auctions DROP CONSTRAINT IF EXISTS chk_auctions_status;');
        DB::statement("ALTER TABLE auctions ADD CONSTRAINT chk_auctions_status CHECK (status IN ('SCHEDULED', 'LIVE', 'ACTIVE', 'ENDED', 'UNSOLD', 'COMPLETED', 'ENDED_UNSOLD', 'WINNER_DEFAULTED', 'CANCELLED'));");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE auctions DROP CONSTRAINT IF EXISTS chk_auctions_status;');
        DB::statement("ALTER TABLE auctions ADD CONSTRAINT chk_auctions_status CHECK (status IN ('SCHEDULED', 'LIVE', 'COMPLETED', 'ENDED_UNSOLD', 'WINNER_DEFAULTED', 'CANCELLED'));");
    }
};
