@extends('layouts.institution')

@section('page_title', 'শিক্ষক পে-রোল (Teacher Payroll)')

@section('content')
@php
    $methodLabels = [
        'bank' => 'ব্যাংক ট্রান্সফার',
        'cash' => 'নগদ (Cash)',
        'bkash' => 'বিকাশ (bKash)',
        'nagad' => 'নগদ (Nagad)',
        'rocket' => 'রকেট (Rocket)',
    ];

    $teachersPayload = $teachers->map(fn ($t) => [
        'id' => $t->id,
        'name' => $t->name,
        'designation' => $t->designation ?? 'শিক্ষক',
        'pay_grade' => $t->salaryStructure?->pay_grade ?? '',
        'basic_salary' => (float) ($t->salaryStructure?->basic_salary ?? 16000),
        'house_rent_allowance' => (float) ($t->salaryStructure?->house_rent_allowance ?? 1000),
        'medical_allowance' => (float) ($t->salaryStructure?->medical_allowance ?? 500),
        'transport_allowance' => (float) ($t->salaryStructure?->transport_allowance ?? 0),
        'other_allowance' => (float) ($t->salaryStructure?->other_allowance ?? 0),
        'provident_fund_deduction' => (float) ($t->salaryStructure?->provident_fund_deduction ?? 0),
        'tax_deduction' => (float) ($t->salaryStructure?->tax_deduction ?? 0),
        'payment_method' => $t->salaryStructure?->payment_method ?? 'bank',
        'bank_name' => $t->salaryStructure?->bank_name ?? '',
        'account_number' => $t->salaryStructure?->account_number ?? '',
    ])->values();
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    structureModal: false,
    generateModal: false,
    manualModal: false,
    payModal: false,
    bulkPayModal: false,

    teachersData: @js($teachersPayload),

    // Structure modal fields
    stTeacherId: '',
    stTeacherName: '',
    stPayGrade: '',
    stBasic: 16000,
    stHouse: 1000,
    stMedical: 500,
    stTransport: 0,
    stOther: 0,
    stPf: 0,
    stTax: 0,
    stMethod: 'bank',
    stBankName: '',
    stAccount: '',

    // Manual payroll modal fields
    mnTeacherId: '',
    mnBasic: 16000,
    mnHouse: 1000,
    mnMedical: 500,
    mnTransport: 0,
    mnOther: 0,
    mnBonus: 0,
    mnPf: 0,
    mnTax: 0,
    mnAbsentDays: 0,
    mnAbsentDed: 0,
    mnAdvanceDed: 0,
    mnMethod: 'bank',

    // Pay modal fields
    payActionUrl: '',
    payTeacherName: '',
    paySlipNo: '',
    payAmount: 0,
    payMethod: 'bank',
    payRef: '',

    openStructureModal(teacherId) {
        const t = this.teachersData.find(x => String(x.id) === String(teacherId));
        if (!t) return;
        this.stTeacherId = t.id;
        this.stTeacherName = t.name + ' (' + t.designation + ')';
        this.stPayGrade = t.pay_grade;
        this.stBasic = t.basic_salary;
        this.stHouse = t.house_rent_allowance;
        this.stMedical = t.medical_allowance;
        this.stTransport = t.transport_allowance;
        this.stOther = t.other_allowance;
        this.stPf = t.provident_fund_deduction;
        this.stTax = t.tax_deduction;
        this.stMethod = t.payment_method;
        this.stBankName = t.bank_name;
        this.stAccount = t.account_number;
        this.structureModal = true;
    },

    onManualTeacherChange() {
        const t = this.teachersData.find(x => String(x.id) === String(this.mnTeacherId));
        if (!t) return;
        this.mnBasic = t.basic_salary;
        this.mnHouse = t.house_rent_allowance;
        this.mnMedical = t.medical_allowance;
        this.mnTransport = t.transport_allowance;
        this.mnOther = t.other_allowance;
        this.mnPf = t.provident_fund_deduction;
        this.mnTax = t.tax_deduction;
        this.mnMethod = t.payment_method;
    },

    openPayModal(url, teacherName, slipNo, netDue, method) {
        this.payActionUrl = url;
        this.payTeacherName = teacherName;
        this.paySlipNo = slipNo;
        this.payAmount = netDue;
        this.payMethod = method || 'bank';
        this.payRef = '';
        this.payModal = true;
    },

    structureGross() {
        return (parseFloat(this.stBasic) || 0)
            + (parseFloat(this.stHouse) || 0)
            + (parseFloat(this.stMedical) || 0)
            + (parseFloat(this.stTransport) || 0)
            + (parseFloat(this.stOther) || 0);
    },

    structureNet() {
        const ded = (parseFloat(this.stPf) || 0) + (parseFloat(this.stTax) || 0);
        return Math.max(0, this.structureGross() - ded);
    },

    manualNet() {
        const gross = (parseFloat(this.mnBasic) || 0)
            + (parseFloat(this.mnHouse) || 0)
            + (parseFloat(this.mnMedical) || 0)
            + (parseFloat(this.mnTransport) || 0)
            + (parseFloat(this.mnOther) || 0)
            + (parseFloat(this.mnBonus) || 0);
        const ded = (parseFloat(this.mnPf) || 0)
            + (parseFloat(this.mnTax) || 0)
            + (parseFloat(this.mnAbsentDed) || 0)
            + (parseFloat(this.mnAdvanceDed) || 0);
        return Math.max(0, gross - ded);
    },

    matchesSearch(text) {
        const q = this.searchQuery.trim().toLowerCase();
        if (!q) return true;
        return String(text || '').toLowerCase().includes(q);
    }
}">

    <!-- ============================================================== -->
    <!-- TOP HEADER BAR                                                 -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white flex items-center justify-center text-xl shadow-md shadow-emerald-500/20 shrink-0">
                <i class="fa-solid fa-money-check-dollar"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">শিক্ষক পে-রোল ও বেতন ব্যবস্থাপনা (Payroll)</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        {{ $monthLabel }}
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">স্থায়ী বেতন কাঠামো, মাসিক পে-রোল শিট, উৎসব বোনাস, কর্তন, ব্যাংক/বিকাশ/নগদ পরিশোধ ও অফিশিয়াল পে-স্লিপ প্রিন্ট</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('institution.payroll') }}" class="flex items-center gap-1.5">
                <input type="hidden" name="tab" :value="activeTab">
                <input type="month" name="month" value="{{ $selectedMonth }}" onchange="this.form.submit()"
                       class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold text-slate-800 focus:ring-2 focus:ring-emerald-500">
            </form>

            <button type="button" @click="generateModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-bolt text-xs"></i>
                <span>পে-রোল জেনারেট</span>
            </button>

            <button type="button" @click="manualModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-plus text-xs"></i>
                <span>একক এন্ট্রি</span>
            </button>

            @if($stats['unpaid_count'] > 0)
            <button type="button" @click="bulkPayModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-check-double text-xs"></i>
                <span>সকল পরিশোধ ({{ $stats['unpaid_count'] }})</span>
            </button>
            @endif

            <a href="{{ route('institution.payroll.print', ['mode' => 'sheet', 'month' => $selectedMonth]) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-slate-800 hover:bg-slate-900 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>বেতন শিট</span>
            </a>

            <a href="{{ route('institution.payroll.print', ['mode' => 'payslips-bulk', 'month' => $selectedMonth]) }}" target="_blank"
               class="px-3 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-receipt text-indigo-600 text-xs"></i>
                <span>বাল্ক পে-স্লিপ</span>
            </a>

            <a href="{{ route('institution.payroll.export-csv', ['month' => $selectedMonth]) }}"
               class="px-3 py-2.5 rounded-xl text-xs font-bold text-white bg-teal-600 hover:bg-teal-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-csv text-xs"></i>
                <span>CSV</span>
            </a>
        </div>
    </div>

    @if(session('error'))
    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center gap-2.5">
        <i class="fa-solid fa-triangle-exclamation text-rose-600 text-sm shrink-0"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
        <div class="font-bold flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
            <span>ফর্ম সংরক্ষণে ত্রুটি হয়েছে:</span>
        </div>
        <ul class="list-disc list-inside text-[11px]">
            @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- ============================================================== -->
    <!-- 5 KPI SUMMARY CARDS                                            -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">কাঠামো সেটআপ</span>
                <span class="w-8 h-8 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center text-xs"><i class="fa-solid fa-chalkboard-user"></i></span>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-2">{{ $stats['configured_count'] }}/{{ $stats['teachers_count'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">এই মাসে পে-স্লিপ: {{ $stats['payslips_count'] }} জন</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-indigo-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-indigo-700">মোট গ্রস বেতন</span>
                <span class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs"><i class="fa-solid fa-coins"></i></span>
            </div>
            <div class="text-xl font-black text-indigo-900 mt-2">৳ {{ number_format($stats['total_gross'], 0) }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">মূল বেতন + ভাতা + বোনাস</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-amber-800">মোট কর্তন</span>
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xs"><i class="fa-solid fa-scissors"></i></span>
            </div>
            <div class="text-xl font-black text-amber-800 mt-2">৳ {{ number_format($stats['total_deduction'], 0) }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">পিএফ, কর, অনুপস্থিতি ও অগ্রিম</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-emerald-700">নিট ও পরিশোধিত</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs"><i class="fa-solid fa-circle-check"></i></span>
            </div>
            <div class="text-xl font-black text-emerald-700 mt-2">৳ {{ number_format($stats['total_paid'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">নিট ৳{{ number_format($stats['total_net'], 0) }} ({{ $stats['paid_rate'] }}%)</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-rose-200 shadow-xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-rose-700">বকেয়া বেতন</span>
                <span class="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-xs"><i class="fa-solid fa-hourglass-half"></i></span>
            </div>
            <div class="text-xl font-black text-rose-700 mt-2">৳ {{ number_format($stats['total_due'], 0) }}</div>
            <div class="text-[11px] text-rose-600 font-semibold mt-0.5">অপরিশোধিত: {{ $stats['unpaid_count'] }} জন</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TABS                                                           -->
    <!-- ============================================================== -->
    <div class="bg-white p-1.5 rounded-2xl border border-slate-200 shadow-xs flex flex-wrap gap-1.5">
        <button type="button" @click="activeTab = 'sheet'"
                :class="activeTab === 'sheet' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-table-list"></i>
            <span>মাসিক বেতন শিট ({{ $payrolls->count() }})</span>
        </button>

        <button type="button" @click="activeTab = 'structures'"
                :class="activeTab === 'structures' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-sliders"></i>
            <span>বেতন কাঠামো সেটআপ ({{ $stats['configured_count'] }}/{{ $stats['teachers_count'] }})</span>
        </button>

        <button type="button" @click="activeTab = 'history'"
                :class="activeTab === 'history' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-clock-rotate-left"></i>
            <span>মাসিক ইতিহাস ও মাধ্যম বিশ্লেষণ</span>
        </button>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: MONTHLY PAYROLL SHEET                                   -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'sheet'" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900">{{ $monthLabel }} — শিক্ষক ও স্টাফ বেতন শিট</h3>
                <p class="text-[11px] text-slate-500">মূল বেতন, ভাতাসমূহ, বোনাস, কর্তন ও নিট প্রদেয় টাকার বিস্তারিত হিসাব</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('institution.payroll') }}" class="flex items-center gap-2">
                    <input type="hidden" name="month" value="{{ $selectedMonth }}">
                    <input type="hidden" name="tab" value="sheet">
                    <select name="status" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-semibold">
                        <option value="">সকল অবস্থা</option>
                        <option value="paid" {{ $statusFilter === 'paid' ? 'selected' : '' }}>পরিশোধিত</option>
                        <option value="partial" {{ $statusFilter === 'partial' ? 'selected' : '' }}>আংশিক</option>
                        <option value="unpaid" {{ $statusFilter === 'unpaid' ? 'selected' : '' }}>বকেয়া</option>
                    </select>
                </form>
                <div class="relative w-56">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                    <input type="text" x-model="searchQuery" placeholder="শিক্ষকের নাম বা পে-স্লিপ..."
                           class="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-300 text-xs">
                </div>
            </div>
        </div>

        @if($payrolls->isEmpty())
        <div class="p-10 text-center text-xs text-slate-500 space-y-3">
            <i class="fa-solid fa-money-check-dollar text-4xl text-slate-300"></i>
            <div>
                <p class="font-bold text-slate-700 text-sm">{{ $monthLabel }} মাসের কোনো পে-রোল এখনো তৈরি হয়নি</p>
                <p class="mt-1">প্রথমে "বেতন কাঠামো সেটআপ" ট্যাবে শিক্ষকদের বেতন নির্ধারণ করুন, তারপর এক ক্লিকে মাসিক পে-রোল জেনারেট করুন।</p>
            </div>
            <div class="flex items-center justify-center gap-2">
                <button type="button" @click="activeTab = 'structures'" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold">বেতন কাঠামো সেটআপ</button>
                <button type="button" @click="generateModal = true" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">পে-রোল জেনারেট করুন</button>
            </div>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">পে-স্লিপ ও শিক্ষক</th>
                        <th class="px-3 py-3 text-right">মূল বেতন</th>
                        <th class="px-3 py-3 text-right">ভাতা ও বোনাস</th>
                        <th class="px-3 py-3 text-right">মোট কর্তন</th>
                        <th class="px-3 py-3 text-right">নিট প্রদেয়</th>
                        <th class="px-3 py-3 text-center">মাধ্যম</th>
                        <th class="px-3 py-3 text-center">অবস্থা</th>
                        <th class="px-4 py-3 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($payrolls as $p)
                    @php
                        $allowances = (float) $p->house_rent_allowance + (float) $p->medical_allowance + (float) $p->transport_allowance + (float) $p->other_allowance;
                        $dueAmount = max(0, (float) $p->net_salary - (float) $p->paid_amount);
                    @endphp
                    <tr x-show="matchesSearch(@js($p->payslip_no.' '.($p->teacher?->name ?? '').' '.($p->teacher?->designation ?? '')))"
                        class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $p->teacher?->name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $p->teacher?->designation ?? 'শিক্ষক' }} • <span class="font-mono text-indigo-600">{{ $p->payslip_no }}</span></div>
                        </td>
                        <td class="px-3 py-3 text-right font-semibold text-slate-800">৳ {{ number_format((float) $p->basic_salary, 0) }}</td>
                        <td class="px-3 py-3 text-right">
                            <div class="font-semibold text-emerald-700">+ ৳ {{ number_format($allowances + (float) $p->bonus_amount, 0) }}</div>
                            @if((float) $p->bonus_amount > 0)
                            <div class="text-[10px] text-amber-700">বোনাস: ৳{{ number_format((float) $p->bonus_amount, 0) }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-right">
                            <div class="font-semibold text-rose-600">- ৳ {{ number_format((float) $p->total_deduction, 0) }}</div>
                            @if($p->absent_days > 0)
                            <div class="text-[10px] text-slate-400">অনুপস্থিত: {{ $p->absent_days }} দিন</div>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-right">
                            <div class="font-black text-slate-900">৳ {{ number_format((float) $p->net_salary, 0) }}</div>
                            @if($p->payment_status === 'partial')
                            <div class="text-[10px] text-amber-700">পরিশোধিত: ৳{{ number_format((float) $p->paid_amount, 0) }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold text-[10px]">
                                {{ $methodLabels[$p->payment_method] ?? $p->payment_method }}
                            </span>
                            @if($p->transaction_ref)
                            <div class="text-[10px] font-mono text-slate-400 mt-0.5">{{ $p->transaction_ref }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-center">
                            @if($p->payment_status === 'paid')
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">পরিশোধিত</span>
                            @elseif($p->payment_status === 'partial')
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">আংশিক</span>
                            @else
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700">বকেয়া</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                @if($p->payment_status !== 'paid')
                                <button type="button"
                                        @click="openPayModal(@js(route('institution.payroll.pay', $p)), @js($p->teacher?->name ?? ''), @js($p->payslip_no), {{ (float) $p->net_salary }}, @js($p->payment_method))"
                                        class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] transition">
                                    পরিশোধ
                                </button>
                                @endif
                                <a href="{{ route('institution.payroll.print', ['mode' => 'payslip', 'payroll_id' => $p->id]) }}" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-800 hover:text-white text-slate-700 font-bold text-[11px] transition">
                                    <i class="fa-solid fa-print"></i> স্লিপ
                                </a>
                                <form method="POST" action="{{ route('institution.payroll.destroy', $p) }}" onsubmit="return confirm('এই পে-স্লিপটি মুছে ফেলতে চান?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white text-[11px] transition">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: SALARY STRUCTURE SETUP                                  -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'structures'" style="display: none;" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex items-center justify-between flex-wrap gap-2">
            <div>
                <h3 class="text-sm font-bold text-slate-900">শিক্ষক ও স্টাফদের স্থায়ী বেতন কাঠামো (Salary Structure)</h3>
                <p class="text-[11px] text-slate-500">একবার সেটআপ করলে প্রতি মাসে এক ক্লিকে স্বয়ংক্রিয় বেতন শিট তৈরি করা যাবে</p>
            </div>
        </div>

        @if($teachers->isEmpty())
        <div class="p-10 text-center text-xs text-slate-500">কোনো শিক্ষক যুক্ত করা হয়নি। প্রথমে "শিক্ষক ও স্টাফ" পাতা থেকে শিক্ষক যুক্ত করুন।</div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">শিক্ষক ও পদবি</th>
                        <th class="px-3 py-3">গ্রেড / স্কেল</th>
                        <th class="px-3 py-3 text-right">মূল বেতন</th>
                        <th class="px-3 py-3 text-right">মোট ভাতা</th>
                        <th class="px-3 py-3 text-right">স্থায়ী কর্তন</th>
                        <th class="px-3 py-3 text-right">নিট মাসিক বেতন</th>
                        <th class="px-3 py-3">পরিশোধ মাধ্যম</th>
                        <th class="px-4 py-3 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($teachers as $t)
                    @php $st = $t->salaryStructure; @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $t->name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $t->designation ?? 'শিক্ষক' }} {{ $t->department ? "• {$t->department}" : '' }}</div>
                        </td>
                        <td class="px-3 py-3">
                            @if($st)
                            <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-bold text-[10px]">{{ $st->pay_grade ?: 'স্ট্যান্ডার্ড' }}</span>
                            @else
                            <span class="text-slate-400 text-[11px]">সেটআপ হয়নি</span>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-right font-semibold">{{ $st ? '৳ '.number_format((float) $st->basic_salary, 0) : '—' }}</td>
                        <td class="px-3 py-3 text-right text-emerald-700 font-semibold">
                            {{ $st ? '+ ৳ '.number_format($st->gross_salary - (float) $st->basic_salary, 0) : '—' }}
                        </td>
                        <td class="px-3 py-3 text-right text-rose-600 font-semibold">
                            {{ $st ? '- ৳ '.number_format($st->total_deduction, 0) : '—' }}
                        </td>
                        <td class="px-3 py-3 text-right font-black text-slate-900">
                            {{ $st ? '৳ '.number_format($st->net_salary, 0) : '—' }}
                        </td>
                        <td class="px-3 py-3">
                            @if($st)
                            <div class="font-semibold text-slate-700">{{ $methodLabels[$st->payment_method] ?? $st->payment_method }}</div>
                            <div class="text-[10px] font-mono text-slate-400">{{ $st->account_number ?: $st->bank_name }}</div>
                            @else
                            <span class="text-slate-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <button type="button" @click="openStructureModal({{ $t->id }})"
                                    class="px-3 py-1.5 rounded-lg {{ $st ? 'bg-slate-100 hover:bg-indigo-600 text-slate-700 hover:text-white' : 'bg-emerald-600 hover:bg-emerald-700 text-white' }} font-bold text-[11px] transition">
                                {{ $st ? 'সম্পাদনা' : '+ সেটআপ করুন' }}
                            </button>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: HISTORY & PAYMENT METHOD BREAKDOWN                      -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'history'" style="display: none;" class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-5 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900">{{ $monthLabel }} — পরিশোধ মাধ্যম বিশ্লেষণ</h3>
                <p class="text-[11px] text-slate-500">কোন মাধ্যমে কত টাকা বেতন বরাদ্দ ও পরিশোধিত হয়েছে</p>
            </div>
            @if($methodBreakdown->isEmpty())
            <div class="text-xs text-slate-400 py-6 text-center">এই মাসে এখনো কোনো তথ্য নেই।</div>
            @else
            <div class="space-y-3">
                @foreach($methodBreakdown as $mKey => $mData)
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between text-xs">
                    <div>
                        <div class="font-bold text-slate-900">{{ $methodLabels[$mKey] ?? $mKey }}</div>
                        <div class="text-[11px] text-slate-500">{{ $mData['count'] }} জন শিক্ষক</div>
                    </div>
                    <div class="text-right">
                        <div class="font-black text-emerald-700">৳ {{ number_format($mData['paid'], 0) }} <span class="text-[10px] font-normal text-slate-400">পরিশোধিত</span></div>
                        <div class="text-[11px] text-slate-500">মোট নিট: ৳ {{ number_format($mData['net'], 0) }}</div>
                    </div>
                </div>
                @endforeach
            </div>
            @endif
        </div>

        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 sm:p-5 border-b border-slate-200">
                <h3 class="text-sm font-bold text-slate-900">বিগত মাসসমূহের পে-রোল সারসংক্ষেপ</h3>
                <p class="text-[11px] text-slate-500">যেকোনো মাসে ক্লিক করে সেই মাসের পূর্ণাঙ্গ বেতন শিট দেখুন</p>
            </div>
            @if($monthlyHistory->isEmpty())
            <div class="p-8 text-center text-xs text-slate-400">কোনো পে-রোল ইতিহাস পাওয়া যায়নি।</div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3">মাস</th>
                            <th class="px-3 py-3 text-center">শিক্ষক</th>
                            <th class="px-3 py-3 text-right">গ্রস</th>
                            <th class="px-3 py-3 text-right">নিট বেতন</th>
                            <th class="px-3 py-3 text-right">পরিশোধিত</th>
                            <th class="px-4 py-3 text-right">দেখুন</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($monthlyHistory as $hist)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-bold text-slate-900">{{ $hist->month_label }}</td>
                            <td class="px-3 py-3 text-center font-semibold">{{ $hist->staff_count }}</td>
                            <td class="px-3 py-3 text-right">৳ {{ number_format((float) $hist->total_gross, 0) }}</td>
                            <td class="px-3 py-3 text-right font-bold text-slate-900">৳ {{ number_format((float) $hist->total_net, 0) }}</td>
                            <td class="px-3 py-3 text-right font-bold text-emerald-700">৳ {{ number_format((float) $hist->total_paid, 0) }}</td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('institution.payroll', ['month' => $hist->payroll_month, 'tab' => 'sheet']) }}"
                                   class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-600 text-indigo-700 hover:text-white font-bold text-[11px] transition">
                                    খুলুন
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 1: SALARY STRUCTURE SETUP                                -->
    <!-- ============================================================== -->
    <div x-show="structureModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="structureModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-xl w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-black text-slate-900">বেতন কাঠামো সেটআপ</h3>
                    <div class="text-xs text-emerald-700 font-bold" x-text="stTeacherName"></div>
                </div>
                <button type="button" @click="structureModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.payroll.structures.store') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <input type="hidden" name="teacher_id" :value="stTeacherId">
                <input type="hidden" name="month" value="{{ $selectedMonth }}">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">পে-গ্রেড / স্কেল</label>
                        <input type="text" name="pay_grade" x-model="stPayGrade" placeholder="যেমন: MPO গ্রেড-১০ / সিনিয়র" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">মূল বেতন (Basic Salary) ৳ *</label>
                        <input type="number" name="basic_salary" x-model="stBasic" min="0" step="100" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">বাড়ি ভাড়া (৳)</label>
                        <input type="number" name="house_rent_allowance" x-model="stHouse" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">চিকিৎসা (৳)</label>
                        <input type="number" name="medical_allowance" x-model="stMedical" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">যাতায়াত (৳)</label>
                        <input type="number" name="transport_allowance" x-model="stTransport" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">অন্যান্য ভাতা (৳)</label>
                        <input type="number" name="other_allowance" x-model="stOther" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-rose-700 mb-1">প্রভিডেন্ট ফান্ড / কল্যাণ কর্তন (৳)</label>
                        <input type="number" name="provident_fund_deduction" x-model="stPf" min="0" class="w-full rounded-xl border border-rose-200 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-rose-700 mb-1">আয়কর / অন্যান্য কর্তন (৳)</label>
                        <input type="number" name="tax_deduction" x-model="stTax" min="0" class="w-full rounded-xl border border-rose-200 px-3 py-2">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">পরিশোধ মাধ্যম *</label>
                        <select name="payment_method" x-model="stMethod" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($methodLabels as $mk => $ml)
                            <option value="{{ $mk }}">{{ $ml }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">ব্যাংকের নাম</label>
                        <input type="text" name="bank_name" x-model="stBankName" placeholder="সোনালী / ইসলামী ব্যাংক" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">অ্যাকাউন্ট / মোবাইল নং</label>
                        <input type="text" name="account_number" x-model="stAccount" placeholder="অ্যাকাউন্ট / বিকাশ নং" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                    </div>
                </div>

                <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 flex items-center justify-between">
                    <span class="font-bold text-emerald-900">লাইভ হিসাব: গ্রস ৳<span x-text="structureGross().toLocaleString()"></span></span>
                    <span class="text-sm font-black text-emerald-700">নিট মাসিক: ৳ <span x-text="structureNet().toLocaleString()"></span></span>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="structureModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">কাঠামো সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 2: GENERATE MONTHLY PAYROLL                              -->
    <!-- ============================================================== -->
    <div x-show="generateModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="generateModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">মাসিক পে-রোল শিট জেনারেট করুন</h3>
                <button type="button" @click="generateModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.payroll.generate') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <div class="p-3 rounded-2xl bg-indigo-50 border border-indigo-200 text-indigo-900">
                    কাঠামো সেটআপকৃত <strong>{{ $stats['configured_count'] }} জন</strong> শিক্ষকের জন্য এক ক্লিকে মাসিক বেতন শিট তৈরি হবে (পূর্বে তৈরি থাকলে ডুপ্লিকেট হবে না)।
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">বেতনের মাস *</label>
                    <input type="month" name="payroll_month" value="{{ $selectedMonth }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">উৎসব বোনাস (% মূল বেতনের)</label>
                        <input type="number" name="bonus_percentage" value="0" min="0" max="200" step="1" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">অথবা নির্ধারিত বোনাস (৳)</label>
                        <input type="number" name="flat_bonus" value="0" min="0" step="100" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">মন্তব্য (যেমন: ঈদ-উল-ফিতর বোনাসসহ)</label>
                    <input type="text" name="remarks" placeholder="ঐচ্ছিক মন্তব্য" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="generateModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">পে-রোল তৈরি করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 3: MANUAL SINGLE ENTRY / ADJUSTMENT                      -->
    <!-- ============================================================== -->
    <div x-show="manualModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="manualModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-xl w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">একক শিক্ষকের বেতন এন্ট্রি / সমন্বয়</h3>
                <button type="button" @click="manualModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.payroll.manual.store') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">শিক্ষক নির্বাচন *</label>
                        <select name="teacher_id" x-model="mnTeacherId" @change="onManualTeacherChange()" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            <option value="">-- শিক্ষক বাছাই করুন --</option>
                            @foreach($teachers as $t)
                            <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->designation ?? 'শিক্ষক' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">মাস *</label>
                        <input type="month" name="payroll_month" value="{{ $selectedMonth }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <div><label class="block font-bold text-slate-700 mb-1">মূল বেতন *</label><input type="number" name="basic_salary" x-model="mnBasic" required min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                    <div><label class="block font-bold text-slate-700 mb-1">বাড়ি ভাড়া</label><input type="number" name="house_rent_allowance" x-model="mnHouse" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                    <div><label class="block font-bold text-slate-700 mb-1">চিকিৎসা</label><input type="number" name="medical_allowance" x-model="mnMedical" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                    <div><label class="block font-bold text-slate-700 mb-1">যাতায়াত</label><input type="number" name="transport_allowance" x-model="mnTransport" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                    <div><label class="block font-bold text-slate-700 mb-1">অন্যান্য ভাতা</label><input type="number" name="other_allowance" x-model="mnOther" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                    <div><label class="block font-bold text-emerald-700 mb-1">বোনাস / ওভারটাইম</label><input type="number" name="bonus_amount" x-model="mnBonus" min="0" class="w-full rounded-xl border border-emerald-300 px-3 py-2"></div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div><label class="block font-bold text-rose-700 mb-1">পিএফ কর্তন</label><input type="number" name="provident_fund_deduction" x-model="mnPf" min="0" class="w-full rounded-xl border border-rose-200 px-3 py-2"></div>
                    <div><label class="block font-bold text-rose-700 mb-1">কর কর্তন</label><input type="number" name="tax_deduction" x-model="mnTax" min="0" class="w-full rounded-xl border border-rose-200 px-3 py-2"></div>
                    <div><label class="block font-bold text-rose-700 mb-1">অনুপস্থিতি কর্তন</label><input type="number" name="absent_deduction" x-model="mnAbsentDed" min="0" class="w-full rounded-xl border border-rose-200 px-3 py-2"></div>
                    <div><label class="block font-bold text-rose-700 mb-1">অগ্রিম সমন্বয়</label><input type="number" name="advance_deduction" x-model="mnAdvanceDed" min="0" class="w-full rounded-xl border border-rose-200 px-3 py-2"></div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">মাধ্যম *</label>
                        <select name="payment_method" x-model="mnMethod" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($methodLabels as $mk => $ml)
                            <option value="{{ $mk }}">{{ $ml }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">মন্তব্য</label>
                        <input type="text" name="remarks" placeholder="ঐচ্ছিক নোট" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 flex items-center justify-between">
                    <span class="font-bold text-emerald-900">সর্বমোট নিট প্রদেয়:</span>
                    <span class="text-base font-black text-emerald-700">৳ <span x-text="manualNet().toLocaleString()"></span></span>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="manualModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 4: INDIVIDUAL PAYMENT DISBURSE                           -->
    <!-- ============================================================== -->
    <div x-show="payModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="payModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-black text-slate-900">বেতন পরিশোধ রেকর্ড করুন</h3>
                    <div class="text-xs text-emerald-700 font-bold" x-text="payTeacherName + ' (' + paySlipNo + ')'"></div>
                </div>
                <button type="button" @click="payModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" :action="payActionUrl" class="p-5 space-y-3 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">পরিশোধের পরিমাণ (৳) *</label>
                    <input type="number" name="paid_amount" x-model="payAmount" min="1" step="1" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-black text-slate-900">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">পরিশোধের মাধ্যম *</label>
                    <select name="payment_method" x-model="payMethod" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        @foreach($methodLabels as $mk => $ml)
                        <option value="{{ $mk }}">{{ $ml }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">চেক নং / ট্রানজেকশন রেফারেন্স (TrxID)</label>
                    <input type="text" name="transaction_ref" x-model="payRef" placeholder="যেমন: BK982341 / CHQ-105" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="payModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">পরিশোধ নিশ্চিত করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 5: BULK DISBURSE ALL UNPAID                              -->
    <!-- ============================================================== -->
    <div x-show="bulkPayModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="bulkPayModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">{{ $monthLabel }} — সকল বকেয়া পরিশোধ</h3>
                <button type="button" @click="bulkPayModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.payroll.pay-all') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <input type="hidden" name="payroll_month" value="{{ $selectedMonth }}">
                <div class="p-3.5 rounded-2xl bg-purple-50 border border-purple-200 text-purple-900">
                    মোট <strong>{{ $stats['unpaid_count'] }} জন</strong> শিক্ষকের বকেয়া <strong>৳ {{ number_format($stats['total_due'], 0) }}</strong> এক ক্লিকে পরিশোধিত হিসেবে রেকর্ড হবে।
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">পরিশোধ মাধ্যম (ঐচ্ছিক — ফাঁকা রাখলে নিজ নিজ মাধ্যম থাকবে)</label>
                    <select name="payment_method" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">প্রত্যেকের নির্ধারিত মাধ্যম রাখুন</option>
                        @foreach($methodLabels as $mk => $ml)
                        <option value="{{ $mk }}">{{ $ml }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ব্যাংক অ্যাডভাইস / ব্যাচ রেফারেন্স নং</label>
                    <input type="text" name="transaction_ref" placeholder="যেমন: ADV-2026-12" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="bulkPayModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-bold">সকল বেতন পরিশোধ করুন</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
