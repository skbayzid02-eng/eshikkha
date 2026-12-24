<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UnifiedComplaintBoxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_institution_admin_can_submit_complaint_with_image_and_video_to_super_admin_and_see_resolution(): void
    {
        Storage::fake('public');

        $institution = Institution::firstOrFail();
        $admin = User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);

        $superAdmin = User::where('role', 'super_admin')->first()
            ?? User::factory()->create(['role' => 'super_admin']);

        // 1. Institution complaint page shows official support phone & email
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.complaints'))
            ->assertOk()
            ->assertSee('01405242920')
            ->assertSee('skbayzid02@gmail.com');

        // 2. Submit complaint with image + video attachments
        $image = UploadedFile::fake()->create('error-screen.png', 120, 'image/png');
        $video = UploadedFile::fake()->create('issue-demo.mp4', 500, 'video/mp4');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.complaints.store'), [
                'problem_area' => 'ফি ও অ্যাকাউন্টস হিসাবরক্ষণ',
                'category' => 'technical',
                'priority' => 'high',
                'subject' => 'রসিদ প্রিন্ট বাটন কাজ করছে না',
                'description' => 'ফি কালেকশন করার পর রসিদ প্রিন্ট করতে গেলে সমস্যা হচ্ছে।',
                'phone' => '01712345678',
                'attachments' => [$image, $video],
            ])
            ->assertRedirect(route('institution.complaints'));

        $complaint = Complaint::where('institution_id', $institution->id)
            ->where('subject', 'রসিদ প্রিন্ট বাটন কাজ করছে না')
            ->firstOrFail();

        $this->assertSame('institution', $complaint->complainant_type);
        $this->assertSame('ফি ও অ্যাকাউন্টস হিসাবরক্ষণ', $complaint->problem_area);
        $attachments = $complaint->normalizedAttachments();
        $this->assertCount(2, $attachments);
        $this->assertSame('image', $attachments[0]['type']);
        $this->assertSame('video', $attachments[1]['type']);
        Storage::disk('public')->assertExists($attachments[0]['path']);
        Storage::disk('public')->assertExists($attachments[1]['path']);

        // 3. Super Admin Panel displays the complaint, helpline contact, image & video player
        $this->actingAs($superAdmin)
            ->get(route('super-admin.complaints'))
            ->assertOk()
            ->assertSee('01405242920')
            ->assertSee('skbayzid02@gmail.com')
            ->assertSee($complaint->ticket_no)
            ->assertSee('2 ফাইল/মিডিয়া');

        $this->actingAs($superAdmin)
            ->get(route('super-admin.complaints.show', $complaint))
            ->assertOk()
            ->assertSee('ফি ও অ্যাকাউন্টস হিসাবরক্ষণ')
            ->assertSee('error-screen.png')
            ->assertSee('issue-demo.mp4')
            ->assertSee('<video controls', false);

        // 4. Super Admin resolves the complaint -> Institution Admin sees the resolution
        $this->actingAs($superAdmin)
            ->post(route('super-admin.complaints.resolve', $complaint), [
                'resolution_summary' => 'প্রিন্ট টেমপ্লেট আপডেট করে সমস্যা সমাধান করা হয়েছে।',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.complaints'))
            ->assertOk()
            ->assertSee('প্রিন্ট টেমপ্লেট আপডেট করে সমস্যা সমাধান করা হয়েছে।');
    }

    public function test_teacher_and_student_apps_can_submit_complaints_with_base64_media_and_receive_support_contact(): void
    {
        Storage::fake('public');

        $institution = Institution::firstOrFail();
        $teacherUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'teacher',
        ]);
        $studentUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'student',
        ]);

        $fakeImageBase64 = 'data:image/png;base64,'.base64_encode('fake-png-binary-content');
        $fakeVideoBase64 = 'data:video/mp4;base64,'.base64_encode('fake-mp4-binary-content');

        // Teacher App submits complaint with base64 image
        Sanctum::actingAs($teacherUser);
        $this->postJson('/api/teacher/complaints', [
            'problem_area' => 'হাজিরা ও QR স্ক্যানিং',
            'category' => 'app_issue',
            'priority' => 'urgent',
            'subject' => 'QR স্ক্যানার চালু হচ্ছে না',
            'description' => 'শিক্ষক অ্যাপে QR স্ক্যান করতে গেলে ব্ল্যাঙ্ক স্ক্রিন আসে।',
            'attachments_base64' => [
                ['name' => 'teacher-qr.png', 'mime' => 'image/png', 'data' => $fakeImageBase64],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('complaint.problem_area', 'হাজিরা ও QR স্ক্যানিং')
            ->assertJsonCount(1, 'complaint.attachments')
            ->assertJsonPath('complaint.attachments.0.type', 'image');

        $this->getJson('/api/teacher/complaints')
            ->assertOk()
            ->assertJsonPath('support_contact.phone', '01405242920')
            ->assertJsonPath('support_contact.email', 'skbayzid02@gmail.com')
            ->assertJsonCount(1, 'complaints');

        // Student App submits complaint with base64 video
        Sanctum::actingAs($studentUser);
        $this->postJson('/api/student/complaints', [
            'problem_area' => 'রেজাল্ট ও মার্কশিট',
            'category' => 'academic',
            'priority' => 'high',
            'subject' => 'মার্কশিট পিডিএফ ডাউনলোড হচ্ছে না',
            'description' => 'ভিডিওতে সমস্যার সম্পূর্ণ বিবরণ দেওয়া হলো।',
            'attachments_base64' => [
                ['name' => 'student-bug.mp4', 'mime' => 'video/mp4', 'data' => $fakeVideoBase64],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('complaint.problem_area', 'রেজাল্ট ও মার্কশিট')
            ->assertJsonCount(1, 'complaint.attachments')
            ->assertJsonPath('complaint.attachments.0.type', 'video');

        $this->getJson('/api/student/complaints')
            ->assertOk()
            ->assertJsonPath('support_contact.phone', '01405242920')
            ->assertJsonPath('support_contact.email', 'skbayzid02@gmail.com')
            ->assertJsonCount(1, 'complaints');
    }
}
