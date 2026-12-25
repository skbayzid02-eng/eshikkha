<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // #38. Class Attendances: composite report index + audit log table
        if (Schema::hasTable('class_attendances')) {
            Schema::table('class_attendances', function (Blueprint $table) {
                $table->index(
                    ['institution_id', 'date', 'academic_class_id', 'section_id', 'student_id'],
                    'class_att_report_composite_idx'
                );
            });
        }

        if (! Schema::hasTable('class_attendance_audit_logs')) {
            Schema::create('class_attendance_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('class_attendance_id')->constrained('class_attendances')->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->date('date');
                $table->string('old_status', 20)->nullable();
                $table->string('new_status', 20);
                $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();

                $table->index(['institution_id', 'date'], 'class_att_audit_inst_date_idx');
            });
        }

        // #39. Gate Attendances: multi-entry support, source_channel, device verification
        if (Schema::hasTable('gate_attendances')) {
            Schema::table('gate_attendances', function (Blueprint $table) {
                if (! Schema::hasColumn('gate_attendances', 'entry_sequence')) {
                    $table->unsignedSmallInteger('entry_sequence')->default(1)->after('date');
                }
                if (! Schema::hasColumn('gate_attendances', 'source_channel')) {
                    $table->string('source_channel', 30)->default('manual')->after('status');
                }
                if (! Schema::hasColumn('gate_attendances', 'device_verified')) {
                    $table->boolean('device_verified')->default(false)->after('device_id');
                }
            });

            // Replace single-entry daily unique with multi-entry sequence unique
            Schema::table('gate_attendances', function (Blueprint $table) {
                $table->dropUnique(['institution_id', 'student_id', 'date']);
                $table->unique(
                    ['institution_id', 'student_id', 'date', 'entry_sequence'],
                    'gate_att_inst_student_date_seq_unique'
                );
            });
        }

        // #40. Exam Results & Student Exam Summaries: DECIMAL(8,2) for marks, DECIMAL(4,2) for GPA + Result Publish Audit
        if (Schema::hasTable('exam_results') && DB::getDriverName() !== 'sqlite') {
            Schema::table('exam_results', function (Blueprint $table) {
                $table->decimal('theory_marks', 8, 2)->default(0)->change();
                $table->decimal('practical_marks', 8, 2)->default(0)->change();
                $table->decimal('internal_marks', 8, 2)->default(0)->change();
                $table->decimal('obtained_marks', 8, 2)->default(0)->change();
                $table->decimal('highest_marks', 8, 2)->nullable()->change();
                $table->decimal('grade_point', 4, 2)->nullable()->change();
            });
        }

        if (Schema::hasTable('student_exam_summaries') && DB::getDriverName() !== 'sqlite') {
            Schema::table('student_exam_summaries', function (Blueprint $table) {
                $table->decimal('total_marks_possible', 8, 2)->default(0)->change();
                $table->decimal('total_marks_obtained', 8, 2)->default(0)->change();
                $table->decimal('percentage', 8, 2)->default(0)->change();
                $table->decimal('gpa', 4, 2)->default(0)->change();
                $table->decimal('cgpa', 4, 2)->nullable()->change();
            });
        }

        if (! Schema::hasTable('result_publish_audits')) {
            Schema::create('result_publish_audits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
                $table->string('old_status', 20)->nullable();
                $table->string('new_status', 20);
                $table->foreignId('published_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('ip_address', 45)->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['institution_id', 'exam_id'], 'result_publish_audit_inst_exam_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('result_publish_audits');

        if (Schema::hasTable('gate_attendances')) {
            Schema::table('gate_attendances', function (Blueprint $table) {
                $table->dropUnique('gate_att_inst_student_date_seq_unique');
                $table->unique(['institution_id', 'student_id', 'date']);
            });

            Schema::table('gate_attendances', function (Blueprint $table) {
                foreach (['entry_sequence', 'source_channel', 'device_verified'] as $col) {
                    if (Schema::hasColumn('gate_attendances', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('class_attendance_audit_logs');

        if (Schema::hasTable('class_attendances')) {
            Schema::table('class_attendances', function (Blueprint $table) {
                $table->dropIndex('class_att_report_composite_idx');
            });
        }
    }
};
