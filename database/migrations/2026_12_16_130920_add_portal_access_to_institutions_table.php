<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->string('portal_token', 64)->nullable()->unique()->after('code');
            $table->text('admin_initial_password')->nullable()->after('portal_token');
        });

        // Backfill portal_token for existing active institutions
        DB::table('institutions')
            ->whereNull('portal_token')
            ->where('status', 'active')
            ->orderBy('id')
            ->each(function (object $institution): void {
                DB::table('institutions')
                    ->where('id', $institution->id)
                    ->update(['portal_token' => Str::random(32)]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->dropUnique(['portal_token']);
            $table->dropColumn(['portal_token', 'admin_initial_password']);
        });
    }
};
