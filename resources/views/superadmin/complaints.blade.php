@extends('layouts.superadmin')

@section('title', 'Complaint & Support Center')
@section('page-title', 'অভিযোগ ও সাপোর্ট সেন্টার')

@section('content')
<div
    class="space-y-6"
    x-data="{
        showNewComplaint: {{ $errors->any() ? 'true' : 'false' }},
        complainantType: @js(old('complainant_type', in_array($tab, ['institution', 'teacher', 'student', 'guardian'], true) ? $tab : 'institution'))
    }"
>
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950/60 border border-slate-800 rounded-2xl p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 text-xs font-semibold px-3 py-1 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 mb-2">
                <i class="fa-solid fa-headset"></i>
                <span>National Complaint &amp; Support Center</span>
            </div>
            <h1 class="text-2xl font-bold text-white">Complaint &amp; Support Center</h1>
            <p class="text-sm text-slate-400 mt-1">
                প্রতিষ্ঠান, শিক্ষক, শিক্ষার্থী ও অভিভাবকের অভিযোগ গ্রহণ, লাইভ স্ট্যাটাস পর্যবেক্ষণ, দ্রুত সমাধান এবং সম্পূর্ণ সমাধান ইতিহাস সংরক্ষণ।
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <div class="flex flex-wrap items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-950/90 border border-slate-700 text-xs">
                <a href="tel:{{ \App\Models\Complaint::SUPPORT_PHONE }}" class="font-mono font-bold text-emerald-400 hover:text-emerald-300 flex items-center gap-1.5">
                    <i class="fa-solid fa-phone"></i>
                    <span>{{ \App\Models\Complaint::SUPPORT_PHONE }}</span>
                </a>
                <span class="text-slate-600">|</span>
                <a href="mailto:{{ \App\Models\Complaint::SUPPORT_EMAIL }}" class="font-semibold text-sky-300 hover:text-sky-200 flex items-center gap-1.5">
                    <i class="fa-solid fa-envelope"></i>
                    <span>{{ \App\Models\Complaint::SUPPORT_EMAIL }}</span>
                </a>
            </div>

            <button
                type="button"
                @click="showNewComplaint = !showNewComplaint"
                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold text-xs shadow-lg shadow-emerald-600/20 transition cursor-pointer"
            >
                <i class="fa-solid" :class="showNewComplaint ? 'fa-chevron-up' : 'fa-plus'"></i>
                <span x-text="showNewComplaint ? 'ফর্ম বন্ধ করুন' : 'নতুন অভিযোগ গ্রহণ করুন'"></span>
            </button>
        </div>
    </div>

    <!-- Validation Errors -->
    @if($errors->any())
    <div class="bg-rose-950/60 border border-rose-500/40 rounded-2xl p-4 text-rose-200 text-sm">
        <div class="font-semibold flex items-center gap-2 mb-1">
            <i class="fa-solid fa-triangle-exclamation text-rose-400"></i>
            <span>ত্রুটি পাওয়া গেছে:</span>
        </div>
        <ul class="list-disc list-inside space-y-0.5 text-xs text-rose-200/90">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>মোট অভিযোগ</span>
                <i class="fa-solid fa-inbox text-slate-400"></i>
            </div>
            <div class="text-2xl font-bold text-white mt-1.5 font-mono">{{ number_format($kpis['total']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">সব উৎস মিলিয়ে</div>
        </div>

        <div class="bg-slate-950/80 border border-rose-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>খোলা / পর্যালোচনাধীন</span>
                <i class="fa-solid fa-envelope-open-text text-rose-400"></i>
            </div>
            <div class="text-2xl font-bold text-rose-300 mt-1.5 font-mono">{{ number_format($kpis['open']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Open &amp; In Review</div>
        </div>

        <div class="bg-slate-950/80 border border-sky-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>সমাধান প্রক্রিয়াধীন</span>
                <i class="fa-solid fa-spinner text-sky-400"></i>
            </div>
            <div class="text-2xl font-bold text-sky-300 mt-1.5 font-mono">{{ number_format($kpis['in_progress']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">In Progress</div>
        </div>

        <div class="bg-slate-950/80 border border-emerald-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>সমাধানকৃত ও বন্ধ</span>
                <i class="fa-solid fa-circle-check text-emerald-400"></i>
            </div>
            <div class="text-2xl font-bold text-emerald-400 mt-1.5 font-mono">{{ number_format($kpis['resolved']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Resolved &amp; Closed</div>
        </div>

        <div class="bg-slate-950/80 border border-amber-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>জরুরি (অমীমাংসিত)</span>
                <i class="fa-solid fa-fire text-amber-400"></i>
            </div>
            <div class="text-2xl font-bold text-amber-300 mt-1.5 font-mono">{{ number_format($kpis['urgent_open']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Urgent Priority</div>
        </div>
    </div>

    <!-- New Complaint Intake Form -->
    <div x-show="showNewComplaint" x-transition style="display: none;" class="bg-slate-950 border border-emerald-500/30 rounded-2xl p-6 shadow-2xl">
        <div class="flex items-center justify-between mb-5">
            <div>
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-file-circle-plus text-emerald-400"></i>
                    <span>নতুন অভিযোগ গ্রহণ ও টিকিট তৈরি করুন</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">প্রতিষ্ঠান, শিক্ষক, শিক্ষার্থী বা অভিভাবকের অভিযোগ নিবন্ধন করে সাথে সাথে ট্র্যাকিং টিকিট নম্বর তৈরি করুন।</p>
            </div>
            <button type="button" @click="showNewComplaint = false" class="text-slate-400 hover:text-white text-sm cursor-pointer">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form action="{{ route('super-admin.complaints.store') }}" method="POST" class="space-y-5 text-xs">
            @csrf

            <!-- Complainant Type Selector -->
            <div>
                <label class="block text-slate-300 font-semibold mb-2">১. অভিযোগকারীর ধরন নির্বাচন করুন *</label>
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    @foreach(\App\Models\Complaint::complainantTypeCatalog() as $typeKey => $meta)
                    <label
                        class="flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition"
                        :class="complainantType === '{{ $typeKey }}' ? 'bg-emerald-600/20 border-emerald-500 text-emerald-300 font-bold' : 'bg-slate-900 border-slate-700 text-slate-300 hover:border-slate-600'"
                    >
                        <input type="radio" name="complainant_type" value="{{ $typeKey }}" x-model="complainantType" class="hidden">
                        <i class="fa-solid {{ $meta['icon'] }} text-sm"></i>
                        <span>{{ $meta['label'] }}-এর অভিযোগ</span>
                    </label>
                    @endforeach
                </div>
            </div>

            <!-- Dynamic Entity Selectors -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">
                        শিক্ষা প্রতিষ্ঠান
                        <span x-show="complainantType === 'institution'" class="text-rose-400">*</span>
                    </label>
                    <select name="institution_id" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                        <option value="">— প্রতিষ্ঠান নির্বাচন করুন —</option>
                        @foreach($institutions as $inst)
                            <option value="{{ $inst->id }}" {{ (string) old('institution_id') === (string) $inst->id ? 'selected' : '' }}>
                                {{ $inst->name }} (#{{ $inst->code }} • {{ $inst->district }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div x-show="complainantType === 'teacher'" style="display: none;">
                    <label class="block text-slate-300 font-semibold mb-1.5">শিক্ষক নির্বাচন (ঐচ্ছিক)</label>
                    <select name="teacher_id" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                        <option value="">— তালিকা থেকে শিক্ষক বাছুন —</option>
                        @foreach($teachers as $teacher)
                            <option value="{{ $teacher->id }}" {{ (string) old('teacher_id') === (string) $teacher->id ? 'selected' : '' }}>
                                {{ $teacher->name }} ({{ $teacher->employee_id ?? 'ID#'.$teacher->id }} • {{ $teacher->institution?->name }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div x-show="complainantType === 'student' || complainantType === 'guardian'" style="display: none;">
                    <label class="block text-slate-300 font-semibold mb-1.5">
                        <span x-text="complainantType === 'guardian' ? 'সংশ্লিষ্ট শিক্ষার্থী (ঐচ্ছিক)' : 'শিক্ষার্থী নির্বাচন (ঐচ্ছিক)'"></span>
                    </label>
                    <select name="student_id" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                        <option value="">— তালিকা থেকে শিক্ষার্থী বাছুন —</option>
                        @foreach($students as $student)
                            <option value="{{ $student->id }}" {{ (string) old('student_id') === (string) $student->id ? 'selected' : '' }}>
                                {{ $student->name }} (রোল: {{ $student->roll_number ?? 'N/A' }} • {{ $student->institution?->name }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div x-show="complainantType === 'guardian'" style="display: none;">
                    <label class="block text-slate-300 font-semibold mb-1.5">অভিভাবক অ্যাকাউন্ট (ঐচ্ছিক)</label>
                    <select name="complainant_user_id" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                        <option value="">— অভিভাবক অ্যাকাউন্ট বাছুন —</option>
                        @foreach($guardians as $guardian)
                            <option value="{{ $guardian->id }}" {{ (string) old('complainant_user_id') === (string) $guardian->id ? 'selected' : '' }}>
                                {{ $guardian->name }} ({{ $guardian->phone ?? $guardian->email }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">অভিযোগকারীর নাম (না দিলে স্বয়ংক্রিয় নেবে)</label>
                    <input type="text" name="complainant_name" value="{{ old('complainant_name') }}" placeholder="যেমন: মো. করিম উদ্দিন / প্রধান শিক্ষক..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">মোবাইল নম্বর</label>
                    <input type="text" name="complainant_phone" value="{{ old('complainant_phone') }}" placeholder="017XXXXXXXX" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">ইমেইল (ঐচ্ছিক)</label>
                    <input type="email" name="complainant_email" value="{{ old('complainant_email') }}" placeholder="name@example.com" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>
            </div>

            <!-- Category, Priority, Assignee -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">অভিযোগের ক্যাটাগরি *</label>
                    <select name="category" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                        @foreach(\App\Models\Complaint::categoryCatalog() as $catKey => $catLabel)
                            <option value="{{ $catKey }}" {{ old('category', 'general') === $catKey ? 'selected' : '' }}>{{ $catLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">অগ্রাধিকার (Priority) *</label>
                    <select name="priority" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                        <option value="low" {{ old('priority') === 'low' ? 'selected' : '' }}>নিম্ন (Low)</option>
                        <option value="medium" {{ old('priority', 'medium') === 'medium' ? 'selected' : '' }}>মধ্যম (Medium)</option>
                        <option value="high" {{ old('priority') === 'high' ? 'selected' : '' }}>উচ্চ (High)</option>
                        <option value="urgent" {{ old('priority') === 'urgent' ? 'selected' : '' }}>জরুরি (Urgent)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">দায়িত্বপ্রাপ্ত কর্মকর্তা (ঐচ্ছিক)</label>
                    <select name="assigned_to_user_id" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                        <option value="">— এখনো নির্ধারিত নয় —</option>
                        @foreach($supportStaff as $staff)
                            <option value="{{ $staff->id }}" {{ (string) old('assigned_to_user_id') === (string) $staff->id ? 'selected' : '' }}>
                                {{ $staff->name }} ({{ $staff->admin_role_title ?? $staff->adminRoleBadgeLabel() }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Subject & Description -->
            <div>
                <label class="block text-slate-300 font-semibold mb-1.5">অভিযোগের বিষয় (Subject) *</label>
                <input type="text" name="subject" value="{{ old('subject') }}" required placeholder="সংক্ষিপ্ত শিরোনাম লিখুন..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
            </div>

            <div>
                <label class="block text-slate-300 font-semibold mb-1.5">বিস্তারিত বিবরণ *</label>
                <textarea name="description" rows="4" required placeholder="সমস্যা বা অভিযোগের পূর্ণাঙ্গ বিবরণ লিখুন..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">{{ old('description') }}</textarea>
            </div>

            <div class="flex items-center justify-end gap-3">
                <button type="button" @click="showNewComplaint = false" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-semibold transition cursor-pointer">
                    বাতিল
                </button>
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold shadow-lg shadow-emerald-600/25 transition cursor-pointer">
                    <i class="fa-solid fa-paper-plane mr-1.5"></i> অভিযোগ গ্রহণ ও টিকিট তৈরি করুন
                </button>
            </div>
        </form>
    </div>

    <!-- Source Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-800 pb-3">
        @php
            $tabs = [
                'all' => ['label' => 'সব অভিযোগ', 'icon' => 'fa-layer-group', 'count' => $kpis['total']],
                'institution' => ['label' => 'প্রতিষ্ঠান', 'icon' => 'fa-building-columns', 'count' => $kpis['by_type']['institution']],
                'teacher' => ['label' => 'শিক্ষক', 'icon' => 'fa-chalkboard-user', 'count' => $kpis['by_type']['teacher']],
                'student' => ['label' => 'শিক্ষার্থী', 'icon' => 'fa-user-graduate', 'count' => $kpis['by_type']['student']],
                'guardian' => ['label' => 'অভিভাবক', 'icon' => 'fa-people-roof', 'count' => $kpis['by_type']['guardian']],
                'resolved' => ['label' => 'সমাধান ও ইতিহাস', 'icon' => 'fa-clock-rotate-left', 'count' => $kpis['resolved']],
            ];
        @endphp
        @foreach($tabs as $tabKey => $tabInfo)
            <a
                href="{{ route('super-admin.complaints', array_filter(['tab' => $tabKey, 'institution_id' => $institutionId, 'search' => $search])) }}"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold border transition {{ $tab === $tabKey ? 'bg-emerald-600 text-white border-emerald-500 shadow-lg shadow-emerald-600/20' : 'bg-slate-950 text-slate-300 border-slate-800 hover:border-slate-700 hover:text-white' }}"
            >
                <i class="fa-solid {{ $tabInfo['icon'] }}"></i>
                <span>{{ $tabInfo['label'] }}</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono {{ $tab === $tabKey ? 'bg-white/20 text-white' : 'bg-slate-800 text-slate-400' }}">
                    {{ $tabInfo['count'] }}
                </span>
            </a>
        @endforeach
    </div>

    <!-- Search & Filters -->
    <form method="GET" action="{{ route('super-admin.complaints') }}" class="bg-slate-950 border border-slate-800 rounded-2xl p-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-3 text-xs">
        <input type="hidden" name="tab" value="{{ $tab }}">

        <div class="lg:col-span-2 relative">
            <i class="fa-solid fa-magnifying-glass text-slate-500 absolute left-3 top-1/2 -translate-y-1/2"></i>
            <input
                type="text"
                name="search"
                value="{{ $search }}"
                placeholder="টিকিট নম্বর, বিষয়, অভিযোগকারীর নাম বা ফোন..."
                class="w-full bg-slate-900 border border-slate-700 rounded-xl pl-9 pr-3 py-2 text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none"
            >
        </div>

        <select name="status" class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
            <option value="">সব স্ট্যাটাস</option>
            @foreach(\App\Models\Complaint::STATUSES as $st)
                <option value="{{ $st }}" {{ $statusFilter === $st ? 'selected' : '' }}>{{ \App\Models\Complaint::statusLabelFor($st) }}</option>
            @endforeach
        </select>

        <select name="priority" class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
            <option value="">সব অগ্রাধিকার</option>
            <option value="urgent" {{ $priorityFilter === 'urgent' ? 'selected' : '' }}>জরুরি (Urgent)</option>
            <option value="high" {{ $priorityFilter === 'high' ? 'selected' : '' }}>উচ্চ (High)</option>
            <option value="medium" {{ $priorityFilter === 'medium' ? 'selected' : '' }}>মধ্যম (Medium)</option>
            <option value="low" {{ $priorityFilter === 'low' ? 'selected' : '' }}>নিম্ন (Low)</option>
        </select>

        <select name="institution_id" class="bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
            <option value="">সব প্রতিষ্ঠান</option>
            @foreach($institutions as $inst)
                <option value="{{ $inst->id }}" {{ $institutionId === $inst->id ? 'selected' : '' }}>{{ $inst->name }}</option>
            @endforeach
        </select>

        <div class="flex items-center gap-2">
            <button type="submit" class="flex-1 bg-emerald-600 hover:bg-emerald-500 text-white font-semibold py-2 px-3 rounded-xl transition cursor-pointer">
                <i class="fa-solid fa-filter mr-1"></i> ফিল্টার
            </button>
            <a href="{{ route('super-admin.complaints', ['tab' => $tab]) }}" class="bg-slate-800 hover:bg-slate-700 text-slate-300 font-semibold py-2 px-3 rounded-xl transition" title="রিসেট">
                <i class="fa-solid fa-rotate-left"></i>
            </a>
        </div>
    </form>

    <!-- Main Content Grid: Complaints Table + Live History Feed -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
        <!-- Complaints Table -->
        <div class="xl:col-span-9 bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden shadow-lg">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-list-check text-emerald-400"></i>
                    <span>অভিযোগ ও সাপোর্ট টিকিট তালিকা</span>
                </h2>
                <span class="text-xs text-slate-400 font-mono">মোট {{ $complaints->total() }}টি টিকিট</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-900/80 text-slate-400 uppercase text-[11px] border-b border-slate-800">
                            <th class="px-4 py-3">টিকিট ও উৎস</th>
                            <th class="px-4 py-3">অভিযোগকারী ও প্রতিষ্ঠান</th>
                            <th class="px-4 py-3">বিষয় ও ক্যাটাগরি</th>
                            <th class="px-4 py-3">অগ্রাধিকার</th>
                            <th class="px-4 py-3">স্ট্যাটাস</th>
                            <th class="px-4 py-3 text-right">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @forelse($complaints as $complaint)
                        <tr class="hover:bg-slate-900/60 transition">
                            <td class="px-4 py-3.5 align-top">
                                <a href="{{ route('super-admin.complaints.show', $complaint->id) }}" class="font-mono font-bold text-emerald-400 hover:text-emerald-300">
                                    {{ $complaint->ticket_no }}
                                </a>
                                <div class="mt-1.5">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[10px] font-semibold {{ $complaint->complainantTypeBadgeClass() }}">
                                        <i class="fa-solid {{ $complaint->complainantTypeIcon() }}"></i>
                                        <span>{{ $complaint->complainantTypeLabel() }}</span>
                                    </span>
                                </div>
                                <div class="text-[10px] text-slate-500 mt-1 font-mono">{{ $complaint->created_at?->format('d M Y, h:i A') }}</div>
                            </td>

                            <td class="px-4 py-3.5 align-top">
                                <div class="font-semibold text-white">{{ $complaint->complainant_name }}</div>
                                @if($complaint->complainant_phone)
                                    <div class="text-[11px] text-slate-400 font-mono">{{ $complaint->complainant_phone }}</div>
                                @endif
                                @if($complaint->institution)
                                    <div class="text-[11px] text-emerald-400/90 mt-0.5 truncate max-w-[200px]" title="{{ $complaint->institution->name }}">
                                        <i class="fa-solid fa-building-columns text-[10px] mr-1"></i>{{ $complaint->institution->name }}
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-3.5 align-top max-w-xs">
                                <a href="{{ route('super-admin.complaints.show', $complaint->id) }}" class="font-semibold text-slate-100 hover:text-emerald-400 line-clamp-1">
                                    {{ $complaint->subject }}
                                </a>
                                <div class="text-[11px] text-slate-400 mt-0.5 line-clamp-2">{{ $complaint->description }}</div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                                    <span class="px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-[10px] text-slate-300">
                                        {{ $complaint->categoryLabel() }}
                                    </span>
                                    @if($complaint->problem_area)
                                    <span class="px-2 py-0.5 rounded bg-indigo-500/15 border border-indigo-500/30 text-[10px] text-indigo-300">
                                        {{ $complaint->problem_area }}
                                    </span>
                                    @endif
                                    @php $attCount = count($complaint->normalizedAttachments()); @endphp
                                    @if($attCount > 0)
                                    <span class="px-2 py-0.5 rounded bg-emerald-500/15 border border-emerald-500/30 text-[10px] text-emerald-300 font-semibold">
                                        <i class="fa-solid fa-paperclip mr-0.5"></i>{{ $attCount }} ফাইল/মিডিয়া
                                    </span>
                                    @endif
                                    <span class="text-[10px] text-slate-500">
                                        <i class="fa-solid fa-clock-rotate-left mr-0.5"></i>ইতিহাস: {{ $complaint->histories_count }}টি
                                    </span>
                                </div>
                            </td>

                            <td class="px-4 py-3.5 align-top">
                                <span class="inline-flex px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $complaint->priorityBadgeClass() }}">
                                    {{ $complaint->priorityLabel() }}
                                </span>
                                @if($complaint->assignedTo)
                                    <div class="text-[10px] text-slate-400 mt-1.5 truncate max-w-[130px]" title="দায়িত্বপ্রাপ্ত: {{ $complaint->assignedTo->name }}">
                                        <i class="fa-solid fa-user-check text-sky-400 mr-1"></i>{{ $complaint->assignedTo->name }}
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-3.5 align-top">
                                <span class="inline-flex px-2.5 py-1 rounded-full border text-[10px] font-bold {{ $complaint->statusBadgeClass() }}">
                                    {{ $complaint->statusLabel() }}
                                </span>
                                @if($complaint->resolved_at)
                                    <div class="text-[10px] text-emerald-400/90 mt-1 font-mono">
                                        সমাধান: {{ $complaint->resolved_at->format('d M Y') }}
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-3.5 align-top text-right whitespace-nowrap">
                                <a
                                    href="{{ route('super-admin.complaints.show', $complaint->id) }}"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600/20 hover:bg-emerald-600 text-emerald-300 hover:text-white border border-emerald-500/30 font-semibold transition"
                                >
                                    <i class="fa-solid fa-wrench"></i>
                                    <span>বিস্তারিত ও সমাধান</span>
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-slate-500">
                                <i class="fa-solid fa-headset text-3xl text-slate-700 mb-2 block"></i>
                                এই ফিল্টারে এখনো কোনো অভিযোগ পাওয়া যায়নি।
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($complaints->hasPages())
            <div class="px-5 py-3.5 border-t border-slate-800">
                {{ $complaints->links() }}
            </div>
            @endif
        </div>

        <!-- Recent Complaint History Feed -->
        <div class="xl:col-span-3 bg-slate-950 border border-slate-800 rounded-2xl p-5 shadow-lg h-fit">
            <h2 class="text-sm font-bold text-white flex items-center gap-2 mb-4">
                <i class="fa-solid fa-clock-rotate-left text-emerald-400"></i>
                <span>সাম্প্রতিক সমাধান ও ইতিহাস</span>
            </h2>

            <div class="space-y-3">
                @forelse($recentHistories as $history)
                <div class="bg-slate-900/80 border border-slate-800 rounded-xl p-3 text-xs space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-2 py-0.5 rounded-full border text-[10px] font-semibold {{ $history->actionBadgeClass() }}">
                            {{ $history->actionLabel() }}
                        </span>
                        <span class="text-[10px] text-slate-500 font-mono">{{ $history->created_at?->diffForHumans() }}</span>
                    </div>

                    @if($history->complaint)
                    <a href="{{ route('super-admin.complaints.show', $history->complaint->id) }}" class="block font-mono text-[11px] font-bold text-emerald-400 hover:text-emerald-300">
                        {{ $history->complaint->ticket_no }} — {{ \Illuminate\Support\Str::limit($history->complaint->subject, 36) }}
                    </a>
                    @endif

                    @if($history->note)
                    <p class="text-[11px] text-slate-300 leading-relaxed line-clamp-2">{{ $history->note }}</p>
                    @endif

                    <div class="text-[10px] text-slate-500 flex items-center justify-between">
                        <span><i class="fa-solid fa-user-pen mr-1"></i>{{ $history->actor_name }}</span>
                        @if($history->is_internal)
                            <span class="text-amber-400 font-semibold">Internal</span>
                        @endif
                    </div>
                </div>
                @empty
                <div class="text-center py-8 text-xs text-slate-500">এখনো কোনো ইতিহাস রেকর্ড হয়নি।</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
