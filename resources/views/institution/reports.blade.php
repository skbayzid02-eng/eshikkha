@extends('layouts.institution')

@section('page_title', 'উন্নত রিপোর্ট কেন্দ্র (Advanced Reports)')

@section('content')
@php
    $exportParams = array_filter([
        'tab' => $activeTab,
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'class_id' => $classId,
        'exam_id' => $examId,
        'fee_status' => $feeStatus,
        'payroll_month' => $payrollMonth,
    ], fn ($v) => $v !== null && $v !== '');
@endphp

<div class="space-y-6">
    <!-- ============================================================== -->
    <!-- TOP HEADER & EXCEL / PDF EXPORT ACTIONS                        -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-600 to-indigo-600 text-white flex items-center justify-center text-xl shadow-md shadow-emerald-500/20 shrink-0">
                <i class="fa-solid fa-chart-pie"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">উন্নত রিপোর্ট কেন্দ্র (Advanced Reports)</h2>
                    @if(isset($activeYear) && $activeYear)
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold font-mono bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {{ $activeYear->name }} শিক্ষাবর্ষ
                    </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">শিক্ষার্থী ও শিক্ষকের উপস্থিতি, পরীক্ষার ফলাফল, ফি আদায় ও বেতন রিপোর্ট — এক ক্লিকে Excel ও PDF Export</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('institution.reports.export.excel', $exportParams) }}"
               class="px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-excel text-sm"></i>
                <span>Excel Export</span>
            </a>

            <a href="{{ route('institution.reports.export.pdf', $exportParams) }}" target="_blank"
               class="px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-pdf text-sm"></i>
                <span>PDF / প্রিন্ট Export</span>
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- 5 KPI SUMMARY CARDS                                            -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>শিক্ষার্থী উপস্থিতি</span>
                <i class="fa-solid fa-user-check text-emerald-600"></i>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-1.5">{{ $summary['student_attendance_rate'] }}%</div>
            <div class="text-[11px] text-slate-500 mt-1">মোট শিক্ষার্থী: <strong>{{ $studentAttendanceRows->count() }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>শিক্ষক উপস্থিতি</span>
                <i class="fa-solid fa-chalkboard-user text-sky-600"></i>
            </div>
            <div class="text-2xl font-black text-sky-700 mt-1.5">{{ $summary['teacher_attendance_rate'] }}%</div>
            <div class="text-[11px] text-slate-500 mt-1">মোট শিক্ষক: <strong>{{ $teacherAttendanceRows->count() }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>পরীক্ষায় পাসের হার</span>
                <i class="fa-solid fa-award text-indigo-600"></i>
            </div>
            <div class="text-2xl font-black text-indigo-700 mt-1.5">{{ $summary['exam_pass_rate'] }}%</div>
            <div class="text-[11px] text-slate-500 mt-1">উত্তীর্ণ: <strong>{{ $summary['exam_passed_count'] }} / {{ $summary['exam_total_students'] }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>ফি আদায়</span>
                <i class="fa-solid fa-bangladeshi-taka-sign text-teal-600"></i>
            </div>
            <div class="text-xl font-black text-teal-700 mt-1.5">৳{{ number_format($summary['fee_total_paid'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">আদায় হার: <strong>{{ $summary['fee_collection_rate'] }}%</strong> &bull; বকেয়া: ৳{{ number_format($summary['fee_total_due'], 0) }}</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>বেতন পরিশোধ</span>
                <i class="fa-solid fa-money-check-dollar text-amber-600"></i>
            </div>
            <div class="text-xl font-black text-amber-700 mt-1.5">৳{{ number_format($summary['payroll_paid_total'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">নিট বেতন: ৳{{ number_format($summary['payroll_net_total'], 0) }} ({{ $summary['payroll_count'] }} জন)</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- REPORT TABS                                                    -->
    <!-- ============================================================== -->
    <div class="bg-white rounded-2xl border border-slate-200 p-2 flex flex-wrap items-center gap-1.5">
        @foreach($reportTabs as $tabKey => $tabLabel)
        <a href="{{ route('institution.reports', array_merge($exportParams, ['tab' => $tabKey])) }}"
           class="px-3.5 py-2 rounded-xl text-xs font-bold transition {{ $activeTab === $tabKey ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}">
            {{ $tabLabel }}
        </a>
        @endforeach
    </div>

    <!-- ============================================================== -->
    <!-- DYNAMIC FILTER BAR                                             -->
    <!-- ============================================================== -->
    <form method="GET" action="{{ route('institution.reports') }}" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-end gap-3 text-xs">
        <input type="hidden" name="tab" value="{{ $activeTab }}">

        @if(in_array($activeTab, ['student_attendance', 'teacher_attendance', 'fee_collection'], true))
        <div>
            <label class="font-bold text-slate-600 block mb-1">শুরুর তারিখ</label>
            <input type="date" name="date_from" value="{{ $dateFrom }}" class="rounded-xl border border-slate-300 px-3 py-2">
        </div>
        <div>
            <label class="font-bold text-slate-600 block mb-1">শেষ তারিখ</label>
            <input type="date" name="date_to" value="{{ $dateTo }}" class="rounded-xl border border-slate-300 px-3 py-2">
        </div>
        @endif

        @if(in_array($activeTab, ['student_attendance', 'exam_results', 'fee_collection'], true))
        <div>
            <label class="font-bold text-slate-600 block mb-1">শ্রেণি</label>
            <select name="class_id" class="rounded-xl border border-slate-300 px-3 py-2">
                <option value="">সকল শ্রেণি</option>
                @foreach($classes as $cls)
                    <option value="{{ $cls->id }}" @selected((string)$classId === (string)$cls->id)>{{ $cls->name }}</option>
                @endforeach
            </select>
        </div>
        @endif

        @if($activeTab === 'exam_results')
        <div>
            <label class="font-bold text-slate-600 block mb-1">পরীক্ষা</label>
            <select name="exam_id" class="rounded-xl border border-slate-300 px-3 py-2">
                <option value="">সকল পরীক্ষা</option>
                @foreach($exams as $ex)
                    <option value="{{ $ex->id }}" @selected((string)$examId === (string)$ex->id)>{{ $ex->name }}</option>
                @endforeach
            </select>
        </div>
        @endif

        @if($activeTab === 'fee_collection')
        <div>
            <label class="font-bold text-slate-600 block mb-1">ফি অবস্থা</label>
            <select name="fee_status" class="rounded-xl border border-slate-300 px-3 py-2">
                <option value="">সকল অবস্থা</option>
                <option value="paid" @selected($feeStatus === 'paid')>পরিশোধিত</option>
                <option value="partial" @selected($feeStatus === 'partial')>আংশিক</option>
                <option value="unpaid" @selected($feeStatus === 'unpaid')>বকেয়া</option>
            </select>
        </div>
        @endif

        @if($activeTab === 'salary_payroll')
        <div>
            <label class="font-bold text-slate-600 block mb-1">বেতনের মাস</label>
            <input type="month" name="payroll_month" value="{{ $payrollMonth }}" class="rounded-xl border border-slate-300 px-3 py-2">
        </div>
        @endif

        <button type="submit" class="px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold">
            <i class="fa-solid fa-filter mr-1"></i>রিপোর্ট ফিল্টার
        </button>
    </form>

    <!-- ============================================================== -->
    <!-- REPORT DATA TABLE                                              -->
    <!-- ============================================================== -->
    <div class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-base font-bold text-slate-900">{{ $reportTabs[$activeTab] ?? '' }}</h3>
            <span class="text-xs text-slate-500">সময়কাল: {{ $dateFrom }} থেকে {{ $dateTo }}</span>
        </div>

        <div class="overflow-x-auto">
            @if($activeTab === 'student_attendance')
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">শিক্ষার্থী ও শ্রেণি</th>
                        <th class="px-3 py-3 font-bold text-center">মোট দিন</th>
                        <th class="px-3 py-3 font-bold text-center">উপস্থিত</th>
                        <th class="px-3 py-3 font-bold text-center">অনুপস্থিত</th>
                        <th class="px-3 py-3 font-bold text-center">বিলম্ব</th>
                        <th class="px-3 py-3 font-bold text-center">ছুটি</th>
                        <th class="px-4 py-3 font-bold">উপস্থিতির হার</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($studentAttendanceRows as $row)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $row['student']->name }}</div>
                            <div class="text-[11px] text-slate-500">{{ $row['student']->academicClass?->name ?? '-' }} (রোল: {{ $row['student']->roll_number }})</div>
                        </td>
                        <td class="px-3 py-3 text-center font-bold">{{ $row['total'] }}</td>
                        <td class="px-3 py-3 text-center font-bold text-emerald-700">{{ $row['present'] }}</td>
                        <td class="px-3 py-3 text-center font-bold text-rose-600">{{ $row['absent'] }}</td>
                        <td class="px-3 py-3 text-center font-bold text-amber-600">{{ $row['late'] }}</td>
                        <td class="px-3 py-3 text-center font-bold text-sky-600">{{ $row['leave'] }}</td>
                        <td class="px-4 py-3 min-w-[140px]">
                            <div class="font-bold text-slate-800 mb-1">{{ $row['rate'] }}%</div>
                            <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full rounded-full {{ $row['rate'] >= 75 ? 'bg-emerald-500' : 'bg-rose-500' }}" style="width: {{ min(100, $row['rate']) }}%"></div>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-slate-400">কোনো উপস্থিতির তথ্য পাওয়া যায়নি।</td></tr>
                    @endforelse
                </tbody>
            </table>

            @elseif($activeTab === 'teacher_attendance')
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">শিক্ষক ও পদবি</th>
                        <th class="px-3 py-3 font-bold text-center">মোট দিন</th>
                        <th class="px-3 py-3 font-bold text-center">উপস্থিত</th>
                        <th class="px-3 py-3 font-bold text-center">অনুপস্থিত</th>
                        <th class="px-3 py-3 font-bold text-center">বিলম্ব</th>
                        <th class="px-3 py-3 font-bold text-center">ছুটি</th>
                        <th class="px-4 py-3 font-bold">উপস্থিতির হার</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($teacherAttendanceRows as $row)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $row['teacher']->name }}</div>
                            <div class="text-[11px] text-slate-500">{{ $row['teacher']->designation ?? 'শিক্ষক' }}</div>
                        </td>
                        <td class="px-3 py-3 text-center font-bold">{{ $row['total'] }}</td>
                        <td class="px-3 py-3 text-center font-bold text-emerald-700">{{ $row['present'] }}</td>
                        <td class="px-3 py-3 text-center font-bold text-rose-600">{{ $row['absent'] }}</td>
                        <td class="px-3 py-3 text-center font-bold text-amber-600">{{ $row['late'] }}</td>
                        <td class="px-3 py-3 text-center font-bold text-sky-600">{{ $row['leave'] }}</td>
                        <td class="px-4 py-3 font-bold text-slate-800">{{ $row['rate'] }}%</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-slate-400">কোনো শিক্ষকের উপস্থিতির তথ্য পাওয়া যায়নি।</td></tr>
                    @endforelse
                </tbody>
            </table>

            @elseif($activeTab === 'exam_results')
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">মেধাক্রম</th>
                        <th class="px-4 py-3 font-bold">শিক্ষার্থী ও শ্রেণি</th>
                        <th class="px-4 py-3 font-bold">পরীক্ষা</th>
                        <th class="px-3 py-3 font-bold text-center">প্রাপ্ত / পূর্ণমান</th>
                        <th class="px-3 py-3 font-bold text-center">শতকরা</th>
                        <th class="px-3 py-3 font-bold text-center">GPA ও গ্রেড</th>
                        <th class="px-4 py-3 font-bold text-right">ফলাফল</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($examResultRows as $row)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-black text-indigo-700">#{{ $row['rank'] }}</td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $row['student_name'] }}</div>
                            <div class="text-[11px] text-slate-500">{{ $row['class_name'] }} (রোল: {{ $row['roll_number'] }})</div>
                        </td>
                        <td class="px-4 py-3">{{ $row['exam_name'] }}</td>
                        <td class="px-3 py-3 text-center font-bold">{{ $row['obtained_marks'] }} / {{ $row['total_marks'] }}</td>
                        <td class="px-3 py-3 text-center font-bold">{{ $row['percentage'] }}%</td>
                        <td class="px-3 py-3 text-center font-black text-slate-900">{{ number_format($row['gpa'], 2) }} ({{ $row['grade'] }})</td>
                        <td class="px-4 py-3 text-right">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $row['status'] === 'passed' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                                {{ $row['status'] === 'passed' ? 'উত্তীর্ণ' : 'অনুত্তীর্ণ' }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-slate-400">কোনো পরীক্ষার ফলাফল পাওয়া যায়নি।</td></tr>
                    @endforelse
                </tbody>
            </table>

            @elseif($activeTab === 'fee_collection')
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">ইনভয়েস নং</th>
                        <th class="px-4 py-3 font-bold">শিক্ষার্থী ও শ্রেণি</th>
                        <th class="px-4 py-3 font-bold">ফি বিবরণ</th>
                        <th class="px-3 py-3 font-bold text-right">মোট ফি</th>
                        <th class="px-3 py-3 font-bold text-right">পরিশোধিত</th>
                        <th class="px-3 py-3 font-bold text-right">বকেয়া</th>
                        <th class="px-4 py-3 font-bold text-right">অবস্থা</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($fees as $fee)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-mono font-bold text-slate-900">{{ $fee->invoice_no }}</td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $fee->student?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $fee->student?->academicClass?->name ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3">{{ $fee->title }}</td>
                        <td class="px-3 py-3 text-right font-bold">৳{{ number_format((float)$fee->amount, 0) }}</td>
                        <td class="px-3 py-3 text-right font-bold text-emerald-700">৳{{ number_format((float)$fee->paid_amount, 0) }}</td>
                        <td class="px-3 py-3 text-right font-bold text-rose-600">৳{{ number_format(max(0.0, (float)$fee->amount - (float)$fee->paid_amount), 0) }}</td>
                        <td class="px-4 py-3 text-right">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $fee->status === 'paid' ? 'bg-emerald-50 text-emerald-700' : ($fee->status === 'partial' ? 'bg-amber-50 text-amber-700' : 'bg-rose-50 text-rose-700') }}">
                                {{ $fee->status === 'paid' ? 'পরিশোধিত' : ($fee->status === 'partial' ? 'আংশিক' : 'বকেয়া') }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-slate-400">নির্বাচিত সময়ে কোনো ফি রেকর্ড পাওয়া যায়নি।</td></tr>
                    @endforelse
                </tbody>
            </table>

            @else
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">পে-স্লিপ নং</th>
                        <th class="px-4 py-3 font-bold">শিক্ষক ও পদবি</th>
                        <th class="px-3 py-3 font-bold">মাস</th>
                        <th class="px-3 py-3 font-bold text-right">মোট বেতন</th>
                        <th class="px-3 py-3 font-bold text-right">কর্তন</th>
                        <th class="px-3 py-3 font-bold text-right">নিট বেতন</th>
                        <th class="px-4 py-3 font-bold text-right">অবস্থা</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($payrolls as $pay)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-mono font-bold text-slate-900">{{ $pay->payslip_no ?? '-' }}</td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $pay->teacher?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $pay->teacher?->designation ?? '-' }}</div>
                        </td>
                        <td class="px-3 py-3">{{ $pay->month_label ?? $pay->payroll_month }}</td>
                        <td class="px-3 py-3 text-right font-bold">৳{{ number_format((float)$pay->gross_salary, 0) }}</td>
                        <td class="px-3 py-3 text-right text-rose-600">৳{{ number_format((float)$pay->total_deduction, 0) }}</td>
                        <td class="px-3 py-3 text-right font-black text-emerald-700">৳{{ number_format((float)$pay->net_salary, 0) }}</td>
                        <td class="px-4 py-3 text-right">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $pay->payment_status === 'paid' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                {{ $pay->payment_status === 'paid' ? 'পরিশোধিত' : 'বকেয়া' }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-slate-400">নির্বাচিত মাসে কোনো বেতন রেকর্ড পাওয়া যায়নি।</td></tr>
                    @endforelse
                </tbody>
            </table>
            @endif
        </div>
    </div>
</div>
@endsection
