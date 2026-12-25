<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            if (! Schema::hasColumn('attendances', 'source_channel')) {
                $table->string('source_channel', 30)->default('manual')->after('status');
            }

            $table->unique(
                ['institution_id', 'student_id', 'date'],
                'attendances_inst_student_date_unique'
            );
        });

        Schema::table('class_attendances', function (Blueprint $table) {
            if (! Schema::hasColumn('class_attendances', 'business_key')) {
                $table->string('business_key', 191)->nullable()->after('id');
            }
        });

        // Backfill business_key for any existing class_attendances rows before adding unique index
        $rows = DB::table('class_attendances')->whereNull('business_key')->get([
            'id', 'institution_id', 'student_id', 'academic_year_id', 'date', 'period_number', 'subject_id',
        ]);
        foreach ($rows as $row) {
            $key = implode(':', [
                (int) $row->institution_id,
                (int) $row->student_id,
                (int) ($row->academic_year_id ?? 0),
                substr((string) $row->date, 0, 10),
                (int) ($row->period_number ?? 0),
                (int) ($row->subject_id ?? 0),
            ]);
            DB::table('class_attendances')->where('id', $row->id)->update(['business_key' => $key]);
        }

        Schema::table('class_attendances', function (Blueprint $table) {
            $table->unique('business_key', 'class_attendances_business_key_unique');
        });

        if (! Schema::hasTable('attendance_audit_logs')) {
            Schema::create('attendance_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('attendance_id')->nullable()->constrained('attendances')->nullOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->date('date');
                $table->string('old_status', 30)->nullable();
                $table->string('new_status', 30);
                $table->string('old_remarks', 255)->nullable();
                $table->string('new_remarks', 255)->nullable();
                $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('source', 30)->default('manual');
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();

                $table->index(['institution_id', 'student_id', 'date']);
            });
        }

        if (! Schema::hasTable('attendance_notification_logs')) {
            Schema::create('attendance_notification_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('attendance_id')->nullable()->constrained('attendances')->nullOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->string('channel', 20); // push, sms
                $table->string('recipient', 191)->nullable();
                $table->string('status', 20); // sent, skipped, failed
                $table->string('provider_response', 255)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->index(['institution_id', 'attendance_id', 'channel'], 'att_notif_inst_att_channel_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_notification_logs');
        Schema::dropIfExists('attendance_audit_logs');

        Schema::table('class_attendances', function (Blueprint $table) {
            $table->dropUnique('class_attendances_business_key_unique');
            if (Schema::hasColumn('class_attendances', 'business_key')) {
                $table->dropColumn('business_key');
            }
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropUnique('attendances_inst_student_date_unique');
            if (Schema::hasColumn('attendances', 'source_channel')) {
                $table->dropColumn('source_channel');
            }
        });
    }
};
