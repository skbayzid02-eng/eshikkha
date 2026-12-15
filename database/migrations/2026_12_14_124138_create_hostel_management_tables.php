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
        Schema::create('hostel_buildings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->string('type', 30)->default('boys'); // boys, girls, mixed, madrasah_boarding
            $table->unsignedInteger('total_floors')->default(1);
            $table->foreignId('warden_teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->string('warden_name')->nullable();
            $table->string('warden_phone', 30)->nullable();
            $table->string('address_note')->nullable();
            $table->string('status', 20)->default('active'); // active, maintenance, closed
            $table->timestamps();
        });

        Schema::create('hostel_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('hostel_building_id')->constrained('hostel_buildings')->cascadeOnDelete();
            $table->string('room_number', 50);
            $table->string('floor_label', 50)->nullable();
            $table->string('room_type', 30)->default('dormitory'); // dormitory, shared, single, ac, hifz_hall
            $table->unsignedInteger('bed_capacity')->default(4);
            $table->decimal('monthly_seat_fee', 10, 2)->default(0);
            $table->decimal('monthly_meal_fee', 10, 2)->default(0);
            $table->string('status', 20)->default('available'); // available, full, maintenance
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['hostel_building_id', 'room_number']);
        });

        Schema::create('hostel_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('hostel_building_id')->constrained('hostel_buildings')->cascadeOnDelete();
            $table->foreignId('hostel_room_id')->constrained('hostel_rooms')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('bed_number', 40)->default('সিট-১');
            $table->decimal('monthly_seat_fee', 10, 2)->default(0);
            $table->decimal('monthly_meal_fee', 10, 2)->default(0);
            $table->string('meal_plan', 30)->default('full_board'); // full_board, two_meals, seat_only
            $table->date('check_in_date');
            $table->date('check_out_date')->nullable();
            $table->string('guardian_emergency_phone', 30)->nullable();
            $table->string('status', 20)->default('active'); // active, vacated, on_leave
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        Schema::create('hostel_gate_passes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('hostel_allocation_id')->constrained('hostel_allocations')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('pass_type', 30)->default('home_leave'); // home_leave, medical, day_out, emergency
            $table->dateTime('out_at');
            $table->dateTime('expected_return_at');
            $table->dateTime('actual_return_at')->nullable();
            $table->string('escort_name')->nullable();
            $table->string('escort_phone', 30)->nullable();
            $table->string('reason');
            $table->string('status', 20)->default('out'); // out, returned, cancelled
            $table->string('approved_by')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        Schema::create('hostel_meal_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('hostel_allocation_id')->constrained('hostel_allocations')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('log_date');
            $table->boolean('breakfast')->default(true);
            $table->boolean('lunch')->default(true);
            $table->boolean('dinner')->default(true);
            $table->string('night_roll_status', 20)->default('present'); // present, leave, absent
            $table->string('remarks')->nullable();
            $table->timestamps();

            $table->unique(['hostel_allocation_id', 'log_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hostel_meal_logs');
        Schema::dropIfExists('hostel_gate_passes');
        Schema::dropIfExists('hostel_allocations');
        Schema::dropIfExists('hostel_rooms');
        Schema::dropIfExists('hostel_buildings');
    }
};
