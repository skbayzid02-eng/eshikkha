<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // #51. Missing Unique Constraints: exams(institution_id, academic_year_id, exam_code) & exam_rooms(institution_id, room_number)
        if (Schema::hasTable('exams')) {
            Schema::table('exams', function (Blueprint $table) {
                if (! Schema::hasColumn('exams', 'exam_code')) {
                    $table->string('exam_code', 50)->nullable()->after('title');
                }
            });

            Schema::table('exams', function (Blueprint $table) {
                $table->unique(
                    ['institution_id', 'academic_year_id', 'exam_code'],
                    'exams_inst_year_code_unique'
                );
            });
        }

        if (Schema::hasTable('exam_rooms')) {
            // Safely deduplicate existing room_number collisions before adding unique constraint
            $duplicateRooms = DB::table('exam_rooms')
                ->select('institution_id', 'room_number')
                ->groupBy('institution_id', 'room_number')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            foreach ($duplicateRooms as $dup) {
                $rows = DB::table('exam_rooms')
                    ->where('institution_id', $dup->institution_id)
                    ->where('room_number', $dup->room_number)
                    ->orderBy('id')
                    ->get();

                foreach ($rows->slice(1) as $extra) {
                    DB::table('exam_rooms')
                        ->where('id', $extra->id)
                        ->update(['room_number' => $extra->room_number.'-'.$extra->id]);
                }
            }

            Schema::table('exam_rooms', function (Blueprint $table) {
                $table->unique(
                    ['institution_id', 'room_number'],
                    'exam_rooms_inst_room_no_unique'
                );
            });
        }

        // #50. Composite Tenant Unique Keys on Parent Tables: UNIQUE(institution_id, id)
        // Required by InnoDB so child tables can reference (institution_id, <fk_id>) via Composite Foreign Keys.
        $parentTables = [
            'academic_years' => 'academic_years_inst_id_unique',
            'academic_classes' => 'academic_classes_inst_id_unique',
            'sections' => 'sections_inst_id_unique',
            'students' => 'students_inst_id_unique',
            'teachers' => 'teachers_inst_id_unique',
            'exams' => 'exams_inst_id_unique',
            'library_books' => 'library_books_inst_id_unique',
            'transport_vehicles' => 'transport_vehicles_inst_id_unique',
            'hostel_rooms' => 'hostel_rooms_inst_id_unique',
        ];

        foreach ($parentTables as $tableName => $indexName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->unique(['institution_id', 'id'], $indexName);
                });
            }
        }

        // #50. Real Database-Level Composite Foreign Keys (MySQL / PostgreSQL; SQLite enforces via Eloquent booted() guards)
        if (DB::getDriverName() !== 'sqlite') {
            $compositeForeignKeys = [
                ['sections', ['institution_id', 'academic_class_id'], 'academic_classes', 'fk_sections_inst_class'],
                ['student_enrollments', ['institution_id', 'student_id'], 'students', 'fk_enrollments_inst_student'],
                ['student_enrollments', ['institution_id', 'academic_year_id'], 'academic_years', 'fk_enrollments_inst_year'],
                ['student_enrollments', ['institution_id', 'academic_class_id'], 'academic_classes', 'fk_enrollments_inst_class'],
                ['exam_results', ['institution_id', 'exam_id'], 'exams', 'fk_exam_results_inst_exam'],
                ['exam_results', ['institution_id', 'student_id'], 'students', 'fk_exam_results_inst_student'],
                ['fees', ['institution_id', 'student_id'], 'students', 'fk_fees_inst_student'],
                ['teacher_payrolls', ['institution_id', 'teacher_id'], 'teachers', 'fk_payrolls_inst_teacher'],
                ['library_issues', ['institution_id', 'library_book_id'], 'library_books', 'fk_lib_issues_inst_book'],
                ['library_issues', ['institution_id', 'student_id'], 'students', 'fk_lib_issues_inst_student'],
                ['transport_allocations', ['institution_id', 'transport_vehicle_id'], 'transport_vehicles', 'fk_transport_alloc_inst_vehicle'],
                ['transport_allocations', ['institution_id', 'student_id'], 'students', 'fk_transport_alloc_inst_student'],
                ['hostel_allocations', ['institution_id', 'hostel_room_id'], 'hostel_rooms', 'fk_hostel_alloc_inst_room'],
                ['hostel_allocations', ['institution_id', 'student_id'], 'students', 'fk_hostel_alloc_inst_student'],
            ];

            foreach ($compositeForeignKeys as [$childTable, $childCols, $parentTable, $fkName]) {
                if (Schema::hasTable($childTable) && Schema::hasTable($parentTable)) {
                    Schema::table($childTable, function (Blueprint $table) use ($childCols, $parentTable, $fkName) {
                        $table->foreign($childCols, $fkName)
                            ->references(['institution_id', 'id'])
                            ->on($parentTable);
                    });
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $dropFks = [
                ['hostel_allocations', 'fk_hostel_alloc_inst_student'],
                ['hostel_allocations', 'fk_hostel_alloc_inst_room'],
                ['transport_allocations', 'fk_transport_alloc_inst_student'],
                ['transport_allocations', 'fk_transport_alloc_inst_vehicle'],
                ['library_issues', 'fk_lib_issues_inst_student'],
                ['library_issues', 'fk_lib_issues_inst_book'],
                ['teacher_payrolls', 'fk_payrolls_inst_teacher'],
                ['fees', 'fk_fees_inst_student'],
                ['exam_results', 'fk_exam_results_inst_student'],
                ['exam_results', 'fk_exam_results_inst_exam'],
                ['student_enrollments', 'fk_enrollments_inst_class'],
                ['student_enrollments', 'fk_enrollments_inst_year'],
                ['student_enrollments', 'fk_enrollments_inst_student'],
                ['sections', 'fk_sections_inst_class'],
            ];

            foreach ($dropFks as [$childTable, $fkName]) {
                if (Schema::hasTable($childTable)) {
                    Schema::table($childTable, function (Blueprint $table) use ($fkName) {
                        $table->dropForeign($fkName);
                    });
                }
            }
        }

        $parentTables = [
            'hostel_rooms' => 'hostel_rooms_inst_id_unique',
            'transport_vehicles' => 'transport_vehicles_inst_id_unique',
            'library_books' => 'library_books_inst_id_unique',
            'exams' => 'exams_inst_id_unique',
            'teachers' => 'teachers_inst_id_unique',
            'students' => 'students_inst_id_unique',
            'sections' => 'sections_inst_id_unique',
            'academic_classes' => 'academic_classes_inst_id_unique',
            'academic_years' => 'academic_years_inst_id_unique',
        ];

        foreach ($parentTables as $tableName => $indexName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->dropUnique($indexName);
                });
            }
        }

        if (Schema::hasTable('exam_rooms')) {
            Schema::table('exam_rooms', function (Blueprint $table) {
                $table->dropUnique('exam_rooms_inst_room_no_unique');
            });
        }

        if (Schema::hasTable('exams')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->dropUnique('exams_inst_year_code_unique');
                if (Schema::hasColumn('exams', 'exam_code')) {
                    $table->dropColumn('exam_code');
                }
            });
        }
    }
};
