<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstitutionDocument extends Model
{
    use HasFactory;

    public const CATEGORY_STUDENT_REQUIRED = 'student_required';

    public const CATEGORY_TEACHER_CERTIFICATE = 'teacher_certificate';

    public const CATEGORY_APPOINTMENT_LETTER = 'appointment_letter';

    public const CATEGORY_OTHER_IMPORTANT = 'other_important';

    /**
     * @var array<string, string>
     */
    public const CATEGORIES = [
        self::CATEGORY_STUDENT_REQUIRED => 'শিক্ষার্থীর প্রয়োজনীয় কাগজপত্র',
        self::CATEGORY_TEACHER_CERTIFICATE => 'শিক্ষকের সার্টিফিকেট',
        self::CATEGORY_APPOINTMENT_LETTER => 'নিয়োগপত্র ও যোগদানপত্র',
        self::CATEGORY_OTHER_IMPORTANT => 'অন্যান্য গুরুত্বপূর্ণ ডকুমেন্ট',
    ];

    /**
     * @var array<string, string>
     */
    public const OWNER_TYPES = [
        'student' => 'শিক্ষার্থী',
        'teacher' => 'শিক্ষক ও স্টাফ',
        'institution' => 'প্রতিষ্ঠান',
    ];

    protected $fillable = [
        'institution_id',
        'owner_type',
        'student_id',
        'teacher_id',
        'document_category',
        'title',
        'document_number',
        'issue_date',
        'expiry_date',
        'disk',
        'file_path',
        'original_name',
        'mime_type',
        'file_size',
        'sha256_checksum',
        'is_confidential',
        'is_verified',
        'verified_by',
        'verified_at',
        'uploaded_by',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'file_size' => 'integer',
            'is_confidential' => 'boolean',
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->document_category] ?? $this->document_category;
    }

    public function ownerTypeLabel(): string
    {
        return self::OWNER_TYPES[$this->owner_type] ?? $this->owner_type;
    }

    public function ownerDisplayName(): string
    {
        if ($this->owner_type === 'student' && $this->student) {
            return $this->student->name.' (রোল: '.$this->student->roll_number.')';
        }

        if ($this->owner_type === 'teacher' && $this->teacher) {
            return $this->teacher->name.' ('.($this->teacher->designation ?? 'শিক্ষক').')';
        }

        return $this->institution?->name ?? 'প্রতিষ্ঠান';
    }

    public function formattedSize(): string
    {
        $bytes = (int) $this->file_size;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }
}
