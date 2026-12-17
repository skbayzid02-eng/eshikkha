<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\InstitutionDocument;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstitutionDocumentVaultTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_document_vault_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.documents'))
            ->assertOk()
            ->assertSee('শিক্ষার্থী ও শিক্ষকের ডকুমেন্ট ব্যবস্থাপনা (Document Vault)')
            ->assertSee('সুরক্ষিত প্রাইভেট ডকুমেন্ট ভল্ট সক্রিয়');
    }

    public function test_can_securely_upload_verify_download_print_and_delete_documents(): void
    {
        Storage::fake('local');

        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $student = $this->getOrCreateStudent($institution);
        $teacher = $this->getOrCreateTeacher($institution);

        // 1. Upload Student Required Document (PDF)
        $studentFile = UploadedFile::fake()->create('birth-certificate.pdf', 120, 'application/pdf');
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.documents.store'), [
                'owner_type' => 'student',
                'student_id' => $student->id,
                'document_category' => InstitutionDocument::CATEGORY_STUDENT_REQUIRED,
                'title' => 'জন্ম নিবন্ধন সনদ',
                'document_number' => 'BRN-2012-998877',
                'document_file' => $studentFile,
                'is_confidential' => 1,
            ])
            ->assertRedirect(route('institution.documents', ['tab' => 'student_required']));

        $doc = InstitutionDocument::where('institution_id', $institution->id)
            ->where('title', 'জন্ম নিবন্ধন সনদ')
            ->firstOrFail();

        $this->assertSame('local', $doc->disk);
        $this->assertNotEmpty($doc->sha256_checksum);
        Storage::disk('local')->assertExists($doc->file_path);

        // 2. Upload Teacher Appointment Letter
        $appointmentFile = UploadedFile::fake()->create('appointment-letter.pdf', 200, 'application/pdf');
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.documents.store'), [
                'owner_type' => 'teacher',
                'teacher_id' => $teacher->id,
                'document_category' => InstitutionDocument::CATEGORY_APPOINTMENT_LETTER,
                'title' => 'সহকারী শিক্ষক নিয়োগপত্র',
                'document_number' => 'APP-2026-01',
                'document_file' => $appointmentFile,
            ])
            ->assertRedirect(route('institution.documents', ['tab' => 'appointment_letter']));

        // 3. Reject unsafe executable upload (.php)
        $unsafeFile = UploadedFile::fake()->create('shell.php', 10, 'application/x-httpd-php');
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.documents.store'), [
                'owner_type' => 'institution',
                'document_category' => InstitutionDocument::CATEGORY_OTHER_IMPORTANT,
                'title' => 'ক্ষতিকর ফাইল',
                'document_file' => $unsafeFile,
            ])
            ->assertSessionHasErrors('document_file');

        // 4. Verify document
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.documents.verify', $doc))
            ->assertRedirect(route('institution.documents', ['tab' => 'student_required']));

        $doc->refresh();
        $this->assertTrue($doc->is_verified);
        $this->assertNotNull($doc->verified_at);

        // 5. Authenticated Secure Download
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.documents.download', $doc))
            ->assertOk()
            ->assertDownload('birth-certificate.pdf');

        // 6. Print Document Register
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.documents.print'))
            ->assertOk()
            ->assertSee('জন্ম নিবন্ধন সনদ')
            ->assertSee('সহকারী শিক্ষক নিয়োগপত্র');

        // 7. Delete document removes file from private storage too
        $storedPath = $doc->file_path;
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.documents.destroy', $doc))
            ->assertRedirect(route('institution.documents', ['tab' => 'student_required']));

        Storage::disk('local')->assertMissing($storedPath);
        $this->assertDatabaseMissing('institution_documents', ['id' => $doc->id]);
    }

    public function test_cross_tenant_document_download_and_actions_are_blocked(): void
    {
        Storage::fake('local');

        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $this->markTestSkipped('Requires at least 2 seeded institutions.');
        }

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminB = $this->getAdminUser($instB);

        $path = "private_documents/inst_{$instA->id}/secret.pdf";
        Storage::disk('local')->put($path, 'confidential-data');

        $docA = InstitutionDocument::create([
            'institution_id' => $instA->id,
            'owner_type' => 'institution',
            'document_category' => InstitutionDocument::CATEGORY_OTHER_IMPORTANT,
            'title' => 'গোপন নথি ক',
            'disk' => 'local',
            'file_path' => $path,
            'original_name' => 'secret.pdf',
            'file_size' => 17,
        ]);

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->get(route('institution.documents.download', $docA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.documents.verify', $docA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->delete(route('institution.documents.destroy', $docA))
            ->assertNotFound();
    }

    private function getAdminUser(Institution $institution): User
    {
        $admin = User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first();

        if (! $admin) {
            $admin = User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
        }

        return $admin;
    }

    private function getOrCreateStudent(Institution $institution): Student
    {
        $existing = $institution->students()->first();
        if ($existing) {
            return $existing;
        }

        $class = $institution->academicClasses()->first()
            ?? AcademicClass::create([
                'institution_id' => $institution->id,
                'name' => 'সপ্তম শ্রেণি',
                'numeric_level' => 7,
                'group' => 'general',
                'medium' => 'bangla',
            ]);

        $section = Section::where('academic_class_id', $class->id)->first()
            ?? Section::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $class->id,
                'name' => 'শাখা - ক',
                'shift' => 'morning',
            ]);

        return Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => $institution->code.'-DOC-001',
            'roll_number' => 1,
            'name' => 'নাবিল ইসলাম',
            'gender' => 'male',
            'guardian_name' => 'মোঃ জসিম',
            'guardian_phone' => '01744556677',
            'status' => 'active',
        ]);
    }

    private function getOrCreateTeacher(Institution $institution): Teacher
    {
        return $institution->teachers()->first()
            ?? Teacher::create([
                'institution_id' => $institution->id,
                'employee_id' => 'TCH-'.rand(100, 999),
                'name' => 'মোঃ শাহিন আলম',
                'designation' => 'সহকারী শিক্ষক',
                'department' => 'গণিত',
                'phone' => '01788990011',
                'email' => 'doc-teacher-'.rand(1000, 9999).'@example.com',
                'status' => 'active',
            ]);
    }
}
