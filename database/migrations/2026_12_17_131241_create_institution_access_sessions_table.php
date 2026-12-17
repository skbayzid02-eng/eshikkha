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
        Schema::create('institution_access_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('actor_role', 40)->nullable();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('access_mode', 30)->default('read_only')->index(); // read_only, special_write
            $table->string('reason', 500);
            $table->timestamp('entered_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('exited_at')->nullable();
            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('active')->index(); // active, ended, revoked, expired
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
            $table->index(['actor_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('institution_access_sessions');
    }
};
