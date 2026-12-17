<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\NationalStatisticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class NationalStatisticsReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_national_statistics_service_computes_accurate_totals_ownership_division_district_and_periodic_reports(): void
    {
        $service = app(NationalStatisticsService::class);
        $report = $service->compile(['year' => (int) date('Y'), 'month' => (int) date('n')]);

        $expectedInstitutions = Institution::count();
        $expectedStudents = Student::count();
        $expectedTeachers = Teacher::count();
        $expectedGovt = Institution::where('ownership_type', 'government')->count();
        $expectedPrivate = Institution::where('ownership_type', 'private')->count();

        $this->assertSame($expectedInstitutions, $report['summary']['total_institutions']);
        $this->assertSame($expectedStudents, $report['summary']['total_students']);
        $this->assertSame($expectedTeachers, $report['summary']['total_teachers']);
        $this->assertSame($expectedGovt, $report['summary']['government']['institutions']);
        $this->assertSame($expectedPrivate, $report['summary']['private']['institutions']);
        $this->assertGreaterThan(0, $expectedGovt);
        $this->assertGreaterThan(0, $expectedPrivate);

        // All 8 official Bangladesh divisions present
        $divisionNames = collect($report['division_breakdown'])->pluck('division')->all();
        foreach (['Dhaka', 'Chittagong', 'Rajshahi', 'Khulna', 'Barishal', 'Sylhet', 'Rangpur', 'Mymensingh'] as $div) {
            $this->assertContains($div, $divisionNames);
        }

        // District breakdown sums up to total institutions
        $districtSum = collect($report['district_breakdown'])->sum('total');
        $this->assertSame($expectedInstitutions, $districtSum);

        // Monthly report has 12 months and annual report includes current year
        $this->assertCount(12, $report['monthly_report']);
        $this->assertContains((int) date('Y'), collect($report['annual_report'])->pluck('year')->all());
    }

    public function test_super_admin_can_view_national_statistics_page_with_filters(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $this->actingAs($superAdmin)
            ->get(route('super-admin.reports'))
            ->assertOk()
            ->assertSee('National Statistics &amp; Reports', false)
            ->assertSee('সরকারি ও বেসরকারি প্রতিষ্ঠানের হিসাব')
            ->assertSee('বিভাগভিত্তিক প্রতিষ্ঠানের হিসাব')
            ->assertSee('জেলাভিত্তিক প্রতিষ্ঠানের হিসাব')
            ->assertSee('মাসিক রিপোর্ট')
            ->assertSee('বার্ষিক রিপোর্ট');

        // Ownership & division filter
        $this->actingAs($superAdmin)
            ->get(route('super-admin.reports', [
                'division' => 'Dhaka',
                'ownership_type' => 'private',
                'year' => date('Y'),
            ]))
            ->assertOk()
            ->assertSee('Dhaka');
    }

    public function test_super_admin_can_download_excel_and_view_pdf_report(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        // 1. Excel (.xls) download
        $excelResponse = $this->actingAs($superAdmin)
            ->get(route('super-admin.reports.export.excel', ['year' => date('Y')]));

        $excelResponse->assertOk();
        $this->assertStringContainsString('application/vnd.ms-excel', (string) $excelResponse->headers->get('content-type'));
        $this->assertStringContainsString('.xls', (string) $excelResponse->headers->get('content-disposition'));

        $xmlContent = $excelResponse->streamedContent();
        $this->assertStringContainsString('<Workbook', $xmlContent);
        $this->assertStringContainsString('National Overview', $xmlContent);
        $this->assertStringContainsString('Division Breakdown', $xmlContent);
        $this->assertStringContainsString('District Breakdown', $xmlContent);
        $this->assertStringContainsString('Monthly Report', $xmlContent);
        $this->assertStringContainsString('Annual Report', $xmlContent);
        $this->assertStringContainsString('Institutions List', $xmlContent);

        // 2. PDF print/download view
        $this->actingAs($superAdmin)
            ->get(route('super-admin.reports.export.pdf', ['year' => date('Y'), 'autoprint' => 1]))
            ->assertOk()
            ->assertSee('National Statistics &amp; Reports', false)
            ->assertSee('বিভাগভিত্তিক প্রতিষ্ঠানের হিসাব')
            ->assertSee('জেলাভিত্তিক প্রতিষ্ঠানের হিসাব')
            ->assertSee('window.print()', false);
    }

    public function test_rbac_blocks_staff_without_view_reports_permission(): void
    {
        $unauthorizedStaff = User::create([
            'name' => 'Notice Only Staff',
            'email' => 'notice.only@eshikkha.com',
            'password' => Hash::make('password'),
            'role' => 'super_admin_staff',
            'admin_permissions' => ['view_dashboard', 'manage_notices'],
            'status' => 'active',
        ]);

        $this->actingAs($unauthorizedStaff)
            ->get(route('super-admin.reports'))
            ->assertForbidden();

        $this->actingAs($unauthorizedStaff)
            ->get(route('super-admin.reports.export.excel'))
            ->assertForbidden();

        $this->actingAs($unauthorizedStaff)
            ->get(route('super-admin.reports.export.pdf'))
            ->assertForbidden();
    }

    public function test_super_admin_dashboard_and_homepage_show_exact_database_counts_without_artificial_offsets(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $actualInstitutions = Institution::count();
        $actualStudents = Student::count();
        $actualTeachers = Teacher::count();
        $actualDistricts = Institution::whereNotNull('district')
            ->where('district', '!=', '')
            ->distinct('district')
            ->count('district');

        // Super Admin Dashboard uses exact DB counts (no +18500 / +1120)
        $dashboardResponse = $this->actingAs($superAdmin)
            ->get(route('super-admin.dashboard'))
            ->assertOk();

        $dashboardResponse->assertViewHas('totalInstitutions', $actualInstitutions);
        $dashboardResponse->assertViewHas('totalStudents', $actualStudents);
        $dashboardResponse->assertViewHas('totalTeachers', $actualTeachers);
        $dashboardResponse->assertViewHas('coveredDistricts', $actualDistricts);
        $dashboardResponse->assertDontSee(number_format($actualStudents + 18500));
        $dashboardResponse->assertDontSee(number_format($actualTeachers + 1120));

        // Homepage uses exact DB counts (no +14500 / +850 / hardcoded 64)
        $homeResponse = $this->get(route('home'))->assertOk();
        $homeResponse->assertViewHas('stats', function (array $stats) use ($actualInstitutions, $actualStudents, $actualTeachers, $actualDistricts): bool {
            return $stats['total_institutions'] === $actualInstitutions
                && $stats['total_students'] === $actualStudents
                && $stats['total_teachers'] === $actualTeachers
                && $stats['total_districts'] === $actualDistricts;
        });
    }
}
