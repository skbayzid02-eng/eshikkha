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
        Schema::create('exam_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('room_number', 100);
            $table->string('building', 150)->nullable();
            $table->unsignedTinyInteger('rows_count')->default(5);
            $table->unsignedTinyInteger('columns_count')->default(3);
            $table->unsignedTinyInteger('seats_per_bench')->default(2);
            $table->unsignedInteger('capacity')->default(30);
            $table->timestamps();
        });

        Schema::create('seat_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained('exams')->nullOnDelete();
            $table->string('exam_title');
            $table->foreignId('exam_room_id')->nullable()->constrained('exam_rooms')->nullOnDelete();
            $table->string('room_name', 150);
            $table->foreignId('invigilator_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->unsignedTinyInteger('rows_count')->default(5);
            $table->unsignedTinyInteger('columns_count')->default(3);
            $table->unsignedTinyInteger('seats_per_bench')->default(2);
            $table->string('allocation_mode', 40)->default('sequential'); // sequential, alternate_class
            $table->date('exam_date')->nullable();
            $table->string('shift', 30)->default('day');
            $table->timestamps();
        });

        Schema::create('seat_plan_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seat_plan_id')->constrained('seat_plans')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_class_id')->nullable()->constrained('academic_classes')->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->unsignedTinyInteger('row_no');
            $table->unsignedTinyInteger('col_no');
            $table->unsignedSmallInteger('bench_no');
            $table->unsignedTinyInteger('seat_index'); // 1..seats_per_bench
            $table->string('seat_code', 30);
            $table->timestamps();

            $table->unique(['seat_plan_id', 'student_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seat_plan_allocations');
        Schema::dropIfExists('seat_plans');
        Schema::dropIfExists('exam_rooms');
    }
};
