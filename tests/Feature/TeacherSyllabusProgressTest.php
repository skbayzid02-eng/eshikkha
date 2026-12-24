<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\SyllabusChapter;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherSyllabusProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_syllabus_progress_crud_percentage_admin_panel_student_api_and_offline_sync(): void
    {
        $inst = Institution::create([
            'name' => 'Syllabus High School',
            'slug' => 'syllabus-high-school',
            'code' => 'SHS001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Mirpur',
            'phone' => '01712000011',
            'email' => 'shs@example.com',
            'address' => 'Mirpur, Dhaka',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9', 'numeric_value' => 9]);
        $class10 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 10', 'numeric_value' => 10]);
        $secA = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'A']);

        $teacherUser = User::create([
            'name' => 'Syllabus Teacher',
            'email' => 'syl.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-SYL-1',
            'name' => 'Syllabus Teacher',
            'designation' => 'Senior Teacher',
            'department' => 'Mathematics',
            'phone' => '01712000022',
            'email' => 'syl.teacher@example.com',
            'status' => 'active',
        ]);

        $adminUser = User::create([
            'name' => 'Institution Admin',
            'email' => 'syl.admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'institution_admin',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);

        $studentUser = User::create([
            'name' => 'Class 9 Student',
            'email' => 'syl.student@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Student::create([
            'institution_id' => $inst->id,
            'user_id' => $studentUser->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-SYL-1',
            'roll_number' => '1',
            'name' => 'Class 9 Student',
            'gender' => 'male',
            'guardian_name' => 'Guardian S',
            'guardian_phone' => '01712000033',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUser);

        // 110, 111, 114: Create chapters with pending, in_progress, completed statuses
        $ch1 = $this->postJson('/api/teacher/syllabus-chapters', [
            'academic_class_id' => $class9->id,
            'subject' => 'উচ্চতর গণিত',
            'chapter' => 'অধ্যায় ১: সেট ও ফাংশন',
            'status' => 'completed',
        ])->assertStatus(201);

        $ch2 = $this->postJson('/api/teacher/syllabus-chapters', [
            'academic_class_id' => $class9->id,
            'subject' => 'উচ্চতর গণিত',
            'chapter' => 'অধ্যায় ২: বীজগাণিতিক রাশি',
            'status' => 'in_progress',
        ])->assertStatus(201);

        $ch3 = $this->postJson('/api/teacher/syllabus-chapters', [
            'academic_class_id' => $class10->id,
            'subject' => 'পদার্থবিজ্ঞান',
            'chapter' => 'অধ্যায় ১: গতি',
            'status' => 'pending',
        ])->assertStatus(201);

        $ch2Id = (int) $ch2->json('chapter.id');
        $ch3Id = (int) $ch3->json('chapter.id');

        // 112 & 113: Percentage calculation & class/subject filtering (1 completed out of 2 in Class 9 = 50%)
        $this->getJson('/api/teacher/syllabus-chapters?academic_class_id='.$class9->id)
            ->assertOk()
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.completed', 1)
            ->assertJsonPath('summary.in_progress', 1)
            ->assertJsonPath('summary.completion_percentage', 50);

        // 115: Edit chapter status & title, then delete another chapter
        $this->putJson('/api/teacher/syllabus-chapters/'.$ch2Id, [
            'chapter' => 'অধ্যায় ২: বীজগাণিতিক রাশি (সম্পূর্ণ)',
            'status' => 'completed',
        ])->assertOk()
            ->assertJsonPath('chapter.status', 'completed')
            ->assertJsonPath('chapter.chapter', 'অধ্যায় ২: বীজগাণিতিক রাশি (সম্পূর্ণ)');

        $this->deleteJson('/api/teacher/syllabus-chapters/'.$ch3Id)->assertOk();
        $this->assertNull(SyllabusChapter::find($ch3Id));

        // Now Class 9 has 2/2 completed = 100%
        $this->getJson('/api/teacher/syllabus-chapters?academic_class_id='.$class9->id)
            ->assertOk()
            ->assertJsonPath('summary.completion_percentage', 100);

        // 117: Student App sees Class 9 syllabus progress
        Sanctum::actingAs($studentUser);
        $this->getJson('/api/student/syllabus-progress')
            ->assertOk()
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.completion_percentage', 100)
            ->assertJsonFragment(['chapter' => 'অধ্যায় ১: সেট ও ফাংশন']);

        // 116: Institution Admin Panel shows Syllabus Progress
        $this->actingAs($adminUser)
            ->get(route('institution.syllabus-progress'))
            ->assertOk()
            ->assertSee('সিলেবাস অগ্রগতি রিপোর্ট')
            ->assertSee('অধ্যায় ১: সেট ও ফাংশন')
            ->assertSee('100%');

        // Offline Sync: syllabus_progress entity supported cleanly
        Sanctum::actingAs($teacherUser);
        $this->postJson('/api/teacher/sync/push', [
            'operations' => [
                [
                    'client_mutation_id' => 'mut-syllabus-001',
                    'entity_type' => 'syllabus_progress',
                    'operation' => 'create',
                    'payload' => [
                        'academic_class_id' => $class9->id,
                        'subject' => 'রসায়ন',
                        'chapter' => 'অধ্যায় ৩: পদার্থের গঠন',
                        'status' => 'in_progress',
                    ],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.summary.applied', 1)
            ->assertJsonPath('data.summary.failed', 0);

        $this->assertNotNull(SyllabusChapter::where('client_mutation_id', 'mut-syllabus-001')->first());
    }
}
