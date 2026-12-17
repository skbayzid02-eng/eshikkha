@extends('layouts.superadmin')

@section('title', 'Activity & Monitoring Center')
@section('page-title', 'অ্যাক্টিভিটি ও মনিটরিং সেন্টার')

@section('content')
<div class="space-y-6">
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-cyan-950/50 border border-slate-800 rounded-2xl p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 text-xs font-semibold px-3 py-1 rounded-full bg-cyan-500/15 text-cyan-300 border border-cyan-500/30 mb-2">
                <i class="fa-solid fa-wave-square"></i>
                <span>Live Platform Telemetry &amp; Audit Trail</span>
            </div>
            <h1 class="text-2xl font-bold text-white">Activity &amp; Monitoring Center</h1>
            <p class="text-sm text-slate-400 mt-1">
                কোন প্রতিষ্ঠান কখন সক্রিয় হয়েছে, নতুন শিক্ষক ও শিক্ষার্থী যুক্ত হওয়ার হিসাব, প্রতিষ্ঠানের লাইভ কার্যক্রম এবং কোন অ্যাডমিন কী পরিবর্তন করেছেন তার সম্পূর্ণ ইতিহাস এক জায়গায় পর্যবেক্ষণ করুন।
            </p>
        </div>

        <!-- Timeframe Quick Selector -->
        <div class="flex flex-wrap items-center gap-1.5 bg-slate-950/90 border border-slate-800 p-1.5 rounded-xl shrink-0">
            @php
                $dayOptions = [
                    '1' => 'আজ',
                    '7' => '৭ দিন',
                    '30' => '৩০ দিন',
                    '90' => '৯০ দিন',
                    'all' => 'সর্বমোট',
                ];
            @endphp
            @foreach($dayOptions as $dayKey => $dayLabel)
            <a
                href="{{ route('super-admin.monitoring', array_merge(request()->query(), ['days' => $dayKey])) }}"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $days === $dayKey ? 'bg-emerald-600 text-white' : 'text-slate-400 hover:text-white' }}"
            >
                {{ $dayLabel }}
            </a>
            @endforeach
        </div>
    </div>

    <!-- Executive KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>সক্রিয় প্রতিষ্ঠান</span>
                <i class="fa-solid fa-building-columns text-emerald-400"></i>
            </div>
            <div class="text-2xl font-bold text-white mt-1.5">{{ $summaryStats['active_institutions'] }}</div>
            <div class="text-[11px] text-emerald-400 mt-1">৩০ দিনে সক্রিয়: {{ $summaryStats['recently_activated_30d'] }}টি</div>
        </div>

        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>নতুন শিক্ষার্থী যুক্ত</span>
                <i class="fa-solid fa-user-graduate text-indigo-400"></i>
            </div>
            <div class="text-2xl font-bold text-indigo-300 mt-1.5">+{{ $growthStats['students_30d'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1">আজ: {{ $growthStats['students_today'] }} • ৭ দিন: {{ $growthStats['students_7d'] }} • মোট: {{ $growthStats['students_total'] }}</div>
        </div>

        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>নতুন শিক্ষক যুক্ত</span>
                <i class="fa-solid fa-chalkboard-user text-teal-400"></i>
            </div>
            <div class="text-2xl font-bold text-teal-300 mt-1.5">+{{ $growthStats['teachers_30d'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1">আজ: {{ $growthStats['teachers_today'] }} • ৭ দিন: {{ $growthStats['teachers_7d'] }} • মোট: {{ $growthStats['teachers_total'] }}</div>
        </div>

        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>অ্যাডমিন পরিবর্তন লগ</span>
                <i class="fa-solid fa-user-shield text-sky-400"></i>
            </div>
            <div class="text-2xl font-bold text-sky-300 mt-1.5">{{ $summaryStats['admin_changes_count'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1">আজকের মোট ইভেন্ট: {{ $summaryStats['logs_today'] }}টি</div>
        </div>

        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>সংরক্ষিত ইতিহাস</span>
                <i class="fa-solid fa-clock-rotate-left text-amber-400"></i>
            </div>
            <div class="text-2xl font-bold text-amber-300 mt-1.5">{{ $summaryStats['total_logs'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1">সকল গুরুত্বপূর্ণ অ্যাকশন</div>
        </div>
    </div>

    <!-- Section Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-800 pb-3">
        @php
            $tabs = [
                'overview' => ['label' => 'সকল ওভারভিউ', 'icon' => 'fa-layer-group'],
                'audit' => ['label' => 'অ্যাডমিন পরিবর্তন ও ইতিহাস', 'icon' => 'fa-clock-rotate-left'],
                'institutions' => ['label' => 'প্রতিষ্ঠান সক্রিয়তা ও কার্যক্রম', 'icon' => 'fa-building-circle-check'],
                'growth' => ['label' => 'নতুন শিক্ষক ও শিক্ষার্থী', 'icon' => 'fa-chart-line'],
            ];
        @endphp
        @foreach($tabs as $tabKey => $tabMeta)
        <a
            href="{{ route('super-admin.monitoring', array_merge(request()->query(), ['tab' => $tabKey])) }}"
            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold transition {{ $tab === $tabKey ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/20' : 'bg-slate-950 text-slate-400 hover:text-white border border-slate-800' }}"
        >
            <i class="fa-solid {{ $tabMeta['icon'] }}"></i>
            <span>{{ $tabMeta['label'] }}</span>
        </a>
        @endforeach
    </div>

    <!-- 1. Institution Activation Timeline & Live Activity Monitor -->
    @if($tab === 'overview' || $tab === 'institutions')
    <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-building-circle-check text-emerald-400"></i>
                    <span>প্রতিষ্ঠান সক্রিয় হওয়ার সময় ও লাইভ কার্যক্রম পর্যবেক্ষণ</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">কোন প্রতিষ্ঠান কখন সক্রিয় হয়েছে এবং নির্বাচিত সময়ে তাদের শিক্ষক, শিক্ষার্থী, হাজিরা, রিপোর্ট, ফি ও নোটিশ কার্যক্রম।</p>
            </div>
            <span class="text-xs px-3 py-1 rounded-full bg-slate-900 border border-slate-800 text-slate-300">
                মোট {{ $institutionActivities->count() }}টি প্রতিষ্ঠান
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-900/90 text-slate-400 border-b border-slate-800">
                    <tr>
                        <th class="px-4 py-3 font-semibold">শিক্ষা প্রতিষ্ঠান</th>
                        <th class="px-3 py-3 font-semibold">স্ট্যাটাস ও সক্রিয় হওয়ার সময়</th>
                        <th class="px-3 py-3 font-semibold text-center">শিক্ষার্থী (নতুন)</th>
                        <th class="px-3 py-3 font-semibold text-center">শিক্ষক (নতুন)</th>
                        <th class="px-3 py-3 font-semibold text-center">হাজিরা / রিপোর্ট</th>
                        <th class="px-3 py-3 font-semibold text-center">ফি / নোটিশ</th>
                        <th class="px-3 py-3 font-semibold">সর্বশেষ কার্যক্রম</th>
                        <th class="px-4 py-3 font-semibold text-right">পর্যবেক্ষণ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @forelse($institutionActivities as $inst)
                    @php
                        $activatedAt = $inst->activated_at ?? ($inst->status === 'active' ? $inst->created_at : null);
                        $activityScore = $inst->new_students_period_count + $inst->new_teachers_period_count + $inst->recent_attendances_count + $inst->recent_reports_count + $inst->recent_fees_count + $inst->recent_notices_count + $inst->recent_logs_count;
                    @endphp
                    <tr class="hover:bg-slate-900/40 transition">
                        <td class="px-4 py-3.5">
                            <div class="font-bold text-white">{{ $inst->name }}</div>
                            <div class="text-[11px] text-slate-400 font-mono mt-0.5">
                                কোড: {{ $inst->code }} @if($inst->eiin) • EIIN: {{ $inst->eiin }} @endif • {{ $inst->district }}
                            </div>
                        </td>
                        <td class="px-3 py-3.5">
                            @if($inst->status === 'active')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                                    <i class="fa-solid fa-circle text-[6px]"></i> সক্রিয় (Active)
                                </span>
                                @if($activatedAt)
                                <div class="text-[11px] text-slate-200 mt-1 font-medium">
                                    <i class="fa-regular fa-calendar-check text-emerald-400 mr-1"></i>{{ $activatedAt->format('d M Y, h:i A') }}
                                </div>
                                <div class="text-[10px] text-slate-500">{{ $activatedAt->diffForHumans() }}</div>
                                @endif
                            @elseif($inst->status === 'pending')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-500/15 text-amber-300 border border-amber-500/30">অপেক্ষমান (Pending)</span>
                                <div class="text-[10px] text-slate-500 mt-1">আবেদন: {{ $inst->created_at->format('d M Y') }}</div>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-500/15 text-rose-300 border border-rose-500/30">{{ ucfirst($inst->status) }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-3.5 text-center">
                            <div class="font-bold text-white">{{ $inst->students_count }}</div>
                            @if($inst->new_students_period_count > 0)
                                <div class="text-[10px] font-semibold text-indigo-400">+{{ $inst->new_students_period_count }} নতুন</div>
                            @else
                                <div class="text-[10px] text-slate-500">+0 নতুন</div>
                            @endif
                        </td>
                        <td class="px-3 py-3.5 text-center">
                            <div class="font-bold text-white">{{ $inst->teachers_count }}</div>
                            @if($inst->new_teachers_period_count > 0)
                                <div class="text-[10px] font-semibold text-teal-400">+{{ $inst->new_teachers_period_count }} নতুন</div>
                            @else
                                <div class="text-[10px] text-slate-500">+0 নতুন</div>
                            @endif
                        </td>
                        <td class="px-3 py-3.5 text-center">
                            <div class="text-slate-200">হাজিরা: <span class="font-semibold text-emerald-300">{{ $inst->recent_attendances_count }}</span></div>
                            <div class="text-[10px] text-slate-400">রিপোর্ট: {{ $inst->recent_reports_count }}</div>
                        </td>
                        <td class="px-3 py-3.5 text-center">
                            <div class="text-slate-200">ফি: <span class="font-semibold text-amber-300">{{ $inst->recent_fees_count }}</span></div>
                            <div class="text-[10px] text-slate-400">নোটিশ: {{ $inst->recent_notices_count }}</div>
                        </td>
                        <td class="px-3 py-3.5">
                            @if($activityScore > 0)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">
                                    সক্রিয় ({{ $activityScore }}টি ইভেন্ট)
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-800 text-slate-400">নিষ্ক্রিয়</span>
                            @endif
                            @if($inst->activity_logs_max_created_at)
                                <div class="text-[10px] text-slate-400 mt-1">
                                    {{ \Carbon\Carbon::parse($inst->activity_logs_max_created_at)->format('d M Y, h:i A') }}
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 text-right whitespace-nowrap">
                            <a href="{{ route('super-admin.monitoring', ['tab' => 'audit', 'institution_id' => $inst->id, 'days' => $days]) }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-emerald-600 text-slate-200 hover:text-white text-[11px] font-semibold transition">
                                <i class="fa-solid fa-list-check"></i> লগ দেখুন
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-slate-500">কোনো প্রতিষ্ঠান পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <!-- 2. New Teachers & Students Growth Breakdown -->
    @if($tab === 'overview' || $tab === 'growth')
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Recently Added Students -->
        <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-user-graduate text-indigo-400"></i>
                        <span>নতুন যুক্ত হওয়া শিক্ষার্থী</span>
                    </h2>
                    <p class="text-[11px] text-slate-400 mt-0.5">আজ: {{ $growthStats['students_today'] }} • ৭ দিনে: {{ $growthStats['students_7d'] }} • ৩০ দিনে: {{ $growthStats['students_30d'] }}</p>
                </div>
                <span class="text-xs font-bold px-2.5 py-1 rounded-lg bg-indigo-500/15 text-indigo-300 border border-indigo-500/30">
                    মোট {{ $growthStats['students_total'] }}
                </span>
            </div>
            <div class="divide-y divide-slate-800/70 max-h-96 overflow-y-auto">
                @forelse($recentStudents as $student)
                <div class="px-5 py-3 flex items-center justify-between gap-3 hover:bg-slate-900/40">
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-white truncate">
                            {{ $student->name }}
                            <span class="text-[10px] font-mono text-slate-400 ml-1">রোল #{{ $student->roll_number }}</span>
                        </div>
                        <div class="text-[11px] text-slate-400 truncate mt-0.5">
                            {{ $student->institution?->name ?? 'N/A' }}
                            @if($student->academicClass) • {{ $student->academicClass->name }} @endif
                        </div>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="text-[11px] text-indigo-300 font-medium">{{ $student->created_at?->format('d M Y') }}</div>
                        <div class="text-[10px] text-slate-500">{{ $student->created_at?->diffForHumans() }}</div>
                    </div>
                </div>
                @empty
                <div class="p-8 text-center text-xs text-slate-500">নির্বাচিত সময়ে কোনো নতুন শিক্ষার্থী যুক্ত হয়নি।</div>
                @endforelse
            </div>
        </div>

        <!-- Recently Added Teachers -->
        <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-chalkboard-user text-teal-400"></i>
                        <span>নতুন যুক্ত হওয়া শিক্ষক</span>
                    </h2>
                    <p class="text-[11px] text-slate-400 mt-0.5">আজ: {{ $growthStats['teachers_today'] }} • ৭ দিনে: {{ $growthStats['teachers_7d'] }} • ৩০ দিনে: {{ $growthStats['teachers_30d'] }}</p>
                </div>
                <span class="text-xs font-bold px-2.5 py-1 rounded-lg bg-teal-500/15 text-teal-300 border border-teal-500/30">
                    মোট {{ $growthStats['teachers_total'] }}
                </span>
            </div>
            <div class="divide-y divide-slate-800/70 max-h-96 overflow-y-auto">
                @forelse($recentTeachers as $teacher)
                <div class="px-5 py-3 flex items-center justify-between gap-3 hover:bg-slate-900/40">
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-white truncate">
                            {{ $teacher->name }}
                            <span class="text-[10px] font-mono text-slate-400 ml-1">{{ $teacher->employee_id }}</span>
                        </div>
                        <div class="text-[11px] text-slate-400 truncate mt-0.5">
                            {{ $teacher->institution?->name ?? 'N/A' }} • {{ $teacher->designation }} ({{ $teacher->department }})
                        </div>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="text-[11px] text-teal-300 font-medium">{{ $teacher->created_at?->format('d M Y') }}</div>
                        <div class="text-[10px] text-slate-500">{{ $teacher->created_at?->diffForHumans() }}</div>
                    </div>
                </div>
                @empty
                <div class="p-8 text-center text-xs text-slate-500">নির্বাচিত সময়ে কোনো নতুন শিক্ষক যুক্ত হয়নি।</div>
                @endforelse
            </div>
        </div>
    </div>
    @endif

    <!-- 3. Admin Change Audit Log & Complete Action History -->
    @if($tab === 'overview' || $tab === 'audit')
    <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-clock-rotate-left text-amber-400"></i>
                        <span>শক্তিশালী Activity Log ও Audit Log (তারিখ ও সময়সহ সম্পূর্ণ ইতিহাস)</span>
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">কে লগইন করেছে, কে প্রতিষ্ঠান বন্ধ করেছে, কে তথ্য পরিবর্তন করেছে এবং কে নোটিশ পাঠিয়েছে — প্রতিটি গুরুত্বপূর্ণ কাজের তারিখ ও সময় সংরক্ষিত।</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a
                        href="{{ route('super-admin.monitoring.export', request()->query()) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600/20 hover:bg-emerald-600 text-emerald-300 hover:text-white border border-emerald-500/30 text-xs font-semibold transition"
                    >
                        <i class="fa-solid fa-file-csv"></i>
                        <span>অডিট লগ ডাউনলোড (CSV)</span>
                    </a>
                    <span class="text-xs px-3 py-1.5 rounded-xl bg-slate-900 border border-slate-800 text-slate-300 font-mono">
                        মোট {{ $activityLogs->total() }}টি রেকর্ড
                    </span>
                </div>
            </div>

            <!-- 4 Quick Audit Focus Cards -->
            @php
                $focusCards = [
                    'logins' => [
                        'label' => 'কে লগইন করেছে',
                        'sub' => 'লগইন / লগআউট ও ব্যর্থ প্রচেষ্টা',
                        'count' => $auditHighlights['logins'] ?? 0,
                        'icon' => 'fa-right-to-bracket',
                        'color' => 'text-sky-400',
                        'active' => 'bg-sky-500/15 border-sky-500 text-sky-200',
                    ],
                    'institution_closed' => [
                        'label' => 'কে প্রতিষ্ঠান বন্ধ করেছে',
                        'sub' => 'প্রতিষ্ঠান স্থগিত / বাতিল লগ',
                        'count' => $auditHighlights['institution_closed'] ?? 0,
                        'icon' => 'fa-ban',
                        'color' => 'text-rose-400',
                        'active' => 'bg-rose-500/15 border-rose-500 text-rose-200',
                    ],
                    'data_changes' => [
                        'label' => 'কে তথ্য পরিবর্তন করেছে',
                        'sub' => 'Before → After পরিবর্তন রেকর্ড',
                        'count' => $auditHighlights['data_changes'] ?? 0,
                        'icon' => 'fa-pen-to-square',
                        'color' => 'text-amber-400',
                        'active' => 'bg-amber-500/15 border-amber-500 text-amber-200',
                    ],
                    'notices' => [
                        'label' => 'কে নোটিশ পাঠিয়েছে',
                        'sub' => 'জাতীয় ও প্রতিষ্ঠান নোটিশ লগ',
                        'count' => $auditHighlights['notices'] ?? 0,
                        'icon' => 'fa-bullhorn',
                        'color' => 'text-cyan-400',
                        'active' => 'bg-cyan-500/15 border-cyan-500 text-cyan-200',
                    ],
                ];
            @endphp
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 mt-4">
                @foreach($focusCards as $focusKey => $card)
                <a
                    href="{{ route('super-admin.monitoring', array_merge(request()->query(), ['tab' => 'audit', 'audit_focus' => $auditFocus === $focusKey ? 'all' : $focusKey])) }}"
                    class="p-3 rounded-xl border transition flex items-center justify-between gap-2 {{ $auditFocus === $focusKey ? $card['active'] : 'bg-slate-900/70 border-slate-800 hover:border-slate-700 text-slate-300' }}"
                >
                    <div class="min-w-0">
                        <div class="text-xs font-bold flex items-center gap-1.5">
                            <i class="fa-solid {{ $card['icon'] }} {{ $card['color'] }}"></i>
                            <span class="truncate">{{ $card['label'] }}</span>
                        </div>
                        <div class="text-[10px] text-slate-400 mt-0.5 truncate">{{ $card['sub'] }}</div>
                    </div>
                    <span class="text-base font-extrabold font-mono shrink-0">{{ $card['count'] }}</span>
                </a>
                @endforeach
            </div>

            <!-- Audit Filter Form -->
            <form method="GET" action="{{ route('super-admin.monitoring') }}" class="mt-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-2.5">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input type="hidden" name="days" value="{{ $days }}">
                <input type="hidden" name="audit_focus" value="{{ $auditFocus }}">

                <select name="category" class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-200 focus:border-emerald-500 focus:outline-none">
                    <option value="all" {{ $category === 'all' ? 'selected' : '' }}>সব ক্যাটাগরি</option>
                    @foreach($categoryCatalog as $catKey => $catMeta)
                    <option value="{{ $catKey }}" {{ $category === $catKey ? 'selected' : '' }}>{{ $catMeta['label'] }}</option>
                    @endforeach
                </select>

                <select name="actor_id" class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-200 focus:border-emerald-500 focus:outline-none">
                    <option value="">সব অ্যাডমিন / ব্যবহারকারী</option>
                    @foreach($adminActors as $actor)
                    <option value="{{ $actor->id }}" {{ $actorId === $actor->id ? 'selected' : '' }}>
                        {{ $actor->name }} ({{ $actor->adminRoleBadgeLabel() }})
                    </option>
                    @endforeach
                </select>

                <select name="institution_id" class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-200 focus:border-emerald-500 focus:outline-none">
                    <option value="">সব শিক্ষা প্রতিষ্ঠান</option>
                    @foreach($institutionsList as $instItem)
                    <option value="{{ $instItem->id }}" {{ $institutionId === $instItem->id ? 'selected' : '' }}>
                        {{ $instItem->name }} ({{ $instItem->code }})
                    </option>
                    @endforeach
                </select>

                <input
                    type="date"
                    name="from_date"
                    value="{{ $fromDate }}"
                    title="শুরুর তারিখ"
                    class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:outline-none"
                >

                <input
                    type="date"
                    name="to_date"
                    value="{{ $toDate }}"
                    title="শেষের তারিখ"
                    class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:outline-none"
                >

                <input
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="বিবরণ, অ্যাডমিন, অ্যাকশন বা IP..."
                    class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none"
                >

                <div class="flex gap-2">
                    <button type="submit" class="flex-1 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold cursor-pointer">
                        ফিল্টার
                    </button>
                    <a href="{{ route('super-admin.monitoring', ['tab' => $tab]) }}" class="px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold">
                        রিসেট
                    </a>
                </div>
            </form>
        </div>

        <div class="divide-y divide-slate-800/70">
            @forelse($activityLogs as $log)
            <div class="px-5 py-4 hover:bg-slate-900/40 transition">
                <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-3">
                    <div class="flex items-start gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl border flex items-center justify-center shrink-0 mt-0.5 {{ $log->categoryBadgeClass() }}">
                            <i class="fa-solid {{ $log->categoryIcon() }} text-xs"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-bold text-white">{{ $log->actor_name }}</span>
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-slate-800 text-slate-300">
                                    {{ $log->actorRoleLabel() }}
                                </span>
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full border {{ $log->categoryBadgeClass() }}">
                                    {{ $log->categoryLabel() }}
                                </span>
                                <span class="text-[10px] font-mono px-2 py-0.5 rounded bg-slate-900 text-slate-400 border border-slate-800">
                                    {{ $log->action }}
                                </span>
                                @if($log->institution)
                                <span class="text-[10px] px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-300 border border-emerald-500/20">
                                    <i class="fa-solid fa-school mr-1"></i>{{ $log->institution->name }} ({{ $log->institution->code }})
                                </span>
                                @endif
                            </div>

                            <p class="text-xs text-slate-200 mt-1.5 leading-relaxed">{{ $log->description }}</p>

                            @if(is_array($log->changes) && count($log->changes) > 0)
                            <div class="flex flex-wrap gap-1.5 mt-2">
                                @foreach($log->changes as $changeKey => $changeVal)
                                <div class="text-[10px] font-mono px-2 py-1 rounded-lg bg-slate-900 border border-slate-800 text-slate-300">
                                    <span class="text-slate-500">{{ $changeKey }}:</span>
                                    @if(is_array($changeVal) && array_key_exists('from', $changeVal) && array_key_exists('to', $changeVal))
                                        <span class="text-rose-300">{{ is_array($changeVal['from']) ? implode(', ', $changeVal['from']) : (is_bool($changeVal['from']) ? ($changeVal['from'] ? 'true' : 'false') : (string) $changeVal['from']) }}</span>
                                        <span class="text-slate-500 mx-1">→</span>
                                        <span class="text-emerald-300">{{ is_array($changeVal['to']) ? implode(', ', $changeVal['to']) : (is_bool($changeVal['to']) ? ($changeVal['to'] ? 'true' : 'false') : (string) $changeVal['to']) }}</span>
                                    @elseif(is_array($changeVal))
                                        <span class="text-cyan-300">{{ implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $changeVal)) }}</span>
                                    @elseif(is_bool($changeVal))
                                        <span class="text-cyan-300">{{ $changeVal ? 'true' : 'false' }}</span>
                                    @else
                                        <span class="text-cyan-300">{{ (string) $changeVal }}</span>
                                    @endif
                                </div>
                                @endforeach
                            </div>
                            @endif
                        </div>
                    </div>

                    <div class="text-right shrink-0 text-[11px] text-slate-400">
                        <div class="text-slate-200 font-mono font-medium">{{ $log->created_at?->format('d M Y, h:i:s A') }}</div>
                        <div class="text-[10px] text-slate-500">{{ $log->created_at?->diffForHumans() }}</div>
                        @if($log->ip_address)
                        <div class="text-[10px] font-mono text-slate-500 mt-0.5">IP: {{ $log->ip_address }}</div>
                        @endif
                    </div>
                </div>
            </div>
            @empty
            <div class="p-10 text-center text-slate-500 text-xs">
                <i class="fa-solid fa-clock-rotate-left text-2xl text-slate-700 mb-2 block"></i>
                কোনো অ্যাক্টিভিটি লগ পাওয়া যায়নি। অ্যাডমিন বা প্রতিষ্ঠানের যেকোনো গুরুত্বপূর্ণ পরিবর্তন এখানে স্বয়ংক্রিয়ভাবে সংরক্ষিত হবে।
            </div>
            @endforelse
        </div>

        @if($activityLogs->hasPages())
        <div class="px-5 py-4 border-t border-slate-800">
            {{ $activityLogs->links() }}
        </div>
        @endif
    </div>
    @endif
</div>
@endsection
