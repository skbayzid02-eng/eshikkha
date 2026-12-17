@extends('layouts.superadmin')

@section('title', 'Institution Panel Access Control & Portal Inspector')

@section('content')
<div
    class="space-y-6"
    x-data="{
        accessModalOpen: false,
        selectedInstId: null,
        selectedInstName: '',
        selectedInstCode: '',
        accessMode: 'read_only',
        durationMinutes: '30',
        reason: '',
        openAccessModal(id, name, code) {
            this.selectedInstId = id;
            this.selectedInstName = name;
            this.selectedInstCode = code;
            this.accessMode = 'read_only';
            this.durationMinutes = '30';
            this.reason = '';
            this.accessModalOpen = true;
        },
        accessActionUrl() {
            return '{{ url('/super-admin/institutions') }}/' + this.selectedInstId + '/access';
        }
    }"
>
    <!-- Header -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950/60 p-6 rounded-3xl border border-slate-800 shadow-xl flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/10 text-emerald-400 text-xs font-semibold mb-2 border border-emerald-500/20">
                <i class="fa-solid fa-shield-halved"></i>
                <span>Controlled Institution Panel Access (Read-Only Default + Audited Special Write)</span>
            </div>
            <h1 class="text-2xl font-extrabold text-white">প্রতিষ্ঠান, শিক্ষক ও স্টুডেন্ট পোর্টাল পরিদর্শন</h1>
            <p class="text-xs text-slate-400 mt-1">
                Super Admin নিরাপদ পর্যবেক্ষণ মোডে (Read-Only) যেকোনো প্রতিষ্ঠান প্যানেল দেখতে পারবেন। প্রতিটি প্রবেশের কারণ ও সময় সংরক্ষিত হয় এবং বিশেষ অনুমতি ছাড়া কোনো পরিবর্তন করা যায় না।
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 text-xs shrink-0">
            <div class="px-3.5 py-2 rounded-xl bg-slate-950 border border-slate-800 text-slate-300">
                সক্রিয় বিশেষ অ্যাক্সেস: <strong class="font-mono text-rose-300">{{ $activeSpecialSessionsCount }}টি</strong>
            </div>
            <div class="px-3.5 py-2 rounded-xl border {{ $canUseSpecialAccess ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300' : 'bg-sky-500/10 border-sky-500/30 text-sky-300' }}">
                <i class="fa-solid {{ $canUseSpecialAccess ? 'fa-key' : 'fa-eye' }} mr-1"></i>
                <span>{{ $canUseSpecialAccess ? 'Special Write অনুমোদিত' : 'শুধুমাত্র Read-Only অনুমোদিত' }}</span>
            </div>
        </div>
    </div>

    <!-- Validation Errors -->
    @if($errors->any())
    <div class="bg-rose-950/60 border border-rose-500/40 rounded-2xl p-4 text-rose-200 text-xs">
        <i class="fa-solid fa-triangle-exclamation text-rose-400 mr-1.5"></i>{{ $errors->first() }}
    </div>
    @endif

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
            <button type="submit" class="flex-1 bg-emerald-600 hover:bg-emerald-500 text-white font-bold py-2 rounded-xl transition cursor-pointer">খুঁজুন</button>
            <a href="{{ route('super-admin.portals') }}" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold transition">রিসেট</a>
        </div>
    </form>

    <!-- Institutions Controlled Entry -->
    <div class="bg-slate-950 rounded-2xl border border-slate-800 p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="text-sm font-bold text-white flex items-center gap-2">
                <i class="fa-solid fa-building-columns text-emerald-400"></i>
                <span>শিক্ষা প্রতিষ্ঠান প্যানেলসমূহ ({{ $institutions->count() }})</span>
            </h2>
            <span class="text-[11px] text-slate-400">প্রবেশের আগে কারণ ও অ্যাক্সেস মোড নির্বাচন করতে হবে</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($institutions as $inst)
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-3.5 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="font-bold text-xs text-white truncate">{{ $inst->name }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5 font-mono">#{{ $inst->code }} • {{ $inst->teachers_count }} শিক্ষক • {{ $inst->students_count }} শিক্ষার্থী</div>
                </div>
                <button
                    type="button"
                    @click="openAccessModal({{ $inst->id }}, @js($inst->name), @js($inst->code))"
                    class="px-3 py-1.5 rounded-lg bg-emerald-600/20 hover:bg-emerald-600 text-emerald-300 hover:text-white border border-emerald-500/30 text-[11px] font-bold shrink-0 transition cursor-pointer"
                >
                    <i class="fa-solid fa-eye mr-1"></i>পর্যবেক্ষণ / প্রবেশ
                </button>
            </div>
            @endforeach
        </div>
    </div>

    <!-- Controlled Access Session History & Revocation Table -->
    <div class="bg-slate-950 rounded-2xl border border-slate-800 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-clock-rotate-left text-amber-400"></i>
                    <span>প্রতিষ্ঠান প্যানেল প্রবেশের কারণ, সময় ও বিশেষ অ্যাক্সেস লগ</span>
                </h2>
                <p class="text-[11px] text-slate-400 mt-0.5">কোন অ্যাডমিন কখন, কোন কারণে এবং কোন মোডে (Read-Only / Special Write) প্রতিষ্ঠান প্যানেলে প্রবেশ করেছেন।</p>
            </div>
            <span class="text-xs px-2.5 py-1 rounded-full bg-slate-900 border border-slate-800 text-slate-300 font-mono">
                সর্বশেষ {{ $recentAccessSessions->count() }}টি সেশন
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-900 text-slate-400 uppercase text-[11px] border-b border-slate-800">
                        <th class="px-4 py-3">অ্যাডমিন ও প্রতিষ্ঠান</th>
                        <th class="px-4 py-3">অ্যাক্সেস মোড</th>
                        <th class="px-4 py-3">প্রবেশের কারণ</th>
                        <th class="px-4 py-3">প্রবেশ ও প্রস্থানের সময়</th>
                        <th class="px-4 py-3">স্ট্যাটাস</th>
                        <th class="px-4 py-3 text-right">নিয়ন্ত্রণ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/80">
                    @forelse($recentAccessSessions as $sessionItem)
                    <tr class="hover:bg-slate-900/50">
                        <td class="px-4 py-3 align-top">
                            <div class="font-bold text-white">{{ $sessionItem->actor_name }}</div>
                            <div class="text-[11px] text-emerald-400 mt-0.5">
                                {{ $sessionItem->institution?->name ?? 'Institution #'.$sessionItem->institution_id }}
                                @if($sessionItem->institution?->code)
                                    <span class="font-mono text-slate-400">(#{{ $sessionItem->institution->code }})</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3 align-top">
                            <span class="inline-flex px-2.5 py-0.5 rounded-full border text-[10px] font-bold {{ $sessionItem->modeBadgeClass() }}">
                                {{ $sessionItem->modeLabel() }}
                            </span>
                            @if($sessionItem->expires_at)
                                <div class="text-[10px] text-slate-400 font-mono mt-1">মেয়াদ: {{ $sessionItem->expires_at->format('h:i:s A') }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 align-top max-w-xs text-slate-200">
                            {{ $sessionItem->reason }}
                        </td>
                        <td class="px-4 py-3 align-top font-mono text-[11px] text-slate-300">
                            <div>প্রবেশ: {{ $sessionItem->entered_at?->format('d M Y, h:i:s A') }}</div>
                            @if($sessionItem->exited_at)
                                <div class="text-slate-500">শেষ: {{ $sessionItem->exited_at->format('d M Y, h:i:s A') }}</div>
                            @endif
                            @if($sessionItem->ip_address)
                                <div class="text-[10px] text-slate-500">IP: {{ $sessionItem->ip_address }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 align-top">
                            <span class="inline-flex px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $sessionItem->statusBadgeClass() }}">
                                {{ $sessionItem->statusLabel() }}
                            </span>
                        </td>
                        <td class="px-4 py-3 align-top text-right whitespace-nowrap">
                            @if($canUseSpecialAccess && $sessionItem->status === 'active' && ! $sessionItem->isExpired())
                                <form action="{{ route('super-admin.portals.sessions.revoke', $sessionItem->id) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-600/20 hover:bg-rose-600 text-rose-300 hover:text-white border border-rose-500/30 text-[11px] font-semibold transition cursor-pointer">
                                        <i class="fa-solid fa-ban mr-1"></i>বাতিল (Revoke)
                                    </button>
                                </form>
                            @else
                                <span class="text-[11px] text-slate-600">—</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center text-slate-500">এখনো কোনো প্রতিষ্ঠান প্যানেল প্রবেশ লগ রেকর্ড হয়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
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
                <span class="text-[11px] text-slate-400">Read-Only পরিদর্শন</span>
            </div>
            <div class="divide-y divide-slate-800 max-h-[460px] overflow-y-auto">
                @forelse($teachers as $teacher)
                <div class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-900/60 transition">
                    <div class="min-w-0">
                        <div class="font-bold text-xs text-white truncate">{{ $teacher->name }}</div>
                        <div class="text-[11px] text-slate-400 truncate">{{ $teacher->designation ?? 'শিক্ষক' }} • {{ $teacher->institution?->name }}</div>
                        <div class="text-[10px] text-slate-500 font-mono">{{ $teacher->email ?? $teacher->phone }}</div>
                    </div>
                    <a href="{{ route('super-admin.teachers.inspect', $teacher->id) }}" class="px-3 py-1.5 rounded-lg bg-teal-600/20 hover:bg-teal-600 text-teal-300 hover:text-white border border-teal-500/30 text-[11px] font-bold shrink-0 transition">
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
                <span class="text-[11px] text-slate-400">Read-Only পরিদর্শন</span>
            </div>
            <div class="divide-y divide-slate-800 max-h-[460px] overflow-y-auto">
                @forelse($students as $student)
                <div class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-900/60 transition">
                    <div class="min-w-0">
                        <div class="font-bold text-xs text-white truncate">{{ $student->name }} <span class="text-indigo-400 font-mono">(রোল #{{ $student->roll_number }})</span></div>
                        <div class="text-[11px] text-slate-400 truncate">{{ $student->academicClass?->name ?? 'শ্রেণি' }}{{ $student->section ? ' • ' . $student->section->name : '' }} — {{ $student->institution?->name }}</div>
                        <div class="text-[10px] text-slate-500 font-mono">{{ $student->admission_number }}</div>
                    </div>
                    <a href="{{ route('super-admin.students.inspect', $student->id) }}" class="px-3 py-1.5 rounded-lg bg-indigo-600/20 hover:bg-indigo-600 text-indigo-300 hover:text-white border border-indigo-500/30 text-[11px] font-bold shrink-0 transition">
                        <i class="fa-solid fa-eye mr-1"></i>স্টুডেন্ট অ্যাপ দেখুন
                    </a>
                </div>
                @empty
                <div class="p-8 text-center text-xs text-slate-500">কোনো শিক্ষার্থী পাওয়া যায়নি।</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Controlled Institution Access Modal -->
    <div
        x-show="accessModalOpen"
        style="display: none;"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 backdrop-blur-sm p-4"
        @keydown.escape.window="accessModalOpen = false"
    >
        <div @click.away="accessModalOpen = false" class="w-full max-w-lg bg-slate-900 border border-slate-700 rounded-2xl p-6 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <div class="text-[11px] font-semibold text-emerald-400 uppercase tracking-wider">Institution Panel Access Control</div>
                    <h3 class="text-lg font-bold text-white mt-0.5" x-text="selectedInstName"></h3>
                    <div class="text-xs text-slate-400 font-mono" x-text="'প্রতিষ্ঠান কোড: #' + selectedInstCode"></div>
                </div>
                <button type="button" @click="accessModalOpen = false" class="text-slate-400 hover:text-white cursor-pointer">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <form :action="accessActionUrl()" method="POST" class="space-y-4 text-xs">
                @csrf

                <!-- Access Mode Selection -->
                <div>
                    <label class="block text-slate-300 font-semibold mb-2">১. অ্যাক্সেস মোড নির্বাচন করুন *</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <label
                            class="p-3 rounded-xl border cursor-pointer transition"
                            :class="accessMode === 'read_only' ? 'bg-sky-500/15 border-sky-500 text-sky-200' : 'bg-slate-950 border-slate-800 text-slate-300'"
                        >
                            <input type="radio" name="access_mode" value="read_only" x-model="accessMode" class="hidden">
                            <div class="font-bold flex items-center gap-1.5">
                                <i class="fa-solid fa-eye text-sky-400"></i>
                                <span>পর্যবেক্ষণ মোড (Read-Only)</span>
                            </div>
                            <div class="text-[10px] text-slate-400 mt-1">সব তথ্য দেখতে পারবেন, কিন্তু কোনো পরিবর্তন করা যাবে না।</div>
                        </label>

                        @if($canUseSpecialAccess)
                        <label
                            class="p-3 rounded-xl border cursor-pointer transition"
                            :class="accessMode === 'special_write' ? 'bg-rose-500/15 border-rose-500 text-rose-200' : 'bg-slate-950 border-slate-800 text-slate-300'"
                        >
                            <input type="radio" name="access_mode" value="special_write" x-model="accessMode" class="hidden">
                            <div class="font-bold flex items-center gap-1.5">
                                <i class="fa-solid fa-key text-rose-400"></i>
                                <span>বিশেষ পরিবর্তন অ্যাক্সেস</span>
                            </div>
                            <div class="text-[10px] text-slate-400 mt-1">নির্দিষ্ট মেয়াদ ও অডিট লগসহ জরুরি পরিবর্তনের অনুমতি।</div>
                        </label>
                        @else
                        <div class="p-3 rounded-xl border bg-slate-950/60 border-slate-800 text-slate-500 opacity-70">
                            <div class="font-bold flex items-center gap-1.5">
                                <i class="fa-solid fa-lock"></i>
                                <span>বিশেষ অ্যাক্সেস (অনুমতি নেই)</span>
                            </div>
                            <div class="text-[10px] mt-1">এই অ্যাকাউন্টে Special Write অনুমতি দেওয়া হয়নি।</div>
                        </div>
                        @endif
                    </div>
                </div>

                <!-- Special Write Expiry Duration -->
                <div x-show="accessMode === 'special_write'" style="display: none;">
                    <label class="block text-rose-300 font-semibold mb-1.5">বিশেষ অ্যাক্সেসের মেয়াদ (স্বয়ংক্রিয়ভাবে শেষ হবে)</label>
                    <select name="duration_minutes" x-model="durationMinutes" class="w-full bg-slate-950 border border-rose-500/40 rounded-xl px-3 py-2 text-white focus:outline-none">
                        <option value="15">১৫ মিনিট (জরুরি সংশোধন)</option>
                        <option value="30">৩০ মিনিট (স্ট্যান্ডার্ড সাপোর্ট)</option>
                        <option value="60">৬০ মিনিট (বিস্তারিত কারিগরি সহায়তা)</option>
                    </select>
                </div>

                <!-- Mandatory Reason -->
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">২. প্রবেশের সুনির্দিষ্ট কারণ লিখুন * (অডিট লগে সংরক্ষিত হবে)</label>
                    <div class="flex flex-wrap gap-1.5 mb-2">
                        @foreach(['অভিযোগ ও সাপোর্ট যাচাই', 'কারিগরি ত্রুটি পর্যবেক্ষণ', 'হাজিরা ও রেজাল্ট অডিট', 'প্রতিষ্ঠান অনুরোধে সহায়তা'] as $preset)
                            <button type="button" @click="reason = @js($preset)" class="px-2 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[10px] cursor-pointer">
                                {{ $preset }}
                            </button>
                        @endforeach
                    </div>
                    <textarea
                        name="reason"
                        x-model="reason"
                        rows="3"
                        required
                        minlength="5"
                        placeholder="কেন এই প্রতিষ্ঠান প্যানেলে প্রবেশ করছেন তা স্পষ্টভাবে লিখুন..."
                        class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="accessModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-semibold cursor-pointer">
                        বাতিল
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2 rounded-xl font-bold text-white transition cursor-pointer"
                        :class="accessMode === 'special_write' ? 'bg-rose-600 hover:bg-rose-500' : 'bg-emerald-600 hover:bg-emerald-500'"
                    >
                        <i class="fa-solid mr-1.5" :class="accessMode === 'special_write' ? 'fa-key' : 'fa-eye'"></i>
                        <span x-text="accessMode === 'special_write' ? 'বিশেষ অ্যাক্সেসে প্রবেশ করুন' : 'পর্যবেক্ষণ মোডে প্রবেশ করুন'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
