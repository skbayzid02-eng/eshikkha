<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\ClassAttendance;
use App\Models\ClassReport;
use App\Models\Homework;
use App\Models\Institution;
use App\Models\SchoolCalendarEvent;
use App\Models\Student;
use App\Models\Teacher;
use Carbon\Carbon;

class TeacherAcademicInsightsService
{
    /**
     * @var array<int, array{bn: string, en: string, short_bn: string}>
     */
    public const MONTHS = [
        1 => ['bn' => 'জানুয়ারি', 'en' => 'January', 'short_bn' => 'জানু'],
        2 => ['bn' => 'ফেব্রুয়ারি', 'en' => 'February', 'short_bn' => 'ফেব্রু'],
        3 => ['bn' => 'মার্চ', 'en' => 'March', 'short_bn' => 'মার্চ'],
        4 => ['bn' => 'এপ্রিল', 'en' => 'April', 'short_bn' => 'এপ্রিল'],
        5 => ['bn' => 'মে', 'en' => 'May', 'short_bn' => 'মে'],
        6 => ['bn' => 'জুন', 'en' => 'June', 'short_bn' => 'জুন'],
        7 => ['bn' => 'জুলাই', 'en' => 'July', 'short_bn' => 'জুলাই'],
        8 => ['bn' => 'আগস্ট', 'en' => 'August', 'short_bn' => 'আগস্ট'],
        9 => ['bn' => 'সেপ্টেম্বর', 'en' => 'September', 'short_bn' => 'সেপ্টে'],
        10 => ['bn' => 'অক্টোবর', 'en' => 'October', 'short_bn' => 'অক্টো'],
        11 => ['bn' => 'নভেম্বর', 'en' => 'November', 'short_bn' => 'নভে'],
        12 => ['bn' => 'ডিসেম্বর', 'en' => 'December', 'short_bn' => 'ডিসে'],
    ];

