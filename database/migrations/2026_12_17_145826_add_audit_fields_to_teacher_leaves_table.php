<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_leaves', function (Blueprint $table) {
            $table->timestamp('reviewed_at')->nullable()->after('admin_remarks');
            $table->string('cancelled_by')->nullable()->after('reviewed_at');
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
            $table->index(['institution_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('teacher_leaves', function (Blueprint $table) {
            $table->dropIndex(['institution_id', 'status']);
            $table->dropColumn(['reviewed_at', 'cancelled_by', 'cancelled_at']);
        });
    }
};
