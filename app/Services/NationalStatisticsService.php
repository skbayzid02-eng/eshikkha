<?php

namespace App\Services;

use App\Models\Complaint;
use App\Models\Institution;
use App\Models\PlatformTransaction;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Collection;

class NationalStatisticsService
{
    /**
     * @var array<string, string>
     */
    public const BANGLADESH_DIVISIONS = [
        'Dhaka' => 'ঢাকা',
        'Chittagong' => 'চট্টগ্রাম',
        'Rajshahi' => 'রাজশাহী',
        'Khulna' => 'খুলনা',
        'Barishal' => 'বরিশাল',
        'Sylhet' => 'সিলেট',
        'Rangpur' => 'রংপুর',
        'Mymensingh' => 'ময়মনসিংহ',
    ];

    /**
     * @var array<int, string>
     */
    public const BENGALI_MONTHS = [
        1 => 'জানুয়ারি',
        2 => 'ফেব্রুয়ারি',
        3 => 'মার্চ',
        4 => 'এপ্রিল',
        5 => 'মে',
        6 => 'জুন',
        7 => 'জুলাই',
        8 => 'আগস্ট',
        9 => 'সেপ্টেম্বর',
        10 => 'অক্টোবর',
        11 => 'নভেম্বর',
        12 => 'ডিসেম্বর',
    ];

    /**
     * @var array<string, string>
     */
    public const INSTITUTION_TYPES = [
        'school' => 'স্কুল (School)',
        'college' => 'কলেজ (College)',
        'madrasah' => 'মাদ্রাসা (Madrasah)',
        'university' => 'বিশ্ববিদ্যালয় (University)',
    ];

    /**
     * Build complete National Statistics & Reports payload for web, Excel, and PDF views.
     *
     * @param  array{year?: int|null, month?: int|null, division?: string|null, ownership_type?: string|null, type?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function compile(array $filters = []): array
    {
        $currentYear = (int) date('Y');
        $selectedYear = isset($filters['year']) && (int) $filters['year'] >= 2020 && (int) $filters['year'] <= $currentYear + 2
            ? (int) $filters['year']
            : $currentYear;

        $selectedMonth = isset($filters['month']) && (int) $filters['month'] >= 1 && (int) $filters['month'] <= 12
            ? (int) $filters['month']
            : (int) date('n');

        $divisionFilter = ! empty($filters['division']) && $filters['division'] !== 'all'
            ? (string) $filters['division']
            : null;

        $ownershipFilter = ! empty($filters['ownership_type']) && in_array($filters['ownership_type'], Institution::OWNERSHIP_TYPES, true)
            ? (string) $filters['ownership_type']
            : null;

        $typeFilter = ! empty($filters['type']) && array_key_exists($filters['type'], self::INSTITUTION_TYPES)
            ? (string) $filters['type']
            : null;

        $institutionQuery = Institution::withCount(['students', 'teachers']);

        if ($divisionFilter !== null) {
            $institutionQuery->where('division', $divisionFilter);
        }

        if ($ownershipFilter !== null) {
            $institutionQuery->where('ownership_type', $ownershipFilter);
        }

        if ($typeFilter !== null) {
            $institutionQuery->where('type', $typeFilter);
        }

        /** @var Collection<int, Institution> $institutions */
        $institutions = $institutionQuery->orderBy('name')->get();
        $institutionIds = $institutions->pluck('id')->all();

        $totalInstitutions = $institutions->count();
        $activeInstitutions = $institutions->where('status', 'active')->count();
        $pendingInstitutions = $institutions->where('status', 'pending')->count();
        $suspendedInstitutions = $institutions->where('status', 'suspended')->count();

        $totalStudents = (int) $institutions->sum('students_count');
        $totalTeachers = (int) $institutions->sum('teachers_count');
        $totalGuardians = empty($institutionIds)
            ? 0
            : User::where('role', 'guardian')->whereIn('institution_id', $institutionIds)->count();

        // Government vs Private breakdown
        $govtInstitutions = $institutions->where('ownership_type', 'government');
        $privateInstitutions = $institutions->where('ownership_type', '!=', 'government');

