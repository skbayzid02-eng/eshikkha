<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('academic_class_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('code', 50);
            $table->date('application_start_date');
            $table->date('application_end_date');
            $table->date('exam_date')->nullable();
            $table->decimal('exam_total_marks', 6, 2)->default(100);
            $table->decimal('exam_pass_marks', 6, 2)->default(40);
            $table->unsignedInteger('seat_limit')->default(60);
            $table->decimal('application_fee', 10, 2)->default(200);
            $table->decimal('admission_fee', 10, 2)->default(2500);
            $table->boolean('is_online_open')->default(true);
            $table->string('status', 20)->default('open');
            $table->text('instructions')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
            $table->index(['institution_id', 'academic_year_id']);
        });

        Schema::create('admission_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('admission_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('academic_class_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();

            $table->string('application_no', 50)->unique();
            $table->string('tracking_code', 32);
            $table->string('application_source', 20)->default('online');

            // Applicant details
            $table->string('applicant_name');
            $table->string('gender', 20)->default('male');
            $table->date('dob')->nullable();
            $table->string('blood_group', 10)->nullable();
            $table->string('birth_certificate_no', 60)->nullable();
            $table->string('father_name')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('guardian_name')->nullable();
            $table->string('guardian_phone', 30);
            $table->string('guardian_email', 150)->nullable();
            $table->text('present_address')->nullable();
            $table->text('permanent_address')->nullable();
            $table->string('previous_institution')->nullable();
            $table->string('previous_class', 100)->nullable();
            $table->string('previous_gpa', 30)->nullable();
            $table->string('group', 50)->nullable();
            $table->string('quota', 50)->default('general');

            // Verification & approval
            $table->string('status', 30)->default('submitted');
            $table->boolean('documents_verified')->default(false);
            $table->text('verification_notes')->nullable();
            $table->string('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();

            // Admission exam results
            $table->string('exam_roll', 40)->nullable();
            $table->decimal('exam_total_marks', 6, 2)->default(100);
            $table->decimal('exam_obtained_marks', 6, 2)->nullable();
            $table->decimal('viva_marks', 6, 2)->default(0);
            $table->decimal('final_score', 6, 2)->nullable();
            $table->unsignedInteger('merit_position')->nullable();
            $table->string('exam_status', 20)->default('pending');
            $table->string('exam_remarks')->nullable();
            $table->timestamp('result_published_at')->nullable();

            // Admission fee & receipt
            $table->decimal('fee_amount', 10, 2)->default(0);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->string('fee_status', 20)->default('unpaid');
            $table->string('payment_method', 30)->nullable();
            $table->string('transaction_id', 100)->nullable();
            $table->string('receipt_no', 60)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('collected_by')->nullable();
            $table->foreignId('account_transaction_id')->nullable()->constrained('account_transactions')->nullOnDelete();

            // Waiting list & cancellation
            $table->unsignedInteger('waitlist_position')->nullable();
            $table->timestamp('waitlisted_at')->nullable();
            $table->timestamp('promoted_from_waitlist_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->decimal('refund_amount', 10, 2)->default(0);
            $table->string('refund_status', 20)->default('none');
            $table->timestamp('admitted_at')->nullable();

            $table->timestamps();

            $table->index(['institution_id', 'status']);
            $table->index(['institution_id', 'academic_class_id', 'status'], 'adm_app_inst_class_status_idx');
            $table->index(['institution_id', 'exam_status']);
            $table->index(['institution_id', 'fee_status']);
            $table->index(['institution_id', 'tracking_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_applications');
        Schema::dropIfExists('admission_sessions');
    }
};
