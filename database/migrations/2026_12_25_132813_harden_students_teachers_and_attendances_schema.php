<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Students: unique (institution_id, id_card_number) + SoftDeletes
        Schema::table('students', function (Blueprint $table) {
            if (! Schema::hasColumn('students', 'deleted_at')) {
                $table->softDeletes();
            }

            $table->unique(['institution_id', 'id_card_number'], 'students_inst_id_card_no_unique');
        });

        // 2. Teachers: unique user_id + SoftDeletes + Employment History table
        Schema::table('teachers', function (Blueprint $table) {
            if (! Schema::hasColumn('teachers', 'deleted_at')) {
                $table->softDeletes();
            }

            $table->unique('user_id', 'teachers_user_id_unique');
        });

        if (! Schema::hasTable('teacher_employment_histories')) {
            Schema::create('teacher_employment_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
                $table->string('designation', 150);
                $table->string('department', 150)->nullable();
                $table->string('status', 30)->default('active'); // active, transferred, resigned, retired
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();
            });
        }

        // 3. Attendances: change teacher_id FK from cascadeOnDelete to nullOnDelete (preserves attendance history)
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('attendances', function (Blueprint $table) {
                $table->dropForeign(['teacher_id']);
                $table->foreign('teacher_id')
                    ->references('id')
                    ->on('teachers')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('attendances', function (Blueprint $table) {
                $table->dropForeign(['teacher_id']);
                $table->foreign('teacher_id')
                    ->references('id')
                    ->on('teachers')
                    ->cascadeOnDelete();
            });
        }

        Schema::dropIfExists('teacher_employment_histories');

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropUnique('teachers_user_id_unique');
            if (Schema::hasColumn('teachers', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique('students_inst_id_card_no_unique');
            if (Schema::hasColumn('students', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
