<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->string('shelf_location', 100)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'name']);
        });

        Schema::create('library_books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('author')->nullable();
            $table->string('isbn', 60)->nullable();
            $table->string('accession_no', 60);
            $table->string('publisher')->nullable();
            $table->string('edition', 50)->nullable();
            $table->string('shelf_no', 60)->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->unsignedInteger('total_copies')->default(1);
            $table->unsignedInteger('available_copies')->default(1);
            $table->decimal('daily_fine_rate', 8, 2)->default(5);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['institution_id', 'library_category_id']);
            $table->index(['institution_id', 'status']);
        });

        Schema::create('library_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_book_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('issue_no', 50)->unique();
            $table->date('issue_date');
            $table->date('due_date');
            $table->timestamp('returned_at')->nullable();
            $table->string('status', 20)->default('issued');
            $table->decimal('daily_fine_rate', 8, 2)->default(5);
            $table->unsignedInteger('late_days')->default(0);
            $table->decimal('fine_amount', 10, 2)->default(0);
            $table->decimal('fine_paid_amount', 10, 2)->default(0);
            $table->string('fine_status', 20)->default('none');
            $table->string('fine_payment_method', 30)->nullable();
            $table->timestamp('fine_paid_at')->nullable();
            $table->foreignId('account_transaction_id')->nullable()->constrained('account_transactions')->nullOnDelete();
            $table->string('issued_by')->nullable();
            $table->string('returned_by')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
            $table->index(['institution_id', 'student_id', 'status']);
            $table->index(['institution_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_issues');
        Schema::dropIfExists('library_books');
        Schema::dropIfExists('library_categories');
    }
};
