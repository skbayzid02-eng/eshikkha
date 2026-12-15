<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\ResultEngineSetting;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionResultEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_result_engine_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.result-engine'))
            ->assertOk()
            ->assertSee('রেজাল্ট ইঞ্জিন (Result Engine)')
            ->assertSee('গ্রেডিং ইঞ্জিন কনফিগারেশন ও অটো-মেধাক্রম');
    }

    public function test_bulk_marks_entry_saves_marks_and_computes_highest_marks_gpa_and_merit_rank(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        [$exam, $students] = $this->createExamWithThreeStudents($institution);

        // Enter Bangla marks via bulk endpoint
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.result-engine.bulk-marks'), [
                'exam_id' => $exam->id,
                'subject_name' => 'বাংলা ১ম পত্র',
                'total_marks' => 100,
                'rows' => [
                    ['student_id' => $students[0]->id, 'theory_marks' => 60, 'practical_marks' => 0, 'internal_marks' => 25], // 85 -> A+ (5.0)
                    ['student_id' => $students[1]->id, 'theory_marks' => 50, 'practical_marks' => 0, 'internal_marks' => 22], // 72 -> A (4.0)
                    ['student_id' => $students[2]->id, 'theory_marks' => 20, 'practical_marks' => 0, 'internal_marks' => 5],  // 25 -> F (0.0)
                ],
            ])
            ->assertRedirect();

        // Enter Math marks via bulk endpoint
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.result-engine.bulk-marks'), [
                'exam_id' => $exam->id,
                'subject_name' => 'সাধারণ গণিত',
                'total_marks' => 100,
                'rows' => [
                    ['student_id' => $students[0]->id, 'obtained_marks' => 90], // A+ (5.0)
                    ['student_id' => $students[1]->id, 'obtained_marks' => 82], // A+ (5.0)
                    ['student_id' => $students[2]->id, 'obtained_marks' => 95], // A+ (5.0), but failed Bangla!
                ],
            ])
            ->assertRedirect();

        // Verify subject highest_marks updated on all rows
        $banglaHighest = ExamResult::where('exam_id', $exam->id)
            ->where('subject_name', 'বাংলা ১ম পত্র')
            ->firstOrFail()->highest_marks;
        $this->assertEquals(85.0, $banglaHighest);

        $mathHighest = ExamResult::where('exam_id', $exam->id)
            ->where('subject_name', 'সাধারণ গণিত')
            ->firstOrFail()->highest_marks;
        $this->assertEquals(95.0, $mathHighest);

        // Verify StudentExamSummary merit ranking & status
        $s0 = StudentExamSummary::where('exam_id', $exam->id)->where('student_id', $students[0]->id)->firstOrFail();
        $s1 = StudentExamSummary::where('exam_id', $exam->id)->where('student_id', $students[1]->id)->firstOrFail();
        $s2 = StudentExamSummary::where('exam_id', $exam->id)->where('student_id', $students[2]->id)->firstOrFail();

        $this->assertSame(1, $s0->class_merit_rank);
        $this->assertSame('passed', $s0->status);
        $this->assertEquals(5.0, $s0->gpa);
        $this->assertSame('A+', $s0->grade);

        $this->assertSame(2, $s1->class_merit_rank);
        $this->assertSame('passed', $s1->status);
        $this->assertEquals(4.5, $s1->gpa);

        // Student 2 failed Bangla so even with 95 in Math, overall is failed (GPA 0.00) and ranked #3
        $this->assertSame(3, $s2->class_merit_rank);
        $this->assertSame('failed', $s2->status);
        $this->assertEquals(0.0, $s2->gpa);
        $this->assertSame('F', $s2->grade);
    }

    public function test_result_engine_supports_optional_4th_subject_bonus_and_uni_4_scale(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        [$exam, $students] = $this->createExamWithThreeStudents($institution);
        $stu = $students[0];

        // Two mandatory subjects (GP 4.0 and 4.0 -> avg 4.0) + one optional 4th subject (GP 5.0 -> bonus (5-2)/2 = 1.5 -> capped at 5.0)
        ExamResult::create([
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'student_id' => $stu->id,
            'subject_name' => 'বাংলা',
            'total_marks' => 100,
            'obtained_marks' => 75,
            'grade' => 'A',
            'grade_point' => 4.0,
        ]);
        ExamResult::create([
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'student_id' => $stu->id,
            'subject_name' => 'ইংরেজি',
            'total_marks' => 100,
            'obtained_marks' => 72,
            'grade' => 'A',
            'grade_point' => 4.0,
        ]);
        ExamResult::create([
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'student_id' => $stu->id,
            'subject_name' => 'উচ্চতর গণিত',
            'total_marks' => 100,
            'obtained_marks' => 88,
            'grade' => 'A+',
            'grade_point' => 5.0,
        ]);

        // Process with bd_5 and optional 4th subject
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.result-engine.process'), [
                'exam_id' => $exam->id,
                'grading_scale' => 'bd_5',
                'pass_percentage' => 33,
                'optional_subject_name' => 'উচ্চতর গণিত',
            ])
            ->assertRedirect(route('institution.result-engine', ['exam_id' => $exam->id]))
            ->assertSessionHas('success');

        $summary = StudentExamSummary::where('exam_id', $exam->id)->where('student_id', $stu->id)->firstOrFail();
        $this->assertEquals(5.0, $summary->gpa);
        $this->assertSame('A+', $summary->grade);

        // Now switch to University 4.00 scale (75 -> 3.75, 72 -> 3.50, 88 -> 4.00 => avg 3.75 => A)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.result-engine.process'), [
                'exam_id' => $exam->id,
                'grading_scale' => 'uni_4',
                'pass_percentage' => 40,
                'optional_subject_name' => '',
            ])
            ->assertRedirect(route('institution.result-engine', ['exam_id' => $exam->id]));

        $summary->refresh();
        $this->assertEquals(3.75, $summary->gpa);
        $this->assertSame('A', $summary->grade);

        $setting = ResultEngineSetting::where('exam_id', $exam->id)->firstOrFail();
        $this->assertSame('uni_4', $setting->grading_scale);
        $this->assertEquals(40.0, $setting->pass_percentage);
    }

    public function test_can_publish_results_with_notice_and_render_print_and_csv_exports(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        [$exam, $students] = $this->createExamWithThreeStudents($institution);

        ExamResult::create([
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'student_id' => $students[0]->id,
            'subject_name' => 'বিজ্ঞান',
            'total_marks' => 100,
            'obtained_marks' => 84,
            'grade' => 'A+',
            'grade_point' => 5.0,
        ]);

        // Publish with notice
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.result-engine.publish'), [
                'exam_id' => $exam->id,
                'publish' => 1,
                'send_notice' => 1,
            ])
            ->assertRedirect(route('institution.result-engine', ['exam_id' => $exam->id]));

        $setting = ResultEngineSetting::where('exam_id', $exam->id)->firstOrFail();
        $this->assertTrue($setting->is_published);
        $this->assertNotNull($setting->published_at);
        $this->assertTrue(Notice::where('institution_id', $institution->id)->where('title', 'like', "%{$exam->title}%")->exists());

        // Print views: tabulation, merit, marksheets
        foreach (['tabulation', 'merit', 'marksheets'] as $mode) {
            $this->actingAs($admin)
                ->withSession(['active_institution_id' => $institution->id])
                ->get(route('institution.result-engine.print', ['exam_id' => $exam->id, 'mode' => $mode]))
                ->assertOk()
                ->assertSee($students[0]->name);
        }

        // CSV Export
        $csvResponse = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.result-engine.export-csv', ['exam_id' => $exam->id]));

        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));
        $this->assertStringContainsString($students[0]->name, $csvResponse->streamedContent());
    }

    public function test_combined_multi_exam_engine_calculates_weighted_results(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        [$exam1, $students] = $this->createExamWithThreeStudents($institution);
        $exam2 = Exam::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $exam1->academic_class_id,
            'title' => 'বার্ষিক পরীক্ষা ২০২৬',
            'start_date' => now()->addMonths(4)->toDateString(),
            'end_date' => now()->addMonths(4)->addDays(5)->toDateString(),
            'session_year' => '2026',
        ]);

        ExamResult::create([
            'institution_id' => $institution->id,
            'exam_id' => $exam1->id,
            'student_id' => $students[0]->id,
            'subject_name' => 'গণিত',
            'total_marks' => 100,
            'obtained_marks' => 70,
            'grade' => 'A',
            'grade_point' => 4.0,
        ]);
        ExamResult::create([
            'institution_id' => $institution->id,
            'exam_id' => $exam2->id,
            'student_id' => $students[0]->id,
            'subject_name' => 'গণিত',
            'total_marks' => 100,
            'obtained_marks' => 90,
            'grade' => 'A+',
            'grade_point' => 5.0,
        ]);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.result-engine', [
                'exam_id' => $exam1->id,
                'tab' => 'combined',
                'combine_weights' => [
                    $exam1->id => 30,
                    $exam2->id => 70,
                ],
            ]))
            ->assertOk()
            ->assertSee('সমন্বিত মেধাতালিকা (Combined Merit List)')
            ->assertSee($students[0]->name)
            ->assertSee('84%'); // 70*0.3 + 90*0.7 = 84%
    }

    public function test_cross_tenant_exam_processing_and_printing_are_blocked_with_404(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $otherInstitution = Institution::create([
                'name' => 'অন্য প্রতিষ্ঠান',
                'slug' => 'other-inst-result-engine',
                'code' => 'OTH-RE',
                'type' => 'school',
                'status' => 'active',
            ]);
            $instA = $institutions[0];
            $instB = $otherInstitution;
        } else {
            $instA = $institutions[0];
            $instB = $institutions[1];
        }

        $adminA = $this->getAdminUser($instA);
        [$examB] = $this->createExamWithThreeStudents($instB);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.result-engine.process'), [
                'exam_id' => $examB->id,
                'grading_scale' => 'bd_5',
                'pass_percentage' => 33,
            ])
            ->assertNotFound();

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->get(route('institution.result-engine.print', ['exam_id' => $examB->id, 'mode' => 'tabulation']))
            ->assertNotFound();
    }

    public function test_validation_rejects_invalid_grading_scale(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        [$exam] = $this->createExamWithThreeStudents($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.result-engine.process'), [
                'exam_id' => $exam->id,
                'grading_scale' => 'invalid_scale',
                'pass_percentage' => 33,
            ])
            ->assertSessionHasErrors('grading_scale');
    }

    private function getAdminUser(Institution $institution): User
    {
        return User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
    }

    /**
     * @return array{0: Exam, 1: array<int, Student>}
     */
    private function createExamWithThreeStudents(Institution $institution): array
    {
        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'রেজাল্ট ইঞ্জিন শ্রেণি '.uniqid(),
            'numeric_level' => 9,
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'ক',
            'shift' => 'day',
        ]);

        $exam = Exam::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'title' => 'অর্ধবার্ষিক পরীক্ষা ২০২৬',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
            'session_year' => '2026',
        ]);

        $students = [];
        foreach (['তানভীর আহমেদ', 'সাদিয়া ইসলাম', 'রাফি হোসেন'] as $idx => $name) {
            $students[] = Student::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'admission_number' => 'RE-'.$institution->id.'-'.uniqid().'-'.$idx,
                'roll_number' => (string) ($idx + 1),
                'name' => $name,
                'guardian_name' => 'অভিভাবক',
                'guardian_phone' => '0170000090'.$idx,
                'status' => 'active',
            ]);
        }

        return [$exam, $students];
    }
}
