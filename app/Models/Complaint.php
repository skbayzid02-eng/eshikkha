<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Complaint extends Model
{
    use HasFactory;

    public const COMPLAINANT_TYPES = ['institution', 'teacher', 'student', 'guardian'];

    public const STATUSES = ['open', 'in_review', 'in_progress', 'resolved', 'closed', 'rejected'];

    public const OPEN_STATUSES = ['open', 'in_review', 'in_progress'];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    public const CATEGORIES = [
        'technical',
        'billing',
        'academic',
        'attendance',
        'app_issue',
        'account_access',
        'behavior',
        'general',
    ];

    protected $fillable = [
        'ticket_no',
        'complainant_type',
        'institution_id',
        'teacher_id',
        'student_id',
        'complainant_user_id',
        'complainant_name',
        'complainant_phone',
        'complainant_email',
        'category',
        'priority',
        'status',
        'subject',
        'description',
        'assigned_to_user_id',
        'resolution_summary',
        'resolved_at',
        'resolved_by_user_id',
        'closed_at',
        'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public static function generateTicketNumber(): string
    {
        do {
            $ticket = 'CMP-'.date('Ym').'-'.random_int(10000, 99999);
        } while (self::where('ticket_no', $ticket)->exists());

        return $ticket;
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function complainantUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'complainant_user_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ComplaintHistory::class)->latest('id');
    }

    public function recordHistory(
        string $action,
        ?string $note = null,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?User $actor = null,
        bool $isInternal = false
    ): ComplaintHistory {
        return $this->histories()->create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? $this->complainant_name,
            'actor_role' => $actor?->role ?? $this->complainant_type,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note,
            'is_internal' => $isInternal,
        ]);
    }

    /**
     * @return array<string, array{label: string, icon: string, badge: string}>
     */
    public static function complainantTypeCatalog(): array
    {
        return [
            'institution' => [
                'label' => 'প্রতিষ্ঠান',
                'icon' => 'fa-building-columns',
                'badge' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
            ],
            'teacher' => [
                'label' => 'শিক্ষক',
                'icon' => 'fa-chalkboard-user',
                'badge' => 'bg-teal-500/15 text-teal-300 border-teal-500/30',
            ],
            'student' => [
                'label' => 'শিক্ষার্থী',
                'icon' => 'fa-user-graduate',
                'badge' => 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30',
            ],
            'guardian' => [
                'label' => 'অভিভাবক',
                'icon' => 'fa-people-roof',
                'badge' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function categoryCatalog(): array
    {
        return [
            'technical' => 'টেকনিক্যাল / সার্ভার সমস্যা',
            'billing' => 'পেমেন্ট ও সাবস্ক্রিপশন',
            'academic' => 'একাডেমিক / রেজাল্ট / রুটিন',
            'attendance' => 'হাজিরা ও QR স্ক্যান',
            'app_issue' => 'মোবাইল অ্যাপ সমস্যা',
            'account_access' => 'লগইন / অ্যাকাউন্ট অ্যাক্সেস',
            'behavior' => 'শৃঙ্খলা ও আচরণগত অভিযোগ',
            'general' => 'সাধারণ সহায়তা / অন্যান্য',
        ];
    }

    public function complainantTypeLabel(): string
    {
        return self::complainantTypeCatalog()[$this->complainant_type]['label'] ?? ucfirst($this->complainant_type);
    }

    public function complainantTypeBadgeClass(): string
    {
        return self::complainantTypeCatalog()[$this->complainant_type]['badge'] ?? 'bg-slate-800 text-slate-300 border-slate-700';
    }

    public function complainantTypeIcon(): string
    {
        return self::complainantTypeCatalog()[$this->complainant_type]['icon'] ?? 'fa-user';
    }

    public function categoryLabel(): string
    {
        return self::categoryCatalog()[$this->category] ?? ucfirst($this->category);
    }

    public function statusLabel(): string
    {
        return self::statusLabelFor($this->status);
    }

    public static function statusLabelFor(?string $status): string
    {
        return match ($status) {
            'open' => 'খোলা (Open)',
            'in_review' => 'পর্যালোচনাধীন (In Review)',
            'in_progress' => 'সমাধান প্রক্রিয়াধীন',
            'resolved' => 'সমাধানকৃত (Resolved)',
            'closed' => 'বন্ধ (Closed)',
            'rejected' => 'বাতিল (Rejected)',
            default => ucfirst((string) $status),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'open' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
            'in_review' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
            'in_progress' => 'bg-sky-500/15 text-sky-300 border-sky-500/30',
            'resolved' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
            'closed' => 'bg-slate-700/60 text-slate-300 border-slate-600',
            'rejected' => 'bg-fuchsia-500/15 text-fuchsia-300 border-fuchsia-500/30',
            default => 'bg-slate-800 text-slate-300 border-slate-700',
        };
    }

    public function priorityLabel(): string
    {
        return match ($this->priority) {
            'low' => 'নিম্ন (Low)',
            'medium' => 'মধ্যম (Medium)',
            'high' => 'উচ্চ (High)',
            'urgent' => 'জরুরি (Urgent)',
            default => ucfirst($this->priority),
        };
    }

    public function priorityBadgeClass(): string
    {
        return match ($this->priority) {
            'low' => 'bg-slate-800 text-slate-300 border-slate-700',
            'medium' => 'bg-sky-500/15 text-sky-300 border-sky-500/30',
            'high' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
            'urgent' => 'bg-rose-600/20 text-rose-300 border-rose-500/40',
            default => 'bg-slate-800 text-slate-300 border-slate-700',
        };
    }

    public function isResolvedOrClosed(): bool
    {
        return in_array($this->status, ['resolved', 'closed'], true);
    }
}
