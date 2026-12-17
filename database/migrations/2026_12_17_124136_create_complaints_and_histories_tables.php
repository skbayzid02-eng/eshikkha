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
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_no', 40)->unique();
            $table->string('complainant_type', 30)->index(); // institution, teacher, student, guardian
            $table->foreignId('institution_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('complainant_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('complainant_name');
            $table->string('complainant_phone', 40)->nullable();
            $table->string('complainant_email')->nullable();
            $table->string('category', 40)->default('general')->index();
            $table->string('priority', 20)->default('medium')->index(); // low, medium, high, urgent
            $table->string('status', 30)->default('open')->index(); // open, in_review, in_progress, resolved, closed, rejected
            $table->string('subject');
            $table->text('description');
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution_summary')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['complainant_type', 'status']);
            $table->index(['institution_id', 'status']);
            $table->index(['status', 'priority']);
        });

        Schema::create('complaint_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('actor_role', 40)->nullable();
            $table->string('action', 40)->index(); // submitted, status_changed, assigned, note_added, resolved, reopened, closed, rejected
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_internal')->default(false);
            $table->timestamps();

            $table->index(['complaint_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('complaint_histories');
        Schema::dropIfExists('complaints');
    }
};
