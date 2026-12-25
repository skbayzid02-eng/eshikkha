<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfflineSyncOperation extends Model
{
    use HasFactory;

    public const STATUS_APPLIED = 'applied';

    public const STATUS_DUPLICATE = 'duplicate';

    public const STATUS_CONFLICT_MERGED = 'conflict_merged';

    public const STATUS_CONFLICT_PRESERVED = 'conflict_preserved';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'client_mutation_id',
        'institution_id',
        'user_id',
        'actor_type',
        'entity_type',
        'entity_id',
        'operation',
        'client_updated_at',
        'base_version_at',
        'payload',
        'status',
        'retry_count',
        'resolution_note',
        'synced_at',
        'last_attempted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'retry_count' => 'integer',
            'client_updated_at' => 'datetime',
            'base_version_at' => 'datetime',
            'synced_at' => 'datetime',
            'last_attempted_at' => 'datetime',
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
}
