@extends('layouts.institution')

@section('page_title', 'শিক্ষার্থী ছুটি ব্যবস্থাপনা (Student Leave Management)')

@section('content')
@php
    $statusBadgeMap = [
        'pending' => 'bg-amber-50 text-amber-700 border-amber-200',
        'approved' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
        'cancelled' => 'bg-slate-200 text-slate-700 border-slate-300',
    ];

    $typeBadgeMap = [
        'sick' => 'bg-rose-50 text-rose-700 border-rose-200',
        'family' => 'bg-sky-50 text-sky-700 border-sky-200',
        'emergency' => 'bg-amber-50 text-amber-700 border-amber-200',
        'religious' => 'bg-purple-50 text-purple-700 border-purple-200',
        'personal' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
    ];

    $appliedByBadgeMap = [
        'guardian' => 'bg-teal-50 text-teal-700 border-teal-200',
        'student' => 'bg-sky-50 text-sky-700 border-sky-200',
        'office' => 'bg-slate-100 text-slate-700 border-slate-200',
    ];

    $studentsJson = $students->map(fn ($s) => [
        'id' => $s->id,
        'name' => $s->name,
        'class_name' => $s->academicClass?->name ?? '',
        'roll_number' => $s->roll_number,
        'guardian_name' => $s->guardian_name ?? $s->father_name ?? '',
        'guardian_phone' => $s->guardian_phone ?? '',
    ])->values();
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    copied: false,
    applyModal: false,
    cancelModal: false,

    studentsData: @js($studentsJson),
    selectedStudentId: '',
    appliedByType: 'guardian',
    guardianName: '',
    guardianPhone: '',
    guardianRelation: 'পিতা / অভিভাবক',
    startDate: '{{ now()->toDateString() }}',
    endDate: '{{ now()->toDateString() }}',

    cancelAction: '',
    cancelStudentName: '',
    cancelLeaveTitle: '',

    get calculatedDays() {
        if (!this.startDate || !this.endDate) return 1;
        const s = new Date(this.startDate);
        const e = new Date(this.endDate);
        if (isNaN(s) || isNaN(e) || e < s) return 1;
        return Math.floor((e - s) / (1000 * 60 * 60 * 24)) + 1;
    },

    onStudentChange() {
        const st = this.studentsData.find(s => String(s.id) === String(this.selectedStudentId));
        if (st) {
            this.guardianName = st.guardian_name || '';
            this.guardianPhone = st.guardian_phone || '';
        }
    },

    copyGuardianLink() {
        navigator.clipboard.writeText(@js($guardianPortalUrl));
        this.copied = true;
        setTimeout(() => this.copied = false, 2500);
    },

    openCancelModal(actionUrl, studentName, title) {
        this.cancelAction = actionUrl;
        this.cancelStudentName = studentName;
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
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-sky-600 to-indigo-600 text-white flex items-center justify-center text-xl shadow-md shadow-sky-500/20 shrink-0">
                <i class="fa-solid fa-file-pen"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">শিক্ষার্থী ছুটি ব্যবস্থাপনা (Student Leave Management)</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold font-mono bg-sky-50 text-sky-700 border border-sky-200">
                        {{ $selectedYear }} সাল
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">শিক্ষার্থীর ছুটির আবেদন, অভিভাবকের মাধ্যমে অনলাইন আবেদন, ছুটি অনুমোদন ও বাতিল এবং সম্পূর্ণ ছুটির ইতিহাস</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('institution.student-leaves') }}" class="inline-flex items-center">
                <input type="hidden" name="tab" :value="activeTab">
                <select name="year" onchange="this.form.submit()" class="text-xs font-bold rounded-xl border border-slate-200 px-3 py-2.5 bg-slate-50">
                    @foreach($availableYears as $yr)
                        <option value="{{ $yr }}" @selected($selectedYear === (int)$yr)>{{ $yr }} সাল</option>
                    @endforeach
                </select>
            </form>

            <button type="button" @click="appliedByType = 'student'; applyModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-user-graduate text-xs"></i>
                <span>+ শিক্ষার্থীর আবেদন</span>
            </button>

            <button type="button" @click="appliedByType = 'guardian'; applyModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-user-shield text-xs"></i>
                <span>+ অভিভাবকের আবেদন</span>
            </button>

            <a href="{{ route('institution.student-leaves.print', ['mode' => 'history', 'year' => $selectedYear]) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>ইতিহাস প্রিন্ট</span>
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- SHAREABLE GUARDIAN ONLINE LEAVE PORTAL BANNER                  -->
    <!-- ============================================================== -->
    <div class="bg-gradient-to-r from-sky-50 via-indigo-50 to-teal-50 border border-sky-200 rounded-2xl p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex items-start sm:items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-sky-600 text-white flex items-center justify-center shrink-0">
                <i class="fa-solid fa-people-roof"></i>
            </div>
            <div>
                <div class="text-sm font-bold text-sky-950">অভিভাবকের মাধ্যমে অনলাইন ছুটির আবেদন পোর্টাল</div>
                <div class="text-xs text-sky-800/80 mt-0.5 break-all font-mono">{{ $guardianPortalUrl }}</div>
            </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <button type="button" @click="copyGuardianLink()"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold bg-white text-sky-700 border border-sky-300 hover:bg-sky-50 transition flex items-center gap-1.5">
                <i class="fa-solid" :class="copied ? 'fa-check text-emerald-600' : 'fa-copy'"></i>
                <span x-text="copied ? 'কপি হয়েছে!' : 'লিংক কপি করুন'"></span>
            </button>
            <a href="{{ $guardianPortalUrl }}" target="_blank"
               class="px-3.5 py-2 rounded-xl text-xs font-bold bg-sky-600 text-white hover:bg-sky-700 transition flex items-center gap-1.5">
                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                <span>অভিভাবক ফর্ম দেখুন</span>
            </a>
        </div>
    </div>

    @if($onLeaveToday->isNotEmpty())
    <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 flex flex-wrap items-center gap-2 text-xs text-amber-900">
        <i class="fa-solid fa-user-clock text-amber-600 text-base"></i>
        <strong>আজ ছুটিতে আছে ({{ $onLeaveToday->count() }} জন):</strong>
        @foreach($onLeaveToday as $ol)
            <span class="bg-white border border-amber-200 px-2 py-0.5 rounded-lg font-semibold">
                {{ $ol->student?->name }} ({{ $ol->student?->academicClass?->name }})
            </span>
        @endforeach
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
            <div class="text-[11px] text-slate-500 mt-1">আজ ছুটিতে: <strong>{{ $stats['on_leave_today_count'] }}</strong> জন</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>অভিভাবকের মাধ্যমে আবেদন</span>
                <i class="fa-solid fa-user-shield text-teal-600"></i>
            </div>
            <div class="text-2xl font-black text-teal-700 mt-1.5">{{ $stats['guardian_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">অনলাইন ও অফিস মিলিয়ে</div>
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
                <span>বাতিল ও প্রত্যাখ্যাত</span>
                <i class="fa-solid fa-ban text-rose-500"></i>
            </div>
            <div class="text-2xl font-black text-rose-600 mt-1.5">{{ $stats['rejected_cancelled_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট রেকর্ড: <strong>{{ $allYearLeaves->count() }}</strong> টি</div>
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
                <span>অনুমোদন ও বাতিল ({{ $pendingLeaves->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'guardian'"
                    :class="activeTab === 'guardian' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-user-shield"></i>
                <span>অভিভাবকের আবেদন ({{ $guardianLeaves->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'applications'"
                    :class="activeTab === 'applications' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-list-ul"></i>
                <span>সকল ছুটির আবেদন ({{ $allYearLeaves->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'history'"
                    :class="activeTab === 'history' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-clock-rotate-left"></i>
                <span>ছুটির ইতিহাস ({{ $filteredLeaves->count() }})</span>
            </button>
        </div>

        <div class="relative w-full lg:w-64">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
            <input type="text" x-model="searchQuery" placeholder="শিক্ষার্থী, রোল বা অভিভাবক খুঁজুন..."
                   class="w-full pl-8 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:border-emerald-500 focus:ring-emerald-500">
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: PENDING APPROVAL QUEUE (অনুমোদন ও বাতিল)               -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'pending'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200">
            <h3 class="text-base font-bold text-slate-900">অনুমোদনের অপেক্ষায় থাকা শিক্ষার্থীর ছুটির আবেদন</h3>
            <p class="text-xs text-slate-500">শিক্ষার্থী ও অভিভাবকের কাছ থেকে প্রাপ্ত অপেক্ষমাণ আবেদনগুলো অনুমোদন বা প্রত্যাখ্যান করুন</p>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($pendingLeaves as $leave)
            <div x-show="matchesSearch(@js(($leave->student?->name ?? '').' '.($leave->guardian_name ?? '').' '.$leave->title))" class="p-4 sm:p-5 flex flex-col xl:flex-row xl:items-center justify-between gap-4 hover:bg-slate-50/70">
                <div class="space-y-1.5 flex-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-bold text-slate-900 text-sm">{{ $leave->student?->name ?? 'অজানা শিক্ষার্থী' }}</span>
                        <span class="text-xs text-slate-500">({{ $leave->student?->academicClass?->name ?? '-' }}, রোল: {{ $leave->student?->roll_number ?? '-' }})</span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $appliedByBadgeMap[$leave->applied_by_type ?? 'student'] ?? '' }}">
                            আবেদনকারী: {{ $leave->appliedByLabel() }}
                        </span>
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
                    @if($leave->guardian_name || $leave->guardian_phone)
                    <div class="text-[11px] text-teal-700 font-semibold">
                        <i class="fa-solid fa-user-shield mr-1"></i>অভিভাবক: {{ $leave->guardian_name ?? '-' }} ({{ $leave->guardian_relation ?? 'অভিভাবক' }}) &bull; {{ $leave->guardian_phone ?? '-' }}
                    </div>
                    @endif
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center gap-2 shrink-0">
                    <form method="POST" action="{{ route('institution.student-leaves.approve', $leave) }}" class="flex items-center gap-2">
                        @csrf
                        <input type="hidden" name="redirect_tab" value="pending">
                        <input type="text" name="admin_remarks" placeholder="মন্তব্য (ঐচ্ছিক)..." class="text-xs rounded-xl border border-slate-200 px-3 py-2 w-40">
                        <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white whitespace-nowrap">
                            <i class="fa-solid fa-check mr-1"></i>অনুমোদন
                        </button>
                    </form>
                    <form method="POST" action="{{ route('institution.student-leaves.reject', $leave) }}">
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
                অনুমোদনের অপেক্ষায় কোনো শিক্ষার্থীর ছুটির আবেদন নেই।
            </div>
            @endforelse
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: GUARDIAN APPLICATIONS (অভিভাবকের মাধ্যমে আবেদন)         -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'guardian'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">অভিভাবকের মাধ্যমে প্রাপ্ত ছুটির আবেদন</h3>
                <p class="text-xs text-slate-500">অভিভাবক পোর্টাল বা অফিস ডেস্কে অভিভাবকের মাধ্যমে দাখিলকৃত সকল আবেদন</p>
            </div>
            <button type="button" @click="appliedByType = 'guardian'; applyModal = true"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white">
                + অভিভাবকের আবেদন যুক্ত করুন
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">শিক্ষার্থী ও শ্রেণি</th>
                        <th class="px-4 py-3 font-bold">অভিভাবকের তথ্য</th>
                        <th class="px-4 py-3 font-bold">ছুটির ধরন ও সময়কাল</th>
                        <th class="px-4 py-3 font-bold">কারণ</th>
                        <th class="px-4 py-3 font-bold">অবস্থা</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($guardianLeaves as $leave)
                    <tr x-show="matchesSearch(@js(($leave->student?->name ?? '').' '.($leave->guardian_name ?? '').' '.($leave->guardian_phone ?? '')))" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $leave->student?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $leave->student?->academicClass?->name ?? '-' }} (রোল: {{ $leave->student?->roll_number ?? '-' }})</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-teal-800">{{ $leave->guardian_name ?? $leave->student?->guardian_name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $leave->guardian_relation ?? 'অভিভাবক' }} &bull; {{ $leave->guardian_phone ?? $leave->student?->guardian_phone ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $typeBadgeMap[$leave->leave_type] ?? '' }}">{{ $leave->leaveTypeLabel() }}</span>
                            <div class="text-[11px] font-semibold text-slate-700 mt-1">{{ $leave->start_date?->format('d M Y') }} – {{ $leave->end_date?->format('d M Y') }} ({{ $leave->days_count }} দিন)</div>
                        </td>
                        <td class="px-4 py-3 max-w-xs">
                            <div class="font-semibold text-slate-800">{{ $leave->title }}</div>
                            <div class="text-[11px] text-slate-500">{{ $leave->reason }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $statusBadgeMap[$leave->status] ?? '' }}">{{ $leave->statusLabel() }}</span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-slate-400">অভিভাবকের মাধ্যমে এখনো কোনো ছুটির আবেদন পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: ALL LEAVE APPLICATIONS (সকল ছুটির আবেদন)                -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'applications'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200">
            <h3 class="text-base font-bold text-slate-900">সকল শিক্ষার্থীর ছুটির আবেদন ({{ $selectedYear }})</h3>
            <p class="text-xs text-slate-500">ছুটি অনুমোদন পত্র প্রিন্ট করুন অথবা অনুমোদিত/অপেক্ষমাণ ছুটি বাতিল করুন</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">শিক্ষার্থী ও শ্রেণি</th>
                        <th class="px-4 py-3 font-bold">মাধ্যম ও ধরন</th>
                        <th class="px-4 py-3 font-bold">সময়কাল ও দিন</th>
                        <th class="px-4 py-3 font-bold">অবস্থা</th>
                        <th class="px-4 py-3 font-bold">অনুমোদন / মন্তব্য</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($allYearLeaves as $leave)
                    <tr x-show="matchesSearch(@js(($leave->student?->name ?? '').' '.$leave->title.' '.($leave->guardian_name ?? '')))" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $leave->student?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $leave->student?->academicClass?->name ?? '-' }} (রোল: {{ $leave->student?->roll_number ?? '-' }})</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-1 flex-wrap">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $appliedByBadgeMap[$leave->applied_by_type ?? 'student'] ?? '' }}">{{ $leave->appliedByLabel() }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $typeBadgeMap[$leave->leave_type] ?? '' }}">{{ $leave->leaveTypeLabel() }}</span>
                            </div>
                            <div class="font-semibold text-slate-800 mt-1">{{ $leave->title }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-800">{{ $leave->start_date?->format('d M Y') }} – {{ $leave->end_date?->format('d M Y') }}</div>
                            <div class="text-[11px] font-bold text-indigo-700">{{ $leave->days_count }} দিন</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $statusBadgeMap[$leave->status] ?? '' }}">{{ $leave->statusLabel() }}</span>
                        </td>
                        <td class="px-4 py-3 text-[11px] text-slate-600">
                            @if($leave->approved_by)
                                <div>কর্তৃপক্ষ: <strong>{{ $leave->approved_by }}</strong></div>
                            @endif
                            @if($leave->cancelled_by)
                                <div class="text-rose-600">বাতিলকারী: <strong>{{ $leave->cancelled_by }}</strong></div>
                            @endif
                            @if($leave->admin_remarks)
                                <div class="text-slate-500 truncate max-w-xs">{{ $leave->admin_remarks }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('institution.student-leaves.print', ['mode' => 'order', 'leave_id' => $leave->id]) }}" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold" title="ছুটি স্লিপ প্রিন্ট">
                                    <i class="fa-solid fa-print"></i>
                                </a>
                                @if(in_array($leave->status, ['pending', 'approved'], true))
                                <button type="button"
                                        @click="openCancelModal(@js(route('institution.student-leaves.cancel', $leave)), @js($leave->student?->name ?? ''), @js($leave->title))"
                                        class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold">
                                    <i class="fa-solid fa-ban mr-1"></i>বাতিল
                                </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">{{ $selectedYear }} সালে কোনো শিক্ষার্থীর ছুটির আবেদন পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: LEAVE HISTORY (ছুটির ইতিহাস)                             -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'history'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">শিক্ষার্থীদের ছুটির ইতিহাস রেজিস্টার</h3>
                <p class="text-xs text-slate-500">শ্রেণি, শিক্ষার্থী, আবেদনকারী মাধ্যম ও অবস্থা অনুযায়ী সম্পূর্ণ ইতিহাস ফিল্টার করুন</p>
            </div>
            <form method="GET" action="{{ route('institution.student-leaves') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <input type="hidden" name="tab" value="history">
                <input type="hidden" name="year" value="{{ $selectedYear }}">
                <select name="class_id" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2">
                    <option value="">সকল শ্রেণি</option>
                    @foreach($classes as $cls)
                        <option value="{{ $cls->id }}" @selected((string)$filterClassId === (string)$cls->id)>{{ $cls->name }}</option>
                    @endforeach
                </select>
                <select name="applied_by_type" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2">
                    <option value="">সকল মাধ্যম</option>
                    @foreach(\App\Models\StudentLeave::APPLIED_BY_TYPES as $k => $lbl)
                        <option value="{{ $k }}" @selected($filterAppliedBy === $k)>{{ $lbl }}</option>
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
                        <th class="px-4 py-3 font-bold">শিক্ষার্থী ও শ্রেণি</th>
                        <th class="px-4 py-3 font-bold">মাধ্যম ও ধরন</th>
                        <th class="px-4 py-3 font-bold">বিষয় ও কারণ</th>
                        <th class="px-4 py-3 font-bold">অবস্থা ও কর্তৃপক্ষ</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($filteredLeaves as $leave)
                    <tr x-show="matchesSearch(@js(($leave->student?->name ?? '').' '.$leave->title.' '.$leave->reason))" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3 whitespace-nowrap">
                            <div class="font-semibold text-slate-900">{{ $leave->start_date?->format('d M Y') }}</div>
                            <div class="text-[11px] text-slate-500">থেকে {{ $leave->end_date?->format('d M Y') }} ({{ $leave->days_count }} দিন)</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $leave->student?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $leave->student?->academicClass?->name ?? '-' }} (রোল: {{ $leave->student?->roll_number ?? '-' }})</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $appliedByBadgeMap[$leave->applied_by_type ?? 'student'] ?? '' }}">{{ $leave->appliedByLabel() }}</span>
                            <div class="text-[11px] font-semibold text-slate-700 mt-1">{{ $leave->leaveTypeLabel() }}</div>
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
                            <form method="POST" action="{{ route('institution.student-leaves.destroy', $leave) }}" onsubmit="return confirm('এই ছুটির রেকর্ডটি মুছে ফেলবেন?')" class="inline">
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

    <!-- Modal 1: New Student / Guardian Leave Application -->
    <div x-show="applyModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="applyModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-black text-slate-900">নতুন শিক্ষার্থীর ছুটির আবেদন</h3>
                <button type="button" @click="applyModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.student-leaves.store') }}" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শিক্ষার্থী নির্বাচন করুন *</label>
                        <select name="student_id" x-model="selectedStudentId" @change="onStudentChange()" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">শিক্ষার্থী নির্বাচন করুন</option>
                            @foreach($students as $st)
                                <option value="{{ $st->id }}">{{ $st->name }} ({{ $st->academicClass?->name ?? '-' }}, রোল: {{ $st->roll_number }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">আবেদনের মাধ্যম *</label>
                        <select name="applied_by_type" x-model="appliedByType" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="guardian">অভিভাবকের মাধ্যমে</option>
                            <option value="student">শিক্ষার্থী নিজে</option>
                            <option value="office">অফিস ডেস্ক</option>
                        </select>
                    </div>
                </div>

                <div x-show="appliedByType === 'guardian'" class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-teal-50/70 border border-teal-200 p-3 rounded-2xl">
                    <div>
                        <label class="font-bold text-teal-900 block mb-1">অভিভাবকের নাম</label>
                        <input type="text" name="guardian_name" x-model="guardianName" class="w-full rounded-xl border border-teal-200 px-3 py-2 bg-white">
                    </div>
                    <div>
                        <label class="font-bold text-teal-900 block mb-1">অভিভাবকের মোবাইল</label>
                        <input type="text" name="guardian_phone" x-model="guardianPhone" class="w-full rounded-xl border border-teal-200 px-3 py-2 bg-white">
                    </div>
                    <div>
                        <label class="font-bold text-teal-900 block mb-1">সম্পর্ক</label>
                        <input type="text" name="guardian_relation" x-model="guardianRelation" class="w-full rounded-xl border border-teal-200 px-3 py-2 bg-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ছুটির ধরন *</label>
                        <select name="leave_type" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\StudentLeave::LEAVE_TYPES as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ছুটির বিষয় *</label>
                        <input type="text" name="title" required placeholder="যেমন: জ্বরের কারণে ছুটি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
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
                        <div class="rounded-xl border border-sky-200 bg-sky-50 text-sky-800 font-black px-3 py-2 text-center" x-text="calculatedDays + ' দিন'"></div>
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

    <!-- Modal 2: Cancel Student Leave -->
    <div x-show="cancelModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="cancelModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-rose-700 mb-1">শিক্ষার্থীর ছুটি বাতিল করুন</h3>
            <p class="text-xs text-slate-500 mb-4" x-text="cancelStudentName + ' — ' + cancelLeaveTitle"></p>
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
