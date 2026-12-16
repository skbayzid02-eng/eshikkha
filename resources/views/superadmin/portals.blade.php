@extends('layouts.superadmin')

@section('title', 'সকল পোর্টাল পরিদর্শন — প্রতিষ্ঠান, শিক্ষক ও স্টুডেন্ট')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950/60 p-6 rounded-3xl border border-slate-800 shadow-xl flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/10 text-emerald-400 text-xs font-semibold mb-2 border border-emerald-500/20">
                <i class="fa-solid fa-crown"></i>
                <span>সুপার অ্যাডমিন সরাসরি অ্যাক্সেস (পাসওয়ার্ড ছাড়াই)</span>
            </div>
            <h1 class="text-2xl font-extrabold text-white">প্রতিষ্ঠান, শিক্ষক ও স্টুডেন্ট পোর্টাল পরিদর্শন</h1>
            <p class="text-xs text-slate-400 mt-1">
                যেকোনো শিক্ষা প্রতিষ্ঠান প্যানেল, শিক্ষক অ্যাপ বা স্টুডেন্ট অ্যাপের সকল তথ্য এক ক্লিকেই পাসওয়ার্ড ছাড়া দেখুন।
            </p>
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('super-admin.portals') }}" class="bg-slate-950 p-4 rounded-2xl border border-slate-800 grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
        <div>
            <label class="block text-slate-400 font-semibold mb-1">প্রতিষ্ঠান ফিল্টার</label>
            <select name="institution_id" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:outline-none focus:border-emerald-500">
                <option value="">সকল শিক্ষা প্রতিষ্ঠান</option>
                @foreach($institutions as $inst)
                    <option value="{{ $inst->id }}" {{ $institutionId === $inst->id ? 'selected' : '' }}>
                        {{ $inst->name }} (#{{ $inst->code }})
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-slate-400 font-semibold mb-1">অনুসন্ধান (নাম / রোল / আইডি / ইমেইল)</label>
            <input type="text" name="search" value="{{ $search }}" placeholder="শিক্ষক বা শিক্ষার্থীর নাম লিখুন..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:outline-none focus:border-emerald-500">
        </div>
        <div class="flex items-end gap-2">
            <button type="submit" class="flex-1 bg-emerald-600 hover:bg-emerald-500 text-white font-bold py-2 rounded-xl transition">খুঁজুন</button>
            <a href="{{ route('super-admin.portals') }}" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold transition">রিসেট</a>
        </div>
    </form>

    <!-- Institutions Quick Entry -->
    <div class="bg-slate-950 rounded-2xl border border-slate-800 p-5">
        <h2 class="text-sm font-bold text-white mb-3 flex items-center gap-2">
            <i class="fa-solid fa-building-columns text-emerald-400"></i>
            <span>শিক্ষা প্রতিষ্ঠান প্যানেলসমূহ ({{ $institutions->count() }})</span>
        </h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($institutions as $inst)
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-3.5 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="font-bold text-xs text-white truncate">{{ $inst->name }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5 font-mono">#{{ $inst->code }} • {{ $inst->teachers_count }} শিক্ষক • {{ $inst->students_count }} শিক্ষার্থী</div>
                </div>
                <a href="{{ route('super-admin.institutions.impersonate', $inst->id) }}" class="px-3 py-1.5 rounded-lg bg-emerald-600/20 hover:bg-emerald-600 text-emerald-300 hover:text-white border border-emerald-500/30 text-[11px] font-bold flex-shrink-0 transition">
                    প্যানেলে ঢুকুন
                </a>
            </div>
            @endforeach
        </div>
    </div>

    <!-- Teachers & Students Split Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Teachers App Access -->
        <div class="bg-slate-950 rounded-2xl border border-slate-800 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-chalkboard-user text-teal-400"></i>
                    <span>শিক্ষক অ্যাপ ভিউ ({{ $teachers->count() }})</span>
                </h2>
                <span class="text-[11px] text-slate-400">পাসওয়ার্ড ছাড়া প্রবেশ</span>
            </div>
            <div class="divide-y divide-slate-800 max-h-[520px] overflow-y-auto">
                @forelse($teachers as $teacher)
                <div class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-900/60 transition">
                    <div class="min-w-0">
                        <div class="font-bold text-xs text-white truncate">{{ $teacher->name }}</div>
                        <div class="text-[11px] text-slate-400 truncate">{{ $teacher->designation ?? 'শিক্ষক' }} • {{ $teacher->institution?->name }}</div>
                        <div class="text-[10px] text-slate-500 font-mono">{{ $teacher->email ?? $teacher->phone }}</div>
                    </div>
                    <a href="{{ route('super-admin.teachers.inspect', $teacher->id) }}" class="px-3 py-1.5 rounded-lg bg-teal-600/20 hover:bg-teal-600 text-teal-300 hover:text-white border border-teal-500/30 text-[11px] font-bold flex-shrink-0 transition">
                        <i class="fa-solid fa-eye mr-1"></i>শিক্ষক অ্যাপ দেখুন
                    </a>
                </div>
                @empty
                <div class="p-8 text-center text-xs text-slate-500">কোনো শিক্ষক পাওয়া যায়নি।</div>
                @endforelse
            </div>
        </div>

        <!-- Students App Access -->
        <div class="bg-slate-950 rounded-2xl border border-slate-800 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-user-graduate text-indigo-400"></i>
                    <span>স্টুডেন্ট অ্যাপ ভিউ ({{ $students->count() }})</span>
                </h2>
                <span class="text-[11px] text-slate-400">পাসওয়ার্ড ছাড়া প্রবেশ</span>
            </div>
            <div class="divide-y divide-slate-800 max-h-[520px] overflow-y-auto">
                @forelse($students as $student)
                <div class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-900/60 transition">
                    <div class="min-w-0">
                        <div class="font-bold text-xs text-white truncate">{{ $student->name }} <span class="text-indigo-400 font-mono">(রোল #{{ $student->roll_number }})</span></div>
                        <div class="text-[11px] text-slate-400 truncate">{{ $student->academicClass?->name ?? 'শ্রেণি' }}{{ $student->section ? ' • ' . $student->section->name : '' }} — {{ $student->institution?->name }}</div>
                        <div class="text-[10px] text-slate-500 font-mono">{{ $student->admission_number }}</div>
                    </div>
                    <a href="{{ route('super-admin.students.inspect', $student->id) }}" class="px-3 py-1.5 rounded-lg bg-indigo-600/20 hover:bg-indigo-600 text-indigo-300 hover:text-white border border-indigo-500/30 text-[11px] font-bold flex-shrink-0 transition">
                        <i class="fa-solid fa-eye mr-1"></i>স্টুডেন্ট অ্যাপ দেখুন
                    </a>
                </div>
                @empty
                <div class="p-8 text-center text-xs text-slate-500">কোনো শিক্ষার্থী পাওয়া যায়নি।</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
