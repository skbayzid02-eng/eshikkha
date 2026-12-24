<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Institution;
use App\Models\SchoolCalendarEvent;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherOwnAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_own_attendance_checkin_checkout_late_duplicate_gps_holidays_reports_and_offline_sync(): void
    {
        $inst = Institution::create([
            'name' => 'Self Attendance School',
            'slug' => 'self-attendance-school',
            'code' => 'SAS001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Dhanmondi',
            'phone' => '01714000011',
            'email' => 'sas@example.com',
            'address' => 'Dhanmondi, Dhaka',
            'id_card_settings' => [
                'late_cutoff_time' => '09:00',
                'attendance_geofence' => [
                    'enabled' => true,
                    'latitude' => 23.7465,
                    'longitude' => 90.3760,
                    'radius_meters' => 200,
                ],
            ],
        ]);

        $teacherUser = User::create([
            'name' => 'Own Attendance Teacher',
            'email' => 'own.att@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $teacher = Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-OWN-1',
            'name' => 'Own Attendance Teacher',
            'designation' => 'Lecturer',
            'department' => 'Bangla',
            'phone' => '01714000022',
            'email' => 'own.att@example.com',
            'status' => 'active',
        ]);

        // 129: Add an explicit government holiday in the current month
        $holidayDate = Carbon::today()->startOfMonth()->addDays(2);
        SchoolCalendarEvent::create([
            'institution_id' => $inst->id,
            'title' => 'জাতীয় দিবস ছুটি',
            'event_type' => SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY,
            'start_date' => $holidayDate->toDateString(),
            'end_date' => $holidayDate->toDateString(),
            'days_count' => 1,
            'is_school_closed' => true,
            'audience' => 'all',
        ]);

        Sanctum::actingAs($teacherUser);

        // 125: Check-out before check-in fails cleanly (422)
        $this->postJson('/api/teacher/my-attendance/check-out')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'not_checked_in');

        // 131: Geofence enabled -> missing GPS rejected (422)
        $this->postJson('/api/teacher/my-attendance/check-in', [
            'status' => 'auto',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'gps_required');

        // 131: Outside geofence (> 200m away) rejected (422)
        $this->postJson('/api/teacher/my-attendance/check-in', [
            'status' => 'auto',
            'latitude' => 23.8103,
            'longitude' => 90.4125,
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'outside_geofence');

        // 124, 126, 131: Valid GPS check-in at 09:25 AM -> late by 25 minutes
        $lateMoment = Carbon::today()->setTime(9, 25, 0);
        $this->postJson('/api/teacher/my-attendance/check-in', [
            'status' => 'auto',
            'method' => 'gps',
            'latitude' => 23.7466,
            'longitude' => 90.3761,
            'checked_in_at' => $lateMoment->toIso8601String(),
        ])->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('record.status', 'late')
            ->assertJsonPath('record.late_minutes', 25)
            ->assertJsonPath('record.check_in_method', 'gps');

        // 130: Duplicate check-in on same day blocked (409)
        $this->postJson('/api/teacher/my-attendance/check-in', [
            'status' => 'auto',
            'latitude' => 23.7466,
            'longitude' => 90.3761,
            'checked_in_at' => $lateMoment->copy()->addMinutes(5)->toIso8601String(),
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_check_in')
            ->assertJsonPath('already_checked_in', true);

        // 125: Check-out succeeds and duplicate check-out is blocked (409)
        $checkoutMoment = Carbon::today()->setTime(16, 10, 0);
        $this->postJson('/api/teacher/my-attendance/check-out', [
            'latitude' => 23.7466,
            'longitude' => 90.3761,
            'checked_out_at' => $checkoutMoment->toIso8601String(),
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('record.check_out_time', '04:10:00 PM');

        $this->postJson('/api/teacher/my-attendance/check-out', [
            'checked_out_at' => $checkoutMoment->copy()->addMinutes(5)->toIso8601String(),
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'already_checked_out');

        // 127, 128, 129: Monthly & Yearly reports with working_days vs holiday_days
        $report = $this->getJson('/api/teacher/my-attendance?year='.Carbon::today()->year.'&month='.Carbon::today()->month)
            ->assertOk()
            ->assertJsonPath('today.checked_in', true)
            ->assertJsonPath('today.checked_out', true)
            ->assertJsonPath('today.status', 'late')
            ->assertJsonPath('month_stats.present_days', 1)
            ->assertJsonPath('month_stats.late_days', 1)
            ->assertJsonPath('year_stats.present_days', 1)
            ->assertJsonPath('year_stats.late_days', 1);

        $this->assertGreaterThan(0, (int) $report->json('month_stats.holiday_days'));
        $this->assertGreaterThan(0, (int) $report->json('month_stats.working_days'));
        $this->assertSame(
            (int) $report->json('month_stats.calendar_days'),
            (int) $report->json('month_stats.working_days') + (int) $report->json('month_stats.holiday_days')
        );

        // 132: Offline teacher_attendance check-in & check-out sync via /api/teacher/sync/push
        $yesterdayCheckIn = Carbon::yesterday()->setTime(8, 45, 0);
        $yesterdayCheckOut = Carbon::yesterday()->setTime(16, 0, 0);
        $this->postJson('/api/teacher/sync/push', [
            'operations' => [
                [
                    'client_mutation_id' => 'mut-own-att-in-001',
                    'entity_type' => 'teacher_attendance',
                    'operation' => 'create',
                    'payload' => [
                        'action' => 'check_in',
                        'status' => 'auto',
                        'method' => 'gps',
                        'latitude' => 23.7465,
                        'longitude' => 90.3760,
                        'checked_in_at' => $yesterdayCheckIn->toIso8601String(),
                    ],
                ],
                [
                    'client_mutation_id' => 'mut-own-att-out-001',
                    'entity_type' => 'teacher_attendance',
                    'operation' => 'create',
                    'payload' => [
                        'action' => 'check_out',
                        'checked_out_at' => $yesterdayCheckOut->toIso8601String(),
                    ],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.summary.applied', 2)
            ->assertJsonPath('data.summary.failed', 0);

        $syncedRow = Attendance::where('teacher_id', $teacher->id)
            ->whereDate('date', Carbon::yesterday()->toDateString())
            ->first();
        $this->assertNotNull($syncedRow);
        $this->assertSame('present', $syncedRow->status);
        $this->assertNotNull($syncedRow->check_in_at);
        $this->assertNotNull($syncedRow->check_out_at);
    }
}
