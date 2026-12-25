<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\OfflineSyncConflict;
use App\Models\User;
use App\Services\OfflineSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstitutionOfflineSyncController extends Controller
{
    public function __construct(public OfflineSyncService $syncService) {}

    /**
     * Pull the institution's offline-first snapshot for IndexedDB caching.
     */
    public function bundle(Request $request): JsonResponse
    {
        $institution = $this->resolveInstitution($request);

        return response()->json([
            'success' => true,
            'data' => $this->syncService->pullInstitutionBundle($institution),
        ]);
    }

    /**
     * Push queued offline mutations from the Institution Admin Panel IndexedDB outbox.
     */
    public function push(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'operations' => ['required', 'array', 'min:1', 'max:100'],
            'operations.*.client_mutation_id' => ['required', 'string', 'max:120'],
            'operations.*.entity_type' => ['required', 'string', 'max:64'],
            'operations.*.operation' => ['nullable', 'string', 'in:create,update,upsert'],
            'operations.*.client_updated_at' => ['nullable', 'string'],
            'operations.*.base_version_at' => ['nullable', 'string'],
            'operations.*.payload' => ['required', 'array'],
        ]);

        $institution = $this->resolveInstitution($request);
        $user = $request->user();

        foreach ($validated['operations'] as $operation) {
            $requiredPermission = $this->permissionForEntityType((string) $operation['entity_type']);
            if (! $user || ! $user->hasInstitutionPermission($requiredPermission)) {
                abort(403, 'এই অফলাইন ডেটা সিঙ্ক করার অনুমতি আপনার রোলে নেই।');
            }
        }

        $result = $this->syncService->pushBatch(
            $validated['operations'],
            $user,
            $this->resolveActorType($user),
            $institution->id
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    private function resolveActorType(User $user): string
    {
        return match ($user->role) {
            'teacher' => 'teacher',
            'student' => 'student',
            'guardian' => 'guardian',
            'institution_admin', 'super_admin' => 'institution_admin',
            default => 'staff',
        };
    }

    /**
     * List open sync conflicts for this institution.
     */
    public function conflicts(Request $request): JsonResponse
    {
        $institution = $this->resolveInstitution($request);

        $conflicts = OfflineSyncConflict::where('institution_id', $institution->id)
            ->where('status', OfflineSyncConflict::STATUS_OPEN)
            ->latest('id')
            ->limit(50)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $conflicts,
        ]);
    }

    /**
     * Resolve an open sync conflict without data loss (keep_server or apply_client).
     */
    public function resolveConflict(Request $request, OfflineSyncConflict $conflict): JsonResponse
    {
        $institution = $this->resolveInstitution($request);

        if ((int) $conflict->institution_id !== (int) $institution->id) {
            abort(403, 'Conflict does not belong to this institution.');
        }

        $requiredPermission = $this->permissionForEntityType((string) $conflict->entity_type);
        if (! $request->user()?->hasInstitutionPermission($requiredPermission)) {
            abort(403, 'এই কনফ্লিক্ট সমাধানের অনুমতি আপনার রোলে নেই।');
        }

        $validated = $request->validate([
            'decision' => ['required', 'string', 'in:keep_server,apply_client'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $resolved = $this->syncService->resolveConflict(
            $conflict,
            $validated['decision'],
            $request->user(),
            $validated['note'] ?? null
        );

        return response()->json([
            'success' => true,
            'data' => $resolved,
        ]);
    }

    private function permissionForEntityType(string $entityType): string
    {
        return match (OfflineSyncService::normalizeEntityType($entityType)) {
            'attendance', 'attendance_bulk', 'teacher_attendance' => 'manage_attendance',
            'homework', 'homework_submission', 'class_report', 'teaching_material', 'syllabus_progress' => 'manage_exams_results',
            'notice', 'guardian_message', 'chat_message' => 'manage_calendar_notices',
            'student_leave' => 'manage_leaves',
            default => 'manage_roles_permissions',
        };
    }

    private function resolveInstitution(Request $request): Institution
    {
        $institutionId = session('active_institution_id') ?? $request->user()?->institution_id;

        return Institution::findOrFail($institutionId);
    }
}
