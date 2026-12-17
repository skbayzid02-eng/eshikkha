@extends('layouts.institution')

@section('page_title', 'বার্ষিক শিক্ষাপঞ্জি ও ছুটি ব্যবস্থাপনা (School Calendar & Holidays)')

@section('content')
@php
    $typeBadgeMap = [
        'government_holiday' => 'bg-rose-50 text-rose-700 border-rose-200',
        'institution_holiday' => 'bg-amber-50 text-amber-700 border-amber-200',
        'academic_calendar' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        'special_event' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
    ];
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    eventModal: false,
    eventType: 'government_holiday',
    startDate: '{{ $selectedYear }}-{{ now()->format('m-d') }}',
    endDate: '{{ $selectedYear }}-{{ now()->format('m-d') }}',

    openEventModal(type = 'government_holiday') {
        this.eventType = type;
        this.eventModal = true;
    },

    get calculatedDays() {
        if (!this.startDate || !this.endDate) return 1;
        const s = new Date(this.startDate);
        const e = new Date(this.endDate);
        if (isNaN(s) || isNaN(e) || e < s) return 1;
        return Math.floor((e - s) / (1000 * 60 * 60 * 24)) + 1;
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
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-rose-600 to-orange-500 text-white flex items-center justify-center text-xl shadow-md shadow-rose-500/20 shrink-0">
                <i class="fa-solid fa-calendar-days"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">বার্ষিক শিক্ষাপঞ্জি ও ছুটি ব্যবস্থাপনা (School Calendar)</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold font-mono bg-rose-50 text-rose-700 border border-rose-200">
                        {{ $selectedYear }} সাল
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">সরকারি ছুটি, প্রতিষ্ঠানের নিজস্ব ছুটি, বার্ষিক শিক্ষাপঞ্জি, বিশেষ অনুষ্ঠান এবং অফিসিয়াল ছুটির নোটিশ</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('institution.calendar') }}" class="inline-flex items-center">
                <input type="hidden" name="tab" :value="activeTab">
                <select name="year" onchange="this.form.submit()" class="text-xs font-bold rounded-xl border border-slate-200 px-3 py-2.5 bg-slate-50">
                    @foreach($availableYears as $yr)
                        <option value="{{ $yr }}" @selected($selectedYear === (int)$yr)>{{ $yr }} সাল</option>
                    @endforeach
                </select>
            </form>

            <form method="POST" action="{{ route('institution.calendar.load-bd-holidays') }}" class="inline">
                @csrf
                <input type="hidden" name="year" value="{{ $selectedYear }}">
                <button type="submit" class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-flag text-xs"></i>
                    <span>সরকারি ছুটি লোড ({{ $selectedYear }})</span>
                </button>
            </form>

            <button type="button" @click="openEventModal('government_holiday')"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-plus text-xs"></i>
                <span>+ নতুন ছুটি / অনুষ্ঠান</span>
            </button>

            <a href="{{ route('institution.calendar.print', ['mode' => 'annual', 'year' => $selectedYear]) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>শিক্ষাপঞ্জি প্রিন্ট</span>
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- KPI SUMMARY CARDS                                              -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>সরকারি ছুটি</span>
                <i class="fa-solid fa-landmark-flag text-rose-600"></i>
            </div>
            <div class="text-2xl font-black text-rose-700 mt-1.5">{{ $stats['govt_holidays_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট দিন: <strong>{{ $stats['govt_holidays_days'] }}</strong> দিন</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>প্রতিষ্ঠানের নিজস্ব ছুটি</span>
                <i class="fa-solid fa-school-circle-xmark text-amber-600"></i>
            </div>
            <div class="text-2xl font-black text-amber-600 mt-1.5">{{ $stats['inst_holidays_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট দিন: <strong>{{ $stats['inst_holidays_days'] }}</strong> দিন (মোট বন্ধ: {{ $stats['total_closed_days'] }})</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>বিশেষ অনুষ্ঠান ও পঞ্জিকা</span>
                <i class="fa-solid fa-star text-emerald-600"></i>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-1.5">{{ $stats['special_events_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট ইভেন্ট: <strong>{{ $events->count() }}</strong> টি</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>প্রকাশিত ছুটির নোটিশ</span>
                <i class="fa-solid fa-bullhorn text-indigo-600"></i>
            </div>
            <div class="text-2xl font-black text-indigo-700 mt-1.5">{{ $stats['published_notices_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মূল নোটিশ বোর্ডে প্রকাশিত</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- NAVIGATION TABS & SEARCH                                       -->
    <!-- ============================================================== -->
    <div class="bg-white rounded-2xl border border-slate-200 p-2 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="activeTab = 'calendar'"
                    :class="activeTab === 'calendar' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-calendar-week"></i>
                <span>বার্ষিক শিক্ষাপঞ্জি ({{ $events->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'holidays'"
                    :class="activeTab === 'holidays' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-umbrella-beach"></i>
                <span>সরকারি ও নিজস্ব ছুটি ({{ $holidays->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'events'"
                    :class="activeTab === 'events' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-champagne-glasses"></i>
                <span>বিশেষ অনুষ্ঠান ({{ $specialEvents->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'notices'"
                    :class="activeTab === 'notices' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-bell"></i>
                <span>ছুটির নোটিশ ({{ $noticeEvents->count() }})</span>
            </button>
        </div>

        <div class="relative w-full lg:w-64">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
            <input type="text" x-model="searchQuery" placeholder="ছুটি বা অনুষ্ঠান খুঁজুন..."
                   class="w-full pl-8 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:border-emerald-500 focus:ring-emerald-500">
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: ANNUAL ACADEMIC CALENDAR (বার্ষিক শিক্ষাপঞ্জি)          -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'calendar'" x-cloak class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($eventsByMonth as $mNum => $monthData)
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex flex-col gap-3">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                <h4 class="text-sm font-black text-slate-900">{{ $monthData['name'] }} {{ $selectedYear }}</h4>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">{{ $monthData['items']->count() }} টি</span>
            </div>
            <div class="space-y-2 text-xs flex-1">
                @forelse($monthData['items'] as $ev)
                <div x-show="matchesSearch(@js($ev->title.' '.$ev->eventTypeLabel()))" class="p-2.5 rounded-xl border {{ $typeBadgeMap[$ev->event_type] ?? 'bg-slate-50 border-slate-200' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="font-bold leading-snug">{{ $ev->title }}</div>
                        <span class="font-mono text-[10px] font-bold whitespace-nowrap">
                            {{ $ev->start_date->format('d M') }}@if(!$ev->start_date->equalTo($ev->end_date))–{{ $ev->end_date->format('d M') }}@endif
                        </span>
                    </div>
                    <div class="text-[10px] opacity-80 mt-0.5 flex items-center justify-between">
                        <span>{{ $ev->eventTypeLabel() }} ({{ $ev->days_count }} দিন)</span>
                        @if($ev->is_school_closed)
                            <span class="font-bold">বন্ধ</span>
                        @endif
                    </div>
                </div>
                @empty
                <div class="text-[11px] text-slate-400 py-3 text-center">এই মাসে কোনো ছুটি বা ইভেন্ট নেই</div>
                @endforelse
            </div>
        </div>
        @endforeach
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: GOVERNMENT & INSTITUTION HOLIDAYS (সরকারি ও নিজস্ব ছুটি) -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'holidays'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">সরকারি ও প্রতিষ্ঠানের নিজস্ব ছুটির তালিকা ({{ $selectedYear }})</h3>
                <p class="text-xs text-slate-500">যেকোনো ছুটি থেকে এক ক্লিকে অফিসিয়াল ছুটির নোটিশ প্রকাশ ও প্রিন্ট করুন</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="openEventModal('government_holiday')" class="px-3 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white">+ সরকারি ছুটি</button>
                <button type="button" @click="openEventModal('institution_holiday')" class="px-3 py-2 rounded-xl text-xs font-bold bg-amber-600 hover:bg-amber-700 text-white">+ নিজস্ব ছুটি</button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">তারিখ ও দিন</th>
                        <th class="px-4 py-3 font-bold">ছুটির শিরোনাম</th>
                        <th class="px-4 py-3 font-bold">ধরন</th>
                        <th class="px-4 py-3 font-bold">নোটিশ অবস্থা</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($holidays as $h)
                    <tr x-show="matchesSearch(@js($h->title.' '.$h->description))" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3 whitespace-nowrap">
                            <div class="font-bold text-slate-900">{{ $h->start_date->format('d M, Y') }} @if(!$h->start_date->equalTo($h->end_date)) – {{ $h->end_date->format('d M, Y') }} @endif</div>
                            <div class="text-[11px] text-indigo-700 font-bold">{{ $h->days_count }} দিন</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $h->title }}</div>
                            @if($h->description) <div class="text-[11px] text-slate-500">{{ $h->description }}</div> @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $typeBadgeMap[$h->event_type] ?? '' }}">{{ $h->eventTypeLabel() }}</span>
                        </td>
                        <td class="px-4 py-3">
                            @if($h->notice_id)
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"><i class="fa-solid fa-check mr-1"></i>নোটিশ প্রকাশিত</span>
                            @else
                                <span class="text-slate-400">অপ্রকাশিত</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                @if(!$h->notice_id)
                                <form method="POST" action="{{ route('institution.calendar.publish-notice', $h) }}">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold">নোটিশ প্রকাশ</button>
                                </form>
                                @endif
                                <a href="{{ route('institution.calendar.print', ['mode' => 'notice', 'event_id' => $h->id]) }}" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold" title="ছুটির নোটিশ প্রিন্ট">
                                    <i class="fa-solid fa-print"></i>
                                </a>
                                <form method="POST" action="{{ route('institution.calendar.destroy', $h) }}" onsubmit="return confirm('এই ছুটিটি মুছে ফেলবেন?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2 py-1.5 rounded-lg text-rose-600 hover:bg-rose-50 font-bold"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-slate-400">কোনো ছুটি যুক্ত করা হয়নি। উপরের <strong>সরকারি ছুটি লোড</strong> অথবা <strong>+ নতুন ছুটি</strong> বাটন ব্যবহার করুন।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: SPECIAL EVENTS & ACADEMIC MILESTONES (বিশেষ অনুষ্ঠান)   -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'events'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">বিশেষ অনুষ্ঠান ও শিক্ষাপঞ্জি কার্যক্রম ({{ $selectedYear }})</h3>
                <p class="text-xs text-slate-500">বার্ষিক ক্রীড়া, পুরস্কার বিতরণী, অভিভাবক সমাবেশ, সাংস্কৃতিক অনুষ্ঠান ও পরীক্ষা সময়সূচি</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="openEventModal('special_event')" class="px-3 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white">+ বিশেষ অনুষ্ঠান</button>
                <button type="button" @click="openEventModal('academic_calendar')" class="px-3 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white">+ শিক্ষাপঞ্জি ইভেন্ট</button>
            </div>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($specialEvents as $ev)
            <div x-show="matchesSearch(@js($ev->title.' '.$ev->description))" class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-50/70">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $typeBadgeMap[$ev->event_type] ?? '' }}">{{ $ev->eventTypeLabel() }}</span>
                        <span class="font-bold text-slate-900 text-sm">{{ $ev->title }}</span>
                        <span class="text-xs text-slate-500">({{ $ev->audienceLabel() }})</span>
                    </div>
                    <div class="text-xs text-slate-600 mt-1">
                        <i class="fa-regular fa-calendar mr-1 text-slate-400"></i>
                        {{ $ev->start_date->format('d M, Y') }} @if(!$ev->start_date->equalTo($ev->end_date)) – {{ $ev->end_date->format('d M, Y') }} @endif
                        ({{ $ev->days_count }} দিন)
                        @if($ev->description) &bull; {{ $ev->description }} @endif
                    </div>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    @if(!$ev->notice_id)
                    <form method="POST" action="{{ route('institution.calendar.publish-notice', $ev) }}">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white">নোটিশ প্রকাশ</button>
                    </form>
                    @endif
                    <a href="{{ route('institution.calendar.print', ['mode' => 'notice', 'event_id' => $ev->id]) }}" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
                        <i class="fa-solid fa-print"></i>
                    </a>
                    <form method="POST" action="{{ route('institution.calendar.destroy', $ev) }}" onsubmit="return confirm('এই ইভেন্টটি মুছে ফেলবেন?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-2 py-1.5 rounded-lg text-rose-600 hover:bg-rose-50 text-xs font-bold"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </div>
            </div>
            @empty
            <div class="p-10 text-center text-slate-400 text-xs">কোনো বিশেষ অনুষ্ঠান বা শিক্ষাপঞ্জি ইভেন্ট যুক্ত করা হয়নি।</div>
            @endforelse
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: HOLIDAY NOTICES (ছুটির নোটিশ)                          -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'notices'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @forelse($noticeEvents as $ne)
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between gap-3">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $typeBadgeMap[$ne->event_type] ?? '' }}">{{ $ne->eventTypeLabel() }}</span>
                    <span class="text-[11px] text-slate-500">প্রকাশ: {{ $ne->notice_published_at?->format('d M, Y') }}</span>
                </div>
                <h4 class="text-base font-black text-slate-900 mt-2">{{ $ne->notice?->title ?? $ne->title }}</h4>
                <p class="text-xs text-slate-600 mt-2 whitespace-pre-line">{{ $ne->notice?->content ?? $ne->description }}</p>
            </div>
            <div class="flex items-center justify-between pt-3 border-t border-slate-100 text-xs">
                <span class="text-slate-500">তারিখ: <strong>{{ $ne->start_date->format('d M Y') }}</strong> ({{ $ne->days_count }} দিন)</span>
                <a href="{{ route('institution.calendar.print', ['mode' => 'notice', 'event_id' => $ne->id]) }}" target="_blank"
                   class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">
                    <i class="fa-solid fa-print mr-1"></i>অফিসিয়াল নোটিশ প্রিন্ট
                </a>
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-400 text-xs">
            কোনো ছুটির নোটিশ এখনো প্রকাশিত হয়নি। ছুটি বা অনুষ্ঠান তালিকা থেকে <strong>নোটিশ প্রকাশ</strong> বাটনে ক্লিক করুন।
        </div>
        @endforelse
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: NEW HOLIDAY / EVENT                                     -->
    <!-- ============================================================== -->
    <div x-show="eventModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="eventModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <h3 class="text-lg font-black text-slate-900 mb-4">নতুন ছুটি / অনুষ্ঠান যুক্ত করুন</h3>
            <form method="POST" action="{{ route('institution.calendar.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">শিরোনাম *</label>
                    <input type="text" name="title" required placeholder="যেমন: পবিত্র ঈদুল ফিতরের ছুটি / বার্ষিক ক্রীড়া প্রতিযোগিতা" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ধরন *</label>
                        <select name="event_type" x-model="eventType" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\SchoolCalendarEvent::EVENT_TYPES as $tKey => $tLabel)
                                <option value="{{ $tKey }}">{{ $tLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">প্রযোজ্য (Audience) *</label>
                        <select name="audience" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\SchoolCalendarEvent::AUDIENCES as $aKey => $aLabel)
                                <option value="{{ $aKey }}">{{ $aLabel }}</option>
                            @endforeach
                        </select>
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
                        <div class="rounded-xl border border-rose-200 bg-rose-50 text-rose-800 font-black px-3 py-2 text-center" x-text="calculatedDays + ' দিন'"></div>
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">বিবরণ / নির্দেশনা</label>
                    <textarea name="description" rows="2" placeholder="ছুটি বা অনুষ্ঠানের বিস্তারিত নির্দেশনা..." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>
                <div class="space-y-1.5">
                    <label class="inline-flex items-center gap-2 font-semibold text-slate-700 block">
                        <input type="checkbox" name="is_school_closed" value="1" :checked="eventType === 'government_holiday' || eventType === 'institution_holiday'" class="rounded text-rose-600">
                        <span>এই সময়ে শ্রেণি কার্যক্রম বন্ধ থাকবে</span>
                    </label>
                    <label class="inline-flex items-center gap-2 font-semibold text-slate-700 block">
                        <input type="checkbox" name="publish_notice" value="1" class="rounded text-emerald-600">
                        <span>সাথে সাথে প্রতিষ্ঠানের মূল নোটিশ বোর্ডে ছুটির নোটিশ প্রকাশ করুন</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="eventModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
