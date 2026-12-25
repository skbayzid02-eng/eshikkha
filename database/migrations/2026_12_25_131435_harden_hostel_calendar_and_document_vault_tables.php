<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Hostel meal logs unique constraint (prevent duplicate daily meal attendance per allocation)
        Schema::table('hostel_meal_logs', function (Blueprint $table) {
            $table->unique(['hostel_allocation_id', 'log_date'], 'hostel_meal_logs_alloc_date_unique');
        });

        // 2. School calendar events: archive support & duplicate holiday prevention
        Schema::table('school_calendar_events', function (Blueprint $table) {
            if (! Schema::hasColumn('school_calendar_events', 'is_archived')) {
                $table->boolean('is_archived')->default(false)->after('notice_published_at');
            }
            if (! Schema::hasColumn('school_calendar_events', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('is_archived');
            }

            $table->unique(
                ['institution_id', 'academic_year_id', 'title', 'start_date'],
                'calendar_events_inst_year_title_start_unique'
            );
        });

        // 3. Document vault: checksum index + verification history table
        Schema::table('institution_documents', function (Blueprint $table) {
            $table->index(['institution_id', 'sha256_checksum'], 'inst_docs_inst_checksum_idx');
        });

        if (! Schema::hasTable('document_verification_logs')) {
            Schema::create('document_verification_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('institution_document_id')->constrained('institution_documents')->cascadeOnDelete();
                $table->string('action', 20); // verified, unverified
                $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('notes', 255)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_verification_logs');

        Schema::table('institution_documents', function (Blueprint $table) {
            $table->dropIndex('inst_docs_inst_checksum_idx');
        });

        Schema::table('school_calendar_events', function (Blueprint $table) {
            $table->dropUnique('calendar_events_inst_year_title_start_unique');
            foreach (['archived_at', 'is_archived'] as $col) {
                if (Schema::hasColumn('school_calendar_events', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('hostel_meal_logs', function (Blueprint $table) {
            $table->dropUnique('hostel_meal_logs_alloc_date_unique');
        });
    }
};
