<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->boolean('student_app_enabled')->default(false)->after('status');
            $table->unsignedInteger('student_app_price_per_device')->default(100)->after('student_app_enabled');
        });

        Schema::create('student_app_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->unique()->constrained('students')->cascadeOnDelete();
            $table->string('status')->default('pending'); // active, pending, suspended, expired
            $table->unsignedTinyInteger('allowed_devices')->default(1);
            $table->unsignedInteger('price_per_device')->default(100);
            $table->unsignedInteger('total_amount')->default(100);
            $table->string('payment_method')->nullable();
            $table->string('payment_reference')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        Schema::create('student_app_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('device_id', 120);
            $table->string('device_name', 120)->nullable();
            $table->string('platform', 30)->default('android');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'device_id']);
            $table->index(['institution_id', 'is_active']);
        });

        // Set institution panel subscription_plan to free for existing institutions
        DB::table('institutions')->update([
            'subscription_plan' => 'free',
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_app_devices');
        Schema::dropIfExists('student_app_subscriptions');

        Schema::table('institutions', function (Blueprint $table) {
            $table->dropColumn(['student_app_enabled', 'student_app_price_per_device']);
        });
    }
};
