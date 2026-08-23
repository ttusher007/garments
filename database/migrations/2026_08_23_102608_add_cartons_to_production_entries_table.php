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
        // Only meaningful at the finished-goods (Packing) stage — null everywhere else.
        Schema::table('production_entries', function (Blueprint $table) {
            $table->unsignedInteger('cartons')->nullable()->after('missing_qty');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('production_entries', function (Blueprint $table) {
            $table->dropColumn('cartons');
        });
    }
};
