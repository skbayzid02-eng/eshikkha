@extends('layouts.institution')

@section('page_title', 'পরিবহন ব্যবস্থাপনা (Transport Management)')

@section('content')
@php
    $routesJson = $routes->map(fn ($r) => [
        'id' => $r->id,
        'name' => $r->name,
        'vehicle_id' => $r->transport_vehicle_id,
        'monthly_fee' => (float) $r->monthly_fee,
        'stops' => $r->stops->map(fn ($s) => [
            'id' => $s->id,
            'stop_name' => $s->stop_name,
            'pickup_time' => $s->pickup_time,
            'monthly_fee' => $s->monthly_fee !== null ? (float) $s->monthly_fee : null,
        ])->values(),
    ])->values();
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    vehicleModal: false,
    routeModal: false,
    stopModal: false,
    allocateModal: false,
    feeGenerateModal: false,

    routesData: @js($routesJson),
    stopRouteId: '',
    allocRouteId: '',
    allocVehicleId: '',
    allocStopId: '',
    allocFee: 1000,
    allocStops: [],

    openStopModal(routeId = '') {
        this.stopRouteId = routeId ? String(routeId) : '';
        this.stopModal = true;
    },

    onAllocRouteChange() {
        const route = this.routesData.find(r => String(r.id) === String(this.allocRouteId));
        if (route) {
            this.allocStops = route.stops || [];
            this.allocFee = route.monthly_fee;
            if (route.vehicle_id) {
                this.allocVehicleId = String(route.vehicle_id);
            }
            this.allocStopId = '';
        } else {
            this.allocStops = [];
        }
    },

    onAllocStopChange() {
        const stop = this.allocStops.find(s => String(s.id) === String(this.allocStopId));
        if (stop && stop.monthly_fee !== null) {
            this.allocFee = stop.monthly_fee;
        }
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
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-amber-500 to-yellow-500 text-white flex items-center justify-center text-xl shadow-md shadow-amber-500/20 shrink-0">
                <i class="fa-solid fa-bus-school fa-bus"></i>
            </div>
            <div>
                <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">পরিবহন ব্যবস্থাপনা (Transport Management)</h2>
                <p class="text-xs text-slate-500 mt-0.5">স্কুল বাসের তালিকা, বাস ও চালকের তথ্য, রুট ও স্টপেজ, শিক্ষার্থীদের বাস বরাদ্দ এবং মাসিক পরিবহন ফি</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="vehicleModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-bus text-xs"></i>
                <span>+ নতুন স্কুল বাস</span>
            </button>

            <button type="button" @click="routeModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-route text-xs"></i>
                <span>+ নতুন রুট</span>
            </button>

            <button type="button" @click="allocateModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-user-plus text-xs"></i>
                <span>+ বাস বরাদ্দ</span>
            </button>

            <button type="button" @click="feeGenerateModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-invoice-dollar text-xs"></i>
                <span>মাসিক ফি জেনারেট</span>
            </button>

            <a href="{{ route('institution.transport.print', ['mode' => 'roster']) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>রোস্টার প্রিন্ট</span>
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- KPI SUMMARY CARDS                                              -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>স্কুল বাস ও সিট ক্ষমতা</span>
                <i class="fa-solid fa-bus text-amber-500"></i>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-1.5">{{ $stats['total_vehicles'] }} <span class="text-xs font-semibold text-emerald-600">({{ $stats['active_vehicles'] }} সচল)</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট আসন: <strong>{{ $stats['total_capacity'] }}</strong> টি</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>রুট ও স্টপেজ</span>
                <i class="fa-solid fa-route text-sky-600"></i>
            </div>
            <div class="text-2xl font-black text-sky-700 mt-1.5">{{ $stats['total_routes'] }} <span class="text-xs font-semibold text-slate-400">রুট</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট স্টপেজ: <strong>{{ $stats['total_stops'] }}</strong> টি</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>বরাদ্দকৃত শিক্ষার্থী</span>
                <i class="fa-solid fa-users text-emerald-600"></i>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-1.5">{{ $stats['active_students'] }} <span class="text-xs font-semibold text-slate-400">জন</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মাসিক প্রত্যাশিত ফি: <strong>৳{{ number_format($stats['monthly_expected_fee'], 0) }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>পরিবহন ফি আদায়</span>
                <i class="fa-solid fa-bangladeshi-taka-sign text-teal-600"></i>
            </div>
            <div class="text-2xl font-black text-teal-700 mt-1.5">৳{{ number_format($stats['collected_fee'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">বকেয়া: <strong class="text-rose-600">৳{{ number_format($stats['due_fee'], 0) }}</strong></div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- NAVIGATION TABS & SEARCH                                       -->
    <!-- ============================================================== -->
    <div class="bg-white rounded-2xl border border-slate-200 p-2 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="activeTab = 'vehicles'"
                    :class="activeTab === 'vehicles' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-bus"></i>
                <span>স্কুল বাস ও চালক ({{ $vehicles->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'routes'"
                    :class="activeTab === 'routes' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-route"></i>
                <span>রুট ও স্টপেজ ({{ $routes->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'allocations'"
                    :class="activeTab === 'allocations' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-user-check"></i>
                <span>শিক্ষার্থীদের বাস বরাদ্দ ({{ $allocations->where('status', 'active')->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'fees'"
                    :class="activeTab === 'fees' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-receipt"></i>
                <span>পরিবহন ফি ({{ $transportFees->count() }})</span>
            </button>
        </div>

        <div class="relative w-full lg:w-64">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
            <input type="text" x-model="searchQuery" placeholder="বাস, চালক, রুট বা শিক্ষার্থী খুঁজুন..."
                   class="w-full pl-8 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:border-emerald-500 focus:ring-emerald-500">
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: SCHOOL BUSES & DRIVERS (স্কুল বাস ও চালকের তথ্য)        -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'vehicles'" x-cloak class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @forelse($vehicles as $v)
        @php
            $occupied = (int) $v->active_allocations_count;
            $percent = $v->seat_capacity > 0 ? min(100, (int) round(($occupied / $v->seat_capacity) * 100)) : 0;
        @endphp
        <div x-show="matchesSearch(@js($v->bus_number.' '.$v->registration_no.' '.$v->driver_name.' '.$v->driver_phone))"
             class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between gap-4">
            <div>
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-[11px] font-mono font-bold text-indigo-600">{{ $v->bus_number }} &bull; {{ $v->vehicleTypeLabel() }}</span>
                        <h4 class="text-base font-black text-slate-900 mt-0.5">{{ $v->registration_no }}</h4>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $v->status === 'active' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                        {{ $v->statusLabel() }}
                    </span>
                </div>

                <div class="mt-3 bg-slate-50 rounded-xl p-3 space-y-1.5 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">চালক:</span>
                        <strong class="text-slate-900">{{ $v->driver_name }}</strong>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">চালকের মোবাইল:</span>
                        <span class="font-mono font-bold text-emerald-700">{{ $v->driver_phone }}</span>
                    </div>
                    @if($v->driver_license_no)
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">লাইসেন্স নং:</span>
                        <span class="font-mono text-slate-700">{{ $v->driver_license_no }}</span>
                    </div>
                    @endif
                    @if($v->helper_name)
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">হেলপার:</span>
                        <span class="text-slate-700">{{ $v->helper_name }} @if($v->helper_phone) ({{ $v->helper_phone }}) @endif</span>
                    </div>
                    @endif
                </div>

                <div class="mt-3">
                    <div class="flex items-center justify-between text-[11px] mb-1">
                        <span class="text-slate-500">সিট বরাদ্দ:</span>
                        <strong class="text-slate-800">{{ $occupied }} / {{ $v->seat_capacity }} সিট ({{ $percent }}%)</strong>
                    </div>
                    <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full rounded-full {{ $percent >= 90 ? 'bg-rose-500' : 'bg-emerald-500' }}" style="width: {{ $percent }}%"></div>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-between pt-3 border-t border-slate-100 text-xs">
                <form method="POST" action="{{ route('institution.transport.vehicles.toggle', $v) }}">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 rounded-lg font-bold {{ $v->status === 'active' ? 'bg-amber-50 text-amber-700 hover:bg-amber-100' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">
                        {{ $v->status === 'active' ? 'মেরামতে পাঠান' : 'সচল করুন' }}
                    </button>
                </form>
                <form method="POST" action="{{ route('institution.transport.vehicles.destroy', $v) }}" onsubmit="return confirm('এই বাসটি মুছে ফেলবেন?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-2.5 py-1.5 rounded-lg text-rose-600 hover:bg-rose-50 font-bold"><i class="fa-solid fa-trash"></i></button>
                </form>
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-400 text-xs">
            কোনো স্কুল বাস যুক্ত করা হয়নি। উপরের <strong>+ নতুন স্কুল বাস</strong> বাটনে ক্লিক করুন।
        </div>
        @endforelse
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: ROUTES & STOPPAGES (রুট ও স্টপেজ)                       -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'routes'" x-cloak class="space-y-4">
        <div class="flex justify-end">
            <a href="{{ route('institution.transport.print', ['mode' => 'routes']) }}" target="_blank"
               class="px-3.5 py-2 rounded-xl text-xs font-bold bg-white border border-slate-200 hover:bg-slate-50 text-slate-700">
                <i class="fa-solid fa-print mr-1"></i>রুট ও স্টপেজ শিডিউল প্রিন্ট
            </a>
        </div>

        @forelse($routes as $route)
        <div x-show="matchesSearch(@js($route->name.' '.$route->start_point.' '.$route->end_point))" class="bg-white rounded-3xl border border-slate-200 p-5 shadow-xs">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 pb-4 border-b border-slate-100">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 font-mono text-[11px] font-bold">{{ $route->code }}</span>
                        <h4 class="text-base font-black text-slate-900">{{ $route->name }}</h4>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">৳{{ number_format((float)$route->monthly_fee, 0) }} / মাস</span>
                    </div>
                    <div class="text-xs text-slate-500 mt-1">
                        <i class="fa-solid fa-location-dot text-emerald-600 mr-1"></i>{{ $route->start_point }} &rarr; {{ $route->end_point }}
                        @if($route->vehicle) &bull; বাস: <strong>{{ $route->vehicle->bus_number }}</strong> ({{ $route->vehicle->driver_name }}) @endif
                        @if($route->departure_time) &bull; যাত্রা: {{ $route->departure_time }} @endif
                        @if($route->return_time) &bull; ফিরতি: {{ $route->return_time }} @endif
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="openStopModal({{ $route->id }})"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold bg-sky-600 hover:bg-sky-700 text-white">
                        + স্টপেজ যোগ
                    </button>
                    <form method="POST" action="{{ route('institution.transport.routes.destroy', $route) }}" onsubmit="return confirm('এই রুটটি মুছে ফেলবেন?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-2.5 py-1.5 rounded-xl text-xs font-bold text-rose-600 hover:bg-rose-50"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </div>
            </div>

            <div class="mt-3">
                @if($route->stops->isNotEmpty())
                <div class="flex flex-wrap gap-2">
                    @foreach($route->stops as $stop)
                    <div class="flex items-center gap-2 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs">
                        <span class="w-5 h-5 rounded-full bg-sky-600 text-white text-[10px] font-black flex items-center justify-center">{{ $stop->sort_order }}</span>
                        <div>
                            <div class="font-bold text-slate-900">{{ $stop->stop_name }}</div>
                            <div class="text-[10px] text-slate-500">
                                @if($stop->pickup_time) পিকআপ: {{ $stop->pickup_time }} @endif
                                @if($stop->drop_time) &bull; ড্রপ: {{ $stop->drop_time }} @endif
                                @if($stop->monthly_fee !== null) &bull; ৳{{ number_format((float)$stop->monthly_fee, 0) }} @endif
                            </div>
                        </div>
                        <form method="POST" action="{{ route('institution.transport.stops.destroy', $stop) }}" class="ml-1">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-slate-400 hover:text-rose-600" title="স্টপেজ মুছুন"><i class="fa-solid fa-xmark"></i></button>
                        </form>
                    </div>
                    @endforeach
                </div>
                @else
                <div class="text-xs text-slate-400">এই রুটে এখনো কোনো স্টপেজ যুক্ত করা হয়নি।</div>
                @endif
            </div>
        </div>
        @empty
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-400 text-xs">
            কোনো রুট তৈরি করা হয়নি। উপরের <strong>+ নতুন রুট</strong> বাটনে ক্লিক করুন।
        </div>
        @endforelse
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: STUDENT BUS ALLOCATIONS (শিক্ষার্থীদের বাস বরাদ্দ)       -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'allocations'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200">
            <h3 class="text-base font-bold text-slate-900">শিক্ষার্থীদের বাস বরাদ্দ তালিকা</h3>
            <p class="text-xs text-slate-500">প্রতিটি শিক্ষার্থীর নির্ধারিত বাস, রুট, স্টপেজ, সিট ও মাসিক পরিবহন ফি</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">শিক্ষার্থী ও শ্রেণি</th>
                        <th class="px-4 py-3 font-bold">বাস ও সিট</th>
                        <th class="px-4 py-3 font-bold">রুট ও স্টপেজ</th>
                        <th class="px-4 py-3 font-bold">মাসিক ফি</th>
                        <th class="px-4 py-3 font-bold">অবস্থা</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($allocations as $alloc)
                    <tr x-show="matchesSearch(@js(($alloc->student?->name ?? '').' '.($alloc->vehicle?->bus_number ?? '').' '.($alloc->route?->name ?? '')))" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $alloc->student?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $alloc->student?->academicClass?->name ?? '-' }} (রোল: {{ $alloc->student?->roll_number ?? '-' }})</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-indigo-700">{{ $alloc->vehicle?->bus_number ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">সিট: {{ $alloc->seat_no ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-800">{{ $alloc->route?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">স্টপেজ: {{ $alloc->stop?->stop_name ?? 'নির্ধারিত নয়' }}</div>
                        </td>
                        <td class="px-4 py-3 font-bold text-emerald-700">৳{{ number_format((float)$alloc->monthly_fee, 0) }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $alloc->status === 'active' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-200 text-slate-600' }}">
                                {{ $alloc->status === 'active' ? 'সক্রিয়' : 'বাতিলকৃত' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if($alloc->status === 'active')
                            <form method="POST" action="{{ route('institution.transport.allocations.vacate', $alloc) }}" onsubmit="return confirm('এই শিক্ষার্থীর বাস বরাদ্দ বাতিল করবেন?')">
                                @csrf
                                <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold">বরাদ্দ বাতিল</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">কোনো শিক্ষার্থীকে এখনো বাস বরাদ্দ দেওয়া হয়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: TRANSPORT FEES (পরিবহন ফি)                              -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'fees'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">মাসিক পরিবহন ফি ইনভয়েস ও আদায়</h3>
                <p class="text-xs text-slate-500">পরিবহন ফি আদায় করলে স্বয়ংক্রিয়ভাবে প্রতিষ্ঠানের আয় লেজারে (Accounts Ledger) যুক্ত হবে</p>
            </div>
            <button type="button" @click="feeGenerateModal = true" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-amber-600 hover:bg-amber-700 text-white">
                <i class="fa-solid fa-file-invoice-dollar mr-1"></i>মাসিক ফি জেনারেট
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">ইনভয়েস নং</th>
                        <th class="px-4 py-3 font-bold">শিক্ষার্থী ও শ্রেণি</th>
                        <th class="px-4 py-3 font-bold">বিবরণ</th>
                        <th class="px-4 py-3 font-bold">পরিমাণ</th>
                        <th class="px-4 py-3 font-bold">অবস্থা</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($transportFees as $tf)
                    <tr x-show="matchesSearch(@js($tf->invoice_no.' '.($tf->student?->name ?? '').' '.$tf->title))" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-mono font-bold text-slate-900">{{ $tf->invoice_no }}</td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $tf->student?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $tf->student?->academicClass?->name ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3">{{ $tf->title }}</td>
                        <td class="px-4 py-3 font-bold text-slate-900">৳{{ number_format((float)$tf->amount, 0) }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $tf->status === 'paid' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                                {{ $tf->status === 'paid' ? 'পরিশোধিত' : 'বকেয়া' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if($tf->status !== 'paid')
                            <form method="POST" action="{{ route('institution.transport.fees.collect', $tf) }}" class="inline-flex items-center gap-1">
                                @csrf
                                <select name="payment_method" class="text-[11px] rounded-lg border border-slate-200 px-2 py-1">
                                    <option value="Cash">Cash</option>
                                    <option value="bKash">bKash</option>
                                    <option value="Nagad">Nagad</option>
                                    <option value="Bank">Bank</option>
                                </select>
                                <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold">আদায়</button>
                            </form>
                            @else
                            <a href="{{ route('institution.transport.print', ['mode' => 'receipt', 'fee_id' => $tf->id]) }}" target="_blank"
                               class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">
                                <i class="fa-solid fa-print mr-1"></i>রসিদ
                            </a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">কোনো পরিবহন ফি ইনভয়েস তৈরি হয়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODALS                                                         -->
    <!-- ============================================================== -->

    <!-- Modal 1: New Vehicle -->
    <div x-show="vehicleModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="vehicleModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <h3 class="text-lg font-black text-slate-900 mb-4">নতুন স্কুল বাস ও চালকের তথ্য</h3>
            <form method="POST" action="{{ route('institution.transport.vehicles.store') }}" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">বাস নম্বর *</label>
                        <input type="text" name="bus_number" required placeholder="BUS-01" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">রেজিস্ট্রেশন নম্বর *</label>
                        <input type="text" name="registration_no" required placeholder="ঢাকা মেট্রো-ব ১১-২৩৪৫" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">গাড়ির ধরন *</label>
                        <select name="vehicle_type" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\TransportVehicle::VEHICLE_TYPES as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">সিট সংখ্যা *</label>
                        <input type="number" name="seat_capacity" required value="40" min="1" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">চালকের নাম *</label>
                        <input type="text" name="driver_name" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">চালকের মোবাইল *</label>
                        <input type="text" name="driver_phone" required placeholder="017XXXXXXXX" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">লাইসেন্স নং</label>
                        <input type="text" name="driver_license_no" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">হেলপারের নাম</label>
                        <input type="text" name="helper_name" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">হেলপার মোবাইল</label>
                        <input type="text" name="helper_phone" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="vehicleModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">সংরক্ষণ</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: New Route -->
    <div x-show="routeModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="routeModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-4">নতুন পরিবহন রুট তৈরি</h3>
            <form method="POST" action="{{ route('institution.transport.routes.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">রুটের নাম *</label>
                    <input type="text" name="name" required placeholder="যেমন: মিরপুর ১০ – ক্যাম্পাস রুট" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শুরুর স্থান *</label>
                        <input type="text" name="start_point" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">গন্তব্য স্থান *</label>
                        <input type="text" name="end_point" required value="প্রতিষ্ঠান ক্যাম্পাস" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">নির্ধারিত বাস</label>
                        <select name="transport_vehicle_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">বাস নির্বাচন করুন</option>
                            @foreach($vehicles as $v)
                                <option value="{{ $v->id }}">{{ $v->bus_number }} ({{ $v->driver_name }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মাসিক পরিবহন ফি (৳) *</label>
                        <input type="number" name="monthly_fee" required value="1200" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">যাত্রার সময়</label>
                        <input type="text" name="departure_time" placeholder="07:00 AM" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ফিরতি সময়</label>
                        <input type="text" name="return_time" placeholder="02:00 PM" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="routeModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold">রুট সংরক্ষণ</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Add Stoppage -->
    <div x-show="stopModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="stopModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-4">রুটে নতুন স্টপেজ যুক্ত করুন</h3>
            <form method="POST" action="{{ route('institution.transport.stops.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">রুট *</label>
                    <select name="transport_route_id" x-model="stopRouteId" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        @foreach($routes as $r)
                            <option value="{{ $r->id }}">{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">স্টপেজের নাম *</label>
                    <input type="text" name="stop_name" required placeholder="যেমন: শেওড়াপাড়া বাস স্ট্যান্ড" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পিকআপ সময়</label>
                        <input type="text" name="pickup_time" placeholder="07:15 AM" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ড্রপ সময়</label>
                        <input type="text" name="drop_time" placeholder="02:20 PM" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ভাড়া (ঐচ্ছিক)</label>
                        <input type="number" name="monthly_fee" min="0" placeholder="রুট অনুযায়ী" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="stopModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold">স্টপেজ যোগ</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 4: Allocate Student to Bus -->
    <div x-show="allocateModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="allocateModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-4">শিক্ষার্থীকে স্কুল বাস বরাদ্দ দিন</h3>
            <form method="POST" action="{{ route('institution.transport.allocations.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">শিক্ষার্থী নির্বাচন করুন *</label>
                    <select name="student_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">শিক্ষার্থী নির্বাচন করুন</option>
                        @foreach($students as $st)
                            <option value="{{ $st->id }}">{{ $st->name }} ({{ $st->academicClass?->name ?? '-' }}, রোল: {{ $st->roll_number }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">রুট *</label>
                        <select name="transport_route_id" x-model="allocRouteId" @change="onAllocRouteChange()" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">রুট নির্বাচন করুন</option>
                            @foreach($routes as $r)
                                <option value="{{ $r->id }}">{{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">স্কুল বাস *</label>
                        <select name="transport_vehicle_id" x-model="allocVehicleId" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">বাস নির্বাচন করুন</option>
                            @foreach($vehicles as $v)
                                <option value="{{ $v->id }}">{{ $v->bus_number }} ({{ $v->active_allocations_count }}/{{ $v->seat_capacity }} সিট)</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">স্টপেজ</label>
                        <select name="transport_stop_id" x-model="allocStopId" @change="onAllocStopChange()" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">নির্বাচন করুন</option>
                            <template x-for="st in allocStops" :key="st.id">
                                <option :value="st.id" x-text="st.stop_name"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মাসিক ফি (৳)</label>
                        <input type="number" name="monthly_fee" x-model="allocFee" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শুরুর তারিখ *</label>
                        <input type="date" name="start_date" required value="{{ now()->toDateString() }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="allocateModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">বরাদ্দ নিশ্চিত করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 5: Generate Monthly Transport Fees -->
    <div x-show="feeGenerateModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="feeGenerateModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-2">মাসিক পরিবহন ফি জেনারেট</h3>
            <p class="text-xs text-slate-500 mb-4">সকল সক্রিয় বাস বরাদ্দকৃত শিক্ষার্থীর জন্য এক ক্লিকে মাসিক পরিবহন ফি ইনভয়েস তৈরি হবে।</p>
            <form method="POST" action="{{ route('institution.transport.fees.generate') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">বিলিং মাস *</label>
                    <input type="text" name="billing_month" required value="{{ now()->format('F Y') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">পরিশোধের শেষ তারিখ *</label>
                    <input type="date" name="due_date" required value="{{ now()->addDays(10)->toDateString() }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="feeGenerateModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold">ফি জেনারেট করুন</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
