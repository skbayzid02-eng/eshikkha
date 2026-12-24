<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bell_schedules', function (Blueprint $table): void {
            if (! Schema::hasColumn('bell_schedules', 'end_time')) {
                $table->string('end_time', 10)->nullable()->after('bell_time');
            }
            if (! Schema::hasColumn('bell_schedules', 'period_number')) {
                $table->unsignedTinyInteger('period_number')->nullable()->after('end_time');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bell_schedules', function (Blueprint $table): void {
            $cols = array_filter(
                ['end_time', 'period_number'],
                fn (string $c): bool => Schema::hasColumn('bell_schedules', $c)
            );
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
