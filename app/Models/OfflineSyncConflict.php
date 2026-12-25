<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfflineSyncConflict extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED_KEEP_SERVER = 'resolved_keep_server';

    public const STATUS_RESOLVED_APPLY_CLIENT = 'resolved_apply_client';

    public const STATUS_AUTO_MERGED = 'auto_merged';

    protected $fillable = [
        'institution_id',
        'user_id',
        'actor_type',
        'client_mutation_id',
        'entity_type',
        'entity_id',
        'server_snapshot',
        'client_snapshot',
        'status',
        'resolution_note',
        'resolved_by',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'server_snapshot' => 'array',
            'client_snapshot' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OfflineSyncConflictHistory::class);
    }
}
