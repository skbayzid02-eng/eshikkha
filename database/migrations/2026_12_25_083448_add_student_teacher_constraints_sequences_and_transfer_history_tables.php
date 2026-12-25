<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('institution_sequences')) {
            Schema::create('institution_sequences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->string('sequence_key', 100);
                $table->unsignedBigInteger('last_number')->default(0);
                $table->timestamps();

                $table->unique(['institution_id', 'sequence_key'], 'institution_sequences_inst_key_unique');
            });
        }

        Schema::table('students', function (Blueprint $table) {
            if (! Schema::hasColumn('students', 'birth_certificate_no')) {
                $table->string('birth_certificate_no', 60)->nullable()->index()->after('dob');
            }
            if (! Schema::hasColumn('students', 'transferred_at')) {
                $table->timestamp('transferred_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('students', 'transfer_reason')) {
                $table->string('transfer_reason', 255)->nullable()->after('transferred_at');
            }
            if (! Schema::hasColumn('students', 'transferred_to_institution')) {
                $table->string('transferred_to_institution', 255)->nullable()->after('transfer_reason');
            }
            if (! Schema::hasColumn('students', 'graduated_at')) {
                $table->timestamp('graduated_at')->nullable()->after('transferred_to_institution');
            }
            if (! Schema::hasColumn('students', 'graduation_note')) {
                $table->string('graduation_note', 255)->nullable()->after('graduated_at');
            }

            $table->unique(['institution_id', 'admission_number'], 'students_inst_admission_no_unique');
        });

        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->unique(
                ['institution_id', 'academic_year_id', 'academic_class_id', 'section_id', 'roll_number'],
                'enrollments_year_class_section_roll_unique'
            );
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->unique(['institution_id', 'employee_id'], 'teachers_inst_employee_id_unique');
            $table->unique(['institution_id', 'id_card_number'], 'teachers_inst_id_card_no_unique');
        });

        if (! Schema::hasTable('teacher_transfers')) {
            Schema::create('teacher_transfers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
                $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
                $table->string('transfer_type', 30)->default('internal'); // internal, external
                $table->string('from_department', 120)->nullable();
                $table->string('to_department', 120)->nullable();
                $table->string('from_designation', 120)->nullable();
                $table->string('to_designation', 120)->nullable();
                $table->string('to_institution_name', 255)->nullable();
                $table->date('effective_date');
                $table->text('reason')->nullable();
                $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_transfers');

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropUnique('teachers_inst_employee_id_unique');
            $table->dropUnique('teachers_inst_id_card_no_unique');
        });

        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->dropUnique('enrollments_year_class_section_roll_unique');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique('students_inst_admission_no_unique');

            foreach (['graduation_note', 'graduated_at', 'transferred_to_institution', 'transfer_reason', 'transferred_at', 'birth_certificate_no'] as $col) {
                if (Schema::hasColumn('students', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('institution_sequences');
    }
};
