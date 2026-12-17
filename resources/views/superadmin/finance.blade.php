@extends('layouts.superadmin')

@section('title', 'Financial Management System')
@section('page-title', 'ফাইন্যান্সিয়াল ম্যানেজমেন্ট সিস্টেম')

@section('content')
<div
    class="space-y-6"
    x-data="{
        showNewPayment: {{ $errors->any() ? 'true' : 'false' }},
        txType: @js(old('transaction_type', 'student_subscription')),
        devices: {{ (int) old('devices_count', 1) }},
        unitPrice: 100,
        computedAmount() {
            return Math.max(1, Number(this.devices || 1)) * Math.max(0, Number(this.unitPrice || 100));
        }
    }"
>
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950/60 border border-slate-800 rounded-2xl p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 text-xs font-semibold px-3 py-1 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 mb-2">
                <i class="fa-solid fa-sack-dollar"></i>
                <span>Platform Revenue, Verification &amp; Refund Ledger</span>
            </div>
            <h1 class="text-2xl font-bold text-white">Financial Management System</h1>
            <p class="text-sm text-slate-400 mt-1">
                সব প্রতিষ্ঠান ও শিক্ষার্থীর সাবস্ক্রিপশন হিসাব (প্রতিষ্ঠান প্যানেল ও শিক্ষক অ্যাপ ফ্রি; স্টুডেন্ট অ্যাপ ৳১০০/মোবাইল), পেমেন্ট যাচাই, মাসিক ও বার্ষিক আয়ের রিপোর্ট, বকেয়া, রিফান্ড এবং সম্পূর্ণ লেনদেন ইতিহাস।
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <form method="GET" action="{{ route('super-admin.finance') }}" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                @if($institutionId)
                <input type="hidden" name="institution_id" value="{{ $institutionId }}">
                @endif
                <select name="year" onchange="this.form.submit()" class="bg-slate-950 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs font-semibold text-white focus:border-emerald-500 focus:outline-none">
                    @foreach($availableYears as $yr)
                    <option value="{{ $yr }}" {{ $selectedYear === (int) $yr ? 'selected' : '' }}>আয়বর্ষ {{ $yr }}</option>
                    @endforeach
                </select>
            </form>

            <button
                type="button"
                @click="showNewPayment = !showNewPayment"
                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold text-xs shadow-lg shadow-emerald-600/20 transition cursor-pointer"
            >
                <i class="fa-solid" :class="showNewPayment ? 'fa-chevron-up' : 'fa-plus'"></i>
                <span x-text="showNewPayment ? 'ফর্ম বন্ধ করুন' : 'নতুন পেমেন্ট / ইনভয়েস রেকর্ড'"></span>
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

    <!-- Executive KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-slate-950/80 border border-emerald-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>মোট নিট আয় (Net)</span>
                <i class="fa-solid fa-bangladeshi-taka-sign text-emerald-400"></i>
            </div>
            <div class="text-2xl font-bold text-emerald-400 mt-1.5">৳{{ number_format($kpis['net_revenue']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">মোট যাচাইকৃত: ৳{{ number_format($kpis['gross_verified']) }}</div>
        </div>

        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>চলতি মাসের আয়</span>
                <i class="fa-solid fa-calendar-day text-cyan-400"></i>
            </div>
            <div class="text-2xl font-bold text-cyan-300 mt-1.5">৳{{ number_format($kpis['this_month_net']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">{{ date('F Y') }}</div>
        </div>

        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>বার্ষিক আয় ({{ $selectedYear }})</span>
                <i class="fa-solid fa-chart-column text-sky-400"></i>
            </div>
            <div class="text-2xl font-bold text-sky-300 mt-1.5">৳{{ number_format($kpis['selected_year_net']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">নির্বাচিত বছর</div>
        </div>

        <div class="bg-slate-950/80 border border-amber-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>বকেয়া ও যাচাই বাকি</span>
                <i class="fa-solid fa-hourglass-half text-amber-400"></i>
            </div>
            <div class="text-2xl font-bold text-amber-300 mt-1.5">৳{{ number_format($kpis['pending_amount'] + $kpis['due_subscriptions_amount']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">যাচাই বাকি: {{ $kpis['pending_count'] }} • বকেয়া সাব: {{ $kpis['due_subscriptions_count'] }}</div>
        </div>

        <div class="bg-slate-950/80 border border-violet-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>মোট রিফান্ড (Refund)</span>
                <i class="fa-solid fa-rotate-left text-violet-400"></i>
            </div>
            <div class="text-2xl font-bold text-violet-300 mt-1.5">৳{{ number_format($kpis['refunded_total']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">রিফান্ড লেনদেন: {{ $kpis['refunded_count'] }}টি</div>
        </div>
    </div>

    <!-- Record New Payment Form -->
    <div x-show="showNewPayment" x-transition class="bg-slate-950 border border-emerald-500/30 rounded-2xl p-6 shadow-2xl">
        <div class="pb-4 border-b border-slate-800">
            <h2 class="text-base font-bold text-white flex items-center gap-2">
                <i class="fa-solid fa-file-invoice-dollar text-emerald-400"></i>
                <span>নতুন সাবস্ক্রিপশন পেমেন্ট / ইনভয়েস রেকর্ড করুন</span>
            </h2>
            <p class="text-xs text-slate-400 mt-0.5">স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন (১ মোবাইল = ৳১০০, ২ মোবাইল = ৳২০০) অথবা প্রতিষ্ঠান বিলিং পেমেন্ট রেকর্ড করে যাচাই বা বকেয়া হিসেবে রাখুন।</p>
        </div>

        <form action="{{ route('super-admin.finance.store') }}" method="POST" class="mt-4 space-y-4">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">লেনদেনের ধরন *</label>
                    <select name="transaction_type" x-model="txType" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white focus:border-emerald-500 focus:outline-none">
                        <option value="student_subscription">শিক্ষার্থী স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন</option>
                        <option value="institution_billing">প্রতিষ্ঠান বাল্ক / বিশেষ বিলিং</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">শিক্ষা প্রতিষ্ঠান *</label>
                    <select name="institution_id" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white focus:border-emerald-500 focus:outline-none">
                        <option value="">প্রতিষ্ঠান নির্বাচন করুন</option>
                        @foreach($institutionsList as $instOption)
                        <option value="{{ $instOption->id }}" {{ (int) old('institution_id', $institutionId) === $instOption->id ? 'selected' : '' }}>
                            {{ $instOption->name }} ({{ $instOption->code }})
                        </option>
                        @endforeach
                    </select>
                </div>

                <div x-show="txType === 'student_subscription'">
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">শিক্ষার্থী *</label>
                    <select name="student_id" :required="txType === 'student_subscription'" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white focus:border-emerald-500 focus:outline-none">
                        <option value="">শিক্ষার্থী নির্বাচন করুন</option>
                        @foreach($studentsForSelect as $stOption)
                        <option value="{{ $stOption->id }}" {{ (int) old('student_id') === $stOption->id ? 'selected' : '' }}>
                            {{ $stOption->name }} (রোল #{{ $stOption->roll_number }} — {{ $stOption->institution?->code }})
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">মোবাইল ডিভাইস সংখ্যা (৳১০০/মোবাইল)</label>
                    <input type="number" name="devices_count" x-model="devices" min="1" max="10" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">টাকার পরিমাণ (৳ BDT)</label>
                    <input type="number" name="amount" :placeholder="computedAmount()" value="{{ old('amount') }}" min="1" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white placeholder-slate-400 focus:border-emerald-500 focus:outline-none">
                    <div class="text-[10px] text-emerald-400 mt-1">খালি রাখলে স্বয়ংক্রিয় হিসাব হবে: ৳<span x-text="computedAmount()"></span></div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">পেমেন্ট মাধ্যম *</label>
                    <select name="payment_method" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white focus:border-emerald-500 focus:outline-none">
                        @foreach(\App\Models\PlatformTransaction::PAYMENT_METHODS as $method)
                        <option value="{{ $method }}" {{ old('payment_method', 'bKash') === $method ? 'selected' : '' }}>{{ $method }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">ট্রানজেকশন আইডি (TrxID / Reference)</label>
                    <input type="text" name="payment_reference" value="{{ old('payment_reference') }}" placeholder="যেমন: BKX98451234" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">প্রদানকারীর মোবাইল নম্বর</label>
                    <input type="text" name="payer_phone" value="{{ old('payer_phone') }}" placeholder="017XXXXXXXX" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">প্রাথমিক স্ট্যাটাস *</label>
                    <select name="status" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white focus:border-emerald-500 focus:outline-none">
                        <option value="pending" {{ old('status', 'pending') === 'pending' ? 'selected' : '' }}>বকেয়া / যাচাইয়ের জন্য অপেক্ষমান (Pending)</option>
                        <option value="verified" {{ old('status') === 'verified' ? 'selected' : '' }}>সরাসরি যাচাইকৃত ও পরিশোধিত (Verified)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">বিলিং মাস/সময়</label>
                    <input type="text" name="billing_period" value="{{ old('billing_period', date('Y-m')) }}" placeholder="2026-12" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white focus:border-emerald-500 focus:outline-none">
                </div>

                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">নোট / মন্তব্য</label>
                    <input type="text" name="verification_notes" value="{{ old('verification_notes') }}" placeholder="পেমেন্ট সংক্রান্ত যেকোনো তথ্য..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-xs text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>
            </div>

            <div class="flex justify-end gap-2.5">
                <button type="button" @click="showNewPayment = false" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300 text-xs font-semibold cursor-pointer">বাতিল</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold cursor-pointer">
                    <i class="fa-solid fa-check mr-1"></i> লেনদেন সংরক্ষণ করুন
                </button>
            </div>
        </form>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-800 pb-3">
        @php
            $financeTabs = [
                'overview' => ['label' => 'ওভারভিউ', 'icon' => 'fa-chart-pie'],
                'institutions' => ['label' => 'প্রতিষ্ঠান সাবস্ক্রিপশন হিসাব', 'icon' => 'fa-building-columns'],
                'students' => ['label' => 'শিক্ষার্থী সাবস্ক্রিপশন হিসাব', 'icon' => 'fa-user-graduate'],
                'dues' => ['label' => 'পেমেন্ট যাচাই ও বকেয়া', 'icon' => 'fa-circle-check', 'badge' => $kpis['pending_count']],
                'reports' => ['label' => 'মাসিক ও বার্ষিক আয় রিপোর্ট', 'icon' => 'fa-chart-bar'],
                'refunds' => ['label' => 'Refund Management', 'icon' => 'fa-rotate-left', 'badge' => $kpis['refunded_count']],
                'ledger' => ['label' => 'সব লেনদেনের ইতিহাস', 'icon' => 'fa-receipt'],
            ];
        @endphp
        @foreach($financeTabs as $tKey => $tMeta)
        <a
            href="{{ route('super-admin.finance', array_merge(request()->query(), ['tab' => $tKey])) }}"
            class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-semibold transition {{ $tab === $tKey ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/20' : 'bg-slate-950 text-slate-400 hover:text-white border border-slate-800' }}"
        >
            <i class="fa-solid {{ $tMeta['icon'] }}"></i>
            <span>{{ $tMeta['label'] }}</span>
            @if(!empty($tMeta['badge']) && $tMeta['badge'] > 0)
            <span class="text-[10px] px-1.5 py-0.5 rounded-full {{ $tab === $tKey ? 'bg-white/20 text-white' : 'bg-amber-500/20 text-amber-300' }}">{{ $tMeta['badge'] }}</span>
            @endif
        </a>
        @endforeach
    </div>

    <!-- SECTION A: Payment Verification Queue & Due Payments -->
    @if($tab === 'overview' || $tab === 'dues')
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <!-- Pending Payment Verification Queue -->
        <div class="bg-slate-950 border border-amber-500/30 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-shield-check text-amber-400"></i>
                        <span>পেমেন্ট যাচাই কিউ (Pending Verification)</span>
                    </h2>
                    <p class="text-[11px] text-slate-400 mt-0.5">TrxID যাচাই করে অনুমোদন করলে শিক্ষার্থীর স্টুডেন্ট অ্যাপ সাথে সাথে সক্রিয় হবে।</p>
                </div>
                <span class="text-xs font-bold px-2.5 py-1 rounded-lg bg-amber-500/15 text-amber-300 border border-amber-500/30">
                    {{ $pendingTransactions->count() }}টি • ৳{{ number_format($kpis['pending_amount']) }}
                </span>
            </div>

            <div class="divide-y divide-slate-800/70">
                @forelse($pendingTransactions as $pTx)
                <div x-data="{ showReject: false }" class="p-4 space-y-3 hover:bg-slate-900/40">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-mono font-bold text-emerald-300">{{ $pTx->invoice_no }}</span>
                                <span class="text-[10px] px-2 py-0.5 rounded bg-slate-800 text-slate-300">{{ $pTx->payment_method }}</span>
                                @if($pTx->payment_reference)
                                <span class="text-[10px] font-mono px-2 py-0.5 rounded bg-amber-500/15 text-amber-300">Trx: {{ $pTx->payment_reference }}</span>
                                @endif
                            </div>
                            <div class="text-xs font-bold text-white mt-1">
                                {{ $pTx->student?->name ?? 'প্রতিষ্ঠান বিলিং' }}
                                <span class="text-slate-400 font-normal">• {{ $pTx->institution?->name }}</span>
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5">
                                ডিভাইস: {{ $pTx->devices_count }}টি • ফোন: {{ $pTx->payer_phone ?? 'N/A' }}
                                @if($pTx->due_date) • শেষ তারিখ: {{ $pTx->due_date->format('d M Y') }} @endif
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-base font-bold text-amber-300">৳{{ number_format($pTx->amount) }}</div>
                            <div class="text-[10px] text-slate-500">{{ $pTx->created_at?->diffForHumans() }}</div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <form action="{{ route('super-admin.finance.verify', $pTx->id) }}" method="POST" class="flex flex-wrap items-center gap-2 flex-1">
                            @csrf
                            <input type="text" name="payment_reference" value="{{ $pTx->payment_reference }}" placeholder="TrxID নিশ্চিত করুন" class="bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-[11px] text-white w-36 focus:border-emerald-500 focus:outline-none">
                            <input type="text" name="verification_notes" placeholder="যাচাই নোট (ঐচ্ছিক)" class="bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-[11px] text-white flex-1 min-w-[120px] focus:border-emerald-500 focus:outline-none">
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-semibold cursor-pointer">
                                <i class="fa-solid fa-check mr-1"></i> যাচাই ও অনুমোদন
                            </button>
                        </form>
                        <button type="button" @click="showReject = !showReject" class="px-3 py-1.5 rounded-lg bg-rose-600/20 hover:bg-rose-600 text-rose-300 hover:text-white border border-rose-500/40 text-[11px] font-semibold cursor-pointer">
                            বাতিল
                        </button>
                    </div>

                    <form x-show="showReject" x-transition action="{{ route('super-admin.finance.reject', $pTx->id) }}" method="POST" class="flex items-center gap-2 pt-2 border-t border-slate-800">
                        @csrf
                        <input type="text" name="rejection_reason" required placeholder="বাতিলের কারণ লিখুন (যেমন: TrxID মেলেনি)..." class="flex-1 bg-slate-900 border border-rose-500/40 rounded-lg px-3 py-1.5 text-[11px] text-white focus:outline-none">
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-[11px] font-semibold cursor-pointer">নিশ্চিত বাতিল</button>
                    </form>
                </div>
                @empty
                <div class="p-8 text-center text-xs text-slate-500">
                    <i class="fa-solid fa-circle-check text-2xl text-emerald-500/40 mb-2 block"></i>
                    কোনো অপেক্ষমান পেমেন্ট যাচাই বাকি নেই।
                </div>
                @endforelse
            </div>
        </div>

        <!-- Due Student Subscriptions -->
        <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-clock text-rose-400"></i>
                        <span>বকেয়া ও অকার্যকর সাবস্ক্রিপশন (Due Payments)</span>
                    </h2>
                    <p class="text-[11px] text-slate-400 mt-0.5">যেসব শিক্ষার্থীর সাবস্ক্রিপশন Pending, Expired বা Suspended অবস্থায় বকেয়া রয়েছে।</p>
                </div>
                <span class="text-xs font-bold px-2.5 py-1 rounded-lg bg-rose-500/15 text-rose-300 border border-rose-500/30">
                    {{ $dueSubscriptions->count() }} জন • ৳{{ number_format($kpis['due_subscriptions_amount']) }}
                </span>
            </div>

            <div class="divide-y divide-slate-800/70 max-h-96 overflow-y-auto">
                @forelse($dueSubscriptions as $dueSub)
                <div class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-900/40">
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-white truncate">
                            {{ $dueSub->student?->name ?? 'N/A' }}
                            <span class="text-[10px] font-mono text-slate-400 ml-1">রোল #{{ $dueSub->student?->roll_number }}</span>
                        </div>
                        <div class="text-[11px] text-slate-400 truncate mt-0.5">
                            {{ $dueSub->institution?->name }} • {{ $dueSub->allowed_devices }}টি মোবাইল • স্ট্যাটাস: <span class="text-amber-300 font-semibold">{{ $dueSub->status }}</span>
                        </div>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="text-sm font-bold text-rose-300">৳{{ number_format($dueSub->total_amount) }}</div>
                        <div class="text-[10px] text-slate-500">{{ $dueSub->student?->guardian_phone ?? '' }}</div>
                    </div>
                </div>
                @empty
                <div class="p-8 text-center text-xs text-slate-500">
                    <i class="fa-solid fa-check-double text-2xl text-emerald-500/40 mb-2 block"></i>
                    কোনো বকেয়া সাবস্ক্রিপশন নেই।
                </div>
                @endforelse
            </div>
        </div>
    </div>
    @endif

    <!-- SECTION B: Monthly & Yearly Revenue Reports -->
    @if($tab === 'overview' || $tab === 'reports')
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <!-- Monthly Revenue Report -->
        <div class="xl:col-span-2 bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-chart-column text-emerald-400"></i>
                        <span>মাসিক আয়ের রিপোর্ট ({{ $selectedYear }})</span>
                    </h2>
                    <p class="text-[11px] text-slate-400 mt-0.5">প্রতি মাসে যাচাইকৃত আয়, রিফান্ড ও নিট আয়ের হিসাব</p>
                </div>
                <span class="text-xs font-bold text-emerald-400">মোট নিট: ৳{{ number_format($kpis['selected_year_net']) }}</span>
            </div>

            <div class="p-5 space-y-2.5">
                @foreach($monthlyReport as $mData)
                @php
                    $barPct = $maxMonthlyNet > 0 ? min(100, (int) round(($mData['net'] / $maxMonthlyNet) * 100)) : 0;
                @endphp
                <div class="grid grid-cols-12 items-center gap-3 text-xs">
                    <div class="col-span-3 sm:col-span-2 font-semibold text-slate-300">{{ $mData['label'] }}</div>
                    <div class="col-span-5 sm:col-span-6">
                        <div class="h-2.5 bg-slate-900 rounded-full overflow-hidden border border-slate-800">
                            <div class="h-full bg-gradient-to-r from-emerald-600 to-teal-400 rounded-full" style="width: {{ $barPct }}%"></div>
                        </div>
                    </div>
                    <div class="col-span-4 text-right font-mono">
                        <span class="font-bold {{ $mData['net'] > 0 ? 'text-emerald-300' : 'text-slate-500' }}">৳{{ number_format($mData['net']) }}</span>
                        @if($mData['refunded'] > 0)
                        <span class="text-[10px] text-violet-400 ml-1">(-৳{{ number_format($mData['refunded']) }})</span>
                        @endif
                        <span class="text-[10px] text-slate-500 ml-1">({{ $mData['count'] }})</span>
                    </div>
                </div>
                @endforeach
            </div>
        </div>

        <!-- Yearly Revenue Summary -->
        <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-calendar-check text-sky-400"></i>
                    <span>বার্ষিক আয়ের রিপোর্ট (Yearly)</span>
                </h2>
                <p class="text-[11px] text-slate-400 mt-0.5">বছরভিত্তিক মোট আয়, রিফান্ড ও নিট আয়</p>
            </div>
            <div class="divide-y divide-slate-800/70">
                @foreach($yearlyReport as $yRow)
                <div class="p-4 flex items-center justify-between {{ $yRow['year'] === $selectedYear ? 'bg-emerald-950/20' : '' }}">
                    <div>
                        <a href="{{ route('super-admin.finance', ['tab' => $tab, 'year' => $yRow['year']]) }}" class="text-sm font-bold text-white hover:text-emerald-400">
                            বছর {{ $yRow['year'] }}
                        </a>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            যাচাইকৃত: ৳{{ number_format($yRow['gross']) }} • রিফান্ড: ৳{{ number_format($yRow['refunded']) }}
                        </div>
                        <div class="text-[10px] text-slate-500">মোট লেনদেন: {{ $yRow['count'] }}টি</div>
                    </div>
                    <div class="text-right">
                        <div class="text-base font-bold text-emerald-400">৳{{ number_format($yRow['net']) }}</div>
                        <div class="text-[10px] text-slate-400">নিট আয়</div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    <!-- SECTION C: All Institutions Subscription Accounting -->
    @if($tab === 'overview' || $tab === 'institutions')
    <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-building-columns text-emerald-400"></i>
                    <span>সব প্রতিষ্ঠানের সাবস্ক্রিপশন হিসাব</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">প্রতিষ্ঠান প্যানেল ও শিক্ষক অ্যাপ সম্পূর্ণ ফ্রি (৳০)। নিচে প্রতিটি প্রতিষ্ঠানের স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন, ডিভাইস, আয়, বকেয়া ও রিফান্ড হিসাব দেখানো হয়েছে।</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-900/90 text-slate-400 border-b border-slate-800">
                    <tr>
                        <th class="px-4 py-3 font-semibold">শিক্ষা প্রতিষ্ঠান</th>
                        <th class="px-3 py-3 font-semibold text-center">প্যানেল / স্টুডেন্ট অ্যাপ</th>
                        <th class="px-3 py-3 font-semibold text-center">সক্রিয় / বকেয়া সাব</th>
                        <th class="px-3 py-3 font-semibold text-center">মোট ডিভাইস</th>
                        <th class="px-3 py-3 font-semibold text-right">যাচাইকৃত আয়</th>
                        <th class="px-3 py-3 font-semibold text-right">বকেয়া (Pending)</th>
                        <th class="px-3 py-3 font-semibold text-right">রিফান্ড</th>
                        <th class="px-4 py-3 font-semibold text-right">নিট আয়</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @foreach($institutionAccounts as $instAcc)
                    @php
                        $instGross = (int) ($instAcc->verified_gross_sum ?? 0);
                        $instRefund = (int) ($instAcc->refunded_sum ?? 0);
                        $instPending = (int) ($instAcc->pending_sum ?? 0);
                        $instNet = max($instGross - $instRefund, 0);
                    @endphp
                    <tr class="hover:bg-slate-900/40">
                        <td class="px-4 py-3.5">
                            <div class="font-bold text-white">{{ $instAcc->name }}</div>
                            <div class="text-[11px] text-slate-400 font-mono">{{ $instAcc->code }} • শিক্ষার্থী: {{ $instAcc->students_count }} জন</div>
                        </td>
                        <td class="px-3 py-3.5 text-center">
                            <span class="px-2 py-0.5 rounded bg-slate-800 text-emerald-300 text-[10px] font-semibold">প্যানেল ফ্রি</span>
                            <div class="mt-1">
                                @if($instAcc->student_app_enabled)
                                    <span class="text-[10px] text-emerald-400 font-semibold">অ্যাপ চালু (৳{{ $instAcc->student_app_price_per_device }}/মোবাইল)</span>
                                @else
                                    <span class="text-[10px] text-slate-500">অ্যাপ বন্ধ</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-3 py-3.5 text-center">
                            <span class="font-bold text-emerald-300">{{ $instAcc->active_subs_count }}</span>
                            <span class="text-slate-500 mx-1">/</span>
                            <span class="font-bold {{ $instAcc->due_subs_count > 0 ? 'text-amber-300' : 'text-slate-500' }}">{{ $instAcc->due_subs_count }}</span>
                        </td>
                        <td class="px-3 py-3.5 text-center font-mono text-white">{{ (int) ($instAcc->active_devices_sum ?? 0) }}টি</td>
                        <td class="px-3 py-3.5 text-right font-mono text-slate-200">৳{{ number_format($instGross) }}</td>
                        <td class="px-3 py-3.5 text-right font-mono {{ $instPending > 0 ? 'text-amber-300 font-bold' : 'text-slate-500' }}">৳{{ number_format($instPending) }}</td>
                        <td class="px-3 py-3.5 text-right font-mono {{ $instRefund > 0 ? 'text-violet-300' : 'text-slate-500' }}">৳{{ number_format($instRefund) }}</td>
                        <td class="px-4 py-3.5 text-right font-mono font-bold text-emerald-400">৳{{ number_format($instNet) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <!-- SECTION D: Student Subscription Accounting -->
    @if($tab === 'students')
    <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-user-graduate text-indigo-400"></i>
                    <span>শিক্ষার্থী সাবস্ক্রিপশন হিসাব</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">প্রতি শিক্ষার্থীর মোবাইল সংখ্যা (১ মোবাইল = ৳১০০, ২ মোবাইল = ৳২০০), পেমেন্ট স্ট্যাটাস ও রেফারেন্স</p>
            </div>
            <span class="text-xs text-slate-400">মোট {{ $studentAccounts->count() }} জন</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-900/90 text-slate-400 border-b border-slate-800">
                    <tr>
                        <th class="px-4 py-3 font-semibold">শিক্ষার্থী</th>
                        <th class="px-3 py-3 font-semibold">প্রতিষ্ঠান</th>
                        <th class="px-3 py-3 font-semibold text-center">ডিভাইস</th>
                        <th class="px-3 py-3 font-semibold text-right">ফি (৳)</th>
                        <th class="px-3 py-3 font-semibold">মাধ্যম ও TrxID</th>
                        <th class="px-3 py-3 font-semibold text-center">স্ট্যাটাস</th>
                        <th class="px-4 py-3 font-semibold text-right">অনুমোদন তারিখ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @forelse($studentAccounts as $sAcc)
                    <tr class="hover:bg-slate-900/40">
                        <td class="px-4 py-3">
                            <div class="font-bold text-white">{{ $sAcc->student?->name ?? 'N/A' }}</div>
                            <div class="text-[11px] text-slate-400 font-mono">রোল #{{ $sAcc->student?->roll_number }} • {{ $sAcc->student?->admission_number }}</div>
                        </td>
                        <td class="px-3 py-3 text-slate-300">{{ $sAcc->institution?->name }} ({{ $sAcc->institution?->code }})</td>
                        <td class="px-3 py-3 text-center font-mono text-white">{{ $sAcc->allowed_devices }}টি × ৳{{ $sAcc->price_per_device }}</td>
                        <td class="px-3 py-3 text-right font-mono font-bold text-emerald-300">৳{{ number_format($sAcc->total_amount) }}</td>
                        <td class="px-3 py-3 font-mono text-[11px] text-slate-300">{{ $sAcc->payment_method ?? 'N/A' }} @if($sAcc->payment_reference) • {{ $sAcc->payment_reference }} @endif</td>
                        <td class="px-3 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $sAcc->status === 'active' ? 'bg-emerald-500/15 text-emerald-300' : 'bg-amber-500/15 text-amber-300' }}">
                                {{ ucfirst($sAcc->status) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right text-slate-400">{{ $sAcc->approved_at?->format('d M Y') ?? 'অপেক্ষমান' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-slate-500">কোনো শিক্ষার্থী সাবস্ক্রিপশন রেকর্ড পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <!-- SECTION E: Refund Management -->
    @if($tab === 'refunds')
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <!-- Issue Refund Panel -->
        <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800">
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-rotate-left text-violet-400"></i>
                    <span>রিফান্ড ইস্যু করুন (Verified Transactions)</span>
                </h2>
                <p class="text-[11px] text-slate-400 mt-0.5">যাচাইকৃত যেকোনো লেনদেন থেকে সম্পূর্ণ বা আংশিক রিফান্ড করুন এবং প্রয়োজনে সাবস্ক্রিপশন স্থগিত করুন।</p>
            </div>
            <div class="divide-y divide-slate-800/70">
                @forelse($refundableTransactions as $rTx)
                @php
                    $remainingRefundable = $rTx->refundableAmount();
                @endphp
                <div class="p-4 space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-xs font-mono font-bold text-emerald-300">{{ $rTx->invoice_no }}</div>
                            <div class="text-xs font-bold text-white mt-0.5">{{ $rTx->student?->name ?? 'প্রতিষ্ঠান বিলিং' }} • {{ $rTx->institution?->name }}</div>
                            <div class="text-[11px] text-slate-400">পরিশোধিত: ৳{{ number_format($rTx->amount) }} • ইতিমধ্যে রিফান্ড: ৳{{ number_format($rTx->refunded_amount) }}</div>
                        </div>
                        <div class="text-right">
                            <div class="text-xs font-bold text-violet-300">রিফান্ডযোগ্য: ৳{{ number_format($remainingRefundable) }}</div>
                        </div>
                    </div>

                    <form action="{{ route('super-admin.finance.refund', $rTx->id) }}" method="POST" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                        @csrf
                        <input type="number" name="refund_amount" value="{{ $remainingRefundable }}" min="1" max="{{ $remainingRefundable }}" required class="sm:col-span-3 bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-white focus:border-violet-500 focus:outline-none">
                        <input type="text" name="refund_reason" required placeholder="রিফান্ডের কারণ লিখুন *" class="sm:col-span-5 bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-white focus:border-violet-500 focus:outline-none">
                        <input type="text" name="refund_reference" placeholder="Refund TrxID" class="sm:col-span-4 bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-white focus:border-violet-500 focus:outline-none">
                        <div class="sm:col-span-8 flex items-center gap-2 text-[11px] text-slate-300">
                            <input type="checkbox" name="suspend_subscription" value="1" id="suspend-{{ $rTx->id }}" class="rounded border-slate-600 bg-slate-900 text-violet-500">
                            <label for="suspend-{{ $rTx->id }}">সাবস্ক্রিপশন সাথে সাথে স্থগিত (Suspend) করুন</label>
                        </div>
                        <button type="submit" class="sm:col-span-4 px-3 py-1.5 rounded-lg bg-violet-600 hover:bg-violet-500 text-white text-xs font-semibold cursor-pointer">
                            <i class="fa-solid fa-rotate-left mr-1"></i> রিফান্ড নিশ্চিত করুন
                        </button>
                    </form>
                </div>
                @empty
                <div class="p-8 text-center text-xs text-slate-500">রিফান্ড করার মতো কোনো যাচাইকৃত লেনদেন নেই।</div>
                @endforelse
            </div>
        </div>

        <!-- Completed Refund History -->
        <div class="bg-slate-950 border border-violet-500/30 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-clock-rotate-left text-violet-400"></i>
                        <span>সম্পন্ন রিফান্ড ইতিহাস</span>
                    </h2>
                    <p class="text-[11px] text-slate-400 mt-0.5">সকল সম্পূর্ণ ও আংশিক রিফান্ডের রেকর্ড</p>
                </div>
                <span class="text-xs font-bold text-violet-300">৳{{ number_format($kpis['refunded_total']) }}</span>
            </div>
            <div class="divide-y divide-slate-800/70">
                @forelse($refundedTransactions as $doneRef)
                <div class="p-4 hover:bg-slate-900/40">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-mono font-bold text-white">{{ $doneRef->invoice_no }}</span>
                                <span class="text-[10px] px-2 py-0.5 rounded-full border {{ $doneRef->statusBadgeClass() }}">{{ $doneRef->statusLabel() }}</span>
                            </div>
                            <div class="text-xs text-slate-300 mt-1">{{ $doneRef->student?->name ?? 'প্রতিষ্ঠান বিলিং' }} • {{ $doneRef->institution?->name }}</div>
                            <div class="text-[11px] text-violet-300 mt-1">কারণ: {{ $doneRef->refund_reason }}</div>
                            <div class="text-[10px] text-slate-500 font-mono mt-0.5">
                                Ref: {{ $doneRef->refund_reference }} • প্রসেস করেছেন: {{ $doneRef->refundedBy?->name ?? 'Super Admin' }}
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-sm font-bold text-violet-300">-৳{{ number_format($doneRef->refunded_amount) }}</div>
                            <div class="text-[10px] text-slate-500">মূল: ৳{{ number_format($doneRef->amount) }}</div>
                            <div class="text-[10px] text-slate-500">{{ $doneRef->refunded_at?->format('d M Y') }}</div>
                        </div>
                    </div>
                </div>
                @empty
                <div class="p-8 text-center text-xs text-slate-500">এখনো কোনো রিফান্ড ইস্যু করা হয়নি।</div>
                @endforelse
            </div>
        </div>
    </div>
    @endif

    <!-- SECTION F: Complete Transaction History Ledger -->
    @if($tab === 'overview' || $tab === 'ledger')
    <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-receipt text-emerald-400"></i>
                        <span>সব লেনদেনের ইতিহাস (Complete Transaction Ledger)</span>
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">প্রতিটি ইনভয়েস, পেমেন্ট মাধ্যম, TrxID, যাচাই স্ট্যাটাস ও রিফান্ড ইতিহাস</p>
                </div>
                <span class="text-xs text-slate-400">মোট {{ $transactions->total() }}টি লেনদেন</span>
            </div>

            <!-- Ledger Filters -->
            <form method="GET" action="{{ route('super-admin.finance') }}" class="mt-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
                <input type="hidden" name="tab" value="{{ $tab === 'overview' ? 'ledger' : $tab }}">
                <input type="hidden" name="year" value="{{ $selectedYear }}">

                <select name="status" class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-200 focus:border-emerald-500 focus:outline-none">
                    <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>সব স্ট্যাটাস</option>
                    <option value="pending" {{ $statusFilter === 'pending' ? 'selected' : '' }}>বকেয়া / যাচাই বাকি</option>
                    <option value="verified" {{ $statusFilter === 'verified' ? 'selected' : '' }}>যাচাইকৃত</option>
                    <option value="rejected" {{ $statusFilter === 'rejected' ? 'selected' : '' }}>বাতিল</option>
                    <option value="refunded" {{ $statusFilter === 'refunded' ? 'selected' : '' }}>সম্পূর্ণ রিফান্ড</option>
                    <option value="partially_refunded" {{ $statusFilter === 'partially_refunded' ? 'selected' : '' }}>আংশিক রিফান্ড</option>
                </select>

                <select name="type" class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-200 focus:border-emerald-500 focus:outline-none">
                    <option value="all" {{ $typeFilter === 'all' ? 'selected' : '' }}>সব ধরন</option>
                    <option value="student_subscription" {{ $typeFilter === 'student_subscription' ? 'selected' : '' }}>শিক্ষার্থী সাবস্ক্রিপশন</option>
                    <option value="institution_billing" {{ $typeFilter === 'institution_billing' ? 'selected' : '' }}>প্রতিষ্ঠান বিলিং</option>
                </select>

                <select name="method" class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-200 focus:border-emerald-500 focus:outline-none">
                    <option value="all" {{ $methodFilter === 'all' ? 'selected' : '' }}>সব মাধ্যম</option>
                    @foreach(\App\Models\PlatformTransaction::PAYMENT_METHODS as $mOpt)
                    <option value="{{ $mOpt }}" {{ $methodFilter === $mOpt ? 'selected' : '' }}>{{ $mOpt }}</option>
                    @endforeach
                </select>

                <select name="institution_id" class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-200 focus:border-emerald-500 focus:outline-none">
                    <option value="">সব প্রতিষ্ঠান</option>
                    @foreach($institutionsList as $iOpt)
                    <option value="{{ $iOpt->id }}" {{ $institutionId === $iOpt->id ? 'selected' : '' }}>{{ $iOpt->name }}</option>
                    @endforeach
                </select>

                <input type="text" name="search" value="{{ $search }}" placeholder="Invoice / TrxID / নাম..." class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none">

                <div class="flex gap-2">
                    <button type="submit" class="flex-1 px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold cursor-pointer">ফিল্টার</button>
                    <a href="{{ route('super-admin.finance', ['tab' => 'ledger']) }}" class="px-3 py-2 rounded-xl bg-slate-800 text-slate-300 text-xs font-semibold">রিসেট</a>
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-900/90 text-slate-400 border-b border-slate-800">
                    <tr>
                        <th class="px-4 py-3 font-semibold">ইনভয়েস ও সময়</th>
                        <th class="px-3 py-3 font-semibold">প্রতিষ্ঠান / শিক্ষার্থী</th>
                        <th class="px-3 py-3 font-semibold">মাধ্যম ও TrxID</th>
                        <th class="px-3 py-3 font-semibold text-right">পরিমাণ / রিফান্ড</th>
                        <th class="px-3 py-3 font-semibold text-center">স্ট্যাটাস</th>
                        <th class="px-4 py-3 font-semibold">যাচাইকারী / মন্তব্য</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @forelse($transactions as $tx)
                    <tr class="hover:bg-slate-900/40">
                        <td class="px-4 py-3.5">
                            <div class="font-mono font-bold text-emerald-300">{{ $tx->invoice_no }}</div>
                            <div class="text-[10px] text-slate-500">{{ $tx->created_at?->format('d M Y, h:i A') }}</div>
                        </td>
                        <td class="px-3 py-3.5">
                            <div class="font-bold text-white">{{ $tx->student?->name ?? 'প্রতিষ্ঠান বিলিং' }}</div>
                            <div class="text-[11px] text-slate-400">{{ $tx->institution?->name }} ({{ $tx->institution?->code }}) • {{ $tx->devices_count }} ডিভাইস</div>
                        </td>
                        <td class="px-3 py-3.5">
                            <div class="text-slate-200 font-semibold">{{ $tx->payment_method }}</div>
                            <div class="text-[10px] font-mono text-slate-400">{{ $tx->payment_reference ?? 'No TrxID' }}</div>
                        </td>
                        <td class="px-3 py-3.5 text-right font-mono">
                            <div class="font-bold text-white">৳{{ number_format($tx->amount) }}</div>
                            @if($tx->refunded_amount > 0)
                            <div class="text-[10px] text-violet-300">রিফান্ড: -৳{{ number_format($tx->refunded_amount) }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-3.5 text-center">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {{ $tx->statusBadgeClass() }}">
                                {{ $tx->statusLabel() }}
                            </span>
                        </td>
                        <td class="px-4 py-3.5 text-[11px] text-slate-400">
                            @if($tx->verifiedBy)
                            <div class="text-slate-200">{{ $tx->verifiedBy->name }}</div>
                            @endif
                            @if($tx->rejection_reason)
                            <div class="text-rose-300">বাতিল: {{ $tx->rejection_reason }}</div>
                            @elseif($tx->refund_reason)
                            <div class="text-violet-300">রিফান্ড: {{ $tx->refund_reason }}</div>
                            @elseif($tx->verification_notes)
                            <div>{{ $tx->verification_notes }}</div>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-slate-500">কোনো লেনদেন পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($transactions->hasPages())
        <div class="px-5 py-4 border-t border-slate-800">
            {{ $transactions->links() }}
        </div>
        @endif
    </div>
    @endif
</div>
@endsection
