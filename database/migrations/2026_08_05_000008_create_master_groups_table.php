<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Read-only core classification. `nature` drives every report:
        //   asset/liability/equity -> Balance Sheet, income/expense -> Profit & Loss.
        // `pl_section` splits the P&L into the Trading account (Gross Profit) and the
        // Profit & Loss account (Net Profit).
        Schema::create('master_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->enum('nature', ['asset', 'liability', 'equity', 'income', 'expense']);
            $table->enum('pl_section', ['trading', 'operating'])->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_groups');
    }
};
