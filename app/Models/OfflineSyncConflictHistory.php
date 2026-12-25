<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfflineSyncConflictHistory extends Model
{
    protected $fillable = [
        'institution_id',
        'offline_sync_conflict_id',
        'action',
        'previous_status',
        'new_status',
        'acted_by_user_id',
        'note',
    ];

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function conflict(): BelongsTo
    {
        return $this->belongsTo(OfflineSyncConflict::class, 'offline_sync_conflict_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by_user_id');
    }
}
