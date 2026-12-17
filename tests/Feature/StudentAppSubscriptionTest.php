<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAppSubscription;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class StudentAppSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_institution_panel_and_teacher_app_are_free_while_student_app_requires_super_admin_approval(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        // Super Admin creates a new institution without any institution subscription fee
        $this->actingAs($superAdmin)->post(route('super-admin.institutions.store'), [
            'name' => 'Free Panel School',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Gazipur',
            'phone' => '01711223344',
            'email' => 'admin@freepanelschool.edu.bd',
            'admin_password' => 'FreePass12',
        ])->assertRedirect();

        $institution = Institution::where('email', 'admin@freepanelschool.edu.bd')->firstOrFail();

        $this->assertSame('free', $institution->subscription_plan);
        $this->assertFalse($institution->student_app_enabled);
        $this->assertSame(100, $institution->student_app_price_per_device);

        // Create a teacher & student in this institution
        $teacherUser = User::create([
            'institution_id' => $institution->id,
            'name' => 'Free Teacher',
            'email' => 'teacher@freepanelschool.edu.bd',
            'password' => 'password123',
            'role' => 'teacher',
            'phone' => '01722000011',
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $institution->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'EMP-FREE-01',
            'name' => 'Free Teacher',
            'designation' => 'Assistant Teacher',
            'department' => 'Science',
            'email' => 'teacher@freepanelschool.edu.bd',
            'phone' => '01722000011',
            'status' => 'active',
        ]);

        $studentUser = User::create([
            'institution_id' => $institution->id,
            'name' => 'Sub Student',
            'email' => 'student@freepanelschool.edu.bd',
            'password' => 'password123',
            'role' => 'student',
            'phone' => '01722000022',
            'status' => 'active',
        ]);
        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 8',
            'numeric_level' => 8,
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'Section A',
            'shift' => 'morning',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $studentUser->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'FPS-001',
            'roll_number' => 1,
            'name' => 'Sub Student',
            'gender' => 'male',
            'guardian_name' => 'Test Guardian',
            'guardian_phone' => '01722000099',
            'status' => 'active',
        ]);

        // Teacher App login works 100% FREE with no subscription
        $this->postJson('/api/teacher/login', [
            'email' => 'teacher@freepanelschool.edu.bd',
            'password' => 'password123',
        ])->assertStatus(200)
            ->assertJson(['success' => true]);

        // Student App is BLOCKED (403) until Super Admin approves Student App for this institution
        $this->postJson('/api/student/login', [
            'email' => 'student@freepanelschool.edu.bd',
            'password' => 'password123',
            'device_id' => 'phone-1',
        ])->assertStatus(403)
            ->assertJson([
                'success' => false,
                'error_code' => 'student_app_disabled',
            ]);

        // Super Admin enables Student App for this institution
        $this->actingAs($superAdmin)->post(route('super-admin.institutions.student-app', $institution->id), [
            'student_app_enabled' => 1,
            'student_app_price_per_device' => 100,
        ])->assertRedirect();

        $institution->refresh();
        $this->assertTrue($institution->student_app_enabled);

        // Student STILL needs an active subscription (৳100/device)
        $this->postJson('/api/student/login', [
            'email' => 'student@freepanelschool.edu.bd',
            'password' => 'password123',
            'device_id' => 'phone-1',
        ])->assertStatus(403)
            ->assertJson([
                'success' => false,
                'error_code' => 'subscription_required',
                'price_per_device' => 100,
            ]);

        // Super Admin approves student for 1 mobile device = ৳100
        $this->actingAs($superAdmin)->post(route('super-admin.students.subscription', $student->id), [
            'status' => 'active',
            'allowed_devices' => 1,
            'payment_method' => 'bKash',
            'payment_reference' => 'TRX100',
        ])->assertRedirect();

        $this->assertDatabaseHas('student_app_subscriptions', [
            'student_id' => $student->id,
            'status' => 'active',
            'allowed_devices' => 1,
            'price_per_device' => 100,
            'total_amount' => 100,
        ]);

        // Phone #1 logs in cleanly
        $this->postJson('/api/student/login', [
            'email' => 'student@freepanelschool.edu.bd',
            'password' => 'password123',
            'device_id' => 'phone-1',
            'device_name' => 'Samsung Galaxy',
        ])->assertStatus(200)
            ->assertJsonPath('subscription.allowed_devices', 1)
            ->assertJsonPath('subscription.active_devices', 1)
            ->assertJsonPath('subscription.total_amount', 100);

        // Phone #2 is BLOCKED because 1-device plan (৳100) is full — requires ৳200 for 2 phones!
        $this->postJson('/api/student/login', [
            'email' => 'student@freepanelschool.edu.bd',
            'password' => 'password123',
            'device_id' => 'phone-2',
            'device_name' => 'Xiaomi Redmi',
        ])->assertStatus(403)
            ->assertJson([
                'success' => false,
                'error_code' => 'device_limit_exceeded',
                'allowed_devices' => 1,
                'active_devices' => 1,
                'price_per_device' => 100,
                'current_total_amount' => 100,
                'next_total_amount' => 200,
            ]);

        // Super Admin upgrades student to 2 mobile devices = ৳200
        $this->actingAs($superAdmin)->post(route('super-admin.students.subscription', $student->id), [
            'status' => 'active',
            'allowed_devices' => 2,
            'payment_method' => 'bKash',
            'payment_reference' => 'TRX200',
        ])->assertRedirect();

        $this->assertDatabaseHas('student_app_subscriptions', [
            'student_id' => $student->id,
            'allowed_devices' => 2,
            'total_amount' => 200,
        ]);

        // Phone #2 now logs in cleanly
        $this->postJson('/api/student/login', [
            'email' => 'student@freepanelschool.edu.bd',
            'password' => 'password123',
            'device_id' => 'phone-2',
            'device_name' => 'Xiaomi Redmi',
        ])->assertStatus(200)
            ->assertJsonPath('subscription.allowed_devices', 2)
            ->assertJsonPath('subscription.active_devices', 2)
            ->assertJsonPath('subscription.total_amount', 200);

        // Phone #3 is blocked (requires ৳300 for 3 phones)
        Cache::flush();
        $this->postJson('/api/student/login', [
            'email' => 'student@freepanelschool.edu.bd',
            'password' => 'password123',
            'device_id' => 'phone-3',
        ])->assertStatus(403)
            ->assertJsonPath('error_code', 'device_limit_exceeded')
            ->assertJsonPath('next_total_amount', 300);

        // Super Admin subscriptions page renders free panels & live ৳100/mobile pricing
        $this->actingAs($superAdmin)->get(route('super-admin.subscriptions'))
            ->assertStatus(200)
            ->assertSee('সম্পূর্ণ ফ্রি')
            ->assertSee('৳ ১০০')
            ->assertSee('Free Panel School')
            ->assertSee('Sub Student');

        // Student subscription status API reflects active 2-device quota
        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/student/subscription')
            ->assertStatus(200)
            ->assertJsonPath('institution_student_app_enabled', true)
            ->assertJsonPath('subscription.allowed_devices', 2)
            ->assertJsonPath('subscription.active_devices', 2)
            ->assertJsonPath('subscription.total_amount', 200);

        // Resetting devices as Super Admin clears registered phones so student can bind a new phone
        $this->actingAs($superAdmin)
            ->post(route('super-admin.students.devices.reset', $student->id))
            ->assertRedirect();

        $this->postJson('/api/student/login', [
            'email' => 'student@freepanelschool.edu.bd',
            'password' => 'password123',
            'device_id' => 'phone-3',
        ])->assertStatus(200)
            ->assertJsonPath('subscription.active_devices', 1);
    }

    public function test_student_app_subscription_price_calculation(): void
    {
        $this->assertSame(100, StudentAppSubscription::calculateTotalAmount(1, 100));
        $this->assertSame(200, StudentAppSubscription::calculateTotalAmount(2, 100));
        $this->assertSame(300, StudentAppSubscription::calculateTotalAmount(3, 100));
    }
}
