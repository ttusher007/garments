<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Configurable process flow (Cutting → Sewing → … → Shipment). sort_order drives the
        // WIP differencing math; the applies_to_* flags limit which stages each order modality
        // can report against.
        Schema::create('production_stages', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedSmallInteger('sort_order');
            $table->boolean('applies_to_own')->default(true);
            $table->boolean('applies_to_sewing_sub')->default(false);
            $table->boolean('applies_to_complete_sub')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('sort_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_stages');
    }
};
