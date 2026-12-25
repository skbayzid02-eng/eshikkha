<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_leaves', function (Blueprint $table) {
            if (! Schema::hasColumn('teacher_leaves', 'approved_by_user_id')) {
                $table->foreignId('approved_by_user_id')->nullable()->after('approved_by')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('teacher_leaves', 'cancelled_by_user_id')) {
                $table->foreignId('cancelled_by_user_id')->nullable()->after('cancelled_by')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('student_leaves', function (Blueprint $table) {
            if (! Schema::hasColumn('student_leaves', 'approved_by_user_id')) {
                $table->foreignId('approved_by_user_id')->nullable()->after('approved_by')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('student_leaves', 'cancelled_by_user_id')) {
                $table->foreignId('cancelled_by_user_id')->nullable()->after('cancelled_by')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('library_books', function (Blueprint $table) {
            $table->unique(['institution_id', 'isbn'], 'library_books_inst_isbn_unique');
        });

        Schema::table('library_issues', function (Blueprint $table) {
            if (! Schema::hasColumn('library_issues', 'fine_calculated_at')) {
                $table->timestamp('fine_calculated_at')->nullable()->after('fine_status');
            }

            $table->unique(['institution_id', 'issue_no'], 'library_issues_inst_issue_no_unique');
        });
    }

    public function down(): void
    {
        Schema::table('library_issues', function (Blueprint $table) {
            $table->dropUnique('library_issues_inst_issue_no_unique');
            if (Schema::hasColumn('library_issues', 'fine_calculated_at')) {
                $table->dropColumn('fine_calculated_at');
            }
        });

        Schema::table('library_books', function (Blueprint $table) {
            $table->dropUnique('library_books_inst_isbn_unique');
        });

        Schema::table('student_leaves', function (Blueprint $table) {
            foreach (['cancelled_by_user_id', 'approved_by_user_id'] as $fk) {
                if (Schema::hasColumn('student_leaves', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
        });

        Schema::table('teacher_leaves', function (Blueprint $table) {
            foreach (['cancelled_by_user_id', 'approved_by_user_id'] as $fk) {
                if (Schema::hasColumn('teacher_leaves', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
        });
    }
};
