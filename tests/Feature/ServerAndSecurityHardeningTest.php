<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\GuardianStudent;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServerAndSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createFixtures(): array
    {
        $institution = Institution::create([
            'name' => 'Security High School',
            'slug' => 'security-high-school',
            'code' => 'SEC-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Uttara',
            'phone' => '01700000200',
            'email' => 'sec@example.com',
            'address' => 'Dhaka',
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 10',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'Section A',
        ]);

        $studentUserA = User::create([
            'name' => 'Student Alpha',
            'email' => 'alpha.sec@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $institution->id,
        ]);
        $studentA = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $studentUserA->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Student Alpha',
            'admission_number' => 'SEC-ADM-1',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'Guardian A',
            'guardian_phone' => '01711000101',
            'status' => 'active',
        ]);

        $studentUserB = User::create([
            'name' => 'Student Beta',
            'email' => 'beta.sec@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $institution->id,
        ]);
        $studentB = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $studentUserB->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Student Beta',
            'admission_number' => 'SEC-ADM-2',
            'roll_number' => '2',
            'gender' => 'female',
            'guardian_name' => 'Guardian B',
            'guardian_phone' => '01711000102',
            'status' => 'active',
        ]);

        $guardianUserA = User::create([
            'name' => 'Guardian A',
            'email' => 'guardian.a@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'guardian',
            'institution_id' => $institution->id,
        ]);

        GuardianStudent::create([
            'guardian_user_id' => $guardianUserA->id,
            'student_id' => $studentA->id,
            'relationship' => 'father',
            'status' => 'approved',
        ]);

        return [$studentUserA, $studentA, $studentB, $guardianUserA];
    }

    public function test_student_id_tampering_is_blocked_across_student_api_endpoints(): void
    {
        [$studentUserA, $studentA, $studentB] = $this->createFixtures();
        Sanctum::actingAs($studentUserA);

        // Own student_id or omitted student_id succeeds
        $this->getJson('/api/student/profile')->assertOk();
        $this->getJson('/api/student/profile?student_id='.$studentA->id)->assertOk();

        // Tampering with another student's ID is blocked with 403 across endpoints
        foreach (['/api/student/profile', '/api/student/dashboard', '/api/student/fees', '/api/student/homework'] as $endpoint) {
            $this->getJson($endpoint.'?student_id='.$studentB->id)
                ->assertStatus(403)
                ->assertJsonPath('success', false)
                ->assertJsonPath('error_code', 'forbidden_student_id');
        }
    }

    public function test_guardian_api_enforces_strict_child_ownership(): void
    {
        [, $studentA, $studentB, $guardianUserA] = $this->createFixtures();
        Sanctum::actingAs($guardianUserA);

        // Authorized linked child succeeds
        $this->getJson('/api/guardian/children/'.$studentA->id.'/dashboard')->assertOk();

        // Unlinked child is blocked with 403 at middleware boundary
        foreach ([
            '/api/guardian/children/'.$studentB->id.'/dashboard',
            '/api/guardian/children/'.$studentB->id.'/fees',
            '/api/guardian/children/'.$studentB->id.'/academic-results',
        ] as $endpoint) {
            $this->getJson($endpoint)
                ->assertStatus(403)
                ->assertJsonPath('success', false)
                ->assertJsonPath('error_code', 'forbidden_guardian_child');
        }
    }

    public function test_api_error_handling_logs_safely_and_hides_internal_traces_when_debug_off(): void
    {
        config(['app.debug' => false]);
        Log::spy();

        Route::get('/api/_test/boom', function (): void {
            throw new \RuntimeException('Sensitive SQL password leak detail');
        });

        $resp = $this->getJson('/api/_test/boom');
        $resp->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'server_error');

        $this->assertStringNotContainsString('Sensitive SQL password leak detail', $resp->getContent());
        Log::shouldHaveReceived('error')->atLeast()->once();
    }
}
