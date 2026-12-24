<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InstitutionIdCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_id_cards_page_renders_for_students_and_teachers(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $teacher = $this->getOrCreateTeacher($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards'))
            ->assertOk()
            ->assertSee('স্মার্ট আইডি কার্ড জেনারেটর ও প্রিন্ট')
            ->assertSee('শিক্ষার্থী আইডি কার্ড')
            ->assertSee('শিক্ষক ও স্টাফ আইডি কার্ড');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards', ['tab' => 'teacher']))
            ->assertOk()
            ->assertSee($teacher->name)
            ->assertSee('FACULTY &amp; STAFF ID CARD', false);
    }

    public function test_can_render_printable_student_and_teacher_id_cards(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $student = Student::where('institution_id', $institution->id)->firstOrFail();
        $teacher = $this->getOrCreateTeacher($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards.print', [
                'type' => 'student',
                'ids' => [$student->id],
                'template' => 'modern_indigo',
                'orientation' => 'landscape',
                'show_back' => '1',
                'valid_until' => '৩১ ডিসেম্বর, ২০২৬',
            ]))
            ->assertOk()
            ->assertSee($student->name)
            ->assertSee($student->admission_number)
            ->assertSee('পরিচয়পত্রের পিছনের অংশ')
            ->assertSee('৩১ ডিসেম্বর, ২০২৬')
            ->assertDontSee('EIIN:')
            ->assertDontSee('ইআইআইএন:')
            ->assertDontSee('• '.$institution->code);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards.print', [
                'type' => 'teacher',
                'ids' => [$teacher->id],
                'template' => 'crimson_gold',
                'orientation' => 'portrait',
                'show_back' => '0',
            ]))
            ->assertOk()
            ->assertSee($teacher->name)
            ->assertSee('FACULTY &amp; STAFF ID', false)
            ->assertDontSee('পরিচয়পত্রের পিছনের অংশ');
    }

    public function test_print_endpoint_excludes_cross_tenant_students(): void
    {
        $institutions = Institution::take(2)->get();
        $this->assertCount(2, $institutions);

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminA = $this->getAdminUser($instA);

        $classB = AcademicClass::where('institution_id', $instB->id)->firstOrFail();
        $sectionB = Section::where('academic_class_id', $classB->id)->firstOrFail();

        $foreignStudent = Student::create([
            'institution_id' => $instB->id,
            'academic_class_id' => $classB->id,
            'section_id' => $sectionB->id,
            'admission_number' => 'FOREIGN-SECRET-999',
            'roll_number' => 999,
            'name' => 'অন্য প্রতিষ্ঠানের শিক্ষার্থী গোপন',
            'guardian_name' => 'অভিভাবক গোপন',
            'guardian_phone' => '01799999999',
            'status' => 'active',
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->get(route('institution.id-cards.print', [
                'type' => 'student',
                'ids' => [$foreignStudent->id],
            ]))
            ->assertOk()
            ->assertDontSee('FOREIGN-SECRET-999')
            ->assertDontSee('অন্য প্রতিষ্ঠানের শিক্ষার্থী গোপন');
    }

    public function test_student_and_teacher_admission_require_photo_and_auto_generate_id_cards_and_sync_profile_photo(): void
    {
        Storage::fake('public');

        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $class = AcademicClass::where('institution_id', $institution->id)->firstOrFail();

        // 1. Photo is required for student admission
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.students.store'), [
                'name' => 'ছবি ছাড়া শিক্ষার্থী',
                'academic_class_id' => $class->id,
                'roll_number' => 777,
                'gender' => 'male',
                'guardian_phone' => '01711112222',
            ])
            ->assertSessionHasErrors('photo');

        // 2. Photo is required for teacher registration
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teachers.store'), [
                'name' => 'ছবি ছাড়া শিক্ষক',
                'designation' => 'সহকারী শিক্ষক',
                'department' => 'গণিত',
                'phone' => '01722223333',
                'email' => 'no-photo-teacher@eshikkha.test',
            ])
            ->assertSessionHasErrors('photo');

        // 3. Admit student with photo -> auto-generates Student ID card + stores photo
        $studentPhoto = UploadedFile::fake()->createWithContent(
            'student-auto-id.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
        );
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.students.store'), [
                'name' => 'তানভীর অটো আইডি',
                'photo' => $studentPhoto,
                'academic_class_id' => $class->id,
                'roll_number' => 501,
                'gender' => 'male',
                'blood_group' => 'A+',
                'guardian_phone' => '01733334444',
            ])
            ->assertSessionHas('success')
            ->assertSessionHas('generated_id_card');

        $student = Student::where('name', 'তানভীর অটো আইডি')->firstOrFail();
        $this->assertNotNull($student->photo);
        $this->assertNotNull($student->id_card_number);
        $this->assertNotNull($student->id_card_generated_at);
        Storage::disk('public')->assertExists($student->photo);

        // Verify Student ID card automatically appears in ID Cards page and Print/Download sheet with the uploaded photo
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards', ['tab' => 'student', 'search' => $student->admission_number]))
            ->assertOk()
            ->assertSee($student->name)
            ->assertSee($student->photo_url, false);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards.print', ['type' => 'student', 'ids' => [$student->id], 'download' => 1]))
            ->assertOk()
            ->assertSee($student->name)
            ->assertSee($student->photo_url, false)
            ->assertSee('window.print()', false);

        // 4. Add teacher with existing user account + photo -> syncs user avatar + auto-generates Teacher ID card
        $teacherUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'teacher',
            'email' => 'auto-teacher-id@eshikkha.test',
        ]);

        $teacherPhoto = UploadedFile::fake()->createWithContent(
            'teacher-auto-id.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
        );
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teachers.store'), [
                'name' => 'প্রফেসর কামাল অটো আইডি',
                'photo' => $teacherPhoto,
                'designation' => 'সিনিয়র শিক্ষক',
                'department' => 'পদার্থবিজ্ঞান',
                'phone' => '01744445555',
                'email' => 'auto-teacher-id@eshikkha.test',
            ])
            ->assertSessionHas('success')
            ->assertSessionHas('generated_id_card');

        $teacher = Teacher::where('email', 'auto-teacher-id@eshikkha.test')->firstOrFail();
        $this->assertNotNull($teacher->photo);
        $this->assertNotNull($teacher->id_card_number);
        $this->assertNotNull($teacher->id_card_generated_at);
        Storage::disk('public')->assertExists($teacher->photo);
        $this->assertSame($teacher->photo, $teacherUser->fresh()->avatar);

        // Verify Teacher API profile returns admin-uploaded photo & locks self-editing
        Sanctum::actingAs($teacherUser);
        $this->getJson('/api/teacher/profile')
            ->assertOk()
            ->assertJsonPath('teacher.photo', $teacher->photo_url)
            ->assertJsonPath('teacher.can_edit_photo', false);

        // Verify Student API profile returns admin-uploaded photo & locks self-editing
        $studentUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'student',
            'avatar' => $student->photo,
        ]);
        $student->update(['user_id' => $studentUser->id]);

        Sanctum::actingAs($studentUser);
        $this->getJson('/api/student/profile')
            ->assertOk()
            ->assertJsonPath('student.photo', $student->photo_url)
            ->assertJsonPath('student.can_edit_photo', false);
    }

    public function test_institution_admin_can_customize_save_and_reset_id_card_design(): void
    {
        Storage::fake('public');

        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $student = Student::where('institution_id', $institution->id)->firstOrFail();

        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.id-cards.settings.save'), [
                'design_style' => 'wave',
                'template' => 'custom',
                'primary_color' => '#1e3a8a',
                'secondary_color' => '#b45309',
                'card_bg_color' => '#fffdfb',
                'orientation' => 'portrait',
                'photo_shape' => 'circle',
                'bg_pattern' => 'dots',
                'student_card_title' => 'কাস্টম শিক্ষার্থী পরিচয়পত্র',
                'teacher_card_title' => 'কাস্টম শিক্ষক পরিচয়পত্র',
                'valid_until' => '৩১ ডিসেম্বর, ২০২৭',
                'principal_label' => 'অধ্যক্ষ মহোদয়',
                'back_note' => 'কার্ডটি হারিয়ে গেলে স্কুল অফিসে যোগাযোগ করুন।',
                'footer_text' => 'অফিশিয়াল কাস্টম আইডি কার্ড',
                'show_back' => '1',
                'show_qr' => '1',
                'show_blood_group' => '1',
                'show_phone' => '1',
                'show_eiin' => '1',
                'show_logo' => '1',
                'show_signature' => '1',
                'logo' => UploadedFile::fake()->createWithContent('school-logo.png', $pngBinary),
                'signature' => UploadedFile::fake()->createWithContent('principal-sign.png', $pngBinary),
            ])
            ->assertSessionHas('success');

        $institution->refresh();
        $settings = $institution->resolvedIdCardSettings();

        $this->assertSame('wave', $settings['design_style']);
        $this->assertSame('#1e3a8a', $settings['primary_color']);
        $this->assertSame('#b45309', $settings['secondary_color']);
        $this->assertSame('circle', $settings['photo_shape']);
        $this->assertSame('dots', $settings['bg_pattern']);
        $this->assertNotNull($settings['logo_path']);
        $this->assertNotNull($settings['signature_path']);
        Storage::disk('public')->assertExists($settings['logo_path']);
        Storage::disk('public')->assertExists($settings['signature_path']);

        // Verify saved custom design renders on ID Cards page and Printable sheet
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards'))
            ->assertOk()
            ->assertSee('প্রতিষ্ঠানের নিজস্ব আইডি কার্ড ডিজাইন স্টুডিও')
            ->assertSee('#1e3a8a', false);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards.print', ['type' => 'student', 'ids' => [$student->id]]))
            ->assertOk()
            ->assertSee('style-wave', false)
            ->assertSee('pattern-dots', false)
            ->assertSee('#1e3a8a', false)
            ->assertSee('কাস্টম শিক্ষার্থী পরিচয়পত্র')
            ->assertSee('কার্ডটি হারিয়ে গেলে স্কুল অফিসে যোগাযোগ করুন।')
            ->assertSee('অফিশিয়াল কাস্টম আইডি কার্ড')
            ->assertSee($settings['logo_url'], false)
            ->assertSee($settings['signature_url'], false);

        // Reset back to defaults
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.id-cards.settings.reset'))
            ->assertSessionHas('success');

        $this->assertNull($institution->fresh()->id_card_settings);
    }

    private function getOrCreateTeacher(Institution $institution): Teacher
    {
        $teacher = Teacher::where('institution_id', $institution->id)->first();
        if ($teacher) {
            return $teacher;
        }

        return Teacher::create([
            'institution_id' => $institution->id,
            'employee_id' => 'EMP-ID-'.$institution->id,
            'name' => 'প্রিন্ট টেস্ট শিক্ষক',
            'designation' => 'সিনিয়র শিক্ষক',
            'department' => 'বিজ্ঞান',
            'phone' => '01700000900',
            'email' => 'teacher-id-'.$institution->id.'@eshikkha.test',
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
