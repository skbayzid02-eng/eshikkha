<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // #52. Targeted Composite Indexes for High-Volume Queries (5k-20k students)
        $indexes = [
            ['students', ['institution_id', 'academic_class_id', 'section_id', 'status'], 'students_inst_class_sec_status_idx'],
            ['students', ['institution_id', 'academic_year_id', 'status'], 'students_inst_year_status_idx'],
            ['attendances', ['institution_id', 'academic_year_id', 'date'], 'attendances_inst_year_date_idx'],
            ['exam_results', ['institution_id', 'academic_year_id', 'exam_id'], 'exam_results_inst_year_exam_idx'],
            ['exam_results', ['institution_id', 'student_id', 'exam_id'], 'exam_results_inst_stu_exam_idx'],
            ['fees', ['institution_id', 'academic_year_id', 'status'], 'fees_inst_year_status_idx'],
            ['fees', ['institution_id', 'student_id', 'status'], 'fees_inst_stu_status_idx'],
            ['student_fee_payments', ['institution_id', 'student_id', 'paid_at'], 'sfp_inst_stu_paid_idx'],
            ['homeworks', ['institution_id', 'academic_class_id', 'section_id', 'due_date'], 'homeworks_inst_class_sec_due_idx'],
            ['student_enrollments', ['institution_id', 'academic_year_id', 'academic_class_id', 'section_id'], 'enrollments_inst_year_class_sec_idx'],
            ['teacher_payrolls', ['institution_id', 'academic_year_id', 'payroll_month'], 'payrolls_inst_year_month_idx'],
            ['admission_applications', ['institution_id', 'academic_year_id', 'status'], 'adm_apps_inst_year_status_idx'],
            ['library_issues', ['institution_id', 'student_id', 'status'], 'lib_issues_inst_stu_status_idx'],
            ['transport_allocations', ['institution_id', 'academic_year_id', 'status'], 'transport_alloc_inst_year_status_idx'],
        ];

        foreach ($indexes as [$tableName, $cols, $indexName]) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            $allColumnsExist = true;
            foreach ($cols as $col) {
                if (! Schema::hasColumn($tableName, $col)) {
                    $allColumnsExist = false;
                    break;
                }
            }

            if ($allColumnsExist) {
                Schema::table($tableName, function (Blueprint $table) use ($cols, $indexName) {
                    $table->index($cols, $indexName);
                });
            }
        }

        // #53. Financial & Marks Data Types: DECIMAL(12,2) for financial amounts, DECIMAL(5,2) for percentages
        if (DB::getDriverName() !== 'sqlite') {
            if (Schema::hasTable('fees')) {
                Schema::table('fees', function (Blueprint $table) {
                    $table->decimal('amount', 12, 2)->change();
                    $table->decimal('paid_amount', 12, 2)->default(0)->change();
                });
            }

            if (Schema::hasTable('student_fee_payments')) {
                Schema::table('student_fee_payments', function (Blueprint $table) {
                    $table->decimal('amount', 12, 2)->change();
                });
            }

            if (Schema::hasTable('account_transactions')) {
                Schema::table('account_transactions', function (Blueprint $table) {
                    $table->decimal('amount', 12, 2)->change();
                });
            }

            if (Schema::hasTable('student_exam_summaries')) {
                Schema::table('student_exam_summaries', function (Blueprint $table) {
                    $table->decimal('percentage', 5, 2)->default(0)->change();
                });
            }
        }

        // #54. Section Archive Support (archive instead of destructive delete)
        if (Schema::hasTable('sections')) {
            Schema::table('sections', function (Blueprint $table) {
                if (! Schema::hasColumn('sections', 'is_archived')) {
                    $table->boolean('is_archived')->default(false)->after('room_number');
                }
                if (! Schema::hasColumn('sections', 'archived_at')) {
                    $table->timestamp('archived_at')->nullable()->after('is_archived');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sections')) {
            Schema::table('sections', function (Blueprint $table) {
                foreach (['is_archived', 'archived_at'] as $col) {
                    if (Schema::hasColumn('sections', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        $indexes = [
            ['transport_allocations', 'transport_alloc_inst_year_status_idx'],
            ['library_issues', 'lib_issues_inst_stu_status_idx'],
            ['admission_applications', 'adm_apps_inst_year_status_idx'],
            ['teacher_payrolls', 'payrolls_inst_year_month_idx'],
            ['student_enrollments', 'enrollments_inst_year_class_sec_idx'],
            ['homeworks', 'homeworks_inst_class_sec_due_idx'],
            ['student_fee_payments', 'sfp_inst_stu_paid_idx'],
            ['fees', 'fees_inst_stu_status_idx'],
            ['fees', 'fees_inst_year_status_idx'],
            ['exam_results', 'exam_results_inst_stu_exam_idx'],
            ['exam_results', 'exam_results_inst_year_exam_idx'],
            ['attendances', 'attendances_inst_year_date_idx'],
            ['students', 'students_inst_year_status_idx'],
            ['students', 'students_inst_class_sec_status_idx'],
        ];

        foreach ($indexes as [$tableName, $indexName]) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->dropIndex($indexName);
                });
            }
        }
    }
};
