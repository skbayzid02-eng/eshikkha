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
        Schema::create('database_backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename')->unique();
            $table->string('file_path');
            $table->string('disk', 30)->default('local');
            $table->string('driver', 30)->default('sqlite');
            $table->string('format', 20)->default('json'); // sqlite, json
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedInteger('tables_count')->default(0);
            $table->unsignedBigInteger('rows_count')->default(0);
            $table->string('trigger_type', 20)->default('manual')->index(); // manual, scheduled, pre_restore
            $table->string('status', 20)->default('completed')->index(); // completed, failed
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name')->default('System');
            $table->timestamp('restored_at')->nullable();
            $table->foreignId('restored_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('restored_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamps();
        });

        Schema::create('backup_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('auto_backup_enabled')->default(true);
            $table->string('frequency', 20)->default('daily'); // hourly, daily, weekly
            $table->string('scheduled_time', 10)->default('02:00');
            $table->string('scheduled_day', 20)->default('sunday');
            $table->unsignedInteger('retention_count')->default(14);
            $table->timestamp('last_scheduled_run_at')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('backup_settings');
        Schema::dropIfExists('database_backups');
    }
};
