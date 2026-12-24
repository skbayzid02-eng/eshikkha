<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\ClassAttendance;
use App\Models\GuardianStudent;
use App\Models\Institution;
use App\Models\PushNotification;
use App\Models\SchoolCalendarEvent;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherAttendanceCalendarAndAbsentReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendance_calendar_holidays_daily_totals_percentages_and_absent_guardian_notification(): void
    {
        $inst = Institution::create([
            'name' => 'Calendar High School',
            'slug' => 'calendar-high-school',
            'code' => 'CHS001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Gulshan',
            'phone' => '01715000011',
            'email' => 'chs@example.com',
            'address' => 'Gulshan, Dhaka',
            'id_card_settings' => [
                'weekly_holidays' => [Carbon::FRIDAY, Carbon::SATURDAY],
            ],
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9', 'numeric_value' => 9]);
        $secA = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'A']);

        $teacherUser = User::create([
            'name' => 'Cal Teacher',
            'email' => 'cal.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $teacher = Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-CAL-1',
            'name' => 'Cal Teacher',
            'designation' => 'Teacher',
            'department' => 'Math',
            'phone' => '01715000022',
            'email' => 'cal.teacher@example.com',
            'status' => 'active',
        ]);

        $presentStudent = Student::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-CAL-1',
            'roll_number' => '1',
            'name' => 'Present Student',
            'gender' => 'male',
            'guardian_name' => 'Present Guardian',
            'guardian_phone' => '01715000033',
            'status' => 'active',
        ]);

        $absentStudent = Student::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-CAL-2',
            'roll_number' => '2',
            'name' => 'Absent Student',
            'gender' => 'female',
            'guardian_name' => 'Absent Guardian',
            'guardian_phone' => '01715000044',
            'status' => 'active',
        ]);

        $absentGuardianUser = User::create([
            'name' => 'Absent Guardian User',
            'email' => 'abs.guardian@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'guardian',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        GuardianStudent::create([
            'guardian_user_id' => $absentGuardianUser->id,
            'student_id' => $absentStudent->id,
            'relationship' => 'mother',
            'status' => 'approved',
        ]);

        $year = Carbon::today()->year;
        $month = Carbon::today()->month;
        $day1 = Carbon::create($year, $month, 5)->toDateString();
        $holidayDay = Carbon::create($year, $month, 16)->toDateString();

        // 134: Institution Calendar Holiday
        SchoolCalendarEvent::create([
            'institution_id' => $inst->id,
            'title' => 'বিজয় দিবস ছুটি',
            'event_type' => SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY,
            'start_date' => $holidayDay,
            'end_date' => $holidayDay,
            'days_count' => 1,
            'is_school_closed' => true,
            'audience' => 'all',
        ]);

        // 133, 136, 137, 140: Main ClassAttendance records for day1 (1 present, 1 absent -> 50%)
        ClassAttendance::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'student_id' => $presentStudent->id,
            'teacher_id' => $teacher->id,
            'date' => $day1,
            'status' => 'present',
        ]);
        ClassAttendance::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'student_id' => $absentStudent->id,
            'teacher_id' => $teacher->id,
            'date' => $day1,
            'status' => 'absent',
        ]);

        Sanctum::actingAs($teacherUser);

        $calRes = $this->getJson("/api/teacher/attendance/yearly?year={$year}&month={$month}&class_id={$class9->id}&section_id={$secA->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('holidays.'.$holidayDay, 'বিজয় দিবস ছুটি')
            ->assertJsonPath('daily_totals.'.$day1.'.present', 1)
            ->assertJsonPath('daily_totals.'.$day1.'.absent', 1)
            ->assertJsonPath('daily_totals.'.$day1.'.total', 2)
            ->assertJsonPath('daily_totals.'.$day1.'.percentage', 50)
            ->assertJsonPath('yearly_summary.total_days', 2)
            ->assertJsonPath('yearly_summary.present_days', 1)
            ->assertJsonPath('yearly_summary.percentage', 50);

        // Weekly holidays include Friday (5) and Saturday (6)
        $this->assertEquals([5, 6], $calRes->json('weekly_holidays'));
        // Daily records populated for calendar even without student_id!
        $this->assertNotEmpty($calRes->json('students_summary.0.daily_records'));

        // 138 & 139: Notify Absent Guardians sends push notification to absent student's approved guardian
        $this->postJson('/api/teacher/attendance/notify-absent', [
            'date' => $day1,
            'class_id' => $class9->id,
            'section_id' => $secA->id,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('notified_students_count', 1)
            ->assertJsonPath('notified_guardians_count', 1);

        $this->assertSame(
            1,
            PushNotification::where('user_id', $absentGuardianUser->id)
                ->where('type', 'absent_alert')
                ->count()
        );
    }
}
