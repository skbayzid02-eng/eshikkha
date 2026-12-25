<?php

namespace App\Services\Api;

use App\Models\Student;
use App\Models\User;

/**
 * Focused service for Student Mobile API lookups (foundation for decomposing StudentApiController).
 */
class StudentPortalService
{
    /**
     * Resolve the active Student profile belonging to the authenticated user with strict tenant isolation.
     */
    public function resolveStudentForUser(User $user): ?Student
    {
        return Student::query()
            ->where('user_id', $user->id)
            ->when($user->institution_id, fn ($q) => $q->where('institution_id', $user->institution_id))
            ->with(['institution', 'academicClass', 'section'])
            ->first();
    }
}