        $govtCount = $govtInstitutions->count();
        $privateCount = $privateInstitutions->count();
        $govtShare = $totalInstitutions > 0 ? round(($govtCount / $totalInstitutions) * 100, 1) : 0.0;
        $privateShare = $totalInstitutions > 0 ? round(($privateCount / $totalInstitutions) * 100, 1) : 0.0;

        $summary = [
            'total_institutions' => $totalInstitutions,
            'active_institutions' => $activeInstitutions,
            'pending_institutions' => $pendingInstitutions,
            'suspended_institutions' => $suspendedInstitutions,
            'total_students' => $totalStudents,
            'total_teachers' => $totalTeachers,
            'total_guardians' => $totalGuardians,
            'government' => [
                'institutions' => $govtCount,
                'share_percent' => $govtShare,
                'students' => (int) $govtInstitutions->sum('students_count'),
                'teachers' => (int) $govtInstitutions->sum('teachers_count'),
                'active' => $govtInstitutions->where('status', 'active')->count(),
            ],
            'private' => [
                'institutions' => $privateCount,
                'share_percent' => $privateShare,
                'students' => (int) $privateInstitutions->sum('students_count'),
                'teachers' => (int) $privateInstitutions->sum('teachers_count'),
                'active' => $privateInstitutions->where('status', 'active')->count(),
            ],
        ];

        // Division-wise breakdown (all 8 official divisions + any additional values in DB)
        $allDivisionKeys = array_values(array_unique(array_merge(
            array_keys(self::BANGLADESH_DIVISIONS),
            $institutions->pluck('division')->filter()->all()
        )));

        $divisionBreakdown = collect($allDivisionKeys)->map(function (string $divisionKey) use ($institutions, $totalInstitutions): array {
            $group = $institutions->where('division', $divisionKey);
            $count = $group->count();

            return [
                'division' => $divisionKey,
                'label' => self::BANGLADESH_DIVISIONS[$divisionKey] ?? $divisionKey,
                'total' => $count,
                'government' => $group->where('ownership_type', 'government')->count(),
                'private' => $group->where('ownership_type', '!=', 'government')->count(),
                'active' => $group->where('status', 'active')->count(),
                'pending' => $group->where('status', 'pending')->count(),
                'students' => (int) $group->sum('students_count'),
                'teachers' => (int) $group->sum('teachers_count'),
                'share_percent' => $totalInstitutions > 0 ? round(($count / $totalInstitutions) * 100, 1) : 0.0,
            ];
        })->sortByDesc('total')->values()->all();

        // District-wise breakdown
        $districtBreakdown = $institutions
            ->groupBy(fn (Institution $inst): string => ($inst->division ?: 'অনির্ধারিত').'||'.($inst->district ?: 'অনির্ধারিত'))
            ->map(function (Collection $group, string $compositeKey) use ($totalInstitutions): array {
                [$division, $district] = explode('||', $compositeKey);
                $count = $group->count();

                return [
                    'division' => $division,
                    'division_label' => self::BANGLADESH_DIVISIONS[$division] ?? $division,
                    'district' => $district,
                    'total' => $count,
                    'government' => $group->where('ownership_type', 'government')->count(),
                    'private' => $group->where('ownership_type', '!=', 'government')->count(),
                    'active' => $group->where('status', 'active')->count(),
                    'students' => (int) $group->sum('students_count'),
                    'teachers' => (int) $group->sum('teachers_count'),
                    'share_percent' => $totalInstitutions > 0 ? round(($count / $totalInstitutions) * 100, 1) : 0.0,
                ];
            })
            ->sortBy([
                ['total', 'desc'],
                ['district', 'asc'],
            ])
            ->values()
            ->all();

        // Institution type vs Ownership cross-breakdown
        $ownershipByType = collect(self::INSTITUTION_TYPES)->map(function (string $label, string $typeKey) use ($institutions): array {
            $group = $institutions->where('type', $typeKey);

            return [
                'type' => $typeKey,
                'label' => $label,
                'total' => $group->count(),
                'government' => $group->where('ownership_type', 'government')->count(),
                'private' => $group->where('ownership_type', '!=', 'government')->count(),
                'students' => (int) $group->sum('students_count'),
                'teachers' => (int) $group->sum('teachers_count'),
            ];
        })->values()->all();

