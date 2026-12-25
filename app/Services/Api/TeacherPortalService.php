<?php

namespace App\Services\Api;

use App\Models\Teacher;
use App\Models\User;

/**
 * Focused service for Teacher Mobile API lookups (foundation for decomposing TeacherApiController).
 */
class TeacherPortalService
{
    /**
     * Resolve the active Teacher profile belonging to the authenticated user with strict tenant isolation.
     */
    public function resolveTeacherForUser(User $user): ?Teacher
    {
        return Teacher::query()
            ->where('user_id', $user->id)
            ->when($user->institution_id, fn ($q) => $q->where('institution_id', $user->institution_id))
            ->with(['institution'])
            ->first();
    }
}
