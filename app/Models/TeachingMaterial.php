<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class TeachingMaterial extends Model
{
    public const MAX_FILE_SIZE_BYTES = 10 * 1024 * 1024; // 10 MB

    /** @var list<string> */
    public const ALLOWED_PDF_MIMES = [
        'application/pdf',
    ];

    /** @var list<string> */
    public const ALLOWED_IMAGE_MIMES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    protected $fillable = [
        'institution_id',
        'teacher_id',
        'academic_class_id',
        'section_id',
        'subject_id',
        'subject_name',
        'title',
        'description',
        'type',
        'file_path',
        'file_name',
        'mime_type',
        'file_size',
        'external_url',
        'client_mutation_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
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

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function hasStoredFile(): bool
    {
        return is_string($this->file_path)
            && $this->file_path !== ''
            && Storage::disk('public')->exists($this->file_path);
    }

    public function studentDownloadUrl(): ?string
    {
        if ($this->type === 'note' && ! $this->file_path) {
            return null;
        }

        if ($this->file_path) {
            return url('/api/student/materials/'.$this->id.'/download');
        }

        return $this->external_url ?: null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        $fileVerified = $this->hasStoredFile();

        return [
            'id' => $this->id,
            'institution_id' => $this->institution_id,
            'teacher_id' => $this->teacher_id,
            'teacher_name' => $this->teacher?->name ?? $this->creator?->name ?? '',
            'academic_class_id' => $this->academic_class_id,
            'class_name' => $this->academicClass?->name ?? 'সকল শ্রেণি',
            'section_id' => $this->section_id,
            'section_name' => $this->section?->name ?? '',
            'subject_id' => $this->subject_id,
            'subject' => $this->subject_name ?: ($this->subject?->name ?? ''),
            'title' => $this->title,
            'description' => $this->description ?? '',
            'notes' => $this->description ?? '',
            'type' => $this->type,
            'file_name' => $this->file_name ?? '',
            'mime_type' => $this->mime_type ?? '',
            'file_size' => $this->file_size ?? 0,
            'file_verified' => $fileVerified,
            'download_url' => $this->studentDownloadUrl(),
            'status' => 'synced',
            'uploaded_at' => $this->created_at?->toIso8601String(),
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }
}
