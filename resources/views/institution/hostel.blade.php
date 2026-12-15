@extends('layouts.institution')

@section('page_title', 'আবাসিক ব্যবস্থাপনা (Hostel Management)')

@section('content')
@php
    $buildingTypeLabels = [
        'boys' => 'বালক ছাত্রাবাস (Boys)',
        'girls' => 'বালিকা নিবাস (Girls)',
        'madrasah_boarding' => 'মাদ্রাসা আবাসিক / বোর্ডিং',
        'mixed' => 'সমন্বিত আবাসিক ভবন',
    ];

    $roomTypeLabels = [
        'dormitory' => 'ডরমিটরি',
        'shared' => 'শেয়ার্ড রুম',
        'single' => 'সিঙ্গেল রুম',
        'ac' => 'এসি রুম',
        'hifz_hall' => 'হিফজ / আবাসিক হল',
    ];

    $mealPlanLabels = [
        'full_board' => 'পূর্ণ খাবার (৩ বেলা)',
        'two_meals' => 'দুই বেলা (দুপুর ও রাত)',
        'seat_only' => 'শুধুমাত্র সিট (খাবার ছাড়া)',
    ];

    $passTypeLabels = [
        'home_leave' => 'বাড়িতে ছুটি',
        'medical' => 'চিকিৎসা / ডাক্তার',
        'day_out' => 'ডে-আউট (বাইরে যাওয়া)',
        'emergency' => 'জরুরি প্রয়োজন',
    ];

    $roomsJsonPayload = $rooms->map(fn ($r) => [
        'id' => $r->id,
        'building_name' => $r->building?->name ?? '',
        'room_number' => $r->room_number,
        'bed_capacity' => $r->bed_capacity,
        'occupied' => $r->activeAllocations->count(),
        'monthly_seat_fee' => (float) $r->monthly_seat_fee,
        'monthly_meal_fee' => (float) $r->monthly_meal_fee,
        'status' => $r->status,
    ])->values();
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    buildingModal: false,
    roomModal: false,
    allocateModal: false,
    gatePassModal: false,
    billingModal: false,
    searchQuery: '',

    roomsData: @js($roomsJsonPayload),
    selectedRoomBuildingId: '',
    allocRoomId: '',
    allocBedNumber: 'সিট-১',
    allocMealPlan: 'full_board',
    allocSeatFee: 1500,
    allocMealFee: 3000,

    openRoomModal(buildingId = '') {
        this.selectedRoomBuildingId = buildingId ? String(buildingId) : '';
        this.roomModal = true;
    },

    openAllocateModal(roomId = '') {
        this.allocRoomId = roomId ? String(roomId) : '';
        if (this.allocRoomId) {
            this.onAllocRoomChange();
        }
        this.allocateModal = true;
    },

    onAllocRoomChange() {
        const room = this.roomsData.find(r => String(r.id) === String(this.allocRoomId));
        if (room) {
            this.allocSeatFee = room.monthly_seat_fee;
            this.allocMealFee = this.allocMealPlan === 'seat_only' ? 0 : room.monthly_meal_fee;
            this.allocBedNumber = 'সিট-' + (room.occupied + 1);
        }
    },

    onMealPlanChange() {
        if (this.allocMealPlan === 'seat_only') {
            this.allocMealFee = 0;
        } else {
            const room = this.roomsData.find(r => String(r.id) === String(this.allocRoomId));
            if (room) {
                this.allocMealFee = room.monthly_meal_fee;
            }
        }
    },

    matchesSearch(text) {
        const q = this.searchQuery.trim().toLowerCase();
        if (!q) return true;
        return String(text || '').toLowerCase().includes(q);
    }
}">

    <!-- ============================================================== -->
    <!-- TOP HEADER & QUICK ACTIONS                                     -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white flex items-center justify-center text-xl shadow-md shadow-emerald-500/20 shrink-0">
                <i class="fa-solid fa-bed"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">আবাসিক ব্যবস্থাপনা (Hostel &amp; Residential)</h2>
                    @if(isset($activeYear) && $activeYear)
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold font-mono bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {{ $activeYear->name }} শিক্ষাবর্ষ
                    </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">আবাসিক ভবন ও হল, রুম-সিট বরাদ্দ, গেট পাস ও ছুটি, দৈনিক খাবার (মিল), রাত্রিকালীন রোল-কল এবং মাসিক আবাসিক বিল ব্যবস্থাপনা</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="buildingModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-building text-xs"></i>
                <span>+ নতুন ভবন/হল</span>
            </button>

            <button type="button" @click="openRoomModal()"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-teal-600 hover:bg-teal-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-door-open text-xs"></i>
                <span>+ নতুন রুম</span>
            </button>

            <button type="button" @click="openAllocateModal()"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-user-plus text-xs"></i>
                <span>+ সিট বরাদ্দ</span>
            </button>

            <button type="button" @click="gatePassModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-person-walking-arrow-right text-xs"></i>
                <span>গেট পাস</span>
            </button>

            <button type="button" @click="billingModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-invoice-dollar text-xs"></i>
                <span>মাসিক বিল</span>
            </button>

            <a href="{{ route('institution.hostel.print', ['mode' => 'roster', 'building_id' => $buildingFilter]) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-slate-800 hover:bg-slate-900 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>রোস্টার প্রিন্ট</span>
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
                <span class="text-xs font-semibold text-slate-500">আবাসিক ভবন ও রুম</span>
                <span class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs"><i class="fa-solid fa-building"></i></span>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-2">{{ $stats['buildings_count'] }} <span class="text-xs font-semibold text-slate-400">ভবন</span></div>
            <div class="text-[11px] text-slate-500 mt-0.5">মোট {{ $stats['rooms_count'] }} টি কক্ষ</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-emerald-700">সিট ও খালি অবস্থা</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs"><i class="fa-solid fa-bed"></i></span>
            </div>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-2xl font-black text-emerald-700">{{ $stats['occupied_beds'] }}/{{ $stats['total_beds'] }}</span>
                <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">{{ $stats['occupancy_rate'] }}%</span>
            </div>
            <div class="text-[11px] text-slate-500 mt-0.5">খালি সিট: <strong class="text-emerald-700">{{ $stats['vacant_beds'] }}টি</strong></div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-amber-800">আবাসিক শিক্ষার্থী</span>
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xs"><i class="fa-solid fa-users"></i></span>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-2">{{ $stats['active_residents'] }}</div>
            <div class="text-[11px] text-amber-700 font-semibold mt-0.5">বর্তমানে ছুটিতে/বাইরে: {{ $stats['currently_out'] }} জন</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-teal-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-teal-800">আজকের মিল ({{ $mealDate }})</span>
                <span class="w-8 h-8 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center text-xs"><i class="fa-solid fa-utensils"></i></span>
            </div>
            <div class="text-sm font-black text-slate-900 mt-2.5 flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800">স:{{ $stats['today_breakfast'] }}</span>
                <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800">দু:{{ $stats['today_lunch'] }}</span>
                <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-800">রা:{{ $stats['today_dinner'] }}</span>
            </div>
            <div class="text-[11px] text-slate-500 mt-1">রাত্রিকালীন উপস্থিত: {{ $stats['today_night_present'] }} জন</div>
        </div>

        <div class="bg-gradient-to-br from-purple-50 to-indigo-50 p-4 rounded-2xl border border-purple-200 shadow-xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-purple-800">মাসিক সম্ভাব্য আয়</span>
                <span class="w-8 h-8 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center text-xs"><i class="fa-solid fa-bangladeshi-taka-sign"></i></span>
            </div>
            <div class="text-xl font-black text-purple-900 mt-2">৳ {{ number_format($stats['monthly_revenue'], 0) }}</div>
            <div class="text-[11px] text-purple-700 mt-0.5">সিট ভাড়া ও খাবার বিল</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- NAVIGATION TABS + BUILDING FILTER                              -->
    <!-- ============================================================== -->
    <div class="bg-white p-2 rounded-2xl border border-slate-200 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-2">
        <div class="flex flex-wrap gap-1.5">
            <button type="button" @click="activeTab = 'overview'"
                    :class="activeTab === 'overview' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 transition">
                <i class="fa-solid fa-building-user"></i>
                <span>ভবন ও হল ({{ $buildings->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'rooms'"
                    :class="activeTab === 'rooms' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 transition">
                <i class="fa-solid fa-door-open"></i>
                <span>রুম ও সিট ম্যাপ ({{ $rooms->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'residents'"
                    :class="activeTab === 'residents' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 transition">
                <i class="fa-solid fa-user-graduate"></i>
                <span>আবাসিক শিক্ষার্থী ({{ $activeAllocations->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'gate-passes'"
                    :class="activeTab === 'gate-passes' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 transition">
                <i class="fa-solid fa-id-badge"></i>
                <span>গেট পাস ও ছুটি ({{ $stats['currently_out'] }})</span>
            </button>

            <button type="button" @click="activeTab = 'meals'"
                    :class="activeTab === 'meals' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 transition">
                <i class="fa-solid fa-utensils"></i>
                <span>মিল ও রাত্রিকালীন রোল-কল</span>
            </button>
        </div>

        @if($buildings->isNotEmpty())
        <form method="GET" action="{{ route('institution.hostel') }}" class="flex items-center gap-2 px-1">
            <input type="hidden" name="tab" :value="activeTab">
            <select name="building_id" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-emerald-500">
                <option value="">সকল ভবন / হল</option>
                @foreach($buildings as $b)
                <option value="{{ $b->id }}" {{ (int) $buildingFilter === (int) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                @endforeach
            </select>
            <a href="{{ route('institution.hostel.print', ['mode' => 'room-chart', 'building_id' => $buildingFilter]) }}" target="_blank"
               class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold flex items-center gap-1 transition">
                <i class="fa-solid fa-print text-[11px]"></i>
                <span>রুম চার্ট</span>
            </a>
        </form>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: BUILDINGS & OVERVIEW                                    -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'overview'" class="space-y-4">
        @if($buildings->isEmpty())
        <div class="bg-white rounded-3xl border border-slate-200 p-10 text-center space-y-4">
            <div class="w-16 h-16 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-3xl mx-auto border border-emerald-200">
                <i class="fa-solid fa-building-user"></i>
            </div>
            <div>
                <h3 class="text-lg font-bold text-slate-900">এখনো কোনো আবাসিক ভবন বা হল যুক্ত করা হয়নি</h3>
                <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">আবাসিক ব্যবস্থাপনা শুরু করতে প্রথমে একটি ছাত্রাবাস, ছাত্রীনিবাস বা মাদ্রাসা বোর্ডিং ভবন তৈরি করুন, এরপর রুম ও সিট বরাদ্দ করুন।</p>
            </div>
            <button type="button" @click="buildingModal = true" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition">
                <i class="fa-solid fa-plus"></i>
                <span>+ প্রথম আবাসিক ভবন তৈরি করুন</span>
            </button>
        </div>
        @else
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($buildings as $b)
            @php
                $bTotalBeds = $b->rooms->sum('bed_capacity');
                $bOccupied = $b->rooms->sum(fn ($r) => $r->activeAllocations->count());
                $bVacant = max(0, $bTotalBeds - $bOccupied);
                $bPct = $bTotalBeds > 0 ? round(($bOccupied / $bTotalBeds) * 100) : 0;
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden flex flex-col justify-between">
                <div class="p-5 space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <span class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                {{ $buildingTypeLabels[$b->type] ?? $b->type }}
                            </span>
                            <h3 class="text-base font-black text-slate-900 mt-1.5">{{ $b->name }}</h3>
                            <div class="text-[11px] text-slate-500">
                                @if($b->code) কোড: <span class="font-mono font-bold">{{ $b->code }}</span> • @endif
                                {{ $b->total_floors }} তলা ভবন • {{ $b->rooms->count() }} টি রুম
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $b->status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                            {{ $b->status === 'active' ? 'সক্রিয়' : ($b->status === 'maintenance' ? 'মেরামতাধীন' : 'বন্ধ') }}
                        </span>
                    </div>

                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 text-xs space-y-1">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500">হোস্টেল সুপার / ওয়ার্ডেন:</span>
                            <span class="font-bold text-slate-800">{{ $b->warden_name ?: ($b->warden?->name ?? 'নির্ধারিত নয়') }}</span>
                        </div>
                        @if($b->warden_phone)
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500">যোগাযোগ:</span>
                            <span class="font-mono font-semibold text-emerald-700">{{ $b->warden_phone }}</span>
                        </div>
                        @endif
                    </div>

                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-600">সিট ব্যবহারের হার</span>
                            <span class="font-bold text-slate-900">{{ $bOccupied }} / {{ $bTotalBeds }} সিট (খালি {{ $bVacant }})</span>
                        </div>
                        <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden">
                            <div class="h-full rounded-full {{ $bPct >= 90 ? 'bg-rose-500' : ($bPct >= 60 ? 'bg-amber-500' : 'bg-emerald-500') }}" style="width: {{ min(100, $bPct) }}%"></div>
                        </div>
                    </div>
                </div>

                <div class="px-5 py-3 bg-slate-50 border-t border-slate-100 flex items-center justify-between gap-2">
                    <button type="button" @click="openRoomModal({{ $b->id }})" class="text-xs font-bold text-teal-700 hover:text-teal-900 flex items-center gap-1">
                        <i class="fa-solid fa-plus-circle"></i>
                        <span>রুম যুক্ত করুন</span>
                    </button>

                    <form method="POST" action="{{ route('institution.hostel.buildings.destroy', $b) }}" onsubmit="return confirm('এই ভবন ও এর সকল রুম/বরাদ্দ মুছে ফেলতে চান?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-xs font-semibold text-rose-600 hover:text-rose-800">
                            <i class="fa-solid fa-trash-can mr-1"></i>মুছুন
                        </button>
                    </form>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: ROOMS & VISUAL SEAT MAP                                 -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'rooms'" style="display: none;" class="space-y-4">
        @if($rooms->isEmpty())
        <div class="bg-white rounded-3xl border border-slate-200 p-10 text-center space-y-3">
            <p class="text-sm font-bold text-slate-700">কোনো আবাসিক রুম পাওয়া যায়নি।</p>
            <button type="button" @click="openRoomModal()" class="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold">+ নতুন রুম তৈরি করুন</button>
        </div>
        @else
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($rooms as $room)
            @php
                $occ = $room->activeAllocations->count();
                $vac = max(0, $room->bed_capacity - $occ);
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden flex flex-col justify-between">
                <div class="p-4 space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-[11px] font-semibold text-indigo-600">{{ $room->building?->name }}</div>
                            <h4 class="text-base font-black text-slate-900">রুম {{ $room->room_number }}</h4>
                            <div class="text-[11px] text-slate-500">
                                {{ $roomTypeLabels[$room->room_type] ?? $room->room_type }}
                                @if($room->floor_label) • {{ $room->floor_label }} @endif
                            </div>
                        </div>
                        <div class="text-right">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $vac === 0 ? 'bg-rose-100 text-rose-700' : ($room->status === 'maintenance' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800') }}">
                                {{ $room->status === 'maintenance' ? 'মেরামতাধীন' : ($vac === 0 ? 'পূর্ণ' : "{$vac} সিট খালি") }}
                            </span>
                            <div class="text-[11px] font-bold text-slate-700 mt-1">
                                ৳{{ number_format((float) $room->monthly_seat_fee, 0) }} + ৳{{ number_format((float) $room->monthly_meal_fee, 0) }}
                            </div>
                        </div>
                    </div>

                    <!-- Bed Slots Grid -->
                    <div class="grid grid-cols-2 gap-2">
                        @foreach($room->activeAllocations as $alloc)
                        <div class="p-2 rounded-xl bg-emerald-50/80 border border-emerald-200 text-[11px]">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-emerald-800">{{ $alloc->bed_number }}</span>
                                <span class="w-2 h-2 rounded-full {{ $alloc->status === 'on_leave' ? 'bg-amber-500' : 'bg-emerald-500' }}" title="{{ $alloc->status === 'on_leave' ? 'ছুটিতে' : 'অবস্থানরত' }}"></span>
                            </div>
                            <div class="font-bold text-slate-900 truncate mt-0.5">{{ $alloc->student?->name }}</div>
                            <div class="text-[10px] text-slate-500 truncate">{{ $alloc->student?->academicClass?->name }} • রোল {{ $alloc->student?->roll_number }}</div>
                        </div>
                        @endforeach

                        @for($v = 0; $v < $vac; $v++)
                        <button type="button" @click="openAllocateModal({{ $room->id }})"
                                class="p-2 rounded-xl border border-dashed border-slate-300 hover:border-emerald-500 hover:bg-emerald-50/40 text-left transition text-[11px]">
                            <div class="font-bold text-slate-400">খালি সিট #{{ $occ + $v + 1 }}</div>
                            <div class="text-[10px] text-emerald-600 font-semibold mt-0.5">+ সিট বরাদ্দ করুন</div>
                        </button>
                        @endfor
                    </div>
                </div>

                <div class="px-4 py-2.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-xs">
                    <span class="text-slate-500 font-semibold">ধারণক্ষমতা: {{ $occ }}/{{ $room->bed_capacity }}</span>
                    <form method="POST" action="{{ route('institution.hostel.rooms.destroy', $room) }}" onsubmit="return confirm('রুম {{ $room->room_number }} মুছে ফেলতে চান?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-rose-600 hover:text-rose-800 font-semibold">
                            <i class="fa-solid fa-trash-can mr-1"></i>মুছুন
                        </button>
                    </form>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: RESIDENTS ROSTER                                        -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'residents'" style="display: none;" class="space-y-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">সক্রিয় আবাসিক শিক্ষার্থী তালিকা</h3>
                    <p class="text-[11px] text-slate-500">ভবন, রুম, বেড নম্বর, খাবার প্ল্যান ও মাসিক ফি বিবরণী</p>
                </div>
                <div class="relative w-full sm:w-64">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                    <input type="text" x-model="searchQuery" placeholder="নাম, রোল, রুম বা ভবন খুঁজুন..."
                           class="w-full pl-8 pr-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
                </div>
            </div>

            @if($activeAllocations->isEmpty())
            <div class="p-10 text-center text-xs text-slate-500 space-y-2">
                <p class="font-semibold">বর্তমানে কোনো আবাসিক শিক্ষার্থী বরাদ্দ নেই।</p>
                <button type="button" @click="openAllocateModal()" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold">+ শিক্ষার্থী সিট বরাদ্দ করুন</button>
            </div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3">শিক্ষার্থী ও শ্রেণি</th>
                            <th class="px-4 py-3">ভবন / রুম / সিট</th>
                            <th class="px-4 py-3">খাবার প্ল্যান</th>
                            <th class="px-4 py-3 text-right">মাসিক ফি (সিট+মিল)</th>
                            <th class="px-4 py-3">যোগদানের তারিখ</th>
                            <th class="px-4 py-3">জরুরি যোগাযোগ</th>
                            <th class="px-4 py-3 text-center">অবস্থা</th>
                            <th class="px-4 py-3 text-right">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($activeAllocations as $alloc)
                        <tr x-show="matchesSearch(@js(($alloc->student?->name ?? '').' '.($alloc->student?->roll_number ?? '').' '.($alloc->room?->room_number ?? '').' '.($alloc->building?->name ?? '')))"
                            class="hover:bg-slate-50">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $alloc->student?->name }}</div>
                                <div class="text-[11px] text-slate-400">{{ $alloc->student?->academicClass?->name }} ({{ $alloc->student?->section?->name ?? 'সাধারণ' }}) • রোল {{ $alloc->student?->roll_number }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-indigo-700">{{ $alloc->building?->name }}</div>
                                <div class="text-[11px] text-slate-600">রুম {{ $alloc->room?->room_number }} • <span class="font-bold text-emerald-700">{{ $alloc->bed_number }}</span></div>
                            </td>
                            <td class="px-4 py-3 text-slate-700 font-medium">{{ $mealPlanLabels[$alloc->meal_plan] ?? $alloc->meal_plan }}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="font-black text-slate-900">৳ {{ number_format($alloc->monthly_total, 0) }}</div>
                                <div class="text-[10px] text-slate-400">সিট ৳{{ number_format((float) $alloc->monthly_seat_fee, 0) }} + মিল ৳{{ number_format((float) $alloc->monthly_meal_fee, 0) }}</div>
                            </td>
                            <td class="px-4 py-3 font-mono text-slate-600">{{ $alloc->check_in_date?->format('d M, Y') }}</td>
                            <td class="px-4 py-3 font-mono text-slate-700">{{ $alloc->guardian_emergency_phone ?: '—' }}</td>
                            <td class="px-4 py-3 text-center">
                                @if($alloc->status === 'on_leave')
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">ছুটিতে আছে</span>
                                @else
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">অবস্থানরত</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <form method="POST" action="{{ route('institution.hostel.allocations.vacate', $alloc) }}" onsubmit="return confirm('এই শিক্ষার্থীর আবাসিক সিট খালি (Check-out) করতে চান?')">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white font-bold text-[11px] transition">
                                        সিট ছাড়ুন
                                    </button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>

        @if($vacatedAllocations->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-3">সাবেক / সিট ত্যাগকৃত শিক্ষার্থী ({{ $vacatedAllocations->count() }})</h4>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 text-xs">
                @foreach($vacatedAllocations->take(9) as $vac)
                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between">
                    <div>
                        <div class="font-bold text-slate-800">{{ $vac->student?->name }}</div>
                        <div class="text-[10px] text-slate-400">{{ $vac->building?->name }} • রুম {{ $vac->room?->room_number }}</div>
                    </div>
                    <span class="text-[10px] font-mono text-slate-500">{{ $vac->check_out_date?->format('d/m/Y') }}</span>
                </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: GATE PASSES & LEAVE REGISTER                            -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'gate-passes'" style="display: none;" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex items-center justify-between flex-wrap gap-2">
            <div>
                <h3 class="text-sm font-bold text-slate-900">আবাসিক গেট পাস ও ছুটির রেজিস্টার</h3>
                <p class="text-[11px] text-slate-500">শিক্ষার্থী হোস্টেল ত্যাগ ও প্রত্যাবর্তনের পূর্ণাঙ্গ নিরাপত্তা রেকর্ড</p>
            </div>
            <button type="button" @click="gatePassModal = true" class="px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold flex items-center gap-1.5">
                <i class="fa-solid fa-plus"></i> নতুন গেট পাস ইস্যু
            </button>
        </div>

        @if($gatePasses->isEmpty())
        <div class="p-10 text-center text-xs text-slate-500">এখনো কোনো গেট পাস ইস্যু করা হয়নি।</div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">শিক্ষার্থী ও রুম</th>
                        <th class="px-4 py-3">ছুটির ধরন ও কারণ</th>
                        <th class="px-4 py-3">বহির্গমন ও সম্ভাব্য প্রত্যাবর্তন</th>
                        <th class="px-4 py-3">সাথী / অভিভাবক</th>
                        <th class="px-4 py-3 text-center">অবস্থা</th>
                        <th class="px-4 py-3 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($gatePasses as $pass)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $pass->student?->name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $pass->allocation?->building?->name }} • রুম {{ $pass->allocation?->room?->room_number }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-bold text-[10px]">{{ $passTypeLabels[$pass->pass_type] ?? $pass->pass_type }}</span>
                            <div class="text-slate-700 mt-0.5">{{ $pass->reason }}</div>
                        </td>
                        <td class="px-4 py-3 font-mono text-[11px]">
                            <div><span class="text-slate-400">বাহির:</span> {{ $pass->out_at?->format('d M, h:i A') }}</div>
                            <div><span class="text-slate-400">ফেরত:</span> {{ $pass->expected_return_at?->format('d M, h:i A') }}</div>
                            @if($pass->actual_return_at)
                            <div class="text-emerald-700 font-bold">ফিরেছে: {{ $pass->actual_return_at->format('d M, h:i A') }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-800">{{ $pass->escort_name ?: '—' }}</div>
                            <div class="text-[11px] font-mono text-slate-500">{{ $pass->escort_phone ?: '' }}</div>
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($pass->status === 'out')
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">বাইরে আছে</span>
                            @else
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">ফিরে এসেছে</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('institution.hostel.print', ['mode' => 'gate-pass', 'gate_pass_id' => $pass->id]) }}" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-800 hover:text-white text-slate-700 font-bold text-[11px] transition">
                                    <i class="fa-solid fa-print"></i> পাস
                                </a>
                                @if($pass->status === 'out')
                                <form method="POST" action="{{ route('institution.hostel.gate-passes.return', $pass) }}">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] transition">
                                        ফিরে এসেছে
                                    </button>
                                </form>
                                @endif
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
    <!-- TAB 5: DAILY MEALS & NIGHT ROLL-CALL                           -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'meals'" style="display: none;" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-50/70">
            <div>
                <h3 class="text-sm font-bold text-slate-900">দৈনিক খাবার (মিল) ও রাত্রিকালীন রোল-কল রেজিস্টার</h3>
                <p class="text-[11px] text-slate-500">প্রতিদিনের সকাল, দুপুর ও রাতের মিল এবং রাতের হাজিরা এক ক্লিকে সংরক্ষণ করুন</p>
            </div>
            <form method="GET" action="{{ route('institution.hostel') }}" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="meals">
                @if($buildingFilter)<input type="hidden" name="building_id" value="{{ $buildingFilter }}">@endif
                <input type="date" name="meal_date" value="{{ $mealDate }}" onchange="this.form.submit()"
                       class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-800">
            </form>
        </div>

        @if($activeAllocations->isEmpty())
        <div class="p-10 text-center text-xs text-slate-500">মিল ও রাত্রিকালীন হাজিরার জন্য কোনো সক্রিয় আবাসিক শিক্ষার্থী নেই।</div>
        @else
        <form method="POST" action="{{ route('institution.hostel.meal-logs.store') }}">
            @csrf
            <input type="hidden" name="log_date" value="{{ $mealDate }}">
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-100 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3">শিক্ষার্থী ও রুম</th>
                            <th class="px-3 py-3 text-center">সকাল (নাস্তা)</th>
                            <th class="px-3 py-3 text-center">দুপুর</th>
                            <th class="px-3 py-3 text-center">রাত</th>
                            <th class="px-3 py-3 text-center">রাত্রিকালীন রোল-কল</th>
                            <th class="px-4 py-3">মন্তব্য</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($activeAllocations as $idx => $alloc)
                        @php
                            $log = $mealLogsMap->get($alloc->id);
                            $defaultBreakfast = $log ? $log->breakfast : ($alloc->status === 'active' && $alloc->meal_plan === 'full_board');
                            $defaultLunch = $log ? $log->lunch : ($alloc->status === 'active' && in_array($alloc->meal_plan, ['full_board', 'two_meals'], true));
                            $defaultDinner = $log ? $log->dinner : ($alloc->status === 'active' && in_array($alloc->meal_plan, ['full_board', 'two_meals'], true));
                            $defaultRoll = $log ? $log->night_roll_status : ($alloc->status === 'on_leave' ? 'leave' : 'present');
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2.5">
                                <input type="hidden" name="entries[{{ $idx }}][allocation_id]" value="{{ $alloc->id }}">
                                <div class="font-bold text-slate-900">{{ $alloc->student?->name }}</div>
                                <div class="text-[10px] text-slate-400">{{ $alloc->building?->name }} • রুম {{ $alloc->room?->room_number }} ({{ $alloc->bed_number }})</div>
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                <input type="checkbox" name="entries[{{ $idx }}][breakfast]" value="1" {{ $defaultBreakfast ? 'checked' : '' }}
                                       class="w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                <input type="checkbox" name="entries[{{ $idx }}][lunch]" value="1" {{ $defaultLunch ? 'checked' : '' }}
                                       class="w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                <input type="checkbox" name="entries[{{ $idx }}][dinner]" value="1" {{ $defaultDinner ? 'checked' : '' }}
                                       class="w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                <select name="entries[{{ $idx }}][night_roll_status]" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-semibold">
                                    <option value="present" {{ $defaultRoll === 'present' ? 'selected' : '' }}>উপস্থিত</option>
                                    <option value="leave" {{ $defaultRoll === 'leave' ? 'selected' : '' }}>ছুটিতে</option>
                                    <option value="absent" {{ $defaultRoll === 'absent' ? 'selected' : '' }}>অনুপস্থিত</option>
                                </select>
                            </td>
                            <td class="px-4 py-2.5">
                                <input type="text" name="entries[{{ $idx }}][remarks]" value="{{ $log?->remarks ?? '' }}" placeholder="মন্তব্য (ঐচ্ছিক)"
                                       class="w-full rounded-lg border border-slate-200 px-2.5 py-1 text-xs">
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-4 bg-slate-50 border-t border-slate-200 flex items-center justify-end">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm flex items-center gap-2 transition">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>{{ $mealDate }} তারিখের মিল ও রোল-কল সংরক্ষণ করুন</span>
                </button>
            </div>
        </form>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 1: NEW BUILDING / HALL                                   -->
    <!-- ============================================================== -->
    <div x-show="buildingModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="buildingModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">নতুন আবাসিক ভবন / হল যুক্ত করুন</h3>
                <button type="button" @click="buildingModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.hostel.buildings.store') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">ভবন / হলের নাম *</label>
                        <input type="text" name="name" required placeholder="যেমন: শহীদ তিতুমীর ছাত্রাবাস" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">কোড</label>
                        <input type="text" name="code" placeholder="BH-01" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">ভবনের ধরন *</label>
                        <select name="type" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($buildingTypeLabels as $k => $lbl)
                            <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">মোট তলা *</label>
                        <input type="number" name="total_floors" value="3" min="1" max="30" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">দায়িত্বপ্রাপ্ত শিক্ষক (ওয়ার্ডেন / হোস্টেল সুপার)</label>
                    <select name="warden_teacher_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">-- শিক্ষক বাছাই করুন (ঐচ্ছিক) --</option>
                        @foreach($teachers as $t)
                        <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->designation ?? 'শিক্ষক' }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">ওয়ার্ডেনের নাম (বিকল্প)</label>
                        <input type="text" name="warden_name" placeholder="শিক্ষক না হলে নাম লিখুন" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">ওয়ার্ডেনের মোবাইল</label>
                        <input type="text" name="warden_phone" placeholder="017XXXXXXXX" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3">
                    <button type="button" @click="buildingModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">ভবন সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 2: NEW ROOM                                              -->
    <!-- ============================================================== -->
    <div x-show="roomModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="roomModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">নতুন আবাসিক রুম তৈরি করুন</h3>
                <button type="button" @click="roomModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.hostel.rooms.store') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ভবন / হল নির্বাচন করুন *</label>
                    <select name="hostel_building_id" x-model="selectedRoomBuildingId" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">-- ভবন নির্বাচন করুন --</option>
                        @foreach($buildings as $b)
                        <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">রুম নম্বর *</label>
                        <input type="text" name="room_number" required placeholder="১০১" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">তলা (Floor)</label>
                        <input type="text" name="floor_label" placeholder="১ম তলা" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">সিট সংখ্যা *</label>
                        <input type="number" name="bed_capacity" value="4" min="1" max="50" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">রুমের ধরন *</label>
                        <select name="room_type" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($roomTypeLabels as $rk => $rl)
                            <option value="{{ $rk }}">{{ $rl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">মাসিক সিট ভাড়া (৳) *</label>
                        <input type="number" name="monthly_seat_fee" value="1500" min="0" step="50" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">মাসিক খাবার বিল (৳) *</label>
                        <input type="number" name="monthly_meal_fee" value="3000" min="0" step="50" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3">
                    <button type="button" @click="roomModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold">রুম সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 3: ALLOCATE SEAT TO STUDENT                              -->
    <!-- ============================================================== -->
    <div x-show="allocateModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="allocateModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">শিক্ষার্থীকে আবাসিক সিট বরাদ্দ করুন</h3>
                <button type="button" @click="allocateModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.hostel.allocations.store') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">শিক্ষার্থী নির্বাচন করুন *</label>
                    <select name="student_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">-- শিক্ষার্থী বাছাই করুন --</option>
                        @foreach($availableStudents as $st)
                        <option value="{{ $st->id }}">{{ $st->name }} — {{ $st->academicClass?->name }} (রোল: {{ $st->roll_number }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">ভবন ও রুম *</label>
                        <select name="hostel_room_id" x-model="allocRoomId" @change="onAllocRoomChange()" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">-- রুম বাছাই করুন --</option>
                            @foreach($rooms as $r)
                            @php $vacantHere = max(0, $r->bed_capacity - $r->activeAllocations->count()); @endphp
                            <option value="{{ $r->id }}" {{ $vacantHere === 0 ? 'disabled' : '' }}>
                                {{ $r->building?->name }} — রুম {{ $r->room_number }} (খালি: {{ $vacantHere }}/{{ $r->bed_capacity }})
                            </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">বেড / সিট নং *</label>
                        <input type="text" name="bed_number" x-model="allocBedNumber" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">খাবার প্ল্যান *</label>
                        <select name="meal_plan" x-model="allocMealPlan" @change="onMealPlanChange()" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($mealPlanLabels as $mk => $ml)
                            <option value="{{ $mk }}">{{ $ml }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">সিট ভাড়া (৳)</label>
                        <input type="number" name="monthly_seat_fee" x-model="allocSeatFee" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">খাবার বিল (৳)</label>
                        <input type="number" name="monthly_meal_fee" x-model="allocMealFee" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">যোগদানের তারিখ (Check-in) *</label>
                        <input type="date" name="check_in_date" value="{{ now()->toDateString() }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">অভিভাবকের জরুরি মোবাইল</label>
                        <input type="text" name="guardian_emergency_phone" placeholder="স্বয়ংক্রিয়ভাবে শিক্ষার্থীর নম্বর" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3">
                    <button type="button" @click="allocateModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">সিট বরাদ্দ নিশ্চিত করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 4: ISSUE GATE PASS                                       -->
    <!-- ============================================================== -->
    <div x-show="gatePassModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="gatePassModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">আবাসিক গেট পাস / ছুটি ইস্যু করুন</h3>
                <button type="button" @click="gatePassModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.hostel.gate-passes.store') }}" class="p-5 space-y-3 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">আবাসিক শিক্ষার্থী *</label>
                    <select name="hostel_allocation_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">-- আবাসিক শিক্ষার্থী নির্বাচন করুন --</option>
                        @foreach($activeAllocations as $al)
                        <option value="{{ $al->id }}">{{ $al->student?->name }} — {{ $al->building?->name }}, রুম {{ $al->room?->room_number }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">ছুটির ধরন *</label>
                        <select name="pass_type" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($passTypeLabels as $pk => $pl)
                            <option value="{{ $pk }}">{{ $pl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">কারণ *</label>
                        <input type="text" name="reason" required placeholder="যেমন: পারিবারিক অনুষ্ঠান / অসুস্থতা" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">বহির্গমনের সময় *</label>
                        <input type="datetime-local" name="out_at" value="{{ now()->format('Y-m-d\TH:i') }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">সম্ভাব্য প্রত্যাবর্তন *</label>
                        <input type="datetime-local" name="expected_return_at" value="{{ now()->addDays(2)->format('Y-m-d\TH:i') }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">অভিভাবক / সাথীর নাম</label>
                        <input type="text" name="escort_name" placeholder="যিনি নিতে এসেছেন" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">সাথীর মোবাইল নম্বর</label>
                        <input type="text" name="escort_phone" placeholder="017XXXXXXXX" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3">
                    <button type="button" @click="gatePassModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold">গেট পাস ইস্যু করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 5: MONTHLY HOSTEL BILLING GENERATOR                      -->
    <!-- ============================================================== -->
    <div x-show="billingModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="billingModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">মাসিক আবাসিক ও খাবার বিল তৈরি করুন</h3>
                <button type="button" @click="billingModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('institution.hostel.generate-fees') }}" class="p-5 space-y-4 text-xs">
                @csrf
                <div class="p-3.5 rounded-2xl bg-purple-50 border border-purple-200 text-purple-900">
                    <div class="font-bold">সক্রিয় আবাসিক শিক্ষার্থী: {{ $stats['active_residents'] }} জন</div>
                    <div class="text-[11px] mt-0.5">মোট সম্ভাব্য বিল: <strong>৳ {{ number_format($stats['monthly_revenue'], 0) }}</strong>। এটি সরাসরি "ফি আদায় ও হিসাবরক্ষণ" মডিউলে ইনভয়েস হিসেবে যুক্ত হবে।</div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">বিলের মাস ও বছর *</label>
                    <input type="text" name="billing_month" value="{{ now()->format('F Y') }}" required placeholder="যেমন: ডিসেম্বর ২০২৬" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">পরিশোধের শেষ তারিখ *</label>
                    <input type="date" name="due_date" value="{{ now()->addDays(10)->toDateString() }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="billingModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-bold">বিল জেনারেট করুন</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
