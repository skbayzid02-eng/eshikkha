<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_fee_payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('student_fee_payments', 'collected_by_teacher_id')) {
                $table->foreignId('collected_by_teacher_id')
                    ->nullable()
                    ->after('collected_by_user_id')
                    ->constrained('teachers')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('student_fee_payments', function (Blueprint $table): void {
            if (Schema::hasColumn('student_fee_payments', 'collected_by_teacher_id')) {
                $table->dropConstrainedForeignId('collected_by_teacher_id');
            }
        });
    }
};
