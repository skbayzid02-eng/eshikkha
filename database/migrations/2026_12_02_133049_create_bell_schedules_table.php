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
        Schema::create('bell_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('title');
            $table->string('bell_time', 10); // 24h HH:MM format
            $table->string('bell_type', 40)->default('period_start'); // assembly, period_start, period_end, break, prayer, dismissal, warning, custom
            $table->string('shift', 30)->default('day'); // morning, day, all
            $table->json('days')->nullable();
            $table->unsignedTinyInteger('ring_duration')->default(5);
            $table->unsignedTinyInteger('ring_count')->default(1);
            $table->string('sound_tone', 40)->default('classic_bell');
            $table->boolean('voice_announcement')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bell_schedules');
    }
};
