<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->foreignId('color_id')->nullable()->after('style_id')->constrained('colors')->restrictOnDelete();

            // Add the new composite unique before dropping the old one — the old index is what
            // currently backs the sales_order_id foreign key, so MySQL refuses to drop it while
            // it's the only index covering that column.
            // NULL is not equal to NULL for uniqueness purposes (MySQL/SQLite), so orders that
            // don't break a style down by color still get one row per style as before.
            $table->unique(['sales_order_id', 'style_id', 'color_id']);
            $table->dropUnique(['sales_order_id', 'style_id']);
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->dropUnique(['sales_order_id', 'style_id', 'color_id']);
            $table->dropConstrainedForeignId('color_id');

            $table->unique(['sales_order_id', 'style_id']);
        });
    }
};