    /**
     * Build 12-month (Jan-Dec) attendance analytics where `late` counts ONCE as present.
     *
     * @return array<string, mixed>
     */
    public function buildYearlyAttendanceReport(
        int $institutionId,
        int $year,
        ?int $classId = null,
        ?int $sectionId = null,
        ?int $studentId = null,
        ?int $month = null,
    ): array {
        $startOfYear = Carbon::create($year, 1, 1)->startOfDay()->toDateString();
        $endOfYear = Carbon::create($year, 12, 31)->endOfDay()->toDateString();

        // Institution calendar holidays & weekly off-days (ISO weekday: 1=Mon..7=Sun)
        $institution = Institution::find($institutionId);
        $settings = is_array($institution?->id_card_settings) ? $institution->id_card_settings : [];
        $weeklyHolidaysCarbon = is_array($settings['weekly_holidays'] ?? null)
            ? array_map('intval', $settings['weekly_holidays'])
            : [Carbon::FRIDAY];
        $weeklyHolidaysIso = array_values(array_unique(array_map(
            static fn (int $d): int => $d === 0 ? 7 : $d,
            $weeklyHolidaysCarbon
        )));

        $calendarEvents = SchoolCalendarEvent::where('institution_id', $institutionId)
            ->where(function ($q): void {
                $q->where('is_school_closed', true)
                    ->orWhereIn('event_type', [
                        SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY,
                        SchoolCalendarEvent::TYPE_INSTITUTION_HOLIDAY,
                    ]);
            })
            ->whereDate('start_date', '<=', $endOfYear)
            ->where(function ($q) use ($startOfYear): void {
                $q->whereNull('end_date')->whereDate('start_date', '>=', $startOfYear)
                    ->orWhereDate('end_date', '>=', $startOfYear);
            })
            ->get();

        $holidaysMap = [];
        $yearStartCarbon = Carbon::create($year, 1, 1);
        $yearEndCarbon = Carbon::create($year, 12, 31);
        foreach ($calendarEvents as $ev) {
            $cursor = $ev->start_date->copy()->max($yearStartCarbon);
            $evEnd = ($ev->end_date ?? $ev->start_date)->copy()->min($yearEndCarbon);
            while ($cursor->lte($evEnd)) {
                $holidaysMap[$cursor->toDateString()] = $ev->title;
                $cursor->addDay();
            }
        }

        $dailyTotals = [];

        $students = Student::where('institution_id', $institutionId)
            ->with(['academicClass:id,name', 'section:id,name'])
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->when($studentId, fn ($q) => $q->where('id', $studentId))
            ->orderBy('roll_number')
            ->get();

        $studentIds = $students->pluck('id');

        // Map: student_id -> date (Y-m-d) -> final collapsed status ('present'|'late'|'absent'|'excused')
        $dailyStatusByStudent = [];

        if ($studentIds->isNotEmpty()) {
            $classRows = ClassAttendance::where('institution_id', $institutionId)
                ->whereIn('student_id', $studentIds)
                ->whereBetween('date', [$startOfYear, $endOfYear])
                ->get(['student_id', 'date', 'status']);

            foreach ($classRows as $row) {
                $dateKey = $row->date instanceof Carbon
                    ? $row->date->toDateString()
                    : substr((string) $row->date, 0, 10);
                $dailyStatusByStudent[$row->student_id][$dateKey] = $this->mergeDayStatus(
                    $dailyStatusByStudent[$row->student_id][$dateKey] ?? null,
                    (string) $row->status,
                );
            }

            $dailyRows = Attendance::where('institution_id', $institutionId)
                ->whereIn('student_id', $studentIds)
                ->whereBetween('date', [$startOfYear, $endOfYear])
                ->get(['student_id', 'date', 'status']);

            foreach ($dailyRows as $row) {
                $dateKey = $row->date instanceof Carbon
                    ? $row->date->toDateString()
                    : substr((string) $row->date, 0, 10);
                if (! isset($dailyStatusByStudent[$row->student_id][$dateKey])) {
                    $dailyStatusByStudent[$row->student_id][$dateKey] = $this->normalizeStatus((string) $row->status);
                }
            }
        }

        // Aggregate 12 months overall
        $overallMonths = [];
        for ($m = 1; $m <= 12; $m++) {
            $overallMonths[$m] = [
                'month' => $m,
                'month_name_bn' => self::MONTHS[$m]['bn'],
                'month_name_en' => self::MONTHS[$m]['en'],
                'short_name_bn' => self::MONTHS[$m]['short_bn'],
                'present_days' => 0,
                'on_time_days' => 0,
                'late_days' => 0,
                'absent_days' => 0,
                'excused_days' => 0,
                'total_days' => 0,
                'percentage' => 0.0,
            ];
        }

        $studentsSummary = [];

        foreach ($students as $student) {
            $studentDays = $dailyStatusByStudent[$student->id] ?? [];
            ksort($studentDays);

            $studentMonths = [];
            for ($m = 1; $m <= 12; $m++) {
                $studentMonths[$m] = [
                    'month' => $m,
                    'month_name_bn' => self::MONTHS[$m]['bn'],
                    'month_name_en' => self::MONTHS[$m]['en'],
                    'short_name_bn' => self::MONTHS[$m]['short_bn'],
                    'present_days' => 0,
                    'on_time_days' => 0,
                    'late_days' => 0,
                    'absent_days' => 0,
                    'excused_days' => 0,
                    'total_days' => 0,
                    'percentage' => 0.0,
                ];
            }

            $totalPresent = 0;
            $totalOnTime = 0;
            $totalLate = 0;
            $totalAbsent = 0;
            $totalExcused = 0;
            $totalDays = 0;
            $dailyRecords = [];

            foreach ($studentDays as $dateStr => $status) {
                $m = (int) substr($dateStr, 5, 2);
                if ($m < 1 || $m > 12) {
                    continue;
                }

                $studentMonths[$m]['total_days']++;
                $overallMonths[$m]['total_days']++;
                $totalDays++;

                if ($status === 'late') {
                    // Late counts ONCE as present AND tracked separately as late
                    $studentMonths[$m]['present_days']++;
                    $studentMonths[$m]['late_days']++;
                    $overallMonths[$m]['present_days']++;
                    $overallMonths[$m]['late_days']++;
                    $totalPresent++;
                    $totalLate++;
                } elseif ($status === 'present') {
                    $studentMonths[$m]['present_days']++;
                    $studentMonths[$m]['on_time_days']++;
                    $overallMonths[$m]['present_days']++;
                    $overallMonths[$m]['on_time_days']++;
                    $totalPresent++;
                    $totalOnTime++;
                } elseif ($status === 'excused') {
                    $studentMonths[$m]['excused_days']++;
                    $overallMonths[$m]['excused_days']++;
                    $totalExcused++;
                } else {
                    $studentMonths[$m]['absent_days']++;
                    $overallMonths[$m]['absent_days']++;
                    $totalAbsent++;
                }

                if (! isset($dailyTotals[$dateStr])) {
                    $dailyTotals[$dateStr] = [
                        'date' => $dateStr,
                        'present' => 0,
                        'late' => 0,
                        'absent' => 0,
                        'excused' => 0,
                        'total' => 0,
                        'percentage' => 0.0,
                    ];
                }
                $dailyTotals[$dateStr]['total']++;
                if ($status === 'late') {
                    $dailyTotals[$dateStr]['present']++;
                    $dailyTotals[$dateStr]['late']++;
                } elseif ($status === 'present') {
                    $dailyTotals[$dateStr]['present']++;
                } elseif ($status === 'excused') {
                    $dailyTotals[$dateStr]['excused']++;
                } else {
                    $dailyTotals[$dateStr]['absent']++;
                }

                if (($studentId !== null || $month !== null) && ($month === null || $month === $m)) {
                    $dailyRecords[] = [
                        'date' => $dateStr,
                        'month' => $m,
                        'status' => $status,
                        'is_present' => in_array($status, ['present', 'late'], true),
                        'is_late' => $status === 'late',
                    ];
                }
            }

            for ($m = 1; $m <= 12; $m++) {
                $t = $studentMonths[$m]['total_days'];
                $studentMonths[$m]['percentage'] = $t > 0
                    ? round(($studentMonths[$m]['present_days'] / $t) * 100, 1)
                    : 0.0;
            }

            $selectedMonthStats = $month !== null && isset($studentMonths[$month])
                ? $studentMonths[$month]
                : null;

            $studentsSummary[] = [
                'student_id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
                'admission_number' => $student->admission_number,
                'class_name' => $student->academicClass?->name,
                'section_name' => $student->section?->name,
                'present_days' => $selectedMonthStats ? $selectedMonthStats['present_days'] : $totalPresent,
                'on_time_days' => $selectedMonthStats ? $selectedMonthStats['on_time_days'] : $totalOnTime,
                'late_days' => $selectedMonthStats ? $selectedMonthStats['late_days'] : $totalLate,
                'absent_days' => $selectedMonthStats ? $selectedMonthStats['absent_days'] : $totalAbsent,
                'excused_days' => $selectedMonthStats ? $selectedMonthStats['excused_days'] : $totalExcused,
                'total_days' => $selectedMonthStats ? $selectedMonthStats['total_days'] : $totalDays,
                'percentage' => $selectedMonthStats
                    ? $selectedMonthStats['percentage']
                    : ($totalDays > 0 ? round(($totalPresent / $totalDays) * 100, 1) : 0.0),
                'months' => array_values($studentMonths),
                'daily_records' => $dailyRecords,
            ];
        }

        $yearPresent = 0;
        $yearOnTime = 0;
        $yearLate = 0;
        $yearAbsent = 0;
        $yearExcused = 0;
        $yearTotal = 0;

        for ($m = 1; $m <= 12; $m++) {
            $t = $overallMonths[$m]['total_days'];
            $overallMonths[$m]['percentage'] = $t > 0
                ? round(($overallMonths[$m]['present_days'] / $t) * 100, 1)
                : 0.0;
            $yearPresent += $overallMonths[$m]['present_days'];
            $yearOnTime += $overallMonths[$m]['on_time_days'];
            $yearLate += $overallMonths[$m]['late_days'];
            $yearAbsent += $overallMonths[$m]['absent_days'];
            $yearExcused += $overallMonths[$m]['excused_days'];
            $yearTotal += $t;
        }

        foreach ($dailyTotals as &$dtRow) {
            $dtRow['percentage'] = $dtRow['total'] > 0
                ? round(($dtRow['present'] / $dtRow['total']) * 100, 1)
                : 0.0;
        }
        unset($dtRow);

        return [
            'year' => $year,
            'selected_month' => $month,
            'weekly_holidays' => $weeklyHolidaysIso,
            'holidays' => $holidaysMap,
            'daily_totals' => $dailyTotals,
            'yearly_summary' => [
                'present_days' => $yearPresent,
                'on_time_days' => $yearOnTime,
                'late_days' => $yearLate,
                'absent_days' => $yearAbsent,
                'excused_days' => $yearExcused,
                'total_days' => $yearTotal,
                'percentage' => $yearTotal > 0 ? round(($yearPresent / $yearTotal) * 100, 1) : 0.0,
            ],
            'months' => array_values($overallMonths),
            'students_summary' => $studentsSummary,
        ];
    }

