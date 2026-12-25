<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Normalize blank EIIN strings to NULL so multiple NULL EIINs are allowed while non-null EIINs are unique
        DB::table('institutions')->where('eiin', '')->update(['eiin' => null]);

        Schema::table('institutions', function (Blueprint $table) {
            if (! Schema::hasColumn('institutions', 'deleted_at')) {
                $table->softDeletes();
            }

            $table->unique('eiin', 'institutions_eiin_unique');
        });

        Schema::table('academic_classes', function (Blueprint $table) {
            if (! Schema::hasColumn('academic_classes', 'program_type')) {
                $table->string('program_type', 30)->default('school')->after('numeric_level');
            }
        });

        Schema::table('sections', function (Blueprint $table) {
            if (! Schema::hasColumn('sections', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            if (Schema::hasColumn('sections', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('academic_classes', function (Blueprint $table) {
            if (Schema::hasColumn('academic_classes', 'program_type')) {
                $table->dropColumn('program_type');
            }
        });

        Schema::table('institutions', function (Blueprint $table) {
            $table->dropUnique('institutions_eiin_unique');
            if (Schema::hasColumn('institutions', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
