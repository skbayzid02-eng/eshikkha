<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Institution;
use App\Models\PushNotification;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherLeaveManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_leave_application_overlap_backdated_policy_approval_notification_and_attendance_sync(): void
    {
        $inst = Institution::create([
            'name' => 'Leave High School',
            'slug' => 'leave-high-school',
            'code' => 'LHS001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Motijheel',
            'phone' => '01716000011',
            'email' => 'lhs@example.com',
            'address' => 'Motijheel, Dhaka',
        ]);

        $teacherUser = User::create([
            'name' => 'Leave Teacher',
            'email' => 'leave.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $teacher = Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-LV-1',
            'name' => 'Leave Teacher',
            'designation' => 'Senior Teacher',
            'department' => 'English',
            'phone' => '01716000022',
            'email' => 'leave.teacher@example.com',
            'status' => 'active',
        ]);

        $adminUser = User::create([
            'name' => 'Leave Admin',
            'email' => 'leave.admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'institution_admin',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUser);

        // 150: Default policy blocks backdated leave
        $this->postJson('/api/teacher/my-leaves', [
            'leave_type' => 'sick',
            'title' => 'Past Sick Leave',
            'start_date' => Carbon::yesterday()->toDateString(),
            'end_date' => Carbon::yesterday()->toDateString(),
            'reason' => 'অসুস্থ ছিলাম',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'backdated_leave_not_allowed');

        // 146: Mandatory reason validation
        $start = Carbon::today()->addDays(2);
        $end = Carbon::today()->addDays(4);
        $this->postJson('/api/teacher/my-leaves', [
            'leave_type' => 'casual',
            'title' => 'No Reason Leave',
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'reason' => '',
        ])->assertStatus(422);

        // 141, 142, 143, 144: Valid 3-day leave created cleanly
        $created = $this->postJson('/api/teacher/my-leaves', [
            'leave_type' => 'casual',
            'title' => 'পারিবারিক জরুরি কাজ',
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'reason' => 'পারিবারিক অনুষ্ঠানের জন্য ৩ দিনের ছুটি প্রয়োজন।',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('leave.days_count', 3)
            ->assertJsonPath('leave.status', 'pending');

        $leaveId = (int) $created->json('leave.id');

        // 145: Overlapping leave blocked
        $this->postJson('/api/teacher/my-leaves', [
            'leave_type' => 'emergency',
            'title' => 'Overlapping Leave',
            'start_date' => $start->copy()->addDay()->toDateString(),
            'end_date' => $end->copy()->addDay()->toDateString(),
            'reason' => 'Overlap test',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'overlapping_leave');

        // 147, 148, 149: Admin approves leave -> Teacher gets PushNotification + 3 Attendance 'leave' rows created
        $this->actingAs($adminUser)
            ->post(route('institution.teacher-leaves.approve', $leaveId), [
                'admin_remarks' => 'অনুমোদন করা হলো',
            ])
            ->assertRedirect();

        $leave = TeacherLeave::findOrFail($leaveId);
        $this->assertSame(TeacherLeave::STATUS_APPROVED, $leave->status);

        // 148: Teacher received PushNotification
        $this->assertSame(
            1,
            PushNotification::where('user_id', $teacherUser->id)
                ->where('type', 'teacher_leave_status')
                ->count()
        );

        // 149: 3 days synced to Teacher Attendance as 'leave'
        $syncedDays = Attendance::where('institution_id', $inst->id)
            ->where('teacher_id', $teacher->id)
            ->whereNull('student_id')
            ->where('status', 'leave')
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->count();
        $this->assertSame(3, $syncedDays);

        // 150: Institution policy allows backdated leave up to 2 days -> 5 days ago rejected, 1 day ago accepted
        $inst->update([
            'id_card_settings' => [
                'leave_policy' => [
                    'allow_backdated_leave' => true,
                    'max_backdated_days' => 2,
                ],
            ],
        ]);

        Sanctum::actingAs($teacherUser);
        $this->postJson('/api/teacher/my-leaves', [
            'leave_type' => 'sick',
            'title' => 'Too Old Backdated',
            'start_date' => Carbon::today()->subDays(5)->toDateString(),
            'end_date' => Carbon::today()->subDays(5)->toDateString(),
            'reason' => '৫ দিন আগে অসুস্থ ছিলাম',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'backdated_limit_exceeded');

        $this->postJson('/api/teacher/my-leaves', [
            'leave_type' => 'sick',
            'title' => 'Yesterday Sick Leave',
            'start_date' => Carbon::yesterday()->toDateString(),
            'end_date' => Carbon::yesterday()->toDateString(),
            'reason' => 'গতকাল জ্বর ছিল',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('leave.days_count', 1);

        // Verify myLeaves returns policy & approved leave with admin_remarks
        $this->getJson('/api/teacher/my-leaves?year='.Carbon::today()->year)
            ->assertOk()
            ->assertJsonPath('policy.allow_backdated_leave', true)
            ->assertJsonPath('policy.max_backdated_days', 2)
            ->assertJsonFragment(['admin_remarks' => 'অনুমোদন করা হলো']);
    }
}
