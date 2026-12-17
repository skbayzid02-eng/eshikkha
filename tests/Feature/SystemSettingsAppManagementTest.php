<?php

namespace Tests\Feature;

use App\Models\AppVersion;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SystemSettingsAppManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_can_update_global_settings_and_view_system_status_and_server_monitoring(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $this->actingAs($superAdmin)
            ->post(route('super-admin.settings.global'), [
                'platform_name' => 'eShikkha National Cloud',
                'platform_name_bn' => 'ই-শিক্ষা জাতীয় প্ল্যাটফর্ম',
                'support_email' => 'helpdesk@eshikkha.com',
                'support_phone' => '01799-000111',
                'helpline_hours' => '২৪/৭ সাপোর্ট',
                'official_website' => 'https://eshikkha.edu.bd',
                'default_student_app_price' => 120,
                'default_academic_year' => '2026',
                'timezone' => 'Asia/Dhaka',
                'allow_institution_registration' => 1,
                'footer_notice' => 'সকল প্রতিষ্ঠানের জন্য জরুরি বিজ্ঞপ্তি।',
            ])
            ->assertRedirect(route('super-admin.settings', ['tab' => 'global']))
            ->assertSessionHas('success');

        $setting = PlatformSetting::current();
        $this->assertSame('eShikkha National Cloud', $setting->platform_name);
        $this->assertSame(120, $setting->default_student_app_price);
        $this->assertSame('helpdesk@eshikkha.com', $setting->support_email);

        $this->assertDatabaseHas('activity_logs', [
            'category' => 'system',
            'action' => 'system.global_settings_updated',
        ]);

        // System Status & API/Server Monitoring tab renders live telemetry
        $this->actingAs($superAdmin)
            ->get(route('super-admin.settings', ['tab' => 'status']))
            ->assertOk()
            ->assertSee('Server Monitoring')
            ->assertSee('API Monitoring')
            ->assertSee('Teacher Mobile App API')
            ->assertSee('Student Mobile App API')
            ->assertSee('Guardian Mobile App API')
            ->assertSee(PHP_VERSION);
    }

    public function test_app_version_management_updates_versions_and_exposes_app_config_api(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        AppVersion::ensureDefaults();

        $teacherApp = AppVersion::where('app_key', 'teacher')->firstOrFail();

        $this->actingAs($superAdmin)
            ->post(route('super-admin.settings.apps.update', $teacherApp->id), [
                'latest_version' => '2.1.0',
                'min_supported_version' => '2.0.0',
                'build_number' => 21,
                'force_update' => 1,
                'is_active' => 1,
                'android_download_url' => 'https://play.google.com/store/apps/details?id=bd.eshikkha.teacher',
                'ios_download_url' => 'https://apps.apple.com/app/eshikkha-teacher/id123456',
                'release_notes' => 'নতুন QR হাজিরা ও দ্রুত সিঙ্ক যুক্ত হয়েছে।',
            ])
            ->assertRedirect(route('super-admin.settings', ['tab' => 'apps']))
            ->assertSessionHas('success');

        // Public mobile app config API reflects updated version and force_update flag
        $this->getJson('/api/app-config/teacher')
            ->assertOk()
            ->assertJsonPath('app_key', 'teacher')
            ->assertJsonPath('latest_version', '2.1.0')
            ->assertJsonPath('min_supported_version', '2.0.0')
            ->assertJsonPath('build_number', 21)
            ->assertJsonPath('force_update', true)
            ->assertJsonPath('is_active', true);

        $this->getJson('/api/app-config/unknown')->assertNotFound();
    }

    public function test_maintenance_mode_blocks_public_web_and_api_with_503_while_super_admin_stays_accessible(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $teacher = User::where('role', 'teacher')->firstOrFail();

        // Enable Maintenance Mode
        $this->actingAs($superAdmin)
            ->post(route('super-admin.settings.maintenance'), [
                'maintenance_mode' => 1,
                'maintenance_title' => 'জরুরি সার্ভার আপগ্রেড চলছে',
                'maintenance_message' => 'রাত ২টা থেকে ৩টা পর্যন্ত রক্ষণাবেক্ষণ চলবে।',
                'maintenance_ends_at' => now()->addHours(2)->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect(route('super-admin.settings', ['tab' => 'maintenance']))
            ->assertSessionHas('success');

        // Public Homepage returns 503 Maintenance page
        $this->get(route('home'))
            ->assertStatus(503)
            ->assertSee('জরুরি সার্ভার আপগ্রেড চলছে');

        // Authenticated mobile API returns 503 JSON maintenance payload
        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/teacher/dashboard')
            ->assertStatus(503)
            ->assertJsonPath('maintenance_mode', true);

        // Super Admin panel, /api/health, and /api/app-config/{app} remain accessible!
        $this->actingAs($superAdmin)
            ->get(route('super-admin.settings', ['tab' => 'maintenance']))
            ->assertOk();

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'maintenance')
            ->assertJsonPath('maintenance_mode', true);

        $this->getJson('/api/app-config/student')
            ->assertOk()
            ->assertJsonPath('maintenance_mode', true);

        // Disable Maintenance Mode -> restores normal 200 access
        $this->actingAs($superAdmin)
            ->post(route('super-admin.settings.maintenance'), [
                'maintenance_mode' => 0,
                'maintenance_title' => 'সিস্টেম রক্ষণাবেক্ষণ চলছে',
            ])
            ->assertRedirect();

        $this->get(route('home'))->assertOk();
    }

    public function test_rbac_blocks_staff_without_manage_settings_permission(): void
    {
        $unauthorizedStaff = User::create([
            'name' => 'No Settings Staff',
            'email' => 'nosettings@eshikkha.com',
            'password' => Hash::make('password'),
            'role' => 'super_admin_staff',
            'admin_permissions' => ['view_dashboard', 'manage_notices'],
            'status' => 'active',
        ]);

        $this->actingAs($unauthorizedStaff)
            ->get(route('super-admin.settings'))
            ->assertForbidden();

        $this->actingAs($unauthorizedStaff)
            ->post(route('super-admin.settings.maintenance'), [
                'maintenance_mode' => 1,
                'maintenance_title' => 'Unauthorized',
            ])
            ->assertForbidden();
    }
}
