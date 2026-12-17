@extends('layouts.institution')

@section('page_title', 'শিক্ষক ও স্টাফ ছুটি ব্যবস্থাপনা (Teacher & Staff Leave)')

@section('content')
@php
    $statusBadgeMap = [
        'pending' => 'bg-amber-50 text-amber-700 border-amber-200',
        'approved' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
        'cancelled' => 'bg-slate-200 text-slate-700 border-slate-300',
    ];

    $typeBadgeMap = [
        'casual' => 'bg-sky-50 text-sky-700 border-sky-200',
        'sick' => 'bg-rose-50 text-rose-700 border-rose-200',
        'earned' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        'emergency' => 'bg-amber-50 text-amber-700 border-amber-200',
        'unpaid' => 'bg-slate-100 text-slate-700 border-slate-200',
    ];
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    applyModal: false,
    cancelModal: false,

    startDate: '{{ now()->toDateString() }}',
    endDate: '{{ now()->toDateString() }}',

    cancelAction: '',
    cancelTeacherName: '',
    cancelLeaveTitle: '',

    get calculatedDays() {
        if (!this.startDate || !this.endDate) return 1;
        const s = new Date(this.startDate);
        const e = new Date(this.endDate);
        if (isNaN(s) || isNaN(e) || e < s) return 1;
        return Math.floor((e - s) / (1000 * 60 * 60 * 24)) + 1;
    },

    openCancelModal(actionUrl, teacherName, title) {
        this.cancelAction = actionUrl;
        this.cancelTeacherName = teacherName;
        this.cancelLeaveTitle = title;
        this.cancelModal = true;
    },

    matchesSearch(text) {
        const q = this.searchQuery.trim().toLowerCase();
        if (!q) return true;
        return String(text || '').toLowerCase().includes(q);
    }
}">

    @if(session('error'))
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm font-semibold flex items-center gap-2.5">
        <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm">
        <div class="font-bold mb-1"><i class="fa-solid fa-circle-exclamation mr-1"></i>দয়া করে নিচের তথ্যগুলো সঠিকভাবে পূরণ করুন:</div>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- ============================================================== -->
    <!-- TOP HEADER & QUICK ACTIONS                                     -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-amber-500 to-orange-600 text-white flex items-center justify-center text-xl shadow-md shadow-amber-500/20 shrink-0">
                <i class="fa-solid fa-calendar-xmark"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">শিক্ষক ও স্টাফ ছুটি ব্যবস্থাপনা (Leave Management)</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold font-mono bg-amber-50 text-amber-700 border border-amber-200">
                        {{ $selectedYear }} সাল
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">শিক্ষক ছুটির আবেদন, ছুটি অনুমোদন ও বাতিল, বার্ষিক ছুটির কোটা ও হিসাব, এবং স্টাফদের সম্পূর্ণ ছুটির ইতিহাস</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('institution.teacher-leaves') }}" class="inline-flex items-center">
                <input type="hidden" name="tab" :value="activeTab">
                <select name="year" onchange="this.form.submit()" class="text-xs font-bold rounded-xl border border-slate-200 px-3 py-2.5 bg-slate-50">
                    @foreach($availableYears as $yr)
                        <option value="{{ $yr }}" @selected($selectedYear === (int)$yr)>{{ $yr }} সাল</option>
                    @endforeach
                </select>
            </form>

            <button type="button" @click="applyModal = true"
                    class="px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-plus text-xs"></i>
                <span>+ নতুন ছুটির আবেদন</span>
            </button>

            <a href="{{ route('institution.teacher-leaves.print', ['mode' => 'balances', 'year' => $selectedYear]) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>ছুটির হিসাব প্রিন্ট</span>
            </a>

            <a href="{{ route('institution.teacher-leaves.print', ['mode' => 'history', 'year' => $selectedYear]) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-lines text-xs"></i>
                <span>ইতিহাস প্রিন্ট</span>
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- ON LEAVE TODAY ALERT                                           -->
    <!-- ============================================================== -->
    @if($onLeaveToday->isNotEmpty())
    <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div class="flex items-center gap-2.5 text-amber-900 text-xs">
            <i class="fa-solid fa-user-clock text-amber-600 text-base"></i>
            <div>
                <strong>আজ ছুটিতে আছেন ({{ $onLeaveToday->count() }} জন):</strong>
                @foreach($onLeaveToday as $ol)
                    <span class="inline-block bg-white border border-amber-200 px-2 py-0.5 rounded-lg font-semibold ml-1">
                        {{ $ol->teacher?->name }} ({{ $ol->leaveTypeLabel() }})
                    </span>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    <!-- ============================================================== -->
    <!-- KPI SUMMARY CARDS                                              -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>অনুমোদনের অপেক্ষায়</span>
                <i class="fa-solid fa-hourglass-half text-amber-500"></i>
            </div>
            <div class="text-2xl font-black text-amber-600 mt-1.5">{{ $stats['pending_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট অপেক্ষমাণ দিন: <strong>{{ $stats['pending_days'] }}</strong> দিন</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>অনুমোদিত ছুটি ({{ $selectedYear }})</span>
                <i class="fa-solid fa-circle-check text-emerald-600"></i>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-1.5">{{ $stats['approved_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট অনুমোদিত দিন: <strong>{{ $stats['approved_days'] }}</strong> দিন</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>আজ ছুটিতে আছেন</span>
                <i class="fa-solid fa-calendar-day text-sky-600"></i>
            </div>
            <div class="text-2xl font-black text-sky-700 mt-1.5">{{ $stats['on_leave_today_count'] }} <span class="text-xs font-semibold text-slate-400">জন</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট শিক্ষক ও স্টাফ: <strong>{{ $stats['total_staff'] }}</strong> জন</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>বাতিল ও প্রত্যাখ্যাত</span>
                <i class="fa-solid fa-ban text-rose-500"></i>
            </div>
            <div class="text-2xl font-black text-rose-600 mt-1.5">{{ $stats['rejected_cancelled_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">বার্ষিক সবেতন কোটা: <strong>{{ \App\Models\TeacherLeave::TOTAL_PAID_QUOTA }}</strong> দিন/স্টাফ</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- NAVIGATION TABS & SEARCH                                       -->
    <!-- ============================================================== -->
    <div class="bg-white rounded-2xl border border-slate-200 p-2 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="activeTab = 'pending'"
                    :class="activeTab === 'pending' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-clipboard-check"></i>
                <span>ছুটি অনুমোদন ও বাতিল ({{ $pendingLeaves->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'applications'"
                    :class="activeTab === 'applications' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-file-signature"></i>
                <span>সকল ছুটির আবেদন ({{ $allYearLeaves->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'balances'"
                    :class="activeTab === 'balances' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-scale-balanced"></i>
                <span>ছুটির হিসাব ও কোটা ({{ $teachers->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'history'"
                    :class="activeTab === 'history' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-clock-rotate-left"></i>
                <span>স্টাফদের ছুটির ইতিহাস ({{ $filteredLeaves->count() }})</span>
            </button>
        </div>

        <div class="relative w-full lg:w-64">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
            <input type="text" x-model="searchQuery" placeholder="শিক্ষক, পদবি বা বিষয় খুঁজুন..."
                   class="w-full pl-8 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:border-emerald-500 focus:ring-emerald-500">
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: PENDING APPROVAL QUEUE (ছুটি অনুমোদন ও বাতিল)           -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'pending'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200">
            <h3 class="text-base font-bold text-slate-900">অনুমোদনের অপেক্ষায় থাকা ছুটির আবেদন</h3>
            <p class="text-xs text-slate-500">শিক্ষক অ্যাপ ও অফিস প্যানেল থেকে প্রাপ্ত অপেক্ষমাণ ছুটির আবেদনগুলো যাচাই করে অনুমোদন বা প্রত্যাখ্যান করুন</p>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($pendingLeaves as $leave)
            @php
                $bal = $balanceByTeacherId->get($leave->teacher_id);
                $typeRemaining = $bal['by_type'][$leave->leave_type]['remaining'] ?? 0;
                $totalRemaining = $bal['remaining_days'] ?? 0;
            @endphp
            <div x-show="matchesSearch(@js(($leave->teacher?->name ?? '').' '.$leave->title.' '.$leave->reason))" class="p-4 sm:p-5 flex flex-col xl:flex-row xl:items-center justify-between gap-4 hover:bg-slate-50/70">
                <div class="space-y-1.5 flex-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-bold text-slate-900 text-sm">{{ $leave->teacher?->name ?? 'অজানা শিক্ষক' }}</span>
                        <span class="text-xs text-slate-500">({{ $leave->teacher?->designation ?? 'শিক্ষক' }})</span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $typeBadgeMap[$leave->leave_type] ?? '' }}">
                            {{ $leave->leaveTypeLabel() }}
                        </span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            {{ $leave->days_count }} দিন
                        </span>
                    </div>
                    <div class="text-xs font-bold text-slate-800">{{ $leave->title }}</div>
                    <div class="text-xs text-slate-600">
                        <i class="fa-regular fa-calendar mr-1 text-slate-400"></i>
                        {{ $leave->start_date?->format('d M, Y') }} – {{ $leave->end_date?->format('d M, Y') }}
                        &bull; <span class="text-slate-500">কারণ: {{ $leave->reason }}</span>
                    </div>
                    <div class="text-[11px] text-slate-500">
                        অবশিষ্ট ব্যালেন্স:
                        <strong class="text-emerald-700">{{ $leave->leaveTypeLabel() }}: {{ $typeRemaining }} দিন</strong> &bull;
                        মোট অবশিষ্ট: <strong class="text-indigo-700">{{ $totalRemaining }} / {{ \App\Models\TeacherLeave::TOTAL_PAID_QUOTA }} দিন</strong>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center gap-2 shrink-0">
                    <form method="POST" action="{{ route('institution.teacher-leaves.approve', $leave) }}" class="flex items-center gap-2">
                        @csrf
                        <input type="hidden" name="redirect_tab" value="pending">
                        <input type="text" name="admin_remarks" placeholder="মন্তব্য (ঐচ্ছিক)..." class="text-xs rounded-xl border border-slate-200 px-3 py-2 w-40">
                        <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white whitespace-nowrap">
                            <i class="fa-solid fa-check mr-1"></i>অনুমোদন
                        </button>
                    </form>
                    <form method="POST" action="{{ route('institution.teacher-leaves.reject', $leave) }}">
                        @csrf
                        <input type="hidden" name="redirect_tab" value="pending">
                        <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white whitespace-nowrap">
                            <i class="fa-solid fa-xmark mr-1"></i>প্রত্যাখ্যান
                        </button>
                    </form>
                </div>
            </div>
            @empty
            <div class="p-10 text-center text-slate-400 text-xs">
                <i class="fa-solid fa-circle-check text-2xl text-emerald-500 mb-2 block"></i>
                অনুমোদনের অপেক্ষায় কোনো ছুটির আবেদন নেই।
            </div>
            @endforelse
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: ALL LEAVE APPLICATIONS (সকল ছুটির আবেদন)                -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'applications'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">সকল ছুটির আবেদন তালিকা ({{ $selectedYear }})</h3>
                <p class="text-xs text-slate-500">অনুমোদিত বা অপেক্ষমাণ ছুটি বাতিল করতে এবং ছুটি অনুমোদন আদেশ প্রিন্ট করতে নিচের তালিকা ব্যবহার করুন</p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">শিক্ষক / স্টাফ</th>
                        <th class="px-4 py-3 font-bold">ছুটির ধরন ও বিষয়</th>
                        <th class="px-4 py-3 font-bold">তারিখ ও দিন</th>
                        <th class="px-4 py-3 font-bold">অবস্থা</th>
                        <th class="px-4 py-3 font-bold">অনুমোদন / মন্তব্য</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($allYearLeaves as $leave)
                    <tr x-show="matchesSearch(@js(($leave->teacher?->name ?? '').' '.$leave->title.' '.$leave->leaveTypeLabel()))" class="hover:bg-slate-50/80">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $leave->teacher?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $leave->teacher?->designation ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $typeBadgeMap[$leave->leave_type] ?? '' }}">{{ $leave->leaveTypeLabel() }}</span>
                            <div class="font-semibold text-slate-800 mt-1">{{ $leave->title }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-800">{{ $leave->start_date?->format('d M Y') }} – {{ $leave->end_date?->format('d M Y') }}</div>
                            <div class="text-[11px] font-bold text-indigo-700">{{ $leave->days_count }} দিন</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $statusBadgeMap[$leave->status] ?? '' }}">
                                {{ $leave->statusLabel() }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-[11px] text-slate-600">
                            @if($leave->approved_by)
                                <div>কর্তৃপক্ষ: <strong>{{ $leave->approved_by }}</strong></div>
                            @endif
                            @if($leave->cancelled_by)
                                <div class="text-rose-600">বাতিলকারী: <strong>{{ $leave->cancelled_by }}</strong></div>
                            @endif
                            @if($leave->admin_remarks)
                                <div class="text-slate-500 truncate max-w-xs" title="{{ $leave->admin_remarks }}">{{ $leave->admin_remarks }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('institution.teacher-leaves.print', ['mode' => 'order', 'leave_id' => $leave->id]) }}" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold" title="ছুটি আদেশ প্রিন্ট">
                                    <i class="fa-solid fa-print"></i>
                                </a>
                                @if(in_array($leave->status, ['pending', 'approved'], true))
                                <button type="button"
                                        @click="openCancelModal(@js(route('institution.teacher-leaves.cancel', $leave)), @js($leave->teacher?->name ?? ''), @js($leave->title))"
                                        class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold" title="ছুটি বাতিল করুন">
                                    <i class="fa-solid fa-ban mr-1"></i>বাতিল
                                </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">{{ $selectedYear }} সালে কোনো ছুটির আবেদন পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: LEAVE BALANCE ACCOUNTING (ছুটির হিসাব ও কোটা)           -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'balances'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">শিক্ষক ও স্টাফদের বার্ষিক ছুটির হিসাব ({{ $selectedYear }})</h3>
                <p class="text-xs text-slate-500">বার্ষিক কোটা: নৈমিত্তিক ১৫ দিন, অসুস্থতা ১৪ দিন, অর্জিত ১০ দিন, জরুরি ৫ দিন (মোট সবেতন ৪৪ দিন)</p>
            </div>
            <a href="{{ route('institution.teacher-leaves.print', ['mode' => 'balances', 'year' => $selectedYear]) }}" target="_blank"
               class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200">
                <i class="fa-solid fa-print mr-1"></i>হিসাব বিবরণী প্রিন্ট
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">শিক্ষক / স্টাফ</th>
                        <th class="px-3 py-3 font-bold text-center">নৈমিত্তিক (১৫)</th>
                        <th class="px-3 py-3 font-bold text-center">অসুস্থতা (১৪)</th>
                        <th class="px-3 py-3 font-bold text-center">অর্জিত (১০)</th>
                        <th class="px-3 py-3 font-bold text-center">জরুরি (৫)</th>
                        <th class="px-3 py-3 font-bold text-center">বিনা বেতনে</th>
                        <th class="px-4 py-3 font-bold">মোট ব্যবহৃত / অবশিষ্ট</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($leaveBalances as $row)
                    <tr x-show="matchesSearch(@js($row['teacher']->name.' '.$row['teacher']->designation.' '.$row['teacher']->employee_id))" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $row['teacher']->name }}</div>
                            <div class="text-[11px] text-slate-500">{{ $row['teacher']->designation ?? 'শিক্ষক' }} @if($row['teacher']->employee_id) &bull; {{ $row['teacher']->employee_id }} @endif</div>
                        </td>
                        @foreach(['casual', 'sick', 'earned', 'emergency'] as $tKey)
                        <td class="px-3 py-3 text-center">
                            <span class="font-bold {{ $row['by_type'][$tKey]['used'] > 0 ? 'text-indigo-700' : 'text-slate-400' }}">
                                {{ $row['by_type'][$tKey]['used'] }}
                            </span>
                            <span class="text-slate-400">/ {{ $row['by_type'][$tKey]['quota'] }}</span>
                            <div class="text-[10px] text-emerald-700">বাকি: {{ $row['by_type'][$tKey]['remaining'] }}</div>
                        </td>
                        @endforeach
                        <td class="px-3 py-3 text-center font-bold {{ $row['unpaid_days'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                            {{ $row['unpaid_days'] }} দিন
                        </td>
                        <td class="px-4 py-3 min-w-[180px]">
                            <div class="flex items-center justify-between text-[11px] mb-1">
                                <span class="font-bold text-slate-800">ব্যবহৃত: {{ $row['used_days'] }} দিন</span>
                                <span class="font-bold text-emerald-700">অবশিষ্ট: {{ $row['remaining_days'] }} দিন</span>
                            </div>
                            <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full rounded-full {{ $row['usage_percent'] >= 80 ? 'bg-rose-500' : ($row['usage_percent'] >= 50 ? 'bg-amber-500' : 'bg-emerald-500') }}"
                                     style="width: {{ $row['usage_percent'] }}%"></div>
                            </div>
                            @if($row['pending_days'] > 0)
                                <div class="text-[10px] text-amber-600 mt-0.5">অপেক্ষমাণ: {{ $row['pending_days'] }} দিন</div>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-slate-400">কোনো শিক্ষক বা স্টাফ পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: STAFF LEAVE HISTORY (স্টাফদের ছুটির ইতিহাস)             -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'history'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">স্টাফদের ছুটির ইতিহাস রেজিস্টার</h3>
                <p class="text-xs text-slate-500">নির্দিষ্ট শিক্ষক/স্টাফ, ছুটির ধরন ও অবস্থা অনুযায়ী সম্পূর্ণ ইতিহাস ফিল্টার ও প্রিন্ট করুন</p>
            </div>
            <form method="GET" action="{{ route('institution.teacher-leaves') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <input type="hidden" name="tab" value="history">
                <input type="hidden" name="year" value="{{ $selectedYear }}">
                <select name="teacher_id" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2">
                    <option value="">সকল শিক্ষক ও স্টাফ</option>
                    @foreach($teachers as $t)
                        <option value="{{ $t->id }}" @selected((string)$filterTeacherId === (string)$t->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
                <select name="leave_type" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2">
                    <option value="">সকল ধরন</option>
                    @foreach(\App\Models\TeacherLeave::LEAVE_QUOTAS as $k => $m)
                        <option value="{{ $k }}" @selected($filterType === $k)>{{ $m['label_bn'] }}</option>
                    @endforeach
                </select>
                <select name="status" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2">
                    <option value="">সকল অবস্থা</option>
                    <option value="pending" @selected($filterStatus === 'pending')>অপেক্ষমাণ</option>
                    <option value="approved" @selected($filterStatus === 'approved')>অনুমোদিত</option>
                    <option value="rejected" @selected($filterStatus === 'rejected')>প্রত্যাখ্যাত</option>
                    <option value="cancelled" @selected($filterStatus === 'cancelled')>বাতিলকৃত</option>
                </select>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">তারিখ</th>
                        <th class="px-4 py-3 font-bold">শিক্ষক / স্টাফ</th>
                        <th class="px-4 py-3 font-bold">ধরন ও দিন</th>
                        <th class="px-4 py-3 font-bold">বিষয় ও কারণ</th>
                        <th class="px-4 py-3 font-bold">অবস্থা ও কর্তৃপক্ষ</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($filteredLeaves as $leave)
                    <tr x-show="matchesSearch(@js(($leave->teacher?->name ?? '').' '.$leave->title.' '.$leave->reason))" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3 whitespace-nowrap">
                            <div class="font-semibold text-slate-900">{{ $leave->start_date?->format('d M Y') }}</div>
                            <div class="text-[11px] text-slate-500">থেকে {{ $leave->end_date?->format('d M Y') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $leave->teacher?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $leave->teacher?->designation ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $typeBadgeMap[$leave->leave_type] ?? '' }}">{{ $leave->leaveTypeLabel() }}</span>
                            <div class="text-[11px] font-bold text-slate-700 mt-1">{{ $leave->days_count }} দিন</div>
                        </td>
                        <td class="px-4 py-3 max-w-xs">
                            <div class="font-semibold text-slate-800">{{ $leave->title }}</div>
                            <div class="text-[11px] text-slate-500">{{ $leave->reason }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $statusBadgeMap[$leave->status] ?? '' }}">{{ $leave->statusLabel() }}</span>
                            @if($leave->approved_by || $leave->cancelled_by)
                                <div class="text-[11px] text-slate-500 mt-1">{{ $leave->cancelled_by ?? $leave->approved_by }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('institution.teacher-leaves.destroy', $leave) }}" onsubmit="return confirm('এই ছুটির রেকর্ডটি মুছে ফেলবেন?')" class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1.5 rounded-lg text-rose-600 hover:bg-rose-50 font-bold" title="মুছুন">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">ফিল্টার অনুযায়ী কোনো ছুটির ইতিহাস পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODALS                                                         -->
    <!-- ============================================================== -->

    <!-- Modal 1: New Leave Application -->
    <div x-show="applyModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="applyModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-black text-slate-900">নতুন শিক্ষক / স্টাফ ছুটির আবেদন</h3>
                <button type="button" @click="applyModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.teacher-leaves.store') }}" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শিক্ষক / স্টাফ *</label>
                        <select name="teacher_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">নির্বাচন করুন</option>
                            @foreach($teachers as $t)
                                <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->designation ?? 'শিক্ষক' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ছুটির ধরন *</label>
                        <select name="leave_type" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\TeacherLeave::LEAVE_QUOTAS as $k => $m)
                                <option value="{{ $k }}">{{ $m['label_bn'] }} @if($m['quota'] > 0) (কোটা: {{ $m['quota'] }} দিন) @endif</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">ছুটির শিরোনাম / বিষয় *</label>
                    <input type="text" name="title" required placeholder="যেমন: পারিবারিক জরুরি প্রয়োজনে ছুটি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শুরুর তারিখ *</label>
                        <input type="date" name="start_date" x-model="startDate" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শেষ তারিখ *</label>
                        <input type="date" name="end_date" x-model="endDate" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মোট দিন</label>
                        <div class="rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-800 font-black px-3 py-2 text-center" x-text="calculatedDays + ' দিন'"></div>
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">বিস্তারিত কারণ *</label>
                    <textarea name="reason" rows="3" required placeholder="ছুটির বিস্তারিত কারণ লিখুন..." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>
                <label class="inline-flex items-center gap-2 font-semibold text-slate-700">
                    <input type="checkbox" name="auto_approve" value="1" class="rounded text-emerald-600">
                    <span>সাথে সাথে অনুমোদন (Direct Approve) করুন</span>
                </label>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="applyModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">আবেদন জমা দিন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Cancel Approved / Pending Leave -->
    <div x-show="cancelModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="cancelModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-rose-700 mb-1">ছুটি বাতিল করুন</h3>
            <p class="text-xs text-slate-500 mb-4" x-text="cancelTeacherName + ' — ' + cancelLeaveTitle + ' (বাতিল করলে ছুটির ব্যালেন্স পুনঃস্থাপিত হবে)'"></p>
            <form method="POST" :action="cancelAction" class="space-y-3 text-xs">
                @csrf
                <input type="hidden" name="redirect_tab" value="applications">
                <div>
                    <label class="font-bold text-slate-700 block mb-1">বাতিলের কারণ / মন্তব্য</label>
                    <textarea name="admin_remarks" rows="3" placeholder="ছুটি বাতিলের কারণ লিখুন..." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="cancelModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বন্ধ করুন</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold">ছুটি বাতিল নিশ্চিত করুন</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
