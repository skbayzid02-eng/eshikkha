<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_messages', function (Blueprint $table) {
            $table->foreignId('academic_year_id')->nullable()->after('institution_id')->constrained('academic_years')->nullOnDelete();
            $table->string('category', 100)->default('report')->after('sender_role');
            $table->string('attachment_path')->nullable()->after('message');
            $table->boolean('sent_via_sms')->default(false)->after('attachment_path');
            $table->string('sms_phone', 50)->nullable()->after('sent_via_sms');
        });
    }

    public function down(): void
    {
        Schema::table('student_messages', function (Blueprint $table) {
            $table->dropForeign(['academic_year_id']);
            $table->dropColumn([
                'academic_year_id',
                'category',
                'attachment_path',
                'sent_via_sms',
                'sms_phone',
            ]);
        });
    }
};
