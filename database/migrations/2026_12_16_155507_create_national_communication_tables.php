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
        Schema::table('notices', function (Blueprint $table) {
            $table->string('scope_type', 30)->default('all_institutions')->after('audience');
            $table->string('target_division', 100)->nullable()->after('scope_type');
            $table->string('target_district', 100)->nullable()->after('target_division');
            $table->json('channels')->nullable()->after('sent_via_sms');
            $table->boolean('sent_via_email')->default(false)->after('channels');
            $table->boolean('sent_via_push')->default(false)->after('sent_via_email');
            $table->foreignId('created_by_user_id')->nullable()->after('sent_via_push')->constrained('users')->nullOnDelete();
        });

        Schema::create('notice_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notice_id')->constrained('notices')->cascadeOnDelete();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('recipient_role', 30);
            $table->string('recipient_name');
            $table->string('recipient_email')->nullable();
            $table->string('recipient_phone', 50)->nullable();
            $table->foreignId('push_notification_id')->nullable()->constrained('push_notifications')->nullOnDelete();
            $table->string('push_status', 20)->default('skipped');
            $table->string('sms_status', 20)->default('skipped');
            $table->string('email_status', 20)->default('skipped');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['notice_id', 'user_id']);
            $table->index(['notice_id', 'read_at']);
            $table->index(['user_id', 'read_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notice_deliveries');

        Schema::table('notices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropColumn([
                'scope_type',
                'target_division',
                'target_district',
                'channels',
                'sent_via_email',
                'sent_via_push',
            ]);
        });
    }
};
