<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no', 50)->unique();
            $table->foreignId('buyer_id')->constrained('buyers')->restrictOnDelete();
            $table->enum('modality', ['own', 'sewing_sub', 'complete_sub']);
            // Default unit (own) or subcontract factory — the actual unit is recorded on each
            // production entry, so an order can still split across units.
            $table->foreignId('production_unit_id')->nullable()->constrained('production_units')->nullOnDelete();
            $table->decimal('subcontract_rate', 18, 2)->nullable();   // fixed per-pc rate in BDT for sub modalities
            $table->date('order_date');
            $table->date('ship_date')->nullable();
            $table->enum('status', ['open', 'in_production', 'shipped', 'closed', 'cancelled'])->default('open');
            $table->string('currency', 3)->default('USD');
            $table->string('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
            $table->index('ship_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_orders');
    }
};
