<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // BDT per US$ agreed for this order — converts USD revenue to BDT in costing reports.
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->decimal('usd_rate', 18, 4)->nullable()->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumn('usd_rate');
        });
    }
};
