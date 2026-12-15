<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('attendances') && ! Schema::hasColumn('attendances', 'academic_year_id')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->foreignId('academic_year_id')->nullable()->after('teacher_id')->constrained('academic_years')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('attendances') && Schema::hasColumn('attendances', 'academic_year_id')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->dropConstrainedForeignId('academic_year_id');
            });
        }
    }
};
