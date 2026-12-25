<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentVerificationLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'institution_document_id',
        'action',
        'verified_by_user_id',
        'notes',
        'ip_address',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(InstitutionDocument::class, 'institution_document_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }
}
