<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\ClassRoutine;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherExaminationMarksTest extends TestCase
{
    use RefreshDatabase;

    public function test_exams_filtering_section_marks_decimal_validation_dedup_and_teacher_authorization(): void
    {
        $inst = Institution::create([
            'name' => 'Exam Model School',
            'slug' => 'exam-model-school',
            'code' => 'EXM-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Uttara',
            'phone' => '01700000800',
            'email' => 'exm@example.com',
            'address' => 'Dhaka',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9']);
        $class10 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 10']);
        $sec9A = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'Section A']);
        $sec9B = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'Section B']);
        $sec10A = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class10->id, 'name' => 'Section A']);

        $teacherUser = User::create([
            'name' => 'Exam Teacher',
            'email' => 'exam.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $teacher = Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'EMP-EXM-1',
            'name' => 'Exam Teacher',
            'designation' => 'Lecturer',
            'department' => 'ICT',
            'phone' => '01711000901',
            'email' => 'exam.teacher@example.com',
            'status' => 'active',
        ]);

        // Teacher is assigned ONLY to Class 9 via ClassRoutine
        ClassRoutine::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'teacher_id' => $teacher->id,
            'day' => 'Sunday',
            'period_number' => 1,
            'subject' => 'ICT',
            'start_time' => '09:00:00',
            'end_time' => '09:45:00',
        ]);

        $subject9 = Subject::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'name' => 'ICT',
            'code' => 'ICT-9',
            'full_marks' => 50,
            'pass_marks' => 17,
        ]);

        $exam9 = Exam::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'title' => 'Class 9 Half Yearly',
            'session_year' => '2026',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
        ]);
        $exam10 = Exam::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class10->id,
            'title' => 'Class 10 Half Yearly',
            'session_year' => '2026',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
        ]);

        $s9A = Student::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'name' => 'Student 9A',
            'admission_number' => 'EXM-S-1',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'G1',
            'guardian_phone' => '01711111301',
            'status' => 'active',
        ]);
        Student::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $sec9B->id,
            'name' => 'Student 9B',
            'admission_number' => 'EXM-S-2',
            'roll_number' => '2',
            'gender' => 'female',
            'guardian_name' => 'G2',
            'guardian_phone' => '01711111302',
            'status' => 'active',
        ]);
        $s10A = Student::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class10->id,
            'section_id' => $sec10A->id,
            'name' => 'Student 10A',
            'admission_number' => 'EXM-S-3',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'G3',
            'guardian_phone' => '01711111303',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUser);

        // 46 & 47: Filter exams by class_id=Class 9 -> returns only Class 9 exam
        $this->getJson('/api/teacher/exams?class_id='.$class9->id)
            ->assertOk()
            ->assertJsonCount(1, 'exams')
            ->assertJsonPath('exams.0.id', $exam9->id)
            ->assertJsonPath('subjects.0.full_marks', 50);

        // 49 & 55: Section-scoped marks loading returns ONLY Section A student with subject's full_marks (50)
        $this->getJson('/api/teacher/marks?exam_id='.$exam9->id.'&subject_name=ICT&class_id='.$class9->id.'&section_id='.$sec9A->id)
            ->assertOk()
            ->assertJsonCount(1, 'entries')
            ->assertJsonPath('entries.0.student_id', $s9A->id)
            ->assertJsonPath('entries.0.total_marks', 50);

        // 50: Obtained marks > Full marks MUST be rejected (422), never silently clamped
        $this->postJson('/api/teacher/marks', [
            'exam_id' => $exam9->id,
            'subject_id' => $subject9->id,
            'subject_name' => 'ICT',
            'marks' => [
                ['student_id' => $s9A->id, 'obtained_marks' => 55, 'total_marks' => 50],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'marks_exceed_full_marks');

        // 56: Teacher unauthorized for Class 10 exam -> rejected (403)
        $this->postJson('/api/teacher/marks', [
            'exam_id' => $exam10->id,
            'subject_name' => 'ICT',
            'marks' => [
                ['student_id' => $s10A->id, 'obtained_marks' => 40, 'total_marks' => 50],
            ],
        ])->assertStatus(403)
            ->assertJsonPath('error_code', 'unauthorized_class_subject');

        // 51 & 54: Decimal marks (42.75 / 50) saved accurately, and re-submit updates without duplicates
        $this->postJson('/api/teacher/marks', [
            'exam_id' => $exam9->id,
            'subject_id' => $subject9->id,
            'subject_name' => 'ICT',
            'marks' => [
                ['student_id' => $s9A->id, 'obtained_marks' => 42.75, 'total_marks' => 50],
            ],
        ])->assertOk()->assertJsonPath('saved_count', 1);

        $this->postJson('/api/teacher/marks', [
            'exam_id' => $exam9->id,
            'subject_id' => $subject9->id,
            'subject_name' => 'ICT',
            'marks' => [
                ['student_id' => $s9A->id, 'obtained_marks' => 44.5, 'total_marks' => 50],
            ],
        ])->assertOk();

        $this->assertSame(1, ExamResult::where('exam_id', $exam9->id)->where('student_id', $s9A->id)->count());
        $saved = ExamResult::where('exam_id', $exam9->id)->where('student_id', $s9A->id)->first();
        $this->assertEquals(44.5, (float) $saved->obtained_marks);
        $this->assertSame('A+', $saved->grade);
    }
}
