<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\GuardianStudent;
use App\Models\Homework;
use App\Models\Institution;
use App\Models\PushNotification;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherHomeworkManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_homework_lifecycle_dates_dedup_edit_cancel_overdue_submission_grading_and_guardian_notification(): void
    {
        Storage::fake('public');

        $inst = Institution::create([
            'name' => 'Homework Model School',
            'slug' => 'homework-model-school',
            'code' => 'HWM-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Banani',
            'phone' => '01700000900',
            'email' => 'hwm@example.com',
            'address' => 'Dhaka',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9']);
        $sec9A = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'Section A']);

        $teacherUser = User::create([
            'name' => 'HW Teacher',
            'email' => 'hw.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'EMP-HW-1',
            'name' => 'HW Teacher',
            'designation' => 'Lecturer',
            'department' => 'Physics',
            'phone' => '01711000951',
            'email' => 'hw.teacher@example.com',
            'status' => 'active',
        ]);

        $studentUser = User::create([
            'name' => 'HW Student',
            'email' => 'hw.student@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $student = Student::create([
            'institution_id' => $inst->id,
            'user_id' => $studentUser->id,
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'name' => 'HW Student',
            'admission_number' => 'HW-ADM-1',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'HW Guardian',
            'guardian_phone' => '01711111401',
            'status' => 'active',
        ]);

        $guardianUser = User::create([
            'name' => 'HW Guardian',
            'email' => 'hw.guardian@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'guardian',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        GuardianStudent::create([
            'guardian_user_id' => $guardianUser->id,
            'student_id' => $student->id,
            'relationship' => 'father',
            'status' => 'approved',
        ]);

        Sanctum::actingAs($teacherUser);

        // 61: Invalid date range (due_date < assigned_date) rejected with 422
        $this->postJson('/api/teacher/homework', [
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'subject' => 'Physics',
            'title' => 'Bad Date HW',
            'description' => 'Test',
            'assigned_date' => now()->addDays(3)->toDateString(),
            'due_date' => now()->toDateString(),
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'invalid_date_range');

        // 57-62: Create homework with class, section, subject, book/chapter/page, valid dates, total_marks
        $created = $this->postJson('/api/teacher/homework', [
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'subject' => 'Physics',
            'book_name' => 'Physics 1st Paper',
            'chapter_name' => 'Chapter 3',
            'page_number' => '45-48',
            'title' => 'Motion Problems',
            'description' => 'Solve problems 1 to 10',
            'assigned_date' => now()->toDateString(),
            'due_date' => now()->addDays(2)->toDateString(),
            'total_marks' => 20,
        ]);
        $created->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('homework.book_name', 'Physics 1st Paper')
            ->assertJsonPath('homework.chapter_name', 'Chapter 3')
            ->assertJsonPath('homework.page_number', '45-48')
            ->assertJsonPath('homework.total_marks', 20)
            ->assertJsonPath('homework.display_status', 'pending');

        $hwId = (int) $created->json('homework.id');

        // 68: Duplicate homework creation rejected (409)
        $this->postJson('/api/teacher/homework', [
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'subject' => 'Physics',
            'title' => 'Motion Problems',
            'description' => 'Duplicate',
            'assigned_date' => now()->toDateString(),
            'due_date' => now()->addDays(2)->toDateString(),
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_homework');

        // 66: Teacher edits homework -> updated in DB (visible to Student App)
        $this->putJson('/api/teacher/homework/'.$hwId, [
            'title' => 'Motion Problems (Revised)',
            'total_marks' => 25,
        ])->assertOk()
            ->assertJsonPath('homework.title', 'Motion Problems (Revised)')
            ->assertJsonPath('homework.total_marks', 25);

        // 63, 64, 68, 70: Student submits homework with image attachment -> Guardian receives notification; duplicate blocked (409)
        Sanctum::actingAs($studentUser);
        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $file = UploadedFile::fake()->createWithContent('solution.png', $tinyPng);

        $subResp = $this->post('/api/student/homework/'.$hwId.'/submit', [
            'answer_text' => 'Completed all 10 problems.',
            'attachment' => $file,
        ], ['Accept' => 'application/json']);

        $subResp->assertOk()->assertJsonPath('success', true);
        $submissionId = (int) $subResp->json('submission.id');

        // Guardian notified (Item 70)
        $this->assertSame(
            1,
            PushNotification::where('user_id', $guardianUser->id)
                ->where('type', 'homework_submission')
                ->count()
        );

        // Duplicate student submission blocked (409 — Item 68)
        $this->postJson('/api/student/homework/'.$hwId.'/submit', [
            'answer_text' => 'Second try',
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_submission');

        // 63, 64, 65: Teacher views submission with attachment and grades with marks & feedback
        Sanctum::actingAs($teacherUser);
        $this->getJson('/api/teacher/homework/'.$hwId.'/submissions')
            ->assertOk()
            ->assertJsonCount(1, 'submissions')
            ->assertJsonPath('submissions.0.attachment_type', 'image');

        $this->postJson('/api/teacher/homework-submissions/'.$submissionId.'/grade', [
            'marks_obtained' => 23,
            'teacher_feedback' => 'Excellent diagrams!',
        ])->assertOk()
            ->assertJsonPath('submission.marks_obtained', 23)
            ->assertJsonPath('submission.teacher_feedback', 'Excellent diagrams!');

        // 69: Overdue homework distinguished from pending
        $overdueHw = Homework::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'subject' => 'Math',
            'title' => 'Past Due HW',
            'description' => 'Old task',
            'assigned_date' => now()->subDays(5)->toDateString(),
            'due_date' => now()->subDay()->toDateString(),
            'status' => 'pending',
        ]);
        $list = $this->getJson('/api/teacher/homework')->assertOk()->json('homeworks.data');
        $overdueItem = collect($list)->firstWhere('id', $overdueHw->id);
        $this->assertTrue($overdueItem['is_overdue']);
        $this->assertSame('overdue', $overdueItem['display_status']);

        // 67: Teacher cancels homework -> Student App blocks submission to cancelled homework
        $this->putJson('/api/teacher/homework/'.$hwId, [
            'status' => 'cancelled',
        ])->assertOk()->assertJsonPath('homework.display_status', 'cancelled');

        $student2User = User::create([
            'name' => 'HW Student 2',
            'email' => 'hw.student2@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Student::create([
            'institution_id' => $inst->id,
            'user_id' => $student2User->id,
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'name' => 'HW Student 2',
            'admission_number' => 'HW-ADM-2',
            'roll_number' => '2',
            'gender' => 'female',
            'guardian_name' => 'G2',
            'guardian_phone' => '01711111402',
            'status' => 'active',
        ]);

        Sanctum::actingAs($student2User);
        $this->postJson('/api/student/homework/'.$hwId.'/submit', [
            'answer_text' => 'Late try on cancelled',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'homework_cancelled');
    }
}
