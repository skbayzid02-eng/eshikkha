<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Institution;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherComplaintSupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_complaint_submit_attachments_limits_status_super_admin_reply_and_history(): void
    {
        Storage::fake('public');

        $inst = Institution::create([
            'name' => 'Complaint School',
            'slug' => 'complaint-school',
            'code' => 'CMP001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Mirpur',
            'phone' => '01719000011',
            'email' => 'cmp@example.com',
            'address' => 'Mirpur, Dhaka',
        ]);

        $teacherUser = User::create([
            'name' => 'Complaint Teacher',
            'email' => 'cmp.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-CMP-1',
            'name' => 'Complaint Teacher',
            'designation' => 'Teacher',
            'department' => 'ICT',
            'phone' => '01719000022',
            'email' => 'cmp.teacher@example.com',
            'status' => 'active',
        ]);

        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super.cmp@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUser);

        // 183: Reject disallowed attachment extension (.php)
        $this->postJson('/api/teacher/complaints', [
            'subject' => 'Bad Attachment',
            'description' => 'Testing disallowed file type',
            'category' => 'app_issue',
            'priority' => 'high',
            'attachments_base64' => [
                [
                    'name' => 'shell.php',
                    'mime' => 'application/x-php',
                    'data' => base64_encode('<?php echo 1;'),
                ],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'invalid_attachment_type');

        // 183: Reject single attachment > 10 MB
        $over10Mb = str_repeat('X', 10 * 1024 * 1024 + 512);
        $this->postJson('/api/teacher/complaints', [
            'subject' => 'Huge Attachment',
            'description' => 'Single file over 10 MB',
            'attachments_base64' => [
                [
                    'name' => 'huge.pdf',
                    'mime' => 'application/pdf',
                    'data' => base64_encode($over10Mb),
                ],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'attachment_too_large');

        // 183: Reject combined total attachments > 20 MB (3 x 7.5 MB = 22.5 MB)
        $chunk75Mb = base64_encode(str_repeat('A', 7500 * 1024));
        $this->postJson('/api/teacher/complaints', [
            'subject' => 'Combined Too Large',
            'description' => 'Total over 20 MB',
            'attachments_base64' => [
                ['name' => 'v1.mp4', 'mime' => 'video/mp4', 'data' => $chunk75Mb],
                ['name' => 'v2.mp4', 'mime' => 'video/mp4', 'data' => $chunk75Mb],
                ['name' => 'v3.mp4', 'mime' => 'video/mp4', 'data' => $chunk75Mb],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'total_attachments_too_large');

        // 176, 177, 178, 179, 183: Submit valid complaint with Image + PDF + Video attachments
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $pdfBytes = "%PDF-1.4\n%%EOF";
        $mp4Bytes = 'FAKE_MP4_VIDEO_PAYLOAD_BYTES';

        $createRes = $this->postJson('/api/teacher/complaints', [
            'subject' => 'QR স্ক্যানিংয়ে সমস্যা',
            'description' => 'ক্যামেরা ওপেন করার পর স্ক্যান হতে সময় লাগছে।',
            'problem_area' => 'হাজিরা ও QR স্ক্যানিং',
            'category' => 'attendance',
            'priority' => 'urgent',
            'phone' => '01719000022',
            'attachments_base64' => [
                ['name' => 'screenshot.png', 'mime' => 'image/png', 'data' => base64_encode($pngBytes)],
                ['name' => 'report.pdf', 'mime' => 'application/pdf', 'data' => base64_encode($pdfBytes)],
                ['name' => 'demo.mp4', 'mime' => 'video/mp4', 'data' => base64_encode($mp4Bytes)],
            ],
        ])->assertStatus(201)
            ->assertJsonPath('complaint.category', 'attendance')
            ->assertJsonPath('complaint.priority', 'urgent')
            ->assertJsonPath('complaint.status', 'open');

        $complaintId = (int) $createRes->json('complaint.id');
        $complaint = Complaint::findOrFail($complaintId);
        $this->assertCount(3, $complaint->attachments ?? []);

        // 180, 181, 182: Super Admin replies & resolves; Teacher sees updated status, reply & history
        $complaint->update([
            'status' => 'resolved',
            'resolution_summary' => 'সমস্যাটি সমাধান করা হয়েছে, অনুগ্রহ করে অ্যাপ আপডেট করুন।',
            'resolved_at' => now(),
        ]);
        $complaint->recordHistory(
            action: 'resolved',
            note: 'সুপার অ্যাডমিন কর্তৃক সমাধান করা হয়েছে।',
            fromStatus: 'open',
            toStatus: 'resolved',
            actor: $superAdmin,
            isInternal: false,
        );

        $this->getJson('/api/teacher/complaints')
            ->assertOk()
            ->assertJsonPath('complaints.0.status', 'resolved')
            ->assertJsonPath('complaints.0.resolution_summary', 'সমস্যাটি সমাধান করা হয়েছে, অনুগ্রহ করে অ্যাপ আপডেট করুন।')
            ->assertJsonCount(2, 'complaints.0.histories');
    }
}
