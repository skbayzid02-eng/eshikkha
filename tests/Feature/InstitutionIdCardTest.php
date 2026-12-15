<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionIdCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_id_cards_page_renders_for_students_and_teachers(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $teacher = $this->getOrCreateTeacher($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards'))
            ->assertOk()
            ->assertSee('স্মার্ট আইডি কার্ড জেনারেটর ও প্রিন্ট')
            ->assertSee('শিক্ষার্থী আইডি কার্ড')
            ->assertSee('শিক্ষক ও স্টাফ আইডি কার্ড');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards', ['tab' => 'teacher']))
            ->assertOk()
            ->assertSee($teacher->name)
            ->assertSee('FACULTY &amp; STAFF ID CARD', false);
    }

    public function test_can_render_printable_student_and_teacher_id_cards(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $student = Student::where('institution_id', $institution->id)->firstOrFail();
        $teacher = $this->getOrCreateTeacher($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards.print', [
                'type' => 'student',
                'ids' => [$student->id],
                'template' => 'modern_indigo',
                'orientation' => 'landscape',
                'show_back' => '1',
                'valid_until' => '৩১ ডিসেম্বর, ২০২৬',
            ]))
            ->assertOk()
            ->assertSee($student->name)
            ->assertSee($student->admission_number)
            ->assertSee('পরিচয়পত্রের পিছনের অংশ')
            ->assertSee('৩১ ডিসেম্বর, ২০২৬');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.id-cards.print', [
                'type' => 'teacher',
                'ids' => [$teacher->id],
                'template' => 'crimson_gold',
                'orientation' => 'portrait',
                'show_back' => '0',
            ]))
            ->assertOk()
            ->assertSee($teacher->name)
            ->assertSee('FACULTY &amp; STAFF ID', false)
            ->assertDontSee('পরিচয়পত্রের পিছনের অংশ');
    }

    public function test_print_endpoint_excludes_cross_tenant_students(): void
    {
        $institutions = Institution::take(2)->get();
        $this->assertCount(2, $institutions);

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminA = $this->getAdminUser($instA);

        $classB = AcademicClass::where('institution_id', $instB->id)->firstOrFail();
        $sectionB = Section::where('academic_class_id', $classB->id)->firstOrFail();

        $foreignStudent = Student::create([
            'institution_id' => $instB->id,
            'academic_class_id' => $classB->id,
            'section_id' => $sectionB->id,
            'admission_number' => 'FOREIGN-SECRET-999',
            'roll_number' => 999,
            'name' => 'অন্য প্রতিষ্ঠানের শিক্ষার্থী গোপন',
            'guardian_name' => 'অভিভাবক গোপন',
            'guardian_phone' => '01799999999',
            'status' => 'active',
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->get(route('institution.id-cards.print', [
                'type' => 'student',
                'ids' => [$foreignStudent->id],
            ]))
            ->assertOk()
            ->assertDontSee('FOREIGN-SECRET-999')
            ->assertDontSee('অন্য প্রতিষ্ঠানের শিক্ষার্থী গোপন');
    }

    private function getOrCreateTeacher(Institution $institution): Teacher
    {
        $teacher = Teacher::where('institution_id', $institution->id)->first();
        if ($teacher) {
            return $teacher;
        }

        return Teacher::create([
            'institution_id' => $institution->id,
            'employee_id' => 'EMP-ID-'.$institution->id,
            'name' => 'প্রিন্ট টেস্ট শিক্ষক',
            'designation' => 'সিনিয়র শিক্ষক',
            'department' => 'বিজ্ঞান',
            'phone' => '01700000900',
            'email' => 'teacher-id-'.$institution->id.'@eshikkha.test',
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
