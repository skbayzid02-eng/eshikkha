<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeachingMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherTeachingMaterialsTest extends TestCase
{
    use RefreshDatabase;

    public function test_teaching_materials_pdf_image_upload_validation_crud_student_download_and_offline_sync(): void
    {
        Storage::fake('public');

        $inst = Institution::create([
            'name' => 'Material High School',
            'slug' => 'material-high-school',
            'code' => 'MHS001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Savar',
            'phone' => '01711000011',
            'email' => 'mhs@example.com',
            'address' => 'Savar, Dhaka',
        ]);

        $otherInst = Institution::create([
            'name' => 'Other School',
            'slug' => 'other-school-mat',
            'code' => 'OSM002',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Dhamrai',
            'phone' => '01711000022',
            'email' => 'osm@example.com',
            'address' => 'Dhamrai',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9', 'numeric_value' => 9]);
        $class10 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 10', 'numeric_value' => 10]);
        $secA = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'A']);
        $sec10 = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class10->id, 'name' => 'A']);

        $teacherUser = User::create([
            'name' => 'Material Teacher',
            'email' => 'mat.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-MAT-1',
            'name' => 'Material Teacher',
            'designation' => 'Senior Teacher',
            'department' => 'Physics',
            'phone' => '01711000033',
            'email' => 'mat.teacher@example.com',
            'status' => 'active',
        ]);

        $studentUser = User::create([
            'name' => 'Class 9 Student',
            'email' => 'mat.student9@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Student::create([
            'institution_id' => $inst->id,
            'user_id' => $studentUser->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-MAT-9',
            'roll_number' => '1',
            'name' => 'Class 9 Student',
            'gender' => 'male',
            'guardian_name' => 'Guardian 9',
            'guardian_phone' => '01711000044',
            'status' => 'active',
        ]);

        $class10StudentUser = User::create([
            'name' => 'Class 10 Student',
            'email' => 'mat.student10@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Student::create([
            'institution_id' => $inst->id,
            'user_id' => $class10StudentUser->id,
            'academic_class_id' => $class10->id,
            'section_id' => $sec10->id,
            'admission_number' => 'ADM-MAT-10',
            'roll_number' => '1',
            'name' => 'Class 10 Student',
            'gender' => 'female',
            'guardian_name' => 'Guardian 10',
            'guardian_phone' => '01711000055',
            'status' => 'active',
        ]);

        $otherTeacherUser = User::create([
            'name' => 'Other Teacher',
            'email' => 'other.teacher.mat@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $otherInst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $otherInst->id,
            'user_id' => $otherTeacherUser->id,
            'employee_id' => 'TCH-MAT-2',
            'name' => 'Other Teacher',
            'designation' => 'Teacher',
            'department' => 'Math',
            'phone' => '01711000066',
            'email' => 'other.teacher.mat@example.com',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUser);

        // 107: Reject PDF without actual file
        $this->postJson('/api/teacher/materials', [
            'title' => 'Missing File PDF',
            'subject' => 'Physics',
            'type' => 'pdf',
            'academic_class_id' => $class9->id,
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'file_required');

        // 107: Reject invalid file type (.exe pretending to be pdf)
        $this->postJson('/api/teacher/materials', [
            'title' => 'Bad Type',
            'subject' => 'Physics',
            'type' => 'pdf',
            'file_name' => 'malware.exe',
            'file_base64' => base64_encode('MZ-not-a-pdf'),
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'invalid_file_type');

        // 107: Reject oversized file (> 10 MB)
        $oversizedBytes = '%PDF-1.4 '.str_repeat('A', TeachingMaterial::MAX_FILE_SIZE_BYTES + 1024);
        $this->postJson('/api/teacher/materials', [
            'title' => 'Huge PDF',
            'subject' => 'Physics',
            'type' => 'pdf',
            'file_name' => 'huge.pdf',
            'mime_type' => 'application/pdf',
            'file_base64' => base64_encode($oversizedBytes),
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'file_too_large');

        // 99, 101, 106: Upload real PDF via multipart/form-data
        $pdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";
        $pdfFile = UploadedFile::fake()->createWithContent('chapter_3_formulas.pdf', $pdfBytes);

        $pdfRes = $this->post('/api/teacher/materials', [
            'title' => 'অধ্যায় ৩: সরলরেখার সূত্র',
            'subject' => 'উচ্চতর গণিত',
            'description' => 'পরীক্ষার জন্য গুরুত্বপূর্ণ সূত্রসমূহ।',
            'type' => 'pdf',
            'academic_class_id' => $class9->id,
            'file' => $pdfFile,
        ]);

        $pdfRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('material.type', 'pdf')
            ->assertJsonPath('material.file_verified', true)
            ->assertJsonPath('material.file_size', strlen($pdfBytes));

        $pdfId = (int) $pdfRes->json('material.id');
        $pdfRecord = TeachingMaterial::findOrFail($pdfId);
        Storage::disk('public')->assertExists($pdfRecord->file_path);
        $this->assertStringContainsString('/api/student/materials/'.$pdfId.'/download', (string) $pdfRes->json('material.download_url'));

        // 100, 106: Upload real Image via base64 JSON payload
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $imgRes = $this->postJson('/api/teacher/materials', [
            'title' => 'নিউটনীয় বলবিদ্যা বোর্ড ছবি',
            'subject' => 'পদার্থবিজ্ঞান',
            'type' => 'image',
            'academic_class_id' => $class9->id,
            'file_name' => 'board_diagram.png',
            'mime_type' => 'image/png',
            'file_base64' => base64_encode($pngBytes),
        ]);

        $imgRes->assertStatus(201)
            ->assertJsonPath('material.type', 'image')
            ->assertJsonPath('material.file_verified', true);

        $imgId = (int) $imgRes->json('material.id');
        $imgRecord = TeachingMaterial::findOrFail($imgId);
        Storage::disk('public')->assertExists($imgRecord->file_path);

        // 102: Filter by class & subject
        $this->getJson('/api/teacher/materials?academic_class_id='.$class9->id.'&subject=পদার্থবিজ্ঞান')
            ->assertOk()
            ->assertJsonCount(1, 'materials')
            ->assertJsonPath('materials.0.id', $imgId);

        // 105: Student in Class 9 lists and downloads PDF cleanly
        Sanctum::actingAs($studentUser);
        $this->getJson('/api/student/materials')
            ->assertOk()
            ->assertJsonCount(2, 'materials');

        $download = $this->get('/api/student/materials/'.$pdfId.'/download');
        $download->assertOk();
        $this->assertSame($pdfBytes, $download->streamedContent());

        // 105 security: Student in Class 10 cannot download Class 9 material
        Sanctum::actingAs($class10StudentUser);
        $this->get('/api/student/materials/'.$pdfId.'/download')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_class');

        // 103: Other institution teacher cannot edit
        Sanctum::actingAs($otherTeacherUser);
        $this->putJson('/api/teacher/materials/'.$pdfId, [
            'title' => 'Hacked Title',
        ])->assertStatus(403);

        // 103 & 104: Same teacher edits and then deletes material (file removed from storage)
        Sanctum::actingAs($teacherUser);
        $this->putJson('/api/teacher/materials/'.$pdfId, [
            'title' => 'অধ্যায় ৩: সরলরেখা (হালনাগাদ)',
            'description' => 'নতুন অনুশীলনী যুক্ত করা হয়েছে।',
        ])->assertOk()
            ->assertJsonPath('material.title', 'অধ্যায় ৩: সরলরেখা (হালনাগাদ)')
            ->assertJsonPath('material.description', 'নতুন অনুশীলনী যুক্ত করা হয়েছে।');

        $storedPathBeforeDelete = $pdfRecord->file_path;
        $this->deleteJson('/api/teacher/materials/'.$pdfId)->assertOk();
        $this->assertNull(TeachingMaterial::find($pdfId));
        Storage::disk('public')->assertMissing($storedPathBeforeDelete);

        // 108: Offline teaching_material mutation syncs via /api/teacher/sync/push
        $syncRes = $this->postJson('/api/teacher/sync/push', [
            'operations' => [
                [
                    'client_mutation_id' => 'mut-teaching-mat-001',
                    'entity_type' => 'teaching_material',
                    'operation' => 'create',
                    'payload' => [
                        'title' => 'অফলাইন PDF নোট',
                        'subject' => 'রসায়ন',
                        'type' => 'pdf',
                        'academic_class_id' => $class9->id,
                        'file_name' => 'offline_chemistry.pdf',
                        'file_base64' => base64_encode($pdfBytes),
                    ],
                ],
            ],
        ]);

        $syncRes->assertOk()
            ->assertJsonPath('data.summary.applied', 1)
            ->assertJsonPath('data.summary.failed', 0);

        $syncedMaterial = TeachingMaterial::where('client_mutation_id', 'mut-teaching-mat-001')->first();
        $this->assertNotNull($syncedMaterial);
        Storage::disk('public')->assertExists($syncedMaterial->file_path);
    }
}
