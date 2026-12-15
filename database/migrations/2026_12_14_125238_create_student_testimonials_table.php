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
        Schema::create('student_testimonials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->string('serial_no', 60);
            $table->string('certificate_type', 30)->default('testimonial'); // testimonial, character, studentship, transfer
            $table->string('language', 10)->default('bn'); // bn, en
            $table->string('template_style', 30)->default('classic_gold'); // classic_gold, royal_emerald, modern_navy
            $table->string('student_name');
            $table->string('father_name')->nullable();
            $table->string('mother_name')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 15)->default('male'); // male, female
            $table->string('class_name')->nullable();
            $table->string('section_name', 60)->nullable();
            $table->string('group_name', 80)->nullable();
            $table->string('session_year', 40)->nullable();
            $table->string('roll_number', 60)->nullable();
            $table->string('registration_no', 80)->nullable();
            $table->string('exam_name', 120)->nullable();
            $table->string('passing_year', 20)->nullable();
            $table->string('board_name', 120)->nullable();
            $table->string('gpa', 20)->nullable();
            $table->string('grade', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->text('conduct_remarks')->nullable();
            $table->string('signatory_name')->nullable();
            $table->string('signatory_designation')->default('প্রধান শিক্ষক / অধ্যক্ষ');
            $table->date('issue_date');
            $table->string('verification_code', 40)->unique();
            $table->string('status', 20)->default('issued'); // issued, revoked
            $table->timestamps();

            $table->unique(['institution_id', 'serial_no']);
            $table->index(['institution_id', 'certificate_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_testimonials');
    }
};
