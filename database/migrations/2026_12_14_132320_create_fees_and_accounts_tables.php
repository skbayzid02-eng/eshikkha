<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('account_heads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('name', 140);
            $table->string('code', 40)->nullable();
            $table->string('type', 20); // income, expense
            $table->string('description', 255)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['institution_id', 'type', 'name']);
        });

        Schema::create('account_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('account_head_id')->nullable()->constrained('account_heads')->nullOnDelete();
            $table->foreignId('fee_id')->nullable()->constrained('fees')->nullOnDelete();
            $table->string('voucher_no', 60)->unique();
            $table->string('type', 20); // income, expense
            $table->string('category_name', 140);
            $table->string('title', 255);
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 30)->default('Cash'); // Cash, Bank, bKash, Nagad, Rocket
            $table->string('transaction_ref', 100)->nullable();
            $table->string('party_name', 150)->nullable();
            $table->date('transaction_date');
            $table->text('notes')->nullable();
            $table->string('recorded_by', 120)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'type', 'transaction_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_transactions');
        Schema::dropIfExists('account_heads');
    }
};
