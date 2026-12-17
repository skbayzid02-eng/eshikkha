@extends('layouts.institution')

@section('page_title', 'ইনভেন্টরি ও স্টোর ব্যবস্থাপনা (Inventory & Store)')

@section('content')
@php
    $categoryBadgeMap = [
        'furniture' => 'bg-amber-50 text-amber-700 border-amber-200',
        'computer_equipment' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        'lab_science' => 'bg-cyan-50 text-cyan-700 border-cyan-200',
        'stationery' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'sports' => 'bg-purple-50 text-purple-700 border-purple-200',
        'other' => 'bg-slate-100 text-slate-700 border-slate-200',
    ];

    $itemsJson = $allItems->map(fn ($i) => [
        'id' => $i->id,
        'name' => $i->name,
        'unit_price' => (float) $i->unit_price,
        'stock_quantity' => (int) $i->stock_quantity,
    ])->values();
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    itemModal: false,
    movementModal: false,

    itemsData: @js($itemsJson),
    movType: 'purchase',
    movItemId: '',
    movQty: 1,
    movPrice: 0,

    openMovementModal(type = 'purchase', itemId = '') {
        this.movType = type;
        this.movItemId = itemId ? String(itemId) : '';
        this.movQty = 1;
        this.onMovItemChange();
        this.movementModal = true;
    },

    onMovItemChange() {
        const it = this.itemsData.find(i => String(i.id) === String(this.movItemId));
        this.movPrice = it ? it.unit_price : 0;
    },

    get movTotal() {
        return (Number(this.movQty) || 0) * (Number(this.movPrice) || 0);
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

    <!-- ============================================================== -->
    <!-- TOP HEADER & QUICK ACTIONS                                     -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-slate-800 to-indigo-700 text-white flex items-center justify-center text-xl shadow-md shadow-indigo-500/20 shrink-0">
                <i class="fa-solid fa-boxes-stacked"></i>
            </div>
            <div>
                <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">ইনভেন্টরি ও স্টোর ব্যবস্থাপনা (Inventory &amp; Store)</h2>
                <p class="text-xs text-slate-500 mt-0.5">স্কুলের আসবাবপত্র, কম্পিউটার ও অন্যান্য সরঞ্জাম, মালামাল ক্রয় ও বিক্রয়, স্টকের পরিমাণ এবং নষ্ট বা হারিয়ে যাওয়া মালামালের হিসাব</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="itemModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-box-open text-xs"></i>
                <span>+ নতুন মালামাল</span>
            </button>

            <button type="button" @click="openMovementModal('purchase')"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-cart-plus text-xs"></i>
                <span>+ ক্রয় / বিক্রয়</span>
            </button>

            <button type="button" @click="openMovementModal('damaged')"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-triangle-exclamation text-xs"></i>
                <span>নষ্ট / হারানো এন্ট্রি</span>
            </button>

            <a href="{{ route('institution.inventory.print', ['mode' => 'stock']) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>স্টক প্রিন্ট</span>
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- KPI SUMMARY CARDS                                              -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>মোট স্টক ও মূল্য</span>
                <i class="fa-solid fa-cubes text-indigo-600"></i>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-1.5">{{ $stats['total_stock_qty'] }} <span class="text-xs font-semibold text-slate-400">একক</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মূল্য: <strong class="text-emerald-700">৳{{ number_format($stats['total_stock_value'], 0) }}</strong> &bull; লো-স্টক: <strong class="text-amber-600">{{ $stats['low_stock_count'] }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>আসবাবপত্র ও কম্পিউটার</span>
                <i class="fa-solid fa-desktop text-sky-600"></i>
            </div>
            <div class="text-2xl font-black text-sky-700 mt-1.5">{{ $stats['furniture_qty'] }} <span class="text-sm font-bold text-indigo-600">/ {{ $stats['computer_qty'] }}</span></div>
            <div class="text-[11px] text-slate-500 mt-1">আসবাবপত্র: <strong>{{ $stats['furniture_qty'] }}</strong> &bull; কম্পিউটার/সরঞ্জাম: <strong>{{ $stats['computer_qty'] }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>মোট ক্রয় ও বিক্রয়</span>
                <i class="fa-solid fa-scale-balanced text-emerald-600"></i>
            </div>
            <div class="text-xl font-black text-emerald-700 mt-1.5">৳{{ number_format($stats['total_purchase_amount'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">বিক্রয় আয়: <strong class="text-teal-700">৳{{ number_format($stats['total_sale_amount'], 0) }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>নষ্ট ও হারানো মালামাল</span>
                <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
            </div>
            <div class="text-2xl font-black text-rose-600 mt-1.5">{{ $stats['damaged_qty'] + $stats['lost_qty'] }} <span class="text-xs font-semibold text-slate-400">একক</span></div>
            <div class="text-[11px] text-slate-500 mt-1">নষ্ট: <strong>{{ $stats['damaged_qty'] }}</strong> &bull; হারানো: <strong>{{ $stats['lost_qty'] }}</strong> (৳{{ number_format($stats['damaged_lost_value'], 0) }})</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- NAVIGATION TABS & SEARCH                                       -->
    <!-- ============================================================== -->
    <div class="bg-white rounded-2xl border border-slate-200 p-2 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="activeTab = 'stock'"
                    :class="activeTab === 'stock' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-boxes-stacked"></i>
                <span>স্টকের পরিমাণ ({{ $items->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'equipment'"
                    :class="activeTab === 'equipment' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-chair"></i>
                <span>আসবাবপত্র ও কম্পিউটার ({{ $equipmentItems->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'transactions'"
                    :class="activeTab === 'transactions' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-cart-shopping"></i>
                <span>ক্রয় ও বিক্রয় ({{ $tradeMovements->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'damaged_lost'"
                    :class="activeTab === 'damaged_lost' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-heart-crack"></i>
                <span>নষ্ট ও হারানো হিসাব ({{ $damagedLostMovements->count() }})</span>
            </button>
        </div>

        <div class="relative w-full lg:w-64">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
            <input type="text" x-model="searchQuery" placeholder="মালামাল, কোড বা রুম খুঁজুন..."
                   class="w-full pl-8 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:border-emerald-500 focus:ring-emerald-500">
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: FULL STOCK LIST (স্টকের পরিমাণ)                          -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'stock'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">সকল মালামাল ও বর্তমান স্টকের পরিমাণ</h3>
                <p class="text-xs text-slate-500">ক্যাটাগরি অনুযায়ী স্টক, একক মূল্য, নষ্ট/হারানো এবং লো-স্টক সতর্কতা</p>
            </div>
            <form method="GET" action="{{ route('institution.inventory') }}" class="text-xs">
                <input type="hidden" name="tab" value="stock">
                <select name="category" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2">
                    <option value="">সকল ক্যাটাগরি</option>
                    @foreach(\App\Models\InventoryItem::CATEGORIES as $cKey => $cLabel)
                        <option value="{{ $cKey }}" @selected($filterCategory === $cKey)>{{ $cLabel }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">কোড ও মালামালের নাম</th>
                        <th class="px-4 py-3 font-bold">ক্যাটাগরি ও অবস্থান</th>
                        <th class="px-4 py-3 font-bold text-center">বর্তমান স্টক</th>
                        <th class="px-4 py-3 font-bold text-center">নষ্ট / হারানো</th>
                        <th class="px-4 py-3 font-bold text-right">স্টক মূল্য</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($items as $item)
                    <tr x-show="matchesSearch(@js($item->item_code.' '.$item->name.' '.$item->location.' '.$item->brand_model))" class="hover:bg-slate-50/80">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $item->name }}</div>
                            <div class="text-[11px] font-mono text-slate-500">{{ $item->item_code }} @if($item->brand_model) &bull; {{ $item->brand_model }} @endif</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $categoryBadgeMap[$item->category] ?? '' }}">{{ $item->categoryLabel() }}</span>
                            @if($item->location)
                                <div class="text-[11px] text-slate-500 mt-0.5"><i class="fa-solid fa-location-dot mr-1"></i>{{ $item->location }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $item->isLowStock() ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                {{ $item->stock_quantity }} {{ $item->unit }}
                            </span>
                            @if($item->isLowStock())
                                <div class="text-[10px] text-amber-600 font-bold mt-0.5">লো-স্টক সতর্কতা</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="text-rose-600 font-bold">{{ $item->damaged_quantity }}</span> / <span class="text-slate-600 font-bold">{{ $item->lost_quantity }}</span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="font-bold text-slate-900">৳{{ number_format($item->stockValue(), 0) }}</div>
                            <div class="text-[10px] text-slate-500">৳{{ number_format((float)$item->unit_price, 0) }} / {{ $item->unit }}</div>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1">
                                <button type="button" @click="openMovementModal('purchase', {{ $item->id }})" class="px-2 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-bold" title="ক্রয়">+ক্রয়</button>
                                <button type="button" @click="openMovementModal('sale', {{ $item->id }})" class="px-2 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 font-bold" title="বিক্রয়">বিক্রয়</button>
                                <button type="button" @click="openMovementModal('damaged', {{ $item->id }})" class="px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold" title="নষ্ট বা হারানো">নষ্ট</button>
                                <form method="POST" action="{{ route('institution.inventory.items.destroy', $item) }}" onsubmit="return confirm('এই মালামালটি মুছে ফেলবেন?')" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2 py-1 rounded-lg text-slate-400 hover:text-rose-600"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">স্টোরে কোনো মালামাল যুক্ত করা হয়নি। উপরের <strong>+ নতুন মালামাল</strong> বাটনে ক্লিক করুন।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: FURNITURE & COMPUTERS (আসবাবপত্র ও কম্পিউটার সরঞ্জাম)   -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'equipment'" x-cloak class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @forelse($equipmentItems as $eq)
        <div x-show="matchesSearch(@js($eq->name.' '.$eq->brand_model.' '.$eq->location))" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between gap-3">
            <div>
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $categoryBadgeMap[$eq->category] ?? '' }}">{{ $eq->categoryLabel() }}</span>
                        <h4 class="text-base font-black text-slate-900 mt-1">{{ $eq->name }}</h4>
                        @if($eq->brand_model)
                            <div class="text-xs text-slate-500">ব্র্যান্ড / মডেল: {{ $eq->brand_model }}</div>
                        @endif
                    </div>
                    <span class="font-mono text-[11px] font-bold text-slate-500">{{ $eq->item_code }}</span>
                </div>
                <div class="mt-3 grid grid-cols-3 gap-2 text-center text-xs">
                    <div class="bg-emerald-50 rounded-xl p-2">
                        <div class="text-[10px] text-emerald-700">ভালো স্টক</div>
                        <strong class="text-emerald-900">{{ $eq->stock_quantity }}</strong>
                    </div>
                    <div class="bg-amber-50 rounded-xl p-2">
                        <div class="text-[10px] text-amber-700">নষ্ট</div>
                        <strong class="text-amber-900">{{ $eq->damaged_quantity }}</strong>
                    </div>
                    <div class="bg-rose-50 rounded-xl p-2">
                        <div class="text-[10px] text-rose-700">হারানো</div>
                        <strong class="text-rose-900">{{ $eq->lost_quantity }}</strong>
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-between pt-3 border-t border-slate-100 text-xs text-slate-600">
                <span><i class="fa-solid fa-location-dot mr-1 text-slate-400"></i>{{ $eq->location ?? 'মূল স্টোর' }}</span>
                <strong class="text-slate-900">৳{{ number_format($eq->stockValue(), 0) }}</strong>
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-400 text-xs">
            কোনো স্কুলের আসবাবপত্র বা কম্পিউটার সরঞ্জাম এখনো যুক্ত করা হয়নি।
        </div>
        @endforelse
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: PURCHASE & SALE (মালামাল ক্রয় ও বিক্রয়)                 -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'transactions'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">মালামাল ক্রয় ও বিক্রয় রেজিস্টার</h3>
                <p class="text-xs text-slate-500">ক্রয় ও বিক্রয় লেনদেন স্বয়ংক্রিয়ভাবে প্রতিষ্ঠানের অ্যাকাউন্টস লেজারে যুক্ত হয়</p>
            </div>
            <a href="{{ route('institution.inventory.print', ['mode' => 'transactions']) }}" target="_blank" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200">
                <i class="fa-solid fa-print mr-1"></i>ক্রয়-বিক্রয় প্রিন্ট
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">তারিখ ও রেফ</th>
                        <th class="px-4 py-3 font-bold">ধরন</th>
                        <th class="px-4 py-3 font-bold">মালামাল</th>
                        <th class="px-4 py-3 font-bold">পরিমাণ ও দর</th>
                        <th class="px-4 py-3 font-bold">সরবরাহকারী / ক্রেতা</th>
                        <th class="px-4 py-3 font-bold text-right">মোট টাকা</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($tradeMovements as $m)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900">{{ $m->movement_date?->format('d M Y') }}</div>
                            <div class="text-[11px] font-mono text-slate-500">{{ $m->reference_no }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $m->movement_type === 'purchase' ? 'bg-indigo-50 text-indigo-700 border border-indigo-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                {{ $m->movementTypeLabel() }}
                            </span>
                        </td>
                        <td class="px-4 py-3 font-bold text-slate-900">{{ $m->item?->name ?? '-' }}</td>
                        <td class="px-4 py-3">{{ $m->quantity }} {{ $m->item?->unit }} &times; ৳{{ number_format((float)$m->unit_price, 0) }}</td>
                        <td class="px-4 py-3">{{ $m->party_name ?? '-' }} @if($m->payment_method) ({{ $m->payment_method }}) @endif</td>
                        <td class="px-4 py-3 text-right font-black text-slate-900">৳{{ number_format((float)$m->total_amount, 0) }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">কোনো ক্রয় বা বিক্রয়ের রেকর্ড নেই।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: DAMAGED & LOST GOODS (নষ্ট বা হারিয়ে যাওয়া মালামাল)     -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'damaged_lost'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">নষ্ট ও হারিয়ে যাওয়া মালামালের হিসাব</h3>
                <p class="text-xs text-slate-500">নষ্ট বা হারানো এন্ট্রি দিলে মূল স্টক থেকে পরিমাণ স্বয়ংক্রিয়ভাবে সমন্বয় হয়</p>
            </div>
            <a href="{{ route('institution.inventory.print', ['mode' => 'damaged_lost']) }}" target="_blank" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200">
                <i class="fa-solid fa-print mr-1"></i>প্রতিবেদন প্রিন্ট
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">তারিখ ও রেফ</th>
                        <th class="px-4 py-3 font-bold">ধরন</th>
                        <th class="px-4 py-3 font-bold">মালামাল</th>
                        <th class="px-4 py-3 font-bold">পরিমাণ</th>
                        <th class="px-4 py-3 font-bold">আনুমানিক ক্ষতির মূল্য</th>
                        <th class="px-4 py-3 font-bold">কারণ / বিবরণ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($damagedLostMovements as $dm)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900">{{ $dm->movement_date?->format('d M Y') }}</div>
                            <div class="text-[11px] font-mono text-slate-500">{{ $dm->reference_no }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $dm->movement_type === 'damaged' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                                {{ $dm->movementTypeLabel() }}
                            </span>
                        </td>
                        <td class="px-4 py-3 font-bold text-slate-900">{{ $dm->item?->name ?? '-' }}</td>
                        <td class="px-4 py-3 font-bold text-rose-700">{{ $dm->quantity }} {{ $dm->item?->unit }}</td>
                        <td class="px-4 py-3 font-black text-rose-700">৳{{ number_format((float)$dm->total_amount, 0) }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $dm->remarks ?? '-' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">নষ্ট বা হারিয়ে যাওয়া মালামালের কোনো রেকর্ড নেই।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODALS                                                         -->
    <!-- ============================================================== -->

    <!-- Modal 1: New Inventory Item -->
    <div x-show="itemModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="itemModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <h3 class="text-lg font-black text-slate-900 mb-4">নতুন মালামাল / সম্পদ যুক্ত করুন</h3>
            <form method="POST" action="{{ route('institution.inventory.items.store') }}" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মালামালের নাম *</label>
                        <input type="text" name="name" required placeholder="যেমন: ছাত্রদের বেঞ্চ / ডেস্কটপ পিসি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ক্যাটাগরি *</label>
                        <select name="category" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\InventoryItem::CATEGORIES as $cKey => $cLabel)
                                <option value="{{ $cKey }}">{{ $cLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">একক *</label>
                        <input type="text" name="unit" required value="পিস" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">অবস্থান / রুম</label>
                        <input type="text" name="location" placeholder="কম্পিউটার ল্যাব" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ব্র্যান্ড / মডেল</label>
                        <input type="text" name="brand_model" placeholder="Dell / HP" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">একক মূল্য (৳) *</label>
                        <input type="number" name="unit_price" required min="0" value="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">প্রাথমিক স্টক *</label>
                        <input type="number" name="stock_quantity" required min="0" value="10" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">লো-স্টক সীমা</label>
                        <input type="number" name="min_stock_level" min="0" value="5" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="itemModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">সংরক্ষণ</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Record Stock Movement (Purchase / Sale / Damaged / Lost) -->
    <div x-show="movementModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="movementModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-4">স্টক লেনদেন (ক্রয় / বিক্রয় / নষ্ট / হারানো)</h3>
            <form method="POST" action="{{ route('institution.inventory.movements.store') }}" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">লেনদেনের ধরন *</label>
                        <select name="movement_type" x-model="movType" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                            <option value="purchase">মালামাল ক্রয় (Purchase)</option>
                            <option value="sale">মালামাল বিক্রয় (Sale)</option>
                            <option value="damaged">নষ্ট মালামাল (Damaged)</option>
                            <option value="lost">হারিয়ে যাওয়া মালামাল (Lost)</option>
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">তারিখ *</label>
                        <input type="date" name="movement_date" required value="{{ now()->toDateString() }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">মালামাল নির্বাচন করুন *</label>
                    <select name="inventory_item_id" x-model="movItemId" @change="onMovItemChange()" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">মালামাল নির্বাচন করুন</option>
                        @foreach($allItems as $it)
                            <option value="{{ $it->id }}">{{ $it->name }} ({{ $it->item_code }} &bull; স্টক: {{ $it->stock_quantity }} {{ $it->unit }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পরিমাণ *</label>
                        <input type="number" name="quantity" x-model="movQty" required min="1" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">একক দর (৳)</label>
                        <input type="number" name="unit_price" x-model="movPrice" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মোট মূল্য</label>
                        <div class="rounded-xl border border-indigo-200 bg-indigo-50 text-indigo-800 font-black px-3 py-2 text-center" x-text="'৳' + movTotal"></div>
                    </div>
                </div>
                <div x-show="movType === 'purchase' || movType === 'sale'" class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1" x-text="movType === 'purchase' ? 'সরবরাহকারীর নাম' : 'ক্রেতার নাম'"></label>
                        <input type="text" name="party_name" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পেমেন্ট মাধ্যম</label>
                        <select name="payment_method" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="Cash">Cash</option>
                            <option value="Bank">Bank</option>
                            <option value="bKash">bKash</option>
                            <option value="Nagad">Nagad</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">কারণ / মন্তব্য</label>
                    <input type="text" name="remarks" placeholder="বিবরণ লিখুন..." class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <label x-show="movType === 'purchase' || movType === 'sale'" class="inline-flex items-center gap-2 font-semibold text-slate-700">
                    <input type="checkbox" name="post_to_ledger" value="1" checked class="rounded text-emerald-600">
                    <span>স্বয়ংক্রিয়ভাবে প্রতিষ্ঠানের অ্যাকাউন্টস লেজারে পোস্ট করুন</span>
                </label>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="movementModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
