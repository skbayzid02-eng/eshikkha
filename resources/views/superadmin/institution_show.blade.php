@extends('layouts.superadmin')

@section('title', $institution->name . ' - বিস্তারিত')

@section('content')
@php
    $flashCreds = session('portal_credentials');
    $portalLink = $flashCreds['url'] ?? $portalUrl;
    $schoolCode = $flashCreds['school_code'] ?? $institution->code;
    $portalUsername = $flashCreds['username'] ?? ($adminUser?->email ?? $institution->email);
    $portalPassword = $flashCreds['password'] ?? $institution->admin_initial_password;
    $copyLines = [
        'শিক্ষা প্রতিষ্ঠান প্যানেল',
        'URL: ' . ($portalLink ?? 'লিংক তৈরি হয়নি'),
        'School code: ' . $schoolCode,
        'Username: ' . $portalUsername,
        'Password: ' . ($portalPassword ?: '(নতুন পাসওয়ার্ড জেনারেট করুন)'),
    ];
    $copyPayload = implode("\n", $copyLines);
@endphp

<div class="space-y-6">
    <!-- Header with Back & Impersonate -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <a href="{{ route('super-admin.institutions') }}" class="text-xs text-slate-400 hover:text-white flex items-center gap-1.5 mb-2">
                <i class="fa-solid fa-arrow-left"></i> সকল প্রতিষ্ঠানে ফিরে যান
            </a>
            <h1 class="text-2xl font-bold text-white flex items-center gap-3">
                <span>{{ $institution->name }}</span>
                <span class="text-xs px-2.5 py-0.5 rounded-full uppercase font-mono font-bold
                    @if($institution->status === 'active') bg-emerald-500/20 text-emerald-400 border border-emerald-500/30
                    @else bg-amber-500/20 text-amber-400 border border-amber-500/30
                    @endif">
                    {{ $institution->status }}
                </span>
            </h1>
            <p class="text-xs text-slate-400 mt-1">School code: {{ $institution->code }} • EIIN: {{ $institution->eiin ?? 'N/A' }} • ধরন: {{ $institution->type_name }}</p>
        </div>

        <div class="flex items-center gap-3">
            <a href="{{ route('super-admin.institutions.impersonate', $institution->id) }}" class="bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs px-4 py-2.5 rounded-xl flex items-center gap-2 shadow-lg shadow-emerald-600/30 transition">
                <i class="fa-solid fa-arrow-right-to-bracket"></i>
                <span>এই প্রতিষ্ঠানের প্যানেলে প্রবেশ করুন</span>
            </a>
        </div>
    </div>

    <!-- Institution Panel Access Link & Credentials Card -->
    <div class="bg-gradient-to-br from-slate-950 via-slate-950 to-emerald-950/50 p-6 rounded-2xl border {{ $flashCreds ? 'border-emerald-500/60 ring-2 ring-emerald-500/20' : 'border-slate-800' }} shadow-xl" x-data="{ copied: false }">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-slate-800">
            <div>
                <div class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-emerald-400 mb-1">
                    <i class="fa-solid fa-key"></i>
                    <span>শিক্ষা প্রতিষ্ঠান প্যানেল — অ্যাক্সেস লিংক ও লগইন তথ্য</span>
                </div>
                <p class="text-xs text-slate-400">
                    এই লিংক ও লগইন তথ্য প্রতিষ্ঠানের অ্যাডমিনকে পাঠান। এই লিংকে ক্লিক করে School code, Username ও Password পূরণ না করা পর্যন্ত কেউ এই প্রতিষ্ঠান প্যানেল চালু করতে পারবে না।
                </p>
            </div>
            @if($portalLink && $institution->status === 'active')
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    @click="navigator.clipboard.writeText(@js($copyPayload)); copied = true; setTimeout(() => copied = false, 2500)"
                    class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold flex items-center gap-2 shadow-md shadow-emerald-600/25 transition"
                >
                    <i class="fa-solid" :class="copied ? 'fa-check' : 'fa-copy'"></i>
                    <span x-text="copied ? 'কপি হয়েছে!' : 'সব তথ্য কপি করুন'"></span>
                </button>
                <a
                    href="{{ $portalLink }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-emerald-300 border border-emerald-500/30 text-xs font-bold flex items-center gap-2 transition"
                >
                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                    <span>লগইন পেজ খুলুন</span>
                </a>
            </div>
            @endif
        </div>

        @if($institution->status !== 'active' || ! $portalLink)
            <div class="mt-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs text-amber-300 flex items-center justify-between gap-4">
                <div>
                    <i class="fa-solid fa-lock mr-1.5"></i>
                    প্রতিষ্ঠানটি বর্তমানে <strong>{{ $institution->status }}</strong> অবস্থায় আছে অথবা পোর্টাল অ্যাক্সেস লিংক তৈরি হয়নি। অ্যাক্সেস লিংক সক্রিয় করতে নিচের বাটনে ক্লিক করুন।
                </div>
            </div>
        @else
            <div class="mt-4 grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">
                <!-- Exact Shareable Credential Box -->
                <div class="lg:col-span-2 bg-slate-900/90 border border-slate-800 rounded-xl p-5 font-mono text-xs sm:text-sm space-y-2.5 text-slate-200">
                    <div class="font-sans text-base font-extrabold text-emerald-400">শিক্ষা প্রতিষ্ঠান প্যানেল</div>
                    <div class="flex flex-wrap items-baseline gap-2">
                        <span class="text-slate-400">URL:</span>
                        <a href="{{ $portalLink }}" target="_blank" rel="noopener noreferrer" class="text-sky-400 hover:text-sky-300 underline break-all">
                            {{ $portalLink }}
                        </a>
                    </div>
                    <div class="flex flex-wrap items-baseline gap-2">
                        <span class="text-slate-400">School code:</span>
                        <span class="text-white font-bold">{{ $schoolCode }}</span>
                    </div>
                    <div class="flex flex-wrap items-baseline gap-2">
                        <span class="text-slate-400">Username:</span>
                        <span class="text-white font-bold">{{ $portalUsername }}</span>
                    </div>
                    <div class="flex flex-wrap items-baseline gap-2">
                        <span class="text-slate-400">Password:</span>
                        @if($portalPassword)
                            <span class="text-emerald-300 font-bold">{{ $portalPassword }}</span>
                        @else
                            <span class="text-amber-300 font-sans text-xs">পাসওয়ার্ড রিসেট করে নতুন পাসওয়ার্ড তৈরি করুন</span>
                        @endif
                    </div>
                </div>

                <!-- Regenerate Link & Password -->
                <form action="{{ route('super-admin.institutions.regenerate-access', $institution->id) }}" method="POST" class="bg-slate-900/70 border border-slate-800 rounded-xl p-4 space-y-3 text-xs">
                    @csrf
                    <div class="font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-rotate text-emerald-400"></i>
                        <span>নতুন পাসওয়ার্ড তৈরি</span>
                    </div>
                    <p class="text-[11px] text-slate-400 leading-relaxed">
                        নতুন পাসওয়ার্ড তৈরি করলে আগের পাসওয়ার্ড বাতিল হয়ে যাবে।
                    </p>
                    <div>
                        <label class="block text-slate-400 font-semibold mb-1">কাস্টম পাসওয়ার্ড (ঐচ্ছিক)</label>
                        <input type="text" name="admin_password" placeholder="খালি রাখলে অটো তৈরি হবে" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-white focus:outline-none focus:border-emerald-500">
                    </div>
                    <button type="submit" class="w-full bg-slate-800 hover:bg-emerald-600 text-white font-bold py-2 rounded-lg border border-slate-700 hover:border-emerald-500 transition">
                        <i class="fa-solid fa-wand-magic-sparkles mr-1"></i> নতুন পাসওয়ার্ড দিন
                    </button>
                </form>
            </div>
        @endif
    </div>

    <!-- Overview Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <div class="text-xs text-slate-400 uppercase font-semibold">মোট শিক্ষার্থী</div>
            <div class="text-2xl font-bold font-mono text-white mt-1">{{ $institution->students->count() }} জন</div>
            <div class="text-[11px] text-slate-500 mt-1">নিবন্ধিত শিক্ষার্থী</div>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <div class="text-xs text-slate-400 uppercase font-semibold">শিক্ষক ও স্টাফ</div>
            <div class="text-2xl font-bold font-mono text-teal-400 mt-1">{{ $institution->teachers->count() }} জন</div>
            <div class="text-[11px] text-slate-500 mt-1">নিবন্ধিত শিক্ষক</div>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <div class="text-xs text-slate-400 uppercase font-semibold">শ্রেণি ও বিভাগ</div>
            <div class="text-2xl font-bold font-mono text-cyan-400 mt-1">{{ $institution->academicClasses->count() }} টি শ্রেণি</div>
            <div class="text-[11px] text-slate-500 mt-1">সক্রিয় একাডেমিক প্রোগ্রাম</div>
        </div>

        <div class="bg-slate-950 p-5 rounded-2xl border border-slate-800">
            <div class="text-xs text-slate-400 uppercase font-semibold">স্টুডেন্ট অ্যাপ (৳{{ $institution->student_app_price_per_device ?? 100 }}/মোবাইল)</div>
            <div class="text-2xl font-bold font-mono {{ $institution->student_app_enabled ? 'text-emerald-400' : 'text-amber-400' }} mt-1">
                {{ $institution->student_app_enabled ? 'চালু' : 'বন্ধ' }}
            </div>
            <div class="text-[11px] text-slate-500 mt-1">{{ $activeDevicesTotal }} টি মোবাইল • ৳{{ number_format($studentAppRevenue) }} (প্যানেল ও শিক্ষক ফ্রি)</div>
        </div>
    </div>

    <!-- Management Forms Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Student App Approval & Pricing Control -->
        <div class="bg-slate-950 p-6 rounded-2xl border border-slate-800 lg:col-span-1">
            <h3 class="text-base font-bold text-white mb-2 flex items-center gap-2">
                <i class="fa-solid fa-mobile-screen-button text-emerald-400"></i>
                <span>স্টুডেন্ট অ্যাপ অনুমোদন</span>
            </h3>
            <p class="text-[11px] text-slate-400 mb-4 leading-relaxed">
                প্রতিষ্ঠান অ্যাডমিন প্যানেল ও শিক্ষক অ্যাপ সম্পূর্ণ ফ্রি। শুধুমাত্র স্টুডেন্ট অ্যাপে প্রতি মোবাইল ডিভাইসের জন্য ১০০ টাকা সাবস্ক্রিপশন (২টি মোবাইলে ২০০ টাকা)।
            </p>

            <form action="{{ route('super-admin.institutions.student-app', $institution->id) }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block text-slate-400 font-semibold mb-1">স্টুডেন্ট অ্যাপ স্ট্যাটাস</label>
                    <select name="student_app_enabled" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:outline-none focus:border-emerald-500">
                        <option value="1" {{ $institution->student_app_enabled ? 'selected' : '' }}>🟢 অনুমোদিত ও চালু</option>
                        <option value="0" {{ ! $institution->student_app_enabled ? 'selected' : '' }}>🔴 বন্ধ (অ্যাক্সেস নিষ্ক্রিয়)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-slate-400 font-semibold mb-1">প্রতি মোবাইল ডিভাইস ফি (টাকা)</label>
                    <input type="number" name="student_app_price_per_device" min="0" value="{{ $institution->student_app_price_per_device ?? 100 }}" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-mono focus:outline-none focus:border-emerald-500">
                </div>

                <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-500 text-white font-bold py-2.5 rounded-xl transition">
                    স্টুডেন্ট অ্যাপ সেটিংস সংরক্ষণ করুন
                </button>
            </form>

            <div class="mt-6 pt-6 border-t border-slate-800 text-xs text-slate-400 space-y-2">
                <div><strong>প্যানেল ও শিক্ষক অ্যাপ:</strong> <span class="text-emerald-400 font-bold">সম্পূর্ণ ফ্রি (৳০)</span></div>
                <div><strong>সক্রিয় স্টুডেন্ট সাবস্ক্রিপশন:</strong> {{ $activeSubscriptionsCount }} জন ({{ $activeDevicesTotal }}টি মোবাইল)</div>
                <div><strong>মোবাইল:</strong> {{ $institution->phone }}</div>
                <div><strong>ইমেইল:</strong> {{ $institution->email }}</div>
                <div><strong>ঠিকানা:</strong> {{ $institution->address ?? 'N/A' }}</div>
            </div>
        </div>

        <!-- Academic Classes & Sections -->
        <div class="bg-slate-950 p-6 rounded-2xl border border-slate-800 lg:col-span-2">
            <h3 class="text-base font-bold text-white mb-4 flex items-center gap-2">
                <i class="fa-solid fa-graduation-cap text-emerald-400"></i>
                <span>একাডেমিক শ্রেণি ও শাখাসমূহ</span>
            </h3>

            <div class="space-y-3">
                @forelse($institution->academicClasses as $cls)
                <div class="bg-slate-900 p-4 rounded-xl border border-slate-800 flex items-center justify-between">
                    <div>
                        <div class="font-bold text-sm text-white">{{ $cls->name }}</div>
                        <div class="text-xs text-slate-400 mt-0.5">
                            শাখা:
                            @foreach($cls->sections as $sec)
                                <span class="inline-block bg-slate-800 px-2 py-0.5 rounded text-[11px] text-slate-300 mr-1">{{ $sec->name }}</span>
                            @endforeach
                        </div>
                    </div>
                    <span class="text-xs font-mono text-emerald-400 font-semibold">{{ $cls->students->count() }} শিক্ষার্থী</span>
                </div>
                @empty
                <div class="text-center py-8 text-xs text-slate-500">কোনো শ্রেণি তৈরি করা হয়নি।</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Direct Zero-Password Teacher & Student App Inspection -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-slate-950 p-6 rounded-2xl border border-slate-800">
            <h3 class="text-base font-bold text-white mb-4 flex items-center justify-between">
                <span><i class="fa-solid fa-chalkboard-user text-teal-400 mr-2"></i>শিক্ষক অ্যাপ পরিদর্শন ({{ $institution->teachers->count() }})</span>
                <span class="text-[11px] font-normal text-slate-400">পাসওয়ার্ড ছাড়াই দেখুন</span>
            </h3>
            <div class="space-y-2.5 max-h-80 overflow-y-auto text-xs">
                @forelse($institution->teachers as $teacher)
                <div class="bg-slate-900 p-3 rounded-xl border border-slate-800 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-bold text-white truncate">{{ $teacher->name }}</div>
                        <div class="text-[11px] text-slate-400 truncate">{{ $teacher->designation ?? 'শিক্ষক' }} • {{ $teacher->email ?? $teacher->phone }}</div>
                    </div>
                    <a href="{{ route('super-admin.teachers.inspect', $teacher->id) }}" class="px-3 py-1.5 rounded-lg bg-teal-600/20 hover:bg-teal-600 text-teal-300 hover:text-white border border-teal-500/30 font-bold flex-shrink-0 transition">
                        অ্যাপ দেখুন
                    </a>
                </div>
                @empty
                <div class="text-center py-6 text-slate-500">কোনো শিক্ষক নিবন্ধিত নেই।</div>
                @endforelse
            </div>
        </div>

        <div class="bg-slate-950 p-6 rounded-2xl border border-slate-800">
            <h3 class="text-base font-bold text-white mb-4 flex items-center justify-between">
                <span><i class="fa-solid fa-user-graduate text-indigo-400 mr-2"></i>স্টুডেন্ট অ্যাপ ও সাবস্ক্রিপশন ({{ $institution->students->count() }})</span>
                <span class="text-[11px] font-normal text-slate-400">৳{{ $institution->student_app_price_per_device ?? 100 }}/মোবাইল</span>
            </h3>
            <div class="space-y-3 max-h-96 overflow-y-auto text-xs">
                @forelse($institution->students as $student)
                @php
                    $sub = $student->studentAppSubscription;
                    $allowed = $sub?->allowed_devices ?? 1;
                    $priceUnit = $institution->student_app_price_per_device ?? 100;
                    $subActive = $sub && $sub->status === 'active';
                    $usedDevices = $student->studentAppDevices->where('is_active', true)->count();
                @endphp
                <div class="bg-slate-900 p-3.5 rounded-xl border border-slate-800 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-bold text-white truncate">{{ $student->name }} <span class="font-mono text-indigo-400">(#{{ $student->roll_number }})</span></div>
                            <div class="text-[11px] text-slate-400 truncate">{{ $student->academicClass?->name ?? 'শ্রেণি' }} • ডিভাইস: {{ $usedDevices }}/{{ $allowed }}</div>
                        </div>
                        <a href="{{ route('super-admin.students.inspect', $student->id) }}" class="px-2.5 py-1 rounded-lg bg-indigo-600/20 hover:bg-indigo-600 text-indigo-300 hover:text-white border border-indigo-500/30 font-bold flex-shrink-0 transition">
                            অ্যাপ দেখুন
                        </a>
                    </div>
                    <form action="{{ route('super-admin.students.subscription', $student->id) }}" method="POST" class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-800/80">
                        @csrf
                        <select name="allowed_devices" class="bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 text-[11px] text-white">
                            @for($d = 1; $d <= 5; $d++)
                                <option value="{{ $d }}" {{ $allowed === $d ? 'selected' : '' }}>{{ $d }} মোবাইল = ৳{{ $d * $priceUnit }}</option>
                            @endfor
                        </select>
                        <select name="status" class="bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 text-[11px] text-white">
                            <option value="active" {{ $subActive ? 'selected' : '' }}>সক্রিয় (অনুমোদিত)</option>
                            <option value="pending" {{ ! $sub || $sub->status === 'pending' ? 'selected' : '' }}>অপেক্ষমান</option>
                            <option value="suspended" {{ $sub?->status === 'suspended' ? 'selected' : '' }}>স্থগিত</option>
                        </select>
                        <button type="submit" class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-[11px] transition">
                            অনুমোদন দিন
                        </button>
                    </form>
                </div>
                @empty
                <div class="text-center py-6 text-slate-500">কোনো শিক্ষার্থী নিবন্ধিত নেই।</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
