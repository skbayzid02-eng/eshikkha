<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Homework;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\OfflineSyncConflict;
use App\Models\OfflineSyncOperation;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfflineFirstSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_teacher_offline_sync_pull_idempotent_push_and_conflict_preservation(): void
    {
        $teacher = Teacher::firstOrFail();
        $institution = Institution::findOrFail($teacher->institution_id);
        $teacherUser = $teacher->user ?? User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'teacher',
        ]);
        if (! $teacher->user_id) {
            $teacher->update(['user_id' => $teacherUser->id]);
        }

        $student = Student::where('institution_id', $institution->id)->firstOrFail();

        Sanctum::actingAs($teacherUser);

        // 1. Pull offline bundle
        $this->getJson('/api/teacher/sync/pull')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'server_timestamp',
                    'routines',
                    'students',
                    'homeworks',
                    'class_reports',
                    'notices',
                    'today_attendance',
                ],
            ]);

        // 2. Push offline homework + attendance
        $initialHomeworkCount = Homework::count();
        $today = now()->toDateString();

        $payload = [
            'operations' => [
                [
                    'client_mutation_id' => 't-hw-001',
                    'entity_type' => 'homework',
                    'operation' => 'create',
                    'client_updated_at' => now()->toIso8601String(),
                    'payload' => [
                        'academic_class_id' => $student->academic_class_id,
                        'section_id' => $student->section_id,
                        'subject' => 'গণিত',
                        'title' => 'অফলাইন অনুশীলনী ৪.১',
                        'description' => '১ থেকে ৫ নম্বর অঙ্ক সমাধান',
                    ],
                ],
                [
                    'client_mutation_id' => 't-att-001',
                    'entity_type' => 'attendance',
                    'operation' => 'upsert',
                    'client_updated_at' => now()->toIso8601String(),
                    'payload' => [
                        'student_id' => $student->id,
                        'date' => $today,
                        'status' => 'present',
                        'remarks' => 'অফলাইন হাজিরা',
                    ],
                ],
            ],
        ];

        $this->postJson('/api/teacher/sync/push', $payload)
            ->assertOk()
            ->assertJsonPath('data.summary.applied', 2)
            ->assertJsonPath('data.summary.duplicate', 0);

        $this->assertSame($initialHomeworkCount + 1, Homework::count());

        // 3. Re-pushing exact same client_mutation_id is safely deduplicated (zero duplicates)
        $this->postJson('/api/teacher/sync/push', $payload)
            ->assertOk()
            ->assertJsonPath('data.summary.applied', 0)
            ->assertJsonPath('data.summary.duplicate', 2);

        $this->assertSame($initialHomeworkCount + 1, Homework::count());

        // 4. Conflict preservation: another device updates attendance AFTER client's base_version_at
        $staleBase = now()->subMinutes(10)->toIso8601String();
        $attendance = Attendance::where('student_id', $student->id)->whereDate('date', $today)->firstOrFail();
        $attendance->update(['status' => 'absent', 'remarks' => 'সার্ভার আপডেট']);

        $conflictRes = $this->postJson('/api/teacher/sync/push', [
            'operations' => [
                [
                    'client_mutation_id' => 't-att-conflict-002',
                    'entity_type' => 'attendance',
                    'operation' => 'upsert',
                    'base_version_at' => $staleBase,
                    'client_updated_at' => now()->toIso8601String(),
                    'payload' => [
                        'student_id' => $student->id,
                        'date' => $today,
                        'status' => 'late',
                        'remarks' => 'অফলাইন বিলম্বিত',
                    ],
                ],
            ],
        ])->assertOk();

        $conflictRes->assertJsonPath('data.summary.conflicts', 1);
        $conflictRes->assertJsonPath('data.results.0.status', OfflineSyncOperation::STATUS_CONFLICT_PRESERVED);

        // Server record stays intact AND conflict snapshot is preserved for zero data loss
        $attendance->refresh();
        $this->assertSame('absent', $attendance->status);

        $conflict = OfflineSyncConflict::where('client_mutation_id', 't-att-conflict-002')->firstOrFail();
        $this->assertSame(OfflineSyncConflict::STATUS_OPEN, $conflict->status);
        $this->assertSame('absent', $conflict->server_snapshot['status']);
        $this->assertSame('late', $conflict->client_snapshot['status']);
    }

    public function test_student_offline_sync_pull_and_idempotent_submission(): void
    {
        $institution = Institution::where('status', 'active')->firstOrFail();
        $student = Student::where('institution_id', $institution->id)->firstOrFail();
        $studentUser = $student->user ?? User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'student',
        ]);
        if (! $student->user_id) {
            $student->update(['user_id' => $studentUser->id]);
        }

        $homework = Homework::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $student->academic_class_id,
            'section_id' => $student->section_id,
            'subject' => 'বিজ্ঞান',
            'title' => 'অধ্যায় ২ প্রশ্নোত্তর',
            'description' => 'খাতায় লিখে জমা দাও',
            'assigned_date' => now()->toDateString(),
            'due_date' => now()->addDays(2)->toDateString(),
            'status' => 'pending',
        ]);

        Sanctum::actingAs($studentUser);

        $this->getJson('/api/student/sync/pull')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'server_timestamp',
                    'routines',
                    'homeworks',
                    'class_reports',
                    'notices',
                    'attendance',
                    'textbooks',
                ],
            ]);

        $initialLeaveCount = StudentLeave::count();
        $ops = [
            'operations' => [
                [
                    'client_mutation_id' => 's-hw-sub-001',
                    'entity_type' => 'homework_submission',
                    'payload' => ['homework_id' => $homework->id],
                ],
                [
                    'client_mutation_id' => 's-leave-001',
                    'entity_type' => 'student_leave',
                    'payload' => [
                        'leave_type' => 'sick',
                        'title' => 'জ্বরের কারণে ছুটি',
                        'start_date' => now()->toDateString(),
                        'end_date' => now()->addDay()->toDateString(),
                        'reason' => 'অফলাইন থেকে আবেদন',
                    ],
                ],
            ],
        ];

        $this->postJson('/api/student/sync/push', $ops)
            ->assertOk()
            ->assertJsonPath('data.summary.applied', 2);

        $homework->refresh();
        $this->assertSame('submitted', $homework->status);
        $this->assertSame($initialLeaveCount + 1, StudentLeave::count());

        // Duplicate push does not create a second leave application
        $this->postJson('/api/student/sync/push', $ops)
            ->assertOk()
            ->assertJsonPath('data.summary.duplicate', 2);
        $this->assertSame($initialLeaveCount + 1, StudentLeave::count());
    }

    public function test_institution_admin_offline_sync_and_conflict_resolution_without_data_loss(): void
    {
        $institution = Institution::where('status', 'active')
            ->whereNotNull('portal_token')
            ->firstOrFail();

        $admin = User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);

        $student = Student::where('institution_id', $institution->id)->firstOrFail();
        $today = now()->toDateString();

        // 1. Bundle endpoint works
        $this->actingAs($admin)
            ->getJson(route('institution.offline-sync.bundle'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['server_timestamp', 'routines', 'homeworks', 'notices', 'open_conflicts']]);

        // 2. Push offline notice + create an attendance conflict
        Attendance::where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->whereDate('date', $today)
            ->delete();

        $attendance = Attendance::create([
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'date' => $today,
            'status' => 'present',
            'remarks' => 'সার্ভার রেকর্ড',
        ]);

        $initialNotices = Notice::count();
        $this->actingAs($admin)
            ->postJson(route('institution.offline-sync.push'), [
                'operations' => [
                    [
                        'client_mutation_id' => 'adm-notice-001',
                        'entity_type' => 'notice',
                        'operation' => 'create',
                        'payload' => [
                            'title' => 'অফলাইন জরুরি নোটিশ',
                            'content' => 'আগামীকাল ক্লাস সকাল ৯টায় শুরু হবে।',
                            'audience' => 'all',
                        ],
                    ],
                    [
                        'client_mutation_id' => 'adm-att-conflict-001',
                        'entity_type' => 'attendance',
                        'operation' => 'upsert',
                        'base_version_at' => now()->subMinutes(15)->toIso8601String(),
                        'payload' => [
                            'student_id' => $student->id,
                            'date' => $today,
                            'status' => 'absent',
                            'remarks' => 'অফলাইন হাজিরা সংশোধন',
                        ],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.applied', 1)
            ->assertJsonPath('data.summary.conflicts', 1);

        $this->assertSame($initialNotices + 1, Notice::count());

        // 3. Admin lists open conflict and resolves it by applying the preserved offline data
        $conflict = OfflineSyncConflict::where('client_mutation_id', 'adm-att-conflict-001')->firstOrFail();

        $this->actingAs($admin)
            ->getJson(route('institution.offline-sync.conflicts'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->postJson(route('institution.offline-sync.conflicts.resolve', $conflict->id), [
                'decision' => 'apply_client',
                'note' => 'অফলাইন সংশোধন গৃহীত',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', OfflineSyncConflict::STATUS_RESOLVED_APPLY_CLIENT);

        $attendance->refresh();
        $this->assertSame('absent', $attendance->status);
        $this->assertSame('অফলাইন হাজিরা সংশোধন', $attendance->remarks);
    }
}
