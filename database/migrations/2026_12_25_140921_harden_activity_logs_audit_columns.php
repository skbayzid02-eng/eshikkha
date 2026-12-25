<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('activity_logs')) {
            Schema::table('activity_logs', function (Blueprint $table) {
                if (! Schema::hasColumn('activity_logs', 'old_data')) {
                    $table->json('old_data')->nullable()->after('changes');
                }
                if (! Schema::hasColumn('activity_logs', 'new_data')) {
                    $table->json('new_data')->nullable()->after('old_data');
                }
                if (! Schema::hasColumn('activity_logs', 'reference_id')) {
                    $table->string('reference_id', 120)->nullable()->after('subject_id');
                    $table->index(['institution_id', 'reference_id'], 'activity_logs_inst_ref_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('activity_logs')) {
            Schema::table('activity_logs', function (Blueprint $table) {
                $table->dropIndex('activity_logs_inst_ref_idx');
                foreach (['old_data', 'new_data', 'reference_id'] as $col) {
                    if (Schema::hasColumn('activity_logs', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
