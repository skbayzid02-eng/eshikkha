<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Notice;
use App\Models\Student;
use App\Models\StudentMessage;
use App\Models\Teacher;
use App\Models\TeacherMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstitutionMessagingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');
    }

    public function test_can_send_student_report_with_video_attachment(): void
    {
        $institution = Institution::first();
        $admin = $this->getAdminUser($institution);
        $student = Student::where('institution_id', $institution->id)->first();

        $video = UploadedFile::fake()->create('class-clip.mp4', 2048, 'video/mp4');

        $response = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post("/institution/students/{$student->id}/send-report", [
                'title' => 'ক্লাস ভিডিও রিপোর্ট',
                'message' => 'আজকের ক্লাসের ভিডিও সংযুক্ত করা হলো।',
                'category' => 'দৈনিক অগ্রগতি রিপোর্ট',
                'attachment' => $video,
                'send_sms' => '1',
                'send_app' => '1',
            ]);

        $response->assertSessionHas('success');

        $message = StudentMessage::where('student_id', $student->id)->latest()->first();
        $this->assertNotNull($message);
        $this->assertSame('video', $message->attachment_type);
        $this->assertTrue($message->sent_via_sms);
        Storage::disk('public')->assertExists($message->attachment_path);
    }

    public function test_can_send_teacher_report_with_pdf_and_push_notification(): void
    {
        $institution = Institution::first();
        $admin = $this->getAdminUser($institution);
        $teacherUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'teacher',
        ]);
        $teacher = $this->getOrCreateTeacher($institution, $teacherUser->id);

        $pdf = UploadedFile::fake()->create('routine.pdf', 512, 'application/pdf');

        $response = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post("/institution/teachers/{$teacher->id}/send-report", [
                'title' => 'নতুন রুটিন PDF',
                'message' => 'অনুগ্রহ করে সংযুক্ত রুটিনটি দেখুন।',
                'category' => 'ক্লাস রুটিন / দায়িত্ব',
                'attachment' => $pdf,
                'send_sms' => '1',
                'send_app' => '1',
            ]);

        $response->assertSessionHas('success');

        $message = TeacherMessage::where('teacher_id', $teacher->id)->latest()->first();
        $this->assertNotNull($message);
        $this->assertSame('pdf', $message->attachment_type);
        $this->assertTrue($message->sent_via_sms);
        Storage::disk('public')->assertExists($message->attachment_path);

        $this->assertDatabaseHas('push_notifications', [
            'user_id' => $teacherUser->id,
            'title' => 'নতুন রুটিন PDF',
            'type' => 'teacher_report',
        ]);
    }

    public function test_can_send_notice_to_specific_student_and_specific_teacher_with_media(): void
    {
        $institution = Institution::first();
        $admin = $this->getAdminUser($institution);
        $student = Student::where('institution_id', $institution->id)->first();
        $teacher = $this->getOrCreateTeacher($institution);

        $image = UploadedFile::fake()->create('notice.jpg', 256, 'image/jpeg');
        $studentResponse = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post('/institution/notices', [
                'title' => 'নির্দিষ্ট শিক্ষার্থীর বিজ্ঞপ্তি',
                'content' => 'অভিভাবককে উপস্থিত থাকার অনুরোধ।',
                'audience' => 'specific_student',
                'student_id' => $student->id,
                'attachment' => $image,
                'send_sms' => '1',
            ]);

        $studentResponse->assertSessionHas('success');
        $studentNotice = Notice::where('title', 'নির্দিষ্ট শিক্ষার্থীর বিজ্ঞপ্তি')->first();
        $this->assertNotNull($studentNotice);
        $this->assertSame('student', $studentNotice->recipient_type);
        $this->assertSame($student->id, $studentNotice->recipient_id);
        $this->assertSame('image', $studentNotice->attachment_type);
        $this->assertDatabaseHas('student_messages', [
            'student_id' => $student->id,
            'title' => 'নির্দিষ্ট শিক্ষার্থীর বিজ্ঞপ্তি',
        ]);

        $video = UploadedFile::fake()->create('briefing.mp4', 1024, 'video/mp4');
        $teacherResponse = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post('/institution/notices', [
                'title' => 'নির্দিষ্ট শিক্ষকের ভিডিও বার্তা',
                'content' => 'ভিডিও নির্দেশনা অনুসরণ করুন।',
                'audience' => 'specific_teacher',
                'teacher_id' => $teacher->id,
                'attachment' => $video,
                'send_sms' => '1',
            ]);

        $teacherResponse->assertSessionHas('success');
        $teacherNotice = Notice::where('title', 'নির্দিষ্ট শিক্ষকের ভিডিও বার্তা')->first();
        $this->assertNotNull($teacherNotice);
        $this->assertSame('teacher', $teacherNotice->recipient_type);
        $this->assertSame($teacher->id, $teacherNotice->recipient_id);
        $this->assertSame('video', $teacherNotice->attachment_type);
        $this->assertDatabaseHas('teacher_messages', [
            'teacher_id' => $teacher->id,
            'title' => 'নির্দিষ্ট শিক্ষকের ভিডিও বার্তা',
        ]);
    }

    public function test_institution_pages_render_successfully(): void
    {
        $institution = Institution::first();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get('/institution/students')
            ->assertOk();

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get('/institution/teachers')
            ->assertOk();

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get('/institution/notices')
            ->assertOk();
    }

    private function getOrCreateTeacher(Institution $institution, ?int $userId = null): Teacher
    {
        $teacher = Teacher::where('institution_id', $institution->id)->first();

        if ($teacher) {
            if ($userId !== null) {
                $teacher->update(['user_id' => $userId]);
            }

            return $teacher;
        }

        return Teacher::create([
            'institution_id' => $institution->id,
            'user_id' => $userId,
            'employee_id' => 'EMP-TEST-01',
            'name' => 'টেস্ট শিক্ষক',
            'designation' => 'সহকারী শিক্ষক',
            'department' => 'গণিত',
            'phone' => '01700000099',
            'email' => 'teacher-test@eshikkha.test',
            'status' => 'active',
        ]);
    }

    private function getAdminUser(Institution $institution): User
    {
        return User::where('role', 'institution_admin')
            ->where('institution_id', $institution->id)
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
    }
}