        // Available years
        $yearsFromInstitutions = $institutions->map(fn (Institution $i): int => (int) $i->created_at?->year)->filter()->all();
        $availableYears = collect(array_merge([$currentYear, $currentYear - 1, $currentYear - 2, $selectedYear], $yearsFromInstitutions))
            ->filter(fn ($y) => $y >= 2020)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        // Load scoped time-series collections for monthly & annual reports
        $studentsInScope = empty($institutionIds)
            ? collect()
            : Student::whereIn('institution_id', $institutionIds)->get(['id', 'created_at']);

        $teachersInScope = empty($institutionIds)
            ? collect()
            : Teacher::whereIn('institution_id', $institutionIds)->get(['id', 'created_at']);

        $transactionsInScope = empty($institutionIds)
            ? collect()
            : PlatformTransaction::whereIn('institution_id', $institutionIds)
                ->whereIn('status', ['verified', 'partially_refunded', 'refunded'])
                ->get(['id', 'amount', 'refunded_amount', 'status', 'verified_at', 'created_at']);

        $complaintsInScope = empty($institutionIds)
            ? collect()
            : Complaint::whereIn('institution_id', $institutionIds)
                ->get(['id', 'status', 'created_at']);

        // Monthly report (Jan - Dec of selectedYear)
        $monthlyReport = [];
        for ($month = 1; $month <= 12; $month++) {
            $instAdded = $institutions->filter(fn (Institution $i): bool => $i->created_at && (int) $i->created_at->year === $selectedYear && (int) $i->created_at->month === $month)->count();
            $studAdded = $studentsInScope->filter(fn ($s): bool => $s->created_at && (int) $s->created_at->year === $selectedYear && (int) $s->created_at->month === $month)->count();
            $teachAdded = $teachersInScope->filter(fn ($t): bool => $t->created_at && (int) $t->created_at->year === $selectedYear && (int) $t->created_at->month === $month)->count();

            $revenue = (int) $transactionsInScope
                ->filter(function ($tx) use ($selectedYear, $month): bool {
                    $dt = $tx->verified_at ?? $tx->created_at;

                    return $dt && (int) $dt->year === $selectedYear && (int) $dt->month === $month;
                })
                ->sum(fn ($tx): int => max(((int) $tx->amount) - ((int) $tx->refunded_amount), 0));

            $monthComplaints = $complaintsInScope->filter(fn ($c): bool => $c->created_at && (int) $c->created_at->year === $selectedYear && (int) $c->created_at->month === $month);

            $monthlyReport[] = [
                'month' => $month,
                'label' => self::BENGALI_MONTHS[$month],
                'institutions_added' => $instAdded,
                'students_added' => $studAdded,
                'teachers_added' => $teachAdded,
                'verified_revenue' => $revenue,
                'complaints_received' => $monthComplaints->count(),
                'complaints_resolved' => $monthComplaints->whereIn('status', ['resolved', 'closed'])->count(),
            ];
        }

        $selectedMonthSummary = $monthlyReport[$selectedMonth - 1];

        // Annual report (chronological years)
        $annualYears = collect($availableYears)->sort()->values()->all();
        $annualReport = [];
        foreach ($annualYears as $yr) {
            $instAdded = $institutions->filter(fn (Institution $i): bool => $i->created_at && (int) $i->created_at->year === $yr)->count();
            $cumulativeInst = $institutions->filter(fn (Institution $i): bool => $i->created_at && (int) $i->created_at->year <= $yr)->count();
            $studAdded = $studentsInScope->filter(fn ($s): bool => $s->created_at && (int) $s->created_at->year === $yr)->count();
            $teachAdded = $teachersInScope->filter(fn ($t): bool => $t->created_at && (int) $t->created_at->year === $yr)->count();

            $revenue = (int) $transactionsInScope
                ->filter(function ($tx) use ($yr): bool {
                    $dt = $tx->verified_at ?? $tx->created_at;

                    return $dt && (int) $dt->year === $yr;
                })
                ->sum(fn ($tx): int => max(((int) $tx->amount) - ((int) $tx->refunded_amount), 0));

            $annualReport[] = [
                'year' => $yr,
                'institutions_added' => $instAdded,
                'cumulative_institutions' => $cumulativeInst,
                'students_added' => $studAdded,
                'teachers_added' => $teachAdded,
                'verified_revenue' => $revenue,
            ];
        }

