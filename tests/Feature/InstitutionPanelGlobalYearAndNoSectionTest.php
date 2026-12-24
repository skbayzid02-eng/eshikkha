<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionPanelGlobalYearAndNoSectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_adding_academic_year_syncs_across_all_institution_pages_and_no_section_label_exists(): void
    {
        $institution = Institution::firstOrFail();
        $admin = User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);

        // Add 2027, 2028, 2029 using only the year name (as in the global quick-add modal)
        foreach (['2027', '2028', '2029'] as $yearName) {
            $this->actingAs($admin)
                ->withSession(['active_institution_id' => $institution->id])
                ->post(route('institution.academic-years.store'), [
                    'name' => $yearName,
                    'switch_immediately' => '1',
                ])
                ->assertRedirect();
        }

        $routesToCheck = [
            'institution.dashboard',
            'institution.academic-years',
            'institution.classes',
            'institution.students',
            'institution.admissions',
            'institution.student-leaves',
            'institution.teachers',
            'institution.payroll',
            'institution.teacher-leaves',
            'institution.attendance',
            'institution.qr-attendance',
            'institution.id-cards',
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

        foreach ($routesToCheck as $routeName) {
            $response = $this->actingAs($admin)
                ->withSession(['active_institution_id' => $institution->id])
                ->get(route($routeName));

            $response->assertOk();

            $html = (string) $response->getContent();

            // Every single page must display all synced academic years (2026, 2027, 2028, 2029)
            $this->assertStringContainsString('2026', $html, "Route [{$routeName}] missing year 2026");
            $this->assertStringContainsString('2027', $html, "Route [{$routeName}] missing year 2027");
            $this->assertStringContainsString('2028', $html, "Route [{$routeName}] missing year 2028");
            $this->assertStringContainsString('2029', $html, "Route [{$routeName}] missing year 2029");
            $this->assertStringContainsString('নতুন সাল', $html, "Route [{$routeName}] missing quick-add year button");

            // No page in the institution admin panel may contain the word 'শাখা'
            $this->assertStringNotContainsString('শাখা', $html, "Route [{$routeName}] still contains 'শাখা'");
        }
    }
}
