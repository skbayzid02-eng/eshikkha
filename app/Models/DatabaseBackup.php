<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class DatabaseBackup extends Model
{
    use HasFactory;

    protected $fillable = [
        'filename',
        'file_path',
        'disk',
        'driver',
        'format',
        'size_bytes',
        'tables_count',
        'rows_count',
        'trigger_type',
        'status',
        'notes',
        'created_by_user_id',
        'created_by_name',
        'restored_at',
        'restored_by_user_id',
        'restored_count',
        'error_message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'tables_count' => 'integer',
            'rows_count' => 'integer',
            'restored_count' => 'integer',
            'restored_at' => 'datetime',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function restoredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by_user_id');
    }

    public function fileExists(): bool
    {
        return Storage::disk($this->disk ?: 'local')->exists($this->file_path);
    }

    public function humanSize(): string
    {
        $bytes = max((int) $this->size_bytes, 0);
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }

    public function triggerLabel(): string
    {
        return match ($this->trigger_type) {
            'scheduled' => 'স্বয়ংক্রিয় (Scheduled)',
            'pre_restore' => 'রিস্টোর পূর্ববর্তী নিরাপত্তা',
            default => 'ম্যানুয়াল (Manual)',
        };
    }

    public function triggerBadgeClass(): string
    {
        return match ($this->trigger_type) {
            'scheduled' => 'bg-sky-500/15 text-sky-300 border-sky-500/30',
            'pre_restore' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
            default => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'completed' => 'সফল (Completed)',
            'failed' => 'ব্যর্থ (Failed)',
            default => ucfirst($this->status),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'completed' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
            'failed' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
            default => 'bg-slate-800 text-slate-300 border-slate-700',
        };
    }
}
