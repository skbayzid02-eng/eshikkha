<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_leaves', function (Blueprint $table) {
            $table->string('applied_by_type', 20)->default('student')->after('student_id');
            $table->string('guardian_name')->nullable()->after('applied_by_type');
            $table->string('guardian_phone', 30)->nullable()->after('guardian_name');
            $table->string('guardian_relation', 50)->nullable()->after('guardian_phone');
            $table->text('admin_remarks')->nullable()->after('approved_by');
            $table->timestamp('reviewed_at')->nullable()->after('admin_remarks');
            $table->string('cancelled_by')->nullable()->after('reviewed_at');
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');

            $table->index(['institution_id', 'status']);
            $table->index(['institution_id', 'applied_by_type']);
        });
    }

    public function down(): void
    {
        Schema::table('student_leaves', function (Blueprint $table) {
            $table->dropIndex(['institution_id', 'status']);
            $table->dropIndex(['institution_id', 'applied_by_type']);
            $table->dropColumn([
                'applied_by_type',
                'guardian_name',
                'guardian_phone',
                'guardian_relation',
                'admin_remarks',
                'reviewed_at',
                'cancelled_by',
                'cancelled_at',
            ]);
        });
    }
};
