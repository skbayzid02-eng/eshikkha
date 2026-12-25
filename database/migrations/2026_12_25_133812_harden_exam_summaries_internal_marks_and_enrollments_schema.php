<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // #41. Student Exam Summaries: remove dangerous fake defaults (500, 5.00, A+, rank 1, 45, 180, promoted)
        if (Schema::hasTable('student_exam_summaries')) {
            Schema::table('student_exam_summaries', function (Blueprint $table) {
                $table->decimal('total_marks_possible', 8, 2)->default(0)->change();
                $table->decimal('total_marks_obtained', 8, 2)->default(0)->change();
                $table->decimal('percentage', 8, 2)->default(0)->change();
                $table->decimal('gpa', 4, 2)->nullable()->default(null)->change();
                $table->decimal('cgpa', 4, 2)->nullable()->default(null)->change();
                $table->string('grade')->nullable()->default(null)->change();
                $table->integer('section_merit_rank')->nullable()->default(null)->change();
                $table->integer('class_merit_rank')->nullable()->default(null)->change();
                $table->integer('total_students_section')->nullable()->default(null)->change();
                $table->integer('total_students_class')->nullable()->default(null)->change();
                $table->string('status')->default('pending')->change();
            });
        }

        // #42. Subject Internal Marks: remove fake 85.0 attendance_rate default, use DECIMAL, enforce unique (exam_result_id, item_name)
        if (Schema::hasTable('subject_internal_marks')) {
            // Clean up any duplicate (exam_result_id, item_name) rows before adding unique constraint
            $duplicates = DB::table('subject_internal_marks')
                ->select('exam_result_id', 'item_name', DB::raw('MAX(id) as keep_id'))
                ->groupBy('exam_result_id', 'item_name')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            foreach ($duplicates as $dup) {
                DB::table('subject_internal_marks')
                    ->where('exam_result_id', $dup->exam_result_id)
                    ->where('item_name', $dup->item_name)
                    ->where('id', '!=', $dup->keep_id)
                    ->delete();
            }

            Schema::table('subject_internal_marks', function (Blueprint $table) {
                $table->decimal('marks_obtained', 8, 2)->change();
                $table->decimal('total_marks', 8, 2)->change();
                $table->decimal('attendance_rate', 5, 2)->nullable()->default(null)->change();
                $table->unique(['exam_result_id', 'item_name'], 'subj_internal_marks_result_item_unique');
            });
        }

        // #43. Academic Years: enforce at most ONE is_current=true per institution via nullable current_lock unique key
        if (Schema::hasTable('academic_years')) {
            Schema::table('academic_years', function (Blueprint $table) {
                if (! Schema::hasColumn('academic_years', 'current_lock')) {
                    $table->unsignedTinyInteger('current_lock')->nullable()->after('is_current');
                }
            });

            // Normalize existing rows so at most one current year exists per institution
            $institutionIds = DB::table('academic_years')->distinct()->pluck('institution_id');
            foreach ($institutionIds as $instId) {
                $currentIds = DB::table('academic_years')
                    ->where('institution_id', $instId)
                    ->where('is_current', true)
                    ->orderByDesc('id')
                    ->pluck('id');

                if ($currentIds->isNotEmpty()) {
                    $keepId = $currentIds->first();
                    DB::table('academic_years')
                        ->where('institution_id', $instId)
                        ->update(['is_current' => false, 'current_lock' => null]);
                    DB::table('academic_years')
                        ->where('id', $keepId)
                        ->update(['is_current' => true, 'current_lock' => 1]);
                }
            }

            Schema::table('academic_years', function (Blueprint $table) {
                $table->unique(['institution_id', 'current_lock'], 'academic_years_single_current_unique');
            });
        }

        // #43. Student Promotion History table (preserves before/after class, section, roll history)
        if (! Schema::hasTable('student_promotion_histories')) {
            Schema::create('student_promotion_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('from_academic_year_id')->constrained('academic_years')->cascadeOnDelete();
                $table->foreignId('to_academic_year_id')->constrained('academic_years')->cascadeOnDelete();
                $table->foreignId('from_class_id')->nullable()->constrained('academic_classes')->nullOnDelete();
                $table->foreignId('from_section_id')->nullable()->constrained('sections')->nullOnDelete();
                $table->string('from_roll_number', 50)->nullable();
                $table->foreignId('to_class_id')->constrained('academic_classes')->cascadeOnDelete();
                $table->foreignId('to_section_id')->nullable()->constrained('sections')->nullOnDelete();
                $table->string('to_roll_number', 50)->nullable();
                $table->foreignId('promoted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('promoted_at')->nullable();
                $table->timestamps();

                $table->index(['institution_id', 'student_id'], 'stu_promo_hist_inst_stu_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_promotion_histories');

        if (Schema::hasTable('academic_years')) {
            Schema::table('academic_years', function (Blueprint $table) {
                $table->dropUnique('academic_years_single_current_unique');
                if (Schema::hasColumn('academic_years', 'current_lock')) {
                    $table->dropColumn('current_lock');
                }
            });
        }

        if (Schema::hasTable('subject_internal_marks')) {
            Schema::table('subject_internal_marks', function (Blueprint $table) {
                $table->dropUnique('subj_internal_marks_result_item_unique');
            });
        }
    }
};
