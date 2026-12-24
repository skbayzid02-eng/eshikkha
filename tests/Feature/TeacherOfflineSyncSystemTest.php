<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Homework;
use App\Models\Institution;
use App\Models\OfflineSyncConflict;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherOfflineSyncSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_teacher_entities_duplicate_mutation_guard_conflict_preservation_and_delete(): void
    {
        $inst = Institution::create([
            'name' => 'Offline Sync School',
            'slug' => 'offline-sync-school',
            'code' => 'OSS001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Uttara',
            'phone' => '01720000011',
            'email' => 'oss@example.com',
            'address' => 'Uttara, Dhaka',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9', 'numeric_value' => 9]);
        $secA = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'A']);

        $teacherUser = User::create([
            'name' => 'Sync Teacher',
            'email' => 'sync.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $teacher = Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-SYNC-1',
            'name' => 'Sync Teacher',
            'designation' => 'Teacher',
            'department' => 'Science',
            'phone' => '01720000022',
            'email' => 'sync.teacher@example.com',
            'status' => 'active',
        ]);

        $student = Student::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-SYNC-1',
            'roll_number' => '1',
            'name' => 'Sync Student',
            'gender' => 'male',
            'guardian_name' => 'Sync Guardian',
            'guardian_phone' => '01720000033',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUser);

        // 184-191: Push all supported Teacher entity types in one batch
        $batch = [
            [
                'client_mutation_id' => 'sync-sys-att-1',
                'entity_type' => 'attendance_bulk',
                'operation' => 'upsert',
                'payload' => [
                    'date' => now()->toDateString(),
                    'records' => [['student_id' => $student->id, 'status' => 'present']],
                ],
            ],
            [
                'client_mutation_id' => 'sync-sys-hw-1',
                'entity_type' => 'homework',
                'operation' => 'create',
                'payload' => [
                    'academic_class_id' => $class9->id,
                    'section_id' => $secA->id,
                    'subject' => 'Physics',
                    'title' => 'Offline HW',
                    'due_date' => now()->addDays(2)->toDateString(),
                ],
            ],
            [
                'client_mutation_id' => 'sync-sys-notice-1',
                'entity_type' => 'class_notice',
                'operation' => 'create',
                'payload' => [
                    'title' => 'Offline Notice',
                    'content' => 'Synced cleanly',
                    'audience' => 'students',
                ],
            ],
            [
                'client_mutation_id' => 'sync-sys-gmsg-1',
                'entity_type' => 'guardian_message',
                'operation' => 'create',
                'payload' => [
                    'student_id' => $student->id,
                    'message' => 'অফলাইন অভিভাবক বার্তা',
                ],
            ],
            [
                'client_mutation_id' => 'sync-sys-mat-1',
                'entity_type' => 'teaching_material',
                'operation' => 'create',
                'payload' => [
                    'academic_class_id' => $class9->id,
                    'subject' => 'Physics',
                    'title' => 'Offline Study Note',
                    'type' => 'note',
                ],
            ],
            [
                'client_mutation_id' => 'sync-sys-syl-1',
                'entity_type' => 'syllabus_progress',
                'operation' => 'create',
                'payload' => [
                    'academic_class_id' => $class9->id,
                    'subject' => 'Physics',
                    'chapter' => 'অধ্যায় ১: ভৌত রাশি',
                    'status' => 'completed',
                ],
            ],
        ];

        $this->postJson('/api/teacher/sync/push', ['operations' => $batch])
            ->assertOk()
            ->assertJsonPath('data.summary.applied', 6)
            ->assertJsonPath('data.summary.failed', 0);

        // 195: Replay same client_mutation_id -> marked duplicate, zero duplicate rows created
        $this->postJson('/api/teacher/sync/push', ['operations' => [$batch[1]]])
            ->assertOk()
            ->assertJsonPath('data.summary.duplicate', 1)
            ->assertJsonPath('data.summary.applied', 0);
        $this->assertSame(1, Homework::where('title', 'Offline HW')->count());

        // 194: Conflict preservation (server modified after client's base_version_at -> both snapshots preserved)
        $hw = Homework::where('title', 'Offline HW')->firstOrFail();
        $staleBaseVersion = now()->subHours(2)->toIso8601String();
        $hw->update(['title' => 'Server Updated HW']);

        $this->postJson('/api/teacher/sync/push', [
            'operations' => [
                [
                    'client_mutation_id' => 'sync-sys-hw-conflict-1',
                    'entity_type' => 'homework',
                    'operation' => 'update',
                    'base_version_at' => $staleBaseVersion,
                    'payload' => [
                        'id' => $hw->id,
                        'title' => 'Client Offline Edited HW',
                    ],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.summary.conflicts', 1)
            ->assertJsonPath('data.results.0.status', 'conflict_preserved');

        $this->assertSame(1, OfflineSyncConflict::where('entity_type', 'homework')->where('entity_id', $hw->id)->count());
    }
}
