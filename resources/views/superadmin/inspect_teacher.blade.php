@extends('layouts.superadmin')

@section('title', $teacher->name . ' — শিক্ষক অ্যাপ ভিউ')

@section('content')
<div class="space-y-6">
    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-3 text-xs text-slate-400 mb-2">
                <a href="{{ route('super-admin.portals') }}" class="hover:text-white"><i class="fa-solid fa-arrow-left mr-1"></i> পোর্টাল পরিদর্শন</a>
                <span>•</span>
                @if($teacher->institution)
                <a href="{{ route('super-admin.institutions.show', $teacher->institution->id) }}" class="hover:text-white">{{ $teacher->institution->name }}</a>
                @endif
            </div>
            <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full bg-teal-500/15 text-teal-300 border border-teal-500/30 text-[11px] font-bold mb-1.5">
                <i class="fa-solid fa-chalkboard-user"></i> সুপার অ্যাডমিন — শিক্ষক অ্যাপ লাইভ ভিউ
            </div>
            <div class="flex items-center gap-3.5 mt-1">
                <div class="w-14 h-14 rounded-2xl bg-slate-800 border-2 border-teal-500/50 overflow-hidden flex items-center justify-center text-white font-bold text-lg shrink-0">
                    @if($teacher->photo_url)
                    <img src="{{ $teacher->photo_url }}" alt="{{ $teacher->name }}" class="w-full h-full object-cover">
                    @else
                    <span>{{ mb_substr($teacher->name, 0, 1) }}</span>
                    @endif
                </div>
                <div>
                    <h1 class="text-2xl font-extrabold text-white">{{ $teacher->name }}</h1>
                    <p class="text-xs text-slate-400 mt-0.5">
                        {{ $teacher->designation ?? 'সহকারী শিক্ষক' }} • {{ $teacher->department ?? 'সাধারণ বিভাগ' }} • আইডি: <span class="font-mono text-teal-300">{{ $teacher->employee_id ?? 'EMP-' . $teacher->id }}</span>
                    </p>
                </div>
            </div>
        </div>

        @if($teacher->institution)
        <a href="{{ route('super-admin.institutions.impersonate', $teacher->institution->id) }}" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold flex items-center gap-2 shadow-lg shadow-emerald-600/25 transition">
            <i class="fa-solid fa-building-columns"></i>
            <span>প্রতিষ্ঠান প্যানেলে প্রবেশ করুন</span>
        </a>
        @endif
    </div>

    <!-- Teacher Info & Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">যোগাযোগ</div>
            <div class="text-white font-semibold mt-1">{{ $teacher->phone ?? 'N/A' }}</div>
            <div class="text-slate-400 font-mono text-[11px] truncate">{{ $teacher->email ?? 'N/A' }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">ক্লাস রুটিন</div>
            <div class="text-2xl font-bold font-mono text-teal-400 mt-1">{{ $routines->count() }}</div>
            <div class="text-slate-500 text-[11px]">নির্ধারিত ক্লাস পিরিয়ড</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">ক্লাস রিপোর্ট ও হোমওয়ার্ক</div>
            <div class="text-2xl font-bold font-mono text-cyan-400 mt-1">{{ $classReports->count() }} / {{ $homeworks->count() }}</div>
            <div class="text-slate-500 text-[11px]">সাম্প্রতিক রেকর্ড</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">বেতন ও পে-রোল</div>
            <div class="text-2xl font-bold font-mono text-emerald-400 mt-1">
                ৳ {{ number_format($teacher->salaryStructure?->gross_salary ?? 0) }}
            </div>
            <div class="text-slate-500 text-[11px]">{{ $payrolls->count() }} মাসের পে-রোল</div>
        </div>
    </div>

    <!-- Class Routine & Reports -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <h2 class="text-sm font-bold text-white mb-3 flex items-center gap-2">
                <i class="fa-solid fa-calendar-days text-teal-400"></i>
                <span>ক্লাস রুটিন</span>
            </h2>
            <div class="space-y-2 text-xs">
                @forelse($routines as $rt)
                <div class="bg-slate-900 p-3 rounded-xl border border-slate-800 flex items-center justify-between">
                    <div>
                        <div class="font-bold text-white">{{ $rt->subject }}</div>
                        <div class="text-[11px] text-slate-400">{{ $rt->day_of_week }} • পিরিয়ড {{ $rt->period_number }} • {{ $rt->academicClass?->name }} {{ $rt->section ? '(' . $rt->section->name . ')' : '' }}</div>
                    </div>
                    <div class="text-[11px] font-mono text-teal-300">{{ $rt->start_time }} - {{ $rt->end_time }}</div>
                </div>
                @empty
                <div class="text-slate-500 py-6 text-center">কোনো রুটিন পাওয়া যায়নি।</div>
                @endforelse
            </div>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <h2 class="text-sm font-bold text-white mb-3 flex items-center gap-2">
                <i class="fa-solid fa-book-open text-cyan-400"></i>
                <span>সাম্প্রতিক ক্লাস রিপোর্ট</span>
            </h2>
            <div class="space-y-2 text-xs">
                @forelse($classReports as $rep)
                <div class="bg-slate-900 p-3 rounded-xl border border-slate-800">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-white">{{ $rep->subject_name }} ({{ $rep->academicClass?->name }})</span>
                        <span class="text-[11px] font-mono text-slate-400">{{ $rep->date?->format('Y-m-d') ?? $rep->date }}</span>
                    </div>
                    @if($rep->topics_covered)
                    <div class="text-[11px] text-slate-300 mt-1">{{ $rep->topics_covered }}</div>
                    @endif
                </div>
                @empty
                <div class="text-slate-500 py-6 text-center">কোনো ক্লাস রিপোর্ট নেই।</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Payroll, Leaves & Attendance -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 text-xs">
        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <h2 class="text-sm font-bold text-white mb-3"><i class="fa-solid fa-money-check-dollar text-emerald-400 mr-1.5"></i>পে-রোল ইতিহাস</h2>
            <div class="space-y-2">
                @forelse($payrolls as $pay)
                <div class="bg-slate-900 p-3 rounded-xl border border-slate-800 flex items-center justify-between">
                    <div>
                        <div class="font-bold text-white">{{ $pay->month_label ?? $pay->payroll_month }}</div>
                        <div class="text-[11px] text-slate-400">{{ ucfirst($pay->status ?? 'pending') }}</div>
                    </div>
                    <span class="font-mono font-bold text-emerald-400">৳ {{ number_format($pay->net_salary ?? 0) }}</span>
                </div>
                @empty
                <div class="text-slate-500 py-4 text-center">কোনো পে-রোল রেকর্ড নেই।</div>
                @endforelse
            </div>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <h2 class="text-sm font-bold text-white mb-3"><i class="fa-solid fa-calendar-check text-amber-400 mr-1.5"></i>নিজস্ব হাজিরা ও ছুটি</h2>
            <div class="space-y-2">
                @forelse($myAttendances as $att)
                <div class="bg-slate-900 p-2.5 rounded-xl border border-slate-800 flex items-center justify-between">
                    <span class="font-mono text-slate-300">{{ $att->date }}</span>
                    <span class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 font-bold uppercase text-[10px]">{{ $att->status }}</span>
                </div>
                @empty
                <div class="text-slate-500 py-2 text-center">কোনো ব্যক্তিগত হাজিরা নেই।</div>
                @endforelse
                @if($leaves->isNotEmpty())
                <div class="pt-2 border-t border-slate-800 font-bold text-slate-300">ছুটির আবেদন ({{ $leaves->count() }})</div>
                @foreach($leaves as $lv)
                <div class="bg-slate-900 p-2.5 rounded-xl border border-slate-800">
                    <div class="font-bold text-white">{{ $lv->title }}</div>
                    <div class="text-[11px] text-slate-400">{{ $lv->start_date }} → {{ $lv->end_date }} • {{ $lv->status }}</div>
                </div>
                @endforeach
                @endif
            </div>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <h2 class="text-sm font-bold text-white mb-3"><i class="fa-solid fa-envelope text-indigo-400 mr-1.5"></i>অফিশিয়াল বার্তা</h2>
            <div class="space-y-2">
                @forelse($messages as $msg)
                <div class="bg-slate-900 p-3 rounded-xl border border-slate-800">
                    <div class="font-bold text-white">{{ $msg->title ?? $msg->subject ?? 'বার্তা' }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">{{ $msg->message ?? $msg->body }}</div>
                </div>
                @empty
                <div class="text-slate-500 py-4 text-center">কোনো বার্তা নেই।</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
