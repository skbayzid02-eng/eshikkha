<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\GuardianStudent;
use App\Models\Institution;
use App\Models\PushNotification;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentMessage;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherGuardianCommunicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_guardian_messaging_api_push_notification_read_status_dedup_and_offline_sync(): void
    {
        $inst = Institution::create([
            'name' => 'Guardian Comm School',
            'slug' => 'guardian-comm-school',
            'code' => 'GCM-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Uttara',
            'phone' => '01700001100',
            'email' => 'gcm@example.com',
            'address' => 'Dhaka',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9']);
        $secA = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'Section A']);

        $teacherUser = User::create([
            'name' => 'Comm Teacher',
            'email' => 'comm.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'EMP-GCM-1',
            'name' => 'Comm Teacher',
            'designation' => 'Lecturer',
            'department' => 'Bangla',
            'phone' => '01711001101',
            'email' => 'comm.teacher@example.com',
            'status' => 'active',
        ]);

        $studentUser = User::create([
            'name' => 'Comm Student',
            'email' => 'comm.student@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $student = Student::create([
            'institution_id' => $inst->id,
            'user_id' => $studentUser->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'name' => 'Comm Student',
            'admission_number' => 'GCM-ADM-1',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'Real Guardian',
            'guardian_phone' => '01711111501',
            'status' => 'active',
        ]);

        $guardianUser = User::create([
            'name' => 'Real Guardian',
            'email' => 'real.guardian@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'guardian',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        GuardianStudent::create([
            'guardian_user_id' => $guardianUser->id,
            'student_id' => $student->id,
            'relationship' => 'father',
            'status' => 'approved',
        ]);

        Sanctum::actingAs($teacherUser);

        // 1. Send real Guardian message -> 201 delivered + PushNotification to real Guardian User ID
        $sent = $this->postJson('/api/teacher/guardian-messages', [
            'student_id' => $student->id,
            'category' => 'চমৎকার অগ্রগতি',
            'message' => 'আপনার সন্তান আজ ক্লাস টেস্টে প্রথম হয়েছে।',
        ]);
        $sent->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message_record.status', 'delivered')
            ->assertJsonPath('guardian_user_ids.0', $guardianUser->id);

        $msgId = (int) $sent->json('message_record.id');

        $this->assertSame(
            1,
            PushNotification::where('user_id', $guardianUser->id)
                ->where('type', 'guardian_message')
                ->count()
        );

        // 2. Duplicate message within 5 min -> blocked with 409
        $this->postJson('/api/teacher/guardian-messages', [
            'student_id' => $student->id,
            'category' => 'চমৎকার অগ্রগতি',
            'message' => 'আপনার সন্তান আজ ক্লাস টেস্টে প্রথম হয়েছে।',
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_message');

        // 3. Guardian App sees message & marks it as read -> Teacher sees status='read'
        Sanctum::actingAs($guardianUser);
        $this->getJson('/api/guardian/children/'.$student->id.'/messages')
            ->assertOk()
            ->assertJsonPath('success', true);

        StudentMessage::where('id', $msgId)->update(['is_read' => true]);

        Sanctum::actingAs($teacherUser);
        $this->getJson('/api/teacher/guardian-messages?student_id='.$student->id)
            ->assertOk()
            ->assertJsonPath('messages.0.status', 'read');

        // 4. Offline Sync push supports guardian_message entity_type idempotently
        $sync = $this->postJson('/api/teacher/sync/push', [
            'operations' => [
                [
                    'client_mutation_id' => 'mut-gm-offline-001',
                    'entity_type' => 'guardian_message',
                    'operation' => 'upsert',
                    'payload' => [
                        'student_id' => $student->id,
                        'category' => 'হোমওয়ার্ক অসম্পূর্ণ',
                        'message' => 'অফলাইন থেকে পাঠানো অভিভাবক বার্তা।',
                    ],
                ],
            ],
        ]);
        $sync->assertOk()
            ->assertJsonPath('data.summary.applied', 1)
            ->assertJsonPath('data.results.0.status', 'applied');

        $this->assertSame(2, StudentMessage::where('student_id', $student->id)->count());
        $this->assertSame(
            2,
            PushNotification::where('user_id', $guardianUser->id)
                ->where('type', 'guardian_message')
                ->count()
        );
    }
}
