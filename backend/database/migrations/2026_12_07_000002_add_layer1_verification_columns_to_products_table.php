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
        if (! Schema::hasTable('products')) {
            return;
        }

        if (! Schema::hasColumn('products', 'label_image_url')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('label_image_url', 500)->nullable();
            });
        }

        if (! Schema::hasColumn('products', 'verification_image_url')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('verification_image_url', 500)->nullable();
            });
        }

        if (! Schema::hasColumn('products', 'authenticity_committed')) {
            Schema::table('products', function (Blueprint $table) {
                $table->boolean('authenticity_committed')->default(false);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        if (Schema::hasColumn('products', 'authenticity_committed')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('authenticity_committed');
            });
        }

        if (Schema::hasColumn('products', 'verification_image_url')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('verification_image_url');
            });
        }

        if (Schema::hasColumn('products', 'label_image_url')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('label_image_url');
            });
        }
    }
};
