<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\OfflineSyncConflict;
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

        $result = $this->syncService->pushBatch(
            $validated['operations'],
            $request->user(),
            'institution_admin',
            $institution->id
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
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

    private function resolveInstitution(Request $request): Institution
    {
        $institutionId = session('active_institution_id') ?? $request->user()?->institution_id;

        return Institution::findOrFail($institutionId);
    }
}
