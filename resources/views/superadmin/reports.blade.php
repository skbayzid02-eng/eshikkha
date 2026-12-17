@extends('layouts.superadmin')

@section('title', 'National Statistics & Reports')
@section('page-title', 'জাতীয় পরিসংখ্যান ও রিপোর্ট')

@section('content')
@php
    $summary = $report['summary'];
    $filters = $report['filters'];
    $exportParams = array_filter([
        'year' => $filters['year'],
        'month' => $filters['month'],
        'division' => $filters['division'],
        'ownership_type' => $filters['ownership_type'],
        'type' => $filters['type'],
    ], fn ($v) => $v !== null && $v !== '');
@endphp

<div class="space-y-6" x-data="{ activeSection: 'all', districtSearch: '' }">
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950/60 border border-slate-800 rounded-2xl p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 text-xs font-semibold px-3 py-1 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 mb-2">
                <i class="fa-solid fa-chart-line"></i>
                <span>National Education Analytics &amp; Official Reports</span>
            </div>
            <h1 class="text-2xl font-bold text-white">National Statistics &amp; Reports</h1>
            <p class="text-sm text-slate-400 mt-1">
                সারাদেশের মোট প্রতিষ্ঠান, শিক্ষার্থী ও শিক্ষকের পরিসংখ্যান, বিভাগ ও জেলাভিত্তিক হিসাব, সরকারি ও বেসরকারি বিভাজন, মাসিক ও বার্ষিক রিপোর্ট এবং Excel/PDF ডাউনলোড।
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a
                href="{{ route('super-admin.reports.export.excel', $exportParams) }}"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold text-xs shadow-lg shadow-emerald-600/20 transition"
            >
                <i class="fa-solid fa-file-excel text-sm"></i>
                <span>Excel ডাউনলোড (.xls)</span>
            </a>

            <a
                href="{{ route('super-admin.reports.export.pdf', array_merge($exportParams, ['autoprint' => 1])) }}"
                target="_blank"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-semibold text-xs shadow-lg shadow-rose-600/20 transition"
            >
                <i class="fa-solid fa-file-pdf text-sm"></i>
                <span>PDF ডাউনলোড / প্রিন্ট</span>
            </a>
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('super-admin.reports') }}" class="bg-slate-950 border border-slate-800 rounded-2xl p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs">
        <select name="year" class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
            @foreach($report['available_years'] as $yr)
                <option value="{{ $yr }}" {{ (int) $filters['year'] === (int) $yr ? 'selected' : '' }}>রিপোর্ট বছর: {{ $yr }}</option>
            @endforeach
        </select>

        <select name="month" class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
            @foreach(\App\Services\NationalStatisticsService::BENGALI_MONTHS as $mNum => $mLabel)
                <option value="{{ $mNum }}" {{ (int) $filters['month'] === (int) $mNum ? 'selected' : '' }}>মাস: {{ $mLabel }}</option>
            @endforeach
        </select>

        <select name="division" class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
            <option value="all">সকল বিভাগ</option>
            @foreach(\App\Services\NationalStatisticsService::BANGLADESH_DIVISIONS as $divKey => $divLabel)
                <option value="{{ $divKey }}" {{ $filters['division'] === $divKey ? 'selected' : '' }}>{{ $divLabel }} বিভাগ</option>
            @endforeach
        </select>

        <select name="ownership_type" class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
            <option value="">সরকারি ও বেসরকারি (সব)</option>
            <option value="government" {{ $filters['ownership_type'] === 'government' ? 'selected' : '' }}>শুধুমাত্র সরকারি প্রতিষ্ঠান</option>
            <option value="private" {{ $filters['ownership_type'] === 'private' ? 'selected' : '' }}>শুধুমাত্র বেসরকারি প্রতিষ্ঠান</option>
        </select>

        <select name="type" class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
            <option value="">সব ধরনের প্রতিষ্ঠান</option>
            @foreach(\App\Services\NationalStatisticsService::INSTITUTION_TYPES as $typeKey => $typeLabel)
                <option value="{{ $typeKey }}" {{ $filters['type'] === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
            @endforeach
        </select>

        <div class="flex items-center gap-2">
            <button type="submit" class="flex-1 bg-emerald-600 hover:bg-emerald-500 text-white font-semibold py-2 px-3 rounded-xl transition cursor-pointer">
                <i class="fa-solid fa-filter mr-1"></i> রিপোর্ট দেখুন
            </button>
            <a href="{{ route('super-admin.reports') }}" class="bg-slate-800 hover:bg-slate-700 text-slate-300 font-semibold py-2 px-3 rounded-xl transition" title="রিসেট">
                <i class="fa-solid fa-rotate-left"></i>
            </a>
        </div>
    </form>

    <!-- National KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-slate-950/80 border border-emerald-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>মোট প্রতিষ্ঠানের সংখ্যা</span>
                <i class="fa-solid fa-building-columns text-emerald-400"></i>
            </div>
            <div class="text-2xl font-bold text-white mt-1.5 font-mono">{{ number_format($summary['total_institutions']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">
                সক্রিয়: <span class="text-emerald-400 font-semibold">{{ $summary['active_institutions'] }}</span> • অপেক্ষমান: <span class="text-amber-300 font-semibold">{{ $summary['pending_institutions'] }}</span>
            </div>
        </div>

        <div class="bg-slate-950/80 border border-indigo-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>মোট শিক্ষার্থীর সংখ্যা</span>
                <i class="fa-solid fa-user-graduate text-indigo-400"></i>
            </div>
            <div class="text-2xl font-bold text-indigo-300 mt-1.5 font-mono">{{ number_format($summary['total_students']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">অভিভাবক অ্যাকাউন্ট: {{ number_format($summary['total_guardians']) }}</div>
        </div>

        <div class="bg-slate-950/80 border border-teal-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>মোট শিক্ষকের সংখ্যা</span>
                <i class="fa-solid fa-chalkboard-user text-teal-400"></i>
            </div>
            <div class="text-2xl font-bold text-teal-300 mt-1.5 font-mono">{{ number_format($summary['total_teachers']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">নিবন্ধিত শিক্ষক</div>
        </div>

        <div class="bg-slate-950/80 border border-cyan-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>সরকারি প্রতিষ্ঠান</span>
                <i class="fa-solid fa-landmark text-cyan-400"></i>
            </div>
            <div class="text-2xl font-bold text-cyan-300 mt-1.5 font-mono">
                {{ number_format($summary['government']['institutions']) }}
                <span class="text-xs font-normal text-slate-400">({{ $summary['government']['share_percent'] }}%)</span>
            </div>
            <div class="text-[11px] text-slate-400 mt-1">শিক্ষার্থী: {{ number_format($summary['government']['students']) }} • শিক্ষক: {{ number_format($summary['government']['teachers']) }}</div>
        </div>

        <div class="bg-slate-950/80 border border-amber-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>বেসরকারি প্রতিষ্ঠান</span>
                <i class="fa-solid fa-school text-amber-400"></i>
            </div>
            <div class="text-2xl font-bold text-amber-300 mt-1.5 font-mono">
                {{ number_format($summary['private']['institutions']) }}
                <span class="text-xs font-normal text-slate-400">({{ $summary['private']['share_percent'] }}%)</span>
            </div>
            <div class="text-[11px] text-slate-400 mt-1">শিক্ষার্থী: {{ number_format($summary['private']['students']) }} • শিক্ষক: {{ number_format($summary['private']['teachers']) }}</div>
        </div>
    </div>

    <!-- Section Navigation Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-800 pb-3 text-xs">
        <button type="button" @click="activeSection = 'all'" :class="activeSection === 'all' ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-950 text-slate-300 border-slate-800 hover:text-white'" class="px-4 py-2 rounded-xl font-semibold border transition cursor-pointer">
            <i class="fa-solid fa-table-cells-large mr-1.5"></i> সব রিপোর্ট একসাথে
        </button>
        <button type="button" @click="activeSection = 'ownership'" :class="activeSection === 'ownership' ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-950 text-slate-300 border-slate-800 hover:text-white'" class="px-4 py-2 rounded-xl font-semibold border transition cursor-pointer">
            <i class="fa-solid fa-landmark mr-1.5"></i> সরকারি ও বেসরকারি হিসাব
        </button>
        <button type="button" @click="activeSection = 'division'" :class="activeSection === 'division' ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-950 text-slate-300 border-slate-800 hover:text-white'" class="px-4 py-2 rounded-xl font-semibold border transition cursor-pointer">
            <i class="fa-solid fa-map mr-1.5"></i> বিভাগভিত্তিক হিসাব
        </button>
        <button type="button" @click="activeSection = 'district'" :class="activeSection === 'district' ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-950 text-slate-300 border-slate-800 hover:text-white'" class="px-4 py-2 rounded-xl font-semibold border transition cursor-pointer">
            <i class="fa-solid fa-location-dot mr-1.5"></i> জেলাভিত্তিক হিসাব
        </button>
        <button type="button" @click="activeSection = 'periodic'" :class="activeSection === 'periodic' ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-950 text-slate-300 border-slate-800 hover:text-white'" class="px-4 py-2 rounded-xl font-semibold border transition cursor-pointer">
            <i class="fa-solid fa-calendar-days mr-1.5"></i> মাসিক ও বার্ষিক রিপোর্ট
        </button>
    </div>

    <!-- 1. Government vs Private Breakdown -->
    <div x-show="activeSection === 'all' || activeSection === 'ownership'" class="bg-slate-950 border border-slate-800 rounded-2xl p-6 shadow-lg space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-landmark text-emerald-400"></i>
                    <span>সরকারি ও বেসরকারি প্রতিষ্ঠানের হিসাব</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">প্রতিষ্ঠানের মালিকানা ও ধরনভিত্তিক (স্কুল, কলেজ, মাদ্রাসা, বিশ্ববিদ্যালয়) পূর্ণাঙ্গ বিভাজন।</p>
            </div>
        </div>

        <!-- Split Bar -->
        <div class="space-y-2">
            <div class="flex items-center justify-between text-xs font-semibold">
                <span class="text-cyan-300">সরকারি: {{ $summary['government']['institutions'] }}টি ({{ $summary['government']['share_percent'] }}%)</span>
                <span class="text-amber-300">বেসরকারি: {{ $summary['private']['institutions'] }}টি ({{ $summary['private']['share_percent'] }}%)</span>
            </div>
            <div class="w-full h-3 rounded-full bg-slate-800 overflow-hidden flex">
                <div class="h-full bg-gradient-to-r from-cyan-500 to-emerald-500" style="width: {{ $summary['government']['share_percent'] }}%"></div>
                <div class="h-full bg-gradient-to-r from-amber-500 to-orange-500" style="width: {{ $summary['private']['share_percent'] }}%"></div>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-900 text-slate-400 uppercase text-[11px] border-b border-slate-800">
                        <th class="px-4 py-3">প্রতিষ্ঠানের ধরন</th>
                        <th class="px-4 py-3 text-right">সরকারি</th>
                        <th class="px-4 py-3 text-right">বেসরকারি</th>
                        <th class="px-4 py-3 text-right">মোট প্রতিষ্ঠান</th>
                        <th class="px-4 py-3 text-right">মোট শিক্ষার্থী</th>
                        <th class="px-4 py-3 text-right">মোট শিক্ষক</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/80">
                    @foreach($report['ownership_by_type'] as $row)
                    <tr class="hover:bg-slate-900/60">
                        <td class="px-4 py-3 font-semibold text-white">{{ $row['label'] }}</td>
                        <td class="px-4 py-3 text-right font-mono text-cyan-300">{{ number_format($row['government']) }}</td>
                        <td class="px-4 py-3 text-right font-mono text-amber-300">{{ number_format($row['private']) }}</td>
                        <td class="px-4 py-3 text-right font-mono font-bold text-white">{{ number_format($row['total']) }}</td>
                        <td class="px-4 py-3 text-right font-mono text-indigo-300">{{ number_format($row['students']) }}</td>
                        <td class="px-4 py-3 text-right font-mono text-teal-300">{{ number_format($row['teachers']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- 2. Division-wise & District-wise Grid -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
        <!-- Division-wise Breakdown -->
        <div x-show="activeSection === 'all' || activeSection === 'division'" :class="activeSection === 'division' ? 'xl:col-span-12' : 'xl:col-span-6'" class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden shadow-lg">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-map text-emerald-400"></i>
                    <span>বিভাগভিত্তিক প্রতিষ্ঠানের হিসাব</span>
                </h2>
                <span class="text-xs text-slate-400 font-mono">{{ count($report['division_breakdown']) }}টি বিভাগ</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-900 text-slate-400 uppercase text-[11px] border-b border-slate-800">
                            <th class="px-4 py-3">বিভাগ</th>
                            <th class="px-4 py-3 text-right">মোট</th>
                            <th class="px-4 py-3 text-right">সরকারি</th>
                            <th class="px-4 py-3 text-right">বেসরকারি</th>
                            <th class="px-4 py-3 text-right">শিক্ষার্থী</th>
                            <th class="px-4 py-3 text-right">শিক্ষক</th>
                            <th class="px-4 py-3">অংশ (%)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @foreach($report['division_breakdown'] as $div)
                        <tr class="hover:bg-slate-900/60">
                            <td class="px-4 py-3 font-semibold text-white">
                                {{ $div['label'] }}
                                <span class="text-[10px] text-slate-500 font-mono block">{{ $div['division'] }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-bold text-emerald-400">{{ number_format($div['total']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-cyan-300">{{ number_format($div['government']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-amber-300">{{ number_format($div['private']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-indigo-300">{{ number_format($div['students']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-teal-300">{{ number_format($div['teachers']) }}</td>
                            <td class="px-4 py-3 min-w-[110px]">
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 h-1.5 rounded-full bg-slate-800 overflow-hidden">
                                        <div class="h-full bg-emerald-500 rounded-full" style="width: {{ min($div['share_percent'], 100) }}%"></div>
                                    </div>
                                    <span class="font-mono text-[10px] text-slate-300 w-9 text-right">{{ $div['share_percent'] }}%</span>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- District-wise Breakdown -->
        <div x-show="activeSection === 'all' || activeSection === 'district'" :class="activeSection === 'district' ? 'xl:col-span-12' : 'xl:col-span-6'" class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden shadow-lg">
            <div class="px-5 py-4 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-location-dot text-emerald-400"></i>
                    <span>জেলাভিত্তিক প্রতিষ্ঠানের হিসাব</span>
                </h2>
                <input
                    type="text"
                    x-model="districtSearch"
                    placeholder="জেলা খুঁজুন..."
                    class="bg-slate-900 border border-slate-700 rounded-lg px-3 py-1.5 text-xs text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none w-44"
                >
            </div>

            <div class="overflow-x-auto max-h-[430px] overflow-y-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 bg-slate-900 z-10">
                        <tr class="text-slate-400 uppercase text-[11px] border-b border-slate-800">
                            <th class="px-4 py-3">জেলা ও বিভাগ</th>
                            <th class="px-4 py-3 text-right">মোট</th>
                            <th class="px-4 py-3 text-right">সরকারি</th>
                            <th class="px-4 py-3 text-right">বেসরকারি</th>
                            <th class="px-4 py-3 text-right">শিক্ষার্থী</th>
                            <th class="px-4 py-3 text-right">শিক্ষক</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @forelse($report['district_breakdown'] as $dist)
                        <tr
                            class="hover:bg-slate-900/60"
                            x-show="!districtSearch || @js(strtolower($dist['district'].' '.$dist['division'].' '.$dist['division_label'])).includes(districtSearch.toLowerCase())"
                        >
                            <td class="px-4 py-3">
                                <div class="font-semibold text-white">{{ $dist['district'] }}</div>
                                <div class="text-[10px] text-slate-500">{{ $dist['division_label'] }} বিভাগ</div>
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-bold text-emerald-400">{{ number_format($dist['total']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-cyan-300">{{ number_format($dist['government']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-amber-300">{{ number_format($dist['private']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-indigo-300">{{ number_format($dist['students']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-teal-300">{{ number_format($dist['teachers']) }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="px-6 py-8 text-center text-slate-500">কোনো জেলার তথ্য পাওয়া যায়নি।</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 3. Monthly & Annual Reports -->
    <div x-show="activeSection === 'all' || activeSection === 'periodic'" class="space-y-6">
        <!-- Selected Month Highlight -->
        @php $mSum = $report['selected_month_summary']; @endphp
        <div class="bg-slate-950 border border-emerald-500/30 rounded-2xl p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-calendar-check text-emerald-400"></i>
                    <span>নির্বাচিত মাসের সারসংক্ষেপ: {{ $filters['month_label'] }} {{ $filters['year'] }}</span>
                </h2>
                <span class="text-[11px] text-slate-400 font-mono">Monthly Snapshot</span>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 text-xs">
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
                    <div class="text-slate-400">নতুন প্রতিষ্ঠান</div>
                    <div class="text-lg font-bold font-mono text-emerald-400 mt-1">{{ number_format($mSum['institutions_added']) }}</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
                    <div class="text-slate-400">নতুন শিক্ষার্থী</div>
                    <div class="text-lg font-bold font-mono text-indigo-300 mt-1">{{ number_format($mSum['students_added']) }}</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
                    <div class="text-slate-400">নতুন শিক্ষক</div>
                    <div class="text-lg font-bold font-mono text-teal-300 mt-1">{{ number_format($mSum['teachers_added']) }}</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
                    <div class="text-slate-400">মাসিক আয় (৳)</div>
                    <div class="text-lg font-bold font-mono text-cyan-300 mt-1">৳{{ number_format($mSum['verified_revenue']) }}</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
                    <div class="text-slate-400">গৃহীত অভিযোগ</div>
                    <div class="text-lg font-bold font-mono text-amber-300 mt-1">{{ number_format($mSum['complaints_received']) }}</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
                    <div class="text-slate-400">সমাধানকৃত অভিযোগ</div>
                    <div class="text-lg font-bold font-mono text-emerald-300 mt-1">{{ number_format($mSum['complaints_resolved']) }}</div>
                </div>
            </div>
        </div>

        <!-- 12-Month Breakdown Table -->
        <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden shadow-lg">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-calendar-days text-emerald-400"></i>
                    <span>মাসিক রিপোর্ট ({{ $filters['year'] }} — জানুয়ারি থেকে ডিসেম্বর)</span>
                </h2>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-900 text-slate-400 uppercase text-[11px] border-b border-slate-800">
                            <th class="px-4 py-3">মাস</th>
                            <th class="px-4 py-3 text-right">নতুন প্রতিষ্ঠান</th>
                            <th class="px-4 py-3 text-right">নতুন শিক্ষার্থী</th>
                            <th class="px-4 py-3 text-right">নতুন শিক্ষক</th>
                            <th class="px-4 py-3 text-right">যাচাইকৃত আয় (৳)</th>
                            <th class="px-4 py-3 text-right">অভিযোগ (গৃহীত / সমাধান)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @foreach($report['monthly_report'] as $m)
                        <tr class="hover:bg-slate-900/60 {{ (int) $m['month'] === (int) $filters['month'] ? 'bg-emerald-950/30' : '' }}">
                            <td class="px-4 py-3 font-semibold text-white">
                                {{ $m['label'] }} {{ $filters['year'] }}
                                @if((int) $m['month'] === (int) $filters['month'])
                                    <span class="ml-1.5 text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">নির্বাচিত</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-mono text-emerald-400">{{ number_format($m['institutions_added']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-indigo-300">{{ number_format($m['students_added']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-teal-300">{{ number_format($m['teachers_added']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-cyan-300">৳{{ number_format($m['verified_revenue']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-slate-300">
                                {{ $m['complaints_received'] }} / <span class="text-emerald-400">{{ $m['complaints_resolved'] }}</span>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Annual Report Table -->
        <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden shadow-lg">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-chart-column text-sky-400"></i>
                    <span>বার্ষিক রিপোর্ট (বছরভিত্তিক তুলনামূলক অগ্রগতি)</span>
                </h2>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-900 text-slate-400 uppercase text-[11px] border-b border-slate-800">
                            <th class="px-4 py-3">বছর</th>
                            <th class="px-4 py-3 text-right">নতুন প্রতিষ্ঠান</th>
                            <th class="px-4 py-3 text-right">ক্রমপুঞ্জিত মোট প্রতিষ্ঠান</th>
                            <th class="px-4 py-3 text-right">নতুন শিক্ষার্থী</th>
                            <th class="px-4 py-3 text-right">নতুন শিক্ষক</th>
                            <th class="px-4 py-3 text-right">বার্ষিক যাচাইকৃত আয় (৳)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @foreach($report['annual_report'] as $yr)
                        <tr class="hover:bg-slate-900/60 {{ (int) $yr['year'] === (int) $filters['year'] ? 'bg-sky-950/20' : '' }}">
                            <td class="px-4 py-3 font-mono font-bold text-white">{{ $yr['year'] }}</td>
                            <td class="px-4 py-3 text-right font-mono text-emerald-400">{{ number_format($yr['institutions_added']) }}</td>
                            <td class="px-4 py-3 text-right font-mono font-bold text-white">{{ number_format($yr['cumulative_institutions']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-indigo-300">{{ number_format($yr['students_added']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-teal-300">{{ number_format($yr['teachers_added']) }}</td>
                            <td class="px-4 py-3 text-right font-mono text-cyan-300">৳{{ number_format($yr['verified_revenue']) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
