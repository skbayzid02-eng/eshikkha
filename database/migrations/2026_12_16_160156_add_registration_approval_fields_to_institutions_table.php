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
        Schema::table('institutions', function (Blueprint $table) {
            $table->string('documents_path')->nullable()->after('logo');
            $table->string('documents_original_name')->nullable()->after('documents_path');
            $table->boolean('documents_verified')->default(false)->after('documents_original_name');
            $table->boolean('eiin_verified')->default(false)->after('documents_verified');
            $table->boolean('code_verified')->default(false)->after('eiin_verified');
            $table->text('verification_notes')->nullable()->after('code_verified');
            $table->text('rejection_reason')->nullable()->after('verification_notes');
            $table->timestamp('reviewed_at')->nullable()->after('rejection_reason');
            $table->foreignId('reviewed_by_user_id')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by_user_id');
            $table->dropColumn([
                'documents_path',
                'documents_original_name',
                'documents_verified',
                'eiin_verified',
                'code_verified',
                'verification_notes',
                'rejection_reason',
                'reviewed_at',
            ]);
        });
    }
};
