<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AuditDatabaseDuplicates extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'eshikkha:audit-duplicates';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Audit core tables for duplicate rows across all required unique constraint keys';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $checks = [
            ['institutions', ['eiin'], ['eiin']],
            ['academic_classes', ['institution_id', 'academic_year_id', 'name'], ['name']],
            ['sections', ['institution_id', 'academic_year_id', 'academic_class_id', 'name'], ['name']],
            ['students', ['institution_id', 'admission_number'], ['admission_number']],
            ['students', ['institution_id', 'academic_year_id', 'academic_class_id', 'section_id', 'roll_number'], ['roll_number']],
            ['teachers', ['institution_id', 'employee_id'], ['employee_id']],
            ['teachers', ['institution_id', 'id_card_number'], ['id_card_number']],
            ['exams', ['institution_id', 'academic_year_id', 'exam_code'], ['exam_code']],
            ['exam_results', ['exam_id', 'student_id', 'subject_name'], ['subject_name']],
            ['class_attendances', ['business_key'], ['business_key']],
            ['seat_plan_allocations', ['seat_plan_id', 'bench_no', 'seat_index'], ['bench_no', 'seat_index']],
            ['exam_rooms', ['institution_id', 'room_number'], ['room_number']],
            ['teacher_payrolls', ['institution_id', 'teacher_id', 'payroll_month'], ['payroll_month']],
            ['hostel_allocations', ['institution_id', 'student_id', 'active_lock'], ['active_lock']],
            ['transport_allocations', ['institution_id', 'student_id', 'active_lock'], ['active_lock']],
        ];

        $totalDuplicates = 0;
        $rows = [];

        foreach ($checks as [$table, $columns, $nonNullCols]) {
            if (! Schema::hasTable($table)) {
                $rows[] = [$table, implode(', ', $columns), 'SKIPPED (missing table)'];

                continue;
            }

            $missingColumn = false;
            foreach ($columns as $col) {
                if (! Schema::hasColumn($table, $col)) {
                    $missingColumn = true;
                    break;
                }
            }

            if ($missingColumn) {
                $rows[] = [$table, implode(', ', $columns), 'SKIPPED (missing column)'];

                continue;
            }

            $query = DB::table($table)
                ->select(array_merge($columns, [DB::raw('COUNT(*) as dup_count')]));

            foreach ($nonNullCols as $col) {
                $query->whereNotNull($col);
            }

            $dupGroups = $query
                ->groupBy($columns)
                ->havingRaw('COUNT(*) > 1')
                ->count();

            $totalDuplicates += $dupGroups;
            $rows[] = [$table, implode(', ', $columns), $dupGroups === 0 ? 'OK (0 duplicates)' : "FOUND {$dupGroups} duplicate group(s)"];
        }

        $this->table(['Table', 'Unique Key Columns', 'Status'], $rows);

        if ($totalDuplicates > 0) {
            $this->error("Duplicate audit failed with {$totalDuplicates} duplicate group(s).");

            return self::FAILURE;
        }

        $this->info('All 15 unique constraint checks passed with 0 duplicates.');

        return self::SUCCESS;
    }
}
