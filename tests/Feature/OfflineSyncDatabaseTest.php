<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Homework;
use App\Models\Institution;
use App\Models\OfflineSyncConflict;
use App\Models\PushNotification;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfflineSyncDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private function createStudentFixture(): array
    {
        $institution = Institution::create([
            'name' => 'Sync Test School',
            'slug' => 'sync-test-school',
            'code' => 'SYNC-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Mirpur',
            'phone' => '01700000100',
            'email' => 'sync@example.com',
            'address' => 'Dhaka',
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 9',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'Section A',
        ]);

        $user = User::create([
            'name' => 'Sync Student',
            'email' => 'sync.student@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $institution->id,
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $user->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Sync Student',
            'admission_number' => 'SYNC-ADM-1',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'Guardian Sync',
            'guardian_phone' => '01711000001',
            'status' => 'active',
        ]);

        return [$institution, $class, $section, $user, $student];
    }

    public function test_idempotent_unique_mutation_id_prevents_duplicate_sync(): void
    {
        [, , , $user, $student] = $this->createStudentFixture();
        Sanctum::actingAs($user);

        $op = [
            'client_mutation_id' => 'mut-leave-unique-001',
            'entity_type' => 'student_leave',
            'operation' => 'create',
            'payload' => [
                'title' => 'Fever Leave',
                'start_date' => now()->toDateString(),
                'end_date' => now()->addDay()->toDateString(),
                'reason' => 'High fever',
            ],
        ];

        // First push applies
        $first = $this->postJson('/api/student/sync/push', ['operations' => [$op]]);
        $first->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.applied', 1)
            ->assertJsonPath('data.results.0.status', 'applied');

        // Second push with same client_mutation_id is safely deduplicated
        $second = $this->postJson('/api/student/sync/push', ['operations' => [$op]]);
        $second->assertOk()
            ->assertJsonPath('data.summary.duplicate', 1)
            ->assertJsonPath('data.summary.applied', 0)
            ->assertJsonPath('data.results.0.status', 'duplicate');

        $this->assertSame(1, StudentLeave::where('student_id', $student->id)->count());
    }

    public function test_mixed_offline_queue_reports_failed_and_applied_statuses_reliably(): void
    {
        [$institution, , , $user] = $this->createStudentFixture();
        Sanctum::actingAs($user);

        $notification = PushNotification::create([
            'institution_id' => $institution->id,
            'user_id' => $user->id,
            'title' => 'Class Notice',
            'body' => 'Tomorrow is sports day.',
            'type' => 'notice',
        ]);

        $resp = $this->postJson('/api/student/sync/push', [
            'operations' => [
                [
                    'client_mutation_id' => 'mut-notif-read-001',
                    'entity_type' => 'student_notification_read',
                    'operation' => 'upsert',
                    'payload' => ['notification_id' => $notification->id],
                ],
                [
                    'client_mutation_id' => 'mut-hw-missing-999',
                    'entity_type' => 'homework_submission',
                    'operation' => 'upsert',
                    'payload' => ['homework_id' => 999999],
                ],
            ],
        ]);

        $resp->assertOk()
            ->assertJsonPath('data.summary.applied', 1)
            ->assertJsonPath('data.summary.failed', 1)
            ->assertJsonPath('data.results.0.status', 'applied')
            ->assertJsonPath('data.results.1.status', 'failed');

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_concurrent_homework_submission_preserves_sync_conflict(): void
    {
        [$institution, $class, $section, $user] = $this->createStudentFixture();
        Sanctum::actingAs($user);

        $homework = Homework::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'subject' => 'Physics',
            'title' => 'Chapter 3 Lab',
            'description' => 'Submit lab report',
            'due_date' => now()->addDays(2)->toDateString(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $resp = $this->postJson('/api/student/sync/push', [
            'operations' => [
                [
                    'client_mutation_id' => 'mut-hw-conflict-001',
                    'entity_type' => 'homework_submission',
                    'operation' => 'upsert',
                    'base_version_at' => now()->subHours(3)->toIso8601String(),
                    'payload' => [
                        'homework_id' => $homework->id,
                        'note' => 'Offline revision',
                    ],
                ],
            ],
        ]);

        $resp->assertOk()
            ->assertJsonPath('data.summary.conflicts', 1)
            ->assertJsonPath('data.results.0.status', 'conflict_preserved');

        $this->assertNotNull($resp->json('data.results.0.conflict_id'));
        $this->assertSame(1, OfflineSyncConflict::where('client_mutation_id', 'mut-hw-conflict-001')->count());
    }
}
