<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\ExamResult;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\Teacher;
use App\Models\TeacherPayroll;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstitutionReportController extends Controller
{
    /**
     * @var array<string, string>
     */
    protected const REPORT_TABS = [
        'student_attendance' => 'শিক্ষার্থীদের উপস্থিতির রিপোর্ট',
        'teacher_attendance' => 'শিক্ষকদের উপস্থিতির রিপোর্ট',
        'exam_results' => 'পরীক্ষার ফলাফলের রিপোর্ট',
        'fee_collection' => 'ফি আদায়ের রিপোর্ট',
        'salary_payroll' => 'বেতন রিপোর্ট (Payroll)',
    ];

    protected function getActiveInstitution(): Institution
    {
        $user = Auth::user();

        if ($user && $user->role !== 'super_admin') {
            $institution = $user->institution_id ? Institution::find($user->institution_id) : null;
            if (! $institution) {
                abort(403, 'আপনার অ্যাকাউন্টের সাথে কোনো বৈধ শিক্ষা প্রতিষ্ঠান যুক্ত নেই।');
            }
            session(['active_institution_id' => $institution->id]);

            return $institution;
        }

        $sessionInstitutionId = session('active_institution_id');
        if ($sessionInstitutionId) {
            $institution = Institution::find($sessionInstitutionId);
            if ($institution) {
                return $institution;
            }
        }

        $default = Institution::where('status', 'active')->first() ?? Institution::firstOrFail();
        session(['active_institution_id' => $default->id]);

        return $default;
    }

    protected function getActiveAcademicYear(?Institution $institution = null): ?AcademicYear
    {
        $institution = $institution ?: $this->getActiveInstitution();

        $sessionYearId = session('active_academic_year_id');
        if ($sessionYearId) {
            $year = $institution->academicYears()->find($sessionYearId);
            if ($year) {
                return $year;
            }
        }

        $activeYear = $institution->academicYears()->where('is_active', true)->first()
            ?? $institution->academicYears()->latest('id')->first();

        if ($activeYear) {
            session(['active_academic_year_id' => $activeYear->id]);
        }

        return $activeYear;
    }

    /**
     * Build report data & summary metrics for all 5 report types.
     *
     * @return array<string, mixed>
     */
    protected function compileReportData(Institution $institution, Request $request): array
    {
        $activeTab = (string) $request->query('tab', 'student_attendance');
        if (! array_key_exists($activeTab, self::REPORT_TABS)) {
            $activeTab = 'student_attendance';
        }

        $dateFrom = (string) ($request->query('date_from') ?: now()->startOfMonth()->toDateString());
        $dateTo = (string) ($request->query('date_to') ?: now()->toDateString());
        $classId = $request->query('class_id');
        $examId = $request->query('exam_id');
        $feeStatus = $request->query('fee_status');
        $payrollMonth = (string) ($request->query('payroll_month') ?: now()->format('Y-m'));

        // 1. Student Attendance Report
        $students = $institution->students()
            ->with(['academicClass', 'section'])
            ->where('status', 'active')
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->get();

        $studentAttendances = Attendance::where('institution_id', $institution->id)
            ->whereNotNull('student_id')
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->get()
            ->groupBy('student_id');

        $studentAttendanceRows = $students->map(function (Student $student) use ($studentAttendances): array {
            $records = $studentAttendances->get($student->id, collect());
            $total = $records->count();
            $present = $records->where('status', 'present')->count();
            $absent = $records->where('status', 'absent')->count();
            $late = $records->where('status', 'late')->count();
            $leave = $records->where('status', 'leave')->count();
            $rate = $total > 0 ? round((($present + $late) / $total) * 100, 1) : 0.0;

            return [
                'student' => $student,
                'total' => $total,
                'present' => $present,
                'absent' => $absent,
                'late' => $late,
                'leave' => $leave,
                'rate' => $rate,
            ];
        });

        // 2. Teacher Attendance Report
        $teachers = $institution->teachers()->orderBy('name')->get();
        $teacherAttendances = Attendance::where('institution_id', $institution->id)
            ->whereNotNull('teacher_id')
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->get()
            ->groupBy('teacher_id');

        $teacherAttendanceRows = $teachers->map(function (Teacher $teacher) use ($teacherAttendances): array {
            $records = $teacherAttendances->get($teacher->id, collect());
            $total = $records->count();
            $present = $records->where('status', 'present')->count();
            $absent = $records->where('status', 'absent')->count();
            $late = $records->where('status', 'late')->count();
            $leave = $records->where('status', 'leave')->count();
            $rate = $total > 0 ? round((($present + $late) / $total) * 100, 1) : 0.0;

            return [
                'teacher' => $teacher,
                'total' => $total,
                'present' => $present,
                'absent' => $absent,
                'late' => $late,
                'leave' => $leave,
                'rate' => $rate,
            ];
        });

        // 3. Exam Results Report (StudentExamSummary with ExamResult fallback)
        $summaries = StudentExamSummary::where('institution_id', $institution->id)
            ->with(['student.academicClass', 'exam'])
            ->when($examId, fn ($q) => $q->where('exam_id', $examId))
            ->when($classId, fn ($q) => $q->whereHas('student', fn ($sq) => $sq->where('academic_class_id', $classId)))
            ->orderByRaw('CASE WHEN class_merit_rank IS NULL THEN 1 ELSE 0 END')
            ->orderBy('class_merit_rank')
            ->orderByDesc('gpa')
            ->get();

        if ($summaries->isNotEmpty()) {
            $examResultRows = $summaries->map(fn (StudentExamSummary $s) => [
                'rank' => $s->class_merit_rank ?? '-',
                'student_name' => $s->student?->name ?? '-',
                'class_name' => $s->student?->academicClass?->name ?? '-',
                'roll_number' => $s->student?->roll_number ?? '-',
                'exam_name' => $s->exam?->name ?? '-',
                'total_marks' => (float) $s->total_marks_possible,
                'obtained_marks' => (float) $s->total_marks_obtained,
                'percentage' => (float) $s->percentage,
                'gpa' => (float) $s->gpa,
                'grade' => $s->grade ?? '-',
                'status' => $s->status ?? 'passed',
            ]);
        } else {
            $rawResults = ExamResult::where('institution_id', $institution->id)
                ->with(['student.academicClass', 'exam'])
                ->when($examId, fn ($q) => $q->where('exam_id', $examId))
                ->when($classId, fn ($q) => $q->whereHas('student', fn ($sq) => $sq->where('academic_class_id', $classId)))
                ->get()
                ->groupBy(fn (ExamResult $r) => $r->exam_id.'_'.$r->student_id);

            $examResultRows = $rawResults->map(function (Collection $group): array {
                $first = $group->first();
                $totalMarks = (float) $group->sum('total_marks');
                $obtainedMarks = (float) $group->sum('obtained_marks');
                $percentage = $totalMarks > 0 ? round(($obtainedMarks / $totalMarks) * 100, 1) : 0.0;
                $avgGpa = round((float) $group->avg('grade_point'), 2);
                $hasFail = $group->contains(fn (ExamResult $r) => strtoupper((string) $r->grade) === 'F');

                return [
                    'rank' => '-',
                    'student_name' => $first->student?->name ?? '-',
                    'class_name' => $first->student?->academicClass?->name ?? '-',
                    'roll_number' => $first->student?->roll_number ?? '-',
                    'exam_name' => $first->exam?->name ?? '-',
                    'total_marks' => $totalMarks,
                    'obtained_marks' => $obtainedMarks,
                    'percentage' => $percentage,
                    'gpa' => $hasFail ? 0.0 : $avgGpa,
                    'grade' => $hasFail ? 'F' : ($avgGpa >= 5 ? 'A+' : ($avgGpa >= 4 ? 'A' : ($avgGpa >= 3.5 ? 'A-' : ($avgGpa >= 3 ? 'B' : 'C')))),
                    'status' => $hasFail ? 'failed' : 'passed',
                ];
            })->sortByDesc('obtained_marks')->values()->map(function (array $row, int $idx): array {
                $row['rank'] = $idx + 1;

                return $row;
            });
        }

        // 4. Fee Collection Report
        $fees = Fee::where('institution_id', $institution->id)
            ->with(['student.academicClass'])
            ->when($classId, fn ($q) => $q->whereHas('student', fn ($sq) => $sq->where('academic_class_id', $classId)))
            ->when($feeStatus, fn ($q) => $q->where('status', $feeStatus))
            ->where(function ($q) use ($dateFrom, $dateTo) {
                $q->whereBetween('created_at', [$dateFrom.' 00:00:00', $dateTo.' 23:59:59'])
                    ->orWhereBetween('due_date', [$dateFrom, $dateTo])
                    ->orWhereBetween('paid_at', [$dateFrom.' 00:00:00', $dateTo.' 23:59:59']);
            })
            ->latest('id')
            ->get();

        // 5. Teacher Payroll / Salary Report
        $payrolls = TeacherPayroll::where('institution_id', $institution->id)
            ->with('teacher')
            ->when($payrollMonth !== '', fn ($q) => $q->where('payroll_month', $payrollMonth))
            ->latest('id')
            ->get();

        $totalFeeAmount = (float) $fees->sum('amount');
        $totalFeePaid = (float) $fees->sum('paid_amount');

        $summary = [
            'student_attendance_rate' => $studentAttendanceRows->where('total', '>', 0)->avg('rate') ? round((float) $studentAttendanceRows->where('total', '>', 0)->avg('rate'), 1) : 0.0,
            'teacher_attendance_rate' => $teacherAttendanceRows->where('total', '>', 0)->avg('rate') ? round((float) $teacherAttendanceRows->where('total', '>', 0)->avg('rate'), 1) : 0.0,
            'exam_total_students' => $examResultRows->count(),
            'exam_passed_count' => $examResultRows->where('status', 'passed')->count(),
            'exam_pass_rate' => $examResultRows->count() > 0 ? round(($examResultRows->where('status', 'passed')->count() / $examResultRows->count()) * 100, 1) : 0.0,
            'fee_total_amount' => $totalFeeAmount,
            'fee_total_paid' => $totalFeePaid,
            'fee_total_due' => max(0.0, $totalFeeAmount - $totalFeePaid),
            'fee_collection_rate' => $totalFeeAmount > 0 ? round(($totalFeePaid / $totalFeeAmount) * 100, 1) : 0.0,
            'payroll_net_total' => (float) $payrolls->sum('net_salary'),
            'payroll_paid_total' => (float) $payrolls->sum('paid_amount'),
            'payroll_count' => $payrolls->count(),
        ];

        return compact(
            'activeTab',
            'dateFrom',
            'dateTo',
            'classId',
            'examId',
            'feeStatus',
            'payrollMonth',
            'studentAttendanceRows',
            'teacherAttendanceRows',
            'examResultRows',
            'fees',
            'payrolls',
            'summary'
        );
    }

    /**
     * Institution Panel: Advanced Reports Hub.
     */
    public function index(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allInstitutions = Institution::orderBy('name')->get();
        $allAcademicYears = $institution->academicYears()->orderByDesc('is_active')->orderByDesc('id')->get();

        $classes = $institution->academicClasses()->orderBy('numeric_level')->orderBy('name')->get();
        $exams = $institution->exams()->latest('id')->get();
        $reportTabs = self::REPORT_TABS;

        $data = $this->compileReportData($institution, $request);

        return view('institution.reports', array_merge($data, compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'classes',
            'exams',
            'reportTabs'
        )));
    }

    /**
     * Export Active Report to Excel (UTF-8 BOM CSV for native Excel Bengali support).
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $institution = $this->getActiveInstitution();
        $data = $this->compileReportData($institution, $request);
        $tab = $data['activeTab'];
        $filename = "{$institution->code}-{$tab}-".date('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($tab, $data): void {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for Microsoft Excel Bengali compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            if ($tab === 'student_attendance') {
                fputcsv($handle, ['শিক্ষার্থীর নাম', 'শ্রেণি', 'রোল', 'মোট দিন', 'উপস্থিত', 'অনুপস্থিত', 'বিলম্ব', 'ছুটি', 'উপস্থিতির হার (%)']);
                foreach ($data['studentAttendanceRows'] as $row) {
                    fputcsv($handle, [
                        $row['student']->name,
                        $row['student']->academicClass?->name ?? '-',
                        $row['student']->roll_number,
                        $row['total'],
                        $row['present'],
                        $row['absent'],
                        $row['late'],
                        $row['leave'],
                        $row['rate'].'%',
                    ]);
                }
            } elseif ($tab === 'teacher_attendance') {
                fputcsv($handle, ['শিক্ষক / স্টাফের নাম', 'পদবি', 'আইডি', 'মোট দিন', 'উপস্থিত', 'অনুপস্থিত', 'বিলম্ব', 'ছুটি', 'উপস্থিতির হার (%)']);
                foreach ($data['teacherAttendanceRows'] as $row) {
                    fputcsv($handle, [
                        $row['teacher']->name,
                        $row['teacher']->designation ?? '-',
                        $row['teacher']->employee_id ?? '-',
                        $row['total'],
                        $row['present'],
                        $row['absent'],
                        $row['late'],
                        $row['leave'],
                        $row['rate'].'%',
                    ]);
                }
            } elseif ($tab === 'exam_results') {
                fputcsv($handle, ['মেধাক্রম', 'শিক্ষার্থীর নাম', 'শ্রেণি', 'রোল', 'পরীক্ষা', 'পূর্ণমান', 'প্রাপ্ত নম্বর', 'শতকরা (%)', 'GPA', 'গ্রেড', 'ফলাফল']);
                foreach ($data['examResultRows'] as $row) {
                    fputcsv($handle, [
                        $row['rank'],
                        $row['student_name'],
                        $row['class_name'],
                        $row['roll_number'],
                        $row['exam_name'],
                        $row['total_marks'],
                        $row['obtained_marks'],
                        $row['percentage'].'%',
                        $row['gpa'],
                        $row['grade'],
                        $row['status'],
                    ]);
                }
            } elseif ($tab === 'fee_collection') {
                fputcsv($handle, ['ইনভয়েস নং', 'শিক্ষার্থীর নাম', 'শ্রেণি', 'বিবরণ', 'মোট ফি', 'পরিশোধিত', 'বকেয়া', 'মাধ্যম', 'অবস্থা']);
                foreach ($data['fees'] as $fee) {
                    fputcsv($handle, [
                        $fee->invoice_no,
                        $fee->student?->name ?? '-',
                        $fee->student?->academicClass?->name ?? '-',
                        $fee->title,
                        (float) $fee->amount,
                        (float) $fee->paid_amount,
                        max(0.0, (float) $fee->amount - (float) $fee->paid_amount),
                        $fee->payment_method ?? '-',
                        $fee->status,
                    ]);
                }
            } else {
                fputcsv($handle, ['পে-স্লিপ নং', 'শিক্ষক / স্টাফ', 'পদবি', 'মাস', 'মোট বেতন', 'কর্তন', 'নিট বেতন', 'পরিশোধিত', 'অবস্থা']);
                foreach ($data['payrolls'] as $pay) {
                    fputcsv($handle, [
                        $pay->payslip_no ?? '-',
                        $pay->teacher?->name ?? '-',
                        $pay->teacher?->designation ?? '-',
                        $pay->month_label ?? $pay->payroll_month,
                        (float) $pay->gross_salary,
                        (float) $pay->total_deduction,
                        (float) $pay->net_salary,
                        (float) $pay->paid_amount,
                        $pay->payment_status,
                    ]);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Export Active Report as Printable / PDF Document.
     */
    public function exportPdf(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $data = $this->compileReportData($institution, $request);
        $reportTitle = self::REPORT_TABS[$data['activeTab']] ?? 'প্রতিষ্ঠান রিপোর্ট';

        return view('institution.reports_print', array_merge($data, compact(
            'institution',
            'reportTitle'
        )));
    }
}
