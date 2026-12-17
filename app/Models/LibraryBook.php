<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LibraryBook extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'library_category_id',
        'title',
        'author',
        'isbn',
        'accession_no',
        'publisher',
        'edition',
        'shelf_no',
        'price',
        'total_copies',
        'available_copies',
        'daily_fine_rate',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'total_copies' => 'integer',
            'available_copies' => 'integer',
            'daily_fine_rate' => 'decimal:2',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(LibraryCategory::class, 'library_category_id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(LibraryIssue::class);
    }

    public function issuedCopiesCount(): int
    {
        return max(0, (int) $this->total_copies - (int) $this->available_copies);
    }
}
