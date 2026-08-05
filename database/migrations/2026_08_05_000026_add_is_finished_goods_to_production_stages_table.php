<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Marks the stage whose good output counts as finished goods ready to ship
        // (normally Packing). Exactly one active stage should carry this flag.
        Schema::table('production_stages', function (Blueprint $table) {
            $table->boolean('is_finished_goods')->default(false)->after('applies_to_complete_sub');
        });
    }

    public function down(): void
    {
        Schema::table('production_stages', function (Blueprint $table) {
            $table->dropColumn('is_finished_goods');
        });
    }
};
