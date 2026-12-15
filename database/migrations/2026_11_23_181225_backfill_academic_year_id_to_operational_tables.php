<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tables = [
            'exams',
            'exam_results',
            'fees',
            'class_routines',
            'homeworks',
            'notices',
            'class_reports',
            'attendances',
            'gate_attendances',
            'class_attendances',
            'academic_classes',
            'sections',
        ];

        $institutions = DB::table('institutions')->get();

        foreach ($institutions as $inst) {
            $year2026 = DB::table('academic_years')
                ->where('institution_id', $inst->id)
                ->where(function ($q) {
                    $q->where('name', '2026')->orWhere('is_current', 1);
                })
                ->orderByRaw("CASE WHEN name = '2026' THEN 0 ELSE 1 END")
                ->first();

            if (! $year2026) {
                continue;
            }

            foreach ($tables as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'academic_year_id')) {
                    DB::table($table)
                        ->where('institution_id', $inst->id)
                        ->whereNull('academic_year_id')
                        ->update(['academic_year_id' => $year2026->id]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op: backfill is safe and should not nullify valid relations
    }
};
