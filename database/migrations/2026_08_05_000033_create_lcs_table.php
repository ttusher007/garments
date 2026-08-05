<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Letters of Credit from buyers. Sales orders link to an LC; commercial invoices
        // submitted under it track document/realization status.
        Schema::create('lcs', function (Blueprint $table) {
            $table->id();
            $table->string('lc_no')->unique();
            $table->foreignId('buyer_id')->constrained('buyers')->restrictOnDelete();
            $table->date('lc_date');
            $table->date('expiry_date')->nullable();
            $table->date('last_shipment_date')->nullable();
            $table->decimal('amount_usd', 18, 2);
            $table->string('bank')->nullable();
            $table->enum('status', ['open', 'amended', 'closed', 'cancelled'])->default('open');
            $table->string('remarks')->nullable();
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lcs');
    }
};
