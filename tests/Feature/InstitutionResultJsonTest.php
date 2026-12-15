<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class InstitutionResultJsonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_exams_page_displays_result_json_editor_and_export_controls(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.exams'))
            ->assertOk()
            ->assertSee('রেজাল্ট JSON এডিটর')
            ->assertSee('JSON ডাউনলোড')
            ->assertSee('পরীক্ষার রেজাল্ট JSON এডিটর ও ইমপোর্ট');
    }

    public function test_can_import_results_from_json_text_and_calculate_gpa(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $class = AcademicClass::where('institution_id', $institution->id)->firstOrFail();
        $student = Student::where('institution_id', $institution->id)
            ->where('academic_class_id', $class->id)
            ->firstOrFail();

        $payload = [
            'exam_title' => 'বার্ষিক পরীক্ষা ২০২৬',
            'classes' => [
                [
                    'class_id' => $class->id,
                    'class_name' => $class->name,
                    'students' => [
                        [
                            'student_id' => $student->id,
                            'roll_number' => $student->roll_number,
                            'student_name' => $student->name,
                            'subjects' => [
                                ['subject_name' => 'বাংলা ১ম পত্র', 'total_marks' => 100, 'obtained_marks' => 86],
                                ['subject_name' => 'সাধারণ গণিত', 'total_marks' => 100, 'obtained_marks' => 75],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.exams.import-json'), [
                'json_content' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $exam = Exam::where('institution_id', $institution->id)
            ->where('academic_class_id', $class->id)
            ->where('title', 'বার্ষিক পরীক্ষা ২০২৬')
            ->first();

        $this->assertNotNull($exam);

        $this->assertDatabaseHas('exam_results', [
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'subject_name' => 'বাংলা ১ম পত্র',
            'obtained_marks' => 86,
            'grade' => 'A+',
            'grade_point' => 5.0,
        ]);

        $this->assertDatabaseHas('exam_results', [
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'subject_name' => 'সাধারণ গণিত',
            'obtained_marks' => 75,
            'grade' => 'A',
            'grade_point' => 4.0,
        ]);

        $summary = StudentExamSummary::where('institution_id', $institution->id)
            ->where('exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->first();

        $this->assertNotNull($summary);
        $this->assertEquals(161.0, $summary->total_marks_obtained);
        $this->assertEquals(4.5, $summary->gpa);
        $this->assertEquals('A', $summary->grade);
        $this->assertEquals('passed', $summary->status);
    }

    public function test_can_import_results_from_uploaded_json_file_and_replace_existing(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $class = AcademicClass::where('institution_id', $institution->id)->firstOrFail();
        $student = Student::where('institution_id', $institution->id)
            ->where('academic_class_id', $class->id)
            ->firstOrFail();

        $oldExam = Exam::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'title' => 'পুরনো পরীক্ষা',
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-07',
            'session_year' => '2026',
        ]);

        ExamResult::create([
            'institution_id' => $institution->id,
            'exam_id' => $oldExam->id,
            'student_id' => $student->id,
            'subject_name' => 'পুরনো বিষয়',
            'total_marks' => 100,
            'obtained_marks' => 55,
            'grade' => 'B',
            'grade_point' => 3.0,
        ]);

        $payload = [
            'exam_title' => 'নতুন মূল্যায়ন ২০২৬',
            'classes' => [
                [
                    'class_name' => $class->name,
                    'students' => [
                        [
                            'roll_number' => $student->roll_number,
                            'student_name' => $student->name,
                            'subjects' => [
                                ['subject_name' => 'ইংরেজি ১ম পত্র', 'total_marks' => 100, 'obtained_marks' => 91],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $file = UploadedFile::fake()->createWithContent(
            'results.json',
            json_encode($payload, JSON_UNESCAPED_UNICODE)
        );

        $response = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.exams.import-json'), [
                'json_file' => $file,
                'replace_existing' => '1',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('exam_results', [
            'institution_id' => $institution->id,
            'subject_name' => 'পুরনো বিষয়',
        ]);

        $this->assertDatabaseHas('exam_results', [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'subject_name' => 'ইংরেজি ১ম পত্র',
            'obtained_marks' => 91,
            'grade' => 'A+',
        ]);
    }

    public function test_can_export_results_as_json(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $class = AcademicClass::where('institution_id', $institution->id)->firstOrFail();
        $student = Student::where('institution_id', $institution->id)
            ->where('academic_class_id', $class->id)
            ->firstOrFail();

        $exam = Exam::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'title' => 'এক্সপোর্ট টেস্ট পরীক্ষা',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-07',
            'session_year' => '2026',
        ]);

        ExamResult::create([
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'subject_name' => 'বিজ্ঞান',
            'total_marks' => 100,
            'obtained_marks' => 88,
            'grade' => 'A+',
            'grade_point' => 5.0,
        ]);

        $response = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.exams.export-json'));

        $response->assertOk();
        $response->assertHeader('Content-Disposition', 'attachment; filename="exam_results.json"');
        $response->assertJsonFragment([
            'institution_name' => $institution->name,
            'subject_name' => 'বিজ্ঞান',
            'obtained_marks' => 88,
        ]);
    }

    public function test_invalid_json_returns_error_and_does_not_modify_cross_tenant_records(): void
    {
        $institutions = Institution::take(2)->get();
        $firstInst = $institutions->first();
        $secondInst = $institutions->last();
        $admin = $this->getAdminUser($firstInst);

        $badResponse = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $firstInst->id])
            ->post(route('institution.exams.import-json'), [
                'json_content' => '{invalid-json',
            ]);

        $badResponse->assertRedirect();
        $badResponse->assertSessionHas('error');

        if ($secondInst && $secondInst->id !== $firstInst->id) {
            $otherClass = AcademicClass::where('institution_id', $secondInst->id)->first();
            $otherSection = $otherClass ? Section::where('academic_class_id', $otherClass->id)->first() : null;
            if ($otherClass && $otherSection) {
                $otherStudent = Student::create([
                    'institution_id' => $secondInst->id,
                    'academic_class_id' => $otherClass->id,
                    'section_id' => $otherSection->id,
                    'admission_number' => 'OTHER-999',
                    'roll_number' => 99,
                    'name' => 'Other Institution Student',
                    'gender' => 'male',
                    'guardian_name' => 'Guardian',
                    'guardian_phone' => '01711111111',
                ]);

                $payload = [
                    'exam_title' => 'Cross Tenant Exam',
                    'classes' => [
                        [
                            'class_name' => 'নতুন শ্রেণি',
                            'students' => [
                                [
                                    'student_id' => $otherStudent->id,
                                    'roll_number' => 99,
                                    'student_name' => 'Local Copy Student',
                                    'subjects' => [
                                        ['subject_name' => 'গণিত', 'total_marks' => 100, 'obtained_marks' => 90],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ];

                $this->actingAs($admin)
                    ->withSession(['active_institution_id' => $firstInst->id])
                    ->post(route('institution.exams.import-json'), [
                        'json_content' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    ])
                    ->assertSessionHas('success');

                $this->assertDatabaseMissing('exam_results', [
                    'institution_id' => $secondInst->id,
                    'student_id' => $otherStudent->id,
                ]);
            }
        }
    }

    public function test_imported_results_are_isolated_to_active_academic_year(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $year2027 = AcademicYear::firstOrCreate(
            ['institution_id' => $institution->id, 'name' => '2027'],
            [
                'start_date' => '2027-01-01',
                'end_date' => '2027-12-31',
                'is_current' => false,
                'status' => 'active',
            ]
        );

        $payload = [
            'academic_year' => '2027',
            'exam_title' => 'বার্ষিক পরীক্ষা ২০২৭',
            'classes' => [
                [
                    'class_name' => 'অষ্টম শ্রেণি ২০২৭',
                    'students' => [
                        [
                            'roll_number' => 1,
                            'student_name' => 'নতুন শিক্ষার্থী ২০২৭',
                            'subjects' => [
                                ['subject_name' => 'বাংলা', 'total_marks' => 100, 'obtained_marks' => 82],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2027->id,
            ])
            ->post(route('institution.exams.import-json'), [
                'json_content' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('exam_results', [
            'institution_id' => $institution->id,
            'academic_year_id' => $year2027->id,
            'subject_name' => 'বাংলা',
            'obtained_marks' => 82,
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
