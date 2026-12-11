<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('seller_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('bank_code', 30);
            $table->string('bank_name', 120);
            $table->string('account_number', 30);
            $table->string('account_holder', 120);
            $table->boolean('is_default')->default(true);
            $table->timestampsTz();

            $table->index(['user_id', 'is_default'], 'idx_seller_bank_accounts_user_default');
            $table->index(['user_id', 'created_at'], 'idx_seller_bank_accounts_user_created');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seller_bank_accounts');
    }
};
