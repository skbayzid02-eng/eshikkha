<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushCampaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'sent_by_user_id',
        'sent_by_name',
        'target_type',
        'target_label',
        'category',
        'title',
        'body',
        'recipient_count',
        'fcm_sent_count',
        'delivery_channel',
    ];

    protected function casts(): array
    {
        return [
            'recipient_count' => 'integer',
            'fcm_sent_count' => 'integer',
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
}
