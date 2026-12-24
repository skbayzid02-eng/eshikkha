<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\GuardianStudent;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\PushNotification;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherClassNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_class_notice_crud_student_visibility_guardian_notification_and_offline_sync(): void
    {
        $inst = Institution::create([
            'name' => 'Notice Model School',
            'slug' => 'notice-model-school',
            'code' => 'NTC-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Mirpur',
            'phone' => '01700001200',
            'email' => 'ntc@example.com',
            'address' => 'Dhaka',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9']);
        $secA = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'Section A']);

        $teacherUser = User::create([
            'name' => 'Notice Teacher',
            'email' => 'ntc.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'EMP-NTC-1',
            'name' => 'Notice Teacher',
            'designation' => 'Lecturer',
            'department' => 'English',
            'phone' => '01711001201',
            'email' => 'ntc.teacher@example.com',
            'status' => 'active',
        ]);

        $studentUser = User::create([
            'name' => 'Notice Student',
            'email' => 'ntc.student@example.com',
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
            'name' => 'Notice Student',
            'admission_number' => 'NTC-ADM-1',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'Notice Guardian',
            'guardian_phone' => '01711111601',
            'status' => 'active',
        ]);

        $guardianUser = User::create([
            'name' => 'Notice Guardian',
            'email' => 'ntc.guardian@example.com',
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

        // 90, 91, 92, 93, 96, 97: Publish urgent class/section notice -> server published_at + Guardian notified
        $created = $this->postJson('/api/teacher/notices', [
            'title' => 'জরুরি পরীক্ষা সময়সূচি',
            'content' => 'আগামী রবিবার সকাল ৯টায় পদার্থবিজ্ঞান পরীক্ষা।',
            'category' => 'urgent',
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
        ]);

        $created->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('notice.category', 'urgent')
            ->assertJsonPath('notice.is_pinned', true)
            ->assertJsonPath('notice.recipient_type', 'section')
            ->assertJsonPath('notice.published_at', now()->toDateString());

        $noticeId = (int) $created->json('notice.id');

        // 96: Guardian received push notification
        $this->assertSame(
            1,
            PushNotification::where('user_id', $guardianUser->id)
                ->where('type', 'class_notice')
                ->count()
        );

        // 95: Student App sees the published notice
        Sanctum::actingAs($studentUser);
        $this->getJson('/api/student/notices')
            ->assertOk()
            ->assertJsonFragment(['title' => 'জরুরি পরীক্ষা সময়সূচি']);

        // 94: Teacher edits and deletes notice
        Sanctum::actingAs($teacherUser);
        $this->putJson('/api/teacher/notices/'.$noticeId, [
            'title' => 'পরীক্ষা সময়সূচি (হালনাগাদ)',
            'content' => 'সকাল ১০টায় শুরু হবে।',
            'category' => 'exam',
        ])->assertOk()
            ->assertJsonPath('notice.title', 'পরীক্ষা সময়সূচি (হালনাগাদ)')
            ->assertJsonPath('notice.category', 'exam');

        $this->deleteJson('/api/teacher/notices/'.$noticeId)->assertOk();
        $this->assertNull(Notice::find($noticeId));

        // 98 + Backend Sync Fix: Both 'notice' and legacy 'class_notice' sync cleanly via /api/teacher/sync/push
        $sync = $this->postJson('/api/teacher/sync/push', [
            'operations' => [
                [
                    'client_mutation_id' => 'mut-class-notice-001',
                    'entity_type' => 'class_notice',
                    'operation' => 'upsert',
                    'payload' => [
                        'title' => 'অফলাইন ক্লাস নোটিশ',
                        'content' => 'নেট ফিরলে সিঙ্ক হয়েছে।',
                        'audience' => 'students',
                    ],
                ],
            ],
        ]);
        $sync->assertOk()
            ->assertJsonPath('data.summary.applied', 1)
            ->assertJsonPath('data.results.0.status', 'applied');
    }
}
