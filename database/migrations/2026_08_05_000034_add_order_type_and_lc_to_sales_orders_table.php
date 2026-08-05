<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            // 'stock' = own-brand production into the warehouse: no buyer up front, the
            // buyer is chosen later on the delivery challan when the goods are sold.
            $table->enum('order_type', ['buyer', 'stock'])->default('buyer')->after('order_no');
            $table->foreignId('lc_id')->nullable()->after('buyer_id')->constrained('lcs')->nullOnDelete();
            $table->unsignedBigInteger('buyer_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lc_id');
            $table->dropColumn('order_type');
            $table->unsignedBigInteger('buyer_id')->nullable(false)->change();
        });
    }
};
