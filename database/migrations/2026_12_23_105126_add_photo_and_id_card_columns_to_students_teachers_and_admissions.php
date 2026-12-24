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
        Schema::table('students', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('name');
            $table->string('id_card_number')->nullable()->after('admission_number');
            $table->timestamp('id_card_generated_at')->nullable()->after('id_card_number');
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('name');
            $table->string('id_card_number')->nullable()->after('employee_id');
            $table->timestamp('id_card_generated_at')->nullable()->after('id_card_number');
        });

        Schema::table('admission_applications', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('applicant_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['photo', 'id_card_number', 'id_card_generated_at']);
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['photo', 'id_card_number', 'id_card_generated_at']);
        });

        Schema::table('admission_applications', function (Blueprint $table) {
            $table->dropColumn(['photo']);
        });
    }
};
