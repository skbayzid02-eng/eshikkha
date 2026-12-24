<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Complaint extends Model
{
    use HasFactory;

    public const SUPPORT_PHONE = '01405242920';

    public const SUPPORT_EMAIL = 'skbayzid02@gmail.com';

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
        'problem_area',
        'priority',
        'status',
        'subject',
        'description',
        'attachments',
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
            'attachments' => 'array',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return list<array{path: string, url: string, name: string, type: string, mime: string, size: int}>
     */
    public function normalizedAttachments(): array
    {
        $items = is_array($this->attachments) ? $this->attachments : [];
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item) || empty($item['path'])) {
                continue;
            }

            $path = (string) $item['path'];
            $normalized[] = [
                'path' => $path,
                'url' => ! empty($item['url']) ? (string) $item['url'] : asset('storage/'.$path),
                'name' => ! empty($item['name']) ? (string) $item['name'] : basename($path),
                'type' => ! empty($item['type']) ? (string) $item['type'] : self::detectAttachmentType($path),
                'mime' => ! empty($item['mime']) ? (string) $item['mime'] : 'application/octet-stream',
                'size' => (int) ($item['size'] ?? 0),
            ];
        }

        return $normalized;
    }

    public static function detectAttachmentType(string $filenameOrPath, ?string $mime = null): string
    {
        $ext = strtolower(pathinfo($filenameOrPath, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true) || ($mime && str_starts_with($mime, 'image/'))) {
            return 'image';
        }
        if (in_array($ext, ['mp4', 'mov', 'webm', 'avi', 'mkv', '3gp', 'm4v'], true) || ($mime && str_starts_with($mime, 'video/'))) {
            return 'video';
        }
        if ($ext === 'pdf' || $mime === 'application/pdf') {
            return 'pdf';
        }

        return 'file';
    }

    /**
     * Verify binary content does not contain embedded scripts, PHP tags, or dangerous executable MIME types.
     */
    private static function isSafeBinaryPayload(string $binary): bool
    {
        $dangerousMimes = [
            'text/html',
            'text/javascript',
            'application/javascript',
            'application/x-httpd-php',
            'text/x-php',
            'application/x-php',
            'application/x-sh',
            'image/svg+xml',
            'application/x-executable',
            'application/x-msdownload',
            'application/x-dosexec',
        ];

        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detected = strtolower((string) $finfo->buffer($binary));
            if (in_array($detected, $dangerousMimes, true)) {
                return false;
            }
        }

        $head = substr($binary, 0, 1024);
        if (preg_match('/<\?php|<\s*script\b|<\s*svg\b|<\s*html\b/i', $head) === 1) {
            return false;
        }

        return true;
    }

    /**
     * Store uploaded multipart files (images, videos, documents) on the public disk.
     *
     * @param  array<int, UploadedFile>  $files
     * @return list<array{path: string, url: string, name: string, type: string, mime: string, size: int}>
     */
    public static function storeUploadedAttachments(array $files): array
    {
        $stored = [];
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }

            $realPath = $file->getRealPath();
            $sample = $realPath ? @file_get_contents($realPath, false, null, 0, 2048) : false;
            if (is_string($sample) && $sample !== '' && ! self::isSafeBinaryPayload($sample)) {
                continue;
            }

            $path = $file->store('complaints/'.date('Ym'), 'public');
            $mime = (string) ($file->getMimeType() ?? 'application/octet-stream');
            $originalName = $file->getClientOriginalName() ?: basename($path);

            $stored[] = [
                'path' => $path,
                'url' => asset('storage/'.$path),
                'name' => $originalName,
                'type' => self::detectAttachmentType($originalName, $mime),
                'mime' => $mime,
                'size' => (int) ($file->getSize() ?? 0),
            ];
        }

        return $stored;
    }

    /**
     * Store base64-encoded attachments submitted by mobile/web Flutter apps.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array{path: string, url: string, name: string, type: string, mime: string, size: int}>
     */
    public static function storeBase64Attachments(array $items): array
    {
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'mov', 'webm', '3gp', 'mkv', 'avi', 'pdf', 'doc', 'docx', 'txt'];
        $stored = [];

        foreach (array_slice($items, 0, 5) as $item) {
            if (! is_array($item) || empty($item['data']) || ! is_string($item['data'])) {
                continue;
            }

            $raw = $item['data'];
            $mime = is_string($item['mime'] ?? null) ? $item['mime'] : 'application/octet-stream';

            if (preg_match('/^data:([^;]+);base64,(.+)$/s', $raw, $matches)) {
                $mime = $matches[1];
                $raw = $matches[2];
            }

            $binary = base64_decode($raw, true);
            if ($binary === false || strlen($binary) === 0 || strlen($binary) > 25 * 1024 * 1024) {
                continue;
            }

            if (! self::isSafeBinaryPayload($binary)) {
                continue;
            }

            $originalName = is_string($item['name'] ?? null) && trim($item['name']) !== ''
                ? basename(trim($item['name']))
                : 'attachment_'.Str::random(6).'.bin';

            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if ($ext === '' || ! in_array($ext, $allowedExt, true)) {
                $ext = match (true) {
                    str_starts_with($mime, 'image/png') => 'png',
                    str_starts_with($mime, 'image/webp') => 'webp',
                    str_starts_with($mime, 'image/gif') => 'gif',
                    str_starts_with($mime, 'image/') => 'jpg',
                    str_starts_with($mime, 'video/webm') => 'webm',
                    str_starts_with($mime, 'video/quicktime') => 'mov',
                    str_starts_with($mime, 'video/') => 'mp4',
                    $mime === 'application/pdf' => 'pdf',
                    default => 'bin',
                };
            }

            if (! in_array($ext, $allowedExt, true)) {
                continue;
            }

            $path = 'complaints/'.date('Ym').'/'.Str::random(24).'.'.$ext;
            Storage::disk('public')->put($path, $binary);

            $stored[] = [
                'path' => $path,
                'url' => asset('storage/'.$path),
                'name' => $originalName,
                'type' => self::detectAttachmentType($originalName, $mime),
                'mime' => $mime,
                'size' => strlen($binary),
            ];
        }

        return $stored;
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
        return self::categoryLabelFor($this->category);
    }

    public static function categoryLabelFor(?string $category): string
    {
        return self::categoryCatalog()[(string) $category] ?? ucfirst((string) $category);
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
