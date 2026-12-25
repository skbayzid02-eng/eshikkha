<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

class LibraryBook extends Model
{
    use HasFactory, SoftDeletes;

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

    protected static function booted(): void
    {
        static::saving(function (self $book): void {
            if ((int) $book->total_copies < 0) {
                throw new InvalidArgumentException('Library book total_copies cannot be negative.');
            }

            if ((int) $book->available_copies < 0) {
                throw new InvalidArgumentException('Library book available_copies cannot be negative.');
            }

            if ((int) $book->available_copies > (int) $book->total_copies) {
                throw new InvalidArgumentException('Library book available_copies cannot exceed total_copies.');
            }

            if ($book->library_category_id) {
                $category = LibraryCategory::query()->find($book->library_category_id);
                if ($category && (int) $category->institution_id !== (int) $book->institution_id) {
                    throw new InvalidArgumentException('Library book category must belong to the same institution.');
                }
            }
        });
    }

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