        return [
            'generated_at' => now(),
            'filters' => [
                'year' => $selectedYear,
                'month' => $selectedMonth,
                'month_label' => self::BENGALI_MONTHS[$selectedMonth],
                'division' => $divisionFilter,
                'ownership_type' => $ownershipFilter,
                'type' => $typeFilter,
            ],
            'available_years' => $availableYears,
            'summary' => $summary,
            'division_breakdown' => $divisionBreakdown,
            'district_breakdown' => $districtBreakdown,
            'ownership_by_type' => $ownershipByType,
            'monthly_report' => $monthlyReport,
            'selected_month_summary' => $selectedMonthSummary,
            'annual_report' => array_reverse($annualReport),
            'institutions' => $institutions,
        ];
    }

    /**
     * Build a native UTF-8 Excel SpreadsheetML (.xls) workbook containing all report sheets.
     *
     * @param  array<string, mixed>  $report
     */
    public function buildExcelXml(array $report): string
    {
        $summary = $report['summary'];
        $filters = $report['filters'];

        $overviewRows = [
            ['ই-শিক্ষা বাংলাদেশ — ন্যাশনাল স্ট্যাটিস্টিকস ও রিপোর্ট', ''],
            ['তৈরির তারিখ ও সময়', $report['generated_at']->format('Y-m-d H:i:s')],
            ['নির্বাচিত বছর', (string) $filters['year']],
            ['নির্বাচিত মাস', $filters['month_label'].' '.$filters['year']],
            ['বিভাগ ফিল্টার', $filters['division'] ?? 'সকল বিভাগ'],
            ['মালিকানা ফিল্টার', $filters['ownership_type'] === 'government' ? 'সরকারি' : ($filters['ownership_type'] === 'private' ? 'বেসরকারি' : 'সরকারি ও বেসরকারি (সব)')],
            ['', ''],
            ['সূচক (Metric)', 'সংখ্যা / মান'],
            ['মোট প্রতিষ্ঠানের সংখ্যা', (string) $summary['total_institutions']],
            ['সক্রিয় প্রতিষ্ঠান', (string) $summary['active_institutions']],
            ['অপেক্ষমান (Pending) প্রতিষ্ঠান', (string) $summary['pending_institutions']],
            ['স্থগিত (Suspended) প্রতিষ্ঠান', (string) $summary['suspended_institutions']],
            ['মোট শিক্ষার্থীর সংখ্যা', (string) $summary['total_students']],
            ['মোট শিক্ষকের সংখ্যা', (string) $summary['total_teachers']],
            ['মোট অভিভাবকের সংখ্যা', (string) $summary['total_guardians']],
            ['সরকারি প্রতিষ্ঠানের সংখ্যা', $summary['government']['institutions'].' ('.$summary['government']['share_percent'].'%)'],
            ['বেসরকারি প্রতিষ্ঠানের সংখ্যা', $summary['private']['institutions'].' ('.$summary['private']['share_percent'].'%)'],
        ];

        $divisionRows = [
            ['বিভাগ', 'মোট প্রতিষ্ঠান', 'সরকারি', 'বেসরকারি', 'সক্রিয়', 'শিক্ষার্থী', 'শিক্ষক', 'অংশ (%)'],
        ];
        foreach ($report['division_breakdown'] as $row) {
            $divisionRows[] = [
                $row['label'].' ('.$row['division'].')',
                (string) $row['total'],
                (string) $row['government'],
                (string) $row['private'],
                (string) $row['active'],
                (string) $row['students'],
                (string) $row['teachers'],
                $row['share_percent'].'%',
            ];
        }

        $districtRows = [
            ['জেলা', 'বিভাগ', 'মোট প্রতিষ্ঠান', 'সরকারি', 'বেসরকারি', 'সক্রিয়', 'শিক্ষার্থী', 'শিক্ষক', 'অংশ (%)'],
        ];
        foreach ($report['district_breakdown'] as $row) {
            $districtRows[] = [
                $row['district'],
                $row['division_label'],
                (string) $row['total'],
                (string) $row['government'],
                (string) $row['private'],
                (string) $row['active'],
                (string) $row['students'],
                (string) $row['teachers'],
                $row['share_percent'].'%',
            ];
        }

        $monthlyRows = [
            ['মাস ('.$filters['year'].')', 'নতুন প্রতিষ্ঠান', 'নতুন শিক্ষার্থী', 'নতুন শিক্ষক', 'যাচাইকৃত আয় (৳)', 'গৃহীত অভিযোগ', 'সমাধানকৃত অভিযোগ'],
        ];
        foreach ($report['monthly_report'] as $row) {
            $monthlyRows[] = [
                $row['label'],
                (string) $row['institutions_added'],
                (string) $row['students_added'],
                (string) $row['teachers_added'],
                (string) $row['verified_revenue'],
                (string) $row['complaints_received'],
                (string) $row['complaints_resolved'],
            ];
        }

        $annualRows = [
            ['বছর', 'নতুন প্রতিষ্ঠান', 'ক্রমপুঞ্জিত মোট প্রতিষ্ঠান', 'নতুন শিক্ষার্থী', 'নতুন শিক্ষক', 'বার্ষিক যাচাইকৃত আয় (৳)'],
        ];
        foreach ($report['annual_report'] as $row) {
            $annualRows[] = [
                (string) $row['year'],
                (string) $row['institutions_added'],
                (string) $row['cumulative_institutions'],
                (string) $row['students_added'],
                (string) $row['teachers_added'],
                (string) $row['verified_revenue'],
            ];
        }

        $institutionRows = [
            ['প্রতিষ্ঠানের নাম', 'কোড', 'EIIN', 'ধরন', 'সরকারি/বেসরকারি', 'বিভাগ', 'জেলা', 'স্ট্যাটাস', 'শিক্ষার্থী', 'শিক্ষক'],
        ];
        foreach ($report['institutions'] as $inst) {
            $institutionRows[] = [
                (string) $inst->name,
                (string) $inst->code,
                (string) ($inst->eiin ?? ''),
                (string) $inst->type,
                $inst->ownershipLabel(),
                (string) $inst->division,
                (string) $inst->district,
                (string) $inst->status,
                (string) ($inst->students_count ?? 0),
                (string) ($inst->teachers_count ?? 0),
            ];
        }

        $sheets = [
            'National Overview' => $overviewRows,
            'Division Breakdown' => $divisionRows,
            'District Breakdown' => $districtRows,
            'Monthly Report' => $monthlyRows,
            'Annual Report' => $annualRows,
            'Institutions List' => $institutionRows,
        ];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>'."\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'."\n";
        $xml .= ' xmlns:o="urn:schemas-microsoft-com:office:office"'."\n";
        $xml .= ' xmlns:x="urn:schemas-microsoft-com:office:excel"'."\n";
        $xml .= ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'."\n";
        $xml .= ' <Styles>'."\n";
        $xml .= '  <Style ss:ID="Header"><Font ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#047857" ss:Pattern="Solid"/></Style>'."\n";
        $xml .= '  <Style ss:ID="Default"><Font ss:Size="11"/></Style>'."\n";
        $xml .= ' </Styles>'."\n";

        foreach ($sheets as $sheetName => $rows) {
            $safeName = htmlspecialchars(substr($sheetName, 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= " <Worksheet ss:Name=\"{$safeName}\">\n  <Table>\n";
            foreach ($rows as $rowIndex => $row) {
                $styleAttr = $rowIndex === 0 ? ' ss:StyleID="Header"' : '';
                $xml .= "   <Row{$styleAttr}>\n";
                foreach ($row as $cell) {
                    $cellValue = (string) $cell;
                    $isNumeric = is_numeric($cellValue) && ! str_starts_with($cellValue, '0');
                    $type = $isNumeric ? 'Number' : 'String';
                    $escaped = htmlspecialchars($cellValue, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xml .= "    <Cell><Data ss:Type=\"{$type}\">{$escaped}</Data></Cell>\n";
                }
                $xml .= "   </Row>\n";
            }
            $xml .= "  </Table>\n </Worksheet>\n";
        }

        $xml .= '</Workbook>'."\n";

        return $xml;
    }
}
