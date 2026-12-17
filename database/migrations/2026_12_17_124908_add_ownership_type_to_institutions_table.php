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
            $table->string('ownership_type', 20)->default('private')->after('type')->index();
        });

        // Classify existing government institutions by well-known naming patterns
        DB::table('institutions')
            ->where(function ($query): void {
                $query->where('name', 'like', '%সরকারি%')
                    ->orWhere('name', 'like', '%Govt%')
                    ->orWhere('name', 'like', '%Government%')
                    ->orWhere('name', 'like', '%কলেজিয়েট%')
                    ->orWhere('name', 'like', '%বিশ্ববিদ্যালয়%');
            })
            ->update(['ownership_type' => 'government']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->dropIndex(['ownership_type']);
            $table->dropColumn('ownership_type');
        });
    }
};
