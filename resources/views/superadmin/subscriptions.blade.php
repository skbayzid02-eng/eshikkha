@extends('layouts.superadmin')

@section('title', 'স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন ও ডিভাইস ব্যবস্থাপনা')

@section('content')
<div class="space-y-6">
    <div>
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/10 text-emerald-400 text-xs font-semibold mb-2 border border-emerald-500/20">
            <i class="fa-solid fa-gift"></i>
            <span>প্রতিষ্ঠান অ্যাডমিন প্যানেল ও শিক্ষক অ্যাপ সম্পূর্ণ ফ্রি (৳০)</span>
        </div>
        <h1 class="text-2xl font-bold text-white">স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন ও ডিভাইস অনুমোদন</h1>
        <p class="text-xs text-slate-400 mt-1">
            শুধুমাত্র স্টুডেন্ট অ্যাপের জন্য প্রতি মোবাইল ডিভাইসে ৳১০০ সাবস্ক্রিপশন (একজন শিক্ষার্থী ২টি মোবাইলে চালালে ৳২০০)। সুপার অ্যাডমিন অনুমোদন দিলেই প্রতিষ্ঠানের স্টুডেন্ট অ্যাপ চালু হবে।
        </p>
    </div>

    <!-- Pricing & Revenue Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-slate-950 p-5 rounded-2xl border border-emerald-500/40">
            <div class="text-xs font-bold text-emerald-400 uppercase">প্রতিষ্ঠান অ্যাডমিন প্যানেল</div>
            <div class="text-2xl font-extrabold text-white font-mono mt-1">সম্পূর্ণ ফ্রি <span class="text-xs text-emerald-400 font-normal">(৳ ০)</span></div>
            <p class="text-xs text-slate-400 mt-2">সকল স্কুল, কলেজ, মাদ্রাসা ও বিশ্ববিদ্যালয়ের জন্য কোনো ফি নেই</p>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-teal-500/40">
            <div class="text-xs font-bold text-teal-400 uppercase">শিক্ষক অ্যাপ (Teacher App)</div>
            <div class="text-2xl font-extrabold text-white font-mono mt-1">সম্পূর্ণ ফ্রি <span class="text-xs text-teal-400 font-normal">(৳ ০)</span></div>
            <p class="text-xs text-slate-400 mt-2">সকল শিক্ষকের জন্য আজীবন ফ্রি, কোনো সাবস্ক্রিপশন নেই</p>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-indigo-500/50 shadow-lg shadow-indigo-500/10">
            <div class="text-xs font-bold text-indigo-400 uppercase">স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন</div>
            <div class="text-2xl font-extrabold text-white font-mono mt-1">৳ ১০০ <span class="text-xs text-slate-400 font-normal">/ মোবাইল</span></div>
            <p class="text-xs text-slate-400 mt-2">১টি ফোনে ৳১০০ • ২টি ফোনে ৳২০০ • প্রতি অতিরিক্ত মোবাইলে +৳১০০</p>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <div class="text-xs font-bold text-amber-400 uppercase">মোট স্টুডেন্ট অ্যাপ রাজস্ব</div>
            <div class="text-2xl font-extrabold text-white font-mono mt-1">৳ {{ number_format($totalRevenue) }}</div>
            <p class="text-xs text-slate-400 mt-2">{{ $totalActiveStudents }} শিক্ষার্থী • {{ $totalActiveDevices }}টি অনুমোদিত মোবাইল • {{ $enabledInstitutionsCount }} প্রতিষ্ঠান চালু</p>
        </div>
    </div>

    <!-- Table 1: Institution-Level Student App Approval -->
    <div class="bg-slate-950 rounded-2xl border border-slate-800 shadow-lg overflow-hidden">
        <div class="p-5 border-b border-slate-800 flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-building-columns text-emerald-400"></i>
                    <span>প্রতিষ্ঠানভিত্তিক স্টুডেন্ট অ্যাপ অনুমোদন</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">সুপার অ্যাডমিন অনুমোদন না দেওয়া পর্যন্ত কোনো প্রতিষ্ঠানের স্টুডেন্ট অ্যাপ চালু হবে না</p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-300">
                <thead class="bg-slate-900 text-slate-400 uppercase tracking-wider text-[11px] border-b border-slate-800">
                    <tr>
                        <th class="px-5 py-3">প্রতিষ্ঠান ও কোড</th>
                        <th class="px-5 py-3">প্যানেল ও শিক্ষক অ্যাপ</th>
                        <th class="px-5 py-3">স্টুডেন্ট অ্যাপ ফি</th>
                        <th class="px-5 py-3">সক্রিয় শিক্ষার্থী / মোবাইল</th>
                        <th class="px-5 py-3">মোট রাজস্ব</th>
                        <th class="px-5 py-3 text-right">অনুমোদন কন্ট্রোল</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @foreach($institutions as $inst)
                    <tr class="hover:bg-slate-900/60 transition">
                        <td class="px-5 py-3.5">
                            <a href="{{ route('super-admin.institutions.show', $inst->id) }}" class="font-bold text-white hover:text-emerald-400">{{ $inst->name }}</a>
                            <div class="text-[11px] text-slate-500 font-mono">#{{ $inst->code }} • মোট {{ $inst->students_count }} শিক্ষার্থী</div>
                        </td>
                        <td class="px-5 py-3.5">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">সম্পূর্ণ ফ্রি (৳০)</span>
                        </td>
                        <td class="px-5 py-3.5 font-mono font-bold text-indigo-300">
                            ৳ {{ $inst->student_app_price_per_device ?? 100 }} / মোবাইল
                        </td>
                        <td class="px-5 py-3.5 font-mono">
                            <span class="text-white font-bold">{{ $inst->active_subscriptions_count ?? 0 }}</span> জন /
                            <span class="text-emerald-400 font-bold">{{ $inst->active_devices_sum ?? 0 }}</span> মোবাইল
                        </td>
                        <td class="px-5 py-3.5 font-mono font-bold text-amber-400">
                            ৳ {{ number_format($inst->active_revenue_sum ?? 0) }}
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <form action="{{ route('super-admin.institutions.student-app', $inst->id) }}" method="POST" class="inline-flex items-center gap-2">
                                @csrf
                                <input type="hidden" name="student_app_enabled" value="{{ $inst->student_app_enabled ? '0' : '1' }}">
                                <button type="submit" class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition {{ $inst->student_app_enabled ? 'bg-rose-500/15 hover:bg-rose-600 text-rose-300 hover:text-white border border-rose-500/30' : 'bg-emerald-600 hover:bg-emerald-500 text-white shadow-md shadow-emerald-600/25' }}">
                                    <i class="fa-solid {{ $inst->student_app_enabled ? 'fa-ban' : 'fa-circle-check' }} mr-1"></i>
                                    {{ $inst->student_app_enabled ? 'বন্ধ করুন' : 'অনুমোদন ও চালু করুন' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Table 2: Per-Student Subscription & Mobile Device Quota -->
    <div class="bg-slate-950 rounded-2xl border border-slate-800 shadow-lg overflow-hidden">
        <div class="p-5 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-mobile-screen-button text-indigo-400"></i>
                    <span>শিক্ষার্থীভিত্তিক মোবাইল ডিভাইস সাবস্ক্রিপশন (৳১০০ × মোবাইল সংখ্যা)</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">১টি ফোনে ৳১০০, ২টি ফোনে ৳২০০ — এখান থেকে প্রতি শিক্ষার্থীর মোবাইল সংখ্যা অনুমোদন বা ডিভাইস রিসেট করুন</p>
            </div>

            <form method="GET" action="{{ route('super-admin.subscriptions') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <select name="institution_id" class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    <option value="">সকল প্রতিষ্ঠান</option>
                    @foreach($institutions as $inst)
                        <option value="{{ $inst->id }}" {{ $institutionId === $inst->id ? 'selected' : '' }}>{{ $inst->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="search" value="{{ $search }}" placeholder="নাম / রোল / আইডি..." class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold">ফিল্টার</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-300">
                <thead class="bg-slate-900 text-slate-400 uppercase tracking-wider text-[11px] border-b border-slate-800">
                    <tr>
                        <th class="px-5 py-3">শিক্ষার্থী ও প্রতিষ্ঠান</th>
                        <th class="px-5 py-3">নিবন্ধিত ডিভাইস</th>
                        <th class="px-5 py-3">অনুমোদিত মোবাইল ও চার্জ</th>
                        <th class="px-5 py-3">স্ট্যাটাস ও পেমেন্ট</th>
                        <th class="px-5 py-3 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse($students as $student)
                    @php
                        $sub = $student->studentAppSubscription;
                        $pricePerDevice = $student->institution?->student_app_price_per_device ?? 100;
                        $allowed = $sub?->allowed_devices ?? 1;
                        $status = $sub?->status ?? 'pending';
                        $usedDevices = $student->studentAppDevices->count();
                    @endphp
                    <tr class="hover:bg-slate-900/60 transition">
                        <td class="px-5 py-3.5">
                            <div class="font-bold text-white">{{ $student->name }} <span class="font-mono text-indigo-400">(#{{ $student->roll_number }})</span></div>
                            <div class="text-[11px] text-slate-400">{{ $student->institution?->name }} • {{ $student->academicClass?->name }}</div>
                        </td>
                        <td class="px-5 py-3.5 font-mono">
                            <span class="font-bold {{ $usedDevices >= $allowed ? 'text-amber-400' : 'text-emerald-400' }}">{{ $usedDevices }} / {{ $allowed }}</span> টি
                            @if($usedDevices > 0)
                            <form action="{{ route('super-admin.students.devices.reset', $student->id) }}" method="POST" class="inline ml-2">
                                @csrf
                                <button type="submit" class="text-[10px] text-rose-400 hover:text-rose-300 underline">রিসেট</button>
                            </form>
                            @endif
                        </td>
                        <td class="px-5 py-3.5" colspan="3">
                            <form action="{{ route('super-admin.students.subscription', $student->id) }}" method="POST" class="flex flex-wrap items-center justify-end gap-2">
                                @csrf
                                <select name="allowed_devices" class="bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-white font-mono">
                                    @for($d = 1; $d <= 5; $d++)
                                        <option value="{{ $d }}" {{ $allowed === $d ? 'selected' : '' }}>
                                            {{ $d }}টি মোবাইল = ৳{{ $d * $pricePerDevice }}
                                        </option>
                                    @endfor
                                </select>
                                <select name="status" class="bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-white">
                                    <option value="active" {{ $status === 'active' ? 'selected' : '' }}>🟢 সক্রিয় (অনুমোদিত)</option>
                                    <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>🟡 অপেক্ষমান</option>
                                    <option value="suspended" {{ $status === 'suspended' ? 'selected' : '' }}>🔴 স্থগিত</option>
                                </select>
                                <input type="text" name="payment_reference" value="{{ $sub?->payment_reference }}" placeholder="TrxID (ঐচ্ছিক)" class="w-32 bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-white">
                                <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs transition">
                                    সংরক্ষণ
                                </button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-10 text-center text-slate-500">কোনো শিক্ষার্থী পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
