<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = ['exams', 'exam_results', 'fees', 'class_routines', 'homeworks', 'notices', 'class_reports'];
        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'academic_year_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        $tables = ['exams', 'exam_results', 'fees', 'class_routines', 'homeworks', 'notices', 'class_reports'];
        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'academic_year_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('academic_year_id');
                });
            }
        }
    }
};
