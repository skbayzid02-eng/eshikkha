<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\ClassReport;
use App\Models\ClassRoutine;
use App\Models\GuardianStudent;
use App\Models\Homework;
use App\Models\InAppMessage;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\OfflineSyncConflict;
use App\Models\OfflineSyncConflictHistory;
use App\Models\OfflineSyncOperation;
use App\Models\PushNotification;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\StudentMessage;
use App\Models\SyllabusChapter;
use App\Models\Teacher;
use App\Models\TeachingMaterial;
use App\Models\Textbook;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class OfflineSyncService
{
    /**
     * Canonical supported entity types (including Teacher App / Admin Panel aliases).
     *
     * @var array<int, string>
     */
    public const SUPPORTED_ENTITY_TYPES = [
        'attendance',
        'attendance_bulk',
        'bulk_attendance',
        'homework',
        'homework_submission',
        'class_report',
        'notice',
        'class_notice',
        'guardian_message',
        'teaching_material',
        'syllabus_progress',
        'teacher_attendance',
        'chat_message',
        'student_leave',
        'student_notification_read',
        'notice_read',
        'study_progress_update',
        'exam_prep_update',
    ];

    /**
     * Allowed actor types for offline sync operations.
     *
     * @var array<int, string>
     */
    public const ALLOWED_ACTOR_TYPES = [
        'student',
        'teacher',
        'institution_admin',
        'guardian',
        'staff',
    ];

    public static function normalizeEntityType(string $entityType): string
    {
        return match (trim($entityType)) {
            'bulk_attendance' => 'attendance_bulk',
            'class_notice' => 'notice',
            default => trim($entityType),
        };
    }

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

        // Validate actor & institution relationship up front
        if (! in_array($actorType, self::ALLOWED_ACTOR_TYPES, true)) {
            return [
                'server_timestamp' => now()->toIso8601String(),
                'summary' => array_merge($summary, ['failed' => count($operations)]),
                'results' => array_map(fn (array $item): array => [
                    'client_mutation_id' => (string) ($item['client_mutation_id'] ?? ''),
                    'entity_type' => (string) ($item['entity_type'] ?? ''),
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'message' => "Invalid actor_type [{$actorType}].",
                ], $operations),
            ];
        }

        if ($user->role !== 'super_admin' && $institutionId !== null && $user->institution_id !== null && (int) $user->institution_id !== (int) $institutionId) {
            return [
                'server_timestamp' => now()->toIso8601String(),
                'summary' => array_merge($summary, ['failed' => count($operations)]),
                'results' => array_map(fn (array $item): array => [
                    'client_mutation_id' => (string) ($item['client_mutation_id'] ?? ''),
                    'entity_type' => (string) ($item['entity_type'] ?? ''),
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'message' => 'Actor does not belong to the target institution.',
                ], $operations),
            ];
        }

        foreach ($operations as $item) {
            $clientMutationId = trim((string) ($item['client_mutation_id'] ?? ''));
            $rawEntityType = trim((string) ($item['entity_type'] ?? ''));
            $entityType = self::normalizeEntityType($rawEntityType);
            $operation = trim((string) ($item['operation'] ?? 'upsert'));
            $payload = is_array($item['payload'] ?? null) ? $item['payload'] : [];
            $clientUpdatedAt = $this->parseTimestamp($item['client_updated_at'] ?? null) ?? now();
            $baseVersionAt = $this->parseTimestamp($item['base_version_at'] ?? null);

            if ($clientMutationId === '' || $rawEntityType === '') {
                $summary['failed']++;
                $results[] = [
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => $rawEntityType,
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'message' => 'Missing client_mutation_id or entity_type.',
                ];

                continue;
            }

            if (! in_array($rawEntityType, self::SUPPORTED_ENTITY_TYPES, true)) {
                $summary['failed']++;
                $results[] = [
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => $rawEntityType,
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'message' => "Unsupported entity_type [{$rawEntityType}].",
                ];

                continue;
            }

            // 1. Strict Idempotency + Cross-Institution Replay Check + Failed Retry Handling
            $existingOp = OfflineSyncOperation::where('client_mutation_id', $clientMutationId)->first();

            if ($existingOp) {
                if ($existingOp->institution_id !== null && $institutionId !== null && (int) $existingOp->institution_id !== (int) $institutionId) {
                    $summary['failed']++;
                    $results[] = [
                        'client_mutation_id' => $clientMutationId,
                        'entity_type' => $rawEntityType,
                        'status' => OfflineSyncOperation::STATUS_FAILED,
                        'message' => 'Mutation ID belongs to another institution and cannot be replayed.',
                    ];

                    continue;
                }

                if ($existingOp->status !== OfflineSyncOperation::STATUS_FAILED) {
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
            }

            try {
                $outcome = DB::transaction(function () use (
                    $existingOp,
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
                        'guardian_message' => $this->applyGuardianMessage($payload, $institutionId, $user),
                        'teaching_material' => $this->applyTeachingMaterial($payload, $operation, $institutionId, $user, $clientMutationId),
                        'syllabus_progress' => $this->applySyllabusProgress($payload, $operation, $institutionId, $user, $clientMutationId),
                        'teacher_attendance' => $this->applyTeacherAttendance($payload, $institutionId, $user),
                        'chat_message' => $this->applyChatMessage($payload, $institutionId, $user),
                        'student_leave' => $this->applyStudentLeave($payload, $institutionId, $user),
                        'student_notification_read' => $this->applyStudentNotificationRead($payload, $user),
                        'notice_read', 'study_progress_update', 'exam_prep_update' => [
                            'status' => OfflineSyncOperation::STATUS_APPLIED,
                            'entity_id' => isset($payload['id']) ? (int) $payload['id'] : null,
                            'conflict_id' => null,
                            'message' => 'Student offline activity synced.',
                        ],
                        default => [
                            'status' => OfflineSyncOperation::STATUS_FAILED,
                            'entity_id' => null,
                            'conflict_id' => null,
                            'message' => "Unsupported entity_type [{$entityType}].",
                        ],
                    };

                    if ($existingOp) {
                        $existingOp->update([
                            'entity_type' => $entityType,
                            'entity_id' => $applied['entity_id'] ?? null,
                            'payload' => $payload,
                            'status' => $applied['status'],
                            'retry_count' => (int) $existingOp->retry_count + 1,
                            'resolution_note' => $applied['message'] ?? null,
                            'synced_at' => now(),
                            'last_attempted_at' => now(),
                        ]);
                    } else {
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
                            'retry_count' => 0,
                            'resolution_note' => $applied['message'] ?? null,
                            'synced_at' => now(),
                            'last_attempted_at' => now(),
                        ]);
                    }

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
                Log::error('Offline sync mutation failed', [
                    'client_mutation_id' => $clientMutationId,
                    'institution_id' => $institutionId,
                    'user_id' => $user->id,
                    'actor_type' => $actorType,
                    'entity_type' => $entityType,
                    'error' => $e->getMessage(),
                ]);

                try {
                    if ($existingOp) {
                        $existingOp->update([
                            'status' => OfflineSyncOperation::STATUS_FAILED,
                            'retry_count' => (int) $existingOp->retry_count + 1,
                            'resolution_note' => 'Internal sync error (logged with mutation ID).',
                            'last_attempted_at' => now(),
                        ]);
                    } else {
                        OfflineSyncOperation::create([
                            'client_mutation_id' => $clientMutationId,
                            'institution_id' => $institutionId,
                            'user_id' => $user->id,
                            'actor_type' => $actorType,
                            'entity_type' => $entityType,
                            'operation' => $operation,
                            'client_updated_at' => $clientUpdatedAt,
                            'base_version_at' => $baseVersionAt,
                            'payload' => $payload,
                            'status' => OfflineSyncOperation::STATUS_FAILED,
                            'retry_count' => 0,
                            'resolution_note' => 'Internal sync error (logged with mutation ID).',
                            'synced_at' => now(),
                            'last_attempted_at' => now(),
                        ]);
                    }
                } catch (Throwable) {
                    // Never leak secondary persistence errors to client.
                }

                $summary['failed']++;
                $results[] = [
                    'client_mutation_id' => $clientMutationId,
                    'entity_type' => $entityType,
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'message' => 'অফলাইন ডেটা সিঙ্ক ব্যর্থ হয়েছে। অনুগ্রহ করে কিছুক্ষণ পর পুনরায় চেষ্টা করুন।',
                    'trace_id' => $clientMutationId,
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
        if ($conflict->status !== OfflineSyncConflict::STATUS_OPEN) {
            throw new \InvalidArgumentException('Only open conflicts can be resolved.');
        }

        if ($resolver->role !== 'super_admin' && $conflict->institution_id !== null && (int) $resolver->institution_id !== (int) $conflict->institution_id) {
            throw new \InvalidArgumentException('Resolver does not belong to the conflict institution.');
        }

        return DB::transaction(function () use ($conflict, $decision, $resolver, $note): OfflineSyncConflict {
            $previousStatus = $conflict->status;
            $institutionId = $conflict->institution_id;

            if ($decision === 'apply_client') {
                $client = $conflict->client_snapshot;
                $normalizedType = self::normalizeEntityType((string) $conflict->entity_type);

                if ($normalizedType === 'attendance' && $conflict->entity_id) {
                    $record = Attendance::where('institution_id', $institutionId)->find($conflict->entity_id);
                    if (! $record) {
                        throw new \InvalidArgumentException('Target attendance record does not belong to this institution.');
                    }
                    $record->update([
                        'status' => $client['status'] ?? $record->status,
                        'remarks' => $client['remarks'] ?? $record->remarks,
                    ]);
                } elseif ($normalizedType === 'homework' && $conflict->entity_id) {
                    $record = Homework::where('institution_id', $institutionId)->find($conflict->entity_id);
                    if (! $record) {
                        throw new \InvalidArgumentException('Target homework record does not belong to this institution.');
                    }
                    $record->update(array_intersect_key($client, array_flip([
                        'subject', 'title', 'description', 'due_date', 'total_marks', 'status',
                    ])));
                } elseif ($normalizedType === 'class_report' && $conflict->entity_id) {
                    $record = ClassReport::where('institution_id', $institutionId)->find($conflict->entity_id);
                    if (! $record) {
                        throw new \InvalidArgumentException('Target class report does not belong to this institution.');
                    }
                    $record->update(array_intersect_key($client, array_flip([
                        'topics_covered', 'homework_assigned', 'next_class_plan', 'remarks', 'present_count', 'absent_count',
                    ])));
                } elseif ($normalizedType === 'notice' && $conflict->entity_id) {
                    $record = Notice::where('institution_id', $institutionId)->find($conflict->entity_id);
                    if (! $record) {
                        throw new \InvalidArgumentException('Target notice record does not belong to this institution.');
                    }
                    $record->update(array_intersect_key($client, array_flip([
                        'title', 'content', 'audience',
                    ])));
                }

                $conflict->status = OfflineSyncConflict::STATUS_RESOLVED_APPLY_CLIENT;
            } else {
                $conflict->status = OfflineSyncConflict::STATUS_RESOLVED_KEEP_SERVER;
            }

            $conflict->resolution_note = $note;
            $conflict->resolved_by = $resolver->id;
            $conflict->resolved_at = now();
            $conflict->save();

            OfflineSyncConflictHistory::create([
                'institution_id' => $institutionId,
                'offline_sync_conflict_id' => $conflict->id,
                'action' => $conflict->status,
                'previous_status' => $previousStatus,
                'new_status' => $conflict->status,
                'acted_by_user_id' => $resolver->id,
                'note' => $note,
            ]);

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
    protected function applyNotice(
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
        $student = Student::where('user_id', $user->id)->first();

        if (! $student && $user->role !== 'student' && isset($payload['student_id'])) {
            $student = Student::where('institution_id', $institutionId)
                ->find((int) $payload['student_id']);
        }

        if (! $student) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Student profile not found for leave application.',
            ];
        }

        if ($user->role === 'student' && isset($payload['student_id']) && (int) $payload['student_id'] !== (int) $student->id) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Cannot submit leave application for another student.',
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

    private function applyStudentNotificationRead(array $payload, User $user): array
    {
        $notificationId = (int) ($payload['notification_id'] ?? 0);
        if ($notificationId > 0) {
            PushNotification::where('id', $notificationId)
                ->where('user_id', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $notificationId > 0 ? $notificationId : null,
            'message' => 'Notification read status synced.',
        ];
    }

    private function applyGuardianMessage(array $payload, ?int $institutionId, User $user): array
    {
        $studentId = (int) ($payload['student_id'] ?? 0);
        $messageText = trim((string) ($payload['message'] ?? ''));

        if ($studentId <= 0 || $messageText === '') {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Missing student_id or message for guardian_message.',
            ];
        }

        $student = Student::when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->find($studentId);

        if (! $student) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Student not found in this institution.',
            ];
        }

        $teacher = Teacher::where('user_id', $user->id)->first();
        $senderName = $teacher?->name ?? $user->name;
        $category = trim((string) ($payload['category'] ?? 'অভিভাবক যোগাযোগ'));
        $title = trim((string) ($payload['title'] ?? $category));

        $msg = StudentMessage::create([
            'institution_id' => $student->institution_id,
            'student_id' => $student->id,
            'sender_name' => $senderName,
            'sender_role' => 'teacher',
            'category' => $category,
            'title' => $title,
            'message' => $messageText,
            'sms_phone' => $student->guardian_phone,
            'is_read' => false,
        ]);

        $guardianUserIds = GuardianStudent::where('student_id', $student->id)
            ->where('status', 'approved')
            ->pluck('guardian_user_id');

        foreach ($guardianUserIds as $guardianUserId) {
            PushNotification::create([
                'institution_id' => $student->institution_id,
                'user_id' => $guardianUserId,
                'title' => "শিক্ষকের বার্তা ({$student->name})",
                'body' => "{$senderName}: {$messageText}",
                'type' => 'guardian_message',
                'data' => [
                    'student_message_id' => $msg->id,
                    'student_id' => $student->id,
                    'guardian_user_id' => $guardianUserId,
                    'category' => $category,
                ],
            ]);
        }

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $msg->id,
            'message' => 'Guardian message synced and delivered.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyTeachingMaterial(array $payload, string $operation, ?int $institutionId, User $user, string $clientMutationId): array
    {
        if (! $institutionId) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Institution context is required for teaching_material sync.',
            ];
        }

        $materialId = isset($payload['id']) && is_numeric($payload['id']) ? (int) $payload['id'] : null;

        if ($operation === 'delete' && $materialId) {
            $existing = TeachingMaterial::where('institution_id', $institutionId)->find($materialId);
            if (! $existing) {
                return [
                    'status' => OfflineSyncOperation::STATUS_APPLIED,
                    'entity_id' => $materialId,
                    'message' => 'Teaching material already deleted.',
                ];
            }
            if ($existing->file_path && Storage::disk('public')->exists($existing->file_path)) {
                Storage::disk('public')->delete($existing->file_path);
            }
            $existing->delete();

            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $materialId,
                'message' => 'Teaching material deleted.',
            ];
        }

        if ($operation === 'update' && $materialId) {
            $existing = TeachingMaterial::where('institution_id', $institutionId)->find($materialId);
            if (! $existing) {
                return [
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'entity_id' => $materialId,
                    'message' => 'Teaching material not found for update.',
                ];
            }
            $existing->update([
                'title' => trim((string) ($payload['title'] ?? $existing->title)),
                'subject_name' => trim((string) ($payload['subject_name'] ?? $payload['subject'] ?? $existing->subject_name)),
                'description' => trim((string) ($payload['description'] ?? $payload['notes'] ?? $existing->description ?? '')) ?: null,
                'academic_class_id' => isset($payload['academic_class_id']) ? (int) $payload['academic_class_id'] : $existing->academic_class_id,
            ]);

            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $existing->id,
                'message' => 'Teaching material updated.',
            ];
        }

        $existingByMutation = TeachingMaterial::where('client_mutation_id', $clientMutationId)
            ->where('institution_id', $institutionId)
            ->first();
        if ($existingByMutation) {
            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $existingByMutation->id,
                'message' => 'Teaching material already synced.',
            ];
        }

        $title = trim((string) ($payload['title'] ?? ''));
        $subjectName = trim((string) ($payload['subject_name'] ?? $payload['subject'] ?? ''));
        $type = in_array($payload['type'] ?? 'note', ['pdf', 'image', 'note'], true)
            ? (string) $payload['type']
            : 'note';

        if ($title === '' || $subjectName === '') {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'title and subject are required for teaching_material.',
            ];
        }

        $storedPath = null;
        $storedFileName = null;
        $storedMime = null;
        $storedSize = null;

        if ($type !== 'note') {
            $b64 = trim((string) ($payload['file_base64'] ?? ''));
            if ($b64 === '') {
                return [
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'entity_id' => null,
                    'message' => 'file_base64 is required for PDF/Image teaching materials.',
                ];
            }
            if (str_contains($b64, ',')) {
                $b64 = substr($b64, strpos($b64, ',') + 1);
            }
            $rawBytes = base64_decode($b64, true);
            if ($rawBytes === false || $rawBytes === '' || strlen($rawBytes) > TeachingMaterial::MAX_FILE_SIZE_BYTES) {
                return [
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'entity_id' => null,
                    'message' => 'Invalid or oversized file (> 10 MB) for teaching_material.',
                ];
            }

            $originalName = trim((string) ($payload['file_name'] ?? ($type === 'pdf' ? 'material.pdf' : 'material.jpg')));
            $ext = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
            if ($type === 'pdf') {
                if ($ext !== 'pdf' || ! str_starts_with($rawBytes, '%PDF')) {
                    return [
                        'status' => OfflineSyncOperation::STATUS_FAILED,
                        'entity_id' => null,
                        'message' => 'Only valid PDF files are accepted for pdf teaching_material.',
                    ];
                }
                $storedMime = 'application/pdf';
            } else {
                if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                    return [
                        'status' => OfflineSyncOperation::STATUS_FAILED,
                        'entity_id' => null,
                        'message' => 'Only valid image files (JPG, PNG, WebP, GIF) are accepted.',
                    ];
                }
                $storedMime = match ($ext) {
                    'png' => 'image/png',
                    'webp' => 'image/webp',
                    'gif' => 'image/gif',
                    default => 'image/jpeg',
                };
            }

            $safeBase = Str::slug(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'material';
            $storedName = $safeBase.'_'.Str::random(10).'.'.$ext;
            $storedPath = "teaching-materials/{$institutionId}/{$storedName}";
            Storage::disk('public')->put($storedPath, $rawBytes);

            if (! Storage::disk('public')->exists($storedPath)) {
                return [
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'entity_id' => null,
                    'message' => 'Failed to persist teaching_material file to storage.',
                ];
            }

            $storedFileName = basename($originalName);
            $storedSize = strlen($rawBytes);
        }

        $teacher = Teacher::where('user_id', $user->id)
            ->where('institution_id', $institutionId)
            ->first();

        $material = TeachingMaterial::create([
            'institution_id' => $institutionId,
            'teacher_id' => $teacher?->id,
            'academic_class_id' => isset($payload['academic_class_id']) ? (int) $payload['academic_class_id'] : null,
            'section_id' => isset($payload['section_id']) ? (int) $payload['section_id'] : null,
            'subject_name' => $subjectName,
            'title' => $title,
            'description' => trim((string) ($payload['description'] ?? $payload['notes'] ?? '')) ?: null,
            'type' => $type,
            'file_path' => $storedPath,
            'file_name' => $storedFileName,
            'mime_type' => $storedMime,
            'file_size' => $storedSize,
            'client_mutation_id' => $clientMutationId,
            'created_by' => $user->id,
        ]);

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $material->id,
            'message' => 'Teaching material synced and stored on server.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applySyllabusProgress(array $payload, string $operation, ?int $institutionId, User $user, string $clientMutationId): array
    {
        if (! $institutionId) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Institution context is required for syllabus_progress sync.',
            ];
        }

        $chapterId = isset($payload['id']) && is_numeric($payload['id']) ? (int) $payload['id'] : null;

        if ($operation === 'delete' && $chapterId) {
            $existing = SyllabusChapter::where('institution_id', $institutionId)->find($chapterId);
            if ($existing) {
                $existing->delete();
            }

            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $chapterId,
                'message' => 'Syllabus chapter deleted.',
            ];
        }

        $status = in_array($payload['status'] ?? '', SyllabusChapter::ALLOWED_STATUSES, true)
            ? (string) $payload['status']
            : SyllabusChapter::STATUS_PENDING;

        if ($operation === 'update' && $chapterId) {
            $existing = SyllabusChapter::where('institution_id', $institutionId)->find($chapterId);
            if (! $existing) {
                return [
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'entity_id' => $chapterId,
                    'message' => 'Syllabus chapter not found for update.',
                ];
            }

            $title = trim((string) ($payload['chapter_title'] ?? $payload['chapter'] ?? ''));
            $subject = trim((string) ($payload['subject_name'] ?? $payload['subject'] ?? ''));
            $existing->update([
                'chapter_title' => $title !== '' ? $title : $existing->chapter_title,
                'subject_name' => $subject !== '' ? $subject : $existing->subject_name,
                'status' => $status,
                'academic_class_id' => isset($payload['academic_class_id']) ? (int) $payload['academic_class_id'] : $existing->academic_class_id,
                'description' => array_key_exists('description', $payload)
                    ? (trim((string) ($payload['description'] ?? '')) ?: null)
                    : $existing->description,
            ]);

            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $existing->id,
                'message' => 'Syllabus chapter progress updated.',
            ];
        }

        $existingByMutation = SyllabusChapter::where('client_mutation_id', $clientMutationId)
            ->where('institution_id', $institutionId)
            ->first();
        if ($existingByMutation) {
            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $existingByMutation->id,
                'message' => 'Syllabus chapter already synced.',
            ];
        }

        $title = trim((string) ($payload['chapter_title'] ?? $payload['chapter'] ?? ''));
        $subject = trim((string) ($payload['subject_name'] ?? $payload['subject'] ?? ''));
        if ($title === '' || $subject === '') {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'chapter and subject are required for syllabus_progress.',
            ];
        }

        $teacher = Teacher::where('user_id', $user->id)
            ->where('institution_id', $institutionId)
            ->first();

        $chapter = SyllabusChapter::create([
            'institution_id' => $institutionId,
            'teacher_id' => $teacher?->id,
            'academic_class_id' => isset($payload['academic_class_id']) ? (int) $payload['academic_class_id'] : null,
            'subject_name' => $subject,
            'chapter_title' => $title,
            'description' => trim((string) ($payload['description'] ?? '')) ?: null,
            'status' => $status,
            'client_mutation_id' => $clientMutationId,
            'created_by' => $user->id,
        ]);

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $chapter->id,
            'message' => 'Syllabus chapter synced and stored on server.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyTeacherAttendance(array $payload, ?int $institutionId, User $user): array
    {
        if (! $institutionId) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Institution context is required for teacher_attendance sync.',
            ];
        }

        $teacher = Teacher::where('user_id', $user->id)
            ->where('institution_id', $institutionId)
            ->first();
        if (! $teacher) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Teacher profile not found for teacher_attendance sync.',
            ];
        }

        $action = (string) ($payload['action'] ?? (isset($payload['checked_out_at']) ? 'check_out' : 'check_in'));
        $moment = $this->parseTimestamp($payload['checked_out_at'] ?? $payload['checked_in_at'] ?? null) ?? Carbon::now();
        $dateStr = $moment->toDateString();

        $existing = Attendance::where('institution_id', $institutionId)
            ->where('teacher_id', $teacher->id)
            ->whereNull('student_id')
            ->whereDate('date', $dateStr)
            ->first();

        if ($action === 'check_out') {
            if (! $existing) {
                return [
                    'status' => OfflineSyncOperation::STATUS_FAILED,
                    'entity_id' => null,
                    'message' => 'No check-in record found to apply offline check-out.',
                ];
            }
            if ($existing->check_out_at === null) {
                $existing->update([
                    'check_out_at' => $moment,
                    'check_out_lat' => isset($payload['latitude']) ? (float) $payload['latitude'] : null,
                    'check_out_lng' => isset($payload['longitude']) ? (float) $payload['longitude'] : null,
                ]);
            }

            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $existing->id,
                'message' => 'Teacher offline check-out synced.',
            ];
        }

        if ($existing) {
            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $existing->id,
                'message' => 'Teacher check-in already recorded for this date.',
            ];
        }

        $institution = Institution::find($institutionId);
        $settings = is_array($institution?->id_card_settings) ? $institution->id_card_settings : [];
        $cutoffStr = is_string($settings['late_cutoff_time'] ?? null) && preg_match('/^\d{1,2}:\d{2}$/', $settings['late_cutoff_time'])
            ? $settings['late_cutoff_time']
            : '09:15';
        [$cutoffHour, $cutoffMin] = array_map('intval', explode(':', $cutoffStr));
        $cutoffMoment = $moment->copy()->setTime($cutoffHour, $cutoffMin, 0);

        $requestedStatus = (string) ($payload['status'] ?? 'auto');
        $status = $requestedStatus === 'auto'
            ? ($moment->greaterThan($cutoffMoment) ? 'late' : 'present')
            : (in_array($requestedStatus, ['present', 'late', 'leave'], true) ? $requestedStatus : 'present');

        $record = Attendance::create([
            'institution_id' => $institutionId,
            'student_id' => null,
            'teacher_id' => $teacher->id,
            'date' => $dateStr,
            'status' => $status,
            'check_in_at' => $status === 'leave' ? null : $moment,
            'check_in_method' => (string) ($payload['method'] ?? 'app'),
            'check_in_lat' => isset($payload['latitude']) ? (float) $payload['latitude'] : null,
            'check_in_lng' => isset($payload['longitude']) ? (float) $payload['longitude'] : null,
            'remarks' => 'অফলাইন আগমন সিঙ্ক: '.$moment->format('h:i:s A'),
        ]);

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $record->id,
            'message' => 'Teacher offline check-in synced.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyChatMessage(array $payload, ?int $institutionId, User $user): array
    {
        if (! $institutionId) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Institution context is required for chat_message sync.',
            ];
        }

        $receiverId = isset($payload['receiver_user_id']) ? (int) $payload['receiver_user_id'] : 0;
        $body = trim((string) ($payload['body'] ?? ''));
        if ($receiverId <= 0 || $body === '' || $receiverId === (int) $user->id) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Valid receiver_user_id and body are required for chat_message.',
            ];
        }

        $receiver = User::where('institution_id', $institutionId)->find($receiverId);
        if (! $receiver) {
            return [
                'status' => OfflineSyncOperation::STATUS_FAILED,
                'entity_id' => null,
                'message' => 'Receiver does not belong to this institution.',
            ];
        }

        $existing = InAppMessage::where('institution_id', $institutionId)
            ->where('sender_user_id', $user->id)
            ->where('receiver_user_id', $receiver->id)
            ->where('body', $body)
            ->where('created_at', '>=', now()->subSeconds(30))
            ->first();

        if ($existing) {
            return [
                'status' => OfflineSyncOperation::STATUS_APPLIED,
                'entity_id' => $existing->id,
                'message' => 'Chat message already synced.',
            ];
        }

        $msg = InAppMessage::create([
            'institution_id' => $institutionId,
            'sender_user_id' => $user->id,
            'receiver_user_id' => $receiver->id,
            'sender_name' => $user->name,
            'sender_role' => $user->role,
            'receiver_name' => $receiver->name,
            'receiver_role' => $receiver->role,
            'subject' => isset($payload['subject']) ? (string) $payload['subject'] : null,
            'body' => $body,
            'is_read' => false,
        ]);

        NotificationService::dispatchToUserIds(
            institutionId: $institutionId,
            userIds: [$receiver->id],
            title: "নতুন বার্তা: {$user->name}",
            body: mb_strimwidth($body, 0, 140, '...'),
            type: 'chat_message',
            data: [
                'message_id' => $msg->id,
                'sender_user_id' => $user->id,
                'sender_name' => $user->name,
                'sender_role' => $user->role,
            ],
        );

        return [
            'status' => OfflineSyncOperation::STATUS_APPLIED,
            'entity_id' => $msg->id,
            'message' => 'Offline chat message synced and delivered.',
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
