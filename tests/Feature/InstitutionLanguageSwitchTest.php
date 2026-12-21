<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionLanguageSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function institutionAdmin(): User
    {
        $institution = Institution::where('status', 'active')
            ->whereNotNull('portal_token')
            ->firstOrFail();

        return User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
    }

    /**
     * Extract visible text nodes from HTML, excluding <script>, <style>, <textarea>, and data-no-translate blocks.
     */
    private function extractVisibleUiText(string $html): string
    {
        $clean = preg_replace('/<(script|style|textarea)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $clean = preg_replace('/<([a-z0-9]+)\b[^>]*\bdata-no-translate\b[^>]*>.*?<\/\1>/is', ' ', $clean) ?? $clean;

        return html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function test_bangla_mode_has_no_english_ui_labels_and_keeps_language_switcher(): void
    {
        $admin = $this->institutionAdmin();

        $response = $this->actingAs($admin)
            ->get(route('institution.dashboard'))
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee('ক্যাম্পাস অ্যাডমিন ড্যাশবোর্ড')
            ->assertSee('মোট শিক্ষার্থী')
            ->assertSee('ইআইআইএন:')
            ->assertSee('দ্রুত সেবা')
            ->assertSee(route('institution.locale.switch', 'bn'), false)
            ->assertSee(route('institution.locale.switch', 'en'), false);

        $visibleText = $this->extractVisibleUiText($response->getContent());

        foreach ([
            'Quick Actions',
            'Admission',
            'Payroll',
            'Result Engine',
            'Seat Plan',
            'Homepage',
            'EIIN',
            'bKash',
            'RFID',
            'SMS',
            'QR',
        ] as $forbiddenEnglish) {
            $this->assertStringNotContainsString(
                $forbiddenEnglish,
                $visibleText,
                "Found English UI text [{$forbiddenEnglish}] inside Bangla mode."
            );
        }
    }

    public function test_english_mode_translates_all_major_institution_pages_without_bangla_ui_text(): void
    {
        $admin = $this->institutionAdmin();

        $this->actingAs($admin)
            ->from(route('institution.dashboard'))
            ->get(route('institution.locale.switch', 'en'))
            ->assertRedirect(route('institution.dashboard'))
            ->assertSessionHas('institution_locale', 'en');

        $routes = [
            'institution.dashboard',
            'institution.academic-years',
            'institution.classes',
            'institution.students',
            'institution.admissions',
            'institution.teachers',
            'institution.payroll',
            'institution.attendance',
            'institution.fees',
            'institution.fees-accounts',
            'institution.result-engine',
            'institution.seat-plans',
            'institution.routines',
            'institution.homework-diary',
            'institution.auto-bell',
            'institution.hostel',
            'institution.library',
            'institution.transport',
            'institution.inventory',
            'institution.calendar',
            'institution.documents',
            'institution.reports',
            'institution.roles',
            'institution.testimonials',
            'institution.notices',
            'institution.push-notifications',
        ];

        foreach ($routes as $routeName) {
            $response = $this->actingAs($admin)
                ->withSession(['institution_locale' => 'en'])
                ->get(route($routeName))
                ->assertOk()
                ->assertSee('<html lang="en">', false);

            $visibleText = $this->extractVisibleUiText($response->getContent());

            // Strip seeded institution/student/class Bangla proper names so only UI text is checked
            $this->assertStringNotContainsString('শ্রেণি ও শাখা ব্যবস্থাপনা', $visibleText);
            $this->assertStringNotContainsString('মোট শিক্ষার্থী', $visibleText);
            $this->assertStringNotContainsString('নতুন শ্রেণি তৈরি করুন', $visibleText);
            $this->assertStringNotContainsString('ড্যাশবোর্ড', $visibleText);
            $this->assertStringNotContainsString('লগআউট', $visibleText);
        }
    }

    public function test_clicking_bangla_switches_back_from_english_to_bangla(): void
    {
        $admin = $this->institutionAdmin();

        $this->actingAs($admin)
            ->withSession(['institution_locale' => 'en'])
            ->from(route('institution.classes'))
            ->get(route('institution.locale.switch', 'bn'))
            ->assertRedirect(route('institution.classes'))
            ->assertSessionHas('institution_locale', 'bn');

        $response = $this->actingAs($admin)
            ->withSession(['institution_locale' => 'bn'])
            ->get(route('institution.admissions'))
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee('ভর্তি ব্যবস্থাপনা সিস্টেম');

        $visibleText = $this->extractVisibleUiText($response->getContent());
        $this->assertStringNotContainsString('Admission Management', $visibleText);
    }

    public function test_unsupported_locale_returns_not_found(): void
    {
        $admin = $this->institutionAdmin();

        $this->actingAs($admin)
            ->get('/institution/locale/fr')
            ->assertNotFound();
    }

    public function test_institution_portal_login_supports_pure_bangla_and_pure_english(): void
    {
        $institution = Institution::where('status', 'active')
            ->whereNotNull('portal_token')
            ->firstOrFail();

        $loginUrl = route('manage.login', ['token' => $institution->portal_token]);

        // Default Bangla: no English labels like "School code" or "Username"
        $bnResponse = $this->get($loginUrl)
            ->assertOk()
            ->assertSee('শিক্ষা প্রতিষ্ঠান প্যানেলে প্রবেশ করুন')
            ->assertSee('প্রতিষ্ঠান কোড');

        $bnVisible = $this->extractVisibleUiText($bnResponse->getContent());
        $this->assertStringNotContainsString('School code', $bnVisible);
        $this->assertStringNotContainsString('Username', $bnVisible);

        // Switch to English: pure English, no Bangla
        $this->from($loginUrl)
            ->get(route('manage.locale.switch', 'en'))
            ->assertRedirect($loginUrl)
            ->assertSessionHas('institution_locale', 'en');

        $enResponse = $this->withSession(['institution_locale' => 'en'])
            ->get($loginUrl)
            ->assertOk()
            ->assertSee('Institution Management Panel')
            ->assertSee('Sign In to Institution Panel');

        $enVisible = $this->extractVisibleUiText($enResponse->getContent());
        $this->assertDoesNotMatchRegularExpression('/[\x{0980}-\x{09FF}]/u', $enVisible);
    }
}
