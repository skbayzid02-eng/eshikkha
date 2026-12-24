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
        if (Schema::hasTable('fees')) {
            Schema::table('fees', function (Blueprint $table) {
                if (! Schema::hasColumn('fees', 'category')) {
                    $table->string('category', 80)->default('অন্যান্য ফি')->after('title');
                }
                if (! Schema::hasColumn('fees', 'notes')) {
                    $table->string('notes', 255)->nullable()->after('transaction_id');
                }
            });
        }

        Schema::create('student_fee_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('fee_id')->nullable()->constrained('fees')->nullOnDelete();
            $table->string('receipt_no', 60)->unique();
            $table->string('category', 80)->default('অন্যান্য ফি');
            $table->string('title', 255);
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 30)->default('Cash');
            $table->string('transaction_ref', 100)->nullable();
            $table->foreignId('collected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('collected_by_name', 120)->nullable();
            $table->string('collected_by_role', 40)->default('institution_admin'); // institution_admin, teacher, guardian, student, super_admin
            $table->string('source', 40)->default('institution_panel'); // institution_panel, teacher_app, student_app, guardian_app
            $table->text('notes')->nullable();
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->index(['institution_id', 'student_id', 'paid_at']);
            $table->index(['institution_id', 'source', 'paid_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_fee_payments');

        if (Schema::hasTable('fees')) {
            Schema::table('fees', function (Blueprint $table) {
                if (Schema::hasColumn('fees', 'notes')) {
                    $table->dropColumn('notes');
                }
                if (Schema::hasColumn('fees', 'category')) {
                    $table->dropColumn('category');
                }
            });
        }
    }
};
