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
        Schema::create('offline_sync_operations', function (Blueprint $table) {
            $table->id();
            $table->string('client_mutation_id', 120)->unique();
            $table->foreignId('institution_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_type', 32)->index(); // student, teacher, institution_admin
            $table->string('entity_type', 64)->index(); // attendance, homework, homework_submission, class_report, notice, student_leave, routine
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('operation', 24)->default('upsert'); // create, update, upsert
            $table->timestamp('client_updated_at')->nullable();
            $table->timestamp('base_version_at')->nullable();
            $table->json('payload');
            $table->string('status', 32)->default('applied')->index(); // applied, duplicate, conflict_merged, conflict_preserved, failed
            $table->text('resolution_note')->nullable();
            $table->timestamp('synced_at')->useCurrent();
            $table->timestamps();

            $table->index(['institution_id', 'entity_type', 'synced_at'], 'offline_sync_ops_inst_entity_idx');
        });

        Schema::create('offline_sync_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_type', 32)->index();
            $table->string('client_mutation_id', 120)->index();
            $table->string('entity_type', 64)->index();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('server_snapshot');
            $table->json('client_snapshot');
            $table->string('status', 32)->default('open')->index(); // open, resolved_keep_server, resolved_apply_client, auto_merged
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status'], 'offline_sync_conflicts_inst_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('offline_sync_conflicts');
        Schema::dropIfExists('offline_sync_operations');
    }
};
