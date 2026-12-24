<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyllabusChapter extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    /** @var list<string> */
    public const ALLOWED_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
    ];

    protected $fillable = [
        'institution_id',
        'teacher_id',
        'academic_class_id',
        'subject_id',
        'subject_name',
        'chapter_title',
        'description',
        'status',
        'sort_order',
        'client_mutation_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'institution_id' => $this->institution_id,
            'teacher_id' => $this->teacher_id,
            'teacher_name' => $this->teacher?->name ?? $this->creator?->name ?? '',
            'academic_class_id' => $this->academic_class_id,
            'class_name' => $this->academicClass?->name ?? 'সকল শ্রেণি',
            'subject_id' => $this->subject_id,
            'subject' => $this->subject_name ?: ($this->subject?->name ?? ''),
            'chapter' => $this->chapter_title,
            'chapter_title' => $this->chapter_title,
            'description' => $this->description ?? '',
            'status' => $this->status,
            'sort_order' => $this->sort_order,
            'sync_status' => 'synced',
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Compute overall and per-class/subject syllabus completion percentages.
     *
     * @param  Collection<int, self>  $chapters
     * @return array<string, mixed>
     */
    public static function buildSummary(Collection $chapters): array
    {
        $total = $chapters->count();
        $completed = $chapters->where('status', self::STATUS_COMPLETED)->count();
        $inProgress = $chapters->where('status', self::STATUS_IN_PROGRESS)->count();
        $pending = $chapters->where('status', self::STATUS_PENDING)->count();
        $overallPct = $total > 0 ? (int) round(($completed / $total) * 100) : 0;

        $grouped = [];
        foreach ($chapters as $chapter) {
            $className = $chapter->academicClass?->name ?? 'সকল শ্রেণি';
            $subjectName = $chapter->subject_name ?: ($chapter->subject?->name ?? 'সাধারণ');
            $key = ($chapter->academic_class_id ?? 0).'::'.$subjectName;

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'academic_class_id' => $chapter->academic_class_id,
                    'class_name' => $className,
                    'subject' => $subjectName,
                    'total' => 0,
                    'completed' => 0,
                    'in_progress' => 0,
                    'pending' => 0,
                    'completion_percentage' => 0,
                ];
            }

            $grouped[$key]['total']++;
            if ($chapter->status === self::STATUS_COMPLETED) {
                $grouped[$key]['completed']++;
            } elseif ($chapter->status === self::STATUS_IN_PROGRESS) {
                $grouped[$key]['in_progress']++;
            } else {
                $grouped[$key]['pending']++;
            }
        }

        foreach ($grouped as &$item) {
            $item['completion_percentage'] = $item['total'] > 0
                ? (int) round(($item['completed'] / $item['total']) * 100)
                : 0;
        }
        unset($item);

        return [
            'total' => $total,
            'completed' => $completed,
            'in_progress' => $inProgress,
            'pending' => $pending,
            'completion_percentage' => $overallPct,
            'by_class_subject' => array_values($grouped),
        ];
    }
}
