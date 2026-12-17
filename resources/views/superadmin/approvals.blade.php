@extends('layouts.superadmin')

@section('title', 'প্রতিষ্ঠান নিবন্ধন ও আবেদন অনুমোদন')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950/60 p-6 rounded-3xl border border-slate-800 shadow-xl">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/10 text-emerald-400 text-xs font-semibold mb-2 border border-emerald-500/20">
            <i class="fa-solid fa-clipboard-check"></i>
            <span>Institution Registration Approval System</span>
        </div>
        <h1 class="text-2xl font-extrabold text-white">নতুন প্রতিষ্ঠানের আবেদন ও যাচাইকরণ কেন্দ্র</h1>
        <p class="text-xs text-slate-400 mt-1">
            নতুন প্রতিষ্ঠানের আবেদন দেখুন, কাগজপত্র, EIIN ও Institution Code যাচাই করুন এবং অনুমোদন বা বাতিল করুন।
        </p>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-slate-950 p-4 rounded-2xl border border-amber-500/30">
            <div class="text-xs text-amber-400 font-semibold">অপেক্ষমান আবেদন (Pending)</div>
            <div class="text-2xl font-extrabold font-mono text-white mt-1">{{ $counts['pending'] }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-emerald-500/30">
            <div class="text-xs text-emerald-400 font-semibold">অনুমোদিত প্রতিষ্ঠান</div>
            <div class="text-2xl font-extrabold font-mono text-emerald-400 mt-1">{{ $counts['active'] }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-rose-500/30">
            <div class="text-xs text-rose-400 font-semibold">বাতিলকৃত আবেদন</div>
            <div class="text-2xl font-extrabold font-mono text-rose-400 mt-1">{{ $counts['rejected'] }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-sky-500/30">
            <div class="text-xs text-sky-400 font-semibold">সম্পূর্ণ যাচাইকৃত</div>
            <div class="text-2xl font-extrabold font-mono text-sky-400 mt-1">{{ $counts['verified'] }}</div>
        </div>
    </div>

    @if($errors->any())
    <div class="rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-300">
        <i class="fa-solid fa-circle-exclamation mr-1.5"></i>{{ $errors->first() }}
    </div>
    @endif

    <!-- Status Filter Tabs & Search -->
    <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
        <div class="flex flex-wrap items-center gap-2">
            @foreach(['pending' => 'অপেক্ষমান (' . $counts['pending'] . ')', 'active' => 'অনুমোদিত (' . $counts['active'] . ')', 'rejected' => 'বাতিলকৃত (' . $counts['rejected'] . ')', 'all' => 'সকল আবেদন'] as $stKey => $stLabel)
                <a href="{{ route('super-admin.approvals', ['status' => $stKey, 'search' => $search]) }}"
                   class="px-3.5 py-1.5 rounded-xl font-bold border transition {{ $statusFilter === $stKey ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-900 text-slate-300 border-slate-700 hover:border-slate-600' }}">
                    {{ $stLabel }}
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('super-admin.approvals') }}" class="flex items-center gap-2">
            <input type="hidden" name="status" value="{{ $statusFilter }}">
            <input type="text" name="search" value="{{ $search }}" placeholder="নাম, EIIN, কোড বা ইমেইল..." class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:outline-none focus:border-emerald-500">
            <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold">খুঁজুন</button>
        </form>
    </div>

    <!-- Applications List -->
    <div class="space-y-5">
        @forelse($applications as $app)
        @php($chk = $verificationChecks[$app->id] ?? [])
        <div class="bg-slate-950 rounded-2xl border border-slate-800 shadow-lg overflow-hidden">
            <!-- Application Header -->
            <div class="p-5 border-b border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-extrabold text-white">{{ $app->name }}</h2>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase border
                            @if($app->status === 'active') bg-emerald-500/15 text-emerald-300 border-emerald-500/30
                            @elseif($app->status === 'rejected') bg-rose-500/15 text-rose-300 border-rose-500/30
                            @else bg-amber-500/15 text-amber-300 border-amber-500/30
                            @endif">
                            {{ $app->status === 'pending' ? 'অপেক্ষমান' : ($app->status === 'active' ? 'অনুমোদিত' : ($app->status === 'rejected' ? 'বাতিলকৃত' : $app->status)) }}
                        </span>
                        <span class="px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-[11px] text-slate-300">{{ $app->type_name }}</span>
                    </div>
                    <div class="text-xs text-slate-400 mt-1.5 flex flex-wrap items-center gap-3">
                        <span><i class="fa-solid fa-location-dot text-emerald-400 mr-1"></i>{{ $app->district }}, {{ $app->division }}</span>
                        <span><i class="fa-solid fa-phone text-slate-500 mr-1"></i>{{ $app->phone }}</span>
                        <span class="font-mono"><i class="fa-regular fa-envelope text-slate-500 mr-1"></i>{{ $app->email }}</span>
                        <span class="text-slate-500 font-mono">আবেদন: {{ $app->created_at?->format('d M Y, h:i A') }}</span>
                    </div>
                </div>

                <!-- Automated Verification Badges -->
                <div class="flex flex-wrap items-center gap-2 text-[11px]">
                    @if(! empty($chk['has_eiin']))
                        @if(! empty($chk['eiin_duplicate']))
                            <span class="px-2.5 py-1 rounded-lg bg-rose-500/15 text-rose-300 border border-rose-500/30 font-bold">
                                <i class="fa-solid fa-triangle-exclamation mr-1"></i>ডুপ্লিকেট EIIN!
                            </span>
                        @elseif(! empty($chk['eiin_valid_format']))
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 font-bold">
                                <i class="fa-solid fa-check mr-1"></i>EIIN ইউনিক (৬ ডিজিট)
                            </span>
                        @else
                            <span class="px-2.5 py-1 rounded-lg bg-amber-500/15 text-amber-300 border border-amber-500/30 font-bold">
                                <i class="fa-solid fa-circle-info mr-1"></i>EIIN যাচাই প্রয়োজন
                            </span>
                        @endif
                    @else
                        <span class="px-2.5 py-1 rounded-lg bg-slate-800 text-slate-400 border border-slate-700 font-semibold">EIIN দেওয়া হয়নি</span>
                    @endif

                    @if(! empty($chk['code_duplicate']))
                        <span class="px-2.5 py-1 rounded-lg bg-rose-500/15 text-rose-300 border border-rose-500/30 font-bold">
                            <i class="fa-solid fa-triangle-exclamation mr-1"></i>কোড ডুপ্লিকেট!
                        </span>
                    @else
                        <span class="px-2.5 py-1 rounded-lg bg-sky-500/15 text-sky-300 border border-sky-500/30 font-bold font-mono">
                            Code #{{ $app->code }} ইউনিক ✓
                        </span>
                    @endif

                    @if(! empty($chk['has_document']))
                        <a href="{{ route('super-admin.approvals.document', $app->id) }}" target="_blank" class="px-3 py-1 rounded-lg bg-indigo-600/20 hover:bg-indigo-600 text-indigo-300 hover:text-white border border-indigo-500/30 font-bold transition">
                            <i class="fa-solid fa-file-lines mr-1"></i>কাগজপত্র দেখুন ({{ Str::limit($app->documents_original_name ?? 'ডকুমেন্ট', 20) }})
                        </a>
                    @else
                        <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-slate-500 border border-slate-800">কাগজপত্র আপলোড হয়নি</span>
                    @endif
                </div>
            </div>

            <!-- Body Grid: Verification Checklist + Approve / Reject Actions -->
            <div class="p-5 grid grid-cols-1 lg:grid-cols-12 gap-5 text-xs">
                <!-- Left: Document, EIIN & Institution Code Verification Form -->
                <form action="{{ route('super-admin.approvals.verify', $app->id) }}" method="POST" class="lg:col-span-6 bg-slate-900/70 border border-slate-800 rounded-xl p-4 space-y-3">
                    @csrf
                    <div class="font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-shield-halved text-emerald-400"></i>
                        <span>কাগজপত্র, EIIN ও Institution Code যাচাইকরণ</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-400 font-semibold mb-1">EIIN নম্বর</label>
                            <input type="text" name="eiin" value="{{ $app->eiin }}" placeholder="৬ ডিজিটের EIIN" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-white font-mono focus:outline-none focus:border-emerald-500">
                        </div>
                        <div>
                            <label class="block text-slate-400 font-semibold mb-1">Institution Code *</label>
                            <input type="text" name="code" value="{{ $app->code }}" required class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-white font-mono focus:outline-none focus:border-emerald-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-1">
                        <label class="flex items-center gap-2 p-2 rounded-lg bg-slate-950 border border-slate-800 cursor-pointer text-slate-200">
                            <input type="checkbox" name="documents_verified" value="1" {{ $app->documents_verified ? 'checked' : '' }} class="rounded bg-slate-900 border-slate-600 text-emerald-500">
                            <span>কাগজপত্র যাচাই</span>
                        </label>
                        <label class="flex items-center gap-2 p-2 rounded-lg bg-slate-950 border border-slate-800 cursor-pointer text-slate-200">
                            <input type="checkbox" name="eiin_verified" value="1" {{ $app->eiin_verified ? 'checked' : '' }} class="rounded bg-slate-900 border-slate-600 text-emerald-500">
                            <span>EIIN যাচাই</span>
                        </label>
                        <label class="flex items-center gap-2 p-2 rounded-lg bg-slate-950 border border-slate-800 cursor-pointer text-slate-200">
                            <input type="checkbox" name="code_verified" value="1" {{ $app->code_verified ? 'checked' : '' }} class="rounded bg-slate-900 border-slate-600 text-emerald-500">
                            <span>Code যাচাই</span>
                        </label>
                    </div>

                    <div>
                        <label class="block text-slate-400 font-semibold mb-1">যাচাইকরণ নোট (ঐচ্ছিক)</label>
                        <input type="text" name="verification_notes" value="{{ $app->verification_notes }}" placeholder="যেমন: সরকারি অনুমোদন ও EIIN সনদ সঠিক..." class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-white focus:outline-none focus:border-emerald-500">
                    </div>

                    <button type="submit" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-emerald-300 border border-emerald-500/30 font-bold transition">
                        <i class="fa-solid fa-check-double mr-1"></i> যাচাইকরণ সংরক্ষণ করুন
                    </button>
                </form>

                <!-- Right: Approve & Reject Forms -->
                <div class="lg:col-span-6 space-y-3">
                    <!-- Approve Form -->
                    <form action="{{ route('super-admin.approvals.approve', $app->id) }}" method="POST" class="bg-emerald-950/25 border border-emerald-800/50 rounded-xl p-4 space-y-3">
                        @csrf
                        <div class="font-bold text-emerald-300 flex items-center gap-2">
                            <i class="fa-solid fa-circle-check"></i>
                            <span>প্রতিষ্ঠান অনুমোদন ও প্যানেল চালু করুন</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <input type="text" name="admin_password" placeholder="অ্যাডমিন পাসওয়ার্ড (খালি রাখলে অটো)" class="bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-white focus:outline-none focus:border-emerald-500">
                            <select name="student_app_enabled" class="bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-white">
                                <option value="0">স্টুডেন্ট অ্যাপ: পরে চালু করব</option>
                                <option value="1">স্টুডেন্ট অ্যাপ: এখনই চালু (৳১০০/মোবাইল)</option>
                            </select>
                        </div>
                        <button type="submit" class="w-full py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold shadow-md shadow-emerald-600/25 transition">
                            <i class="fa-solid fa-stamp mr-1.5"></i> প্রতিষ্ঠান অনুমোদন করুন (প্যানেল ও লিংক তৈরি হবে)
                        </button>
                    </form>

                    <!-- Reject Form -->
                    <form action="{{ route('super-admin.approvals.reject', $app->id) }}" method="POST" class="bg-rose-950/20 border border-rose-800/40 rounded-xl p-4 space-y-2.5">
                        @csrf
                        <div class="font-bold text-rose-300 flex items-center gap-2">
                            <i class="fa-solid fa-ban"></i>
                            <span>আবেদন বাতিল করুন</span>
                        </div>
                        @if($app->rejection_reason)
                            <div class="text-[11px] text-rose-300 bg-rose-500/10 border border-rose-500/20 rounded-lg p-2">
                                <strong>পূর্বের বাতিলের কারণ:</strong> {{ $app->rejection_reason }}
                            </div>
                        @endif
                        <div class="flex flex-col sm:flex-row gap-2">
                            <input type="text" name="rejection_reason" required placeholder="আবেদন বাতিলের সুনির্দিষ্ট কারণ লিখুন..." class="flex-1 bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-white focus:outline-none focus:border-rose-500">
                            <button type="submit" class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold flex-shrink-0 transition">
                                বাতিল করুন
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @empty
        <div class="bg-slate-950 rounded-2xl border border-slate-800 p-12 text-center text-xs text-slate-500">
            এই ক্যাটাগরিতে কোনো নিবন্ধন আবেদন পাওয়া যায়নি।
        </div>
        @endforelse
    </div>

    @if($applications->hasPages())
    <div>{{ $applications->links() }}</div>
    @endif
</div>
@endsection
