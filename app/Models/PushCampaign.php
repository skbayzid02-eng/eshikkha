<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PushCampaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'dedup_key',
        'sent_by_user_id',
        'sent_by_name',
        'target_type',
        'target_label',
        'category',
        'deep_link_screen',
        'title',
        'body',
        'recipient_count',
        'fcm_sent_count',
        'failed_count',
        'retry_count',
        'delivery_channel',
        'delivery_status',
    ];

    protected function casts(): array
    {
        return [
            'recipient_count' => 'integer',
            'fcm_sent_count' => 'integer',
            'failed_count' => 'integer',
            'retry_count' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(PushNotification::class, 'push_campaign_id');
    }
}
