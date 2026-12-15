<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('academic_classes', 'academic_year_id')) {
            Schema::table('academic_classes', function (Blueprint $table) {
                $table->foreignId('academic_year_id')
                    ->nullable()
                    ->after('institution_id')
                    ->constrained('academic_years')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('sections', 'academic_year_id')) {
            Schema::table('sections', function (Blueprint $table) {
                $table->foreignId('academic_year_id')
                    ->nullable()
                    ->after('academic_class_id')
                    ->constrained('academic_years')
                    ->nullOnDelete();
            });
        }

        // Backfill existing classes and sections to their institution's 2026/current academic year
        $institutions = DB::table('institutions')->get();
        foreach ($institutions as $inst) {
            $year2026 = DB::table('academic_years')
                ->where('institution_id', $inst->id)
                ->where(function ($q) {
                    $q->where('name', '2026')->orWhere('is_current', 1);
                })
                ->first();

            if ($year2026) {
                DB::table('academic_classes')
                    ->where('institution_id', $inst->id)
                    ->whereNull('academic_year_id')
                    ->update(['academic_year_id' => $year2026->id]);

                DB::table('sections')
                    ->where('institution_id', $inst->id)
                    ->whereNull('academic_year_id')
                    ->update(['academic_year_id' => $year2026->id]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->dropForeign(['academic_year_id']);
            $table->dropColumn('academic_year_id');
        });

        Schema::table('academic_classes', function (Blueprint $table) {
            $table->dropForeign(['academic_year_id']);
            $table->dropColumn('academic_year_id');
        });
    }
};
