<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppVersion extends Model
{
    use HasFactory;

    public const APP_KEYS = ['teacher', 'student', 'guardian'];

    protected $fillable = [
        'app_key',
        'app_name',
        'latest_version',
        'min_supported_version',
        'build_number',
        'force_update',
        'is_active',
        'android_download_url',
        'ios_download_url',
        'release_notes',
        'updated_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'build_number' => 'integer',
            'force_update' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return Collection<int, self>
     */
    public static function ensureDefaults(): Collection
    {
        $defaults = [
            'teacher' => [
                'app_name' => 'eShikkha Teacher App',
                'latest_version' => '1.0.0',
                'min_supported_version' => '1.0.0',
                'build_number' => 1,
                'release_notes' => 'শিক্ষক হাজিরা, QR স্ক্যান, হোমওয়ার্ক, রেজাল্ট ও নোটিশ ব্যবস্থাপনা।',
            ],
            'student' => [
                'app_name' => 'eShikkha Student App',
                'latest_version' => '1.0.0',
                'min_supported_version' => '1.0.0',
                'build_number' => 1,
                'release_notes' => 'শিক্ষার্থী ড্যাশবোর্ড, রুটিন, হোমওয়ার্ক, রেজাল্ট, পাঠ্যবই ও ফি পরিশোধ।',
            ],
            'guardian' => [
                'app_name' => 'eShikkha Guardian App',
                'latest_version' => '1.0.0',
                'min_supported_version' => '1.0.0',
                'build_number' => 1,
                'release_notes' => 'অভিভাবক মাল্টি-চাইল্ড ট্র্যাকিং, লাইভ হাজিরা, ফলাফল ও নোটিফিকেশন।',
            ],
        ];

        foreach ($defaults as $key => $attrs) {
            self::firstOrCreate(['app_key' => $key], $attrs);
        }

        return self::orderByRaw("CASE app_key WHEN 'teacher' THEN 1 WHEN 'student' THEN 2 WHEN 'guardian' THEN 3 ELSE 4 END")->get();
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function icon(): string
    {
        return match ($this->app_key) {
            'teacher' => 'fa-chalkboard-user',
            'student' => 'fa-user-graduate',
            'guardian' => 'fa-people-roof',
            default => 'fa-mobile-screen-button',
        };
    }
}
