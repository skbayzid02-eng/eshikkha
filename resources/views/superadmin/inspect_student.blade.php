@extends('layouts.superadmin')

@section('title', $student->name . ' — স্টুডেন্ট অ্যাপ ভিউ')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-3 text-xs text-slate-400 mb-2">
                <a href="{{ route('super-admin.portals') }}" class="hover:text-white"><i class="fa-solid fa-arrow-left mr-1"></i> পোর্টাল পরিদর্শন</a>
                <span>•</span>
                @if($student->institution)
                <a href="{{ route('super-admin.institutions.show', $student->institution->id) }}" class="hover:text-white">{{ $student->institution->name }}</a>
                @endif
            </div>
            <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full bg-indigo-500/15 text-indigo-300 border border-indigo-500/30 text-[11px] font-bold mb-1.5">
                <i class="fa-solid fa-user-graduate"></i> সুপার অ্যাডমিন — স্টুডেন্ট অ্যাপ লাইভ ভিউ
            </div>
            <h1 class="text-2xl font-extrabold text-white">{{ $student->name }}</h1>
            <p class="text-xs text-slate-400 mt-0.5">
                রোল <span class="font-mono text-indigo-300">#{{ $student->roll_number }}</span> • {{ $student->academicClass?->name ?? 'শ্রেণি' }}{{ $student->section ? ' (' . $student->section->name . ')' : '' }} • আইডি: <span class="font-mono">{{ $student->admission_number }}</span>
            </p>
        </div>

        @if($student->institution)
        <a href="{{ route('super-admin.institutions.impersonate', $student->institution->id) }}" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold flex items-center gap-2 shadow-lg shadow-emerald-600/25 transition">
            <i class="fa-solid fa-building-columns"></i>
            <span>প্রতিষ্ঠান প্যানেলে প্রবেশ করুন</span>
        </a>
        @endif
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">আজকের হাজিরা</div>
            <div class="text-xl font-bold mt-1 {{ $todayAttendance ? 'text-emerald-400' : 'text-amber-400' }}">
                {{ $todayAttendance ? strtoupper($todayAttendance->status) : 'এখনো স্ক্যান হয়নি' }}
            </div>
            <div class="text-slate-500 text-[11px] font-mono">
                {{ $todayGate?->entry_time ? 'সময়: ' . \Carbon\Carbon::parse($todayGate->entry_time)->format('h:i A') : today()->toDateString() }}
            </div>
        </div>

        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">মোট উপস্থিতির হার</div>
            <div class="text-2xl font-bold font-mono text-emerald-400 mt-1">{{ $attendanceRate }}%</div>
            <div class="text-slate-500 text-[11px]">সাম্প্রতিক {{ $attendances->count() }} কার্যদিবস</div>
        </div>

        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">অভিভাবক ও যোগাযোগ</div>
            <div class="text-white font-semibold mt-1">{{ $student->guardian_name ?? $student->father_name ?? 'N/A' }}</div>
            <div class="text-slate-400 font-mono text-[11px]">{{ $student->guardian_phone ?? 'N/A' }}</div>
        </div>

        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">ফি বকেয়া / পরিশোধিত</div>
            <div class="text-xl font-bold font-mono text-amber-400 mt-1">
                ৳ {{ number_format($fees->where('status', '!=', 'paid')->sum('amount')) }}
            </div>
            <div class="text-slate-500 text-[11px]">মোট {{ $fees->count() }} টি ফি রেকর্ড</div>
        </div>
    </div>

    <!-- Attendance & Exam Results -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <h2 class="text-sm font-bold text-white mb-3"><i class="fa-solid fa-clipboard-check text-emerald-400 mr-1.5"></i>সাম্প্রতিক হাজিরা তালিকা</h2>
            <div class="space-y-2">
                @forelse($attendances as $att)
                <div class="bg-slate-900 p-3 rounded-xl border border-slate-800 flex items-center justify-between">
                    <div>
                        <div class="font-mono font-bold text-white">{{ $att->date }}</div>
                        @if($att->remarks)
                        <div class="text-[11px] text-slate-400">{{ $att->remarks }}</div>
                        @endif
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase
                        {{ $att->status === 'present' ? 'bg-emerald-500/20 text-emerald-300' : ($att->status === 'late' ? 'bg-amber-500/20 text-amber-300' : 'bg-rose-500/20 text-rose-300') }}">
                        {{ $att->status }}
                    </span>
                </div>
                @empty
                <div class="text-slate-500 py-6 text-center">কোনো হাজিরার রেকর্ড নেই।</div>
                @endforelse
            </div>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <h2 class="text-sm font-bold text-white mb-3"><i class="fa-solid fa-award text-indigo-400 mr-1.5"></i>পরীক্ষার ফলাফল</h2>
            <div class="space-y-2">
                @forelse($examResults as $res)
                <div class="bg-slate-900 p-3 rounded-xl border border-slate-800 flex items-center justify-between">
                    <div>
                        <div class="font-bold text-white">{{ $res->subject_name }}</div>
                        <div class="text-[11px] text-slate-400">{{ $res->exam?->name ?? 'পরীক্ষা' }}</div>
                    </div>
                    <div class="text-right font-mono">
                        <div class="font-bold text-emerald-400">{{ $res->obtained_marks }} / {{ $res->total_marks }}</div>
                        <div class="text-[10px] text-slate-400">GPA: {{ $res->grade_point ?? '-' }} ({{ $res->grade ?? '-' }})</div>
                    </div>
                </div>
                @empty
                <div class="text-slate-500 py-6 text-center">কোনো পরীক্ষার ফলাফল নেই।</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Fees, Homework & Leaves -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 text-xs">
        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <h2 class="text-sm font-bold text-white mb-3"><i class="fa-solid fa-receipt text-amber-400 mr-1.5"></i>ফি ও পেমেন্ট</h2>
            <div class="space-y-2">
                @forelse($fees as $fee)
                <div class="bg-slate-900 p-3 rounded-xl border border-slate-800 flex items-center justify-between">
                    <div>
                        <div class="font-bold text-white">{{ $fee->title ?? $fee->fee_type }}</div>
                        <div class="text-[11px] text-slate-400">{{ $fee->due_date }}</div>
                    </div>
                    <div class="text-right font-mono">
                        <div class="font-bold text-white">৳ {{ number_format($fee->amount) }}</div>
                        <div class="text-[10px] {{ $fee->status === 'paid' ? 'text-emerald-400' : 'text-amber-400' }} uppercase">{{ $fee->status }}</div>
                    </div>
                </div>
                @empty
                <div class="text-slate-500 py-4 text-center">কোনো ফি রেকর্ড নেই।</div>
                @endforelse
            </div>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <h2 class="text-sm font-bold text-white mb-3"><i class="fa-solid fa-book-open-reader text-cyan-400 mr-1.5"></i>হোমওয়ার্ক ও রুটিন</h2>
            <div class="space-y-2">
                @forelse($homeworks as $hw)
                <div class="bg-slate-900 p-3 rounded-xl border border-slate-800">
                    <div class="font-bold text-white">{{ $hw->title }}</div>
                    <div class="text-[11px] text-slate-400">{{ $hw->subject }} • জমা: {{ $hw->due_date }}</div>
                </div>
                @empty
                <div class="text-slate-500 py-4 text-center">কোনো হোমওয়ার্ক নেই।</div>
                @endforelse
            </div>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <h2 class="text-sm font-bold text-white mb-3"><i class="fa-solid fa-envelope-open-text text-purple-400 mr-1.5"></i>ছুটি ও বার্তা</h2>
            <div class="space-y-2">
                @forelse($leaves as $lv)
                <div class="bg-slate-900 p-2.5 rounded-xl border border-slate-800">
                    <div class="font-bold text-white">{{ $lv->title }}</div>
                    <div class="text-[11px] text-slate-400">{{ $lv->start_date }} → {{ $lv->end_date }} • {{ $lv->status }}</div>
                </div>
                @empty
                <div class="text-slate-500 py-2 text-center">কোনো ছুটির আবেদন নেই।</div>
                @endforelse
                @foreach($messages as $msg)
                <div class="bg-slate-900 p-2.5 rounded-xl border border-slate-800">
                    <div class="font-bold text-white">{{ $msg->subject ?? 'বার্তা' }}</div>
                    <div class="text-[11px] text-slate-400">{{ $msg->message ?? $msg->body }}</div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
