<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_calendar_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('notice_id')->nullable()->constrained('notices')->nullOnDelete();
            $table->string('title');
            $table->string('event_type', 30)->default('government_holiday');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('days_count')->default(1);
            $table->boolean('is_school_closed')->default(true);
            $table->string('audience', 30)->default('all');
            $table->text('description')->nullable();
            $table->timestamp('notice_published_at')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'start_date']);
            $table->index(['institution_id', 'event_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_calendar_events');
    }
};
