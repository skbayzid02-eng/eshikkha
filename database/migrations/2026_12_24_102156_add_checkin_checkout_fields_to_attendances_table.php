<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            if (! Schema::hasColumn('attendances', 'check_in_at')) {
                $table->dateTime('check_in_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('attendances', 'check_out_at')) {
                $table->dateTime('check_out_at')->nullable()->after('check_in_at');
            }
            if (! Schema::hasColumn('attendances', 'check_in_method')) {
                $table->string('check_in_method', 30)->nullable()->after('check_out_at');
            }
            if (! Schema::hasColumn('attendances', 'check_in_lat')) {
                $table->decimal('check_in_lat', 10, 7)->nullable()->after('check_in_method');
            }
            if (! Schema::hasColumn('attendances', 'check_in_lng')) {
                $table->decimal('check_in_lng', 10, 7)->nullable()->after('check_in_lat');
            }
            if (! Schema::hasColumn('attendances', 'check_out_lat')) {
                $table->decimal('check_out_lat', 10, 7)->nullable()->after('check_in_lng');
            }
            if (! Schema::hasColumn('attendances', 'check_out_lng')) {
                $table->decimal('check_out_lng', 10, 7)->nullable()->after('check_out_lat');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $cols = array_filter(
                ['check_in_at', 'check_out_at', 'check_in_method', 'check_in_lat', 'check_in_lng', 'check_out_lat', 'check_out_lng'],
                fn (string $c): bool => Schema::hasColumn('attendances', $c)
            );
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
