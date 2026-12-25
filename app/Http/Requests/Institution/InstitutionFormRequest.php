<?php

namespace App\Http\Requests\Institution;

use App\Models\Institution;
use Illuminate\Foundation\Http\FormRequest;

abstract class InstitutionFormRequest extends FormRequest
{
    protected ?Institution $resolvedInstitution = null;

    /**
     * Resolve the active institution for the authenticated user with strict tenant isolation.
     */
    public function activeInstitution(): ?Institution
    {
        if ($this->resolvedInstitution !== null) {
            return $this->resolvedInstitution;
        }

        $user = $this->user();
        if (! $user) {
            return null;
        }

        if ($user->role !== 'super_admin') {
            $this->resolvedInstitution = $user->institution_id
                ? Institution::find($user->institution_id)
                : null;

            return $this->resolvedInstitution;
        }

        $sessionId = $this->session()->get('active_institution_id');
        $this->resolvedInstitution = $sessionId
            ? Institution::find($sessionId)
            : Institution::first();

        return $this->resolvedInstitution;
    }

    /**
     * Default tenant-scoped authorization check.
     */
    public function authorize(): bool
    {
        return $this->user() !== null && $this->activeInstitution() !== null;
    }
}
