<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Clean up any duplicate exam_results (exam_id, student_id, subject_name) before adding unique constraint
        $duplicateExamResults = DB::table('exam_results')
            ->select('exam_id', 'student_id', 'subject_name', DB::raw('MAX(id) as keep_id'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('exam_id', 'student_id', 'subject_name')
            ->having('cnt', '>', 1)
            ->get();

        foreach ($duplicateExamResults as $dup) {
            DB::table('exam_results')
                ->where('exam_id', $dup->exam_id)
                ->where('student_id', $dup->student_id)
                ->where('subject_name', $dup->subject_name)
                ->where('id', '!=', $dup->keep_id)
                ->delete();
        }

        Schema::table('exam_results', function (Blueprint $table) {
            if (Schema::hasColumn('exam_results', 'theory_marks')) {
                $table->decimal('theory_marks', 6, 2)->nullable()->change();
            }
            if (Schema::hasColumn('exam_results', 'practical_marks')) {
                $table->decimal('practical_marks', 6, 2)->nullable()->change();
            }
            if (Schema::hasColumn('exam_results', 'internal_marks')) {
                $table->decimal('internal_marks', 6, 2)->nullable()->change();
            }
            $table->decimal('obtained_marks', 6, 2)->change();
            if (Schema::hasColumn('exam_results', 'highest_marks')) {
                $table->decimal('highest_marks', 6, 2)->nullable()->change();
            }
            $table->decimal('grade_point', 4, 2)->change();

            $table->unique(
                ['exam_id', 'student_id', 'subject_name'],
                'exam_results_exam_student_subject_unique'
            );
        });

        // 2. Prevent duplicate internal assessment item names per exam result
        if (Schema::hasTable('subject_internal_marks') && Schema::hasColumn('subject_internal_marks', 'item_name')) {
            Schema::table('subject_internal_marks', function (Blueprint $table) {
                $table->unique(
                    ['exam_result_id', 'item_name'],
                    'subject_internal_marks_result_item_unique'
                );
            });
        }

        // 3. Result workflow (draft / approved / published) & institution-specific custom grading scale
        Schema::table('result_engine_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('result_engine_settings', 'workflow_status')) {
                $table->string('workflow_status', 20)->default('draft')->after('is_published');
            }
            if (! Schema::hasColumn('result_engine_settings', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('workflow_status');
            }
            if (! Schema::hasColumn('result_engine_settings', 'approved_by_user_id')) {
                $table->foreignId('approved_by_user_id')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('result_engine_settings', 'published_by_user_id')) {
                $table->foreignId('published_by_user_id')->nullable()->after('published_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('result_engine_settings', 'custom_grading_scale')) {
                $table->json('custom_grading_scale')->nullable()->after('pass_percentage');
            }
        });

        // 4. Result revision history / audit log
        if (! Schema::hasTable('exam_result_revisions')) {
            Schema::create('exam_result_revisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
                $table->foreignId('exam_result_id')->nullable()->constrained('exam_results')->nullOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->string('subject_name', 150);
                $table->decimal('old_obtained_marks', 6, 2)->nullable();
                $table->decimal('new_obtained_marks', 6, 2);
                $table->string('old_grade', 20)->nullable();
                $table->string('new_grade', 20);
                $table->string('workflow_status_at_edit', 20)->default('draft');
                $table->string('reason', 255)->nullable();
                $table->foreignId('edited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();

                $table->index(['institution_id', 'exam_id', 'student_id'], 'exam_rev_inst_exam_student_idx');
            });
        }

        // 5. Seat plan allocations: clean up duplicate (seat_plan_id, bench_no, seat_index) then add unique constraint
        $duplicateSeats = DB::table('seat_plan_allocations')
            ->select('seat_plan_id', 'bench_no', 'seat_index', DB::raw('MAX(id) as keep_id'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('seat_plan_id', 'bench_no', 'seat_index')
            ->having('cnt', '>', 1)
            ->get();

        foreach ($duplicateSeats as $dup) {
            DB::table('seat_plan_allocations')
                ->where('seat_plan_id', $dup->seat_plan_id)
                ->where('bench_no', $dup->bench_no)
                ->where('seat_index', $dup->seat_index)
                ->where('id', '!=', $dup->keep_id)
                ->delete();
        }

        Schema::table('seat_plan_allocations', function (Blueprint $table) {
            $table->unique(
                ['seat_plan_id', 'bench_no', 'seat_index'],
                'seat_plan_allocations_plan_bench_seat_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('seat_plan_allocations', function (Blueprint $table) {
            $table->dropUnique('seat_plan_allocations_plan_bench_seat_unique');
        });

        Schema::dropIfExists('exam_result_revisions');

        Schema::table('result_engine_settings', function (Blueprint $table) {
            foreach (['published_by_user_id', 'approved_by_user_id'] as $fk) {
                if (Schema::hasColumn('result_engine_settings', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            foreach (['custom_grading_scale', 'approved_at', 'workflow_status'] as $col) {
                if (Schema::hasColumn('result_engine_settings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        if (Schema::hasTable('subject_internal_marks')) {
            Schema::table('subject_internal_marks', function (Blueprint $table) {
                $table->dropUnique('subject_internal_marks_result_item_unique');
            });
        }

        Schema::table('exam_results', function (Blueprint $table) {
            $table->dropUnique('exam_results_exam_student_subject_unique');
        });
    }
};
