<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAppSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentAuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Create a school-enrolled student ready for activation/login testing.
     *
     * @return array{institution: Institution, user: User, student: Student}
     */
    private function createEnrolledStudent(array $overrides = []): array
    {
        $institution = Institution::create([
            'name' => $overrides['institution_name'] ?? 'Dhaka Model High School',
            'slug' => $overrides['slug'] ?? 'dhaka-model-high-school',
            'code' => $overrides['school_code'] ?? 'DMHS-101',
            'eiin' => $overrides['eiin'] ?? '108210',
            'type' => 'govt_high_school',
            'phone' => '01711000101',
            'email' => 'info@dmhs.edu.bd',
            'address' => 'Dhanmondi, Dhaka',
            'district' => 'Dhaka',
            'division' => 'Dhaka',
            'status' => 'active',
            'student_app_enabled' => true,
            'student_app_price_per_device' => 100,
        ]);

        $academicClass = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 10',
            'numeric_level' => 10,
            'group' => 'science',
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $academicClass->id,
            'name' => 'Section A',
            'shift' => 'morning',
            'room_number' => '101',
        ]);

        $user = User::create([
            'institution_id' => $institution->id,
            'name' => $overrides['name'] ?? 'Rafiqul Islam',
            'email' => $overrides['email'] ?? 'rafiq@dmhs.edu.bd',
            'password' => Hash::make($overrides['password'] ?? 'initialPass123'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $user->id,
            'academic_class_id' => $academicClass->id,
            'section_id' => $section->id,
            'name' => $overrides['name'] ?? 'Rafiqul Islam',
            'roll_number' => $overrides['roll_number'] ?? '12',
            'admission_number' => $overrides['admission_number'] ?? 'DMHS-ADM-2026-012',
            'gender' => 'male',
            'guardian_name' => 'Kamrul Islam',
            'guardian_phone' => '01711998877',
            'status' => 'active',
        ]);

        if ($overrides['with_active_subscription'] ?? false) {
            StudentAppSubscription::create([
                'student_id' => $student->id,
                'institution_id' => $institution->id,
                'status' => 'active',
                'allowed_devices' => 1,
                'price_per_device' => 100,
                'total_amount' => 100,
                'approved_at' => now(),
            ]);
        }

        return [
            'institution' => $institution,
            'user' => $user,
            'student' => $student,
        ];
    }

    public function test_register_requires_minimum_six_char_password_and_confirmation(): void
    {
        $this->createEnrolledStudent();

        // Password < 6 characters rejected
        $shortRes = $this->postJson('/api/student/register', [
            'name' => 'Rafiqul Islam',
            'email' => 'rafiq@dmhs.edu.bd',
            'password' => '12345',
            'password_confirmation' => '12345',
            'roll_number' => '12',
            'class_name' => 'Class 10',
            'institution_name' => 'Dhaka Model High School',
        ]);
        $shortRes->assertStatus(422)->assertJsonValidationErrors(['password']);

        // Mismatched confirm password rejected
        $mismatchRes = $this->postJson('/api/student/register', [
            'name' => 'Rafiqul Islam',
            'email' => 'rafiq@dmhs.edu.bd',
            'password' => 'secret123',
            'password_confirmation' => 'different123',
            'roll_number' => '12',
            'class_name' => 'Class 10',
            'institution_name' => 'Dhaka Model High School',
        ]);
        $mismatchRes->assertStatus(422)->assertJsonValidationErrors(['password']);
    }

    public function test_register_returns_actual_student_id_and_blocks_duplicate_retry(): void
    {
        $data = $this->createEnrolledStudent();
        $student = $data['student'];

        $payload = [
            'name' => 'Rafiqul Islam',
            'email' => 'rafiq@dmhs.edu.bd',
            'password' => 'securePass99',
            'password_confirmation' => 'securePass99',
            'roll_number' => '12',
            'class_name' => 'Class 10',
            'institution_name' => 'Dhaka Model High School',
            'school_code' => 'DMHS-101',
        ];

        $firstRes = $this->postJson('/api/student/register', $payload);
        $firstRes->assertStatus(200)
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonPath('student.id', $student->id)
            ->assertJsonMissingPath('user.password');

        // Retry / duplicate registration must be rejected with 409 and NOT overwrite password
        $retryRes = $this->postJson('/api/student/register', array_merge($payload, [
            'password' => 'hijackPass99',
            'password_confirmation' => 'hijackPass99',
        ]));

        $retryRes->assertStatus(409)
            ->assertJson([
                'success' => false,
                'error_code' => 'already_registered',
            ]);

        $data['user']->refresh();
        $this->assertTrue(Hash::check('securePass99', $data['user']->password));
        $this->assertFalse(Hash::check('hijackPass99', $data['user']->password));
    }

    public function test_login_validates_password_length_credentials_and_school_code(): void
    {
        $data = $this->createEnrolledStudent([
            'password' => 'studentPass123',
            'with_active_subscription' => true,
        ]);
        $otherSchool = Institution::create([
            'name' => 'Other School',
            'slug' => 'other-school',
            'code' => 'OTH-999',
            'eiin' => '999999',
            'type' => 'govt_high_school',
            'phone' => '01711000999',
            'email' => 'info@otherschool.edu.bd',
            'address' => 'Mirpur, Dhaka',
            'district' => 'Dhaka',
            'division' => 'Dhaka',
            'status' => 'active',
            'student_app_enabled' => true,
        ]);

        // Password < 6 characters returns 422
        $this->postJson('/api/student/login', [
            'identifier' => 'rafiq@dmhs.edu.bd',
            'password' => '12345',
        ])->assertStatus(422)->assertJsonPath('error_code', 'password_too_short');

        // Wrong school code returns 422
        $this->postJson('/api/student/login', [
            'identifier' => 'rafiq@dmhs.edu.bd',
            'password' => 'studentPass123',
            'school_code' => 'INVALID-CODE',
        ])->assertStatus(422)->assertJsonPath('error_code', 'invalid_school_code');

        // Mismatched school code for this student returns 422
        $this->postJson('/api/student/login', [
            'identifier' => 'rafiq@dmhs.edu.bd',
            'password' => 'studentPass123',
            'school_code' => $otherSchool->code,
        ])->assertStatus(422)->assertJsonPath('error_code', 'school_student_mismatch');

        // Wrong password returns 401
        $this->postJson('/api/student/login', [
            'identifier' => 'rafiq@dmhs.edu.bd',
            'password' => 'wrongPassword',
        ])->assertStatus(401)->assertJsonPath('error_code', 'invalid_credentials');

        // Valid school code + admission number + password succeeds with actual student ID
        $okRes = $this->postJson('/api/student/login', [
            'identifier' => 'DMHS-ADM-2026-012',
            'password' => 'studentPass123',
            'school_code' => 'DMHS-101',
        ]);
        $okRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('student.id', $data['student']->id);
    }

    public function test_logout_revokes_token_and_expired_or_revoked_token_returns_401(): void
    {
        $data = $this->createEnrolledStudent([
            'password' => 'studentPass123',
            'with_active_subscription' => true,
        ]);

        $loginRes = $this->postJson('/api/student/login', [
            'identifier' => 'rafiq@dmhs.edu.bd',
            'password' => 'studentPass123',
        ])->assertStatus(200);

        $token = $loginRes->json('token');
        $this->assertNotEmpty($token);

        // Authenticated profile call works
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/student/profile')
            ->assertStatus(200)
            ->assertJsonPath('student.id', $data['student']->id);

        // Logout revokes token
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/student/logout')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        // Clear cached Sanctum guard user in test container to simulate fresh HTTP request
        $this->app['auth']->forgetGuards();

        // Subsequent request with revoked token must return 401
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/student/profile')
            ->assertStatus(401);
    }
}
