<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('sender_name');
            $table->string('sender_role', 100)->default('institution_admin');
            $table->string('category', 100)->default('সাধারণ বার্তা');
            $table->string('title');
            $table->text('message');
            $table->string('attachment_path')->nullable();
            $table->boolean('sent_via_sms')->default(false);
            $table->string('sms_phone', 50)->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_messages');
    }
};
