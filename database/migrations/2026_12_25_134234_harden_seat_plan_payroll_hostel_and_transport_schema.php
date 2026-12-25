<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // #44. Seat Plan Allocations: add institution_id column + index (backfilled from seat_plans)
        if (Schema::hasTable('seat_plan_allocations')) {
            Schema::table('seat_plan_allocations', function (Blueprint $table) {
                if (! Schema::hasColumn('seat_plan_allocations', 'institution_id')) {
                    $table->foreignId('institution_id')
                        ->nullable()
                        ->after('id')
                        ->constrained('institutions')
                        ->cascadeOnDelete();
                }
            });

            $plans = DB::table('seat_plans')->pluck('institution_id', 'id');
            foreach ($plans as $planId => $instId) {
                DB::table('seat_plan_allocations')
                    ->where('seat_plan_id', $planId)
                    ->whereNull('institution_id')
                    ->update(['institution_id' => $instId]);
            }

            Schema::table('seat_plan_allocations', function (Blueprint $table) {
                $table->index(['institution_id', 'seat_plan_id'], 'seat_plan_alloc_inst_plan_idx');
            });
        }

        // #45. Financial Tables: link teacher_payrolls to teacher_salary_structures safely
        if (Schema::hasTable('teacher_payrolls')) {
            Schema::table('teacher_payrolls', function (Blueprint $table) {
                if (! Schema::hasColumn('teacher_payrolls', 'teacher_salary_structure_id')) {
                    $table->foreignId('teacher_salary_structure_id')
                        ->nullable()
                        ->after('teacher_id')
                        ->constrained('teacher_salary_structures')
                        ->nullOnDelete();
                }
            });
        }

        // #46. Hostel Database: active_lock unique constraints for student & bed + soft deletes on rooms/buildings
        if (Schema::hasTable('hostel_buildings')) {
            Schema::table('hostel_buildings', function (Blueprint $table) {
                if (! Schema::hasColumn('hostel_buildings', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        if (Schema::hasTable('hostel_rooms')) {
            Schema::table('hostel_rooms', function (Blueprint $table) {
                if (! Schema::hasColumn('hostel_rooms', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        if (Schema::hasTable('hostel_allocations')) {
            Schema::table('hostel_allocations', function (Blueprint $table) {
                if (! Schema::hasColumn('hostel_allocations', 'active_lock')) {
                    $table->unsignedTinyInteger('active_lock')->nullable()->after('status');
                }
            });

            // Backfill active_lock for currently active / on_leave allocations
            DB::table('hostel_allocations')
                ->whereIn('status', ['active', 'on_leave'])
                ->update(['active_lock' => 1]);

            Schema::table('hostel_allocations', function (Blueprint $table) {
                $table->unique(
                    ['institution_id', 'student_id', 'active_lock'],
                    'hostel_alloc_active_student_unique'
                );
                $table->unique(
                    ['institution_id', 'hostel_room_id', 'bed_number', 'active_lock'],
                    'hostel_alloc_active_bed_unique'
                );
            });
        }

        // #47. Transport Database: active_lock unique constraints for student & vehicle seat_no
        if (Schema::hasTable('transport_allocations')) {
            Schema::table('transport_allocations', function (Blueprint $table) {
                if (! Schema::hasColumn('transport_allocations', 'active_lock')) {
                    $table->unsignedTinyInteger('active_lock')->nullable()->after('status');
                }
            });

            DB::table('transport_allocations')
                ->where('status', 'active')
                ->update(['active_lock' => 1]);

            Schema::table('transport_allocations', function (Blueprint $table) {
                $table->unique(
                    ['institution_id', 'student_id', 'active_lock'],
                    'transport_alloc_active_student_unique'
                );
                $table->unique(
                    ['institution_id', 'transport_vehicle_id', 'seat_no', 'active_lock'],
                    'transport_alloc_active_seat_unique'
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('transport_allocations')) {
            Schema::table('transport_allocations', function (Blueprint $table) {
                $table->dropUnique('transport_alloc_active_student_unique');
                $table->dropUnique('transport_alloc_active_seat_unique');
                if (Schema::hasColumn('transport_allocations', 'active_lock')) {
                    $table->dropColumn('active_lock');
                }
            });
        }

        if (Schema::hasTable('hostel_allocations')) {
            Schema::table('hostel_allocations', function (Blueprint $table) {
                $table->dropUnique('hostel_alloc_active_student_unique');
                $table->dropUnique('hostel_alloc_active_bed_unique');
                if (Schema::hasColumn('hostel_allocations', 'active_lock')) {
                    $table->dropColumn('active_lock');
                }
            });
        }

        if (Schema::hasTable('hostel_rooms')) {
            Schema::table('hostel_rooms', function (Blueprint $table) {
                if (Schema::hasColumn('hostel_rooms', 'deleted_at')) {
                    $table->dropSoftDeletes();
                }
            });
        }

        if (Schema::hasTable('hostel_buildings')) {
            Schema::table('hostel_buildings', function (Blueprint $table) {
                if (Schema::hasColumn('hostel_buildings', 'deleted_at')) {
                    $table->dropSoftDeletes();
                }
            });
        }

        if (Schema::hasTable('teacher_payrolls')) {
            Schema::table('teacher_payrolls', function (Blueprint $table) {
                if (Schema::hasColumn('teacher_payrolls', 'teacher_salary_structure_id')) {
                    $table->dropConstrainedForeignId('teacher_salary_structure_id');
                }
            });
        }

        if (Schema::hasTable('seat_plan_allocations')) {
            Schema::table('seat_plan_allocations', function (Blueprint $table) {
                $table->dropIndex('seat_plan_alloc_inst_plan_idx');
                if (Schema::hasColumn('seat_plan_allocations', 'institution_id')) {
                    $table->dropConstrainedForeignId('institution_id');
                }
            });
        }
    }
};
