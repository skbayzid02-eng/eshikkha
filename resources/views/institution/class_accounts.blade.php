@extends('layouts.institution')

@section('page_title', $academicClass->name . ' — শ্রেণিভিত্তিক হিসাবরক্ষণ')

@section('content')
@php
    $paymentMethods = [
        'Cash' => 'নগদ (Cash)',
        'Bank' => 'ব্যাংক (Bank)',
        'bKash' => 'বিকাশ (bKash)',
        'Nagad' => 'নগদ (Nagad)',
        'Rocket' => 'রকেট (Rocket)',
    ];
@endphp

<div class="space-y-6" @keydown.escape.window="bulkFeeModal = false; studentPayModal = false; collectModal = false" x-data="{
    subTab: @js($activeSubTab),
    statusFilter: 'all',
    searchQuery: '',
    bulkFeeModal: false,
    studentPayModal: false,
    collectModal: false,

    // Student Direct Payment / Charge modal state
    spStudentId: '',
    spActionType: 'collect',
    spCategory: 'মাসিক বেতন',
    spTitle: '',
    spBillAmount: '',
    spReceivedAmount: '',

    // Collect Invoice modal state
    collectActionUrl: '',
    collectStudentName: '',
    collectInvoiceTitle: '',
    collectAmount: 0,
    collectMethod: 'Cash',
    collectTrxId: '',

    openStudentPayModal(studentId = '', actionType = 'collect') {
        this.spStudentId = studentId ? String(studentId) : '';
        this.spActionType = actionType;
        this.spCategory = 'মাসিক বেতন';
        this.spTitle = '';
        this.spBillAmount = '';
        this.spReceivedAmount = '';
        this.studentPayModal = true;
    },

    openCollectModal(url, studentName, title, remainingDue) {
        this.collectActionUrl = url;
        this.collectStudentName = studentName;
        this.collectInvoiceTitle = title;
        this.collectAmount = remainingDue;
        this.collectMethod = 'Cash';
        this.collectTrxId = '';
        this.collectModal = true;
    },

    matchesStudentRow(text, state) {
        if (this.statusFilter === 'due' && state !== 'partial' && state !== 'unpaid') return false;
        if (this.statusFilter === 'paid' && state !== 'paid' && state !== 'advance') return false;
        if (this.statusFilter !== 'all' && this.statusFilter !== 'due' && this.statusFilter !== 'paid' && state !== this.statusFilter) return false;
        const q = this.searchQuery.trim().toLowerCase();
        if (!q) return true;
        return String(text || '').toLowerCase().includes(q);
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
    <!-- ALL CLASSES QUICK SWITCHER BAR                                 -->
    <!-- ============================================================== -->
    <div class="bg-white px-4 py-3 rounded-2xl border border-slate-200 shadow-xs flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 text-xs">
            <a href="{{ route('institution.fees-accounts', ['tab' => 'class_accounts']) }}"
               class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold flex items-center gap-1.5 transition">
                <i class="fa-solid fa-arrow-left text-[11px]"></i>
                <span>সকল শ্রেণির হিসাব</span>
            </a>
            <span class="text-slate-300">/</span>
            <span class="font-black text-emerald-700">{{ $academicClass->name }}</span>
        </div>

        <div class="flex items-center gap-1.5 flex-wrap text-xs">
            <span class="text-[11px] font-bold text-slate-400 mr-1">অন্য শ্রেণি:</span>
            @foreach($classes as $cls)
            <a href="{{ route('institution.fees-accounts.class', $cls) }}"
               class="px-2.5 py-1 rounded-lg font-bold transition {{ $cls->id === $academicClass->id ? 'bg-emerald-600 text-white shadow-xs' : 'bg-slate-50 hover:bg-emerald-50 text-slate-700 border border-slate-200' }}">
                {{ $cls->name }}
            </a>
            @endforeach
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- CLASS HEADER BAR                                               -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white flex items-center justify-center text-xl shadow-md shadow-emerald-500/20 shrink-0">
                <i class="fa-solid fa-book-open"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">{{ $academicClass->name }} — আলাদা হিসাবরক্ষণ</h2>
                    @if(isset($activeYear) && $activeYear)
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold font-mono bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {{ $activeYear->name }} শিক্ষাবর্ষ
                    </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                    মোট শিক্ষার্থী: <strong>{{ $classSummary['total_students'] }}</strong> জন •
                    পরিশোধিত: <strong class="text-emerald-700">{{ $classSummary['paid_students_count'] }}</strong> জন •
                    বকেয়া: <strong class="text-rose-600">{{ $classSummary['due_students_count'] }}</strong> জন •
                    আদায়ের হার: <strong class="text-indigo-700">{{ $classSummary['collection_rate'] }}%</strong>
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="openStudentPayModal('', 'collect')"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition cursor-pointer">
                <i class="fa-solid fa-hand-holding-dollar"></i>
                <span>+ টাকা জমা নিন</span>
            </button>

            <button type="button" @click="openStudentPayModal('', 'charge')"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 shadow-xs flex items-center gap-1.5 transition cursor-pointer">
                <i class="fa-solid fa-file-circle-plus"></i>
                <span>+ ফি নির্ধারণ</span>
            </button>

            <button type="button" @click="bulkFeeModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs flex items-center gap-1.5 transition cursor-pointer">
                <i class="fa-solid fa-layer-group"></i>
                <span>+ এই শ্রেণির ফি জেনারেট</span>
            </button>

            <a href="{{ route('institution.fees-accounts.class.print', $academicClass) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-slate-800 hover:bg-slate-900 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print"></i>
                <span>প্রিন্ট / PDF</span>
            </a>

            <a href="{{ route('institution.fees-accounts.class.export-csv', $academicClass) }}"
               class="px-3 py-2.5 rounded-xl text-xs font-bold text-white bg-teal-600 hover:bg-teal-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-csv"></i>
                <span>CSV</span>
            </a>
        </div>
    </div>

    @if(session('success'))
    <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center gap-2.5">
        <i class="fa-solid fa-circle-check text-emerald-600 text-sm shrink-0"></i>
        <span>{{ session('success') }}</span>
    </div>
    @endif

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

    <!-- ============================================================== -->
    <!-- 6 CLASS ACCOUNTING KPI CARDS                                   -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
            <div class="text-[11px] font-bold text-slate-500">মোট শিক্ষার্থী</div>
            <div class="text-2xl font-black font-mono text-slate-900 mt-1">{{ $classSummary['total_students'] }} <span class="text-xs font-bold text-slate-400">জন</span></div>
            <div class="text-[10px] text-slate-400 mt-0.5">সক্রিয়: {{ $classSummary['active_students'] }} জন</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-xs">
            <div class="text-[11px] font-bold text-emerald-700">পরিশোধিত শিক্ষার্থী</div>
            <div class="text-2xl font-black font-mono text-emerald-700 mt-1">{{ $classSummary['paid_students_count'] }} <span class="text-xs font-bold">জন</span></div>
            <div class="text-[10px] text-sky-600 font-semibold mt-0.5">অগ্রিম: {{ $classSummary['advance_students_count'] }} জন</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-rose-200 shadow-xs">
            <div class="text-[11px] font-bold text-rose-700">বকেয়া শিক্ষার্থী</div>
            <div class="text-2xl font-black font-mono text-rose-700 mt-1">{{ $classSummary['due_students_count'] }} <span class="text-xs font-bold">জন</span></div>
            <div class="text-[10px] text-amber-700 font-semibold mt-0.5">আংশিক: {{ $classSummary['partial_students_count'] }} • দেয়নি: {{ $classSummary['unpaid_students_count'] }}</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-indigo-200 shadow-xs">
            <div class="text-[11px] font-bold text-indigo-700">মোট ধার্যকৃত ফি</div>
            <div class="text-xl font-black font-mono text-indigo-900 mt-1">৳ {{ number_format($classSummary['total_billed'], 0) }}</div>
            <div class="text-[10px] text-slate-400 mt-0.5">ফি নেই: {{ $classSummary['no_fee_students_count'] }} জন</div>
        </div>

        <div class="bg-emerald-50/70 p-4 rounded-2xl border border-emerald-300 shadow-xs">
            <div class="text-[11px] font-bold text-emerald-800">মোট আদায়কৃত</div>
            <div class="text-xl font-black font-mono text-emerald-800 mt-1">৳ {{ number_format($classSummary['total_paid'], 0) }}</div>
            <div class="text-[10px] text-emerald-700 font-bold mt-0.5">আদায়ের হার: {{ $classSummary['collection_rate'] }}%</div>
        </div>

        <div class="bg-amber-50/70 p-4 rounded-2xl border border-amber-300 shadow-xs">
            <div class="text-[11px] font-bold text-amber-900">মোট বকেয়া</div>
            <div class="text-xl font-black font-mono text-rose-700 mt-1">৳ {{ number_format($classSummary['total_due'], 0) }}</div>
            <div class="text-[10px] text-sky-700 font-semibold mt-0.5">অগ্রিম জমা: ৳ {{ number_format($classSummary['total_advance'], 0) }}</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- SUB-TABS: STUDENTS / INVOICES / PAYMENTS                       -->
    <!-- ============================================================== -->
    <div class="bg-white p-1.5 rounded-2xl border border-slate-200 shadow-xs flex flex-wrap gap-1.5">
        <button type="button" @click="subTab = 'students'"
                :class="subTab === 'students' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 transition cursor-pointer">
            <i class="fa-solid fa-users"></i>
            <span>শিক্ষার্থীভিত্তিক হিসাব ({{ $studentLedgers->count() }} জন)</span>
        </button>

        <button type="button" @click="subTab = 'invoices'"
                :class="subTab === 'invoices' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 transition cursor-pointer">
            <i class="fa-solid fa-file-invoice-dollar"></i>
            <span>শ্রেণির ফি ইনভয়েস ({{ $classFees->count() }})</span>
        </button>

        <button type="button" @click="subTab = 'payments'"
                :class="subTab === 'payments' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 transition cursor-pointer">
            <i class="fa-solid fa-receipt"></i>
            <span>পেমেন্ট রসিদ ইতিহাস ({{ $classPayments->count() }})</span>
        </button>
    </div>

    <!-- ============================================================== -->
    <!-- SUB-TAB 1: STUDENT-BY-STUDENT ACCOUNTING FOR THIS CLASS        -->
    <!-- ============================================================== -->
    <div x-show="subTab === 'students'" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                <button type="button" @click="statusFilter = 'all'" :class="statusFilter === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'" class="px-3 py-1.5 rounded-xl font-bold cursor-pointer">
                    সকল ({{ $classSummary['total_students'] }})
                </button>
                <button type="button" @click="statusFilter = 'paid'" :class="statusFilter === 'paid' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'" class="px-3 py-1.5 rounded-xl font-bold cursor-pointer">
                    পরিশোধিত ({{ $classSummary['paid_students_count'] }})
                </button>
                <button type="button" @click="statusFilter = 'due'" :class="statusFilter === 'due' ? 'bg-rose-600 text-white' : 'bg-rose-50 text-rose-700 hover:bg-rose-100'" class="px-3 py-1.5 rounded-xl font-bold cursor-pointer">
                    বকেয়া আছে ({{ $classSummary['due_students_count'] }})
                </button>
                <button type="button" @click="statusFilter = 'partial'" :class="statusFilter === 'partial' ? 'bg-amber-600 text-white' : 'bg-amber-50 text-amber-700 hover:bg-amber-100'" class="px-3 py-1.5 rounded-xl font-bold cursor-pointer">
                    আংশিক ({{ $classSummary['partial_students_count'] }})
                </button>
                <button type="button" @click="statusFilter = 'unpaid'" :class="statusFilter === 'unpaid' ? 'bg-red-700 text-white' : 'bg-red-50 text-red-700 hover:bg-red-100'" class="px-3 py-1.5 rounded-xl font-bold cursor-pointer">
                    দেয়নি ({{ $classSummary['unpaid_students_count'] }})
                </button>
                <button type="button" @click="statusFilter = 'advance'" :class="statusFilter === 'advance' ? 'bg-sky-600 text-white' : 'bg-sky-50 text-sky-700 hover:bg-sky-100'" class="px-3 py-1.5 rounded-xl font-bold cursor-pointer">
                    অগ্রিম ({{ $classSummary['advance_students_count'] }})
                </button>
                <button type="button" @click="statusFilter = 'no_fee'" :class="statusFilter === 'no_fee' ? 'bg-slate-700 text-white' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200'" class="px-3 py-1.5 rounded-xl font-bold cursor-pointer">
                    ফি নেই ({{ $classSummary['no_fee_students_count'] }})
                </button>
            </div>

            <div class="relative w-full lg:w-64">
                <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                <input type="text" x-model="searchQuery" placeholder="শিক্ষার্থীর নাম, রোল বা আইডি..."
                       class="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-300 text-xs">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">রোল ও শিক্ষার্থী</th>
                        <th class="px-3 py-3 text-right">মোট ধার্য (৳)</th>
                        <th class="px-3 py-3 text-right">মোট জমা (৳)</th>
                        <th class="px-3 py-3 text-right">বকেয়া (৳)</th>
                        <th class="px-3 py-3 text-right">অগ্রিম (৳)</th>
                        <th class="px-3 py-3 text-center">অবস্থা</th>
                        <th class="px-4 py-3 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($studentLedgers as $row)
                    @php
                        $st = $row['student'];
                        $sum = $row['summary'];
                        $state = $row['payment_state'];
                        $searchKey = $st->name . ' ' . $st->roll_number . ' ' . $st->admission_number . ' ' . ($st->guardian_phone ?? '');
                    @endphp
                    <tr x-show="matchesStudentRow(@js($searchKey), @js($state))" class="hover:bg-slate-50/80">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2.5">
                                <span class="w-8 h-8 rounded-lg bg-slate-100 text-slate-800 font-mono font-black flex items-center justify-center shrink-0">
                                    {{ $st->roll_number }}
                                </span>
                                <div>
                                    <div class="font-bold text-slate-900">{{ $st->name }}</div>
                                    <div class="text-[11px] text-slate-500">
                                        {{ $st->admission_number }}
                                        @if($st->guardian_phone) • {{ $st->guardian_phone }} @endif
                                    </div>
                                </div>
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
                            @if($state === 'paid')
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">পরিশোধিত</span>
                            @elseif($state === 'advance')
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">অগ্রিম জমা</span>
                            @elseif($state === 'partial')
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">আংশিক পরিশোধ</span>
                            @elseif($state === 'unpaid')
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700">বকেয়া (দেয়নি)</span>
                            @else
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">ফি নির্ধারিত নয়</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <button type="button" @click="openStudentPayModal({{ $st->id }}, 'collect')"
                                        class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold cursor-pointer">
                                    জমা নিন
                                </button>
                                <button type="button" @click="openStudentPayModal({{ $st->id }}, 'charge')"
                                        class="px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[11px] font-bold cursor-pointer">
                                    + ফি
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-slate-400">
                            এই শ্রেণিতে এখনো কোনো শিক্ষার্থী ভর্তি নেই।
                        </td>
                    </tr>
                    @endforelse
                </tbody>
                @if($studentLedgers->isNotEmpty())
                <tfoot class="bg-emerald-50/70 border-t-2 border-emerald-200 font-black text-slate-900">
                    <tr>
                        <td class="px-4 py-3">মোট ({{ $classSummary['total_students'] }} জন শিক্ষার্থী)</td>
                        <td class="px-3 py-3 text-right font-mono">৳ {{ number_format($classSummary['total_billed'], 0) }}</td>
                        <td class="px-3 py-3 text-right font-mono text-emerald-700">৳ {{ number_format($classSummary['total_paid'], 0) }}</td>
                        <td class="px-3 py-3 text-right font-mono text-rose-700">৳ {{ number_format($classSummary['total_due'], 0) }}</td>
                        <td class="px-3 py-3 text-right font-mono text-sky-700">৳ {{ number_format($classSummary['total_advance'], 0) }}</td>
                        <td colspan="2" class="px-4 py-3 text-right text-indigo-800">আদায়ের হার: {{ $classSummary['collection_rate'] }}%</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- SUB-TAB 2: CLASS FEE INVOICES                                  -->
    <!-- ============================================================== -->
    <div x-show="subTab === 'invoices'" x-cloak class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900">{{ $academicClass->name }} — ফি ইনভয়েসসমূহ</h3>
                <p class="text-[11px] text-slate-500">শুধুমাত্র এই শ্রেণির শিক্ষার্থীদের তৈরি করা ইনভয়েস ও মানি রসিদ</p>
            </div>
            <button type="button" @click="bulkFeeModal = true" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold cursor-pointer">
                + নতুন শ্রেণি ফি তৈরি
            </button>
        </div>
        @if($classFees->isEmpty())
        <div class="p-10 text-center text-xs text-slate-500">এই শ্রেণির জন্য এখনো কোনো ফি ইনভয়েস তৈরি করা হয়নি।</div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">ইনভয়েস ও শিরোনাম</th>
                        <th class="px-4 py-3">শিক্ষার্থী</th>
                        <th class="px-3 py-3 text-right">মোট ফি</th>
                        <th class="px-3 py-3 text-right">পরিশোধিত / বকেয়া</th>
                        <th class="px-3 py-3">শেষ তারিখ</th>
                        <th class="px-3 py-3 text-center">অবস্থা</th>
                        <th class="px-4 py-3 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($classFees as $fee)
                    @php
                        $paidAmt = $fee->status === 'paid' ? (float) $fee->amount : (float) $fee->paid_amount;
                        $dueAmt = max(0, (float) $fee->amount - $paidAmt);
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $fee->title }}</div>
                            <div class="text-[10px] font-mono text-slate-400">{{ $fee->invoice_no }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-800">{{ $fee->student?->name }}</div>
                            <div class="text-[11px] text-slate-400">রোল #{{ $fee->student?->roll_number }}</div>
                        </td>
                        <td class="px-3 py-3 text-right font-mono font-bold text-slate-900">৳ {{ number_format((float) $fee->amount, 0) }}</td>
                        <td class="px-3 py-3 text-right">
                            <div class="font-mono font-bold text-emerald-700">৳ {{ number_format($paidAmt, 0) }}</div>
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
                                        class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] cursor-pointer">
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
    <!-- SUB-TAB 3: CLASS PAYMENT RECEIPT HISTORY                       -->
    <!-- ============================================================== -->
    <div x-show="subTab === 'payments'" x-cloak class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-bold text-slate-900">{{ $academicClass->name }} — পেমেন্ট রসিদ ইতিহাস</h3>
                <p class="text-[11px] text-slate-500">এই শ্রেণির শিক্ষার্থীদের সকল জমার লেনদেন</p>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-[11px] font-bold">{{ $classPayments->count() }} টি লেনদেন</span>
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
                        <th class="px-4 py-3">গ্রহণকারী</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($classPayments as $pmt)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5">
                            <div class="font-mono font-bold text-slate-800">{{ $pmt->receipt_no }}</div>
                            <div class="text-[10px] text-slate-400">{{ $pmt->paid_at?->format('d/m/Y h:i A') }}</div>
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="font-bold text-slate-900">{{ $pmt->student?->name ?? 'শিক্ষার্থী' }}</div>
                            <div class="text-[10px] text-slate-500">রোল #{{ $pmt->student?->roll_number ?? '-' }}</div>
                        </td>
                        <td class="px-3 py-2.5">
                            <span class="inline-block px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-[10px] font-bold">{{ $pmt->category }}</span>
                            <div class="font-semibold text-slate-800 mt-0.5">{{ $pmt->title }}</div>
                        </td>
                        <td class="px-3 py-2.5 text-right font-mono font-black text-emerald-700">৳ {{ number_format((float) $pmt->amount, 0) }}</td>
                        <td class="px-3 py-2.5">
                            <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-semibold text-[10px]">{{ $pmt->payment_method }}</span>
                        </td>
                        <td class="px-4 py-2.5">
                            <div class="font-bold text-slate-800">{{ $pmt->collected_by_name ?? 'প্রতিষ্ঠান কর্তৃপক্ষ' }}</div>
                            <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ $pmt->sourceLabel() }}</span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-slate-400">এই শ্রেণির কোনো পেমেন্ট এখনো রেকর্ড হয়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 1: BULK FEE GENERATOR (PRE-SCOPED TO THIS CLASS)         -->
    <!-- ============================================================== -->
    <div x-show="bulkFeeModal" x-cloak @click.self="bulkFeeModal = false" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">{{ $academicClass->name }} — বাল্ক ফি জেনারেট</h3>
                <button type="button" @click.stop="bulkFeeModal = false" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 cursor-pointer"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.fees-accounts.bulk-fees') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <input type="hidden" name="academic_class_id" value="{{ $academicClass->id }}">
                <input type="hidden" name="redirect_class_id" value="{{ $academicClass->id }}">
                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 font-semibold">
                    শুধুমাত্র <strong>{{ $academicClass->name }}</strong>-এর সক্রিয় শিক্ষার্থীদের ({{ $classSummary['active_students'] }} জন) জন্য ইনভয়েস তৈরি হবে।
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ফির শিরোনাম *</label>
                    <input type="text" name="title" required placeholder="যেমন: ডিসেম্বর ২০২৬ মাসিক টিউশন ফি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">টাকার পরিমাণ (৳) *</label>
                        <input type="text" inputmode="decimal" name="amount" @input="normalizeAmountInput($event)" required placeholder="1500" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">শেষ তারিখ *</label>
                        <input type="date" name="due_date" value="{{ now()->addDays(10)->toDateString() }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="bulkFeeModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold cursor-pointer">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold cursor-pointer">ইনভয়েস জেনারেট করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 2: DIRECT STUDENT PAYMENT / CHARGE (THIS CLASS ONLY)     -->
    <!-- ============================================================== -->
    <div x-show="studentPayModal" x-cloak @click.self="studentPayModal = false" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900" x-text="spActionType === 'charge' ? '{{ $academicClass->name }} — নতুন ফি নির্ধারণ' : '{{ $academicClass->name }} — ফি জমা গ্রহণ'"></h3>
                <button type="button" @click.stop="studentPayModal = false" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 cursor-pointer"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.fees-accounts.student-payment') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <input type="hidden" name="redirect_class_id" value="{{ $academicClass->id }}">
                <div class="grid grid-cols-2 gap-2 p-1 bg-slate-100 rounded-xl">
                    <button type="button" @click="spActionType = 'collect'" :class="spActionType === 'collect' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600'" class="py-2 rounded-lg font-bold transition cursor-pointer">টাকা জমা নিন</button>
                    <button type="button" @click="spActionType = 'charge'" :class="spActionType === 'charge' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600'" class="py-2 rounded-lg font-bold transition cursor-pointer">নতুন ফি যোগ করুন</button>
                </div>
                <input type="hidden" name="action_type" :value="spActionType">

                <div>
                    <label class="block font-bold text-slate-700 mb-1">শিক্ষার্থী নির্বাচন করুন ({{ $academicClass->name }}) *</label>
                    <select name="student_id" x-model="spStudentId" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                        <option value="">-- শিক্ষার্থী বাছাই করুন --</option>
                        @foreach($classStudents as $st)
                        <option value="{{ $st->id }}">রোল #{{ $st->roll_number }} — {{ $st->name }} ({{ $st->admission_number }})</option>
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
                        <label class="block font-bold text-slate-700 mb-1">তারিখ</label>
                        <input type="date" name="due_date" value="{{ now()->toDateString() }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">বিবরণ / শিরোনাম *</label>
                    <input type="text" name="title" x-model="spTitle" required placeholder="যেমন: মাসিক বেতন / পরীক্ষার ফি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">নির্ধারিত ফি (৳)</label>
                        <input type="text" inputmode="decimal" name="bill_amount" x-model="spBillAmount" @input="spBillAmount = normalizeAmountInput($event)" :required="spActionType === 'charge'" placeholder="1500" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono font-bold">
                    </div>
                    <div x-show="spActionType === 'collect'">
                        <label class="block font-bold text-slate-700 mb-1">জমার পরিমাণ (৳) *</label>
                        <input type="text" inputmode="decimal" name="received_amount" x-model="spReceivedAmount" @input="spReceivedAmount = normalizeAmountInput($event)" :required="spActionType === 'collect'" placeholder="1500" class="w-full rounded-xl border border-emerald-400 px-3 py-2 font-mono font-bold text-emerald-700">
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
                        <label class="block font-bold text-slate-700 mb-1">নোট</label>
                        <input type="text" name="notes" placeholder="ঐচ্ছিক" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="studentPayModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold cursor-pointer">বাতিল</button>
                    <button type="submit" :class="spActionType === 'charge' ? 'bg-indigo-600 hover:bg-indigo-700' : 'bg-emerald-600 hover:bg-emerald-700'" class="px-5 py-2 rounded-xl text-white font-bold cursor-pointer" x-text="spActionType === 'charge' ? 'ফি সংরক্ষণ করুন' : 'পেমেন্ট সংরক্ষণ করুন'"></button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 3: COLLECT INVOICE PAYMENT                               -->
    <!-- ============================================================== -->
    <div x-show="collectModal" x-cloak @click.self="collectModal = false" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-black text-slate-900">ফি গ্রহণ ও লেজার পোস্টিং</h3>
                    <div class="text-xs text-emerald-700 font-bold" x-text="collectStudentName + ' — ' + collectInvoiceTitle"></div>
                </div>
                <button type="button" @click.stop="collectModal = false" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 cursor-pointer"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form method="POST" :action="collectActionUrl" class="p-5 space-y-3 text-xs">
                @csrf
                <input type="hidden" name="redirect_class_id" value="{{ $academicClass->id }}">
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
                    <label class="block font-bold text-slate-700 mb-1">TrxID / রেফারেন্স</label>
                    <input type="text" name="transaction_id" x-model="collectTrxId" placeholder="ঐচ্ছিক" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="collectModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold cursor-pointer">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">ফি গ্রহণ করুন</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
