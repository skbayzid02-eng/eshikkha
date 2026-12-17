<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplaintHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'complaint_id',
        'actor_id',
        'actor_name',
        'actor_role',
        'action',
        'from_status',
        'to_status',
        'note',
        'is_internal',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_internal' => 'boolean',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            'submitted' => 'অভিযোগ গৃহীত হয়েছে',
            'status_changed' => 'স্ট্যাটাস পরিবর্তন',
            'assigned' => 'দায়িত্ব অর্পণ',
            'note_added' => 'মন্তব্য / ফলো-আপ যুক্ত',
            'resolved' => 'অভিযোগ সমাধানকৃত',
            'reopened' => 'পুনরায় খোলা হয়েছে',
            'closed' => 'টিকিট বন্ধ করা হয়েছে',
            'rejected' => 'অভিযোগ বাতিল',
            default => ucfirst(str_replace('_', ' ', $this->action)),
        };
    }

    public function actionBadgeClass(): string
    {
        return match ($this->action) {
            'submitted' => 'bg-sky-500/15 text-sky-300 border-sky-500/30',
            'status_changed' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
            'assigned' => 'bg-violet-500/15 text-violet-300 border-violet-500/30',
            'note_added' => 'bg-slate-800 text-slate-200 border-slate-700',
            'resolved' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
            'reopened' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
            'closed' => 'bg-slate-700/70 text-slate-300 border-slate-600',
            'rejected' => 'bg-fuchsia-500/15 text-fuchsia-300 border-fuchsia-500/30',
            default => 'bg-slate-800 text-slate-300 border-slate-700',
        };
    }
}
