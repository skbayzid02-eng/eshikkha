<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class PlatformSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'platform_name',
        'platform_name_bn',
        'support_email',
        'support_phone',
        'helpline_hours',
        'official_website',
        'default_student_app_price',
        'default_academic_year',
        'timezone',
        'allow_institution_registration',
        'footer_notice',
        'maintenance_mode',
        'maintenance_title',
        'maintenance_message',
        'maintenance_ends_at',
        'updated_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_student_app_price' => 'integer',
            'allow_institution_registration' => 'boolean',
            'maintenance_mode' => 'boolean',
            'maintenance_ends_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return self::first() ?? self::create([
            'platform_name' => 'eShikkha Smart Education Platform',
            'platform_name_bn' => 'ই-শিক্ষা বাংলাদেশ',
            'support_email' => 'support@eshikkha.com',
            'support_phone' => '01700-000001',
            'helpline_hours' => 'শনি - বৃহস্পতি, সকাল ৯:০০ - রাত ৯:০০',
            'official_website' => 'https://eshikkha.com',
            'default_student_app_price' => 100,
            'default_academic_year' => (string) date('Y'),
            'timezone' => 'Asia/Dhaka',
            'allow_institution_registration' => true,
            'maintenance_mode' => false,
            'maintenance_title' => 'সিস্টেম রক্ষণাবেক্ষণ চলছে (Maintenance Mode)',
            'maintenance_message' => 'আরও উন্নত সেবার জন্য ই-শিক্ষা প্ল্যাটফর্মের কারিগরি আপগ্রেড চলছে। অনুগ্রহ করে কিছুক্ষণ পর আবার চেষ্টা করুন।',
        ]);
    }

    public static function currentIfReady(): ?self
    {
        try {
            if (! Schema::hasTable('platform_settings')) {
                return null;
            }

            return self::first();
        } catch (\Throwable) {
            return null;
        }
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
