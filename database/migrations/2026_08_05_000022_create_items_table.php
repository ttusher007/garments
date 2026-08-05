<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Raw materials & consumables: yarn, fabric, accessories (labels, elastic, buttons,
        // poly, carton), spare parts etc. Quantities are decimal because yarn/fabric are
        // bought in kg/yds.
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 50)->unique();
            $table->enum('category', ['yarn', 'fabric', 'accessories', 'spare_parts', 'other']);
            $table->string('uom', 20)->default('pcs');   // kg, yds, pcs, cone, dozen, …
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
