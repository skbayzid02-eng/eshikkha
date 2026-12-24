<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherAuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function createInstitution(): Institution
    {
        return Institution::create([
            'name' => 'Teacher Security College',
            'slug' => 'teacher-security-college',
            'code' => 'TSC-01',
            'type' => 'college',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Dhanmondi',
            'phone' => '01700000300',
            'email' => 'tsc@example.com',
            'address' => 'Dhaka',
        ]);
    }

    public function test_unlinked_legacy_teacher_cannot_be_claimed_without_admin_activation_code(): void
    {
        $institution = $this->createInstitution();

        $teacher = Teacher::create([
            'institution_id' => $institution->id,
            'user_id' => null,
            'employee_id' => 'EMP-LEGACY-01',
            'name' => 'Legacy Teacher',
            'designation' => 'Lecturer',
            'department' => 'Mathematics',
            'phone' => '01711000222',
            'email' => 'legacy.teacher@example.com',
            'status' => 'active',
        ]);

        // 1. Attacker knowing Employee ID + arbitrary password is BLOCKED (403 account_not_activated)
        $this->postJson('/api/teacher/login', [
            'identifier' => 'EMP-LEGACY-01',
            'password' => 'attackerPass123',
        ])->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'account_not_activated');

        $this->assertNull($teacher->fresh()->user_id);

        // 2. Wrong activation code is also BLOCKED
        Cache::put('teacher_activation_code:'.$teacher->id, 'ACT-998877', now()->addMinutes(30));

        $this->postJson('/api/teacher/login', [
            'identifier' => 'EMP-LEGACY-01',
            'password' => 'teacherPass123',
            'activation_code' => 'WRONG-CODE',
        ])->assertStatus(403)
            ->assertJsonPath('error_code', 'account_not_activated');

        // 3. Valid Admin-issued one-time activation code succeeds and links account
        $ok = $this->postJson('/api/teacher/login', [
            'identifier' => 'EMP-LEGACY-01',
            'password' => 'teacherPass123',
            'activation_code' => 'ACT-998877',
        ]);

        $ok->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('teacher.employee_id', 'EMP-LEGACY-01')
            ->assertJsonPath('institution.code', 'TSC-01');

        $this->assertNotNull($teacher->fresh()->user_id);
        $this->assertNull(Cache::get('teacher_activation_code:'.$teacher->id));
    }

    public function test_teacher_login_returns_distinct_errors_for_wrong_password_inactive_and_valid_profile(): void
    {
        $institution = $this->createInstitution();

        $activeUser = User::create([
            'name' => 'Active Teacher',
            'email' => 'active.teacher@example.com',
            'password' => Hash::make('validPass123'),
            'role' => 'teacher',
            'institution_id' => $institution->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $institution->id,
            'user_id' => $activeUser->id,
            'employee_id' => 'EMP-ACT-01',
            'name' => 'Active Teacher',
            'designation' => 'Senior Teacher',
            'department' => 'Physics',
            'phone' => '01711000333',
            'email' => 'active.teacher@example.com',
            'status' => 'active',
        ]);

        $inactiveUser = User::create([
            'name' => 'Inactive Teacher',
            'email' => 'inactive.teacher@example.com',
            'password' => Hash::make('validPass123'),
            'role' => 'teacher',
            'institution_id' => $institution->id,
            'status' => 'inactive',
        ]);
        Teacher::create([
            'institution_id' => $institution->id,
            'user_id' => $inactiveUser->id,
            'employee_id' => 'EMP-INACT-01',
            'name' => 'Inactive Teacher',
            'designation' => 'Lecturer',
            'department' => 'Chemistry',
            'phone' => '01711000444',
            'email' => 'inactive.teacher@example.com',
            'status' => 'inactive',
        ]);

        // 1. Wrong password -> 401 invalid_credentials
        $this->postJson('/api/teacher/login', [
            'identifier' => 'EMP-ACT-01',
            'password' => 'wrongPass999',
        ])->assertStatus(401)
            ->assertJsonPath('error_code', 'invalid_credentials');

        // 2. Inactive account -> 403 account_inactive
        $this->postJson('/api/teacher/login', [
            'identifier' => 'EMP-INACT-01',
            'password' => 'validPass123',
        ])->assertStatus(403)
            ->assertJsonPath('error_code', 'account_inactive');

        // 3. Valid login -> 200 with real teacher profile & institution + profile verification
        $login = $this->postJson('/api/teacher/login', [
            'identifier' => 'EMP-ACT-01',
            'password' => 'validPass123',
        ]);
        $login->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('teacher.name', 'Active Teacher')
            ->assertJsonPath('institution.name', 'Teacher Security College');

        $token = (string) $login->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/teacher/profile')
            ->assertOk()
            ->assertJsonPath('teacher.employee_id', 'EMP-ACT-01')
            ->assertJsonPath('institution.code', 'TSC-01');
    }
}
