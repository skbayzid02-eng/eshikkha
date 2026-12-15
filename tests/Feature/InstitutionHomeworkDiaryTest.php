<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\ClassReport;
use App\Models\Homework;
use App\Models\Institution;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionHomeworkDiaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_homework_diary_page_renders_successfully_with_tabs(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.homework-diary'))
            ->assertOk()
            ->assertSee('হোমওয়ার্ক ও দৈনিক ক্লাস ডায়েরি')
            ->assertSee('হোমওয়ার্ক (Homework)')
            ->assertSee('দৈনিক ডায়েরি (Class Diary)');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.homework-diary', ['tab' => 'diary']))
            ->assertOk()
            ->assertSee('নতুন দৈনিক ডায়েরি লিখুন');
    }

    public function test_can_create_update_status_and_delete_homework_with_notification(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $academicClass = AcademicClass::where('institution_id', $institution->id)->firstOrFail();
        $teacher = $this->getOrCreateTeacher($institution);

        $studentUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'student',
        ]);
        $student = Student::where('institution_id', $institution->id)
            ->where('academic_class_id', $academicClass->id)
            ->first();

        if ($student) {
            $student->update(['user_id' => $studentUser->id]);
        } else {
            $student = Student::create([
                'institution_id' => $institution->id,
                'user_id' => $studentUser->id,
                'academic_class_id' => $academicClass->id,
                'admission_number' => 'ADM-HW-001',
                'roll_number' => 101,
                'name' => 'হোমওয়ার্ক শিক্ষার্থী',
                'guardian_phone' => '01700000123',
                'status' => 'active',
            ]);
        }

        $dueDate = now()->addDays(3)->toDateString();

        $storeResponse = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.homework-diary.homework.store'), [
                'academic_class_id' => $academicClass->id,
                'teacher_id' => $teacher->id,
                'subject' => 'গণিত',
                'title' => 'অধ্যায় ৪ অনুশীলনী সমাধান',
                'description' => '১ থেকে ১০ নম্বর অঙ্ক খাতায় করবে।',
                'due_date' => $dueDate,
                'total_marks' => 25,
                'color_theme' => 'indigo',
                'notify_students' => '1',
            ]);

        $storeResponse->assertRedirect(route('institution.homework-diary', ['tab' => 'homework']));
        $storeResponse->assertSessionHas('success');

        $homework = Homework::where('institution_id', $institution->id)
            ->where('title', 'অধ্যায় ৪ অনুশীলনী সমাধান')
            ->first();

        $this->assertNotNull($homework);
        $this->assertSame('pending', $homework->status);
        $this->assertSame('indigo', $homework->color_theme);

        $this->assertDatabaseHas('push_notifications', [
            'user_id' => $studentUser->id,
            'type' => 'homework',
            'title' => 'নতুন হোমওয়ার্ক: গণিত',
        ]);

        // Mark submitted
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.homework-diary.homework.status', $homework), [
                'status' => 'submitted',
            ])
            ->assertSessionHas('success');

        $homework->refresh();
        $this->assertSame('submitted', $homework->status);
        $this->assertNotNull($homework->submitted_at);

        // Delete
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.homework-diary.homework.destroy', $homework))
            ->assertRedirect(route('institution.homework-diary', ['tab' => 'homework']));

        $this->assertDatabaseMissing('homeworks', ['id' => $homework->id]);
    }

    public function test_can_create_and_delete_daily_class_diary_entry(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $academicClass = AcademicClass::where('institution_id', $institution->id)->firstOrFail();
        $teacher = $this->getOrCreateTeacher($institution);

        $today = now()->toDateString();

        $response = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.homework-diary.diary.store'), [
                'academic_class_id' => $academicClass->id,
                'teacher_id' => $teacher->id,
                'subject_name' => 'বিজ্ঞান',
                'period_number' => 2,
                'date' => $today,
                'class_conducted' => '1',
                'topics_covered' => 'তাপ ও তাপমাত্রা অধ্যায় আলোচনা।',
                'homework_assigned' => 'সংক্ষিপ্ত প্রশ্ন ১-৫ মুখস্থ করা।',
                'present_count' => 38,
                'absent_count' => 2,
                'remarks' => 'শ্রেণির মনোযোগ ভালো ছিল।',
                'notify_students' => '1',
            ]);

        $response->assertRedirect(route('institution.homework-diary', ['tab' => 'diary']));
        $response->assertSessionHas('success');

        $diary = ClassReport::where('institution_id', $institution->id)
            ->where('subject_name', 'বিজ্ঞান')
            ->where('topics_covered', 'তাপ ও তাপমাত্রা অধ্যায় আলোচনা।')
            ->first();

        $this->assertNotNull($diary);
        $this->assertTrue($diary->class_conducted);
        $this->assertSame(2, $diary->period_number);

        // Cancelled class requires cancellation_reason
        $invalidCancelResponse = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.homework-diary.diary.store'), [
                'academic_class_id' => $academicClass->id,
                'teacher_id' => $teacher->id,
                'subject_name' => 'ইতিহাস',
                'date' => $today,
                'class_conducted' => '0',
                'cancellation_reason' => '',
            ]);

        $invalidCancelResponse->assertSessionHasErrors('cancellation_reason');

        // Delete diary entry
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.homework-diary.diary.destroy', $diary))
            ->assertRedirect(route('institution.homework-diary', ['tab' => 'diary']));

        $this->assertDatabaseMissing('class_reports', ['id' => $diary->id]);
    }

    public function test_prevents_cross_tenant_homework_and_diary_modifications(): void
    {
        $institutions = Institution::take(2)->get();
        $this->assertCount(2, $institutions);

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminA = $this->getAdminUser($instA);

        $classB = AcademicClass::where('institution_id', $instB->id)->firstOrFail();
        $teacherB = $this->getOrCreateTeacher($instB);

        $hwB = Homework::create([
            'institution_id' => $instB->id,
            'academic_class_id' => $classB->id,
            'teacher_id' => $teacherB->id,
            'subject' => 'বাংলা',
            'title' => 'রচনা লিখন',
            'due_date' => now()->addDay()->toDateString(),
            'status' => 'pending',
        ]);

        $diaryB = ClassReport::create([
            'institution_id' => $instB->id,
            'teacher_id' => $teacherB->id,
            'academic_class_id' => $classB->id,
            'subject_name' => 'বাংলা',
            'date' => now()->toDateString(),
            'class_conducted' => true,
            'topics_covered' => 'ব্যাকরণ পাঠ',
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.homework-diary.homework.status', $hwB), ['status' => 'submitted'])
            ->assertForbidden();

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->delete(route('institution.homework-diary.homework.destroy', $hwB))
            ->assertForbidden();

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->delete(route('institution.homework-diary.diary.destroy', $diaryB))
            ->assertForbidden();

        // Cross-tenant class on creation is rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.homework-diary.homework.store'), [
                'academic_class_id' => $classB->id,
                'subject' => 'গণিত',
                'title' => 'অবৈধ অ্যাসাইনমেন্ট',
                'due_date' => now()->addDay()->toDateString(),
            ])
            ->assertNotFound();
    }

    private function getOrCreateTeacher(Institution $institution): Teacher
    {
        $teacher = Teacher::where('institution_id', $institution->id)->first();
        if ($teacher) {
            return $teacher;
        }

        return Teacher::create([
            'institution_id' => $institution->id,
            'employee_id' => 'EMP-HW-'.$institution->id,
            'name' => 'টেস্ট শিক্ষক',
            'designation' => 'সহকারী শিক্ষক',
            'department' => 'সাধারণ',
            'phone' => '01700000888',
            'email' => 'teacher-hw-'.$institution->id.'@eshikkha.test',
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
