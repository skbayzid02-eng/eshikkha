<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transport_vehicles', function (Blueprint $table) {
            $table->unique(['institution_id', 'registration_no'], 'transport_vehicles_inst_reg_no_unique');
        });

        Schema::table('inventory_items', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_items', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_movements', 'dedup_key')) {
                $table->string('dedup_key', 191)->nullable()->unique()->after('reference_no');
            }
            if (! Schema::hasColumn('inventory_movements', 'recorded_by_user_id')) {
                $table->foreignId('recorded_by_user_id')->nullable()->after('recorded_by')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            if (Schema::hasColumn('inventory_movements', 'recorded_by_user_id')) {
                $table->dropConstrainedForeignId('recorded_by_user_id');
            }
            if (Schema::hasColumn('inventory_movements', 'dedup_key')) {
                $table->dropColumn('dedup_key');
            }
        });

        Schema::table('inventory_items', function (Blueprint $table) {
            if (Schema::hasColumn('inventory_items', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('transport_vehicles', function (Blueprint $table) {
            $table->dropUnique('transport_vehicles_inst_reg_no_unique');
        });
    }
};
