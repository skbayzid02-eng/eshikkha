<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAppSubscription;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstitutionStudentAdmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_can_admit_student_with_manual_class_and_section_text(): void
    {
        Storage::fake('public');

        $institution = Institution::first();
        $admin = User::where('role', 'institution_admin')->where('institution_id', $institution->id)->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);

        $response = $this->actingAs($admin)->post('/institution/students', [
            'name' => 'রাকিব হাসান (Rakib Hasan)',
            'photo' => UploadedFile::fake()->createWithContent('rakib.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
            'class_name' => 'নবম শ্রেণি (Class 9)',
            'section_name' => 'মেঘনা (Meghna)',
            'roll_number' => 12,
            'gender' => 'male',
            'blood_group' => 'B+',
            'father_name' => 'মোঃ কামাল হোসেন',
            'mother_name' => 'রাশেদা বেগম',
            'guardian_phone' => '01712000000',
            'dob' => '2010-05-15',
            'present_village' => 'বাসা ১২, রোড ৩',
            'present_post_office' => 'ধানমন্ডি - ১২০৫',
            'present_upazila' => 'ধানমন্ডি',
            'present_district' => 'ঢাকা',
            'permanent_village' => 'গ্রাম: শিবপুর',
            'permanent_post_office' => 'শিবপুর বাজার',
            'permanent_upazila' => 'শিবপুর',
            'permanent_district' => 'নরসিংদী',
        ]);

        $response->assertSessionHas('success');

        // Verify AcademicClass was dynamically created/resolved
        $academicClass = AcademicClass::where('institution_id', $institution->id)
            ->where('name', 'নবম শ্রেণি (Class 9)')
            ->first();
        $this->assertNotNull($academicClass);
        $this->assertEquals(9, $academicClass->numeric_level);

        // Verify Section was dynamically created
        $section = Section::where('institution_id', $institution->id)
            ->where('academic_class_id', $academicClass->id)
            ->where('name', 'মেঘনা (Meghna)')
            ->first();
        $this->assertNotNull($section);

        // Verify Student was saved with all fields and fallback guardian_name
        $student = Student::where('name', 'রাকিব হাসান (Rakib Hasan)')->first();
        $this->assertNotNull($student);
        $this->assertEquals($academicClass->id, $student->academic_class_id);
        $this->assertEquals($section->id, $student->section_id);
        $this->assertEquals(12, $student->roll_number);
        $this->assertEquals('male', $student->gender);
        $this->assertEquals('B+', $student->blood_group);
        $this->assertEquals('মোঃ কামাল হোসেন', $student->father_name);
        $this->assertEquals('রাশেদা বেগম', $student->mother_name);
        $this->assertEquals('মোঃ কামাল হোসেন', $student->guardian_name);
        $this->assertEquals('বাসা ১২, রোড ৩', $student->present_village);
        $this->assertEquals('ধানমন্ডি - ১২০৫', $student->present_post_office);
        $this->assertEquals('ধানমন্ডি', $student->present_upazila);
        $this->assertEquals('ঢাকা', $student->present_district);
        $this->assertEquals('গ্রাম: শিবপুর', $student->permanent_village);
        $this->assertEquals('শিবপুর বাজার', $student->permanent_post_office);
        $this->assertEquals('শিবপুর', $student->permanent_upazila);
        $this->assertEquals('নরসিংদী', $student->permanent_district);
    }

    public function test_can_admit_student_without_section_and_without_guardian_name(): void
    {
        Storage::fake('public');

        $institution = Institution::first();
        $admin = User::where('role', 'institution_admin')->where('institution_id', $institution->id)->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);

        $response = $this->actingAs($admin)->post('/institution/students', [
            'name' => 'নুসরাত জাহান (Nusrat Jahan)',
            'photo' => UploadedFile::fake()->createWithContent('nusrat.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
            'class_name' => 'দশম শ্রেণি (Class 10)',
            'roll_number' => 5,
            'gender' => 'female',
            'blood_group' => 'O+',
            'mother_name' => 'সালমা বেগম',
            'guardian_phone' => '01812000000',
            'dob' => '2009-08-20',
            'present_village' => 'বাড়ি ৪, ব্লক সি',
            'present_post_office' => 'উত্তরা - ১২৩০',
            'present_upazila' => 'উত্তরা',
            'present_district' => 'ঢাকা',
        ]);

        $response->assertSessionHas('success');

        $student = Student::where('name', 'নুসরাত জাহান (Nusrat Jahan)')->first();
        $this->assertNotNull($student);
        $this->assertEquals('female', $student->gender);
        $this->assertEquals('O+', $student->blood_group);
        $this->assertEquals('সালমা বেগম', $student->guardian_name);
        $this->assertNotNull($student->section_id);
    }

    public function test_class_1_to_8_has_no_group_or_section_while_class_9_10_has_science_arts_commerce_and_books(): void
    {
        Storage::fake('public');

        $institution = Institution::firstOrFail();
        $admin = User::where('role', 'institution_admin')->where('institution_id', $institution->id)->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);

        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        // 1. Admit a Class 8 student (even if group/section sent, Class 1-8 must have NO group)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.students.store'), [
                'name' => 'অষ্টম শ্রেণির শিক্ষার্থী',
                'photo' => UploadedFile::fake()->createWithContent('c8.png', $pngBinary),
                'class_name' => 'অষ্টম শ্রেণি (Class 8)',
                'group' => 'science',
                'roll_number' => 11,
                'gender' => 'male',
                'guardian_phone' => '01711001122',
            ])
            ->assertSessionHas('success');

        $student8 = Student::where('name', 'অষ্টম শ্রেণির শিক্ষার্থী')->firstOrFail();
        $this->assertNull($student8->group);
        $this->assertNull($student8->displayGroupLabel());

        // 2. Adding a section to Class 8 is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.classes.sections.store', $student8->academic_class_id), [
                'name' => 'পদ্মা',
                'shift' => 'morning',
            ])
            ->assertSessionHas('error');

        // 3. Admit a Class 9 student under Commerce (business) and Arts (humanities)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.students.store'), [
                'name' => 'নবম ব্যবসায় শিক্ষার্থী',
                'photo' => UploadedFile::fake()->createWithContent('c9.png', $pngBinary),
                'class_name' => 'নবম শ্রেণি (Class 9)',
                'group' => 'business',
                'roll_number' => 21,
                'gender' => 'male',
                'guardian_phone' => '01711002233',
            ])
            ->assertSessionHas('success');

        $student9 = Student::where('name', 'নবম ব্যবসায় শিক্ষার্থী')->firstOrFail();
        $this->assertSame('business', $student9->group);
        $this->assertSame('ব্যবসায় শিক্ষা (Commerce)', $student9->displayGroupLabel());

        // 4. Adding books/subjects: Class 8 forces 'common', Class 9 stores department ('science'/'humanities'/'business')
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.subjects.store'), [
                'academic_class_id' => $student8->academic_class_id,
                'name' => 'অষ্টম শ্রেণির বিজ্ঞান বই',
                'group' => 'science',
                'full_marks' => 100,
                'pass_marks' => 33,
            ])
            ->assertSessionHas('success');

        $sub8 = Subject::where('name', 'অষ্টম শ্রেণির বিজ্ঞান বই')->firstOrFail();
        $this->assertSame('common', $sub8->group);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.subjects.store'), [
                'academic_class_id' => $student9->academic_class_id,
                'name' => 'হিসাববিজ্ঞান',
                'group' => 'business',
                'full_marks' => 100,
                'pass_marks' => 33,
            ])
            ->assertSessionHas('success');

        $sub9 = Subject::where('name', 'হিসাববিজ্ঞান')->firstOrFail();
        $this->assertSame('business', $sub9->group);

        // Verify classes page renders books & groups cleanly
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.classes'))
            ->assertOk()
            ->assertSee('হিসাববিজ্ঞান')
            ->assertSee('অষ্টম শ্রেণির বিজ্ঞান বই');

        // Delete subject works
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.subjects.destroy', $sub9))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('subjects', ['id' => $sub9->id]);
    }

    public function test_student_cannot_be_created_or_updated_with_another_institutions_class_or_mismatched_section(): void
    {
        Storage::fake('public');

        $instA = Institution::where('slug', 'drmc')->firstOrFail();
        $instB = Institution::where('slug', 'tamirul-millat')->firstOrFail();

        $adminA = User::where('institution_id', $instA->id)->where('role', 'institution_admin')->firstOrFail();

        $classA = AcademicClass::where('institution_id', $instA->id)->firstOrFail();
        $sectionA = Section::where('institution_id', $instA->id)->where('academic_class_id', $classA->id)->firstOrFail();
        $otherClassA = AcademicClass::create([
            'institution_id' => $instA->id,
            'name' => 'দ্বাদশ শ্রেণি (Class 12)',
            'numeric_level' => 12,
            'medium' => 'bangla',
        ]);
        $otherSectionA = Section::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $otherClassA->id,
            'name' => 'শাখা খ',
            'shift' => 'morning',
        ]);

        $classB = AcademicClass::where('institution_id', $instB->id)->firstOrFail();
        $sectionB = Section::where('institution_id', $instB->id)->where('academic_class_id', $classB->id)->firstOrFail();

        $fakePhoto = fn () => UploadedFile::fake()->createWithContent(
            'student.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
        );

        // 1. Cross-tenant academic_class_id is rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.students.store'), [
                'name' => 'Cross Tenant Class Student',
                'email' => 'cross-class@example.com',
                'photo' => $fakePhoto(),
                'academic_class_id' => $classB->id,
                'roll_number' => 77,
                'gender' => 'male',
                'guardian_phone' => '01711000011',
            ])
            ->assertSessionHasErrors('academic_class_id');

        $this->assertDatabaseMissing('students', ['name' => 'Cross Tenant Class Student']);

        // 2. Cross-tenant section_id is rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.students.store'), [
                'name' => 'Cross Tenant Section Student',
                'email' => 'cross-section@example.com',
                'photo' => $fakePhoto(),
                'academic_class_id' => $classA->id,
                'section_id' => $sectionB->id,
                'roll_number' => 78,
                'gender' => 'male',
                'guardian_phone' => '01711000012',
            ])
            ->assertSessionHasErrors('section_id');

        $this->assertDatabaseMissing('students', ['name' => 'Cross Tenant Section Student']);

        // 3. Section belonging to a DIFFERENT class in the SAME institution is rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.students.store'), [
                'name' => 'Wrong Class Section Student',
                'email' => 'wrong-class-section@example.com',
                'photo' => $fakePhoto(),
                'academic_class_id' => $classA->id,
                'section_id' => $otherSectionA->id,
                'roll_number' => 79,
                'gender' => 'male',
                'guardian_phone' => '01711000013',
            ])
            ->assertSessionHasErrors('section_id');

        $this->assertDatabaseMissing('students', ['name' => 'Wrong Class Section Student']);

        // 4. Valid same-institution class & matching section succeeds
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.students.store'), [
                'name' => 'Valid Scoped Student',
                'email' => 'valid-scoped@example.com',
                'photo' => $fakePhoto(),
                'academic_class_id' => $classA->id,
                'section_id' => $sectionA->id,
                'roll_number' => 80,
                'gender' => 'male',
                'guardian_phone' => '01711000014',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $student = Student::where('name', 'Valid Scoped Student')->firstOrFail();
        $this->assertSame($instA->id, $student->institution_id);
        $this->assertSame($classA->id, $student->academic_class_id);
        $this->assertSame($sectionA->id, $student->section_id);

        // 5. Updating student with another institution's class is rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->put(route('institution.students.update', $student), [
                'name' => 'Valid Scoped Student',
                'academic_class_id' => $classB->id,
                'roll_number' => 80,
                'gender' => 'male',
                'status' => 'active',
                'guardian_phone' => '01711000014',
            ])
            ->assertSessionHasErrors('academic_class_id');

        $student->refresh();
        $this->assertSame($classA->id, $student->academic_class_id);
    }

    public function test_new_students_without_password_get_unique_random_temporary_passwords_and_must_change_on_first_login(): void
    {
        Storage::fake('public');

        $institution = Institution::where('slug', 'drmc')->firstOrFail();
        $institution->update(['student_app_enabled' => true]);
        $admin = User::where('institution_id', $institution->id)->where('role', 'institution_admin')->firstOrFail();
        $class = AcademicClass::where('institution_id', $institution->id)->firstOrFail();
        $section = Section::where('institution_id', $institution->id)->where('academic_class_id', $class->id)->firstOrFail();

        $fakePhoto = fn () => UploadedFile::fake()->createWithContent(
            'student.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
        );

        // Admit Student 1 without providing a password
        $response1 = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.students.store'), [
                'name' => 'Temp Pass Student One',
                'email' => 'temp-student-1@example.com',
                'photo' => $fakePhoto(),
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'roll_number' => 91,
                'gender' => 'male',
                'guardian_phone' => '01711000091',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('generated_student_credentials');

        $creds1 = session('generated_student_credentials');

        // Admit Student 2 without providing a password
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.students.store'), [
                'name' => 'Temp Pass Student Two',
                'email' => 'temp-student-2@example.com',
                'photo' => $fakePhoto(),
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'roll_number' => 92,
                'gender' => 'female',
                'guardian_phone' => '01711000092',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('generated_student_credentials');

        $creds2 = session('generated_student_credentials');

        $tempPass1 = $creds1['temporary_password'];
        $tempPass2 = $creds2['temporary_password'];

        // Passwords must be strong random, NOT '123456', and unique per student
        $this->assertNotSame('123456', $tempPass1);
        $this->assertNotSame('123456', $tempPass2);
        $this->assertNotSame($tempPass1, $tempPass2);
        $this->assertGreaterThanOrEqual(10, strlen($tempPass1));

        $user1 = User::where('email', 'temp-student-1@example.com')->firstOrFail();
        $student1 = Student::where('user_id', $user1->id)->firstOrFail();

        $this->assertTrue($user1->must_change_password);
        $this->assertNotSame($tempPass1, $user1->getRawOriginal('password'));
        $this->assertTrue(Hash::check($tempPass1, $user1->password));
        $this->assertFalse(Hash::check('123456', $user1->password));

        // Activate Student App subscription for student1 to test API login + mandatory change
        StudentAppSubscription::create([
            'institution_id' => $institution->id,
            'student_id' => $student1->id,
            'status' => 'active',
            'allowed_devices' => 1,
            'price_per_device' => 100,
            'total_amount' => 100,
            'approved_at' => now(),
        ]);

        auth()->logout();

        $loginRes = $this->postJson('/api/student/login', [
            'identifier' => 'temp-student-1@example.com',
            'password' => $tempPass1,
        ])->assertOk()
            ->assertJsonPath('must_change_password', true);

        $token = $loginRes->json('token');

        // Normal student API endpoints are blocked until password is changed
        $this->withToken($token)
            ->getJson('/api/student/profile')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'password_change_required');

        // Changing password clears must_change_password and unlocks API
        $this->withToken($token)
            ->postJson('/api/student/change-password', [
                'current_password' => $tempPass1,
                'new_password' => 'MyNewSecurePass99',
                'new_password_confirmation' => 'MyNewSecurePass99',
            ])
            ->assertOk()
            ->assertJsonPath('must_change_password', false);

        $user1->refresh();
        $this->assertFalse($user1->must_change_password);
        $this->assertNotNull($user1->password_changed_at);

        $this->withToken($token)
            ->getJson('/api/student/profile')
            ->assertOk();
    }
}
