<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // #48. Library Database: soft deletes on books (archive policy) + active issue lock on library_issues
        if (Schema::hasTable('library_books')) {
            Schema::table('library_books', function (Blueprint $table) {
                if (! Schema::hasColumn('library_books', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        if (Schema::hasTable('library_issues')) {
            Schema::table('library_issues', function (Blueprint $table) {
                if (! Schema::hasColumn('library_issues', 'active_issue_lock')) {
                    $table->unsignedTinyInteger('active_issue_lock')->nullable()->after('status');
                }
            });

            DB::table('library_issues')
                ->where('status', 'issued')
                ->update(['active_issue_lock' => 1]);

            Schema::table('library_issues', function (Blueprint $table) {
                $table->unique(
                    ['institution_id', 'library_book_id', 'student_id', 'active_issue_lock'],
                    'library_issues_active_student_book_unique'
                );
            });
        }

        // #49. Offline Sync Database: retry tracking on operations + conflict resolution history table
        if (Schema::hasTable('offline_sync_operations')) {
            Schema::table('offline_sync_operations', function (Blueprint $table) {
                if (! Schema::hasColumn('offline_sync_operations', 'retry_count')) {
                    $table->unsignedSmallInteger('retry_count')->default(0)->after('status');
                }
                if (! Schema::hasColumn('offline_sync_operations', 'last_attempted_at')) {
                    $table->timestamp('last_attempted_at')->nullable()->after('synced_at');
                }
            });
        }

        if (! Schema::hasTable('offline_sync_conflict_histories')) {
            Schema::create('offline_sync_conflict_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
                $table->foreignId('offline_sync_conflict_id')->constrained('offline_sync_conflicts')->cascadeOnDelete();
                $table->string('action', 40); // resolved_keep_server, resolved_apply_client, auto_merged
                $table->string('previous_status', 32)->nullable();
                $table->string('new_status', 32);
                $table->foreignId('acted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('note')->nullable();
                $table->timestamps();

                $table->index(['institution_id', 'offline_sync_conflict_id'], 'offline_sync_conflict_hist_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_sync_conflict_histories');

        if (Schema::hasTable('offline_sync_operations')) {
            Schema::table('offline_sync_operations', function (Blueprint $table) {
                foreach (['retry_count', 'last_attempted_at'] as $col) {
                    if (Schema::hasColumn('offline_sync_operations', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('library_issues')) {
            Schema::table('library_issues', function (Blueprint $table) {
                $table->dropUnique('library_issues_active_student_book_unique');
                if (Schema::hasColumn('library_issues', 'active_issue_lock')) {
                    $table->dropColumn('active_issue_lock');
                }
            });
        }

        if (Schema::hasTable('library_books')) {
            Schema::table('library_books', function (Blueprint $table) {
                if (Schema::hasColumn('library_books', 'deleted_at')) {
                    $table->dropSoftDeletes();
                }
            });
        }
    }
};
