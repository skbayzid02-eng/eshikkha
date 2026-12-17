<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->timestamp('activated_at')->nullable()->after('reviewed_by_user_id')->index();
        });

        // Backfill activated_at for already active institutions
        DB::table('institutions')
            ->where('status', 'active')
            ->whereNull('activated_at')
            ->update([
                'activated_at' => DB::raw('COALESCE(reviewed_at, created_at)'),
            ]);

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 150);
            $table->string('actor_role', 50)->nullable()->index();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->string('category', 50)->index();
            $table->string('action', 100)->index();
            $table->string('severity', 20)->default('info')->index();
            $table->text('description');
            $table->string('subject_type', 120)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['created_at', 'category']);
            $table->index(['institution_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs');

        Schema::table('institutions', function (Blueprint $table) {
            $table->dropColumn('activated_at');
        });
    }
};
