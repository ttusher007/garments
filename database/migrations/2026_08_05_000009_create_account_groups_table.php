<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shared chart-of-accounts groups under a master group. Can nest under another
        // account group. party_type flags groups whose ledgers are parties (suppliers /
        // customers) and therefore capture contact details.
        Schema::create('account_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('master_group_id')->constrained('master_groups')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('account_groups')->nullOnDelete();
            $table->string('name');
            $table->string('code')->nullable()->unique();
            $table->enum('party_type', ['creditor', 'debtor'])->nullable();
            $table->boolean('is_system')->default(false); // protected from deletion
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['master_group_id', 'parent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_groups');
    }
};
