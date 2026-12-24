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
        Schema::table('homeworks', function (Blueprint $table) {
            if (! Schema::hasColumn('homeworks', 'book_name')) {
                $table->string('book_name')->nullable()->after('subject');
            }
            if (! Schema::hasColumn('homeworks', 'chapter_name')) {
                $table->string('chapter_name')->nullable()->after('book_name');
            }
            if (! Schema::hasColumn('homeworks', 'page_number')) {
                $table->string('page_number', 100)->nullable()->after('chapter_name');
            }
        });

        Schema::table('class_reports', function (Blueprint $table) {
            if (! Schema::hasColumn('class_reports', 'book_name')) {
                $table->string('book_name')->nullable()->after('subject_name');
            }
            if (! Schema::hasColumn('class_reports', 'chapter_name')) {
                $table->string('chapter_name')->nullable()->after('book_name');
            }
            if (! Schema::hasColumn('class_reports', 'page_number')) {
                $table->string('page_number', 100)->nullable()->after('chapter_name');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('homeworks', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['book_name', 'chapter_name', 'page_number'],
                fn (string $column): bool => Schema::hasColumn('homeworks', $column)
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('class_reports', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['book_name', 'chapter_name', 'page_number'],
                fn (string $column): bool => Schema::hasColumn('class_reports', $column)
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
