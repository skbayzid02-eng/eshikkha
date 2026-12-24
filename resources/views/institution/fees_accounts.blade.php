@extends('layouts.institution')

@section('page_title', 'ফি ও অ্যাকাউন্টস (Fees & Accounts)')

@section('content')
@php
    $paymentMethods = [
        'Cash' => 'নগদ (Cash)',
        'Bank' => 'ব্যাংক (Bank)',
        'bKash' => 'বিকাশ (bKash)',
        'Nagad' => 'নগদ (Nagad)',
        'Rocket' => 'রকেট (Rocket)',
    ];

    $incomeHeadsPayload = $incomeHeads->map(fn ($h) => ['id' => $h->id, 'name' => $h->name, 'code' => $h->code])->values();
    $expenseHeadsPayload = $expenseHeads->map(fn ($h) => ['id' => $h->id, 'name' => $h->name, 'code' => $h->code])->values();
@endphp

<div class="space-y-6" @keydown.escape.window="bulkFeeModal = false; collectModal = false; txModal = false; headModal = false; studentPayModal = false" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    bulkFeeModal: false,
    collectModal: false,
    txModal: false,
    headModal: false,
    studentPayModal: false,

    // Student Direct Payment / Charge modal state
    spStudentId: '',
    spActionType: 'collect',
    spCategory: 'মাসিক বেতন',
    spTitle: '',
    spBillAmount: '',
    spReceivedAmount: '',

    openStudentPayModal(studentId = '', actionType = 'collect') {
        this.spStudentId = studentId ? String(studentId) : '';
        this.spActionType = actionType;
        this.spCategory = 'মাসিক বেতন';
        this.spTitle = '';
        this.spBillAmount = '';
        this.spReceivedAmount = '';
        this.studentPayModal = true;
    },

    incomeHeads: @js($incomeHeadsPayload),
    expenseHeads: @js($expenseHeadsPayload),

    // Collect fee modal state
    collectActionUrl: '',
    collectStudentName: '',
    collectInvoiceTitle: '',
    collectAmount: 0,
    collectMethod: 'Cash',
    collectTrxId: '',

    // Income / Expense Voucher modal state
    txType: 'income',
    txHeadId: '',

    openCollectModal(url, studentName, title, remainingDue) {
        this.collectActionUrl = url;
        this.collectStudentName = studentName;
        this.collectInvoiceTitle = title;
        this.collectAmount = remainingDue;
        this.collectMethod = 'Cash';
        this.collectTrxId = '';
        this.collectModal = true;
    },

    openTxModal(type) {
        this.txType = type;
        this.txHeadId = '';
        this.txModal = true;
    },

    currentHeads() {
        return this.txType === 'income' ? this.incomeHeads : this.expenseHeads;
    },

    matchesSearch(text) {
        const q = this.searchQuery.trim().toLowerCase();
        if (!q) return true;
        return String(text || '').toLowerCase().includes(q);
    },

    normalizeAmountInput(event) {
        const bnDigits = '০১২৩৪৫৬৭৮৯';
        let val = String(event.target.value || '').replace(/[০-৯]/g, d => bnDigits.indexOf(d));
        val = val.replace(/[^0-9.]/g, '');
        const parts = val.split('.');
        if (parts.length > 2) {
            val = parts[0] + '.' + parts.slice(1).join('');
        }
        event.target.value = val;
        return val;
    }
}">

    <!-- ============================================================== -->
    <!-- TOP HEADER BAR                                                 -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white flex items-center justify-center text-xl shadow-md shadow-emerald-500/20 shrink-0">
                <i class="fa-solid fa-scale-balanced"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">ফি ও অ্যাকাউন্টস (Fees &amp; Accounts)</h2>
                    @if(isset($activeYear) && $activeYear)
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold font-mono bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {{ $activeYear->name }} শিক্ষাবর্ষ
                    </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">শ্রেণিভিত্তিক ফি আদায়, অটো-লেজার পোস্টিং, আয়-ব্যয় ভাউচার, ক্যাশবুক, হিসাবের খাত ও আর্থিক বিবরণী (P&amp;L)</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="openStudentPayModal('', 'collect')"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 shadow-xs flex items-center gap-1.5 transition cursor-pointer">
                <i class="fa-solid fa-hand-holding-dollar text-xs"></i>
                <span>+ শিক্ষার্থী পেমেন্ট / ফি</span>
            </button>

            <button type="button" @click="openTxModal('income')"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-arrow-trend-up text-xs"></i>
                <span>+ আয় ভাউচার</span>
            </button>

            <button type="button" @click="openTxModal('expense')"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-arrow-trend-down text-xs"></i>
                <span>+ ব্যয় ভাউচার</span>
            </button>

            <button type="button" @click="bulkFeeModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-layer-group text-xs"></i>
                <span>+ শ্রেণি ফি জেনারেট</span>
            </button>

            <a href="{{ route('institution.fees-accounts.print', ['mode' => 'statement', 'from_date' => $fromDate, 'to_date' => $toDate]) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-slate-800 hover:bg-slate-900 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>আর্থিক বিবরণী</span>
            </a>

            <a href="{{ route('institution.fees-accounts.export-csv', ['from_date' => $fromDate, 'to_date' => $toDate]) }}"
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
            <span>তথ্য যাচাইয়ে ত্রুটি হয়েছে:</span>
        </div>
        <ul class="list-disc list-inside text-[11px]">
            @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Date Period Filter Bar -->
    <form method="GET" action="{{ route('institution.fees-accounts') }}" class="bg-white px-4 py-3 rounded-2xl border border-slate-200 shadow-xs flex flex-wrap items-center justify-between gap-3 text-xs">
        <input type="hidden" name="tab" :value="activeTab">
        <div class="flex items-center gap-2 font-bold text-slate-700">
            <i class="fa-regular fa-calendar-days text-emerald-600"></i>
            <span>হিসাবের সময়কাল:</span>
            <span class="font-mono text-indigo-700">{{ $fromDate }} থেকে {{ $toDate }}</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <input type="date" name="from_date" value="{{ $fromDate }}" class="rounded-xl border border-slate-300 px-2.5 py-1.5 text-xs font-semibold">
            <span class="text-slate-400">থেকে</span>
            <input type="date" name="to_date" value="{{ $toDate }}" class="rounded-xl border border-slate-300 px-2.5 py-1.5 text-xs font-semibold">
            <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs transition">ফিল্টার</button>
        </div>
    </form>

    <!-- ============================================================== -->
    <!-- 5 KPI SUMMARY CARDS                                            -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
        <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-emerald-700">মোট আয় (Income)</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs"><i class="fa-solid fa-arrow-trend-up"></i></span>
            </div>
            <div class="text-xl font-black text-emerald-700 mt-2">৳ {{ number_format($stats['total_income'], 0) }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">নির্বাচিত সময়কালের আয়</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-rose-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-rose-700">মোট ব্যয় (Expense)</span>
                <span class="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-xs"><i class="fa-solid fa-arrow-trend-down"></i></span>
            </div>
            <div class="text-xl font-black text-rose-700 mt-2">৳ {{ number_format($stats['total_expense'], 0) }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">মোট ভাউচার: {{ $stats['transactions_count'] }} টি</div>
        </div>

        <div class="bg-gradient-to-br {{ $stats['net_balance'] >= 0 ? 'from-emerald-50 to-teal-50 border-emerald-300' : 'from-rose-50 to-orange-50 border-rose-300' }} p-4 rounded-2xl border shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-700">নিট ব্যালেন্স (উদ্বৃত্ত)</span>
                <span class="w-8 h-8 rounded-xl bg-white/80 text-slate-700 flex items-center justify-center text-xs"><i class="fa-solid fa-wallet"></i></span>
            </div>
            <div class="text-xl font-black {{ $stats['net_balance'] >= 0 ? 'text-emerald-800' : 'text-rose-700' }} mt-2">
                ৳ {{ number_format($stats['net_balance'], 0) }}
            </div>
            <div class="text-[11px] text-slate-500 mt-0.5">{{ $stats['net_balance'] >= 0 ? 'উদ্বৃত্ত (Surplus)' : 'ঘাটতি (Deficit)' }}</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-indigo-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-indigo-700">আদায়কৃত শিক্ষার্থী ফি</span>
                <span class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs"><i class="fa-solid fa-receipt"></i></span>
            </div>
            <div class="text-xl font-black text-indigo-900 mt-2">৳ {{ number_format($stats['fee_collected'], 0) }}</div>
            <div class="text-[11px] text-indigo-600 font-semibold mt-0.5">আদায়ের হার: {{ $stats['fee_collection_rate'] }}%</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-amber-800">বকেয়া শিক্ষার্থী ফি</span>
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xs"><i class="fa-solid fa-clock"></i></span>
            </div>
            <div class="text-xl font-black text-amber-800 mt-2">৳ {{ number_format($stats['fee_due'], 0) }}</div>
            <div class="text-[11px] text-amber-700 mt-0.5">বকেয়া ইনভয়েস: {{ $stats['unpaid_invoices_count'] }} টি</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB BAR                                                        -->
    <!-- ============================================================== -->
    <div class="bg-white p-1.5 rounded-2xl border border-slate-200 shadow-xs flex flex-wrap gap-1.5">
        <button type="button" @click="activeTab = 'class_accounts'"
                :class="activeTab === 'class_accounts' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition cursor-pointer">
            <i class="fa-solid fa-layer-group"></i>
            <span>শ্রেণিভিত্তিক হিসাবরক্ষণ ({{ $classAccountSummaries->count() }} শ্রেণি)</span>
        </button>

        <button type="button" @click="activeTab = 'fees'"
                :class="activeTab === 'fees' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-file-invoice-dollar"></i>
            <span>ফি কালেকশন ও বকেয়া ({{ $fees->count() }})</span>
        </button>

        <button type="button" @click="activeTab = 'student_ledger'"
                :class="activeTab === 'student_ledger' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-user-graduate"></i>
            <span>শিক্ষার্থী লেজার ও লেনদেন ({{ $studentLedgers->count() }})</span>
        </button>

        <button type="button" @click="activeTab = 'ledger'"
                :class="activeTab === 'ledger' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-book"></i>
            <span>আয়-ব্যয় লেজার ও ক্যাশবুক ({{ $transactions->count() }})</span>
        </button>

        <button type="button" @click="activeTab = 'statement'"
                :class="activeTab === 'statement' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-chart-column"></i>
            <span>আর্থিক বিবরণী (P&amp;L)</span>
        </button>

        <button type="button" @click="activeTab = 'heads'"
                :class="activeTab === 'heads' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-folder-tree"></i>
            <span>হিসাবের খাত ({{ $accountHeads->count() }})</span>
        </button>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 0: CLASS-WISE SEPARATE ACCOUNTING (MANDATORY PER CLASS)    -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'class_accounts'" class="space-y-6">
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <h3 class="text-sm sm:text-base font-black text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-layer-group text-emerald-600"></i>
                    <span>প্রত্যেক শ্রেণির আলাদা হিসাবরক্ষণ (সকল শ্রেণি: {{ $classAccountSummaries->count() }} টি)</span>
                </h3>
                <p class="text-[11px] text-slate-500 mt-0.5">প্রতিটি শ্রেণিতে কতজন শিক্ষার্থী, কতজন পরিশোধ করেছে, কতজনের বকেয়া আছে এবং মোট ধার্য/আদায়/বকেয়ার পূর্ণাঙ্গ হিসাব আলাদাভাবে দেখুন ও পরিচালনা করুন</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-56">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                    <input type="text" x-model="searchQuery" placeholder="শ্রেণির নাম খুঁজুন..."
                           class="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-300 text-xs">
                </div>
                <button type="button" @click="bulkFeeModal = true"
                        class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-plus"></i>
                    <span>শ্রেণি ফি জেনারেট</span>
                </button>
            </div>
        </div>

        @if($classAccountSummaries->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-xs text-slate-500 space-y-2">
            <p class="font-bold text-slate-700">এখনো কোনো শ্রেণি তৈরি করা হয়নি।</p>
            <p>প্রতিটি শ্রেণির আলাদা হিসাবরক্ষণ দেখার জন্য প্রথমে শ্রেণি তৈরি করুন।</p>
            <a href="{{ route('institution.classes') }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold mt-2">
                <i class="fa-solid fa-shapes"></i> শ্রেণি ব্যবস্থাপনায় যান
            </a>
        </div>
        @else
        <!-- Per-Class Accounting Cards Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($classAccountSummaries as $row)
            @php
                $cls = $row['class'];
            @endphp
            <div x-show="matchesSearch(@js($cls->name.' '.$cls->numeric_level))"
                 class="bg-white rounded-2xl border border-slate-200 hover:border-emerald-300 shadow-xs p-5 flex flex-col justify-between gap-4 transition">
                <div class="space-y-3.5">
                    <!-- Class Header -->
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h4 class="text-base font-black text-slate-900">{{ $cls->name }}</h4>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 font-mono">
                                    Lvl {{ $cls->numeric_level }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                মোট শিক্ষার্থী: <strong class="text-slate-900 font-mono">{{ $row['total_students'] }}</strong> জন
                                • লেনদেন: <strong class="font-mono text-slate-700">{{ $row['payments_count'] }}</strong> টি
                            </p>
                        </div>
                        <span class="px-2.5 py-1 rounded-xl text-xs font-black font-mono {{ $row['collection_rate'] >= 80 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : ($row['collection_rate'] >= 40 ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-rose-50 text-rose-700 border border-rose-200') }}">
                            {{ $row['collection_rate'] }}%
                        </span>
                    </div>

                    <!-- Student Payment Breakdown Pills -->
                    <div class="grid grid-cols-4 gap-1.5 text-center">
                        <div class="p-2 rounded-xl bg-emerald-50/80 border border-emerald-100">
                            <div class="text-sm font-black font-mono text-emerald-700">{{ $row['paid_students_count'] }}</div>
                            <div class="text-[10px] font-bold text-emerald-800">পরিশোধিত</div>
                        </div>
                        <div class="p-2 rounded-xl bg-amber-50/80 border border-amber-100">
                            <div class="text-sm font-black font-mono text-amber-700">{{ $row['partial_students_count'] }}</div>
                            <div class="text-[10px] font-bold text-amber-800">আংশিক</div>
                        </div>
                        <div class="p-2 rounded-xl bg-rose-50/80 border border-rose-100">
                            <div class="text-sm font-black font-mono text-rose-700">{{ $row['due_students_count'] }}</div>
                            <div class="text-[10px] font-bold text-rose-800">বকেয়া</div>
                        </div>
                        <div class="p-2 rounded-xl bg-sky-50/80 border border-sky-100">
                            <div class="text-sm font-black font-mono text-sky-700">{{ $row['advance_students_count'] }}</div>
                            <div class="text-[10px] font-bold text-sky-800">অগ্রিম</div>
                        </div>
                    </div>

                    <!-- Financial Figures -->
                    <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-100 text-xs">
                        <div>
                            <div class="text-[10px] text-slate-400 font-semibold">মোট ধার্য</div>
                            <div class="font-black font-mono text-slate-800">৳ {{ number_format($row['total_billed'], 0) }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-emerald-600 font-semibold">মোট আদায়</div>
                            <div class="font-black font-mono text-emerald-700">৳ {{ number_format($row['total_paid'], 0) }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-rose-600 font-semibold">মোট বকেয়া</div>
                            <div class="font-black font-mono {{ $row['total_due'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">৳ {{ number_format($row['total_due'], 0) }}</div>
                        </div>
                    </div>

                    <!-- Collection Progress Bar -->
                    <div class="space-y-1">
                        <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                            <div class="h-full rounded-full {{ $row['collection_rate'] >= 80 ? 'bg-emerald-500' : ($row['collection_rate'] >= 40 ? 'bg-amber-500' : 'bg-rose-500') }}"
                                 style="width: {{ min(100, $row['collection_rate']) }}%"></div>
                        </div>
                        @if($row['no_fee_students_count'] > 0 || $row['total_advance'] > 0)
                        <div class="flex items-center justify-between text-[10px] text-slate-400">
                            <span>@if($row['no_fee_students_count'] > 0) ফি নির্ধারিত নয়: {{ $row['no_fee_students_count'] }} জন @endif</span>
                            <span>@if($row['total_advance'] > 0) অগ্রিম: ৳{{ number_format($row['total_advance'], 0) }} @endif</span>
                        </div>
                        @endif
                    </div>
                </div>

                <!-- Card Actions -->
                <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                    <a href="{{ route('institution.fees-accounts.class', $cls) }}"
                       class="flex-1 text-center px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-book-open"></i>
                        <span>সম্পূর্ণ হিসাব দেখুন</span>
                    </a>
                    <a href="{{ route('institution.fees-accounts.class.print', $cls) }}" target="_blank" title="এই শ্রেণির হিসাব প্রিন্ট"
                       class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-800 hover:text-white text-slate-700 text-xs font-bold transition">
                        <i class="fa-solid fa-print"></i>
                    </a>
                    <a href="{{ route('institution.fees-accounts.class.export-csv', $cls) }}" title="CSV এক্সপোর্ট"
                       class="px-3 py-2 rounded-xl bg-teal-50 hover:bg-teal-600 hover:text-white text-teal-700 text-xs font-bold transition">
                        <i class="fa-solid fa-file-csv"></i>
                    </a>
                </div>
            </div>
            @endforeach
        </div>

        <!-- Comparative Summary Table for All Classes -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h4 class="text-sm font-bold text-slate-900">সকল শ্রেণির তুলনামূলক হিসাব তালিকা</h4>
                    <p class="text-[11px] text-slate-500">এক নজরে প্রতিটি শ্রেণির শিক্ষার্থী সংখ্যা, পরিশোধিত, বকেয়া ও আদায়ের হার</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3">শ্রেণির নাম</th>
                            <th class="px-3 py-3 text-center">মোট শিক্ষার্থী</th>
                            <th class="px-3 py-3 text-center">পরিশোধিত</th>
                            <th class="px-3 py-3 text-center">আংশিক</th>
                            <th class="px-3 py-3 text-center">বকেয়া (জন)</th>
                            <th class="px-3 py-3 text-right">মোট ধার্য (৳)</th>
                            <th class="px-3 py-3 text-right">মোট আদায় (৳)</th>
                            <th class="px-3 py-3 text-right">মোট বকেয়া (৳)</th>
                            <th class="px-3 py-3 text-center">আদায়ের হার</th>
                            <th class="px-4 py-3 text-right">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($classAccountSummaries as $row)
                        @php $cls = $row['class']; @endphp
                        <tr x-show="matchesSearch(@js($cls->name.' '.$cls->numeric_level))" class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-bold text-slate-900">{{ $cls->name }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-slate-800">{{ $row['total_students'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-emerald-700">{{ $row['paid_students_count'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-amber-700">{{ $row['partial_students_count'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-rose-600">{{ $row['due_students_count'] }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold text-slate-800">৳ {{ number_format($row['total_billed'], 0) }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold text-emerald-700">৳ {{ number_format($row['total_paid'], 0) }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold {{ $row['total_due'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">৳ {{ number_format($row['total_due'], 0) }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-indigo-700">{{ $row['collection_rate'] }}%</td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('institution.fees-accounts.class', $cls) }}"
                                   class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] transition">
                                    হিসাব দেখুন
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-emerald-50/70 border-t-2 border-emerald-200 font-black text-slate-900">
                        <tr>
                            <td class="px-4 py-3">সর্বমোট ({{ $classAccountSummaries->count() }} শ্রেণি)</td>
                            <td class="px-3 py-3 text-center font-mono">{{ $classAccountSummaries->sum('total_students') }}</td>
                            <td class="px-3 py-3 text-center font-mono text-emerald-700">{{ $classAccountSummaries->sum('paid_students_count') }}</td>
                            <td class="px-3 py-3 text-center font-mono text-amber-700">{{ $classAccountSummaries->sum('partial_students_count') }}</td>
                            <td class="px-3 py-3 text-center font-mono text-rose-700">{{ $classAccountSummaries->sum('due_students_count') }}</td>
                            <td class="px-3 py-3 text-right font-mono">৳ {{ number_format($classAccountSummaries->sum('total_billed'), 0) }}</td>
                            <td class="px-3 py-3 text-right font-mono text-emerald-700">৳ {{ number_format($classAccountSummaries->sum('total_paid'), 0) }}</td>
                            <td class="px-3 py-3 text-right font-mono text-rose-700">৳ {{ number_format($classAccountSummaries->sum('total_due'), 0) }}</td>
                            @php
                                $grandBilled = (float) $classAccountSummaries->sum('total_billed');
                                $grandDue = (float) $classAccountSummaries->sum('total_due');
                                $grandRate = $grandBilled > 0 ? round((max(0.0, $grandBilled - $grandDue) / $grandBilled) * 100, 1) : 0.0;
                            @endphp
                            <td class="px-3 py-3 text-center font-mono text-indigo-800">{{ $grandRate }}%</td>
                            <td class="px-4 py-3"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: FEE COLLECTION & DUES                                   -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'fees'" x-cloak class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900">শিক্ষার্থী ফি কালেকশন ও মানি রসিদ</h3>
                <p class="text-[11px] text-slate-500">ফি গ্রহণ করলেই স্বয়ংক্রিয়ভাবে আয় লেজারে ভাউচার পোস্ট হবে</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('institution.fees-accounts') }}" class="flex items-center gap-2">
                    <input type="hidden" name="tab" value="fees">
                    <input type="hidden" name="from_date" value="{{ $fromDate }}">
                    <input type="hidden" name="to_date" value="{{ $toDate }}">
                    <select name="fee_status" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-semibold">
                        <option value="">সকল ইনভয়েস</option>
                        <option value="unpaid" {{ $feeStatusFilter === 'unpaid' ? 'selected' : '' }}>বকেয়া (Unpaid)</option>
                        <option value="partial" {{ $feeStatusFilter === 'partial' ? 'selected' : '' }}>আংশিক (Partial)</option>
                        <option value="paid" {{ $feeStatusFilter === 'paid' ? 'selected' : '' }}>পরিশোধিত (Paid)</option>
                    </select>
                </form>
                <div class="relative w-56">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                    <input type="text" x-model="searchQuery" placeholder="শিক্ষার্থী, রোল বা ইনভয়েস..."
                           class="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-300 text-xs">
                </div>
            </div>
        </div>

        @if($fees->isEmpty())
        <div class="p-10 text-center text-xs text-slate-500 space-y-2">
            <p class="font-semibold">কোনো ফি ইনভয়েস পাওয়া যায়নি।</p>
            <button type="button" @click="bulkFeeModal = true" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-bold">+ শ্রেণিভিত্তিক ফি তৈরি করুন</button>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">ইনভয়েস ও শিরোনাম</th>
                        <th class="px-4 py-3">শিক্ষার্থী ও শ্রেণি</th>
                        <th class="px-3 py-3 text-right">মোট ফি</th>
                        <th class="px-3 py-3 text-right">পরিশোধিত / বকেয়া</th>
                        <th class="px-3 py-3">শেষ তারিখ</th>
                        <th class="px-3 py-3 text-center">অবস্থা</th>
                        <th class="px-4 py-3 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($fees as $fee)
                    @php
                        $paidAmt = $fee->status === 'paid' ? (float) $fee->amount : (float) $fee->paid_amount;
                        $dueAmt = max(0, (float) $fee->amount - $paidAmt);
                    @endphp
                    <tr x-show="matchesSearch(@js($fee->invoice_no.' '.$fee->title.' '.($fee->student?->name ?? '').' '.($fee->student?->roll_number ?? '')))"
                        class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $fee->title }}</div>
                            <div class="text-[10px] font-mono text-slate-400">{{ $fee->invoice_no }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-800">{{ $fee->student?->name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $fee->student?->academicClass?->name }} • রোল {{ $fee->student?->roll_number }}</div>
                        </td>
                        <td class="px-3 py-3 text-right font-bold text-slate-900">৳ {{ number_format((float) $fee->amount, 0) }}</td>
                        <td class="px-3 py-3 text-right">
                            <div class="font-bold text-emerald-700">৳ {{ number_format($paidAmt, 0) }}</div>
                            @if($dueAmt > 0)
                            <div class="text-[10px] text-rose-600 font-semibold">বকেয়া: ৳{{ number_format($dueAmt, 0) }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-3 font-mono text-slate-600">{{ $fee->due_date?->format('d M, Y') }}</td>
                        <td class="px-3 py-3 text-center">
                            @if($fee->status === 'paid')
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">পরিশোধিত</span>
                            @elseif($fee->status === 'partial')
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">আংশিক</span>
                            @else
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700">বকেয়া</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                @if($dueAmt > 0)
                                <button type="button"
                                        @click="openCollectModal(@js(route('institution.fees-accounts.fees.collect', $fee)), @js($fee->student?->name ?? ''), @js($fee->title), {{ $dueAmt }})"
                                        class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] transition">
                                    ফি গ্রহণ
                                </button>
                                @endif
                                <a href="{{ route('institution.fees-accounts.print', ['mode' => 'receipt', 'fee_id' => $fee->id]) }}" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-800 hover:text-white text-slate-700 font-bold text-[11px] transition">
                                    <i class="fa-solid fa-print"></i> রসিদ
                                </a>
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
    <!-- TAB 2: INCOME & EXPENSE LEDGER (CASHBOOK)                      -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'ledger'" style="display: none;" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900">আয়-ব্যয় লেজার ও ক্যাশবুক ({{ $fromDate }} — {{ $toDate }})</h3>
                <p class="text-[11px] text-slate-500">সকল আয় ও ব্যয়ের ভাউচার এবং লেনদেনের বিস্তারিত বিবরণ</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('institution.fees-accounts') }}" class="flex items-center gap-2">
                    <input type="hidden" name="tab" value="ledger">
                    <input type="hidden" name="from_date" value="{{ $fromDate }}">
                    <input type="hidden" name="to_date" value="{{ $toDate }}">
                    <select name="tx_type" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-semibold">
                        <option value="">সকল লেনদেন</option>
                        <option value="income" {{ $txTypeFilter === 'income' ? 'selected' : '' }}>শুধুমাত্র আয় (Income)</option>
                        <option value="expense" {{ $txTypeFilter === 'expense' ? 'selected' : '' }}>শুধুমাত্র ব্যয় (Expense)</option>
                    </select>
                </form>
                <div class="relative w-56">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                    <input type="text" x-model="searchQuery" placeholder="ভাউচার, খাত বা বিবরণ..."
                           class="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-300 text-xs">
                </div>
            </div>
        </div>

        @if($transactions->isEmpty())
        <div class="p-10 text-center text-xs text-slate-500 space-y-2">
            <p class="font-semibold">এই সময়কালে কোনো আয় বা ব্যয় ভাউচার পাওয়া যায়নি।</p>
            <div class="flex items-center justify-center gap-2">
                <button type="button" @click="openTxModal('income')" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold">+ আয় যোগ করুন</button>
                <button type="button" @click="openTxModal('expense')" class="px-4 py-2 rounded-xl bg-rose-600 text-white font-bold">+ ব্যয় যোগ করুন</button>
            </div>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">তারিখ ও ভাউচার</th>
                        <th class="px-4 py-3">খাত ও বিবরণ</th>
                        <th class="px-3 py-3">দাতা / প্রাপক</th>
                        <th class="px-3 py-3 text-center">মাধ্যম</th>
                        <th class="px-3 py-3 text-right">আয় (৳)</th>
                        <th class="px-3 py-3 text-right">ব্যয় (৳)</th>
                        <th class="px-4 py-3 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($transactions as $tx)
                    <tr x-show="matchesSearch(@js($tx->voucher_no.' '.$tx->category_name.' '.$tx->title.' '.($tx->party_name ?? '')))"
                        class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-mono font-bold text-slate-800">{{ $tx->transaction_date?->format('d M, Y') }}</div>
                            <div class="font-mono text-[10px] text-indigo-600">{{ $tx->voucher_no }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $tx->type === 'income' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                {{ $tx->category_name }}
                            </span>
                            <div class="font-semibold text-slate-900 mt-0.5">{{ $tx->title }}</div>
                        </td>
                        <td class="px-3 py-3 text-slate-600">{{ $tx->party_name ?: '—' }}</td>
                        <td class="px-3 py-3 text-center">
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold text-[10px]">{{ $tx->payment_method }}</span>
                            @if($tx->transaction_ref)
                            <div class="text-[10px] font-mono text-slate-400">{{ $tx->transaction_ref }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-right font-black text-emerald-700">
                            {{ $tx->type === 'income' ? '৳ '.number_format((float) $tx->amount, 0) : '—' }}
                        </td>
                        <td class="px-3 py-3 text-right font-black text-rose-700">
                            {{ $tx->type === 'expense' ? '৳ '.number_format((float) $tx->amount, 0) : '—' }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('institution.fees-accounts.print', ['mode' => 'voucher', 'transaction_id' => $tx->id]) }}" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-800 hover:text-white text-slate-700 font-bold text-[11px] transition">
                                    <i class="fa-solid fa-print"></i> ভাউচার
                                </a>
                                <form method="POST" action="{{ route('institution.fees-accounts.transactions.destroy', $tx) }}" onsubmit="return confirm('ভাউচার {{ $tx->voucher_no }} মুছে ফেলতে চান?')">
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
    <!-- TAB 3: FINANCIAL STATEMENT (P&L) & CASHBOOK BREAKDOWN          -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'statement'" style="display: none;" class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-6 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-4">
            <h3 class="text-sm font-bold text-emerald-800 flex items-center gap-2">
                <i class="fa-solid fa-arrow-trend-up"></i>
                <span>খাতভিত্তিক আয়ের বিবরণ (মোট ৳{{ number_format($stats['total_income'], 0) }})</span>
            </h3>
            @forelse($incomeByCategory as $cat => $row)
            @php $pct = $stats['total_income'] > 0 ? round(($row['total'] / $stats['total_income']) * 100, 1) : 0; @endphp
            <div class="space-y-1 text-xs">
                <div class="flex justify-between">
                    <span class="font-bold text-slate-800">{{ $cat }} ({{ $row['count'] }})</span>
                    <span class="font-black text-emerald-700">৳ {{ number_format($row['total'], 0) }} ({{ $pct }}%)</span>
                </div>
                <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full bg-emerald-500 rounded-full" style="width: {{ min(100, $pct) }}%"></div>
                </div>
            </div>
            @empty
            <p class="text-xs text-slate-400">এই সময়কালে কোনো আয়ের রেকর্ড নেই।</p>
            @endforelse
        </div>

        <div class="lg:col-span-6 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-4">
            <h3 class="text-sm font-bold text-rose-800 flex items-center gap-2">
                <i class="fa-solid fa-arrow-trend-down"></i>
                <span>খাতভিত্তিক ব্যয়ের বিবরণ (মোট ৳{{ number_format($stats['total_expense'], 0) }})</span>
            </h3>
            @forelse($expenseByCategory as $cat => $row)
            @php $pct = $stats['total_expense'] > 0 ? round(($row['total'] / $stats['total_expense']) * 100, 1) : 0; @endphp
            <div class="space-y-1 text-xs">
                <div class="flex justify-between">
                    <span class="font-bold text-slate-800">{{ $cat }} ({{ $row['count'] }})</span>
                    <span class="font-black text-rose-700">৳ {{ number_format($row['total'], 0) }} ({{ $pct }}%)</span>
                </div>
                <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full bg-rose-500 rounded-full" style="width: {{ min(100, $pct) }}%"></div>
                </div>
            </div>
            @empty
            <p class="text-xs text-slate-400">এই সময়কালে কোনো ব্যয়ের রেকর্ড নেই।</p>
            @endforelse
        </div>

        <div class="lg:col-span-12 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-slate-900">মাধ্যমভিত্তিক ক্যাশবুক (Cash / Bank / MFS Summary)</h3>
                @if($stats['payroll_paid_period'] > 0)
                <span class="text-xs px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-bold">
                    এই সময়কালে শিক্ষক পে-রোল পরিশোধ: ৳ {{ number_format($stats['payroll_paid_period'], 0) }}
                </span>
                @endif
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
                @forelse($cashbookByMethod as $m => $mRow)
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                    <div class="font-black text-slate-900">{{ $paymentMethods[$m] ?? $m }}</div>
                    <div class="text-emerald-700 font-semibold">আয়: ৳ {{ number_format($mRow['income'], 0) }}</div>
                    <div class="text-rose-600 font-semibold">ব্যয়: ৳ {{ number_format($mRow['expense'], 0) }}</div>
                    <div class="pt-1 border-t border-slate-200 font-black {{ $mRow['net'] >= 0 ? 'text-slate-900' : 'text-rose-700' }}">
                        নিট: ৳ {{ number_format($mRow['net'], 0) }}
                    </div>
                </div>
                @empty
                <div class="col-span-5 text-slate-400 text-center py-4">কোনো লেনদেন পাওয়া যায়নি।</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: CHART OF ACCOUNTS (ACCOUNT HEADS)                       -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'heads'" style="display: none;" class="space-y-4">
        <div class="flex justify-end">
            <button type="button" @click="headModal = true" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold flex items-center gap-1.5">
                <i class="fa-solid fa-plus"></i> + নতুন হিসাবের খাত যুক্ত করুন
            </button>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="bg-white rounded-2xl border border-emerald-200 overflow-hidden">
                <div class="p-4 bg-emerald-50 border-b border-emerald-200 font-bold text-emerald-900 text-sm">আয়ের খাতসমূহ (Income Heads)</div>
                <div class="divide-y divide-slate-100 text-xs">
                    @foreach($incomeHeads as $ih)
                    <div class="p-3.5 flex items-center justify-between">
                        <div>
                            <span class="font-mono text-[10px] px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold mr-1.5">{{ $ih->code ?: 'INC' }}</span>
                            <span class="font-bold text-slate-900">{{ $ih->name }}</span>
                        </div>
                        <form method="POST" action="{{ route('institution.fees-accounts.heads.destroy', $ih) }}" onsubmit="return confirm('খাতটি মুছতে চান?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-rose-500 hover:text-rose-700"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-rose-200 overflow-hidden">
                <div class="p-4 bg-rose-50 border-b border-rose-200 font-bold text-rose-900 text-sm">ব্যয়ের খাতসমূহ (Expense Heads)</div>
                <div class="divide-y divide-slate-100 text-xs">
                    @foreach($expenseHeads as $eh)
                    <div class="p-3.5 flex items-center justify-between">
                        <div>
                            <span class="font-mono text-[10px] px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-bold mr-1.5">{{ $eh->code ?: 'EXP' }}</span>
                            <span class="font-bold text-slate-900">{{ $eh->name }}</span>
                        </div>
                        <form method="POST" action="{{ route('institution.fees-accounts.heads.destroy', $eh) }}" onsubmit="return confirm('খাতটি মুছতে চান?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-rose-500 hover:text-rose-700"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 1: BULK CLASS FEE GENERATOR                              -->
    <!-- ============================================================== -->
    <div x-show="bulkFeeModal" x-cloak @click.self="bulkFeeModal = false" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">শ্রেণিভিত্তিক বাল্ক ফি ইনভয়েস তৈরি</h3>
                <button type="button" @click.stop="bulkFeeModal = false" aria-label="বন্ধ করুন" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition cursor-pointer"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.fees-accounts.bulk-fees') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">শ্রেণি নির্বাচন করুন</label>
                    <select name="academic_class_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                        <option value="">সকল শ্রেণির সক্রিয় শিক্ষার্থী</option>
                        @foreach($classes as $cls)
                        <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ফির শিরোনাম *</label>
                    <input type="text" name="title" required placeholder="যেমন: ডিসেম্বর ২০২৬ মাসিক টিউশন ফি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">টাকার পরিমাণ (৳) *</label>
                        <input type="text" inputmode="decimal" name="amount" @input="normalizeAmountInput($event)" required placeholder="যেমন: 1500 বা ১৫০০" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold text-slate-900">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">পরিশোধের শেষ তারিখ *</label>
                        <input type="date" name="due_date" value="{{ now()->addDays(10)->toDateString() }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click.stop="bulkFeeModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold cursor-pointer">ইনভয়েস জেনারেট করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 2: COLLECT FEE PAYMENT + AUTO LEDGER                     -->
    <!-- ============================================================== -->
    <div x-show="collectModal" x-cloak @click.self="collectModal = false" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-black text-slate-900">ফি গ্রহণ ও লেজার পোস্টিং</h3>
                    <div class="text-xs text-emerald-700 font-bold" x-text="collectStudentName + ' — ' + collectInvoiceTitle"></div>
                </div>
                <button type="button" @click.stop="collectModal = false" aria-label="বন্ধ করুন" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition cursor-pointer"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" :action="collectActionUrl" class="p-5 space-y-3 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">গ্রহণের পরিমাণ (৳) *</label>
                    <input type="text" inputmode="decimal" name="received_amount" x-model="collectAmount" @input="collectAmount = normalizeAmountInput($event)" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-black text-slate-900">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">পেমেন্ট মাধ্যম *</label>
                    <select name="payment_method" x-model="collectMethod" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        @foreach($paymentMethods as $pk => $pl)
                        <option value="{{ $pk }}">{{ $pl }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">TrxID / রসিদ রেফারেন্স</label>
                    <input type="text" name="transaction_id" x-model="collectTrxId" placeholder="ঐচ্ছিক (ফাঁকা রাখলে স্বয়ংক্রিয়)" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="collectModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">ফি গ্রহণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 3: INCOME / EXPENSE VOUCHER ENTRY                        -->
    <!-- ============================================================== -->
    <div x-show="txModal" x-cloak @click.self="txModal = false" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black" :class="txType === 'income' ? 'text-emerald-800' : 'text-rose-800'" x-text="txType === 'income' ? 'নতুন আয় ভাউচার (Credit Voucher)' : 'নতুন ব্যয় ভাউচার (Debit Voucher)'"></h3>
                <button type="button" @click.stop="txModal = false" aria-label="বন্ধ করুন" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition cursor-pointer"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.fees-accounts.transactions.store') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <input type="hidden" name="type" :value="txType">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">হিসাবের খাত</label>
                        <select name="account_head_id" x-model="txHeadId" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            <option value="">-- খাত বাছাই করুন --</option>
                            <template x-for="h in currentHeads()" :key="h.id">
                                <option :value="h.id" x-text="(h.code ? h.code + ' — ' : '') + h.name"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">তারিখ *</label>
                        <input type="date" name="transaction_date" value="{{ now()->toDateString() }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">বিবরণ / শিরোনাম *</label>
                    <input type="text" name="title" required placeholder="যেমন: ডিসেম্বর মাসের বিদ্যুৎ বিল পরিশোধ / সরকারি অনুদান" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">টাকার পরিমাণ (৳) *</label>
                        <input type="text" inputmode="decimal" name="amount" @input="normalizeAmountInput($event)" required placeholder="যেমন: 1500 বা ১৫০০" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-black text-slate-900">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">মাধ্যম *</label>
                        <select name="payment_method" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($paymentMethods as $pk => $pl)
                            <option value="{{ $pk }}">{{ $pl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">দাতা / প্রাপক</label>
                        <input type="text" name="party_name" placeholder="ব্যক্তি বা প্রতিষ্ঠান" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">চেক / TrxID রেফারেন্স</label>
                        <input type="text" name="transaction_ref" placeholder="ঐচ্ছিক" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">নোট / মন্তব্য</label>
                        <input type="text" name="notes" placeholder="ঐচ্ছিক মন্তব্য" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="txModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" :class="txType === 'income' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-rose-600 hover:bg-rose-700'" class="px-5 py-2 rounded-xl text-white font-bold">ভাউচার সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1B: STUDENT-WISE FEE LEDGER & UNIFIED TRANSACTIONS         -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'student_ledger'" x-cloak class="space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 border-b border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">শিক্ষার্থীভিত্তিক স্বয়ংক্রিয় ফি ও ব্যালেন্স হিসাব</h3>
                    <p class="text-[11px] text-slate-500">প্রতিষ্ঠান প্যানেল ও শিক্ষক অ্যাপ থেকে নেওয়া সকল পেমেন্ট স্বয়ংক্রিয়ভাবে হিসাব হয়ে স্টুডেন্ট অ্যাপ ও সুপার অ্যাডমিনে দেখায়</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative w-56">
                        <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input type="text" x-model="searchQuery" placeholder="শিক্ষার্থীর নাম, রোল বা শ্রেণি..."
                               class="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-300 text-xs">
                    </div>
                    <button type="button" @click="openStudentPayModal('', 'charge')"
                            class="px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold cursor-pointer">
                        + ফি নির্ধারণ
                    </button>
                    <button type="button" @click="openStudentPayModal('', 'collect')"
                            class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                        + টাকা জমা নিন
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3">শিক্ষার্থী</th>
                            <th class="px-3 py-3 text-right">মোট নির্ধারিত</th>
                            <th class="px-3 py-3 text-right">মোট জমা</th>
                            <th class="px-3 py-3 text-right">বকেয়া (পাবে)</th>
                            <th class="px-3 py-3 text-right">অগ্রিম / বেশি জমা</th>
                            <th class="px-3 py-3 text-center">অবস্থা</th>
                            <th class="px-4 py-3 text-right">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($studentLedgers as $row)
                        @php
                            $st = $row['student'];
                            $sum = $row['summary'];
                            $searchKey = $st->name . ' ' . $st->roll_number . ' ' . $st->admission_number . ' ' . ($st->academicClass?->name ?? '');
                        @endphp
                        <tr x-show="matchesSearch(@js($searchKey))" class="hover:bg-slate-50/70">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $st->name }}</div>
                                <div class="text-[11px] text-slate-500">
                                    {{ $st->academicClass?->name ?? 'শ্রেণি নেই' }} • রোল #{{ $st->roll_number }} • {{ $st->admission_number }}
                                </div>
                            </td>
                            <td class="px-3 py-3 text-right font-mono font-bold text-slate-800">৳ {{ number_format($sum['total_billed'], 0) }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold text-emerald-700">৳ {{ number_format($sum['total_paid'], 0) }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold {{ $sum['total_due'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                                ৳ {{ number_format($sum['total_due'], 0) }}
                            </td>
                            <td class="px-3 py-3 text-right font-mono font-bold {{ $sum['advance_balance'] > 0 ? 'text-sky-600' : 'text-slate-400' }}">
                                ৳ {{ number_format($sum['advance_balance'], 0) }}
                            </td>
                            <td class="px-3 py-3 text-center">
                                @if($sum['balance_status'] === 'due')
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700">বকেয়া আছে</span>
                                @elseif($sum['balance_status'] === 'advance')
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-700">অগ্রিম জমা</span>
                                @else
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700">পরিশোধিত</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button" @click="openStudentPayModal({{ $st->id }}, 'collect')"
                                            class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold cursor-pointer">
                                        জমা নিন
                                    </button>
                                    <button type="button" @click="openStudentPayModal({{ $st->id }}, 'charge')"
                                            class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[11px] font-bold cursor-pointer">
                                        + ফি
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-400">কোনো শিক্ষার্থী পাওয়া যায়নি।</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Student Fee Payments History -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">সাম্প্রতিক শিক্ষার্থী ফি জমার রসিদ ও লেনদেনের ইতিহাস</h3>
                    <p class="text-[11px] text-slate-500">শিক্ষক অ্যাপ, প্রতিষ্ঠান প্যানেল বা অভিভাবক/স্টুডেন্ট অ্যাপ থেকে নেওয়া প্রতিটি পেমেন্ট এখানে দেখাবে</p>
                </div>
                <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-[11px] font-bold">{{ $recentStudentPayments->count() }} টি লেনদেন</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3">রসিদ ও তারিখ</th>
                            <th class="px-3 py-3">শিক্ষার্থী</th>
                            <th class="px-3 py-3">খাত ও বিবরণ</th>
                            <th class="px-3 py-3 text-right">জমার পরিমাণ</th>
                            <th class="px-3 py-3">মাধ্যম</th>
                            <th class="px-4 py-3">গ্রহণকারী ও সোর্স</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($recentStudentPayments as $pmt)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-2.5">
                                <div class="font-mono font-bold text-slate-800">{{ $pmt->receipt_no }}</div>
                                <div class="text-[10px] text-slate-400">{{ $pmt->paid_at?->format('d/m/Y h:i A') }}</div>
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="font-bold text-slate-900">{{ $pmt->student?->name ?? 'শিক্ষার্থী' }}</div>
                                <div class="text-[10px] text-slate-500">{{ $pmt->student?->academicClass?->name ?? '' }} • রোল #{{ $pmt->student?->roll_number ?? '-' }}</div>
                            </td>
                            <td class="px-3 py-2.5">
                                <span class="inline-block px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-[10px] font-bold">{{ $pmt->category }}</span>
                                <div class="font-semibold text-slate-800 mt-0.5">{{ $pmt->title }}</div>
                                @if($pmt->notes)
                                <div class="text-[10px] text-slate-400">{{ $pmt->notes }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-right font-mono font-black text-emerald-700">৳ {{ number_format($pmt->amount, 0) }}</td>
                            <td class="px-3 py-2.5">
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-semibold text-[10px]">{{ $pmt->payment_method }}</span>
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="font-bold text-slate-800">{{ $pmt->collected_by_name ?? 'প্রতিষ্ঠান কর্তৃপক্ষ' }}</div>
                                <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $pmt->source === 'teacher_app' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">
                                    {{ $pmt->sourceLabel() }} ({{ $pmt->roleLabel() }})
                                </span>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-400">এখনো কোনো শিক্ষার্থী ফি লেনদেন রেকর্ড হয়নি।</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 4: ADD ACCOUNT HEAD                                      -->
    <!-- ============================================================== -->
    <div x-show="headModal" x-cloak @click.self="headModal = false" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">নতুন হিসাবের খাত যুক্ত করুন</h3>
                <button type="button" @click.stop="headModal = false" aria-label="বন্ধ করুন" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition cursor-pointer"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.fees-accounts.heads.store') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">ধরন *</label>
                        <select name="type" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            <option value="income">আয়ের খাত (Income)</option>
                            <option value="expense">ব্যয়ের খাত (Expense)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">কোড</label>
                        <input type="text" name="code" placeholder="INC-106 / EXP-206" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">খাতের নাম *</label>
                    <input type="text" name="name" required placeholder="যেমন: ল্যাবরেটরি ও লাইব্রেরি ফি / পরিবহন জ্বালানি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="headModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">খাত সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 5: DIRECT STUDENT PAYMENT OR FEE CHARGE                  -->
    <!-- ============================================================== -->
    <div x-show="studentPayModal" x-cloak @click.self="studentPayModal = false" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900" x-text="spActionType === 'charge' ? 'শিক্ষার্থীর নতুন ফি নির্ধারণ করুন' : 'শিক্ষার্থীর ফি জমা গ্রহণ করুন'"></h3>
                <button type="button" @click.stop="studentPayModal = false" aria-label="বন্ধ করুন" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition cursor-pointer"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.fees-accounts.student-payment') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-2 p-1 bg-slate-100 rounded-xl">
                    <button type="button" @click="spActionType = 'collect'" :class="spActionType === 'collect' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600'" class="py-2 rounded-lg font-bold transition cursor-pointer">টাকা জমা নিন</button>
                    <button type="button" @click="spActionType = 'charge'" :class="spActionType === 'charge' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600'" class="py-2 rounded-lg font-bold transition cursor-pointer">নতুন ফি যোগ করুন</button>
                </div>
                <input type="hidden" name="action_type" :value="spActionType">

                <div>
                    <label class="block font-bold text-slate-700 mb-1">শিক্ষার্থী নির্বাচন করুন *</label>
                    <select name="student_id" x-model="spStudentId" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                        <option value="">-- শিক্ষার্থী বাছাই করুন --</option>
                        @foreach($students as $st)
                        <option value="{{ $st->id }}">{{ $st->name }} ({{ $st->academicClass?->name ?? 'শ্রেণি নেই' }} • রোল #{{ $st->roll_number }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">ফি-এর খাত *</label>
                        <select name="category" x-model="spCategory" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            @foreach($feeCategories as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">শেষ তারিখ</label>
                        <input type="date" name="due_date" value="{{ now()->toDateString() }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">বিবরণ / শিরোনাম *</label>
                    <input type="text" name="title" x-model="spTitle" required placeholder="যেমন: ডিসেম্বর মাসিক বেতন / বার্ষিক পরীক্ষার ফি / আবাসিক ফি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">নির্ধারিত ফি (৳) <span class="text-slate-400 font-normal" x-show="spActionType === 'collect'">(খালি রাখলে অগ্রিম/সাধারণ জমা)</span></label>
                        <input type="text" inputmode="decimal" name="bill_amount" x-model="spBillAmount" @input="spBillAmount = normalizeAmountInput($event)" :required="spActionType === 'charge'" placeholder="যেমন: 1500" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono font-bold">
                    </div>
                    <div x-show="spActionType === 'collect'">
                        <label class="block font-bold text-slate-700 mb-1">জমার পরিমাণ (৳) *</label>
                        <input type="text" inputmode="decimal" name="received_amount" x-model="spReceivedAmount" @input="spReceivedAmount = normalizeAmountInput($event)" :required="spActionType === 'collect'" placeholder="যেমন: 1000 বা 2000" class="w-full rounded-xl border border-emerald-400 px-3 py-2 font-mono font-bold text-emerald-700">
                    </div>
                </div>

                <div x-show="spActionType === 'collect'" class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">পেমেন্ট মাধ্যম</label>
                        <select name="payment_method" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                            @foreach($paymentMethods as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">নোট / মন্তব্য</label>
                        <input type="text" name="notes" placeholder="ঐচ্ছিক মন্তব্য" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="studentPayModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold cursor-pointer">বাতিল</button>
                    <button type="submit" :class="spActionType === 'charge' ? 'bg-indigo-600 hover:bg-indigo-700' : 'bg-emerald-600 hover:bg-emerald-700'" class="px-5 py-2 rounded-xl text-white font-bold cursor-pointer" x-text="spActionType === 'charge' ? 'ফি সংরক্ষণ করুন' : 'পেমেন্ট সংরক্ষণ করুন'"></button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
