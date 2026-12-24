<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QrComplaintAndFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function createInstitutionFixture(string $code, string $name): array
    {
        $institution = Institution::create([
            'name' => $name,
            'slug' => strtolower($code).'-school',
            'code' => $code,
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Dhanmondi',
            'phone' => '01700000001',
            'email' => strtolower($code).'@example.com',
            'address' => 'Dhaka, Bangladesh',
        ]);

        $academicClass = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 10',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $academicClass->id,
            'name' => 'Section A',
        ]);

        return [$institution, $academicClass, $section];
    }

    private function createStudentWithUser(
        Institution $institution,
        AcademicClass $class,
        Section $section,
        string $name,
        string $admissionNo,
        string $email,
        int $roll = 1
    ): array {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $institution->id,
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $user->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => $name,
            'admission_number' => $admissionNo,
            'roll_number' => (string) $roll,
            'gender' => 'male',
            'guardian_name' => 'Guardian '.$name,
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        return [$user, $student];
    }

    public function test_signed_qr_generation_ownership_and_forged_qr_rejection(): void
    {
        [$instA, $classA, $secA] = $this->createInstitutionFixture('SCH-A', 'School Alpha');
        [$instB, $classB, $secB] = $this->createInstitutionFixture('SCH-B', 'School Beta');

        [$studentUserA, $studentA] = $this->createStudentWithUser(
            $instA,
            $classA,
            $secA,
            'Karim Student',
            'ADM-A-001',
            'karim@example.com',
            1
        );
        [, $studentB] = $this->createStudentWithUser(
            $instB,
            $classB,
            $secB,
            'Rahim Other',
            'ADM-B-001',
            'rahim@example.com',
            2
        );

        // 1. Student gets server-signed EQ1 QR token
        Sanctum::actingAs($studentUserA);
        $qrResp = $this->getJson('/api/student/qr-code');
        $qrResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('student.id', $studentA->id);

        $token = (string) $qrResp->json('qr_token');
        $this->assertStringStartsWith('EQ1:', $token);

        // 2. Ownership check: student cannot query another student's QR
        $this->getJson('/api/student/qr-code?student_id='.$studentB->id)
            ->assertStatus(403);
        $this->getJson('/api/student/qr-code/status?student_id='.$studentB->id)
            ->assertStatus(403);

        // 3. Teacher in School Alpha can scan valid signed QR
        $teacherUserA = User::create([
            'name' => 'Teacher Alpha',
            'email' => 'teacher.a@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $instA->id,
        ]);
        Teacher::create([
            'institution_id' => $instA->id,
            'user_id' => $teacherUserA->id,
            'employee_id' => 'EMP-A-001',
            'name' => 'Teacher Alpha',
            'designation' => 'Senior Teacher',
            'department' => 'Mathematics',
            'phone' => '01700000011',
            'email' => 'teacher.alpha@example.com',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUserA);

        $scanOk = $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => $token,
        ]);
        $scanOk->assertOk()->assertJsonPath('success', true);

        // 4. Forged / tampered signature must be rejected (422)
        $parts = explode(':', $token);
        $parts[4] = '0000000000000000';
        $tamperedToken = implode(':', $parts);

        $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => $tamperedToken,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'forged');

        // 5. Forged legacy ESHIKKHA:STUDENT with mismatched admission number must be rejected (422)
        $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => 'ESHIKKHA:STUDENT:'.$studentA->id.':FAKE-ADM-999',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'forged');

        // 6. Cross-institution signed token must be rejected (403)
        $teacherUserB = User::create([
            'name' => 'Teacher Beta',
            'email' => 'teacher.b@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $instB->id,
        ]);
        Teacher::create([
            'institution_id' => $instB->id,
            'user_id' => $teacherUserB->id,
            'employee_id' => 'EMP-B-001',
            'name' => 'Teacher Beta',
            'designation' => 'Lecturer',
            'department' => 'Physics',
            'phone' => '01700000012',
            'email' => 'teacher.beta@example.com',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUserB);
        $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => $token,
        ])->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'wrong_institution');
    }

    public function test_student_complaint_submission_with_attachment_upload(): void
    {
        Storage::fake('public');

        [$inst, $class, $sec] = $this->createInstitutionFixture('CMP-1', 'Complaint School');
        [$studentUser] = $this->createStudentWithUser(
            $inst,
            $class,
            $sec,
            'Nadia Student',
            'CMP-ADM-01',
            'nadia@example.com'
        );

        Sanctum::actingAs($studentUser);

        // 1x1 valid PNG encoded as base64
        $tinyPngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

        $storeResp = $this->postJson('/api/student/complaints', [
            'subject' => 'Attendance sync delay',
            'description' => 'Gate scan took 5 minutes to appear in history.',
            'problem_area' => 'হাজিরা ও গেট অ্যাটেনডেন্স',
            'category' => 'attendance',
            'priority' => 'high',
            'phone' => '01712345678',
            'attachments_base64' => [
                [
                    'name' => 'screenshot.png',
                    'mime' => 'image/png',
                    'data' => $tinyPngBase64,
                ],
            ],
        ]);

        $storeResp->assertStatus(201)
            ->assertJsonPath('complaint.subject', 'Attendance sync delay');

        $attachments = $storeResp->json('complaint.attachments');
        $this->assertIsArray($attachments);
        $this->assertCount(1, $attachments);
        $this->assertSame('screenshot.png', $attachments[0]['name']);

        // List endpoint returns the real persisted complaint
        $listResp = $this->getJson('/api/student/complaints');
        $listResp->assertOk()
            ->assertJsonCount(1, 'complaints')
            ->assertJsonPath('complaints.0.subject', 'Attendance sync delay');

        // Validation rejects empty required fields
        $this->postJson('/api/student/complaints', [
            'subject' => '',
            'description' => '',
        ])->assertStatus(422);
    }

    public function test_real_teachers_directory_and_academic_details(): void
    {
        [$instA, $classA, $secA] = $this->createInstitutionFixture('TCH-A', 'Teachers School A');
        [$instB, $classB, $secB] = $this->createInstitutionFixture('TCH-B', 'Teachers School B');

        [$studentUserA, $studentA] = $this->createStudentWithUser(
            $instA,
            $classA,
            $secA,
            'Sajib Student',
            'TCH-ADM-1',
            'sajib@example.com',
            5
        );
        [, $studentB] = $this->createStudentWithUser(
            $instB,
            $classB,
            $secB,
            'Other Student',
            'TCH-ADM-2',
            'other@example.com',
            6
        );

        Teacher::create([
            'institution_id' => $instA->id,
            'employee_id' => 'EMP-TCH-1',
            'name' => 'Prof. Kamal Uddin',
            'designation' => 'Associate Professor',
            'department' => 'Physics',
            'phone' => '01711223344',
            'email' => 'kamal@schoola.edu',
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $instA->id,
            'employee_id' => 'EMP-TCH-2',
            'name' => 'Inactive Teacher',
            'designation' => 'Lecturer',
            'department' => 'History',
            'phone' => '01700000013',
            'email' => 'inactive.teacher@example.com',
            'status' => 'inactive',
        ]);
        Teacher::create([
            'institution_id' => $instB->id,
            'employee_id' => 'EMP-TCH-3',
            'name' => 'Other School Teacher',
            'designation' => 'Lecturer',
            'department' => 'Math',
            'phone' => '01700000014',
            'email' => 'other.teacher@example.com',
            'status' => 'active',
        ]);

        Sanctum::actingAs($studentUserA);

        // Teachers directory only returns active teachers of School A
        $teachersResp = $this->getJson('/api/student/teachers');
        $teachersResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('teachers.0.name', 'Prof. Kamal Uddin')
            ->assertJsonPath('teachers.0.subject', 'Physics');

        // Ownership guard on teachers endpoint
        $this->getJson('/api/student/teachers?student_id='.$studentB->id)
            ->assertStatus(403);

        // Academic details returns real DB data without demo GPA
        $acadResp = $this->getJson('/api/student/academic-results');
        $acadResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.has_results', false)
            ->assertJsonPath('data.gpa', 0);

        $this->getJson('/api/student/academic-results?student_id='.$studentB->id)
            ->assertStatus(403);
    }
}
