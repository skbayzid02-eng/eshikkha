<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('platform_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 40)->unique();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('student_app_subscription_id')->nullable()->constrained('student_app_subscriptions')->nullOnDelete();
            $table->string('transaction_type', 40)->default('student_subscription')->index();
            $table->string('billing_period', 20)->nullable();
            $table->unsignedSmallInteger('devices_count')->default(1);
            $table->unsignedInteger('amount')->default(100);
            $table->unsignedInteger('refunded_amount')->default(0);
            $table->string('payment_method', 40)->default('bKash');
            $table->string('payment_reference', 120)->nullable()->index();
            $table->string('payer_phone', 30)->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->date('due_date')->nullable();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamp('verified_at')->nullable()->index();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('verification_notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('refund_reason')->nullable();
            $table->string('refund_reference', 120)->nullable();
            $table->timestamp('refunded_at')->nullable()->index();
            $table->foreignId('refunded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
            $table->index(['status', 'verified_at']);
            $table->index(['transaction_type', 'status']);
        });

        // Backfill existing student_app_subscriptions into the financial ledger
        $existingSubs = DB::table('student_app_subscriptions')->get();
        foreach ($existingSubs as $sub) {
            $isActive = $sub->status === 'active';
            $ts = $sub->approved_at ?? $sub->created_at ?? now();
            DB::table('platform_transactions')->insert([
                'invoice_no' => 'FIN-SUB-'.str_pad((string) $sub->id, 5, '0', STR_PAD_LEFT),
                'institution_id' => $sub->institution_id,
                'student_id' => $sub->student_id,
                'student_app_subscription_id' => $sub->id,
                'transaction_type' => 'student_subscription',
                'billing_period' => date('Y-m', strtotime((string) $ts)),
                'devices_count' => (int) ($sub->allowed_devices ?? 1),
                'amount' => (int) ($sub->total_amount ?? 100),
                'refunded_amount' => 0,
                'payment_method' => $sub->payment_method ?: 'bKash',
                'payment_reference' => $sub->payment_reference,
                'status' => $isActive ? 'verified' : 'pending',
                'paid_at' => $isActive ? $ts : null,
                'verified_at' => $isActive ? $ts : null,
                'verification_notes' => $sub->notes,
                'created_at' => $sub->created_at ?? now(),
                'updated_at' => $sub->updated_at ?? now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('platform_transactions');
    }
};
