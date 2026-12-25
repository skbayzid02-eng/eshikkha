<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_classes', function (Blueprint $table) {
            if (! Schema::hasColumn('academic_classes', 'is_archived')) {
                $table->boolean('is_archived')->default(false)->after('medium');
            }
            if (! Schema::hasColumn('academic_classes', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('is_archived');
            }

            $table->unique(
                ['institution_id', 'academic_year_id', 'name'],
                'academic_classes_inst_year_name_unique'
            );
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->unique(
                ['institution_id', 'academic_class_id', 'academic_year_id', 'name'],
                'sections_inst_class_year_name_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->dropUnique('sections_inst_class_year_name_unique');
        });

        Schema::table('academic_classes', function (Blueprint $table) {
            $table->dropUnique('academic_classes_inst_year_name_unique');

            if (Schema::hasColumn('academic_classes', 'archived_at')) {
                $table->dropColumn('archived_at');
            }
            if (Schema::hasColumn('academic_classes', 'is_archived')) {
                $table->dropColumn('is_archived');
            }
        });
    }
};
