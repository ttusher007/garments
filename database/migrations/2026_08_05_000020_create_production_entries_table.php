<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Daily production grain: one row per (date, unit, order item, stage). Re-entering the
        // same grain updates the row, so corrections never create duplicates.
        Schema::create('production_entries', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('production_unit_id')->constrained('production_units')->restrictOnDelete();
            $table->foreignId('sales_order_item_id')->constrained('sales_order_items')->cascadeOnDelete();
            $table->foreignId('production_stage_id')->constrained('production_stages')->restrictOnDelete();
            $table->unsignedInteger('good_qty')->default(0);
            $table->unsignedInteger('reject_qty')->default(0);
            $table->unsignedInteger('missing_qty')->default(0);
            $table->string('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['date', 'production_unit_id', 'sales_order_item_id', 'production_stage_id'], 'prod_entries_grain_unique');
            $table->index(['production_unit_id', 'date']);
            $table->index(['sales_order_item_id', 'production_stage_id'], 'prod_entries_item_stage_idx');
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_entries');
    }
};
