<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('bus_number', 50);
            $table->string('registration_no', 80);
            $table->string('vehicle_type', 40)->default('school_bus');
            $table->unsignedInteger('seat_capacity')->default(40);
            $table->string('driver_name');
            $table->string('driver_phone', 30);
            $table->string('driver_license_no', 80)->nullable();
            $table->string('helper_name')->nullable();
            $table->string('helper_phone', 30)->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        Schema::create('transport_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transport_vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->string('start_point');
            $table->string('end_point');
            $table->decimal('monthly_fee', 10, 2)->default(1000);
            $table->string('departure_time', 30)->nullable();
            $table->string('return_time', 30)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        Schema::create('transport_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transport_route_id')->constrained()->cascadeOnDelete();
            $table->string('stop_name');
            $table->string('pickup_time', 30)->nullable();
            $table->string('drop_time', 30)->nullable();
            $table->decimal('monthly_fee', 10, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();

            $table->index(['transport_route_id', 'sort_order']);
        });

        Schema::create('transport_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transport_vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transport_route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transport_stop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('seat_no', 30)->nullable();
            $table->decimal('monthly_fee', 10, 2)->default(1000);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
            $table->index(['transport_vehicle_id', 'status']);
            $table->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_allocations');
        Schema::dropIfExists('transport_stops');
        Schema::dropIfExists('transport_routes');
        Schema::dropIfExists('transport_vehicles');
    }
};
