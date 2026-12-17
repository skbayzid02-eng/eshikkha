<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminGlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_can_search_institutions_by_name_eiin_and_institution_code(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin);

        $drmc = Institution::where('code', 'DRMC-101')->firstOrFail();

        // Search by Institution Code
        $this->get(route('super-admin.search', ['q' => $drmc->code]))
            ->assertStatus(200)
            ->assertSee($drmc->name)
            ->assertSee($drmc->code);

        // Search by EIIN
        $this->assertNotEmpty($drmc->eiin);
        $this->get(route('super-admin.search', ['q' => $drmc->eiin]))
            ->assertStatus(200)
            ->assertSee($drmc->name)
            ->assertSee($drmc->eiin);

        // Live suggest JSON returns institution by EIIN
        $this->getJson(route('super-admin.search.suggest', ['q' => $drmc->eiin]))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('institutions.0.code', $drmc->code);
    }

    public function test_super_admin_can_search_teachers_students_and_guardians_including_by_user_id(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin);

        $teacher = Teacher::whereNotNull('user_id')->firstOrFail();
        $student = Student::whereNotNull('user_id')->firstOrFail();
        $guardian = User::where('role', 'guardian')->firstOrFail();

        // 1. Search Teacher by name & by User ID (#uid)
        $this->get(route('super-admin.search', ['q' => $teacher->name, 'scope' => 'teachers']))
            ->assertStatus(200)
            ->assertSee($teacher->name);

        $this->get(route('super-admin.search', ['q' => '#'.$teacher->user_id]))
            ->assertStatus(200)
            ->assertSee('সরাসরি User ID ম্যাচ')
            ->assertSee($teacher->name)
            ->assertSee('UID #'.$teacher->user_id);

        // 2. Search Student by admission number & by User ID
        $this->get(route('super-admin.search', ['q' => $student->admission_number, 'scope' => 'students']))
            ->assertStatus(200)
            ->assertSee($student->name)
            ->assertSee($student->admission_number);

        $this->getJson(route('super-admin.search.suggest', ['q' => (string) $student->user_id]))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['id' => $student->id, 'user_id' => $student->user_id]);

        // 3. Search Guardian by email & by User ID
        $this->get(route('super-admin.search', ['q' => $guardian->email, 'scope' => 'guardians']))
            ->assertStatus(200)
            ->assertSee($guardian->name)
            ->assertSee('UID #'.$guardian->id);

        $this->getJson(route('super-admin.search.suggest', ['q' => (string) $guardian->id]))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['id' => $guardian->id, 'email' => $guardian->email]);
    }

    public function test_non_super_admins_cannot_access_super_admin_global_search(): void
    {
        $instAdmin = User::where('role', 'institution_admin')->firstOrFail();
        $studentUser = User::where('role', 'student')->firstOrFail();

        foreach ([$instAdmin, $studentUser] as $user) {
            $this->actingAs($user)
                ->get(route('super-admin.search', ['q' => 'DRMC-101']))
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson(route('super-admin.search.suggest', ['q' => 'DRMC-101']))
                ->assertStatus(403);
        }
    }
}
