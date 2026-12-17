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
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('platform_name')->default('eShikkha Smart Education Platform');
            $table->string('platform_name_bn')->default('ই-শিক্ষা বাংলাদেশ');
            $table->string('support_email')->default('support@eshikkha.com');
            $table->string('support_phone', 40)->default('01700-000001');
            $table->string('helpline_hours', 120)->default('শনি - বৃহস্পতি, সকাল ৯:০০ - রাত ৯:০০');
            $table->string('official_website')->nullable()->default('https://eshikkha.com');
            $table->unsignedInteger('default_student_app_price')->default(100);
            $table->string('default_academic_year', 20)->default('2026');
            $table->string('timezone', 60)->default('Asia/Dhaka');
            $table->boolean('allow_institution_registration')->default(true);
            $table->string('footer_notice', 500)->nullable();
            $table->boolean('maintenance_mode')->default(false);
            $table->string('maintenance_title')->default('সিস্টেম রক্ষণাবেক্ষণ চলছে (Maintenance Mode)');
            $table->text('maintenance_message')->nullable();
            $table->timestamp('maintenance_ends_at')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('app_versions', function (Blueprint $table) {
            $table->id();
            $table->string('app_key', 30)->unique(); // teacher, student, guardian
            $table->string('app_name');
            $table->string('latest_version', 30)->default('1.0.0');
            $table->string('min_supported_version', 30)->default('1.0.0');
            $table->unsignedInteger('build_number')->default(1);
            $table->boolean('force_update')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('android_download_url')->nullable();
            $table->string('ios_download_url')->nullable();
            $table->text('release_notes')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('app_versions');
        Schema::dropIfExists('platform_settings');
    }
};
