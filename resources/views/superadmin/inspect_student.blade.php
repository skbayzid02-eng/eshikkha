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
            <div class="flex items-center gap-3.5 mt-1">
                <div class="w-14 h-14 rounded-2xl bg-slate-800 border-2 border-indigo-500/50 overflow-hidden flex items-center justify-center text-white font-bold text-lg shrink-0">
                    @if($student->photo_url)
                    <img src="{{ $student->photo_url }}" alt="{{ $student->name }}" class="w-full h-full object-cover">
                    @else
                    <span>{{ mb_substr($student->name, 0, 1) }}</span>
                    @endif
                </div>
                <div>
                    <h1 class="text-2xl font-extrabold text-white">{{ $student->name }}</h1>
                    <p class="text-xs text-slate-400 mt-0.5">
                        রোল <span class="font-mono text-indigo-300">#{{ $student->roll_number }}</span> • {{ $student->academicClass?->name ?? 'শ্রেণি' }}{{ $student->section ? ' (' . $student->section->name . ')' : '' }} • আইডি: <span class="font-mono">{{ $student->admission_number }}</span>
                    </p>
                </div>
            </div>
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
            <div class="text-slate-400">ফি বকেয়া / অগ্রিম জমা</div>
            @php $flSum = $feeLedger['summary'] ?? ['total_billed' => 0, 'total_paid' => 0, 'total_due' => 0, 'advance_balance' => 0]; @endphp
            @if(($flSum['advance_balance'] ?? 0) > 0)
            <div class="text-xl font-bold font-mono text-sky-400 mt-1">
                অগ্রিম ৳ {{ number_format($flSum['advance_balance'], 0) }}
            </div>
            @else
            <div class="text-xl font-bold font-mono {{ ($flSum['total_due'] ?? 0) > 0 ? 'text-rose-400' : 'text-emerald-400' }} mt-1">
                বকেয়া ৳ {{ number_format($flSum['total_due'] ?? 0, 0) }}
            </div>
            @endif
            <div class="text-slate-500 text-[11px]">নির্ধারিত ৳{{ number_format($flSum['total_billed'] ?? 0, 0) }} • জমা ৳{{ number_format($flSum['total_paid'] ?? 0, 0) }}</div>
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

    <!-- Complete Student Fee & Transaction Ledger -->
    @php
        $flSummary = $feeLedger['summary'] ?? ['total_billed' => 0, 'total_paid' => 0, 'total_due' => 0, 'advance_balance' => 0];
        $flFees = $feeLedger['fees'] ?? [];
        $flPayments = $feeLedger['payments'] ?? [];
    @endphp
    <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800 space-y-4 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-white"><i class="fa-solid fa-hand-holding-dollar text-emerald-400 mr-1.5"></i>শিক্ষার্থীর সম্পূর্ণ ফি ও লেনদেন হিসাব</h2>
                <p class="text-[11px] text-slate-400">প্রতিষ্ঠান প্যানেল ও শিক্ষক অ্যাপ থেকে সংগৃহীত সকল ফি, বকেয়া এবং অগ্রিম জমার অটোমেটিক হিসাব</p>
            </div>
            <a href="{{ route('super-admin.student-fees', ['institution_id' => $student->institution_id]) }}" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-[11px]">সকল শিক্ষার্থী ফি দেখুন →</a>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-slate-900 p-3.5 rounded-xl border border-slate-800">
                <div class="text-slate-400">মোট নির্ধারিত ফি</div>
                <div class="text-lg font-black font-mono text-white mt-1">৳ {{ number_format($flSummary['total_billed'], 0) }}</div>
            </div>
            <div class="bg-slate-900 p-3.5 rounded-xl border border-emerald-500/30">
                <div class="text-emerald-300">মোট জমা / পরিশোধিত</div>
                <div class="text-lg font-black font-mono text-emerald-400 mt-1">৳ {{ number_format($flSummary['total_paid'], 0) }}</div>
            </div>
            <div class="bg-slate-900 p-3.5 rounded-xl border border-rose-500/30">
                <div class="text-rose-300">বকেয়া (প্রতিষ্ঠান পাবে)</div>
                <div class="text-lg font-black font-mono text-rose-400 mt-1">৳ {{ number_format($flSummary['total_due'], 0) }}</div>
            </div>
            <div class="bg-slate-900 p-3.5 rounded-xl border border-sky-500/30">
                <div class="text-sky-300">অগ্রিম / অতিরিক্ত জমা</div>
                <div class="text-lg font-black font-mono text-sky-400 mt-1">৳ {{ number_format($flSummary['advance_balance'], 0) }}</div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div>
                <h3 class="font-bold text-slate-300 mb-2">নির্ধারিত ফি তালিকা ({{ count($flFees) }})</h3>
                <div class="space-y-2 max-h-64 overflow-y-auto pr-1">
                    @forelse($flFees as $f)
                    <div class="bg-slate-900 p-3 rounded-xl border border-slate-800 flex items-center justify-between gap-2">
                        <div>
                            <span class="px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-300 text-[10px] font-bold">{{ $f['category'] }}</span>
                            <div class="font-bold text-white mt-1">{{ $f['title'] }}</div>
                            <div class="text-[10px] text-slate-400">{{ $f['invoice_no'] }} • শেষ তারিখ: {{ $f['due_date'] ?? '-' }}</div>
                        </div>
                        <div class="text-right font-mono shrink-0">
                            <div class="font-bold text-white">৳ {{ number_format($f['amount'], 0) }}</div>
                            <div class="text-[10px] text-emerald-400">জমা: ৳{{ number_format($f['paid_amount'], 0) }}</div>
                            @if($f['due_amount'] > 0)
                            <div class="text-[10px] text-rose-400">বকেয়া: ৳{{ number_format($f['due_amount'], 0) }}</div>
                            @elseif($f['overpaid_amount'] > 0)
                            <div class="text-[10px] text-sky-400">বেশি: ৳{{ number_format($f['overpaid_amount'], 0) }}</div>
                            @endif
                        </div>
                    </div>
                    @empty
                    <div class="text-slate-500 py-4 text-center">কোনো ফি নির্ধারিত নেই।</div>
                    @endforelse
                </div>
            </div>

            <div>
                <h3 class="font-bold text-slate-300 mb-2">জমা / পেমেন্ট রসিদের ইতিহাস ({{ count($flPayments) }})</h3>
                <div class="space-y-2 max-h-64 overflow-y-auto pr-1">
                    @forelse($flPayments as $p)
                    <div class="bg-slate-900 p-3 rounded-xl border border-slate-800 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-bold text-white">{{ $p['title'] }}</div>
                            <div class="text-[10px] text-slate-400">{{ $p['receipt_no'] }} • {{ $p['paid_date'] }}</div>
                            <div class="text-[10px] text-amber-300 mt-0.5">গ্রহণকারী: {{ $p['collected_by_name'] }} ({{ $p['source_label'] }})</div>
                        </div>
                        <div class="text-right font-mono shrink-0">
                            <div class="font-black text-emerald-400">+৳ {{ number_format($p['amount'], 0) }}</div>
                            <div class="text-[10px] text-slate-400">{{ $p['payment_method'] }}</div>
                        </div>
                    </div>
                    @empty
                    <div class="text-slate-500 py-4 text-center">কোনো পেমেন্ট রসিদ নেই।</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Homework & Leaves -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">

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
