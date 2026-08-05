<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('style_id')->constrained('styles')->restrictOnDelete();
            $table->string('description');              // defaults from the style's item name
            $table->unsignedInteger('order_qty');       // pieces
            $table->decimal('unit_price', 18, 4);       // USD — garment prices quote 4dp (e.g. 4.8750)
            $table->timestamps();

            $table->unique(['sales_order_id', 'style_id']);
            $table->index('style_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_items');
    }
};
