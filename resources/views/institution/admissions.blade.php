@extends('layouts.institution')

@section('page_title', 'ভর্তি ব্যবস্থাপনা সিস্টেম (Admission Management)')

@section('content')
@php
    $statusBadgeMap = [
        'submitted' => 'bg-sky-50 text-sky-700 border-sky-200',
        'under_review' => 'bg-amber-50 text-amber-700 border-amber-200',
        'verified' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        'approved' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'waitlisted' => 'bg-purple-50 text-purple-700 border-purple-200',
        'admitted' => 'bg-teal-600 text-white border-teal-600',
        'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
        'cancelled' => 'bg-slate-200 text-slate-700 border-slate-300',
    ];

    $quotaLabels = [
        'general' => 'সাধারণ (General)',
        'freedom_fighter' => 'মুক্তিযোদ্ধা কোটা',
        'sibling' => 'ভাই-বোন কোটা',
        'merit' => 'মেধা কোটা',
        'orphan' => 'এতিম / অসচ্ছল কোটা',
    ];

    $classesJson = $classes->map(fn ($c) => [
        'id' => $c->id,
        'name' => $c->name,
        'sections' => $c->sections->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
    ])->values();
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    copied: false,
    sessionModal: false,
    applicationModal: false,
    meritModal: false,
    feeModal: false,
    confirmModal: false,
    cancelModal: false,
    detailModal: false,

    classesData: @js($classesJson),
    selectedApp: null,
    feeFormAction: '',
    feeAppNo: '',
    feeApplicantName: '',
    feeAmount: 0,
    feeDiscount: 0,
    feeReceived: 0,

    confirmFormAction: '',
    confirmApplicantName: '',
    confirmClassId: '',
    confirmSections: [],

    cancelFormAction: '',
    cancelApplicantName: '',
    cancelAppNo: '',
    cancelPaidAmount: 0,

    copyOnlineLink() {
        navigator.clipboard.writeText(@js($publicAdmissionUrl));
        this.copied = true;
        setTimeout(() => this.copied = false, 2500);
    },

    openFeeModal(app) {
        this.feeFormAction = app.feeUrl;
        this.feeAppNo = app.application_no;
        this.feeApplicantName = app.applicant_name;
        this.feeAmount = app.fee_amount;
        this.feeDiscount = app.discount_amount;
        this.feeReceived = app.due_amount > 0 ? app.due_amount : app.fee_amount;
        this.feeModal = true;
    },

    openConfirmModal(app) {
        this.confirmFormAction = app.confirmUrl;
        this.confirmApplicantName = app.applicant_name;
        this.confirmClassId = String(app.academic_class_id || '');
        const cls = this.classesData.find(c => String(c.id) === this.confirmClassId);
        this.confirmSections = cls ? cls.sections : [];
        this.confirmModal = true;
    },

    openCancelModal(app) {
        this.cancelFormAction = app.cancelUrl;
        this.cancelApplicantName = app.applicant_name;
        this.cancelAppNo = app.application_no;
        this.cancelPaidAmount = app.paid_amount;
        this.cancelModal = true;
    },

    openDetailModal(app) {
        this.selectedApp = app;
        this.detailModal = true;
    },

    matchesSearch(text) {
        const q = this.searchQuery.trim().toLowerCase();
        if (!q) return true;
        return String(text || '').toLowerCase().includes(q);
    }
}">

    @if(session('error'))
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm font-semibold flex items-center gap-2.5">
        <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm">
        <div class="font-bold mb-1"><i class="fa-solid fa-circle-exclamation mr-1"></i>দয়া করে নিচের তথ্যগুলো সঠিকভাবে পূরণ করুন:</div>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    @if(session('generated_id_card'))
    @php
        $cardInfo = session('generated_id_card');
    @endphp
    <div class="bg-gradient-to-r from-emerald-50 via-teal-50 to-indigo-50 border border-emerald-200 p-4 rounded-2xl shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            @if(!empty($cardInfo['photo_url']))
            <img src="{{ $cardInfo['photo_url'] }}" alt="{{ $cardInfo['name'] }}" class="w-14 h-16 rounded-xl object-cover border-2 border-emerald-500 shadow-xs shrink-0">
            @else
            <div class="w-14 h-16 rounded-xl bg-emerald-100 text-emerald-700 font-bold flex items-center justify-center text-lg border-2 border-emerald-500 shrink-0">
                <i class="fa-solid fa-id-card"></i>
            </div>
            @endif
            <div class="space-y-0.5 text-xs">
                <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-bold">
                    <i class="fa-solid fa-wand-magic-sparkles"></i>
                    <span>অটোমেটিক স্টুডেন্ট আইডি কার্ড তৈরি সম্পন্ন</span>
                </div>
                <div class="font-extrabold text-slate-900 text-sm">
                    {{ $cardInfo['name'] }}
                    @if(!empty($cardInfo['roll_number']))
                    <span class="text-emerald-700 font-mono text-xs">(রোল #{{ $cardInfo['roll_number'] }})</span>
                    @endif
                </div>
                <div class="text-slate-600">
                    আইডি কার্ড নং: <span class="font-mono font-bold text-slate-800">{{ $cardInfo['card_number'] }}</span>
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs shrink-0">
            <a href="{{ $cardInfo['id_cards_url'] }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-200 font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-eye text-indigo-600"></i>
                <span>আইডি কার্ড দেখুন</span>
            </a>
            <a href="{{ $cardInfo['download_url'] }}" target="_blank" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-sm transition flex items-center gap-1.5">
                <i class="fa-solid fa-download"></i>
                <span>আইডি কার্ড ডাউনলোড করুন</span>
            </a>
        </div>
    </div>
    @endif

    <!-- ============================================================== -->
    <!-- TOP HEADER & QUICK ACTIONS                                     -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-600 to-cyan-500 text-white flex items-center justify-center text-xl shadow-md shadow-emerald-500/20 shrink-0">
                <i class="fa-solid fa-user-plus"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">ভর্তি ব্যবস্থাপনা সিস্টেম (Admission Management)</h2>
                    @if(isset($activeYear) && $activeYear)
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold font-mono bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {{ $activeYear->name }} শিক্ষাবর্ষ
                    </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">অনলাইন ভর্তি আবেদন, আবেদন যাচাই ও অনুমোদন, ভর্তি পরীক্ষার ফলাফল ও মেধা তালিকা, ভর্তি ফি ও রসিদ, এবং ভর্তি বাতিল ও অপেক্ষমাণ তালিকা</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="applicationModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-circle-plus text-xs"></i>
                <span>+ নতুন ভর্তি আবেদন</span>
            </button>

            <button type="button" @click="sessionModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-bullhorn text-xs"></i>
                <span>+ ভর্তি সেশন</span>
            </button>

            <button type="button" @click="meritModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-ranking-star text-xs"></i>
                <span>মেধা তালিকা প্রকাশ</span>
            </button>

            <a href="{{ route('institution.admissions.print', ['mode' => 'register']) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>ভর্তি রেজিস্টার প্রিন্ট</span>
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- SHAREABLE ONLINE ADMISSION PORTAL BANNER                       -->
    <!-- ============================================================== -->
    <div class="bg-gradient-to-r from-emerald-50 via-teal-50 to-cyan-50 border border-emerald-200 rounded-2xl p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex items-start sm:items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0">
                <i class="fa-solid fa-globe"></i>
            </div>
            <div>
                <div class="text-sm font-bold text-emerald-950">অনলাইন ভর্তি আবেদন ও ফলাফল ট্র্যাকিং পোর্টাল</div>
                <div class="text-xs text-emerald-800/80 mt-0.5 break-all font-mono">{{ $publicAdmissionUrl }}</div>
            </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <button type="button" @click="copyOnlineLink()"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold bg-white text-emerald-700 border border-emerald-300 hover:bg-emerald-50 transition flex items-center gap-1.5">
                <i class="fa-solid" :class="copied ? 'fa-check text-emerald-600' : 'fa-copy'"></i>
                <span x-text="copied ? 'কপি হয়েছে!' : 'লিংক কপি করুন'"></span>
            </button>
            <a href="{{ $publicAdmissionUrl }}" target="_blank"
               class="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-700 transition flex items-center gap-1.5">
                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                <span>অনলাইন ফর্ম দেখুন</span>
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- KPI SUMMARY CARDS                                              -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>মোট ভর্তি আবেদন</span>
                <i class="fa-solid fa-file-signature text-sky-500"></i>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-1.5">{{ $stats['total_applications'] }}</div>
            <div class="text-[11px] text-slate-500 mt-1">অনলাইন: <strong class="text-sky-700">{{ $stats['online_applications'] }}</strong> &bull; যাচাই বাকি: <strong class="text-amber-600">{{ $stats['pending_verification'] }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>যাচাই ও অনুমোদিত</span>
                <i class="fa-solid fa-badge-check text-indigo-500"></i>
            </div>
            <div class="text-2xl font-black text-indigo-700 mt-1.5">{{ $stats['verified_or_approved'] }}</div>
            <div class="text-[11px] text-slate-500 mt-1">পরীক্ষায় উত্তীর্ণ: <strong class="text-emerald-700">{{ $stats['exam_passed'] }}</strong> জন</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>চূড়ান্ত ভর্তি সম্পন্ন</span>
                <i class="fa-solid fa-user-graduate text-emerald-600"></i>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-1.5">{{ $stats['admitted_count'] }}</div>
            <div class="text-[11px] text-slate-500 mt-1">সক্রিয় অনলাইন সেশন: <strong>{{ $stats['open_sessions'] }}</strong> টি</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>অপেক্ষমাণ ও বাতিল</span>
                <i class="fa-solid fa-clock-rotate-left text-purple-600"></i>
            </div>
            <div class="text-2xl font-black text-purple-700 mt-1.5">{{ $stats['waitlisted_count'] }} <span class="text-sm font-bold text-rose-600">/ {{ $stats['cancelled_count'] }}</span></div>
            <div class="text-[11px] text-slate-500 mt-1">অপেক্ষমাণ: <strong>{{ $stats['waitlisted_count'] }}</strong> &bull; বাতিল: <strong>{{ $stats['cancelled_count'] }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>ভর্তি ফি আদায়</span>
                <i class="fa-solid fa-bangladeshi-taka-sign text-teal-600"></i>
            </div>
            <div class="text-2xl font-black text-teal-700 mt-1.5">৳{{ number_format($stats['total_fee_collected'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">বকেয়া ফি: <strong class="text-rose-600">৳{{ number_format($stats['total_fee_due'], 0) }}</strong></div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- NAVIGATION TABS & SEARCH FILTER                                -->
    <!-- ============================================================== -->
    <div class="bg-white rounded-2xl border border-slate-200 p-2 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="activeTab = 'applications'"
                    :class="activeTab === 'applications' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-list-ul"></i>
                <span>অনলাইন আবেদন ({{ $applications->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'verification'"
                    :class="activeTab === 'verification' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-clipboard-check"></i>
                <span>যাচাই ও অনুমোদন ({{ $verificationQueue->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'results'"
                    :class="activeTab === 'results' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-award"></i>
                <span>ভর্তি পরীক্ষার ফলাফল ({{ $examApplications->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'fees'"
                    :class="activeTab === 'fees' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-receipt"></i>
                <span>ভর্তি ফি ও রসিদ ({{ $feeApplications->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'waitlist'"
                    :class="activeTab === 'waitlist' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-user-clock"></i>
                <span>বাতিল ও অপেক্ষমাণ ({{ $waitlistApplications->count() + $cancelledApplications->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'sessions'"
                    :class="activeTab === 'sessions' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-calendar-range"></i>
                <span>ভর্তি সেশন ({{ $sessions->count() }})</span>
            </button>
        </div>

        <div class="relative w-full lg:w-64">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
            <input type="text" x-model="searchQuery" placeholder="আবেদন নং, নাম বা মোবাইল খুঁজুন..."
                   class="w-full pl-8 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:border-emerald-500 focus:ring-emerald-500">
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: APPLICATIONS LIST (অনলাইন ও অফলাইন ভর্তি আবেদন)         -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'applications'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">সকল ভর্তি আবেদন তালিকা</h3>
                <p class="text-xs text-slate-500">অনলাইন পোর্টাল ও অফিস ডেস্ক থেকে প্রাপ্ত সকল আবেদনপত্র</p>
            </div>
            <form method="GET" action="{{ route('institution.admissions') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="tab" value="applications">
                <select name="class_id" onchange="this.form.submit()" class="text-xs rounded-xl border border-slate-200 px-3 py-2">
                    <option value="">সকল শ্রেণি</option>
                    @foreach($classes as $cls)
                        <option value="{{ $cls->id }}" @selected((string)$filterClassId === (string)$cls->id)>{{ $cls->name }}</option>
                    @endforeach
                </select>
                <select name="status" onchange="this.form.submit()" class="text-xs rounded-xl border border-slate-200 px-3 py-2">
                    <option value="">সকল অবস্থা</option>
                    <option value="submitted" @selected($filterStatus === 'submitted')>আবেদন জমা</option>
                    <option value="under_review" @selected($filterStatus === 'under_review')>যাচাইধীন</option>
                    <option value="verified" @selected($filterStatus === 'verified')>যাচাই সম্পন্ন</option>
                    <option value="approved" @selected($filterStatus === 'approved')>অনুমোদিত</option>
                    <option value="waitlisted" @selected($filterStatus === 'waitlisted')>অপেক্ষমাণ</option>
                    <option value="admitted" @selected($filterStatus === 'admitted')>ভর্তি সম্পন্ন</option>
                    <option value="cancelled" @selected($filterStatus === 'cancelled')>ভর্তি বাতিল</option>
                </select>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">আবেদন নং ও রোল</th>
                        <th class="px-4 py-3 font-bold">আবেদনকারীর তথ্য</th>
                        <th class="px-4 py-3 font-bold">শ্রেণি ও সেশন</th>
                        <th class="px-4 py-3 font-bold">উৎস</th>
                        <th class="px-4 py-3 font-bold">পরীক্ষা ও ফি</th>
                        <th class="px-4 py-3 font-bold">অবস্থা</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($applications as $app)
                    @php
                        $appPayload = [
                            'id' => $app->id,
                            'application_no' => $app->application_no,
                            'tracking_code' => $app->tracking_code,
                            'applicant_name' => $app->applicant_name,
                            'father_name' => $app->father_name,
                            'mother_name' => $app->mother_name,
                            'guardian_phone' => $app->guardian_phone,
                            'present_address' => $app->present_address,
                            'previous_institution' => $app->previous_institution,
                            'previous_gpa' => $app->previous_gpa,
                            'class_name' => $app->academicClass?->name ?? '-',
                            'academic_class_id' => $app->academic_class_id,
                            'exam_roll' => $app->exam_roll,
                            'final_score' => $app->final_score,
                            'merit_position' => $app->merit_position,
                            'status_label' => $app->statusLabel(),
                            'fee_amount' => (float) $app->fee_amount,
                            'discount_amount' => (float) $app->discount_amount,
                            'paid_amount' => (float) $app->paid_amount,
                            'due_amount' => $app->dueFeeAmount(),
                            'receipt_no' => $app->receipt_no,
                            'feeUrl' => route('institution.admissions.applications.collect-fee', $app),
                            'confirmUrl' => route('institution.admissions.applications.confirm', $app),
                            'cancelUrl' => route('institution.admissions.applications.cancel', $app),
                        ];
                    @endphp
                    <tr x-show="matchesSearch(@js($app->application_no.' '.$app->applicant_name.' '.$app->guardian_phone.' '.$app->exam_roll))" class="hover:bg-slate-50/80 transition">
                        <td class="px-4 py-3">
                            <div class="font-bold font-mono text-slate-900">{{ $app->application_no }}</div>
                            <div class="text-[11px] text-slate-500">রোল: <span class="font-mono font-semibold">{{ $app->exam_roll ?? 'N/A' }}</span> &bull; কোড: <span class="font-mono">{{ $app->tracking_code }}</span></div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $app->applicant_name }}</div>
                            <div class="text-[11px] text-slate-500">অভিভাবক: {{ $app->guardian_name ?? $app->father_name ?? '-' }} &bull; {{ $app->guardian_phone }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-800">{{ $app->academicClass?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $app->session?->title ?? 'সাধারণ ভর্তি' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $app->application_source === 'online' ? 'bg-sky-50 text-sky-700 border border-sky-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                                {{ $app->application_source === 'online' ? 'অনলাইন' : 'অফলাইন' }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div>পরীক্ষা: <strong>{{ $app->examStatusLabel() }}</strong> @if($app->final_score !== null) ({{ $app->final_score }}) @endif</div>
                            <div class="text-[11px] text-slate-500">ফি: ৳{{ number_format((float)$app->paid_amount, 0) }} / ৳{{ number_format($app->netPayableFee(), 0) }} ({{ $app->feeStatusLabel() }})</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $statusBadgeMap[$app->status] ?? 'bg-slate-100 text-slate-700' }}">
                                {{ $app->statusLabel() }}
                                @if($app->status === 'waitlisted' && $app->waitlist_position)
                                    (#{{ $app->waitlist_position }})
                                @endif
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <button type="button" @click="openDetailModal(@js($appPayload))"
                                        class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold" title="বিস্তারিত">
                                    <i class="fa-solid fa-eye"></i>
                                </button>
                                <a href="{{ route('institution.admissions.print', ['mode' => 'admit-card', 'application_id' => $app->id]) }}" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold" title="প্রবেশপত্র প্রিন্ট">
                                    <i class="fa-solid fa-id-badge"></i>
                                </a>
                                @if(!in_array($app->status, ['cancelled', 'rejected'], true))
                                <button type="button" @click="openCancelModal(@js($appPayload))"
                                        class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold" title="ভর্তি বাতিল">
                                    <i class="fa-solid fa-ban"></i>
                                </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-slate-400">
                            <i class="fa-solid fa-folder-open text-2xl mb-2 block"></i>
                            এখনো কোনো ভর্তি আবেদন জমা পড়েনি। উপরের <strong>+ নতুন ভর্তি আবেদন</strong> বাটন অথবা অনলাইন পোর্টাল লিংক ব্যবহার করুন।
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: APPLICATION VERIFICATION & APPROVAL (আবেদন যাচাই ও অনুমোদন) -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'verification'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200">
            <h3 class="text-base font-bold text-slate-900">আবেদন যাচাই ও অনুমোদন কিউ (Verification &amp; Approval)</h3>
            <p class="text-xs text-slate-500">কাগজপত্র যাচাই, মন্তব্য সংরক্ষণ এবং এক ক্লিকে অনুমোদন, অপেক্ষমাণ বা প্রত্যাখ্যান করুন</p>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($verificationQueue as $app)
            <div x-show="matchesSearch(@js($app->application_no.' '.$app->applicant_name.' '.$app->guardian_phone))" class="p-4 sm:p-5 flex flex-col xl:flex-row xl:items-center justify-between gap-4 hover:bg-slate-50/70">
                <div class="space-y-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-mono font-bold text-xs text-slate-900">{{ $app->application_no }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $statusBadgeMap[$app->status] ?? '' }}">{{ $app->statusLabel() }}</span>
                        @if($app->documents_verified)
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"><i class="fa-solid fa-check mr-1"></i>কাগজপত্র যাচাইকৃত</span>
                        @endif
                    </div>
                    <div class="text-sm font-bold text-slate-900">{{ $app->applicant_name }} <span class="text-xs font-normal text-slate-500">({{ $app->academicClass?->name ?? '-' }} &bull; {{ $quotaLabels[$app->quota] ?? $app->quota }})</span></div>
                    <div class="text-xs text-slate-600">পিতা: {{ $app->father_name ?? '-' }} &bull; মাতা: {{ $app->mother_name ?? '-' }} &bull; মোবাইল: <strong>{{ $app->guardian_phone }}</strong></div>
                    @if($app->previous_institution)
                        <div class="text-xs text-slate-500">পূর্ববর্তী প্রতিষ্ঠান: {{ $app->previous_institution }} ({{ $app->previous_class ?? '-' }}, GPA: {{ $app->previous_gpa ?? '-' }})</div>
                    @endif
                </div>

                <form method="POST" action="{{ route('institution.admissions.applications.verify', $app) }}" class="flex flex-col sm:flex-row sm:items-center gap-2 shrink-0">
                    @csrf
                    <input type="hidden" name="redirect_tab" value="verification">
                    <input type="text" name="verification_notes" value="{{ $app->verification_notes }}" placeholder="যাচাই মন্তব্য লিখুন..."
                           class="text-xs rounded-xl border border-slate-200 px-3 py-2 w-full sm:w-48">
                    <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700 px-2">
                        <input type="checkbox" name="documents_verified" value="1" @checked($app->documents_verified) class="rounded text-emerald-600">
                        <span>কাগজপত্র ঠিক আছে</span>
                    </label>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="submit" name="action" value="verify" class="px-3 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white">যাচাই সম্পন্ন</button>
                        <button type="submit" name="action" value="approve" class="px-3 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white">অনুমোদন</button>
                        <button type="submit" name="action" value="waitlist" class="px-3 py-2 rounded-xl text-xs font-bold bg-purple-600 hover:bg-purple-700 text-white">অপেক্ষমাণ</button>
                        <button type="submit" name="action" value="reject" class="px-3 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white">প্রত্যাখ্যান</button>
                    </div>
                </form>
            </div>
            @empty
            <div class="p-10 text-center text-slate-400 text-xs">
                <i class="fa-solid fa-circle-check text-2xl text-emerald-500 mb-2 block"></i>
                যাচাই বা অনুমোদনের জন্য কোনো আবেদন অপেক্ষমাণ নেই।
            </div>
            @endforelse
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: ADMISSION EXAM RESULTS (ভর্তি পরীক্ষার ফলাফল)          -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'results'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">ভর্তি পরীক্ষার নম্বর এন্ট্রি ও ফলাফল</h3>
                <p class="text-xs text-slate-500">লিখিত ও মৌখিক (ভাইভা) নম্বর সংরক্ষণ করে এক ক্লিকে মেধা তালিকা ও অপেক্ষমাণ তালিকা প্রকাশ করুন</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="meritModal = true" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-amber-600 hover:bg-amber-700 text-white">
                    <i class="fa-solid fa-ranking-star mr-1"></i>মেধা তালিকা প্রকাশ করুন
                </button>
                <a href="{{ route('institution.admissions.print', ['mode' => 'merit-list']) }}" target="_blank" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200">
                    <i class="fa-solid fa-print mr-1"></i>মেধা তালিকা প্রিন্ট
                </a>
            </div>
        </div>

        @if($examApplications->isNotEmpty())
        <form method="POST" action="{{ route('institution.admissions.results.bulk') }}">
            @csrf
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                            <th class="px-4 py-3 font-bold">মেধাক্রম</th>
                            <th class="px-4 py-3 font-bold">পরীক্ষার রোল ও আবেদনকারী</th>
                            <th class="px-4 py-3 font-bold">শ্রেণি</th>
                            <th class="px-4 py-3 font-bold">লিখিত নম্বর</th>
                            <th class="px-4 py-3 font-bold">ভাইভা নম্বর</th>
                            <th class="px-4 py-3 font-bold">মোট স্কোর</th>
                            <th class="px-4 py-3 font-bold">অনুপস্থিত</th>
                            <th class="px-4 py-3 font-bold">ফলাফল ও মন্তব্য</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($examApplications as $idx => $app)
                        <tr x-show="matchesSearch(@js($app->application_no.' '.$app->applicant_name.' '.$app->exam_roll))" class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-black text-indigo-700">
                                {{ $app->merit_position ? '#'.$app->merit_position : '-' }}
                            </td>
                            <td class="px-4 py-3">
                                <input type="hidden" name="results[{{ $idx }}][application_id]" value="{{ $app->id }}">
                                <div class="font-bold text-slate-900">{{ $app->applicant_name }}</div>
                                <div class="text-[11px] font-mono text-slate-500">রোল: {{ $app->exam_roll ?? 'N/A' }} &bull; {{ $app->application_no }}</div>
                            </td>
                            <td class="px-4 py-3 font-semibold text-slate-700">{{ $app->academicClass?->name ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <input type="number" step="0.5" min="0" max="1000" name="results[{{ $idx }}][exam_obtained_marks]"
                                       value="{{ $app->exam_obtained_marks }}" placeholder="লিখিত"
                                       class="w-24 text-xs rounded-lg border border-slate-200 px-2.5 py-1.5">
                            </td>
                            <td class="px-4 py-3">
                                <input type="number" step="0.5" min="0" max="500" name="results[{{ $idx }}][viva_marks]"
                                       value="{{ $app->viva_marks ?? 0 }}" placeholder="ভাইভা"
                                       class="w-20 text-xs rounded-lg border border-slate-200 px-2.5 py-1.5">
                            </td>
                            <td class="px-4 py-3 font-black text-slate-900">
                                {{ $app->final_score !== null ? number_format((float)$app->final_score, 1) : '-' }}
                                <span class="text-[10px] font-normal text-slate-400">/ {{ number_format((float)$app->exam_total_marks, 0) }}</span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <input type="checkbox" name="results[{{ $idx }}][is_absent]" value="1" @checked($app->exam_status === 'absent') class="rounded text-rose-600">
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $app->exam_status === 'passed' ? 'bg-emerald-50 text-emerald-700' : ($app->exam_status === 'failed' ? 'bg-rose-50 text-rose-700' : ($app->exam_status === 'absent' ? 'bg-slate-200 text-slate-700' : 'bg-amber-50 text-amber-700')) }}">
                                        {{ $app->examStatusLabel() }}
                                    </span>
                                    <input type="text" name="results[{{ $idx }}][exam_remarks]" value="{{ $app->exam_remarks }}" placeholder="মন্তব্য"
                                           class="w-28 text-xs rounded-lg border border-slate-200 px-2 py-1">
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-200 bg-slate-50 flex justify-end">
                <button type="submit" class="px-5 py-2.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs">
                    <i class="fa-solid fa-floppy-disk mr-1.5"></i>সকল নম্বর সংরক্ষণ করুন
                </button>
            </div>
        </form>
        @else
        <div class="p-10 text-center text-slate-400 text-xs">ভর্তি পরীক্ষার ফলাফল এন্ট্রি করার মতো কোনো সক্রিয় আবেদন নেই।</div>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: ADMISSION FEE & RECEIPT (ভর্তি ফি ও রসিদ)               -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'fees'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200">
            <h3 class="text-base font-bold text-slate-900">ভর্তি ফি আদায়, রসিদ ও চূড়ান্ত শিক্ষার্থী এনরোলমেন্ট</h3>
            <p class="text-xs text-slate-500">ভর্তি ফি গ্রহণ করলে স্বয়ংক্রিয়ভাবে রসিদ তৈরি হবে এবং প্রতিষ্ঠানের আয় লেজারে (Accounts Ledger) যুক্ত হবে</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">আবেদনকারী ও শ্রেণি</th>
                        <th class="px-4 py-3 font-bold">নির্ধারিত ফি</th>
                        <th class="px-4 py-3 font-bold">ছাড় ও পরিশোধিত</th>
                        <th class="px-4 py-3 font-bold">বকেয়া</th>
                        <th class="px-4 py-3 font-bold">রসিদ ও মাধ্যম</th>
                        <th class="px-4 py-3 font-bold">ভর্তি অবস্থা</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($feeApplications as $app)
                    @php
                        $feeAppPayload = [
                            'application_no' => $app->application_no,
                            'applicant_name' => $app->applicant_name,
                            'academic_class_id' => $app->academic_class_id,
                            'fee_amount' => (float) $app->fee_amount,
                            'discount_amount' => (float) $app->discount_amount,
                            'paid_amount' => (float) $app->paid_amount,
                            'due_amount' => $app->dueFeeAmount(),
                            'feeUrl' => route('institution.admissions.applications.collect-fee', $app),
                            'confirmUrl' => route('institution.admissions.applications.confirm', $app),
                        ];
                    @endphp
                    <tr x-show="matchesSearch(@js($app->application_no.' '.$app->applicant_name.' '.$app->receipt_no))" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $app->applicant_name }}</div>
                            <div class="text-[11px] text-slate-500">{{ $app->application_no }} &bull; {{ $app->academicClass?->name ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3 font-bold text-slate-800">৳{{ number_format((float)$app->fee_amount, 0) }}</td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-emerald-700">৳{{ number_format((float)$app->paid_amount, 0) }}</div>
                            @if((float)$app->discount_amount > 0)
                                <div class="text-[11px] text-amber-600">ছাড়: ৳{{ number_format((float)$app->discount_amount, 0) }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-bold {{ $app->dueFeeAmount() > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                            ৳{{ number_format($app->dueFeeAmount(), 0) }}
                        </td>
                        <td class="px-4 py-3">
                            @if($app->receipt_no)
                                <div class="font-mono font-bold text-slate-800">{{ $app->receipt_no }}</div>
                                <div class="text-[11px] text-slate-500">{{ $app->payment_method }} &bull; {{ $app->paid_at?->format('d M Y') }}</div>
                            @else
                                <span class="text-slate-400">অপরিশোধিত</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $statusBadgeMap[$app->status] ?? '' }}">
                                {{ $app->statusLabel() }}
                            </span>
                            @if($app->student)
                                <div class="text-[11px] text-teal-700 font-semibold mt-0.5">রোল: {{ $app->student->roll_number }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                @if($app->dueFeeAmount() > 0 || (float)$app->paid_amount <= 0)
                                <button type="button" @click="openFeeModal(@js($feeAppPayload))"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold bg-teal-600 hover:bg-teal-700 text-white">
                                    <i class="fa-solid fa-money-bill-wave mr-1"></i>ফি গ্রহণ
                                </button>
                                @endif
                                @if($app->receipt_no)
                                <a href="{{ route('institution.admissions.print', ['mode' => 'receipt', 'application_id' => $app->id]) }}" target="_blank"
                                   class="px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200">
                                    <i class="fa-solid fa-print mr-1"></i>রসিদ
                                </a>
                                @endif
                                @if($app->status !== 'admitted')
                                <button type="button" @click="openConfirmModal(@js($feeAppPayload))"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white">
                                    <i class="fa-solid fa-user-check mr-1"></i>ভর্তি সম্পন্ন
                                </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-slate-400">অনুমোদিত বা যাচাইকৃত কোনো আবেদন এখনো ভর্তি ফি তালিকায় নেই।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 5: WAITING LIST & CANCELLATION (ভর্তি বাতিল ও অপেক্ষমাণ)    -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'waitlist'" x-cloak class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <!-- Waiting List -->
        <div class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 sm:p-5 border-b border-slate-200 bg-purple-50/50">
                <h3 class="text-base font-bold text-purple-950"><i class="fa-solid fa-hourglass-half mr-1.5 text-purple-600"></i>অপেক্ষমাণ তালিকা (Waiting List)</h3>
                <p class="text-xs text-purple-800/75">আসন শূন্য হলে এক ক্লিকে অপেক্ষমাণ তালিকা থেকে অনুমোদন করুন</p>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($waitlistApplications as $app)
                <div class="p-4 flex items-center justify-between gap-3 hover:bg-slate-50">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded-md bg-purple-100 text-purple-800 text-xs font-black">সিরিয়াল #{{ $app->waitlist_position ?? '-' }}</span>
                            <span class="font-bold text-slate-900 text-sm">{{ $app->applicant_name }}</span>
                        </div>
                        <div class="text-xs text-slate-500 mt-1">
                            {{ $app->application_no }} &bull; {{ $app->academicClass?->name ?? '-' }} &bull; স্কোর: <strong>{{ $app->final_score ?? 'N/A' }}</strong> &bull; {{ $app->guardian_phone }}
                        </div>
                    </div>
                    <form method="POST" action="{{ route('institution.admissions.applications.promote-waitlist', $app) }}">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white whitespace-nowrap">
                            <i class="fa-solid fa-arrow-up-right-dots mr-1"></i>অনুমোদন করুন
                        </button>
                    </form>
                </div>
                @empty
                <div class="p-8 text-center text-slate-400 text-xs">অপেক্ষমাণ তালিকায় কোনো আবেদনকারী নেই।</div>
                @endforelse
            </div>
        </div>

        <!-- Cancelled & Rejected List -->
        <div class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 sm:p-5 border-b border-slate-200 bg-rose-50/50">
                <h3 class="text-base font-bold text-rose-950"><i class="fa-solid fa-ban mr-1.5 text-rose-600"></i>ভর্তি বাতিল ও প্রত্যাখ্যাত তালিকা</h3>
                <p class="text-xs text-rose-800/75">বাতিলকৃত ভর্তির কারণ ও ফি রিফান্ড ব্যবস্থাপনা</p>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($cancelledApplications as $app)
                <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-50">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-slate-900 text-sm">{{ $app->applicant_name }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $statusBadgeMap[$app->status] ?? '' }}">{{ $app->statusLabel() }}</span>
                        </div>
                        <div class="text-xs text-slate-500 mt-0.5">{{ $app->application_no }} &bull; {{ $app->academicClass?->name ?? '-' }}</div>
                        <div class="text-xs text-rose-700 mt-1"><strong>কারণ:</strong> {{ $app->cancellation_reason ?? 'উল্লেখ নেই' }}</div>
                        @if((float)$app->refund_amount > 0)
                        <div class="text-xs text-slate-600 mt-0.5">
                            রিফান্ড: <strong>৳{{ number_format((float)$app->refund_amount, 0) }}</strong>
                            ({{ $app->refund_status === 'refunded' ? 'রিফান্ড সম্পন্ন' : 'রিফান্ড অপেক্ষমাণ' }})
                        </div>
                        @endif
                    </div>
                    @if($app->status === 'cancelled' && (float)$app->refund_amount > 0 && $app->refund_status !== 'refunded')
                    <form method="POST" action="{{ route('institution.admissions.applications.refund', $app) }}">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-600 hover:bg-amber-700 text-white whitespace-nowrap">
                            রিফান্ড সম্পন্ন
                        </button>
                    </form>
                    @endif
                </div>
                @empty
                <div class="p-8 text-center text-slate-400 text-xs">কোনো বাতিল বা প্রত্যাখ্যাত ভর্তি নেই।</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 6: ADMISSION SESSIONS (ভর্তি সেশন ও আসন সীমা)               -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'sessions'" x-cloak class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @forelse($sessions as $ses)
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between gap-4">
            <div>
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-[11px] font-mono text-slate-500">{{ $ses->code }}</span>
                        <h4 class="text-base font-bold text-slate-900 mt-0.5">{{ $ses->title }}</h4>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $ses->is_online_open ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                        {{ $ses->is_online_open ? 'অনলাইন চালু' : 'বন্ধ' }}
                    </span>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-2 text-xs text-slate-600">
                    <div class="bg-slate-50 p-2.5 rounded-xl">আসন সীমা: <strong class="text-slate-900">{{ $ses->seat_limit }}</strong></div>
                    <div class="bg-slate-50 p-2.5 rounded-xl">মোট আবেদন: <strong class="text-indigo-700">{{ $ses->applications_count }}</strong></div>
                    <div class="bg-slate-50 p-2.5 rounded-xl">ভর্তি ফি: <strong class="text-emerald-700">৳{{ number_format((float)$ses->admission_fee, 0) }}</strong></div>
                    <div class="bg-slate-50 p-2.5 rounded-xl">পাস নম্বর: <strong>{{ number_format((float)$ses->exam_pass_marks, 0) }} / {{ number_format((float)$ses->exam_total_marks, 0) }}</strong></div>
                </div>
                <div class="mt-3 text-[11px] text-slate-500">
                    আবেদন সময়: {{ $ses->application_start_date?->format('d M Y') }} – {{ $ses->application_end_date?->format('d M Y') }}
                    @if($ses->exam_date) &bull; পরীক্ষা: {{ $ses->exam_date->format('d M Y') }} @endif
                </div>
            </div>
            <div class="flex items-center justify-between pt-3 border-t border-slate-100">
                <form method="POST" action="{{ route('institution.admissions.sessions.toggle', $ses) }}">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-bold {{ $ses->is_online_open ? 'bg-amber-50 text-amber-700 hover:bg-amber-100' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">
                        {{ $ses->is_online_open ? 'অনলাইন বন্ধ করুন' : 'অনলাইন চালু করুন' }}
                    </button>
                </form>
                <form method="POST" action="{{ route('institution.admissions.sessions.destroy', $ses) }}" onsubmit="return confirm('এই ভর্তি সেশনটি মুছে ফেলবেন?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-bold text-rose-600 hover:bg-rose-50">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </form>
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-400 text-xs">
            কোনো ভর্তি সেশন তৈরি করা হয়নি। উপরের <strong>+ ভর্তি সেশন</strong> বাটনে ক্লিক করে নতুন সেশন যুক্ত করুন।
        </div>
        @endforelse
    </div>

    <!-- ============================================================== -->
    <!-- MODALS                                                         -->
    <!-- ============================================================== -->

    <!-- Modal 1: New Admission Session -->
    <div x-show="sessionModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="sessionModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-black text-slate-900">নতুন ভর্তি সেশন / বিজ্ঞপ্তি তৈরি</h3>
                <button type="button" @click="sessionModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.admissions.sessions.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">সেশনের শিরোনাম *</label>
                    <input type="text" name="title" required placeholder="যেমন: ২০২৬ শিক্ষাবর্ষের ভর্তি বিজ্ঞপ্তি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">আবেদন শুরু *</label>
                        <input type="date" name="application_start_date" required value="{{ now()->toDateString() }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">আবেদন শেষ *</label>
                        <input type="date" name="application_end_date" required value="{{ now()->addDays(30)->toDateString() }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ভর্তি পরীক্ষার তারিখ</label>
                        <input type="date" name="exam_date" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মোট নম্বর *</label>
                        <input type="number" name="exam_total_marks" required value="100" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পাস নম্বর *</label>
                        <input type="number" name="exam_pass_marks" required value="40" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">আসন সীমা *</label>
                        <input type="number" name="seat_limit" required value="60" min="1" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">আবেদন ফি (৳)</label>
                        <input type="number" name="application_fee" required value="200" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ভর্তি ফি (৳) *</label>
                        <input type="number" name="admission_fee" required value="2500" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">নির্দেশাবলী (ঐচ্ছিক)</label>
                    <textarea name="instructions" rows="2" placeholder="ভর্তি পরীক্ষার নির্দেশনা বা প্রয়োজনীয় কাগজপত্র..." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>
                <label class="inline-flex items-center gap-2 font-semibold text-slate-700">
                    <input type="checkbox" name="is_online_open" value="1" checked class="rounded text-emerald-600">
                    <span>অনলাইন ভর্তি আবেদন চালু রাখুন</span>
                </label>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="sessionModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">সেশন সংরক্ষণ</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: New Admission Application -->
    <div x-show="applicationModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="applicationModal = false" class="bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-black text-slate-900">নতুন ভর্তি আবেদন নথিভুক্ত করুন</h3>
                <button type="button" @click="applicationModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.admissions.applications.store') }}" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">শিক্ষার্থীর ছবি (প্রোফাইল ও আইডি কার্ডের জন্য)</label>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ভর্তি সেশন</label>
                        <select name="admission_session_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">সেশন নির্বাচন করুন</option>
                            @foreach($sessions as $ses)
                                <option value="{{ $ses->id }}">{{ $ses->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">আবেদনের শ্রেণি *</label>
                        <select name="academic_class_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">শ্রেণি নির্বাচন করুন</option>
                            @foreach($classes as $cls)
                                <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">আবেদনের মাধ্যম</label>
                        <select name="application_source" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="offline">অফিস ডেস্ক (Offline)</option>
                            <option value="online">অনলাইন (Online)</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="font-bold text-slate-700 block mb-1">শিক্ষার্থীর পূর্ণ নাম *</label>
                        <input type="text" name="applicant_name" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">লিঙ্গ *</label>
                        <select name="gender" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="male">ছাত্র (Male)</option>
                            <option value="female">ছাত্রী (Female)</option>
                            <option value="other">অন্যান্য</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পিতার নাম</label>
                        <input type="text" name="father_name" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মাতার নাম</label>
                        <input type="text" name="mother_name" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">অভিভাবকের মোবাইল *</label>
                        <input type="text" name="guardian_phone" required placeholder="017XXXXXXXX" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">জন্ম তারিখ</label>
                        <input type="date" name="dob" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">কোটা</label>
                        <select name="quota" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($quotaLabels as $qKey => $qLabel)
                                <option value="{{ $qKey }}">{{ $qLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">নির্ধারিত ভর্তি ফি (৳)</label>
                        <input type="number" name="fee_amount" min="0" placeholder="সেশন অনুযায়ী" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পূর্ববর্তী শিক্ষা প্রতিষ্ঠান</label>
                        <input type="text" name="previous_institution" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">বর্তমান ঠিকানা</label>
                        <input type="text" name="present_address" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="applicationModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">আবেদন জমা দিন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Publish Merit List -->
    <div x-show="meritModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="meritModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-2">ভর্তি পরীক্ষার মেধা তালিকা প্রকাশ</h3>
            <p class="text-xs text-slate-500 mb-4">উত্তীর্ণ পরীক্ষার্থীদের প্রাপ্ত নম্বরের ভিত্তিতে মেধাক্রম নির্ধারণ ও আসন সীমা অনুযায়ী অনুমোদন/অপেক্ষমাণ তালিকা তৈরি হবে।</p>
            <form method="POST" action="{{ route('institution.admissions.results.publish') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">ভর্তি সেশন (ঐচ্ছিক)</label>
                    <select name="admission_session_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">সকল সেশন</option>
                        @foreach($sessions as $ses)
                            <option value="{{ $ses->id }}">{{ $ses->title }} (আসন: {{ $ses->seat_limit }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">শ্রেণি (ঐচ্ছিক)</label>
                    <select name="academic_class_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">সকল শ্রেণি</option>
                        @foreach($classes as $cls)
                            <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">নির্বাচিত আসন সংখ্যা (Seat Limit)</label>
                    <input type="number" name="seat_limit" value="60" min="1" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <label class="inline-flex items-center gap-2 font-semibold text-slate-700">
                    <input type="checkbox" name="auto_allocate" value="1" checked class="rounded text-emerald-600">
                    <span>আসন সীমার অতিরিক্ত উত্তীর্ণদের স্বয়ংক্রিয়ভাবে অপেক্ষমাণ তালিকায় রাখুন</span>
                </label>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="meritModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold">মেধা তালিকা প্রকাশ</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 4: Collect Admission Fee -->
    <div x-show="feeModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="feeModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-1">ভর্তি ফি গ্রহণ ও রসিদ</h3>
            <p class="text-xs text-slate-500 mb-4" x-text="feeApplicantName + ' (' + feeAppNo + ')'"></p>
            <form method="POST" :action="feeFormAction" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">নির্ধারিত ভর্তি ফি (৳)</label>
                        <input type="number" name="fee_amount" x-model="feeAmount" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ছাড় / ডিসকাউন্ট (৳)</label>
                        <input type="number" name="discount_amount" x-model="feeDiscount" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">গৃহীত টাকা (৳) *</label>
                        <input type="number" name="received_amount" x-model="feeReceived" required min="1" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পেমেন্ট মাধ্যম *</label>
                        <select name="payment_method" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="Cash">নগদ (Cash)</option>
                            <option value="bKash">বিকাশ (bKash)</option>
                            <option value="Nagad">নগদ (Nagad)</option>
                            <option value="Rocket">রকেট (Rocket)</option>
                            <option value="Bank">ব্যাংক (Bank)</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">ট্রানজেকশন আইডি (ঐচ্ছিক)</label>
                    <input type="text" name="transaction_id" placeholder="TRX ID / রেফারেন্স" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="feeModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold">ফি গ্রহণ ও রসিদ তৈরি</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 5: Confirm Admission (Enroll as Student) -->
    <div x-show="confirmModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="confirmModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-1">চূড়ান্ত ভর্তি সম্পন্ন করুন</h3>
            <p class="text-xs text-slate-500 mb-4" x-text="'শিক্ষার্থী: ' + confirmApplicantName + ' — সক্রিয় শিক্ষার্থী তালিকায় যুক্ত হবে।'"></p>
            <form method="POST" :action="confirmFormAction" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">শিক্ষার্থীর প্রোফাইল ও আইডি কার্ড ছবি (ঐচ্ছিক যদি আগে দেওয়া থাকে)</label>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">শ্রেণি রোল নম্বর (খালি রাখলে স্বয়ংক্রিয় হবে)</label>
                    <input type="number" name="roll_number" min="1" placeholder="যেমন: ১" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="confirmModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">ভর্তি নিশ্চিত করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 6: Cancel Admission -->
    <div x-show="cancelModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="cancelModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-rose-700 mb-1">ভর্তি বাতিল করুন</h3>
            <p class="text-xs text-slate-500 mb-4" x-text="cancelApplicantName + ' (' + cancelAppNo + ')'"></p>
            <form method="POST" :action="cancelFormAction" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">বাতিলের কারণ *</label>
                    <textarea name="cancellation_reason" required rows="3" placeholder="ভর্তি বাতিলের কারণ লিখুন..." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">রিফান্ডযোগ্য টাকা (৳) — পরিশোধিত: ৳<span x-text="cancelPaidAmount"></span></label>
                    <input type="number" name="refund_amount" min="0" :max="cancelPaidAmount" value="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <label class="inline-flex items-center gap-2 font-semibold text-slate-700">
                    <input type="checkbox" name="auto_promote_waitlist" value="1" class="rounded text-emerald-600">
                    <span>শূন্য আসনে অপেক্ষমাণ তালিকা থেকে পরবর্তী প্রার্থীকে স্বয়ংক্রিয়ভাবে অনুমোদন করুন</span>
                </label>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="cancelModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বন্ধ করুন</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold">ভর্তি বাতিল নিশ্চিত করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 7: Application Detail Preview -->
    <div x-show="detailModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="detailModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-lg font-black text-slate-900">আবেদনপত্রের বিস্তারিত</h3>
                <button type="button" @click="detailModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <template x-if="selectedApp">
                <div class="space-y-2 text-xs text-slate-700">
                    <div class="grid grid-cols-2 gap-2 bg-slate-50 p-3 rounded-xl">
                        <div>আবেদন নং: <strong class="font-mono" x-text="selectedApp.application_no"></strong></div>
                        <div>ট্র্যাকিং কোড: <strong class="font-mono" x-text="selectedApp.tracking_code"></strong></div>
                        <div>নাম: <strong x-text="selectedApp.applicant_name"></strong></div>
                        <div>শ্রেণি: <strong x-text="selectedApp.class_name"></strong></div>
                        <div>পিতা: <strong x-text="selectedApp.father_name || '-'"></strong></div>
                        <div>মাতা: <strong x-text="selectedApp.mother_name || '-'"></strong></div>
                        <div>মোবাইল: <strong x-text="selectedApp.guardian_phone"></strong></div>
                        <div>অবস্থা: <strong x-text="selectedApp.status_label"></strong></div>
                        <div>পরীক্ষার রোল: <strong class="font-mono" x-text="selectedApp.exam_roll || '-'"></strong></div>
                        <div>প্রাপ্ত নম্বর: <strong x-text="selectedApp.final_score ?? '-'"></strong></div>
                    </div>
                    <div class="bg-slate-50 p-3 rounded-xl">
                        <div>পূর্ববর্তী প্রতিষ্ঠান: <strong x-text="selectedApp.previous_institution || '-'"></strong></div>
                        <div class="mt-1">ঠিকানা: <strong x-text="selectedApp.present_address || '-'"></strong></div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection
