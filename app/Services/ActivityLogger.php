<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogger
{
    /**
     * Persist an immutable audit trail entry for an important platform or institution event.
     *
     * @param  array<string, mixed>|null  $changes
     */
    public static function record(
        string $category,
        string $action,
        string $description,
        ?Model $subject = null,
        ?int $institutionId = null,
        ?array $changes = null,
        string $severity = 'info',
        ?User $actor = null
    ): ActivityLog {
        $resolvedActor = $actor ?? Auth::user();
        $request = app()->bound('request') ? request() : null;

        if ($institutionId === null && $subject !== null) {
            if ($subject instanceof Institution) {
                $institutionId = (int) $subject->id;
            } elseif (isset($subject->institution_id) && is_numeric($subject->institution_id)) {
                $institutionId = (int) $subject->institution_id;
            }
        }

        $actorName = $resolvedActor?->name ?? 'System / Super Admin';
        $actorRole = $resolvedActor?->role ?? 'system';

        return ActivityLog::create([
            'actor_id' => $resolvedActor?->id,
            'actor_name' => $actorName,
            'actor_role' => $actorRole,
            'institution_id' => $institutionId,
            'category' => $category,
            'action' => $action,
            'severity' => $severity,
            'description' => $description,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'changes' => ! empty($changes) ? $changes : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 250) : null,
        ]);
    }
}
