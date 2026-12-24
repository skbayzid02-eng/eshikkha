<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherProfileAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_profile_edit_photo_upload_password_change_and_logout(): void
    {
        Storage::fake('public');

        $inst = Institution::create([
            'name' => 'Settings High School',
            'slug' => 'settings-high-school',
            'code' => 'SET001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Dhanmondi',
            'phone' => '01721000011',
            'email' => 'set@example.com',
            'address' => 'Dhanmondi, Dhaka',
        ]);

        $teacherUser = User::create([
            'name' => 'Old Teacher Name',
            'email' => 'set.teacher@example.com',
            'password' => Hash::make('oldpass123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $teacher = Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-SET-1',
            'name' => 'Old Teacher Name',
            'designation' => 'Lecturer',
            'department' => 'Math',
            'phone' => '01721000022',
            'email' => 'set.teacher@example.com',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUser);

        // 214 security: Reject invalid photo extension
        $this->putJson('/api/teacher/profile', [
            'photo_name' => 'virus.exe',
            'photo_base64' => base64_encode('bad'),
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'invalid_photo_type');

        // 213 & 214: Edit profile details & upload valid PNG avatar
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $res = $this->putJson('/api/teacher/profile', [
            'name' => 'Updated Teacher Name',
            'phone' => '01721999999',
            'designation' => 'Senior Lecturer',
            'department' => 'Higher Math',
            'photo_name' => 'avatar.png',
            'photo_base64' => base64_encode($pngBytes),
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('teacher.name', 'Updated Teacher Name')
            ->assertJsonPath('teacher.phone', '01721999999')
            ->assertJsonPath('teacher.designation', 'Senior Lecturer');

        $teacher->refresh();
        $this->assertSame('Updated Teacher Name', $teacher->name);
        $this->assertNotNull($teacher->photo);
        Storage::disk('public')->assertExists($teacher->photo);
        $this->assertStringContainsString('storage/', (string) $res->json('teacher.photo'));

        // 215: Wrong current password rejected
        $this->postJson('/api/teacher/change-password', [
            'current_password' => 'wrongpass',
            'new_password' => 'newpass123',
            'new_password_confirmation' => 'newpass123',
        ])->assertStatus(422);

        // 215: Valid password change succeeds
        $this->postJson('/api/teacher/change-password', [
            'current_password' => 'oldpass123',
            'new_password' => 'newpass123',
            'new_password_confirmation' => 'newpass123',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $teacherUser->refresh();
        $this->assertTrue(Hash::check('newpass123', $teacherUser->password));

        // 220: Logout succeeds
        $this->postJson('/api/teacher/logout')->assertOk();
    }
}
