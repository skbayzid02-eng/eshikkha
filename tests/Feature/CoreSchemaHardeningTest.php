<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherEmploymentHistory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class CoreSchemaHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_institutions_allow_multiple_null_eiin_block_duplicate_eiin_and_archive_safely_without_cascade_loss(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        // 1. Two institutions with NULL EIIN are both allowed
        $this->actingAs($superAdmin)
            ->post(route('super-admin.institutions.store'), [
                'name' => 'Null EIIN School 1',
                'type' => 'school',
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'phone' => '01711111111',
                'email' => 'null1@school.edu.bd',
                'eiin' => '',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($superAdmin)
            ->post(route('super-admin.institutions.store'), [
                'name' => 'Null EIIN School 2',
                'type' => 'school',
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'phone' => '01722222222',
                'email' => 'null2@school.edu.bd',
                'eiin' => '',
            ])
            ->assertSessionHasNoErrors();

        // 2. Non-null EIIN is unique (second institution with same EIIN rejected)
        $this->actingAs($superAdmin)
            ->post(route('super-admin.institutions.store'), [
                'name' => 'EIIN School 1',
                'type' => 'school',
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'phone' => '01733333333',
                'email' => 'eiin1@school.edu.bd',
                'eiin' => '108001',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($superAdmin)
            ->post(route('super-admin.institutions.store'), [
                'name' => 'EIIN School Duplicate',
                'type' => 'school',
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'phone' => '01744444444',
                'email' => 'eiin2@school.edu.bd',
                'eiin' => '108001',
            ])
            ->assertSessionHasErrors('eiin');

        // 3. Archiving institution suspends it, soft-deletes it, purges user sessions, and preserves student records
        $institution = Institution::where('eiin', '108001')->firstOrFail();
        $instAdmin = User::where('institution_id', $institution->id)->firstOrFail();

        $year = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);
        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'medium' => 'bangla',
        ]);
        $sec = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'academic_year_id' => $year->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);
        $student = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $sec->id,
            'admission_number' => 'EIIN-001',
            'roll_number' => 1,
            'name' => 'Preserved Student',
            'gender' => 'male',
            'guardian_name' => 'G',
            'guardian_phone' => '01755555555',
            'status' => 'active',
        ]);

        DB::table('sessions')->insert([
            'id' => 'arch-inst-session',
            'user_id' => $instAdmin->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        $this->actingAs($superAdmin)
            ->post(route('super-admin.institutions.archive', $institution))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('institutions', ['id' => $institution->id]);
        $this->assertDatabaseHas('students', ['id' => $student->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'arch-inst-session']);
    }

    public function test_academic_classes_infer_program_type_and_sections_enforce_institution_year_sync_and_history_protection(): void
    {
        $instA = Institution::create([
            'name' => 'School A',
            'slug' => 'school-a',
            'code' => 'SCH-A',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01711111111',
            'email' => 'a@school.edu.bd',
            'status' => 'active',
            'portal_token' => Str::random(32),
        ]);
        $instB = Institution::create([
            'name' => 'School B',
            'slug' => 'school-b',
            'code' => 'SCH-B',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01722222222',
            'email' => 'b@school.edu.bd',
            'status' => 'active',
            'portal_token' => Str::random(32),
        ]);

        $adminA = User::factory()->create([
            'institution_id' => $instA->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        $yearA = AcademicYear::create([
            'institution_id' => $instA->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        // 1. Store class with program_type inference (Vocational)
        $this->actingAs($adminA)
            ->withSession([
                'active_institution_id' => $instA->id,
                'active_academic_year_id' => $yearA->id,
            ])
            ->post(route('institution.classes.store'), [
                'name' => 'Vocational Class 9',
                'numeric_level' => 9,
                'medium' => 'bangla',
            ])
            ->assertSessionHasNoErrors();

        $classA = AcademicClass::where('name', 'Vocational Class 9')->firstOrFail();
        $this->assertSame('vocational', $classA->program_type);

        // 2. Section linked to another institution's class throws InvalidArgumentException
        $crossTenantRejected = false;
        try {
            Section::create([
                'institution_id' => $instB->id,
                'academic_class_id' => $classA->id,
                'academic_year_id' => $yearA->id,
                'name' => 'Illegal Cross Section',
                'shift' => 'morning',
            ]);
        } catch (InvalidArgumentException) {
            $crossTenantRejected = true;
        }
        $this->assertTrue($crossTenantRejected, 'Cross-institution Section->AcademicClass link must be rejected.');

        // 3. Section academic_year_id automatically syncs to class academic_year_id
        $sec = Section::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $classA->id,
            'academic_year_id' => null,
            'name' => 'Science B',
            'shift' => 'morning',
        ]);
        $this->assertSame($yearA->id, $sec->academic_year_id);

        // 4. Section with historical enrollment is soft-deleted (preserving enrollment history)
        $otherClass = AcademicClass::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'name' => 'Class 10',
            'numeric_level' => 10,
            'medium' => 'bangla',
        ]);
        $otherSec = Section::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $otherClass->id,
            'academic_year_id' => $yearA->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);
        $student = Student::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $otherClass->id,
            'section_id' => $otherSec->id,
            'admission_number' => 'SEC-HIST-01',
            'roll_number' => 1,
            'name' => 'Historical Student',
            'gender' => 'male',
            'guardian_name' => 'G',
            'guardian_phone' => '01766666666',
            'status' => 'active',
        ]);
        $enrollment = StudentEnrollment::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'student_id' => $student->id,
            'academic_class_id' => $classA->id,
            'section_id' => $sec->id,
            'roll_number' => 1,
            'status' => 'promoted',
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->delete(route('institution.sections.destroy', $sec->id))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('sections', ['id' => $sec->id]);
        $this->assertDatabaseHas('student_enrollments', [
            'id' => $enrollment->id,
            'section_id' => $sec->id,
        ]);
    }

    public function test_students_teachers_and_attendances_enforce_unique_keys_soft_deletes_status_policy_and_tenant_guards(): void
    {
        $instA = Institution::create([
            'name' => 'Inst A',
            'slug' => 'inst-a-35',
            'code' => 'IA-35',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01711111111',
            'email' => 'ia35@school.edu.bd',
            'status' => 'active',
            'portal_token' => Str::random(32),
        ]);
        $instB = Institution::create([
            'name' => 'Inst B',
            'slug' => 'inst-b-35',
            'code' => 'IB-35',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01722222222',
            'email' => 'ib35@school.edu.bd',
            'status' => 'active',
            'portal_token' => Str::random(32),
        ]);

        $yearA = AcademicYear::create([
            'institution_id' => $instA->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);
        $yearB = AcademicYear::create([
            'institution_id' => $instB->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        $classA = AcademicClass::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'medium' => 'bangla',
        ]);
        $secA = Section::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $classA->id,
            'academic_year_id' => $yearA->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);

        // 1. Student unique (institution_id, id_card_number) & SoftDelete preserves attendance
        $student1 = Student::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $classA->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-35-1',
            'id_card_number' => 'IDC-35-001',
            'roll_number' => 1,
            'name' => 'Student 1',
            'gender' => 'male',
            'guardian_name' => 'G1',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        $dupIdCardBlocked = false;
        try {
            Student::create([
                'institution_id' => $instA->id,
                'academic_class_id' => $classA->id,
                'section_id' => $secA->id,
                'admission_number' => 'ADM-35-2',
                'id_card_number' => 'IDC-35-001',
                'roll_number' => 2,
                'name' => 'Student 2',
                'gender' => 'male',
                'guardian_name' => 'G2',
                'guardian_phone' => '01722222222',
                'status' => 'active',
            ]);
        } catch (QueryException) {
            $dupIdCardBlocked = true;
        }
        $this->assertTrue($dupIdCardBlocked, 'Duplicate id_card_number in same institution must be blocked.');

        $att = Attendance::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'student_id' => $student1->id,
            'date' => '2026-06-15',
            'status' => 'half_day',
        ]);

        $student1->delete();
        $this->assertSoftDeleted('students', ['id' => $student1->id]);
        $this->assertDatabaseHas('attendances', ['id' => $att->id]);

        // 2. Teacher unique user_id, employment history, and SoftDelete preserves attendance
        $teacherUser = User::factory()->create([
            'institution_id' => $instA->id,
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $teacher1 = Teacher::create([
            'institution_id' => $instA->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'EMP-36-1',
            'id_card_number' => 'TIDC-36-1',
            'name' => 'Teacher One',
            'designation' => 'Lecturer',
            'department' => 'Math',
            'phone' => '01733333333',
            'email' => 't1@ia35.edu.bd',
            'status' => 'active',
        ]);

        $dupTeacherUserBlocked = false;
        try {
            Teacher::create([
                'institution_id' => $instA->id,
                'user_id' => $teacherUser->id,
                'employee_id' => 'EMP-36-2',
                'id_card_number' => 'TIDC-36-2',
                'name' => 'Teacher Duplicate User',
                'designation' => 'Lecturer',
                'department' => 'Math',
                'phone' => '01744444444',
                'email' => 't2@ia35.edu.bd',
                'status' => 'active',
            ]);
        } catch (QueryException) {
            $dupTeacherUserBlocked = true;
        }
        $this->assertTrue($dupTeacherUserBlocked, 'Linking same user_id to two teachers must be blocked.');

        TeacherEmploymentHistory::create([
            'institution_id' => $instA->id,
            'teacher_id' => $teacher1->id,
            'designation' => 'Lecturer',
            'department' => 'Math',
            'status' => 'active',
            'start_date' => '2026-01-01',
        ]);

        $tAtt = Attendance::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'teacher_id' => $teacher1->id,
            'date' => '2026-06-15',
            'status' => 'present',
        ]);

        $teacher1->delete();
        $this->assertSoftDeleted('teachers', ['id' => $teacher1->id]);
        $this->assertDatabaseHas('attendances', ['id' => $tAtt->id]);

        // 3. Attendance rejects invalid status and cross-institution academic_year_id
        $invalidStatusBlocked = false;
        try {
            Attendance::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'date' => '2026-06-16',
                'status' => 'unknown_status',
            ]);
        } catch (InvalidArgumentException) {
            $invalidStatusBlocked = true;
        }
        $this->assertTrue($invalidStatusBlocked);

        $crossYearBlocked = false;
        try {
            Attendance::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearB->id,
                'date' => '2026-06-16',
                'status' => 'present',
            ]);
        } catch (InvalidArgumentException) {
            $crossYearBlocked = true;
        }
        $this->assertTrue($crossYearBlocked);
    }
}
