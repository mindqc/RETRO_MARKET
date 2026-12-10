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
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'condition_percent')) {
                $table->unsignedTinyInteger('condition_percent')
                    ->nullable()
                    ->after('condition');
            }

            if (! Schema::hasColumn('products', 'color')) {
                $table->string('color', 60)
                    ->nullable()
                    ->after('condition_percent');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'color')) {
                $table->dropColumn('color');
            }

            if (Schema::hasColumn('products', 'condition_percent')) {
                $table->dropColumn('condition_percent');
            }
        });
    }
};
