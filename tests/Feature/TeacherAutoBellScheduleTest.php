<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\BellSchedule;
use App\Models\ClassRoutine;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherAutoBellScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_auto_bell_periods_tiffin_closing_routine_and_admin_panel(): void
    {
        $inst = Institution::create([
            'name' => 'Auto Bell School',
            'slug' => 'auto-bell-school',
            'code' => 'ABS001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Mirpur',
            'phone' => '01722000011',
            'email' => 'abs@example.com',
            'address' => 'Mirpur, Dhaka',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9', 'numeric_value' => 9]);
        $secA = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'A']);

        $teacherUser = User::create([
            'name' => 'Bell Teacher',
            'email' => 'bell.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $teacher = Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-BELL-1',
            'name' => 'Bell Teacher',
            'designation' => 'Teacher',
            'department' => 'Physics',
            'phone' => '01722000022',
            'email' => 'bell.teacher@example.com',
            'status' => 'active',
        ]);

        $adminUser = User::create([
            'name' => 'Bell Admin',
            'email' => 'bell.admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'institution_admin',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);

        // 221-226: Create 1st, 2nd, 3rd Period + Tiffin Break + Closing Bell
        BellSchedule::create([
            'institution_id' => $inst->id,
            'title' => '১ম পিরিয়ড',
            'bell_time' => '09:00',
            'end_time' => '09:45',
            'period_number' => 1,
            'bell_type' => 'period',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        BellSchedule::create([
            'institution_id' => $inst->id,
            'title' => '২য় পিরিয়ড',
            'bell_time' => '09:45',
            'end_time' => '10:30',
            'period_number' => 2,
            'bell_type' => 'period',
            'is_active' => true,
            'sort_order' => 2,
        ]);
        BellSchedule::create([
            'institution_id' => $inst->id,
            'title' => '৩য় পিরিয়ড',
            'bell_time' => '10:30',
            'end_time' => '11:15',
            'period_number' => 3,
            'bell_type' => 'period',
            'is_active' => true,
            'sort_order' => 3,
        ]);
        BellSchedule::create([
            'institution_id' => $inst->id,
            'title' => 'টিফিন বিরতি',
            'bell_time' => '11:15',
            'end_time' => '11:45',
            'bell_type' => 'tiffin',
            'is_active' => true,
            'sort_order' => 4,
        ]);
        BellSchedule::create([
            'institution_id' => $inst->id,
            'title' => 'ছুটির ঘণ্টা',
            'bell_time' => '14:00',
            'bell_type' => 'closing',
            'is_active' => true,
            'sort_order' => 5,
        ]);

        ClassRoutine::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'teacher_id' => $teacher->id,
            'day' => 'Sunday',
            'subject' => 'পদার্থবিজ্ঞান',
            'start_time' => '09:00:00',
            'end_time' => '09:45:00',
        ]);

        // 228: Institution Admin Panel Auto Bell page loads cleanly
        $this->actingAs($adminUser)
            ->get(route('institution.auto-bell'))
            ->assertOk();

        // 227: Teacher App fetches complete bell schedule + class routine
        Sanctum::actingAs($teacherUser);
        $this->getJson('/api/teacher/bell-schedule')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(5, 'bell_schedules')
            ->assertJsonPath('bell_schedules.0.period_number', 1)
            ->assertJsonPath('bell_schedules.0.start_time', '09:00')
            ->assertJsonPath('bell_schedules.0.end_time', '09:45')
            ->assertJsonPath('bell_schedules.1.period_number', 2)
            ->assertJsonPath('bell_schedules.2.period_number', 3)
            ->assertJsonPath('bell_schedules.3.bell_type', 'tiffin')
            ->assertJsonPath('bell_schedules.4.bell_type', 'closing')
            ->assertJsonCount(1, 'routines')
            ->assertJsonPath('routines.0.subject', 'পদার্থবিজ্ঞান');
    }
}
