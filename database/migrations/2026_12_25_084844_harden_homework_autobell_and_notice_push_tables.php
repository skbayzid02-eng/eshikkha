<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Homework hardening: soft deletes (preserve submission history), subject_id, notification tracking
        Schema::table('homeworks', function (Blueprint $table) {
            if (! Schema::hasColumn('homeworks', 'subject_id')) {
                $table->foreignId('subject_id')->nullable()->after('teacher_id')->constrained('subjects')->nullOnDelete();
            }
            if (! Schema::hasColumn('homeworks', 'notification_sent_count')) {
                $table->unsignedInteger('notification_sent_count')->default(0)->after('status');
            }
            if (! Schema::hasColumn('homeworks', 'notification_sent_at')) {
                $table->timestamp('notification_sent_at')->nullable()->after('notification_sent_count');
            }
            if (! Schema::hasColumn('homeworks', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        if (! Schema::hasTable('homework_revisions')) {
            Schema::create('homework_revisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('homework_id')->constrained('homeworks')->cascadeOnDelete();
                $table->foreignId('edited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->json('old_data');
                $table->json('new_data');
                $table->timestamps();
            });
        }

        // 2. Auto Bell hardening: schedule_mode (regular/exam), weekly_off_days, duplicate-time unique constraint, history
        Schema::table('bell_schedules', function (Blueprint $table) {
            if (! Schema::hasColumn('bell_schedules', 'schedule_mode')) {
                $table->string('schedule_mode', 20)->default('regular')->after('shift'); // regular, exam
            }
            if (! Schema::hasColumn('bell_schedules', 'weekly_off_days')) {
                $table->json('weekly_off_days')->nullable()->after('days');
            }
        });

        // Deduplicate any conflicting bell_schedules at identical time before adding unique constraint
        $duplicateBells = DB::table('bell_schedules')
            ->select('institution_id', 'academic_year_id', 'shift', 'schedule_mode', 'bell_time', DB::raw('MAX(id) as keep_id'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('institution_id', 'academic_year_id', 'shift', 'schedule_mode', 'bell_time')
            ->having('cnt', '>', 1)
            ->get();

        foreach ($duplicateBells as $dup) {
            DB::table('bell_schedules')
                ->where('institution_id', $dup->institution_id)
                ->where('academic_year_id', $dup->academic_year_id)
                ->where('shift', $dup->shift)
                ->where('schedule_mode', $dup->schedule_mode)
                ->where('bell_time', $dup->bell_time)
                ->where('id', '!=', $dup->keep_id)
                ->delete();
        }

        Schema::table('bell_schedules', function (Blueprint $table) {
            $table->unique(
                ['institution_id', 'academic_year_id', 'shift', 'schedule_mode', 'bell_time'],
                'bell_schedules_inst_year_shift_mode_time_unique'
            );
        });

        if (! Schema::hasTable('bell_schedule_histories')) {
            Schema::create('bell_schedule_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('bell_schedule_id')->nullable()->constrained('bell_schedules')->nullOnDelete();
                $table->string('action', 30); // created, updated, toggled, deleted, imported
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // 3. Notices & Push Notifications hardening: draft/published, class/section target, revisions, delivery & dedup
        Schema::table('notices', function (Blueprint $table) {
            if (! Schema::hasColumn('notices', 'status')) {
                $table->string('status', 20)->default('published')->after('audience'); // draft, published
            }
            if (! Schema::hasColumn('notices', 'academic_class_id')) {
                $table->foreignId('academic_class_id')->nullable()->after('academic_year_id')->constrained('academic_classes')->nullOnDelete();
            }
            if (! Schema::hasColumn('notices', 'section_id')) {
                $table->foreignId('section_id')->nullable()->after('academic_class_id')->constrained('sections')->nullOnDelete();
            }
            if (Schema::hasColumn('notices', 'published_at')) {
                $table->date('published_at')->nullable()->change();
            }
        });

        if (! Schema::hasTable('notice_revisions')) {
            Schema::create('notice_revisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('notice_id')->constrained('notices')->cascadeOnDelete();
                $table->unsignedInteger('version_number')->default(1);
                $table->string('title');
                $table->text('content');
                $table->string('audience', 50)->nullable();
                $table->string('status', 20)->default('published');
                $table->foreignId('edited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        Schema::table('push_campaigns', function (Blueprint $table) {
            if (! Schema::hasColumn('push_campaigns', 'dedup_key')) {
                $table->string('dedup_key', 191)->nullable()->unique()->after('institution_id');
            }
            if (! Schema::hasColumn('push_campaigns', 'delivery_status')) {
                $table->string('delivery_status', 20)->default('sent')->after('delivery_channel');
            }
            if (! Schema::hasColumn('push_campaigns', 'failed_count')) {
                $table->unsignedInteger('failed_count')->default(0)->after('fcm_sent_count');
            }
            if (! Schema::hasColumn('push_campaigns', 'retry_count')) {
                $table->unsignedInteger('retry_count')->default(0)->after('failed_count');
            }
            if (! Schema::hasColumn('push_campaigns', 'deep_link_screen')) {
                $table->string('deep_link_screen', 120)->nullable()->after('category');
            }
        });

        Schema::table('push_notifications', function (Blueprint $table) {
            if (! Schema::hasColumn('push_notifications', 'push_campaign_id')) {
                $table->foreignId('push_campaign_id')->nullable()->after('institution_id')->constrained('push_campaigns')->nullOnDelete();
            }
            if (! Schema::hasColumn('push_notifications', 'delivery_status')) {
                $table->string('delivery_status', 20)->default('delivered')->after('type');
            }
            if (! Schema::hasColumn('push_notifications', 'retry_count')) {
                $table->unsignedTinyInteger('retry_count')->default(0)->after('delivery_status');
            }
            if (! Schema::hasColumn('push_notifications', 'deep_link_screen')) {
                $table->string('deep_link_screen', 120)->nullable()->after('type');
            }

            $table->unique(['push_campaign_id', 'user_id'], 'push_notifications_campaign_user_unique');
        });
    }

    public function down(): void
    {
        Schema::table('push_notifications', function (Blueprint $table) {
            $table->dropUnique('push_notifications_campaign_user_unique');
            if (Schema::hasColumn('push_notifications', 'push_campaign_id')) {
                $table->dropConstrainedForeignId('push_campaign_id');
            }
            foreach (['deep_link_screen', 'retry_count', 'delivery_status'] as $col) {
                if (Schema::hasColumn('push_notifications', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('push_campaigns', function (Blueprint $table) {
            foreach (['deep_link_screen', 'retry_count', 'failed_count', 'delivery_status', 'dedup_key'] as $col) {
                if (Schema::hasColumn('push_campaigns', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('notice_revisions');

        Schema::table('notices', function (Blueprint $table) {
            foreach (['section_id', 'academic_class_id'] as $fk) {
                if (Schema::hasColumn('notices', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            if (Schema::hasColumn('notices', 'status')) {
                $table->dropColumn('status');
            }
        });

        Schema::dropIfExists('bell_schedule_histories');

        Schema::table('bell_schedules', function (Blueprint $table) {
            $table->dropUnique('bell_schedules_inst_year_shift_mode_time_unique');
            foreach (['weekly_off_days', 'schedule_mode'] as $col) {
                if (Schema::hasColumn('bell_schedules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('homework_revisions');

        Schema::table('homeworks', function (Blueprint $table) {
            if (Schema::hasColumn('homeworks', 'subject_id')) {
                $table->dropConstrainedForeignId('subject_id');
            }
            foreach (['deleted_at', 'notification_sent_at', 'notification_sent_count'] as $col) {
                if (Schema::hasColumn('homeworks', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
