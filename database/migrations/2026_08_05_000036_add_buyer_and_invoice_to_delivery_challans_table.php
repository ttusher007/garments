<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_challans', function (Blueprint $table) {
            // Buyer override for own-brand stock orders (the order itself has no buyer).
            $table->foreignId('buyer_id')->nullable()->after('sales_order_id')->constrained('buyers')->restrictOnDelete();
            // Set when the challan is bundled on a commercial invoice.
            $table->foreignId('commercial_invoice_id')->nullable()->after('buyer_id')->constrained('commercial_invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_challans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('commercial_invoice_id');
            $table->dropConstrainedForeignId('buyer_id');
        });
    }
};
