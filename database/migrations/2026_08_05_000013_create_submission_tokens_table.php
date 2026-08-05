<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Backs the double-submission guard on transactional forms (vouchers, etc.):
        // the form generates a token on load, the first submit inserts it, a duplicate
        // submit (double-click, retry, back-button resubmit) fails the unique insert.
        Schema::create('submission_tokens', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->string('context');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_tokens');
    }
};