    /**
     * Build data-driven AI Academic Insights & Planning Recommendations for the teacher.
     *
     * @return array<string, mixed>
     */
    public function buildAiInsights(int $institutionId, ?Teacher $teacher, int $year): array
    {
        $yearly = $this->buildYearlyAttendanceReport($institutionId, $year);
        $students = $yearly['students_summary'];

        $totalTrackedDays = 0;
        $totalPresentDays = 0;
        $totalLateDays = 0;
        $atRiskStudents = [];

        foreach ($students as $st) {
            $totalTrackedDays += (int) $st['total_days'];
            $totalPresentDays += (int) $st['present_days'];
            $totalLateDays += (int) $st['late_days'];

            if ($st['total_days'] > 0 && ($st['percentage'] < 75.0 || $st['late_days'] >= 3)) {
                $reason = $st['percentage'] < 75.0
                    ? "উপস্থিতি কম ({$st['percentage']}%)"
                    : "নিয়মিত দেরিতে উপস্থিত ({$st['late_days']} দিন)";
                $atRiskStudents[] = [
                    'student_id' => $st['student_id'],
                    'name' => $st['name'],
                    'roll_number' => $st['roll_number'],
                    'class_name' => $st['class_name'],
                    'present_days' => $st['present_days'],
                    'late_days' => $st['late_days'],
                    'absent_days' => $st['absent_days'],
                    'percentage' => $st['percentage'],
                    'risk_reason' => $reason,
                ];
            }
        }

        $attendanceRate = $totalTrackedDays > 0
            ? round(($totalPresentDays / $totalTrackedDays) * 100, 1)
            : 100.0;
        $lateRate = $totalPresentDays > 0
            ? round(($totalLateDays / $totalPresentDays) * 100, 1)
            : 0.0;

        $today = Carbon::today()->toDateString();
        $yearStart = Carbon::create($year, 1, 1)->toDateString();
        $yearEnd = Carbon::create($year, 12, 31)->toDateString();

        $reportsQuery = ClassReport::where('institution_id', $institutionId)
            ->whereBetween('date', [$yearStart, $yearEnd]);

        $completedReports = (clone $reportsQuery)
            ->where('class_conducted', true)
            ->where('plan_type', '!=', 'planned')
            ->count();
        $cancelledReports = (clone $reportsQuery)
            ->where('class_conducted', false)
            ->count();
        $plannedFutureReports = (clone $reportsQuery)
            ->where(function ($q) use ($today) {
                $q->where('plan_type', 'planned')
                    ->orWhereDate('date', '>', $today);
            })
            ->count();

        $homeworksQuery = Homework::where('institution_id', $institutionId)
            ->where(function ($q) use ($yearStart, $yearEnd) {
                $q->whereBetween('due_date', [$yearStart, $yearEnd])
                    ->orWhereBetween('assigned_date', [$yearStart, $yearEnd]);
            });

        $pastHomeworks = (clone $homeworksQuery)->whereDate('due_date', '<', $today)->count();
        $upcomingHomeworks = (clone $homeworksQuery)->whereDate('due_date', '>=', $today)->count();

        // Compute AI Academic Health Score (0-100)
        $healthScore = 85.0;
        if ($totalTrackedDays > 0) {
            $healthScore = ($attendanceRate * 0.65) + ((100.0 - min($lateRate, 40.0)) * 0.15) + 20.0;
        }
        if ($cancelledReports > $completedReports && $cancelledReports > 0) {
            $healthScore -= 8.0;
        }
        if ($plannedFutureReports > 0) {
            $healthScore += 4.0;
        }
        $healthScore = round(max(0.0, min(100.0, $healthScore)), 1);

        $recommendations = [];

        if ($totalTrackedDays === 0) {
            $recommendations[] = [
                'type' => 'info',
                'title' => 'হাজিরা ডেটা সংগ্রহ শুরু করুন',
                'detail' => "{$year} সালের ক্লাস হাজিরা গ্রহণ শুরু করলে AI মডেল ১২ মাসের উপস্থিতি প্রবণতা ও ঝুঁকিপূর্ণ শিক্ষার্থী শনাক্ত করতে পারবে।",
            ];
        } else {
            if ($attendanceRate >= 85.0) {
                $recommendations[] = [
                    'type' => 'positive',
                    'title' => "চমৎকার উপস্থিতির হার ({$attendanceRate}%)",
                    'detail' => "মোট {$totalTrackedDays} শিক্ষার্থী-দিনের মধ্যে {$totalPresentDays} দিন উপস্থিতি রেকর্ড হয়েছে (দেরিতে উপস্থিত {$totalLateDays} দিনসহ)।",
                ];
            } else {
                $recommendations[] = [
                    'type' => 'warning',
                    'title' => "উপস্থিতির হার উন্নতির সুযোগ রয়েছে ({$attendanceRate}%)",
                    'detail' => 'অনিয়মিত শিক্ষার্থীদের অভিভাবকদের সাথে যোগাযোগ এবং গেট হাজিরা নোটিফিকেশন নিয়মিত ব্যবহার করার পরামর্শ দেওয়া হচ্ছে।',
                ];
            }

            if ($lateRate >= 15.0) {
                $recommendations[] = [
                    'type' => 'warning',
                    'title' => "দেরিতে উপস্থিতির প্রবণতা বেশি ({$lateRate}%)",
                    'detail' => 'প্রথম পিরিয়ডে সময়মতো উপস্থিতি নিশ্চিত করতে শ্রেণিকক্ষে ও অভিভাবক বার্তায় সতর্কতা পাঠানো যেতে পারে।',
                ];
            }
        }

        if ($plannedFutureReports === 0) {
            $recommendations[] = [
                'type' => 'plan',
                'title' => 'আগামী সপ্তাহের পাঠ পরিকল্পনা যুক্ত করুন',
                'detail' => 'ক্লাস রিপোর্ট ট্যাবে ভবিষ্যৎ তারিখ দিয়ে আগামী ক্লাসের বিষয়বস্তু ও হোমওয়ার্ক আগে থেকেই পরিকল্পনা করে রাখলে শিক্ষার্থীরা স্টুডেন্ট অ্যাপে প্রস্তুতি নিতে পারবে।',
            ];
        } else {
            $recommendations[] = [
                'type' => 'positive',
                'title' => "আগামী {$plannedFutureReports}টি ক্লাস পরিকল্পনা প্রস্তুত",
                'detail' => "চলমান ও আসন্ন {$upcomingHomeworks}টি হোমওয়ার্ক স্টুডেন্ট অ্যাপের সাথে সিঙ্ক করা আছে।",
            ];
        }

        if ($cancelledReports > 0) {
            $recommendations[] = [
                'type' => 'plan',
                'title' => "বাতিলকৃত {$cancelledReports}টি ক্লাসের মেকআপ পরিকল্পনা",
                'detail' => 'বছরের সিলেবাস ঠিক রাখতে বাতিল হওয়া পাঠগুলো আগামী সপ্তাহের ভবিষ্যৎ পরিকল্পনায় যুক্ত করুন।',
            ];
        }

        return [
            'year' => $year,
            'teacher_name' => $teacher?->name,
            'health_score' => $healthScore,
            'attendance_rate' => $attendanceRate,
            'late_rate' => $lateRate,
            'total_present_days' => $totalPresentDays,
            'total_late_days' => $totalLateDays,
            'completed_reports_count' => $completedReports,
            'cancelled_reports_count' => $cancelledReports,
            'planned_reports_count' => $plannedFutureReports,
            'past_homeworks_count' => $pastHomeworks,
            'upcoming_homeworks_count' => $upcomingHomeworks,
            'at_risk_students' => array_slice($atRiskStudents, 0, 10),
            'recommendations' => $recommendations,
        ];
    }

    protected function normalizeStatus(string $status): string
    {
        return match ($status) {
            'late' => 'late',
            'present' => 'present',
            'excused', 'left_early' => 'excused',
            default => 'absent',
        };
    }

    /**
     * Merge multiple attendance statuses for the same student on the same day.
     * Priority: late > present > excused > absent (so present+late counts ONCE as late/present).
     */
    protected function mergeDayStatus(?string $existing, string $incoming): string
    {
        $normalized = $this->normalizeStatus($incoming);
        if ($existing === null) {
            return $normalized;
        }

        $priority = [
            'absent' => 1,
            'excused' => 2,
            'present' => 3,
            'late' => 4,
        ];

        return ($priority[$normalized] ?? 0) >= ($priority[$existing] ?? 0)
            ? $normalized
            : $existing;
    }
}
