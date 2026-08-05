<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_challan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_challan_id')->constrained('delivery_challans')->cascadeOnDelete();
            $table->foreignId('sales_order_item_id')->constrained('sales_order_items')->restrictOnDelete();
            $table->unsignedInteger('qty');              // pieces shipped
            $table->unsignedInteger('cartons')->nullable();
            $table->timestamps();

            $table->unique(['delivery_challan_id', 'sales_order_item_id'], 'challan_items_unique');
            $table->index('sales_order_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_challan_items');
    }
};
