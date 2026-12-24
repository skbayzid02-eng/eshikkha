<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\OfflineSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OfflineSyncApiController extends Controller
{
    public function __construct(public OfflineSyncService $syncService) {}

    /**
     * Pull the complete Teacher App offline bundle (routine, students, homework, class reports, notices, attendance).
     */
    public function teacherPull(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->syncService->pullTeacherBundle($user),
        ]);
    }

    /**
     * Push queued offline Teacher App mutations idempotently with zero-data-loss conflict preservation.
     */
    public function teacherPush(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'operations' => ['required', 'array', 'min:1', 'max:100'],
            'operations.*.client_mutation_id' => ['required', 'string', 'max:120'],
            'operations.*.entity_type' => ['required', 'string', 'max:64'],
            'operations.*.operation' => ['nullable', 'string', 'in:create,update,upsert,delete'],
            'operations.*.client_updated_at' => ['nullable', 'string'],
            'operations.*.base_version_at' => ['nullable', 'string'],
            'operations.*.payload' => ['required', 'array'],
        ]);

        $user = $request->user();
        $institutionId = Teacher::where('user_id', $user->id)->value('institution_id') ?? $user->institution_id;

        $result = $this->syncService->pushBatch(
            $validated['operations'],
            $user,
            'teacher',
            $institutionId
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Pull the complete Student App offline bundle (routine, homework, class reports, notices, attendance, textbooks).
     */
    public function studentPull(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->syncService->pullStudentBundle($user),
        ]);
    }

    /**
     * Push queued offline Student App mutations idempotently with zero-data-loss conflict preservation.
     */
    public function studentPush(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'operations' => ['required', 'array', 'min:1', 'max:100'],
            'operations.*.client_mutation_id' => ['required', 'string', 'max:120'],
            'operations.*.entity_type' => [
                'required',
                'string',
                'in:homework_submission,student_leave,student_notification_read,notice_read,study_progress_update,exam_prep_update',
            ],
            'operations.*.operation' => ['nullable', 'string', 'in:create,update,upsert'],
            'operations.*.client_updated_at' => ['nullable', 'string'],
            'operations.*.base_version_at' => ['nullable', 'string'],
            'operations.*.payload' => ['required', 'array'],
        ]);

        $user = $request->user();
        $institutionId = Student::where('user_id', $user->id)->value('institution_id') ?? $user->institution_id;

        $result = $this->syncService->pushBatch(
            $validated['operations'],
            $user,
            'student',
            $institutionId
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
