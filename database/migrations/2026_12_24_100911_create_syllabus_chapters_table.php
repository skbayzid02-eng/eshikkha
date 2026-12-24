<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('syllabus_chapters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('academic_class_id')->nullable()->constrained('academic_classes')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_name', 150);
            $table->string('chapter_title', 255);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('pending'); // pending, in_progress, completed
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('client_mutation_id', 120)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['institution_id', 'academic_class_id', 'subject_name'], 'sc_inst_class_subject_idx');
            $table->index(['institution_id', 'status'], 'sc_inst_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('syllabus_chapters');
    }
};
