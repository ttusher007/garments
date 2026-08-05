<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Raw-material stock ledger. Stock on hand = receipts + adjustments − issues.
        // qty is always positive except for 'adjustment', which may be negative (shortage).
        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->enum('type', ['receipt', 'issue', 'adjustment']);
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('qty', 18, 2);
            $table->decimal('rate', 18, 2)->nullable();  // BDT cost per uom on receipts
            // Receipt against a supplier PO line; issue against a buyer order and/or unit.
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->nullOnDelete();
            $table->foreignId('sales_order_id')->nullable()->constrained('sales_orders')->nullOnDelete();
            $table->foreignId('production_unit_id')->nullable()->constrained('production_units')->nullOnDelete();
            $table->string('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['item_id', 'date']);
            $table->index(['type', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transactions');
    }
};
