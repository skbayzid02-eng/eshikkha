<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Institution;
use App\Models\InstitutionRole;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class InstitutionSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function makeInstitution(string $code): Institution
    {
        return Institution::create([
            'name' => "Institution {$code}",
            'slug' => strtolower($code),
            'code' => $code,
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01700000000',
            'email' => strtolower($code).'@example.edu.bd',
            'status' => 'active',
            'portal_token' => Str::random(32),
        ]);
    }

    private function makeAcademicYear(Institution $institution, string $name = '2026'): AcademicYear
    {
        return AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => $name,
            'start_date' => "{$name}-01-01",
            'end_date' => "{$name}-12-31",
            'is_current' => true,
            'status' => 'active',
        ]);
    }

    private function makeClassAndSection(Institution $institution, AcademicYear $year, string $className, string $sectionName): array
    {
        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'name' => $className,
            'numeric_level' => 9,
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'academic_year_id' => $year->id,
            'name' => $sectionName,
            'shift' => 'morning',
        ]);

        return [$class, $section];
    }

    private function makeStudent(Institution $institution, AcademicClass $class, Section $section, string $admissionNumber): Student
    {
        return Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => $admissionNumber,
            'roll_number' => 1,
            'name' => "Student {$admissionNumber}",
            'gender' => 'male',
            'guardian_name' => 'Guardian Name',
            'guardian_phone' => '01711111111',
            'guardian_relation' => 'father',
            'status' => 'active',
        ]);
    }

    public function test_enroll_students_in_year_blocks_cross_tenant_and_mismatched_section(): void
    {
        $instA = $this->makeInstitution('INST-A');
        $instB = $this->makeInstitution('INST-B');

        $yearA = $this->makeAcademicYear($instA);
        $yearB = $this->makeAcademicYear($instB);

        [$classA1, $sectionA1] = $this->makeClassAndSection($instA, $yearA, 'Class 9', 'A');
        [$classA2, $sectionA2] = $this->makeClassAndSection($instA, $yearA, 'Class 10', 'B');
        [$classB1, $sectionB1] = $this->makeClassAndSection($instB, $yearB, 'Class 9', 'A');

        $studentA = $this->makeStudent($instA, $classA1, $sectionA1, 'ADM-A1');
        $studentB = $this->makeStudent($instB, $classB1, $sectionB1, 'ADM-B1');

        $adminA = User::factory()->create([
            'institution_id' => $instA->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        // 1. Cross-tenant student_id must be rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.academic-years.enroll', $yearA), [
                'student_id' => $studentB->id,
                'academic_class_id' => $classA1->id,
                'section_id' => $sectionA1->id,
            ])
            ->assertSessionHasErrors('student_id');

        // 2. Cross-tenant academic_class_id must be rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.academic-years.enroll', $yearA), [
                'student_id' => $studentA->id,
                'academic_class_id' => $classB1->id,
                'section_id' => $sectionB1->id,
            ])
            ->assertSessionHasErrors('academic_class_id');

        // 3. Section from another class in the SAME institution must be rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.academic-years.enroll', $yearA), [
                'student_id' => $studentA->id,
                'academic_class_id' => $classA1->id,
                'section_id' => $sectionA2->id,
            ])
            ->assertSessionHasErrors('section_id');

        // 4. Valid same-institution student, class, and matching section succeeds
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.academic-years.enroll', $yearA), [
                'student_id' => $studentA->id,
                'academic_class_id' => $classA2->id,
                'section_id' => $sectionA2->id,
                'roll_number' => 7,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('student_enrollments', [
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'student_id' => $studentA->id,
            'academic_class_id' => $classA2->id,
            'section_id' => $sectionA2->id,
            'roll_number' => 7,
        ]);
    }

    public function test_deactivated_user_session_is_invalidated_on_next_request(): void
    {
        $institution = $this->makeInstitution('INST-SEC');
        $this->makeAcademicYear($institution);

        $staff = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        DB::table('sessions')->insert([
            'id' => 'staff-old-session',
            'user_id' => $staff->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        // Initial request succeeds while active
        $this->actingAs($staff)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.roles'))
            ->assertOk();

        // Admin deactivates the staff account in DB (without mutating in-memory $staff)
        User::where('id', $staff->id)->update(['status' => 'inactive']);

        // Next request using existing session must immediately log out & purge DB sessions
        $this->actingAs($staff)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.roles'))
            ->assertRedirect(route('manage.login'));

        $this->assertGuest();
        $this->assertDatabaseMissing('sessions', ['id' => 'staff-old-session']);
    }

    public function test_role_change_clears_stale_permission_cache_and_enforces_new_permissions(): void
    {
        $institution = $this->makeInstitution('INST-RBAC');
        $this->makeAcademicYear($institution);
        InstitutionRole::ensureDefaultsForInstitution($institution);

        $role = $institution->institutionRoles()->where('slug', 'office_admin')->firstOrFail();

        $staff = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'institution_role_id' => $role->id,
            'status' => 'active',
        ]);

        Cache::put("institution_user_permissions:{$staff->id}", ['stale' => true], 300);

        $firstResponse = $this->actingAs($staff)
            ->withSession([
                'active_institution_id' => $institution->id,
                'institution_permissions_cache' => ['stale' => true],
            ])
            ->get(route('institution.library'));
        $firstResponse->assertOk();

        // Revoke manage_library from the role directly in DB
        $role->update([
            'permissions' => ['manage_students'],
        ]);

        $secondResponse = $this->actingAs($staff)
            ->get(route('institution.library'));
        $secondResponse->assertForbidden();

        $this->assertNull(Cache::get("institution_user_permissions:{$staff->id}"));
        $this->assertFalse(session()->has('institution_permissions_cache'));
    }

    public function test_suspending_institution_terminates_all_institution_sessions(): void
    {
        $institution = $this->makeInstitution('INST-SUSP');
        $this->makeAcademicYear($institution);

        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $staff = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        DB::table('sessions')->insert([
            [
                'id' => 'inst-staff-session-1',
                'user_id' => $staff->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode('staff'),
                'last_activity' => time(),
            ],
            [
                'id' => 'super-admin-session-1',
                'user_id' => $superAdmin->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode('super'),
                'last_activity' => time(),
            ],
        ]);

        $this->actingAs($superAdmin)
            ->post(route('super-admin.institutions.status', $institution), [
                'status' => 'suspended',
            ])
            ->assertRedirect();

        // Institution staff session is purged; super admin session remains intact
        $this->assertDatabaseMissing('sessions', ['id' => 'inst-staff-session-1']);
        $this->assertDatabaseHas('sessions', ['id' => 'super-admin-session-1']);

        // Subsequent request by staff is immediately logged out and redirected
        $this->actingAs($staff)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.roles'))
            ->assertRedirect(route('manage.login'));

        $this->assertGuest();
    }

    public function test_attendance_store_rejects_cross_tenant_or_mismatched_class_section_batch_and_avoids_false_sms_message(): void
    {
        $instA = $this->makeInstitution('ATT-A');
        $instB = $this->makeInstitution('ATT-B');

        $yearA = $this->makeAcademicYear($instA);
        $yearB = $this->makeAcademicYear($instB);

        [$classA1, $sectionA1] = $this->makeClassAndSection($instA, $yearA, 'Class 9', 'A');
        [$classA2, $sectionA2] = $this->makeClassAndSection($instA, $yearA, 'Class 10', 'B');
        [$classB1, $sectionB1] = $this->makeClassAndSection($instB, $yearB, 'Class 9', 'A');

        $studentA1 = $this->makeStudent($instA, $classA1, $sectionA1, 'ATT-A1');
        $studentA2 = $this->makeStudent($instA, $classA2, $sectionA2, 'ATT-A2');
        $studentB1 = $this->makeStudent($instB, $classB1, $sectionB1, 'ATT-B1');

        $adminA = User::factory()->create([
            'institution_id' => $instA->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        // 1. Mixed batch with one valid student and one cross-tenant student -> ENTIRE batch rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.attendance.store'), [
                'date' => '2026-06-15',
                'class_id' => $classA1->id,
                'section_id' => $sectionA1->id,
                'attendances' => [
                    $studentA1->id => 'present',
                    $studentB1->id => 'absent',
                ],
            ])
            ->assertSessionHasErrors('attendances');

        $this->assertDatabaseCount('attendances', 0);

        // 2. Mixed batch with a student from a different class/section in same institution -> ENTIRE batch rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.attendance.store'), [
                'date' => '2026-06-15',
                'class_id' => $classA1->id,
                'section_id' => $sectionA1->id,
                'attendances' => [
                    $studentA1->id => 'present',
                    $studentA2->id => 'absent',
                ],
            ])
            ->assertSessionHasErrors('attendances');

        $this->assertDatabaseCount('attendances', 0);

        // 3. Valid batch succeeds and does NOT falsely claim SMS was sent
        $response = $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.attendance.store'), [
                'date' => '2026-06-15',
                'class_id' => $classA1->id,
                'section_id' => $sectionA1->id,
                'attendances' => [
                    $studentA1->id => 'absent',
                ],
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');
        $this->assertStringNotContainsString('SMS', (string) session('success'));

        $this->assertDatabaseHas('attendances', [
            'institution_id' => $instA->id,
            'student_id' => $studentA1->id,
            'status' => 'absent',
        ]);
    }

    public function test_store_teacher_creates_linked_user_account_and_blocks_cross_tenant_email_linking(): void
    {
        Storage::fake('public');

        $instA = $this->makeInstitution('TCH-A');
        $instB = $this->makeInstitution('TCH-B');
        $this->makeAcademicYear($instA);
        $this->makeAcademicYear($instB);

        $adminA = User::factory()->create([
            'institution_id' => $instA->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        $otherInstUser = User::factory()->create([
            'institution_id' => $instB->id,
            'email' => 'shared-teacher@other.edu.bd',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $fakePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        // 1. Cross-tenant email must be rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.teachers.store'), [
                'name' => 'Cross Tenant Teacher',
                'email' => $otherInstUser->email,
                'password' => 'secret123',
                'photo' => UploadedFile::fake()->createWithContent('cross.png', $fakePng),
                'designation' => 'Lecturer',
                'department' => 'Physics',
                'phone' => '01711112222',
            ])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('teachers', ['email' => $otherInstUser->email]);

        // 2. New teacher with explicit password creates both Teacher & User with hashed password and linked user_id
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.teachers.store'), [
                'name' => 'মোঃ কামরুল হাসান',
                'email' => 'kamrul@tch-a.edu.bd',
                'password' => 'Teacher@123',
                'photo' => UploadedFile::fake()->createWithContent('kamrul.png', $fakePng),
                'designation' => 'সিনিয়র শিক্ষক',
                'department' => 'গণিত',
                'phone' => '01733334444',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $teacher = Teacher::where('email', 'kamrul@tch-a.edu.bd')->firstOrFail();
        $user = User::where('email', 'kamrul@tch-a.edu.bd')->firstOrFail();

        $this->assertSame($user->id, $teacher->user_id);
        $this->assertSame($instA->id, $user->institution_id);
        $this->assertSame('teacher', $user->role);
        $this->assertSame('active', $user->status);
        $this->assertTrue(Hash::check('Teacher@123', $user->password));
        $this->assertFalse((bool) $user->must_change_password);

        // 3. New teacher without password creates User with temporary password and must_change_password = true
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.teachers.store'), [
                'name' => 'ফারহানা আক্তার',
                'email' => 'farhana@tch-a.edu.bd',
                'photo' => UploadedFile::fake()->createWithContent('farhana.png', $fakePng),
                'designation' => 'সহকারী শিক্ষক',
                'department' => 'বাংলা',
                'phone' => '01755556666',
            ])
            ->assertSessionHasNoErrors();

        $teacher2 = Teacher::where('email', 'farhana@tch-a.edu.bd')->firstOrFail();
        $user2 = User::where('email', 'farhana@tch-a.edu.bd')->firstOrFail();

        $this->assertSame($user2->id, $teacher2->user_id);
        $this->assertTrue((bool) $user2->must_change_password);

        // 4. Existing unlinked same-institution teacher User gets linked cleanly; duplicate link is rejected
        $unlinkedSameInstUser = User::factory()->create([
            'institution_id' => $instA->id,
            'email' => 'precreated@tch-a.edu.bd',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.teachers.store'), [
                'name' => 'প্রি-ক্রিয়েটেড শিক্ষক',
                'email' => 'precreated@tch-a.edu.bd',
                'photo' => UploadedFile::fake()->createWithContent('pre.png', $fakePng),
                'designation' => 'প্রভাষক',
                'department' => 'ইংরেজি',
                'phone' => '01777778888',
            ])
            ->assertSessionHasNoErrors();

        $linkedTeacher = Teacher::where('email', 'precreated@tch-a.edu.bd')->firstOrFail();
        $this->assertSame($unlinkedSameInstUser->id, $linkedTeacher->user_id);

        // Second attempt with same email must be rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.teachers.store'), [
                'name' => 'ডুপ্লিকেট শিক্ষক',
                'email' => 'precreated@tch-a.edu.bd',
                'photo' => UploadedFile::fake()->createWithContent('dup.png', $fakePng),
                'designation' => 'প্রভাষক',
                'department' => 'ইংরেজি',
                'phone' => '01799990000',
            ])
            ->assertSessionHasErrors('email');
    }
}
