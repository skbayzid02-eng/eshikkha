<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Admission sessions: merit list publish lock
        Schema::table('admission_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('admission_sessions', 'merit_published_at')) {
                $table->timestamp('merit_published_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('admission_sessions', 'merit_locked')) {
                $table->boolean('merit_locked')->default(false)->after('merit_published_at');
            }
        });

        // 2. Admission applications: unique constraints on application_no & tracking_code
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->unique(['institution_id', 'application_no'], 'admission_apps_inst_app_no_unique');
            $table->unique('tracking_code', 'admission_apps_tracking_code_unique');
        });

        // 3. Fees: separate discount & waiver fields + recorded_by_user_id
        Schema::table('fees', function (Blueprint $table) {
            if (! Schema::hasColumn('fees', 'discount_amount')) {
                $table->decimal('discount_amount', 12, 2)->default(0)->after('amount');
            }
            if (! Schema::hasColumn('fees', 'waiver_amount')) {
                $table->decimal('waiver_amount', 12, 2)->default(0)->after('discount_amount');
            }
            if (! Schema::hasColumn('fees', 'waiver_reason')) {
                $table->string('waiver_reason', 255)->nullable()->after('waiver_amount');
            }
            if (! Schema::hasColumn('fees', 'recorded_by_user_id')) {
                $table->foreignId('recorded_by_user_id')->nullable()->after('notes')->constrained('users')->nullOnDelete();
            }
        });

        // 4. Student Fee Payments: unique receipt_no & transaction_ref + refund reversal tracking
        Schema::table('student_fee_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('student_fee_payments', 'is_refund')) {
                $table->boolean('is_refund')->default(false)->after('amount');
            }
            if (! Schema::hasColumn('student_fee_payments', 'reversed_payment_id')) {
                $table->foreignId('reversed_payment_id')->nullable()->after('is_refund')->constrained('student_fee_payments')->nullOnDelete();
            }

            $table->unique(['institution_id', 'receipt_no'], 'sfp_inst_receipt_no_unique');
            $table->unique(['institution_id', 'transaction_ref'], 'sfp_inst_tx_ref_unique');
        });

        // 5. Account Transactions: recorded_by_user_id, reversal flags, unique transaction_ref
        Schema::table('account_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('account_transactions', 'recorded_by_user_id')) {
                $table->foreignId('recorded_by_user_id')->nullable()->after('recorded_by')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('account_transactions', 'is_reversal')) {
                $table->boolean('is_reversal')->default(false)->after('type');
            }
            if (! Schema::hasColumn('account_transactions', 'reversed_transaction_id')) {
                $table->foreignId('reversed_transaction_id')->nullable()->after('is_reversal')->constrained('account_transactions')->nullOnDelete();
            }

            $table->unique(['institution_id', 'transaction_ref'], 'acct_tx_inst_tx_ref_unique');
        });

        // 6. Account Heads: soft deletes so old transactions never lose their head reference
        Schema::table('account_heads', function (Blueprint $table) {
            if (! Schema::hasColumn('account_heads', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        // 7. Account Transaction Audit History
        if (! Schema::hasTable('account_transaction_audits')) {
            Schema::create('account_transaction_audits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('account_transaction_id')->nullable()->constrained('account_transactions')->nullOnDelete();
                $table->string('action', 30); // updated, reversed, deleted
                $table->json('old_values');
                $table->json('new_values')->nullable();
                $table->string('reason', 255)->nullable();
                $table->foreignId('edited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_transaction_audits');

        Schema::table('account_heads', function (Blueprint $table) {
            if (Schema::hasColumn('account_heads', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('account_transactions', function (Blueprint $table) {
            $table->dropUnique('acct_tx_inst_tx_ref_unique');
            foreach (['reversed_transaction_id', 'recorded_by_user_id'] as $fk) {
                if (Schema::hasColumn('account_transactions', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            if (Schema::hasColumn('account_transactions', 'is_reversal')) {
                $table->dropColumn('is_reversal');
            }
        });

        Schema::table('student_fee_payments', function (Blueprint $table) {
            $table->dropUnique('sfp_inst_receipt_no_unique');
            $table->dropUnique('sfp_inst_tx_ref_unique');
            if (Schema::hasColumn('student_fee_payments', 'reversed_payment_id')) {
                $table->dropConstrainedForeignId('reversed_payment_id');
            }
            if (Schema::hasColumn('student_fee_payments', 'is_refund')) {
                $table->dropColumn('is_refund');
            }
        });

        Schema::table('fees', function (Blueprint $table) {
            if (Schema::hasColumn('fees', 'recorded_by_user_id')) {
                $table->dropConstrainedForeignId('recorded_by_user_id');
            }
            foreach (['waiver_reason', 'waiver_amount', 'discount_amount'] as $col) {
                if (Schema::hasColumn('fees', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('admission_applications', function (Blueprint $table) {
            $table->dropUnique('admission_apps_inst_app_no_unique');
            $table->dropUnique('admission_apps_tracking_code_unique');
        });

        Schema::table('admission_sessions', function (Blueprint $table) {
            foreach (['merit_locked', 'merit_published_at'] as $col) {
                if (Schema::hasColumn('admission_sessions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
