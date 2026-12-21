<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\ClassReport;
use App\Models\ClassRoutine;
use App\Models\Homework;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\OfflineSyncConflict;
use App\Models\OfflineSyncOperation;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\Teacher;
use App\Models\Textbook;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class OfflineSyncService
{
    /**
     * Process a batch of offline client mutations idempotently with zero-data-loss conflict preservation.
     *
     * @param  array<int, array<string, mixed>>  $operations
     * @return array{
     *     server_timestamp: string,
     *     summary: array{total: int, applied: int, duplicate: int, conflicts: int, failed: int},
     *     results: array<int, array<string, mixed>>
     * }
     */
    public function pushBatch(array $operations, User $user, string $actorType, ?int $institutionId): array
    {
        $results = [];
        $summary = [
            'total' => count($operations),
            'applied' => 0,
            'duplicate' => 0,
            'conflicts' => 0,
            'failed' => 0,
        ];

        foreach ($operations as $item) {
            $clientMutationId = trim((string) ($item['client_mutation_id'] ?? ''));
            $entityType = trim((string) ($item['entity_type'] ?? ''));
            $operation = trim((string) ($item['operation'] ?? 'upsert'));
            $payload = is_array($item['payload'] ?? null) ? $item['payload'] : [];
            $clientUpdatedAt = $this->parseTimestamp($item['client_updated_at'] ?? null) ?? now();
            $baseVersionAt = $this->parseTimestamp($item['base_version_at'] ?? null);

            if ($clientMutationId === '' || $entityType === '') {
                $summary['failed']++;
                $results[] = [
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => $entityType,
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'message' => 'Missing client_mutation_id or entity_type.',
                ];

                continue;
            }

            // 1. Strict Idempotency Check: never duplicate an already-processed mutation.
            $existingOp = OfflineSyncOperation::where('client_mutation_id', $clientMutationId)->first();

            if ($existingOp) {
                $summary['duplicate']++;
                $results[] = [
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => $existingOp->entity_type,
                    'entity_id' => $existingOp->entity_id,
                    'status' => OfflineSyncOperation::STATUS_DUPLICATE,
                    'message' => 'Already synced previously (duplicate safely skipped).',
                ];

                continue;
            }

            try {
                $outcome = DB::transaction(function () use (
                    $clientMutationId,
                    $entityType,
                    $operation,
                    $payload,
                    $clientUpdatedAt,
                    $baseVersionAt,
                    $user,
                    $actorType,
                    $institutionId
                ): array {
                    $applied = match ($entityType) {
                        'attendance' => $this->applyAttendance($payload, $institutionId, $user, $actorType, $clientMutationId, $baseVersionAt),
                        'attendance_bulk' => $this->applyBulkAttendance($payload, $institutionId, $user, $actorType, $clientMutationId, $baseVersionAt),
                        'homework' => $this->applyHomework($payload, $operation, $institutionId, $user, $actorType, $clientMutationId, $baseVersionAt),
                        'homework_submission' => $this->applyHomeworkSubmission($payload, $institutionId, $user, $actorType, $clientMutationId, $clientUpdatedAt, $baseVersionAt),
                        'class_report' => $this->applyClassReport($payload, $operation, $institutionId, $user, $actorType, $clientMutationId, $baseVersionAt),
                        'notice' => $this->applyNotice($payload, $operation, $institutionId, $user, $actorType, $clientMutationId, $baseVersionAt),
                        'student_leave' => $this->applyStudentLeave($payload, $institutionId, $user),
                        default => [
                            'status' => OfflineSyncOperation::STATUS_FAILED,
                            'entity_id' => null,
                            'conflict_id' => null,
                            'message' => "Unsupported entity_type [{$entityType}].",
                        ],
                    };

                    OfflineSyncOperation::create([
                        'client_mutation_id' => $clientMutationId,
                        'institution_id' => $institutionId,
                        'user_id' => $user->id,
                        'actor_type' => $actorType,
                        'entity_type' => $entityType,
                        'entity_id' => $applied['entity_id'] ?? null,
                        'operation' => $operation,
                        'client_updated_at' => $clientUpdatedAt,
                        'base_version_at' => $baseVersionAt,
                        'payload' => $payload,
                        'status' => $applied['status'],
                        'resolution_note' => $applied['message'] ?? null,
                        'synced_at' => now(),
                    ]);

                    return $applied;
                });

                if ($outcome['status'] === OfflineSyncOperation::STATUS_APPLIED) {
                    $summary['applied']++;
                } elseif (in_array($outcome['status'], [OfflineSyncOperation::STATUS_CONFLICT_PRESERVED, OfflineSyncOperation::STATUS_CONFLICT_MERGED], true)) {
                    $summary['conflicts']++;
                } else {
                    $summary['failed']++;
                }

                $results[] = [
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => $entityType,
                    'entity_id' => $outcome['entity_id'] ?? null,
                    'conflict_id' => $outcome['conflict_id'] ?? null,
                    'status' => $outcome['status'],
                    'message' => $outcome['message'] ?? 'Synced.',
                ];
            } catch (Throwable $e) {
                $summary['failed']++;
                $results[] = [
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => $entityType,
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return [
            'server_timestamp' => now()->toIso8601String(),
            'summary' => $summary,
            'results' => $results,
        ];
    }

    /**
     * Resolve a preserved conflict by either keeping the server state or applying the offline client snapshot.
     */
    public function resolveConflict(
        OfflineSyncConflict $conflict,
        string $decision,
        User $resolver,
        ?string $note = null
    ): OfflineSyncConflict {
        return DB::transaction(function () use ($conflict, $decision, $resolver, $note): OfflineSyncConflict {
            if ($decision === 'apply_client') {
                $client = $conflict->client_snapshot;

                if ($conflict->entity_type === 'attendance' && $conflict->entity_id) {
                    $record = Attendance::find($conflict->entity_id);
                    if ($record) {
                        $record->update([
                            'status' => $client['status'] ?? $record->status,
                            'remarks' => $client['remarks'] ?? $record->remarks,
                        ]);
                    }
                } elseif ($conflict->entity_type === 'homework' && $conflict->entity_id) {
                    $record = Homework::find($conflict->entity_id);
                    if ($record) {
                        $record->update(array_intersect_key($client, array_flip([
                            'subject', 'title', 'description', 'due_date', 'total_marks', 'status',
                        ])));
                    }
                } elseif ($conflict->entity_type === 'class_report' && $conflict->entity_id) {
                    $record = ClassReport::find($conflict->entity_id);
                    if ($record) {
                        $record->update(array_intersect_key($client, array_flip([
                            'topics_covered', 'homework_assigned', 'next_class_plan', 'remarks', 'present_count', 'absent_count',
                        ])));
                    }
                } elseif ($conflict->entity_type === 'notice' && $conflict->entity_id) {
                    $record = Notice::find($conflict->entity_id);
                    if ($record) {
                        $record->update(array_intersect_key($client, array_flip([
                            'title', 'content', 'audience',
                        ])));
                    }
                }

                $conflict->status = OfflineSyncConflict::STATUS_RESOLVED_APPLY_CLIENT;
            } else {
                $conflict->status = OfflineSyncConflict::STATUS_RESOLVED_KEEP_SERVER;
            }

            $conflict->resolution_note = $note;
            $conflict->resolved_by = $resolver->id;
            $conflict->resolved_at = now();
            $conflict->save();

            return $conflict->fresh();
        });
    }

    /**
     * Pull an offline-first bundle for the Teacher App.
     *
     * @return array<string, mixed>
     */
    public function pullTeacherBundle(User $user): array
    {
        $teacher = Teacher::where('user_id', $user->id)->first();
        $institutionId = $teacher?->institution_id ?? $user->institution_id;
        $today = now()->toDateString();

        return [
            'server_timestamp' => now()->toIso8601String(),
            'institution_id' => $institutionId,
            'routines' => $institutionId
                ? ClassRoutine::where('institution_id', $institutionId)
                    ->when($teacher, fn ($q) => $q->where('teacher_id', $teacher->id))
                    ->limit(100)
                    ->get()
                : [],
            'students' => $institutionId
                ? Student::where('institution_id', $institutionId)
                    ->select(['id', 'name', 'roll_number', 'academic_class_id', 'section_id', 'guardian_phone'])
                    ->orderBy('roll_number')
                    ->limit(300)
                    ->get()
                : [],
            'homeworks' => $institutionId
                ? Homework::where('institution_id', $institutionId)
                    ->latest('id')
                    ->limit(100)
                    ->get()
                : [],
            'class_reports' => $institutionId
                ? ClassReport::where('institution_id', $institutionId)
                    ->latest('id')
                    ->limit(100)
                    ->get()
                : [],
            'notices' => $institutionId
                ? Notice::where('institution_id', $institutionId)
                    ->latest('id')
                    ->limit(50)
                    ->get()
                : [],
            'today_attendance' => $institutionId
                ? Attendance::where('institution_id', $institutionId)
                    ->whereDate('date', $today)
                    ->get(['id', 'student_id', 'date', 'status', 'remarks', 'updated_at'])
                : [],
            'open_conflicts_count' => $institutionId
                ? OfflineSyncConflict::where('institution_id', $institutionId)
                    ->where('status', OfflineSyncConflict::STATUS_OPEN)
                    ->count()
                : 0,
        ];
    }

    /**
     * Pull an offline-first bundle for the Student App.
     *
     * @return array<string, mixed>
     */
    public function pullStudentBundle(User $user): array
    {
        $student = Student::where('user_id', $user->id)->first();
        $institutionId = $student?->institution_id ?? $user->institution_id;

        return [
            'server_timestamp' => now()->toIso8601String(),
            'student' => $student?->only(['id', 'name', 'roll_number', 'academic_class_id', 'section_id', 'institution_id']),
            'routines' => $institutionId
                ? ClassRoutine::where('institution_id', $institutionId)
                    ->when($student?->academic_class_id, fn ($q) => $q->where('academic_class_id', $student->academic_class_id))
                    ->limit(100)
                    ->get()
                : [],
            'homeworks' => $institutionId
                ? Homework::where('institution_id', $institutionId)
                    ->when($student?->academic_class_id, fn ($q) => $q->where('academic_class_id', $student->academic_class_id))
                    ->latest('id')
                    ->limit(100)
                    ->get()
                : [],
            'class_reports' => $institutionId
                ? ClassReport::where('institution_id', $institutionId)
                    ->when($student?->academic_class_id, fn ($q) => $q->where('academic_class_id', $student->academic_class_id))
                    ->latest('id')
                    ->limit(50)
                    ->get()
                : [],
            'notices' => $institutionId
                ? Notice::where('institution_id', $institutionId)
                    ->latest('id')
                    ->limit(50)
                    ->get()
                : [],
            'attendance' => $student
                ? Attendance::where('student_id', $student->id)
                    ->latest('date')
                    ->limit(60)
                    ->get(['id', 'date', 'status', 'remarks', 'updated_at'])
                : [],
            'textbooks' => Textbook::query()
                ->when($student?->academic_class_id, fn ($q) => $q->where('academic_class_id', $student->academic_class_id))
                ->limit(40)
                ->get(),
        ];
    }

    /**
     * Pull an offline-first snapshot for the School/Institution Admin Panel.
     *
     * @return array<string, mixed>
     */
    public function pullInstitutionBundle(Institution $institution): array
    {
        $today = now()->toDateString();

        return [
            'server_timestamp' => now()->toIso8601String(),
            'institution' => $institution->only(['id', 'name', 'code', 'type', 'eiin']),
            'routines' => ClassRoutine::where('institution_id', $institution->id)->limit(150)->get(),
            'homeworks' => Homework::where('institution_id', $institution->id)->latest('id')->limit(100)->get(),
            'class_reports' => ClassReport::where('institution_id', $institution->id)->latest('id')->limit(100)->get(),
            'notices' => Notice::where('institution_id', $institution->id)->latest('id')->limit(50)->get(),
            'today_attendance' => Attendance::where('institution_id', $institution->id)
                ->whereDate('date', $today)
                ->get(['id', 'student_id', 'date', 'status', 'remarks', 'updated_at']),
            'open_conflicts' => OfflineSyncConflict::where('institution_id', $institution->id)
                ->where('status', OfflineSyncConflict::STATUS_OPEN)
                ->latest('id')
                ->limit(50)
                ->get(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyAttendance(
        array $payload,
        ?int $institutionId,
        User $user,
        string $actorType,
        string $clientMutationId,
        ?Carbon $baseVersionAt
    ): array {
        $studentId = (int) ($payload['student_id'] ?? 0);
        $date = (string) ($payload['date'] ?? now()->toDateString());
        $status = (string) ($payload['status'] ?? 'present');
        $remarks = isset($payload['remarks']) ? (string) $payload['remarks'] : null;

        if ($studentId <= 0 || ! in_array($status, ['present', 'absent', 'late', 'leave'], true)) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Invalid student_id or attendance status.',
            ];
        }

        $student = Student::when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))->find($studentId);
        if (! $student) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Student not found in this institution.',
            ];
        }

        $existing = Attendance::where('institution_id', $student->institution_id)
            ->where('student_id', $student->id)
            ->whereDate('date', $date)
            ->first();

        if ($existing && $baseVersionAt && $existing->updated_at && $existing->updated_at->gt($baseVersionAt)) {
            $hasDifference = $existing->status !== $status || (string) ($existing->remarks ?? '') !== (string) ($remarks ?? '');
            if ($hasDifference) {
                $conflict = OfflineSyncConflict::create([
                    'institution_id' => $student->institution_id,
                    'user_id' => $user->id,
                    'actor_type' => $actorType,
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => 'attendance',
                    'entity_id' => $existing->id,
                    'server_snapshot' => $existing->only(['id', 'student_id', 'date', 'status', 'remarks', 'updated_at']),
                    'client_snapshot' => [
                        'student_id' => $student->id,
                        'date' => $date,
                        'status' => $status,
                        'remarks' => $remarks,
                    ],
                    'status' => OfflineSyncConflict::STATUS_OPEN,
                    'resolution_note' => 'Server attendance record was modified after client base_version_at; both snapshots preserved.',
                ]);

                return [
                    'status' => OfflineSyncOperation::STATUS_CONFLICT_PRESERVED,
                    'entity_id' => $existing->id,
                    'conflict_id' => $conflict->id,
                    'message' => 'Conflict detected on attendance; both server and offline snapshots preserved.',
                ];
            }
        }

        $teacherId = Teacher::where('user_id', $user->id)->value('id');

        if ($existing) {
            $existing->update([
                'status' => $status,
                'remarks' => $remarks,
                'teacher_id' => $teacherId ?? $existing->teacher_id,
            ]);
            $record = $existing;
        } else {
            $record = Attendance::create([
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'teacher_id' => $teacherId,
                'date' => $date,
                'status' => $status,
                'remarks' => $remarks,
            ]);
        }

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $record->id,
            'message' => 'Attendance synced.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyBulkAttendance(
        array $payload,
        ?int $institutionId,
        User $user,
        string $actorType,
        string $clientMutationId,
        ?Carbon $baseVersionAt
    ): array {
        $date = (string) ($payload['date'] ?? now()->toDateString());
        $records = is_array($payload['records'] ?? null) ? $payload['records'] : [];
        $conflictsCount = 0;
        $lastConflictId = null;
        $appliedCount = 0;

        foreach ($records as $idx => $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $entryPayload = [
                'student_id' => $entry['student_id'] ?? 0,
                'date' => $entry['date'] ?? $date,
                'status' => $entry['status'] ?? 'present',
                'remarks' => $entry['remarks'] ?? null,
            ];
            $res = $this->applyAttendance(
                $entryPayload,
                $institutionId,
                $user,
                $actorType,
                $clientMutationId.':'.$idx,
                $baseVersionAt
            );

            if ($res['status'] === OfflineSyncOperation::STATUS_CONFLICT_PRESERVED) {
                $conflictsCount++;
                $lastConflictId = $res['conflict_id'] ?? $lastConflictId;
            } elseif ($res['status'] === OfflineSyncOperation::STATUS_APPLIED) {
                $appliedCount++;
            }
        }

        if ($conflictsCount > 0) {
            return [
                'status' => OfflineSyncOperation::STATUS_CONFLICT_PRESERVED,
                'entity_id' => null,
                'conflict_id' => $lastConflictId,
                'message' => "Bulk attendance synced ({$appliedCount} applied, {$conflictsCount} conflicts preserved).",
            ];
        }

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => null,
            'message' => "Bulk attendance synced ({$appliedCount} records).",
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyHomework(
        array $payload,
        string $operation,
        ?int $institutionId,
        User $user,
        string $actorType,
        string $clientMutationId,
        ?Carbon $baseVersionAt
    ): array {
        $homeworkId = isset($payload['id']) ? (int) $payload['id'] : null;

        if ($homeworkId && $operation === 'update') {
            $existing = Homework::when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))->find($homeworkId);

            if (! $existing) {
                return [
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'entity_id' => null,
                    'message' => 'Homework not found.',
                ];
            }

            if ($baseVersionAt && $existing->updated_at && $existing->updated_at->gt($baseVersionAt)) {
                $conflict = OfflineSyncConflict::create([
                    'institution_id' => $existing->institution_id,
                    'user_id' => $user->id,
                    'actor_type' => $actorType,
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => 'homework',
                    'entity_id' => $existing->id,
                    'server_snapshot' => $existing->only(['id', 'subject', 'title', 'description', 'due_date', 'status', 'updated_at']),
                    'client_snapshot' => $payload,
                    'status' => OfflineSyncConflict::STATUS_OPEN,
                    'resolution_note' => 'Homework was updated on server after offline base version; both versions preserved.',
                ]);

                return [
                    'status' => OfflineSyncOperation::STATUS_CONFLICT_PRESERVED,
                    'entity_id' => $existing->id,
                    'conflict_id' => $conflict->id,
                    'message' => 'Conflict detected on homework; both versions preserved.',
                ];
            }

            $existing->update(array_intersect_key($payload, array_flip([
                'subject', 'title', 'description', 'due_date', 'total_marks', 'status',
            ])));

            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $existing->id,
                'message' => 'Homework updated.',
            ];
        }

        $teacherId = Teacher::where('user_id', $user->id)->value('id');
        $homework = Homework::create([
            'institution_id' => $institutionId,
            'academic_class_id' => $payload['academic_class_id'] ?? null,
            'section_id' => $payload['section_id'] ?? null,
            'teacher_id' => $teacherId,
            'subject' => (string) ($payload['subject'] ?? 'General'),
            'title' => (string) ($payload['title'] ?? 'Offline Homework'),
            'description' => (string) ($payload['description'] ?? ''),
            'assigned_date' => $payload['assigned_date'] ?? now()->toDateString(),
            'due_date' => $payload['due_date'] ?? now()->addDays(2)->toDateString(),
            'total_marks' => isset($payload['total_marks']) ? (int) $payload['total_marks'] : 10,
            'status' => (string) ($payload['status'] ?? 'pending'),
        ]);

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $homework->id,
            'message' => 'Homework created.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyHomeworkSubmission(
        array $payload,
        ?int $institutionId,
        User $user,
        string $actorType,
        string $clientMutationId,
        Carbon $clientUpdatedAt,
        ?Carbon $baseVersionAt
    ): array {
        $homeworkId = (int) ($payload['homework_id'] ?? 0);
        $homework = Homework::when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))->find($homeworkId);

        if (! $homework) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Homework not found for submission.',
            ];
        }

        if ($baseVersionAt && $homework->updated_at && $homework->updated_at->gt($baseVersionAt) && $homework->status === 'submitted') {
            $conflict = OfflineSyncConflict::create([
                'institution_id' => $homework->institution_id,
                'user_id' => $user->id,
                'actor_type' => $actorType,
                'client_mutation_id' => $clientMutationId,
                'entity_type' => 'homework_submission',
                'entity_id' => $homework->id,
                'server_snapshot' => $homework->only(['id', 'status', 'submitted_at', 'updated_at']),
                'client_snapshot' => $payload,
                'status' => OfflineSyncConflict::STATUS_OPEN,
                'resolution_note' => 'Homework submission conflicted with a newer server update; offline submission preserved.',
            ]);

            return [
                'status' => OfflineSyncOperation::STATUS_CONFLICT_PRESERVED,
                'entity_id' => $homework->id,
                'conflict_id' => $conflict->id,
                'message' => 'Homework submission conflict preserved.',
            ];
        }

        $homework->update([
            'status' => 'submitted',
            'submitted_at' => $clientUpdatedAt,
        ]);

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $homework->id,
            'message' => 'Homework submission synced.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyClassReport(
        array $payload,
        string $operation,
        ?int $institutionId,
        User $user,
        string $actorType,
        string $clientMutationId,
        ?Carbon $baseVersionAt
    ): array {
        $reportId = isset($payload['id']) ? (int) $payload['id'] : null;

        if ($reportId && $operation === 'update') {
            $existing = ClassReport::when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))->find($reportId);
            if (! $existing) {
                return [
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'entity_id' => null,
                    'message' => 'Class report not found.',
                ];
            }

            if ($baseVersionAt && $existing->updated_at && $existing->updated_at->gt($baseVersionAt)) {
                $conflict = OfflineSyncConflict::create([
                    'institution_id' => $existing->institution_id,
                    'user_id' => $user->id,
                    'actor_type' => $actorType,
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => 'class_report',
                    'entity_id' => $existing->id,
                    'server_snapshot' => $existing->only(['id', 'topics_covered', 'homework_assigned', 'next_class_plan', 'remarks', 'updated_at']),
                    'client_snapshot' => $payload,
                    'status' => OfflineSyncConflict::STATUS_OPEN,
                    'resolution_note' => 'Class report was modified on server after client base version; both snapshots preserved.',
                ]);

                return [
                    'status' => OfflineSyncOperation::STATUS_CONFLICT_PRESERVED,
                    'entity_id' => $existing->id,
                    'conflict_id' => $conflict->id,
                    'message' => 'Conflict detected on class report; both snapshots preserved.',
                ];
            }

            $existing->update(array_intersect_key($payload, array_flip([
                'topics_covered', 'homework_assigned', 'next_class_plan', 'remarks', 'present_count', 'absent_count',
            ])));

            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $existing->id,
                'message' => 'Class report updated.',
            ];
        }

        $teacherId = Teacher::where('user_id', $user->id)->value('id');
        $report = ClassReport::create([
            'institution_id' => $institutionId,
            'teacher_id' => $teacherId,
            'academic_class_id' => $payload['academic_class_id'] ?? null,
            'section_id' => $payload['section_id'] ?? null,
            'subject_name' => (string) ($payload['subject_name'] ?? 'General'),
            'period_number' => isset($payload['period_number']) ? (int) $payload['period_number'] : 1,
            'date' => $payload['date'] ?? now()->toDateString(),
            'class_conducted' => (bool) ($payload['class_conducted'] ?? true),
            'topics_covered' => (string) ($payload['topics_covered'] ?? ''),
            'homework_assigned' => $payload['homework_assigned'] ?? null,
            'next_class_plan' => $payload['next_class_plan'] ?? null,
            'present_count' => isset($payload['present_count']) ? (int) $payload['present_count'] : 0,
            'absent_count' => isset($payload['absent_count']) ? (int) $payload['absent_count'] : 0,
            'remarks' => $payload['remarks'] ?? null,
        ]);

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $report->id,
            'message' => 'Class report created.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyNotice(
        array $payload,
        string $operation,
        ?int $institutionId,
        User $user,
        string $actorType,
        string $clientMutationId,
        ?Carbon $baseVersionAt
    ): array {
        $noticeId = isset($payload['id']) ? (int) $payload['id'] : null;

        if ($noticeId && $operation === 'update') {
            $existing = Notice::when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))->find($noticeId);
            if (! $existing) {
                return [
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'entity_id' => null,
                    'message' => 'Notice not found.',
                ];
            }

            if ($baseVersionAt && $existing->updated_at && $existing->updated_at->gt($baseVersionAt)) {
                $conflict = OfflineSyncConflict::create([
                    'institution_id' => $existing->institution_id,
                    'user_id' => $user->id,
                    'actor_type' => $actorType,
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => 'notice',
                    'entity_id' => $existing->id,
                    'server_snapshot' => $existing->only(['id', 'title', 'content', 'audience', 'updated_at']),
                    'client_snapshot' => $payload,
                    'status' => OfflineSyncConflict::STATUS_OPEN,
                    'resolution_note' => 'Notice was modified on server after client base version; both snapshots preserved.',
                ]);

                return [
                    'status' => OfflineSyncOperation::STATUS_CONFLICT_PRESERVED,
                    'entity_id' => $existing->id,
                    'conflict_id' => $conflict->id,
                    'message' => 'Conflict detected on notice; both snapshots preserved.',
                ];
            }

            $existing->update(array_intersect_key($payload, array_flip(['title', 'content', 'audience'])));

            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $existing->id,
                'message' => 'Notice updated.',
            ];
        }

        $notice = Notice::create([
            'institution_id' => $institutionId,
            'title' => (string) ($payload['title'] ?? 'Offline Notice'),
            'content' => (string) ($payload['content'] ?? ''),
            'audience' => (string) ($payload['audience'] ?? 'all'),
            'published_at' => $payload['published_at'] ?? now()->toDateString(),
            'created_by_user_id' => $user->id,
        ]);

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $notice->id,
            'message' => 'Notice created.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyStudentLeave(array $payload, ?int $institutionId, User $user): array
    {
        $student = Student::where('user_id', $user->id)->first()
            ?? (isset($payload['student_id']) ? Student::find((int) $payload['student_id']) : null);

        if (! $student) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Student profile not found for leave application.',
            ];
        }

        $start = Carbon::parse((string) ($payload['start_date'] ?? now()->toDateString()));
        $end = Carbon::parse((string) ($payload['end_date'] ?? $start->toDateString()));
        $days = max(1, (int) $start->diffInDays($end) + 1);

        $leave = StudentLeave::create([
            'institution_id' => $student->institution_id ?? $institutionId,
            'student_id' => $student->id,
            'applied_by_type' => (string) ($payload['applied_by_type'] ?? 'student'),
            'leave_type' => (string) ($payload['leave_type'] ?? 'personal'),
            'title' => (string) ($payload['title'] ?? 'Leave Application'),
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days_count' => $days,
            'reason' => (string) ($payload['reason'] ?? ''),
            'status' => StudentLeave::STATUS_PENDING,
        ]);

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $leave->id,
            'message' => 'Leave application synced.',
        ];
    }

    private function parseTimestamp(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
