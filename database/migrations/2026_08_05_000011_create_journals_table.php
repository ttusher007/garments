<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Voucher header. A journal belongs to one branch and groups >= 2 balanced entries.
        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('journal_no')->unique();
            $table->enum('voucher_type', ['receipt', 'payment', 'contra', 'journal']);
            $table->date('date');
            $table->string('reference')->nullable();
            $table->string('narration')->nullable();
            $table->string('source')->default('manual');   // manual | future automated flows
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'date']);
            $table->index(['voucher_type', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journals');
    }
};
