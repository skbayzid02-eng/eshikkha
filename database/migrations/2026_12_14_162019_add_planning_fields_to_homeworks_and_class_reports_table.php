<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('homeworks', function (Blueprint $table) {
            if (! Schema::hasColumn('homeworks', 'assigned_date')) {
                $table->date('assigned_date')->nullable()->after('description');
            }
        });

        Schema::table('class_reports', function (Blueprint $table) {
            if (! Schema::hasColumn('class_reports', 'plan_type')) {
                $table->string('plan_type', 20)->default('completed')->after('class_conducted');
            }
            if (! Schema::hasColumn('class_reports', 'next_class_plan')) {
                $table->text('next_class_plan')->nullable()->after('homework_assigned');
            }
            if (! Schema::hasColumn('class_reports', 'next_class_date')) {
                $table->date('next_class_date')->nullable()->after('next_class_plan');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('homeworks', function (Blueprint $table) {
            if (Schema::hasColumn('homeworks', 'assigned_date')) {
                $table->dropColumn('assigned_date');
            }
        });

        Schema::table('class_reports', function (Blueprint $table) {
            $cols = [];
            foreach (['plan_type', 'next_class_plan', 'next_class_date'] as $col) {
                if (Schema::hasColumn('class_reports', $col)) {
                    $cols[] = $col;
                }
            }
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
