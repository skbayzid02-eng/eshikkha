<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\GuardianStudent;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GuardianMultipleChildrenSecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{institution: Institution, class: AcademicClass, section: Section, guardianA: User, guardianB: User, child1: Student, child2: Student}
     */
    private function createGuardianFixture(): array
    {
        $institution = Institution::create([
            'name' => 'Dhaka Ideal School',
            'slug' => 'dhaka-ideal-school-'.uniqid(),
            'code' => 'DIS-101',
            'eiin' => '108999',
            'type' => 'govt_high_school',
            'phone' => '01711000222',
            'email' => 'info@dis.edu.bd',
            'address' => 'Mirpur, Dhaka',
            'district' => 'Dhaka',
            'division' => 'Dhaka',
            'status' => 'active',
            'student_app_enabled' => true,
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 7',
            'numeric_level' => 7,
            'group' => 'general',
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'Shapla',
            'shift' => 'morning',
            'room_number' => 'Room 105',
        ]);

        $guardianA = User::create([
            'institution_id' => $institution->id,
            'name' => 'Kamal Uddin',
            'email' => 'kamal@guardian.edu.bd',
            'phone' => '01711111111',
            'password' => Hash::make('guardianPass1'),
            'role' => 'guardian',
            'status' => 'active',
        ]);

        $guardianB = User::create([
            'institution_id' => $institution->id,
            'name' => 'Other Guardian',
            'email' => 'other@guardian.edu.bd',
            'phone' => '01722222222',
            'password' => Hash::make('guardianPass2'),
            'role' => 'guardian',
            'status' => 'active',
        ]);

        $childUser1 = User::create([
            'institution_id' => $institution->id,
            'name' => 'Nadia Kamal',
            'email' => 'nadia@dis.edu.bd',
            'password' => Hash::make('studentPass1'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $child1 = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $childUser1->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Nadia Kamal',
            'roll_number' => '3',
            'admission_number' => 'DIS-ADM-2026-003',
            'gender' => 'female',
            'guardian_name' => 'Kamal Uddin',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        $childUser2 = User::create([
            'institution_id' => $institution->id,
            'name' => 'Tariq Kamal',
            'email' => 'tariq@dis.edu.bd',
            'password' => Hash::make('studentPass2'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $child2 = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $childUser2->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Tariq Kamal',
            'roll_number' => '9',
            'admission_number' => 'DIS-ADM-2026-009',
            'gender' => 'male',
            'guardian_name' => 'Kamal Uddin',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        return [
            'institution' => $institution,
            'class' => $class,
            'section' => $section,
            'guardianA' => $guardianA,
            'guardianB' => $guardianB,
            'child1' => $child1,
            'child2' => $child2,
        ];
    }

    public function test_guardian_with_no_linked_children_gets_empty_list_and_lookup_uses_real_admission_number(): void
    {
        $f = $this->createGuardianFixture();
        $this->actingAs($f['guardianA'], 'sanctum');

        // 21: Zero demo children
        $this->getJson('/api/guardian/children')
            ->assertStatus(200)
            ->assertJsonPath('total_children', 0)
            ->assertJsonPath('children', []);

        // 22: Lookup unknown admission number returns 404
        $this->postJson('/api/guardian/children/lookup', [
            'student_id' => 'FAKE-ADM-9999',
        ])->assertStatus(404);

        // 22: Lookup real admission number returns real student
        $this->postJson('/api/guardian/children/lookup', [
            'student_id' => 'DIS-ADM-2026-003',
        ])->assertStatus(200)
            ->assertJsonPath('student.id', $f['child1']->id)
            ->assertJsonPath('student.admission_number', 'DIS-ADM-2026-003');
    }

    public function test_link_validates_relationship_generates_server_otp_and_rejects_wrong_otp(): void
    {
        $f = $this->createGuardianFixture();
        $this->actingAs($f['guardianA'], 'sanctum');

        // 28: Invalid relationship rejected
        $this->postJson('/api/guardian/children/request-link', [
            'student_id' => $f['child1']->id,
            'relationship' => 'friend',
        ])->assertStatus(422)->assertJsonValidationErrors(['relationship']);

        // 23 & 25 & 28: Valid relationship generates server OTP without leaking demo_otp
        $reqRes = $this->postJson('/api/guardian/children/request-link', [
            'student_id' => $f['child1']->id,
            'relationship' => 'father',
        ])->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonMissingPath('demo_otp');

        $link = GuardianStudent::where('guardian_user_id', $f['guardianA']->id)
            ->where('student_id', $f['child1']->id)
            ->firstOrFail();

        $this->assertSame('pending', $link->status);
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $link->verification_otp);

        // 23 & 24: Wrong OTP (including '123456' when not matching server OTP) fails with 422 and keeps pending
        $wrongOtp = $link->verification_otp === '123456' ? '654321' : '123456';
        $this->postJson('/api/guardian/children/verify-otp', [
            'student_id' => $f['child1']->id,
            'otp' => $wrongOtp,
        ])->assertStatus(422);

        $link->refresh();
        $this->assertSame('pending', $link->status);

        // Correct server-generated OTP succeeds and approves the link
        $this->postJson('/api/guardian/children/verify-otp', [
            'student_id' => $f['child1']->id,
            'otp' => $link->verification_otp,
        ])->assertStatus(200)
            ->assertJsonPath('success', true);

        $link->refresh();
        $this->assertSame('approved', $link->status);
        $this->assertNull($link->verification_otp);

        // Child now appears in guardian's real list
        $this->getJson('/api/guardian/children')
            ->assertStatus(200)
            ->assertJsonPath('total_children', 1)
            ->assertJsonPath('children.0.student_id', $f['child1']->id);
    }

    public function test_another_guardian_cannot_view_unlinked_child_across_all_endpoints(): void
    {
        $f = $this->createGuardianFixture();

        // Approve child1 & child2 for guardianA ONLY
        GuardianStudent::create([
            'institution_id' => $f['institution']->id,
            'guardian_user_id' => $f['guardianA']->id,
            'student_id' => $f['child1']->id,
            'relationship' => 'father',
            'status' => 'approved',
            'verified_at' => now(),
        ]);
        GuardianStudent::create([
            'institution_id' => $f['institution']->id,
            'guardian_user_id' => $f['guardianA']->id,
            'student_id' => $f['child2']->id,
            'relationship' => 'mother',
            'status' => 'approved',
            'verified_at' => now(),
        ]);

        $msg = StudentMessage::create([
            'institution_id' => $f['institution']->id,
            'student_id' => $f['child1']->id,
            'sender_name' => 'Class Teacher',
            'title' => 'Notice',
            'message' => 'Parent meeting tomorrow',
            'is_read' => false,
        ]);

        // 27: guardianA can access both children and switch between them
        $this->actingAs($f['guardianA'], 'sanctum');
        $this->getJson("/api/guardian/children/{$f['child1']->id}/dashboard")
            ->assertStatus(200)
            ->assertJsonPath('student.id', $f['child1']->id);
        $this->getJson("/api/guardian/children/{$f['child2']->id}/dashboard")
            ->assertStatus(200)
            ->assertJsonPath('student.id', $f['child2']->id);

        // 29: guardianB MUST get 403 Forbidden on ALL child1 endpoints
        $this->actingAs($f['guardianB'], 'sanctum');
        $this->getJson("/api/guardian/children/{$f['child1']->id}/dashboard")->assertStatus(403);
        $this->getJson("/api/guardian/children/{$f['child1']->id}/attendance-analytics")->assertStatus(403);
        $this->getJson("/api/guardian/children/{$f['child1']->id}/fees")->assertStatus(403);
        $this->getJson("/api/guardian/children/{$f['child1']->id}/messages")->assertStatus(403);
        $this->postJson("/api/guardian/children/{$f['child1']->id}/messages/{$msg->id}/read")->assertStatus(403);
        $this->getJson("/api/guardian/children/{$f['child1']->id}/academic-results")->assertStatus(403);
    }
}
