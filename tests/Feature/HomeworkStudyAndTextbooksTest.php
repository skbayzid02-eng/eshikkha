<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Textbook;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HomeworkStudyAndTextbooksTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{institution: Institution, class: AcademicClass, section: Section, user: User, student: Student}
     */
    private function createStudentFixture(): array
    {
        $institution = Institution::create([
            'name' => 'Khulna Zilla School',
            'slug' => 'khulna-zilla-school-'.uniqid(),
            'code' => 'KZS-401',
            'eiin' => '117101',
            'type' => 'govt_high_school',
            'phone' => '01911000111',
            'email' => 'info@kzs.edu.bd',
            'address' => 'Khulna',
            'district' => 'Khulna',
            'division' => 'Khulna',
            'status' => 'active',
            'student_app_enabled' => true,
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 8',
            'numeric_level' => 8,
            'group' => 'general',
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'Rupsha',
            'shift' => 'morning',
            'room_number' => 'Room 208',
        ]);

        $user = User::create([
            'institution_id' => $institution->id,
            'name' => 'Arif Hossain',
            'email' => 'arif@kzs.edu.bd',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $user->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Arif Hossain',
            'roll_number' => '10',
            'admission_number' => 'KZS-ADM-2026-010',
            'gender' => 'male',
            'guardian_name' => 'Delwar Hossain',
            'guardian_phone' => '01911223344',
            'status' => 'active',
        ]);

        return [
            'institution' => $institution,
            'class' => $class,
            'section' => $section,
            'user' => $user,
            'student' => $student,
        ];
    }

    public function test_homework_submission_attachment_upload_duplicate_prevention_feedback_and_real_study_progress(): void
    {
        Storage::fake('public');
        $f = $this->createStudentFixture();

        Subject::create([
            'institution_id' => $f['institution']->id,
            'academic_class_id' => $f['class']->id,
            'group' => 'general',
            'name' => 'Mathematics',
            'code' => 'MATH-108',
            'full_marks' => 100,
            'pass_marks' => 33,
            'status' => 'active',
        ]);

        $hw1 = Homework::create([
            'institution_id' => $f['institution']->id,
            'academic_class_id' => $f['class']->id,
            'section_id' => $f['section']->id,
            'subject' => 'Mathematics',
            'title' => 'Algebra Exercise 4.1',
            'description' => 'Solve questions 1 to 10.',
            'assigned_date' => now()->toDateString(),
            'due_date' => now()->addDays(2)->toDateString(),
            'total_marks' => 20,
            'status' => 'due',
        ]);

        $hw2 = Homework::create([
            'institution_id' => $f['institution']->id,
            'academic_class_id' => $f['class']->id,
            'section_id' => $f['section']->id,
            'subject' => 'Mathematics',
            'title' => 'Geometry Exercise 6.2',
            'description' => 'Prove theorem 1.',
            'assigned_date' => now()->toDateString(),
            'due_date' => now()->addDays(4)->toDateString(),
            'total_marks' => 20,
            'status' => 'due',
        ]);

        $this->actingAs($f['user'], 'sanctum');

        // 49: Real study progress starts at 0% (0 of 2 homeworks submitted)
        $this->getJson('/api/student/study')
            ->assertStatus(200)
            ->assertJsonPath('subjects.0.progress', 0)
            ->assertJsonPath('subjects.0.completed_chapters', 0)
            ->assertJsonPath('subjects.0.chapters_count', 2);

        // 45: Invalid executable attachment rejected with 422
        $badFile = UploadedFile::fake()->create('malware.exe', 50, 'application/x-msdownload');
        $this->post("/api/student/homework/{$hw1->id}/submit", [
            'answer_text' => 'My answer',
            'attachment' => $badFile,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // 44 & 45: Valid PDF attachment upload succeeds
        $pdfFile = UploadedFile::fake()->create('algebra-solution.pdf', 120, 'application/pdf');
        $submitRes = $this->post("/api/student/homework/{$hw1->id}/submit", [
            'answer_text' => 'Completed all 10 algebra problems.',
            'attachment' => $pdfFile,
        ], ['Accept' => 'application/json']);

        $submitRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('submission.attachment_type', 'pdf')
            ->assertJsonPath('submission.attachment_name', 'algebra-solution.pdf');

        // 47: Duplicate submission of the SAME homework returns 409 Conflict
        $this->postJson("/api/student/homework/{$hw1->id}/submit", [
            'answer_text' => 'Duplicate retry attempt',
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_submission');

        // 49: Real study progress updates to 50% (1 of 2 homeworks submitted)
        $this->getJson('/api/student/study')
            ->assertStatus(200)
            ->assertJsonPath('subjects.0.progress', 50)
            ->assertJsonPath('subjects.0.completed_chapters', 1);

        // 48: Teacher grades & adds feedback -> student sees feedback in GET /api/student/homework
        $submission = HomeworkSubmission::where('homework_id', $hw1->id)
            ->where('student_id', $f['student']->id)
            ->firstOrFail();
        $submission->update([
            'status' => 'graded',
            'marks_obtained' => 19,
            'teacher_feedback' => 'খুব সুন্দর সমাধান! Clean steps.',
            'graded_at' => now(),
        ]);

        $hwListRes = $this->getJson('/api/student/homework')->assertStatus(200);
        $gradedHw = collect($hwListRes->json('homeworks'))->firstWhere('id', $hw1->id);
        $this->assertNotNull($gradedHw);
        $this->assertSame('graded', $gradedHw['status']);
        $this->assertSame(19, $gradedHw['marks_obtained']);
        $this->assertSame('খুব সুন্দর সমাধান! Clean steps.', $gradedHw['teacher_feedback']);
    }

    public function test_textbooks_returns_class_specific_books_and_distinguishes_old_vs_new_editions(): void
    {
        $f = $this->createStudentFixture();

        Textbook::create([
            'class_level' => 8,
            'class_name' => 'Class 8',
            'class_name_bn' => 'অষ্টম শ্রেণি',
            'title' => 'গণিত (নতুন সংস্করণ)',
            'english_title' => 'Mathematics (New)',
            'subject' => 'Mathematics',
            'group' => 'general',
            'author' => 'NCTB',
            'edition' => '২০২৬ শিক্ষাবর্ষ',
            'total_pages' => 220,
            'has_pdf' => true,
        ]);

        Textbook::create([
            'class_level' => 8,
            'class_name' => 'Class 8',
            'class_name_bn' => 'অষ্টম শ্রেণি',
            'title' => 'গণিত (পুরোনো সংস্করণ)',
            'english_title' => 'Mathematics (Old)',
            'subject' => 'Mathematics',
            'group' => 'general',
            'author' => 'NCTB',
            'edition' => '২০২৪ শিক্ষাবর্ষ',
            'total_pages' => 210,
            'has_pdf' => true,
        ]);

        $this->actingAs($f['user'], 'sanctum');

        // 50 & 52: Class 8 books include edition_year & is_new_edition distinction
        $allRes = $this->getJson('/api/student/textbooks?class_level=8')->assertStatus(200);
        $books = collect($allRes->json('books'));
        $newBook = $books->firstWhere('title', 'গণিত (নতুন সংস্করণ)');
        $oldBook = $books->firstWhere('title', 'গণিত (পুরোনো সংস্করণ)');

        $this->assertNotNull($newBook);
        $this->assertNotNull($oldBook);
        $this->assertTrue($newBook['is_new_edition']);
        $this->assertSame(2026, $newBook['edition_year']);
        $this->assertFalse($oldBook['is_new_edition']);
        $this->assertSame(2024, $oldBook['edition_year']);

        // Filter ?edition=old returns only old edition books
        $oldOnly = $this->getJson('/api/student/textbooks?class_level=8&edition=old')->assertStatus(200);
        $this->assertTrue(collect($oldOnly->json('books'))->every(fn ($b) => $b['is_new_edition'] === false));
    }
}
