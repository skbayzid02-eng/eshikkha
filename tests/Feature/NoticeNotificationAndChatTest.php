<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class NoticeNotificationAndChatTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{institution: Institution, classA: AcademicClass, classB: AcademicClass, teacherUser: User, studentUser: User, student: Student, guardianUser: User}
     */
    private function createCommunicationFixture(): array
    {
        $institution = Institution::create([
            'name' => 'Rangpur Zilla School',
            'slug' => 'rangpur-zilla-school-'.uniqid(),
            'code' => 'RZS-601',
            'eiin' => '127372',
            'type' => 'govt_high_school',
            'phone' => '01719000111',
            'email' => 'info@rzs.edu.bd',
            'address' => 'Rangpur',
            'district' => 'Rangpur',
            'division' => 'Rangpur',
            'status' => 'active',
            'student_app_enabled' => true,
        ]);

        $classA = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'group' => 'science',
            'medium' => 'bangla',
        ]);

        $classB = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 10',
            'numeric_level' => 10,
            'group' => 'science',
            'medium' => 'bangla',
        ]);

        $sectionA = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $classA->id,
            'name' => 'Teesta',
            'shift' => 'morning',
            'room_number' => 'Room 201',
        ]);

        $teacherUser = User::create([
            'institution_id' => $institution->id,
            'name' => 'Md. Mahmudul Islam',
            'email' => 'teacher@rzs.edu.bd',
            'password' => Hash::make('password123'),
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $studentUser = User::create([
            'institution_id' => $institution->id,
            'name' => 'Farzana Akter',
            'email' => 'farzana@rzs.edu.bd',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $studentUser->id,
            'academic_class_id' => $classA->id,
            'section_id' => $sectionA->id,
            'name' => 'Farzana Akter',
            'roll_number' => '2',
            'admission_number' => 'RZS-ADM-2026-002',
            'gender' => 'female',
            'guardian_name' => 'Rezaul Karim',
            'guardian_phone' => '01719112233',
            'status' => 'active',
        ]);

        $guardianUser = User::create([
            'institution_id' => $institution->id,
            'name' => 'Rezaul Karim',
            'email' => 'rezaul@guardian.edu.bd',
            'phone' => '01719112233',
            'password' => Hash::make('password123'),
            'role' => 'guardian',
            'status' => 'active',
        ]);

        return [
            'institution' => $institution,
            'classA' => $classA,
            'classB' => $classB,
            'teacherUser' => $teacherUser,
            'studentUser' => $studentUser,
            'student' => $student,
            'guardianUser' => $guardianUser,
        ];
    }

    public function test_class_wise_notices_fcm_device_token_and_guardian_empty_notifications(): void
    {
        $f = $this->createCommunicationFixture();

        // Notice for Class 9 (should be visible to student)
        Notice::create([
            'institution_id' => $f['institution']->id,
            'title' => 'Class 9 Lab Notice',
            'content' => 'Bring lab notebook tomorrow.',
            'audience' => 'students',
            'recipient_type' => 'class',
            'recipient_id' => $f['classA']->id,
            'published_at' => now()->toDateString(),
        ]);

        // Notice for Class 10 ONLY (must NOT appear for Class 9 student)
        Notice::create([
            'institution_id' => $f['institution']->id,
            'title' => 'Class 10 SSC Form Fillup',
            'content' => 'Class 10 only.',
            'audience' => 'students',
            'recipient_type' => 'class',
            'recipient_id' => $f['classB']->id,
            'published_at' => now()->toDateString(),
        ]);

        $this->actingAs($f['studentUser'], 'sanctum');

        // 64: Class-wise notices return Class 9 notice and exclude Class 10 notice
        $noticeRes = $this->getJson('/api/student/notices')->assertStatus(200);
        $titles = collect($noticeRes->json('notices'))->pluck('title')->all();
        $this->assertContains('Class 9 Lab Notice', $titles);
        $this->assertNotContains('Class 10 SSC Form Fillup', $titles);

        // 63: Device token registration stores token & returns fcm_enabled boolean
        $this->postJson('/api/student/device-token', [
            'device_token' => 'fcm-test-token-abc123',
            'platform' => 'android',
        ])->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['fcm_enabled']);

        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $f['studentUser']->id,
            'device_token' => 'fcm-test-token-abc123',
        ]);

        // 60 & 61: Guardian with zero notifications receives empty data [] (no demo data)
        $this->actingAs($f['guardianUser'], 'sanctum');
        $this->getJson('/api/guardian/notifications')
            ->assertStatus(200)
            ->assertJsonPath('notifications.data', []);
    }

    public function test_teacher_student_two_way_chat_and_real_unread_message_count(): void
    {
        $f = $this->createCommunicationFixture();

        // 66: Teacher sends message to Student
        $this->actingAs($f['teacherUser'], 'sanctum');
        $this->postJson('/api/teacher/chat/messages', [
            'receiver_user_id' => $f['studentUser']->id,
            'subject' => 'Physics Homework',
            'body' => 'Please review chapter 4 before Sunday.',
        ])->assertStatus(200)
            ->assertJsonPath('success', true);

        // 67: Student checks notifications -> exact unread_chat_count = 1
        $this->actingAs($f['studentUser'], 'sanctum');
        $this->getJson('/api/student/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_chat_count', 1);

        // 66 & 67: Student opens chat with Teacher -> receives message & marks read -> unread_chat_count becomes 0
        $this->getJson("/api/student/chat/messages/{$f['teacherUser']->id}")
            ->assertStatus(200)
            ->assertJsonPath('messages.0.body', 'Please review chapter 4 before Sunday.');

        $this->getJson('/api/student/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_chat_count', 0);

        // 66: Student replies back to Teacher
        $this->postJson('/api/student/chat/messages', [
            'receiver_user_id' => $f['teacherUser']->id,
            'body' => 'Thank you sir, I will prepare it.',
        ])->assertStatus(200)
            ->assertJsonPath('success', true);

        // 67: Teacher sees unread_chat_count = 1
        $this->actingAs($f['teacherUser'], 'sanctum');
        $this->getJson('/api/teacher/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_chat_count', 1);
    }
}
