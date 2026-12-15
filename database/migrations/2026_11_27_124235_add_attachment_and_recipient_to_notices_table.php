<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->string('attachment_path')->nullable()->after('content');
            $table->string('recipient_type', 50)->nullable()->after('audience');
            $table->unsignedBigInteger('recipient_id')->nullable()->after('recipient_type');
            $table->string('recipient_name')->nullable()->after('recipient_id');
            $table->boolean('sent_via_sms')->default(false)->after('is_pinned');
        });
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->dropColumn([
                'attachment_path',
                'recipient_type',
                'recipient_id',
                'recipient_name',
                'sent_via_sms',
            ]);
        });
    }
};
