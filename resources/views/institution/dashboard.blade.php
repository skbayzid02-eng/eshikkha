@extends('layouts.institution')

@section('page_title', __('institution.dashboard.page_title'))

@section('content')
<div class="space-y-6">
    <!-- Top Welcome Card -->
    <div class="bg-gradient-to-r from-emerald-800 via-teal-800 to-slate-900 rounded-3xl p-6 md:p-8 text-white shadow-lg relative overflow-hidden">
        <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 backdrop-blur text-xs font-semibold mb-3 border border-white/20">
                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    <span>{{ __('institution.dashboard.active_smart_campus') }}</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold">{{ $institution->name }}</h1>
                <p class="text-emerald-100/80 text-xs sm:text-sm mt-1 max-w-2xl">
                    {{ __('institution.dashboard.code') }}: <span class="font-mono font-bold">{{ $institution->code }}</span> •
                    {{ __('institution.eiin_label') }}: <span class="font-mono font-bold">{{ $institution->eiin ?? __('institution.not_available') }}</span> •
                    {{ __('institution.dashboard.campus_location') }}: {{ $institution->district }}, {{ $institution->division }} {{ __('institution.dashboard.division') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                @if(auth()->user()?->hasInstitutionPermission('manage_students'))
                <form method="POST" action="{{ route('institution.hostel.toggle') }}" class="inline-flex">
                    @csrf
                    <input type="hidden" name="has_hostel" value="{{ $institution->has_hostel ? '0' : '1' }}">
                    <button type="submit"
                            class="px-4 py-2.5 rounded-xl font-bold text-xs backdrop-blur border transition flex items-center gap-2 cursor-pointer {{ $institution->has_hostel ? 'bg-emerald-500/90 hover:bg-emerald-500 text-white border-emerald-300/40' : 'bg-white/10 hover:bg-white/20 text-white border-white/20' }}"
                            title="আবাসিক ব্যবস্থাপনা চালু/বন্ধ করুন (প্যানেল, টিচার ও স্টুডেন্ট অ্যাপ)">
                        <i class="fa-solid fa-bed"></i>
                        <span>আবাসিক: {{ $institution->has_hostel ? 'চালু (আছে)' : 'বন্ধ (নেই)' }}</span>
                    </button>
                </form>
                <a href="{{ route('institution.academic-years') }}" class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-white font-bold text-xs backdrop-blur border border-white/20 transition flex items-center gap-2">
                    <i class="fa-solid fa-calendar-days"></i>
                    <span>{{ __('institution.dashboard.manage_academic_years') }}</span>
                </a>
                @endif
                @if(auth()->user()?->hasInstitutionPermission('manage_exams_results'))
                <a href="{{ route('institution.result-engine') }}" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-chart-simple"></i>
                    <span>{{ __('institution.dashboard.result_engine') }}</span>
                </a>
                @endif
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- ACADEMIC YEAR SELECTOR & SESSION BAR                           -->
    <!-- ============================================================== -->
    <div class="bg-white p-4 sm:p-5 rounded-3xl border border-slate-200 shadow-xs space-y-3">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-lg shrink-0">
                    <i class="fa-solid fa-graduation-cap"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-xs font-semibold text-slate-500">{{ __('institution.dashboard.current_dashboard_year') }}:</span>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-black font-mono bg-indigo-100 text-indigo-800">
                            {{ $activeYear?->name ?? (app()->getLocale() === 'en' ? '2026' : '২০২৬') }}
                        </span>
                        @if($activeYear?->is_current)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                            {{ __('institution.dashboard.active_academic_year') }}
                        </span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5">
                        {{ __('institution.dashboard.year_filter_hint') }}
                    </p>
                </div>
            </div>

            <!-- Year Switcher Buttons -->
            <div class="flex flex-wrap items-center gap-2">
                @if(isset($allAcademicYears))
                @foreach($allAcademicYears as $ay)
                <a href="{{ route('institution.academic-years.switch', $ay->id) }}"
                   class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-2xs {{ ($activeYear?->id === $ay->id) ? 'bg-indigo-600 text-white shadow-indigo-500/20' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                    <i class="fa-solid fa-calendar-days text-[11px]"></i>
                    <span>{{ __('institution.dashboard.academic_year_prefix') }} {{ $ay->name }}</span>
                    @if($activeYear?->id === $ay->id)
                    <i class="fa-solid fa-check text-xs ml-0.5"></i>
                    @endif
                </a>
                @endforeach
                @endif
            </div>
        </div>

        @if($totalStudents === 0)
        <!-- Empty State Alert for New / Empty Year -->
        <div class="p-4 rounded-2xl bg-gradient-to-r from-amber-50 to-orange-50 border border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center text-sm shrink-0">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <div>
                    <div class="font-bold text-amber-900">
                        {{ __('institution.dashboard.empty_year_title', ['year' => $activeYear?->name ?? __('institution.dashboard.new')]) }}
                    </div>
                    <div class="text-amber-700 mt-0.5">
                        {{ __('institution.dashboard.empty_year_subtitle') }}
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if(auth()->user()?->hasInstitutionPermission('manage_students'))
                <a href="{{ route('institution.academic-years') }}" class="px-3 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs transition flex items-center gap-1">
                    <i class="fa-solid fa-user-plus text-[10px]"></i>
                    <span>{{ __('institution.dashboard.student_enrollment') }}</span>
                </a>
                @endif
                @if(auth()->user()?->hasInstitutionPermission('manage_exams_results'))
                <a href="{{ route('institution.result-engine') }}" class="px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs transition flex items-center gap-1">
                    <i class="fa-solid fa-calculator text-[10px]"></i>
                    <span>{{ __('institution.dashboard.result_engine') }}</span>
                </a>
                @endif
            </div>
        </div>
        @endif
    </div>

    <!-- Quick Metrics Grid -->
    @if(! empty($financialCacheStale) && (auth()->user()?->hasInstitutionPermission('manage_fees_accounts') || auth()->user()?->hasInstitutionPermission('view_reports')))
    <div class="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <i class="fa-solid fa-clock-rotate-left text-amber-600"></i>
            <span>আর্থিক পরিসংখ্যানের ক্যাশ কিছুটা পুরোনো হতে পারে (শেষ আপডেট: {{ isset($dashboardCachedAt) ? $dashboardCachedAt->format('h:i A') : '' }})। সর্বশেষ হিসাব দেখতে রিফ্রেশ করুন।</span>
        </div>
        <a href="{{ route('institution.dashboard', ['refresh_cache' => 1]) }}" class="px-3 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs transition shrink-0 inline-flex items-center gap-1.5">
            <i class="fa-solid fa-arrows-rotate text-[10px]"></i>
            <span>রিফ্রেশ করুন</span>
        </a>
    </div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <!-- Metric 1: Total Students -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ __('institution.dashboard.total_students') }}</span>
                <span class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-user-graduate"></i>
                </span>
            </div>
            <div class="text-3xl font-extrabold text-slate-900 font-mono">{{ $totalStudents }}</div>
            <div class="text-xs text-slate-500 mt-2 flex items-center gap-1.5">
                <i class="fa-solid fa-layer-group text-slate-400"></i>
                <span>{{ __('institution.dashboard.active_classes_count', ['count' => $totalClasses]) }}</span>
            </div>
            <div class="text-[11px] mt-2 pt-2 border-t border-slate-100 flex items-center gap-2 flex-wrap">
                <span class="text-emerald-700 font-semibold">নতুন ভর্তি: {{ $newAdmissionsCount ?? 0 }}</span>
                <span class="text-slate-300">•</span>
                <span class="text-indigo-700 font-semibold">পুরোনো: {{ $returningStudentsCount ?? 0 }}</span>
            </div>
        </div>

        <!-- Metric 2: Today's Attendance -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ __('institution.dashboard.today_attendance_rate') }}</span>
                <span class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-clock"></i>
                </span>
            </div>
            <div class="text-3xl font-extrabold text-slate-900 font-mono">{{ $attendanceRate }}%</div>
            <div class="text-xs mt-2 flex items-center gap-2 flex-wrap">
                <span class="text-emerald-600 font-semibold">{{ $presentToday }} {{ __('institution.dashboard.present') }}</span>
                <span class="text-slate-300">•</span>
                <span class="text-rose-600 font-semibold">{{ $absentToday }} {{ __('institution.dashboard.absent') }}</span>
                @if(($lateToday ?? 0) > 0)
                <span class="text-slate-300">•</span>
                <span class="text-amber-600 font-semibold">{{ $lateToday }} দেরি</span>
                @endif
            </div>
            @if(($attendanceMarkedToday ?? 0) === 0)
            <div class="text-[11px] text-slate-400 mt-1.5">আজ এখনো হাজিরা রেকর্ড হয়নি</div>
            @endif
        </div>

        <!-- Metric 3: Fees Collected -->
        @if(auth()->user()?->hasInstitutionPermission('manage_fees_accounts') || auth()->user()?->hasInstitutionPermission('view_reports'))
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ __('institution.dashboard.collected_fees') }}</span>
                <span class="w-10 h-10 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-bangladeshi-taka-sign"></i>
                </span>
            </div>
            <div class="text-3xl font-extrabold text-slate-900 font-mono">৳ {{ number_format($totalFeeCollected) }}</div>
            <div class="text-[11px] mt-2 pt-2 border-t border-slate-100 space-y-1">
                <div class="flex items-center justify-between text-rose-700 font-semibold">
                    <span>অপরিশোধিত (Unpaid):</span>
                    <span class="font-mono">৳ {{ number_format($unpaidFeesAmount ?? 0) }} ({{ $unpaidFeesCount ?? 0 }})</span>
                </div>
                <div class="flex items-center justify-between text-amber-700 font-semibold">
                    <span>আংশিক বকেয়া (Partial):</span>
                    <span class="font-mono">৳ {{ number_format($partialFeesDue ?? 0) }} ({{ $partialFeesCount ?? 0 }})</span>
                </div>
            </div>
        </div>
        @endif

        <!-- Metric 4: Faculty & Staff -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ __('institution.dashboard.teachers_and_staff') }}</span>
                <span class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-chalkboard-user"></i>
                </span>
            </div>
            <div class="text-3xl font-extrabold text-slate-900 font-mono">{{ $totalTeachers }}@if(__('institution.dashboard.person_unit') !== '') {{ __('institution.dashboard.person_unit') }}@endif</div>
            <div class="text-xs text-emerald-600 font-semibold mt-2 flex items-center gap-1">
                <i class="fa-solid fa-mobile-screen"></i>
                <span>সক্রিয় শিক্ষক ও স্টাফ</span>
            </div>
            @if(($inactiveTeachers ?? 0) > 0)
            <div class="text-[11px] text-slate-400 mt-1">{{ $inactiveTeachers }} জন নিষ্ক্রিয় বাদে</div>
            @endif
        </div>
    </div>

    <!-- Quick Shortcuts & Recent Activity -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Quick Action Grid -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs lg:col-span-1">
            <h3 class="text-base font-bold text-slate-900 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-bolt text-emerald-600"></i>
                <span>{{ __('institution.dashboard.quick_actions') }}</span>
            </h3>

            <div class="grid grid-cols-2 gap-3 text-xs">
                @if(auth()->user()?->hasInstitutionPermission('manage_attendance'))
                <a href="{{ route('institution.attendance') }}" class="p-3.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-100 flex flex-col items-center justify-center text-center transition">
                    <i class="fa-solid fa-clipboard-check text-xl mb-1.5"></i>
                    <span class="font-bold">{{ __('institution.dashboard.take_attendance') }}</span>
                </a>
                @endif

                @if(auth()->user()?->hasInstitutionPermission('manage_students'))
                <a href="{{ route('institution.students') }}" class="p-3.5 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-100 flex flex-col items-center justify-center text-center transition">
                    <i class="fa-solid fa-user-plus text-xl mb-1.5"></i>
                    <span class="font-bold">{{ __('institution.dashboard.admission_process') }}</span>
                </a>
                @endif

                @if(auth()->user()?->hasInstitutionPermission('manage_fees_accounts'))
                <a href="{{ route('institution.fees') }}" class="p-3.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-100 flex flex-col items-center justify-center text-center transition">
                    <i class="fa-solid fa-receipt text-xl mb-1.5"></i>
                    <span class="font-bold">{{ __('institution.dashboard.fee_receipt_invoice') }}</span>
                </a>
                @endif

                @if(auth()->user()?->hasInstitutionPermission('manage_calendar_notices'))
                <a href="{{ route('institution.notices') }}" class="p-3.5 rounded-xl bg-purple-50 hover:bg-purple-100 text-purple-800 border border-purple-100 flex flex-col items-center justify-center text-center transition">
                    <i class="fa-solid fa-comment-sms text-xl mb-1.5"></i>
                    <span class="font-bold">{{ __('institution.dashboard.sms_alert') }}</span>
                </a>
                @endif

                @if(auth()->user()?->hasInstitutionPermission('manage_exams_results'))
                <a href="{{ route('institution.homework-diary') }}" class="p-3.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-100 flex flex-col items-center justify-center text-center transition">
                    <i class="fa-solid fa-book-open-reader text-xl mb-1.5"></i>
                    <span class="font-bold">{{ __('institution.dashboard.homework_diary') }}</span>
                </a>

                <a href="{{ route('institution.routines') }}" class="p-3.5 rounded-xl bg-teal-50 hover:bg-teal-100 text-teal-800 border border-teal-100 flex flex-col items-center justify-center text-center transition">
                    <i class="fa-solid fa-calendar-days text-xl mb-1.5"></i>
                    <span class="font-bold">{{ __('institution.dashboard.class_routine') }}</span>
                </a>
                @endif
            </div>

            <!-- Campus Support Info -->
            <div class="mt-6 p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600">
                <div class="font-semibold text-slate-900 mb-1">{{ __('institution.dashboard.helpdesk_title') }}</div>
                <div>{{ __('institution.dashboard.helpdesk_hotline') }}</div>
                <div class="text-[11px] text-emerald-600 font-semibold mt-1">{{ __('institution.dashboard.helpdesk_free_note') }}</div>
            </div>
        </div>

        <!-- Recent Students -->
        @if(auth()->user()?->hasInstitutionPermission('manage_students'))
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs lg:col-span-2">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-users text-emerald-600"></i>
                    <span>{{ __('institution.dashboard.recent_students') }}</span>
                </h3>
                <a href="{{ route('institution.students') }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-700">{{ __('institution.dashboard.all_students') }} <i class="fa-solid fa-arrow-right text-[10px]"></i></a>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse($recentStudents as $student)
                <div class="py-3 flex items-center justify-between text-xs">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-700 font-bold flex items-center justify-center">
                            {{ $student->roll_number }}
                        </div>
                        <div>
                            <div class="font-bold text-slate-900 text-sm">{{ $student->name }}</div>
                            <div class="text-slate-500">
                                {{ $student->academicClass?->name }} • {{ $student->section?->name }}
                            </div>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="font-mono text-slate-600">{{ $student->admission_number }}</div>
                        <div class="text-[11px] text-slate-400">{{ __('institution.dashboard.guardian') }}: {{ $student->guardian_phone }}</div>
                    </div>
                </div>
                @empty
                <div class="text-center py-8 text-xs text-slate-400 space-y-2">
                    <div>{{ __('institution.dashboard.no_students_in_year', ['year' => $activeYear?->name ?? '']) }}</div>
                    <div>
                        <a href="{{ route('institution.academic-years') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 text-emerald-700 font-bold hover:bg-emerald-100 transition border border-emerald-200">
                            <i class="fa-solid fa-user-plus text-[10px]"></i>
                            <span>{{ __('institution.dashboard.enroll_students') }}</span>
                        </a>
                    </div>
                </div>
                @endforelse
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
