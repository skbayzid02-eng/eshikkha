@extends('layouts.superadmin')

@section('title', 'গ্লোবাল সার্চ (Global Search)')

@section('content')
<div class="space-y-6">
    <!-- Hero Search Panel -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950/50 p-6 rounded-3xl border border-slate-800 shadow-xl space-y-4">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/10 text-emerald-400 text-xs font-semibold mb-2 border border-emerald-500/20">
                <i class="fa-solid fa-magnifying-glass"></i>
                <span>সর্বজনীন গ্লোবাল সার্চ সিস্টেম</span>
            </div>
            <h1 class="text-2xl font-extrabold text-white">প্রতিষ্ঠান, শিক্ষক, শিক্ষার্থী ও অভিভাবক খুঁজুন</h1>
            <p class="text-xs text-slate-400 mt-1">
                নাম, ইমেইল, মোবাইল নম্বর, <strong>EIIN</strong>, <strong>Institution Code</strong> অথবা <strong>User ID</strong> দিয়ে পুরো প্ল্যাটফর্ম থেকে তাৎক্ষণিক খুঁজুন।
            </p>
        </div>

        <form method="GET" action="{{ route('super-admin.search') }}" class="flex flex-col sm:flex-row gap-3">
            <input type="hidden" name="scope" value="{{ $scope }}">
            <div class="relative flex-1">
                <i class="fa-solid fa-magnifying-glass text-slate-400 absolute left-4 top-1/2 -translate-y-1/2"></i>
                <input
                    type="text"
                    name="q"
                    value="{{ $query }}"
                    autofocus
                    placeholder="যেমন: DRMC-101, 108252, UID #5, শিক্ষক/শিক্ষার্থী/অভিভাবকের নাম বা ফোন..."
                    class="w-full bg-slate-950 border border-slate-700 focus:border-emerald-500 rounded-2xl pl-11 pr-4 py-3 text-sm text-white placeholder-slate-500 focus:outline-none"
                >
            </div>
            <button type="submit" class="px-6 py-3 rounded-2xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm flex items-center justify-center gap-2 shadow-lg shadow-emerald-600/25 transition">
                <i class="fa-solid fa-magnifying-glass"></i>
                <span>খুঁজুন</span>
            </button>
        </form>

        <!-- Scope Filter Tabs -->
        <div class="flex flex-wrap items-center gap-2 pt-1 text-xs">
            @php
                $scopes = [
                    'all' => ['label' => 'সবগুলো', 'count' => $counts['total'], 'icon' => 'fa-layer-group'],
                    'institutions' => ['label' => 'প্রতিষ্ঠান', 'count' => $counts['institutions'], 'icon' => 'fa-building-columns'],
                    'teachers' => ['label' => 'শিক্ষক', 'count' => $counts['teachers'], 'icon' => 'fa-chalkboard-user'],
                    'students' => ['label' => 'শিক্ষার্থী', 'count' => $counts['students'], 'icon' => 'fa-user-graduate'],
                    'guardians' => ['label' => 'অভিভাবক', 'count' => $counts['guardians'], 'icon' => 'fa-people-roof'],
                ];
            @endphp
            @foreach($scopes as $key => $meta)
                <a
                    href="{{ route('super-admin.search', ['q' => $query, 'scope' => $key]) }}"
                    class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-xl font-semibold border transition {{ $scope === $key ? 'bg-emerald-600 text-white border-emerald-500 shadow-md shadow-emerald-600/25' : 'bg-slate-950 text-slate-300 border-slate-800 hover:border-slate-700' }}"
                >
                    <i class="fa-solid {{ $meta['icon'] }}"></i>
                    <span>{{ $meta['label'] }}</span>
                    @if($query !== '')
                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono {{ $scope === $key ? 'bg-emerald-700 text-white' : 'bg-slate-800 text-slate-400' }}">
                            {{ $meta['count'] }}
                        </span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>

    @if($query === '')
        <div class="bg-slate-950 rounded-2xl border border-slate-800 p-10 text-center space-y-3">
            <div class="mx-auto w-14 h-14 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center text-2xl">
                <i class="fa-solid fa-compass"></i>
            </div>
            <h2 class="text-base font-bold text-white">অনুসন্ধান শুরু করুন</h2>
            <p class="text-xs text-slate-400 max-w-lg mx-auto">
                উপরের সার্চ বক্সে যেকোনো প্রতিষ্ঠানের নাম, EIIN নম্বর, Institution Code, User ID (যেমন <code class="text-emerald-400 font-mono">1</code> বা <code class="text-emerald-400 font-mono">#5</code>), শিক্ষক, শিক্ষার্থী অথবা অভিভাবকের নাম/ইমেইল/ফোন নম্বর লিখুন।
            </p>
        </div>
    @else
        <!-- Direct User ID Match Highlight -->
        @if($matchedUsers->isNotEmpty())
        <div class="bg-slate-950 rounded-2xl border border-emerald-500/40 p-5 space-y-3">
            <h2 class="text-sm font-bold text-emerald-400 flex items-center gap-2">
                <i class="fa-solid fa-id-badge"></i>
                <span>সরাসরি User ID ম্যাচ</span>
            </h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                @foreach($matchedUsers as $u)
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-4 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-bold text-white truncate">
                            {{ $u->name }}
                            <span class="font-mono text-emerald-400 ml-1">UID #{{ $u->id }}</span>
                        </div>
                        <div class="text-[11px] text-slate-400 font-mono truncate">{{ $u->email }} • {{ $u->phone ?? 'N/A' }}</div>
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-[10px]">
                            <span class="px-2 py-0.5 rounded bg-slate-800 text-slate-200 uppercase font-bold">{{ $u->role }}</span>
                            @if($u->institution)
                                <span class="text-slate-400">{{ $u->institution->name }} (#{{ $u->institution->code }})</span>
                            @endif
                        </div>
                    </div>
                    <div class="flex flex-col gap-1.5 flex-shrink-0">
                        @if($u->teacher)
                            <a href="{{ route('super-admin.teachers.inspect', $u->teacher->id) }}" class="px-3 py-1.5 rounded-lg bg-teal-600/20 hover:bg-teal-600 text-teal-300 hover:text-white border border-teal-500/30 font-bold text-center transition">শিক্ষক অ্যাপ</a>
                        @elseif($u->student)
                            <a href="{{ route('super-admin.students.inspect', $u->student->id) }}" class="px-3 py-1.5 rounded-lg bg-indigo-600/20 hover:bg-indigo-600 text-indigo-300 hover:text-white border border-indigo-500/30 font-bold text-center transition">স্টুডেন্ট অ্যাপ</a>
                        @elseif($u->institution)
                            <a href="{{ route('super-admin.institutions.show', $u->institution->id) }}" class="px-3 py-1.5 rounded-lg bg-emerald-600/20 hover:bg-emerald-600 text-emerald-300 hover:text-white border border-emerald-500/30 font-bold text-center transition">প্রতিষ্ঠান দেখুন</a>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endif

        @if($counts['total'] === 0 && $matchedUsers->isEmpty())
            <div class="bg-slate-950 rounded-2xl border border-slate-800 p-10 text-center space-y-2">
                <i class="fa-regular fa-face-meh text-3xl text-slate-600"></i>
                <h2 class="text-base font-bold text-white">"{{ $query }}" এর কোনো তথ্য পাওয়া যায়নি</h2>
                <p class="text-xs text-slate-400">সঠিক নাম, EIIN নম্বর, Institution Code বা User ID দিয়ে আবার চেষ্টা করুন।</p>
            </div>
        @endif

        <!-- 1. Institutions Results -->
        @if($institutions->isNotEmpty())
        <div class="bg-slate-950 rounded-2xl border border-slate-800 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-building-columns text-emerald-400"></i>
                    <span>শিক্ষা প্রতিষ্ঠান ({{ $counts['institutions'] }})</span>
                </h2>
            </div>
            <div class="divide-y divide-slate-800 text-xs">
                @foreach($institutions as $inst)
                <div class="px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-900/60 transition">
                    <div class="min-w-0">
                        <div class="font-bold text-sm text-white">{{ $inst->name }}</div>
                        <div class="text-[11px] text-slate-400 font-mono mt-0.5">
                            Code: <span class="text-emerald-400 font-bold">{{ $inst->code }}</span>
                            • EIIN: <span class="text-white">{{ $inst->eiin ?? 'N/A' }}</span>
                            • {{ $inst->district }}, {{ $inst->division }}
                        </div>
                        <div class="text-[11px] text-slate-500 mt-0.5">
                            শিক্ষার্থী: {{ $inst->students_count }} • শিক্ষক: {{ $inst->teachers_count }} • স্টুডেন্ট অ্যাপ: {{ $inst->student_app_enabled ? 'চালু' : 'বন্ধ' }}
                        </div>
                    </div>
                    <div class="flex items-center gap-2 flex-shrink-0">
                        <a href="{{ route('super-admin.institutions.impersonate', $inst->id) }}" class="px-3 py-1.5 rounded-lg bg-emerald-600/20 hover:bg-emerald-600 text-emerald-300 hover:text-white border border-emerald-500/30 font-bold transition">
                            <i class="fa-solid fa-arrow-right-to-bracket mr-1"></i> প্যানেল প্রবেশ
                        </a>
                        <a href="{{ route('super-admin.institutions.show', $inst->id) }}" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 font-semibold transition">
                            বিস্তারিত
                        </a>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endif

        <!-- 2. Teachers Results -->
        @if($teachers->isNotEmpty())
        <div class="bg-slate-950 rounded-2xl border border-slate-800 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-chalkboard-user text-teal-400"></i>
                    <span>শিক্ষক ({{ $counts['teachers'] }})</span>
                </h2>
            </div>
            <div class="divide-y divide-slate-800 text-xs">
                @foreach($teachers as $teacher)
                <div class="px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-900/60 transition">
                    <div class="min-w-0">
                        <div class="font-bold text-sm text-white">
                            {{ $teacher->name }}
                            @if($teacher->user_id)
                                <span class="text-[11px] font-mono text-teal-400 ml-1">UID #{{ $teacher->user_id }}</span>
                            @endif
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            {{ $teacher->designation ?? 'শিক্ষক' }} • {{ $teacher->department ?? 'সাধারণ' }} • EMP: <span class="font-mono text-slate-300">{{ $teacher->employee_id ?? 'N/A' }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                            {{ $teacher->institution?->name }} (Code: {{ $teacher->institution?->code ?? 'N/A' }} • EIIN: {{ $teacher->institution?->eiin ?? 'N/A' }}) • {{ $teacher->email ?? $teacher->phone }}
                        </div>
                    </div>
                    <a href="{{ route('super-admin.teachers.inspect', $teacher->id) }}" class="px-3.5 py-1.5 rounded-lg bg-teal-600/20 hover:bg-teal-600 text-teal-300 hover:text-white border border-teal-500/30 font-bold flex-shrink-0 transition">
                        <i class="fa-solid fa-eye mr-1"></i> শিক্ষক অ্যাপ দেখুন
                    </a>
                </div>
                @endforeach
            </div>
        </div>
        @endif

        <!-- 3. Students Results -->
        @if($students->isNotEmpty())
        <div class="bg-slate-950 rounded-2xl border border-slate-800 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-user-graduate text-indigo-400"></i>
                    <span>শিক্ষার্থী ({{ $counts['students'] }})</span>
                </h2>
            </div>
            <div class="divide-y divide-slate-800 text-xs">
                @foreach($students as $student)
                <div class="px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-900/60 transition">
                    <div class="min-w-0">
                        <div class="font-bold text-sm text-white">
                            {{ $student->name }}
                            <span class="font-mono text-indigo-400 ml-1">রোল #{{ $student->roll_number }}</span>
                            @if($student->user_id)
                                <span class="text-[11px] font-mono text-emerald-400 ml-1">UID #{{ $student->user_id }}</span>
                            @endif
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            {{ $student->academicClass?->name ?? 'শ্রেণি' }}{{ $student->section ? ' (' . $student->section->name . ')' : '' }} • ভর্তি আইডি: <span class="font-mono text-slate-300">{{ $student->admission_number }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                            {{ $student->institution?->name }} (Code: {{ $student->institution?->code ?? 'N/A' }} • EIIN: {{ $student->institution?->eiin ?? 'N/A' }})
                        </div>
                    </div>
                    <a href="{{ route('super-admin.students.inspect', $student->id) }}" class="px-3.5 py-1.5 rounded-lg bg-indigo-600/20 hover:bg-indigo-600 text-indigo-300 hover:text-white border border-indigo-500/30 font-bold flex-shrink-0 transition">
                        <i class="fa-solid fa-eye mr-1"></i> স্টুডেন্ট অ্যাপ দেখুন
                    </a>
                </div>
                @endforeach
            </div>
        </div>
        @endif

        <!-- 4. Guardians Results -->
        @if($guardians->isNotEmpty())
        <div class="bg-slate-950 rounded-2xl border border-slate-800 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-people-roof text-amber-400"></i>
                    <span>অভিভাবক ({{ $counts['guardians'] }})</span>
                </h2>
            </div>
            <div class="divide-y divide-slate-800 text-xs">
                @foreach($guardians as $guardian)
                <div class="px-5 py-4 space-y-2 hover:bg-slate-900/60 transition">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <div class="font-bold text-sm text-white">
                                {{ $guardian->name }}
                                <span class="text-[11px] font-mono text-amber-400 ml-1">UID #{{ $guardian->id }}</span>
                            </div>
                            <div class="text-[11px] text-slate-400 font-mono mt-0.5">
                                {{ $guardian->email }} • {{ $guardian->phone ?? 'N/A' }}
                            </div>
                        </div>
                        <span class="px-2.5 py-1 rounded-full bg-amber-500/15 text-amber-300 border border-amber-500/30 text-[11px] font-bold self-start">
                            যুক্ত সন্তান: {{ $guardian->children->count() }} জন
                        </span>
                    </div>

                    @if($guardian->children->isNotEmpty())
                    <div class="flex flex-wrap gap-2 pt-1">
                        @foreach($guardian->children as $child)
                        <a href="{{ route('super-admin.students.inspect', $child->id) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-900 hover:bg-indigo-600/20 border border-slate-700 hover:border-indigo-500/40 text-[11px] text-slate-200 transition">
                            <i class="fa-solid fa-user-graduate text-indigo-400"></i>
                            <span>{{ $child->name }}</span>
                            <span class="font-mono text-slate-400">({{ $child->institution?->code }})</span>
                        </a>
                        @endforeach
                    </div>
                    @endif
                </div>
                @endforeach
            </div>
        </div>
        @endif
    @endif
</div>
@endsection
