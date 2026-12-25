<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentAndTeacherLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function makeInstitution(string $code = 'LIFE-01'): Institution
    {
        return Institution::create([
            'name' => "School {$code}",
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

    public function test_student_admission_enforces_sequence_duplicate_checks_roll_uniqueness_transfer_and_graduation(): void
    {
        Storage::fake('public');

        $institution = $this->makeInstitution('ST-LIFE');
        $admin = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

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

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'academic_year_id' => $year->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);

        $fakePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        // 1. Admit first student with birth_certificate_no & roll 1
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.students.store'), [
                'name' => 'আরিফুর রহমান',
                'email' => 'arif@st-life.edu.bd',
                'photo' => UploadedFile::fake()->createWithContent('arif.png', $fakePng),
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'roll_number' => 1,
                'gender' => 'male',
                'birth_certificate_no' => 'BRC-2010-0001',
                'guardian_phone' => '01711111111',
            ])
            ->assertSessionHasNoErrors();

        $student1 = Student::where('birth_certificate_no', 'BRC-2010-0001')->firstOrFail();
        $this->assertNotNull($student1->user_id);
        $this->assertStringContainsString('ST-LIFE-ADM-', $student1->admission_number);

        // 2. Duplicate birth_certificate_no must be rejected
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.students.store'), [
                'name' => 'আরিফুর ডুপ্লিকেট',
                'email' => 'arif2@st-life.edu.bd',
                'photo' => UploadedFile::fake()->createWithContent('arif2.png', $fakePng),
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'roll_number' => 2,
                'gender' => 'male',
                'birth_certificate_no' => 'BRC-2010-0001',
                'guardian_phone' => '01722222222',
            ])
            ->assertSessionHasErrors('birth_certificate_no');

        // 3. Duplicate roll_number in same year + class + section must be rejected
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.students.store'), [
                'name' => 'নতুন শিক্ষার্থী রোল ডুপ্লিকেট',
                'email' => 'dup-roll@st-life.edu.bd',
                'photo' => UploadedFile::fake()->createWithContent('dup.png', $fakePng),
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'roll_number' => 1,
                'gender' => 'female',
                'birth_certificate_no' => 'BRC-2010-0002',
                'guardian_phone' => '01733333333',
            ])
            ->assertSessionHasErrors('roll_number');

        // 4. Admit second student with roll 2 -> DB sequence increments admission number
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.students.store'), [
                'name' => 'সাদিয়া ইসলাম',
                'email' => 'sadia@st-life.edu.bd',
                'photo' => UploadedFile::fake()->createWithContent('sadia.png', $fakePng),
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'roll_number' => 2,
                'gender' => 'female',
                'birth_certificate_no' => 'BRC-2010-0002',
                'guardian_phone' => '01744444444',
            ])
            ->assertSessionHasNoErrors();

        $student2 = Student::where('birth_certificate_no', 'BRC-2010-0002')->firstOrFail();
        $this->assertNotSame($student1->admission_number, $student2->admission_number);

        // 5. Dedicated Student Transfer workflow updates student, enrollment, and deactivates user + sessions
        DB::table('sessions')->insert([
            'id' => 'student1-session',
            'user_id' => $student1->user_id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('student'),
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.students.transfer', $student1), [
                'transferred_to_institution' => 'Dhaka College',
                'transfer_reason' => 'Family relocation',
            ])
            ->assertSessionHas('success');

        $student1->refresh();
        $this->assertSame('transferred', $student1->status);
        $this->assertSame('Dhaka College', $student1->transferred_to_institution);
        $this->assertSame('inactive', $student1->user->fresh()->status);
        $this->assertDatabaseMissing('sessions', ['id' => 'student1-session']);
        $this->assertSame('transferred', StudentEnrollment::where('student_id', $student1->id)->value('status'));

        // 6. Dedicated Student Graduation workflow
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.students.graduate', $student2), [
                'graduation_note' => 'Completed SSC with GPA 5.00',
            ])
            ->assertSessionHas('success');

        $student2->refresh();
        $this->assertSame('graduated', $student2->status);
        $this->assertNotNull($student2->graduated_at);
        $this->assertSame('graduated', StudentEnrollment::where('student_id', $student2->id)->value('status'));
    }

    public function test_teacher_suspend_history_delete_guard_and_transfer_history(): void
    {
        Storage::fake('public');

        $institution = $this->makeInstitution('TCH-LIFE');
        $admin = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        $fakePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        // Create teacher via controller (DB sequence + atomic user creation)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teachers.store'), [
                'name' => 'ড. আনিসুর রহমান',
                'email' => 'anisur@tch-life.edu.bd',
                'password' => 'Secret@123',
                'photo' => UploadedFile::fake()->createWithContent('anis.png', $fakePng),
                'designation' => 'সহকারী শিক্ষক',
                'department' => 'গণিত',
                'phone' => '01755555555',
            ])
            ->assertSessionHasNoErrors();

        $teacher = Teacher::where('email', 'anisur@tch-life.edu.bd')->firstOrFail();

        // Add Leave history -> destroyTeacher MUST be blocked
        TeacherLeave::create([
            'institution_id' => $institution->id,
            'teacher_id' => $teacher->id,
            'title' => 'Casual Leave',
            'leave_type' => 'casual',
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-02',
            'total_days' => 2,
            'reason' => 'Personal',
            'status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.teachers.destroy', $teacher))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('teachers', ['id' => $teacher->id]);

        // Suspend teacher -> deactivates linked user & purges DB sessions while preserving history
        DB::table('sessions')->insert([
            'id' => 'teacher-session-1',
            'user_id' => $teacher->user_id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('teacher'),
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teachers.status', $teacher), [
                'status' => 'suspended',
            ])
            ->assertSessionHas('success');

        $this->assertSame('suspended', $teacher->fresh()->status);
        $this->assertSame('inactive', $teacher->user->fresh()->status);
        $this->assertDatabaseMissing('sessions', ['id' => 'teacher-session-1']);

        // Record internal teacher transfer -> updates department/designation and stores transfer history
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teachers.transfer', $teacher), [
                'transfer_type' => 'internal',
                'to_department' => 'পদার্থবিজ্ঞান',
                'to_designation' => 'সিনিয়র শিক্ষক',
                'effective_date' => '2026-07-01',
                'reason' => 'Promotion and department realignment',
            ])
            ->assertSessionHas('success');

        $teacher->refresh();
        $this->assertSame('পদার্থবিজ্ঞান', $teacher->department);
        $this->assertSame('সিনিয়র শিক্ষক', $teacher->designation);
        $this->assertDatabaseHas('teacher_transfers', [
            'teacher_id' => $teacher->id,
            'from_department' => 'গণিত',
            'to_department' => 'পদার্থবিজ্ঞান',
            'transfer_type' => 'internal',
        ]);
    }
}
