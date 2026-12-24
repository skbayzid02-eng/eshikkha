@extends('layouts.superadmin')

@section('title', 'শিক্ষার্থী ফি ও লেনদেন — সুপার অ্যাডমিন')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 text-[11px] font-bold mb-1.5">
                <i class="fa-solid fa-hand-holding-dollar"></i> ন্যাশনাল শিক্ষার্থী ফি ও লেনদেন মনিটরিং
            </div>
            <h1 class="text-2xl font-extrabold text-white">শিক্ষার্থী ফি, বকেয়া ও অগ্রিম জমা লেজার</h1>
            <p class="text-xs text-slate-400 mt-1">শিক্ষক অ্যাপ, প্রতিষ্ঠান প্যানেল ও অভিভাবক/স্টুডেন্ট অ্যাপ থেকে সংগৃহীত সকল শিক্ষার্থীর অর্থ লেনদেনের লাইভ হিসাব।</p>
        </div>
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('super-admin.student-fees') }}" class="bg-slate-950 p-4 rounded-2xl border border-slate-800 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
        <div>
            <label class="block text-slate-400 font-semibold mb-1">শিক্ষা প্রতিষ্ঠান</label>
            <select name="institution_id" class="w-full rounded-xl bg-slate-900 border border-slate-700 text-slate-200 px-3 py-2">
                <option value="">সকল প্রতিষ্ঠান</option>
                @foreach($institutions as $inst)
                <option value="{{ $inst->id }}" {{ (string) $institutionId === (string) $inst->id ? 'selected' : '' }}>{{ $inst->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-slate-400 font-semibold mb-1">পেমেন্ট সোর্স</label>
            <select name="source" class="w-full rounded-xl bg-slate-900 border border-slate-700 text-slate-200 px-3 py-2">
                <option value="">সকল সোর্স</option>
                <option value="teacher_app" {{ $sourceFilter === 'teacher_app' ? 'selected' : '' }}>শিক্ষক অ্যাপ</option>
                <option value="institution_panel" {{ $sourceFilter === 'institution_panel' ? 'selected' : '' }}>প্রতিষ্ঠান প্যানেল</option>
                <option value="student_app" {{ $sourceFilter === 'student_app' ? 'selected' : '' }}>স্টুডেন্ট অ্যাপ</option>
                <option value="guardian_app" {{ $sourceFilter === 'guardian_app' ? 'selected' : '' }}>অভিভাবক অ্যাপ</option>
            </select>
        </div>

        <div>
            <label class="block text-slate-400 font-semibold mb-1">ব্যালেন্স অবস্থা</label>
            <select name="balance_status" class="w-full rounded-xl bg-slate-900 border border-slate-700 text-slate-200 px-3 py-2">
                <option value="">সকল অবস্থা</option>
                <option value="due" {{ $balanceStatus === 'due' ? 'selected' : '' }}>বকেয়া আছে</option>
                <option value="advance" {{ $balanceStatus === 'advance' ? 'selected' : '' }}>অগ্রিম / অতিরিক্ত জমা</option>
                <option value="settled" {{ $balanceStatus === 'settled' ? 'selected' : '' }}>পরিশোধিত</option>
            </select>
        </div>

        <div>
            <label class="block text-slate-400 font-semibold mb-1">অনুসন্ধান</label>
            <input type="text" name="search" value="{{ $search }}" placeholder="শিক্ষার্থী, রোল, রসিদ নং..." class="w-full rounded-xl bg-slate-900 border border-slate-700 text-slate-200 px-3 py-2">
        </div>

        <div class="flex items-end gap-2">
            <button type="submit" class="flex-1 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer">ফিল্টার</button>
            <a href="{{ route('super-admin.student-fees') }}" class="px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold">রিসেট</a>
        </div>
    </form>

    <!-- 5 National KPIs -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 text-xs">
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">মোট নির্ধারিত ফি</div>
            <div class="text-xl font-black font-mono text-white mt-1">৳ {{ number_format($kpi['total_billed'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">{{ $kpi['students_count'] }} জন শিক্ষার্থী</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-emerald-500/30">
            <div class="text-emerald-300">মোট আদায় / জমা</div>
            <div class="text-xl font-black font-mono text-emerald-400 mt-1">৳ {{ number_format($kpi['total_paid'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">{{ $kpi['payments_count'] }} টি রসিদ</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-rose-500/30">
            <div class="text-rose-300">মোট বকেয়া (পাবে)</div>
            <div class="text-xl font-black font-mono text-rose-400 mt-1">৳ {{ number_format($kpi['total_due'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">বকেয়া শিক্ষার্থী: {{ $kpi['due_students_count'] }} জন</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-sky-500/30">
            <div class="text-sky-300">অগ্রিম / অতিরিক্ত জমা</div>
            <div class="text-xl font-black font-mono text-sky-400 mt-1">৳ {{ number_format($kpi['total_advance'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">অগ্রিম শিক্ষার্থী: {{ $kpi['advance_students_count'] }} জন</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-amber-500/30 col-span-2 lg:col-span-1">
            <div class="text-amber-300">শিক্ষক অ্যাপ থেকে আদায়</div>
            <div class="text-xl font-black font-mono text-amber-400 mt-1">৳ {{ number_format($kpi['teacher_app_collected'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">{{ $kpi['teacher_app_count'] }} টি লেনদেন</div>
        </div>
    </div>

    <!-- Student-wise Automatic Balance Table -->
    <div class="bg-slate-950 rounded-2xl border border-slate-800 overflow-hidden text-xs">
        <div class="p-4 border-b border-slate-800 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-bold text-white">শিক্ষার্থীভিত্তিক ফি ও বকেয়া/অগ্রিম সারসংক্ষেপ</h2>
                <p class="text-[11px] text-slate-400">প্রতিটি শিক্ষার্থীর মোট নির্ধারিত, জমা, বকেয়া ও অতিরিক্ত জমার অটোমেটিক হিসাব</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-slate-900 text-slate-400 font-bold border-b border-slate-800">
                    <tr>
                        <th class="px-4 py-3">শিক্ষার্থী ও প্রতিষ্ঠান</th>
                        <th class="px-3 py-3 text-right">মোট নির্ধারিত</th>
                        <th class="px-3 py-3 text-right">মোট জমা</th>
                        <th class="px-3 py-3 text-right">বকেয়া (পাবে)</th>
                        <th class="px-3 py-3 text-right">অগ্রিম / বেশি</th>
                        <th class="px-3 py-3 text-center">অবস্থা</th>
                        <th class="px-4 py-3 text-right">বিস্তারিত</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @forelse($studentRows as $row)
                    @php
                        $st = $row['student'];
                        $s = $row['summary'];
                    @endphp
                    <tr class="hover:bg-slate-900/60">
                        <td class="px-4 py-3">
                            <div class="font-bold text-white">{{ $st->name }}</div>
                            <div class="text-[11px] text-slate-400">
                                {{ $st->institution?->name ?? '-' }} • {{ $st->academicClass?->name ?? 'শ্রেণি' }} • রোল #{{ $st->roll_number }}
                            </div>
                        </td>
                        <td class="px-3 py-3 text-right font-mono font-bold text-slate-200">৳ {{ number_format($s['total_billed'], 0) }}</td>
                        <td class="px-3 py-3 text-right font-mono font-bold text-emerald-400">৳ {{ number_format($s['total_paid'], 0) }}</td>
                        <td class="px-3 py-3 text-right font-mono font-bold {{ $s['total_due'] > 0 ? 'text-rose-400' : 'text-slate-500' }}">৳ {{ number_format($s['total_due'], 0) }}</td>
                        <td class="px-3 py-3 text-right font-mono font-bold {{ $s['advance_balance'] > 0 ? 'text-sky-400' : 'text-slate-500' }}">৳ {{ number_format($s['advance_balance'], 0) }}</td>
                        <td class="px-3 py-3 text-center">
                            @if($s['balance_status'] === 'due')
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/20 text-rose-300">বকেয়া আছে</span>
                            @elseif($s['balance_status'] === 'advance')
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-500/20 text-sky-300">অগ্রিম জমা</span>
                            @else
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300">পরিশোধিত</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('super-admin.students.inspect', $st->id) }}" class="px-3 py-1.5 rounded-lg bg-indigo-600/20 hover:bg-indigo-600/40 text-indigo-300 border border-indigo-500/30 font-bold text-[11px]">
                                লেজার দেখুন
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-slate-500">কোনো শিক্ষার্থীর ফি রেকর্ড পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Live Payment Transactions Feed -->
    <div class="bg-slate-950 rounded-2xl border border-slate-800 overflow-hidden text-xs">
        <div class="p-4 border-b border-slate-800">
            <h2 class="text-sm font-bold text-white">সাম্প্রতিক সকল ফি জমার লেনদেন (লাইভ রসিদ)</h2>
            <p class="text-[11px] text-slate-400">শিক্ষক অ্যাপ বা প্রতিষ্ঠান প্যানেল থেকে টাকা জমা দিলেই তাৎক্ষণিক এখানে দেখা যায়</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-slate-900 text-slate-400 font-bold border-b border-slate-800">
                    <tr>
                        <th class="px-4 py-3">রসিদ ও সময়</th>
                        <th class="px-3 py-3">প্রতিষ্ঠান ও শিক্ষার্থী</th>
                        <th class="px-3 py-3">খাত ও বিবরণ</th>
                        <th class="px-3 py-3 text-right">জমা</th>
                        <th class="px-3 py-3">মাধ্যম</th>
                        <th class="px-4 py-3">গ্রহণকারী ও সোর্স</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @forelse($payments as $pmt)
                    <tr class="hover:bg-slate-900/60">
                        <td class="px-4 py-2.5">
                            <div class="font-mono font-bold text-white">{{ $pmt->receipt_no }}</div>
                            <div class="text-[10px] text-slate-400">{{ $pmt->paid_at?->format('d/m/Y h:i A') }}</div>
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="font-bold text-white">{{ $pmt->student?->name ?? '-' }}</div>
                            <div class="text-[10px] text-slate-400">{{ $pmt->institution?->name ?? '-' }} • রোল #{{ $pmt->student?->roll_number ?? '-' }}</div>
                        </td>
                        <td class="px-3 py-2.5">
                            <span class="px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-300 text-[10px] font-bold">{{ $pmt->category }}</span>
                            <div class="text-slate-200 font-semibold mt-0.5">{{ $pmt->title }}</div>
                        </td>
                        <td class="px-3 py-2.5 text-right font-mono font-black text-emerald-400">৳ {{ number_format($pmt->amount, 0) }}</td>
                        <td class="px-3 py-2.5 text-slate-300 font-semibold">{{ $pmt->payment_method }}</td>
                        <td class="px-4 py-2.5">
                            <div class="font-bold text-white">{{ $pmt->collected_by_name ?? 'প্রতিষ্ঠান কর্তৃপক্ষ' }}</div>
                            <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $pmt->source === 'teacher_app' ? 'bg-amber-500/20 text-amber-300' : 'bg-emerald-500/20 text-emerald-300' }}">
                                {{ $pmt->sourceLabel() }} ({{ $pmt->roleLabel() }})
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-slate-500">এখনো কোনো পেমেন্ট লেনদেন পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
