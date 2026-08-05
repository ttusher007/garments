<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The posting accounts. Branch-scoped so each branch is financially independent
        // (its own Cash, Capital, Suppliers, ...). Party ledgers carry contact details.
        Schema::create('ledgers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('account_group_id')->constrained('account_groups')->restrictOnDelete();
            $table->string('name');
            $table->string('code')->nullable();
            $table->decimal('opening_balance', 18, 2)->default(0);
            $table->enum('opening_balance_type', ['dr', 'cr'])->default('dr');
            $table->decimal('credit_limit', 18, 2)->nullable(); // party (debtor) ledgers only
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);

            // Party (Sundry Creditor / Debtor) details
            $table->string('contact_person')->nullable();
            $table->string('contact_number')->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('area')->nullable();
            $table->string('district')->nullable();

            $table->timestamps();

            $table->unique(['branch_id', 'name']);
            $table->index(['branch_id', 'account_group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledgers');
    }
};
