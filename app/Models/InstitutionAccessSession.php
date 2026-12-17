<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstitutionAccessSession extends Model
{
    use HasFactory;

    public const MODES = ['read_only', 'special_write'];

    protected $fillable = [
        'actor_id',
        'actor_name',
        'actor_role',
        'institution_id',
        'access_mode',
        'reason',
        'entered_at',
        'expires_at',
        'exited_at',
        'revoked_by_user_id',
        'status',
        'ip_address',
        'user_agent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entered_at' => 'datetime',
            'expires_at' => 'datetime',
            'exited_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function allowsWrite(): bool
    {
        return $this->access_mode === 'special_write'
            && $this->status === 'active'
            && ! $this->isExpired();
    }

    public function modeLabel(): string
    {
        return $this->access_mode === 'special_write'
            ? 'বিশেষ পরিবর্তন অ্যাক্সেস (Special Write)'
            : 'পর্যবেক্ষণ মোড (Read-Only)';
    }

    public function modeBadgeClass(): string
    {
        return $this->access_mode === 'special_write'
            ? 'bg-rose-500/15 text-rose-300 border-rose-500/30'
            : 'bg-sky-500/15 text-sky-300 border-sky-500/30';
    }

    public function statusLabel(): string
    {
        if ($this->status === 'active' && $this->isExpired()) {
            return 'মেয়াদ উত্তীর্ণ';
        }

        return match ($this->status) {
            'active' => 'সক্রিয়',
            'ended' => 'সমাপ্ত',
            'revoked' => 'বাতিলকৃত',
            'expired' => 'মেয়াদ উত্তীর্ণ',
            default => ucfirst($this->status),
        };
    }

    public function statusBadgeClass(): string
    {
        if ($this->status === 'active' && $this->isExpired()) {
            return 'bg-amber-500/15 text-amber-300 border-amber-500/30';
        }

        return match ($this->status) {
            'active' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
            'ended' => 'bg-slate-800 text-slate-300 border-slate-700',
            'revoked' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
            'expired' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
            default => 'bg-slate-800 text-slate-300 border-slate-700',
        };
    }
}
