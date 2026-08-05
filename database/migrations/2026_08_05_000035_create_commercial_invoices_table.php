<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Export commercial invoice: bundles one or more delivery challans of a buyer
        // (value derived from the challan items), optionally under an LC.
        Schema::create('commercial_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no')->unique();
            $table->foreignId('buyer_id')->constrained('buyers')->restrictOnDelete();
            $table->foreignId('lc_id')->nullable()->constrained('lcs')->nullOnDelete();
            $table->date('date');
            $table->string('incoterm', 50)->nullable();          // FOB, CFR, CIF, …
            $table->string('port_of_loading')->nullable();
            $table->string('port_of_discharge')->nullable();
            $table->enum('status', ['draft', 'submitted', 'realized', 'cancelled'])->default('draft');
            $table->date('realized_date')->nullable();
            $table->decimal('realized_amount_usd', 18, 2)->nullable();
            $table->string('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
            $table->index('lc_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_invoices');
    }
};
