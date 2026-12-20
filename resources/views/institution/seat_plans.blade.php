@extends('layouts.institution')

@section('page_title', 'পরীক্ষার সিট প্ল্যান (Seat Plan)')

@section('content')
@php
    $roomsPayload = $examRooms->map(fn ($r) => [
        'id' => $r->id,
        'room_number' => $r->room_number,
        'building' => $r->building,
        'label' => $r->building ? "{$r->room_number} ({$r->building})" : $r->room_number,
        'rows_count' => $r->rows_count,
        'columns_count' => $r->columns_count,
        'seats_per_bench' => $r->seats_per_bench,
        'capacity' => $r->capacity,
    ])->values();

    $examsPayload = $exams->map(fn ($e) => [
        'id' => $e->id,
        'title' => $e->title,
        'class_id' => $e->academic_class_id,
        'class_name' => $e->academicClass?->name,
        'start_date' => $e->start_date?->format('Y-m-d'),
    ])->values();

    $shiftLabels = [
        'morning' => 'মর্নিং শিফট',
        'day' => 'ডে শিফট',
        'evening' => 'ইভিনিং শিফট',
    ];

    $modeLabels = [
        'sequential' => 'ধারাবাহিক (রোল অনুযায়ী)',
        'alternate_class' => 'বিকল্প (ভিন্ন শ্রেণি পাশাপাশি)',
        'random' => 'র‍্যান্ডম (লটারি)',
    ];

    $classBadgePalette = [
        'bg-emerald-50 border-emerald-200 text-emerald-900',
        'bg-indigo-50 border-indigo-200 text-indigo-900',
        'bg-amber-50 border-amber-200 text-amber-900',
        'bg-rose-50 border-rose-200 text-rose-900',
        'bg-cyan-50 border-cyan-200 text-cyan-900',
        'bg-violet-50 border-violet-200 text-violet-900',
        'bg-teal-50 border-teal-200 text-teal-900',
        'bg-orange-50 border-orange-200 text-orange-900',
    ];

    $classPillPalette = [
        'bg-emerald-600 text-white',
        'bg-indigo-600 text-white',
        'bg-amber-600 text-white',
        'bg-rose-600 text-white',
        'bg-cyan-600 text-white',
        'bg-violet-600 text-white',
        'bg-teal-600 text-white',
        'bg-orange-600 text-white',
    ];
@endphp

<div class="space-y-6" x-data="{
    createModal: {{ $errors->has('exam_title') || $errors->has('room_name') ? 'true' : 'false' }},
    roomModal: {{ $errors->has('room_number') ? 'true' : 'false' }},
    regenerateModal: false,
    assignModal: false,

    roomsData: @js($roomsPayload),
    examsData: @js($examsPayload),

    selectedExamId: '',
    examTitle: @js(old('exam_title', '')),
    selectedRoomId: '',
    roomName: @js(old('room_name', '')),
    rowsCount: {{ (int) old('rows_count', 5) }},
    columnsCount: {{ (int) old('columns_count', 3) }},
    seatsPerBench: {{ (int) old('seats_per_bench', 2) }},
    examDate: @js(old('exam_date', '')),

    roomRows: {{ (int) old('rows_count', 5) }},
    roomCols: {{ (int) old('columns_count', 3) }},
    roomSeats: {{ (int) old('seats_per_bench', 2) }},

    assignRow: 1,
    assignCol: 1,
    assignSeatIndex: 1,
    assignSeatCode: 'B01-A',

    onExamChange() {
        const found = this.examsData.find(e => String(e.id) === String(this.selectedExamId));
        if (found) {
            this.examTitle = found.title;
            if (found.start_date && !this.examDate) {
                this.examDate = found.start_date;
            }
        }
    },

    onRoomChange() {
        const found = this.roomsData.find(r => String(r.id) === String(this.selectedRoomId));
        if (found) {
            this.roomName = found.label;
            this.rowsCount = found.rows_count;
            this.columnsCount = found.columns_count;
            this.seatsPerBench = found.seats_per_bench;
        }
    },

    openAssignModal(row, col, seatIdx, seatCode) {
        this.assignRow = row;
        this.assignCol = col;
        this.assignSeatIndex = seatIdx;
        this.assignSeatCode = seatCode;
        this.assignModal = true;
    },

    plannedCapacity() {
        return (parseInt(this.rowsCount) || 0) * (parseInt(this.columnsCount) || 0) * (parseInt(this.seatsPerBench) || 0);
    },

    roomCapacity() {
        return (parseInt(this.roomRows) || 0) * (parseInt(this.roomCols) || 0) * (parseInt(this.roomSeats) || 0);
    }
}">
    <!-- Header Card -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-sm space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight flex items-center gap-3">
                    <span class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-600 to-teal-600 text-white flex items-center justify-center text-lg shadow-md shadow-emerald-500/20">
                        <i class="fa-solid fa-chair"></i>
                    </span>
                    <span>পরীক্ষার সিট প্ল্যান (Exam Seat Plan)</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1.5">
                    পরীক্ষার হল ও বেঞ্চ অনুযায়ী স্বয়ংক্রিয় আসন বিন্যাস, পাশাপাশি ভিন্ন শ্রেণি বণ্টন, ম্যানুয়াল আসন সংশোধন এবং হল চার্ট ও ডেস্ক স্লিপ প্রিন্ট করুন।
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if(isset($allAcademicYears) && $allAcademicYears->isNotEmpty())
                <div class="flex items-center gap-1.5 flex-wrap bg-slate-100 p-1.5 rounded-2xl border border-slate-200">
                    <span class="text-[11px] font-bold text-slate-500 px-2 flex items-center gap-1">
                        <i class="fa-solid fa-graduation-cap text-indigo-600"></i>
                        <span>শিক্ষাবর্ষ:</span>
                    </span>
                    @foreach($allAcademicYears as $ay)
                    <a href="{{ route('institution.academic-years.switch', $ay->id) }}"
                       class="px-2.5 py-1 rounded-xl text-xs font-bold font-mono transition {{ ($activeYear?->id === $ay->id) ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white hover:bg-slate-200 text-slate-700' }}">
                        {{ $ay->name }}
                    </a>
                    @endforeach
                </div>
                @endif

                <button type="button" @click="roomModal = true"
                        class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs border border-slate-200 transition flex items-center gap-2">
                    <i class="fa-solid fa-door-open text-indigo-600"></i>
                    <span>হল / কক্ষ যোগ</span>
                </button>

                <button type="button" @click="createModal = true"
                        class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm transition flex items-center gap-2">
                    <i class="fa-solid fa-wand-magic-sparkles"></i>
                    <span>নতুন সিট প্ল্যান তৈরি</span>
                </button>
            </div>
        </div>

        <!-- Quick Class-wise Photo Seat Plan Print Bar -->
        <form method="GET" action="{{ route('institution.seat-plans.print') }}" target="_blank" class="bg-emerald-50/70 border border-emerald-200 rounded-2xl p-3.5 flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
            <input type="hidden" name="mode" value="slips">
            <div class="flex items-center gap-2.5 text-emerald-950">
                <span class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-id-card-clip"></i>
                </span>
                <div>
                    <div class="font-extrabold">শ্রেণিকক্ষের সকল শিক্ষার্থীর ছবিসহ সিট প্ল্যান প্রিন্ট</div>
                    <div class="text-[11px] text-emerald-800/80">যেকোনো শ্রেণি বাছাই করলে ওই শ্রেণির যতজন শিক্ষার্থী আছে সবার নাম, রোল, শ্রেণি ও ছবিসহ সিট প্ল্যান প্রিন্ট হবে</div>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select name="class_id" required class="rounded-xl border border-emerald-300 bg-white px-3 py-2 font-bold text-slate-800">
                    <option value="">শ্রেণি নির্বাচন করুন</option>
                    @foreach($classes as $cls)
                        <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="exam_title" placeholder="পরীক্ষার নাম (ঐচ্ছিক)" class="rounded-xl border border-emerald-300 bg-white px-3 py-2 w-44">
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-xs flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-print"></i>
                    <span>ছবিসহ সিট প্ল্যান প্রিন্ট</span>
                </button>
            </div>
        </form>

        <!-- Quick Stats -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 pt-2 border-t border-slate-100">
            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold text-slate-500">মোট সিট প্ল্যান</div>
                    <div class="text-xl font-black text-slate-900 mt-0.5">{{ $stats['plans_count'] }}</div>
                </div>
                <span class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center">
                    <i class="fa-solid fa-table-cells"></i>
                </span>
            </div>

            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold text-slate-500">সংরক্ষিত পরীক্ষার কক্ষ</div>
                    <div class="text-xl font-black text-slate-900 mt-0.5">{{ $stats['rooms_count'] }}</div>
                </div>
                <span class="w-9 h-9 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center">
                    <i class="fa-solid fa-building"></i>
                </span>
            </div>

            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold text-slate-500">মোট আসন ধারণক্ষমতা</div>
                    <div class="text-xl font-black text-slate-900 mt-0.5">{{ $stats['total_capacity'] }}</div>
                </div>
                <span class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center">
                    <i class="fa-solid fa-couch"></i>
                </span>
            </div>

            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold text-slate-500">মোট বরাদ্দকৃত শিক্ষার্থী</div>
                    <div class="text-xl font-black text-emerald-700 mt-0.5">{{ $stats['total_seated'] }}</div>
                </div>
                <span class="w-9 h-9 rounded-xl bg-teal-100 text-teal-700 flex items-center justify-center">
                    <i class="fa-solid fa-users"></i>
                </span>
            </div>
        </div>
    </div>

    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs space-y-1">
        <div class="font-bold flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation"></i>
            <span>তথ্য যাচাইয়ে ত্রুটি পাওয়া গেছে:</span>
        </div>
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Main 2-Column Workspace -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Left Sidebar: Seat Plans & Saved Exam Rooms -->
        <div class="lg:col-span-4 space-y-5">
            <!-- Saved Seat Plans List -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-4 py-3.5 border-b border-slate-100 flex items-center justify-between bg-slate-50/60">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i class="fa-solid fa-list-check text-emerald-600"></i>
                        <span>তৈরিকৃত সিট প্ল্যান ({{ $seatPlans->count() }})</span>
                    </h2>
                    @if($seatPlans->isNotEmpty())
                    <a href="{{ route('institution.seat-plans.print', ['mode' => 'chart']) }}" target="_blank"
                       class="text-[11px] font-bold text-indigo-600 hover:text-indigo-700 flex items-center gap-1">
                        <i class="fa-solid fa-print"></i>
                        <span>সকল প্রিন্ট</span>
                    </a>
                    @endif
                </div>

                @if($seatPlans->isEmpty())
                <div class="p-6 text-center text-xs text-slate-500 space-y-2">
                    <div class="text-3xl text-slate-300"><i class="fa-solid fa-chair"></i></div>
                    <div class="font-bold text-slate-700">এখনো কোনো সিট প্ল্যান তৈরি হয়নি</div>
                    <p>উপরে "নতুন সিট প্ল্যান তৈরি" বাটনে ক্লিক করে পরীক্ষার হল অনুযায়ী আসন বণ্টন করুন।</p>
                </div>
                @else
                <div class="divide-y divide-slate-100 max-h-[460px] overflow-y-auto">
                    @foreach($seatPlans as $plan)
                    @php
                        $planCap = $plan->rows_count * $plan->columns_count * $plan->seats_per_bench;
                        $planSeated = $plan->allocations->count();
                        $isSelected = $selectedPlan && $selectedPlan->id === $plan->id;
                        $pct = $planCap > 0 ? min(100, round(($planSeated / $planCap) * 100)) : 0;
                    @endphp
                    <div class="p-3.5 transition {{ $isSelected ? 'bg-emerald-50/70 border-l-4 border-emerald-600' : 'hover:bg-slate-50' }}">
                        <div class="flex items-start justify-between gap-2">
                            <a href="{{ route('institution.seat-plans', ['plan_id' => $plan->id]) }}" class="min-w-0 flex-1">
                                <div class="font-extrabold text-slate-900 text-sm truncate">{{ $plan->room_name }}</div>
                                <div class="text-xs text-slate-600 truncate mt-0.5">{{ $plan->exam_title }}</div>
                            </a>
                            <form action="{{ route('institution.seat-plans.destroy', $plan) }}" method="POST"
                                  onsubmit="return confirm('আপনি কি নিশ্চিতভাবে এই সিট প্ল্যানটি মুছে ফেলতে চান?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="মুছে ফেলুন"
                                        class="w-7 h-7 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition">
                                    <i class="fa-solid fa-trash-can text-xs"></i>
                                </button>
                            </form>
                        </div>

                        <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[10px] font-bold">
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">
                                {{ $shiftLabels[$plan->shift] ?? $plan->shift }}
                            </span>
                            <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700">
                                {{ $modeLabels[$plan->allocation_mode] ?? $plan->allocation_mode }}
                            </span>
                            @if($plan->exam_date)
                            <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 font-mono">
                                {{ $plan->exam_date->format('d M, Y') }}
                            </span>
                            @endif
                        </div>

                        <div class="mt-2.5">
                            <div class="flex items-center justify-between text-[11px] font-bold text-slate-600 mb-1">
                                <span>আসন: {{ $planSeated }} / {{ $planCap }}</span>
                                <span>{{ $pct }}%</span>
                            </div>
                            <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden">
                                <div class="h-full bg-emerald-600 rounded-full" style="width: {{ $pct }}%"></div>
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif
            </div>

            <!-- Saved Exam Rooms -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-4 py-3.5 border-b border-slate-100 flex items-center justify-between bg-slate-50/60">
                    <h2 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i class="fa-solid fa-door-open text-indigo-600"></i>
                        <span>পরীক্ষার হল / কক্ষসমূহ ({{ $examRooms->count() }})</span>
                    </h2>
                    <button type="button" @click="roomModal = true" class="text-[11px] font-bold text-emerald-600 hover:text-emerald-700">
                        + নতুন কক্ষ
                    </button>
                </div>

                @if($examRooms->isEmpty())
                <div class="p-4 text-xs text-slate-500 text-center">
                    কোনো হল সংরক্ষিত নেই। কক্ষ সংরক্ষণ করলে পরবর্তীতে দ্রুত সিট প্ল্যান তৈরি করা যাবে।
                </div>
                @else
                <div class="divide-y divide-slate-100 max-h-64 overflow-y-auto">
                    @foreach($examRooms as $room)
                    <div class="px-4 py-2.5 flex items-center justify-between gap-2 text-xs hover:bg-slate-50">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-800 truncate">
                                {{ $room->room_number }}
                                @if($room->building)
                                    <span class="text-slate-400 font-normal">({{ $room->building }})</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-slate-500">
                                {{ $room->rows_count }} সারি × {{ $room->columns_count }} কলাম × {{ $room->seats_per_bench }} আসন =
                                <span class="font-bold text-emerald-700">{{ $room->capacity }} আসন</span>
                            </div>
                        </div>
                        <form action="{{ route('institution.seat-plans.rooms.destroy', $room) }}" method="POST"
                              onsubmit="return confirm('এই কক্ষটি মুছে ফেলতে চান?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="w-7 h-7 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center">
                                <i class="fa-solid fa-xmark text-xs"></i>
                            </button>
                        </form>
                    </div>
                    @endforeach
                </div>
                @endif
            </div>
        </div>

        <!-- Right Main Canvas: Visual Seat Plan Grid -->
        <div class="lg:col-span-8">
            @if(!$selectedPlan)
            <div class="bg-white rounded-3xl border border-dashed border-slate-300 p-10 text-center space-y-4">
                <div class="w-16 h-16 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-3xl mx-auto">
                    <i class="fa-solid fa-table-cells-large"></i>
                </div>
                <div class="max-w-md mx-auto space-y-1.5">
                    <h3 class="text-lg font-extrabold text-slate-900">ভিজ্যুয়াল হল সিট প্ল্যান বোর্ড</h3>
                    <p class="text-xs sm:text-sm text-slate-500">
                        বাম পাশ থেকে কোনো সিট প্ল্যান নির্বাচন করুন অথবা নতুন সিট প্ল্যান তৈরি করে বেঞ্চ ও সারি অনুযায়ী শিক্ষার্থীদের আসন দেখুন।
                    </p>
                </div>
                <button type="button" @click="createModal = true"
                        class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm transition inline-flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i>
                    <span>প্রথম সিট প্ল্যান তৈরি করুন</span>
                </button>
            </div>
            @else
            @php
                $capacity = $selectedPlan->rows_count * $selectedPlan->columns_count * $selectedPlan->seats_per_bench;
                $seatedCount = $selectedPlan->allocations->count();
                $allocationsByPos = [];
                foreach ($selectedPlan->allocations as $alloc) {
                    $allocationsByPos["{$alloc->row_no}-{$alloc->col_no}-{$alloc->seat_index}"] = $alloc;
                }

                // Build class color index & summary breakdown
                $classColorIndex = [];
                $colorCounter = 0;
                $classSummaries = [];

                foreach ($selectedPlan->allocations as $alloc) {
                    $cid = $alloc->academic_class_id ?? 0;
                    if (! isset($classColorIndex[$cid])) {
                        $classColorIndex[$cid] = $colorCounter % count($classBadgePalette);
                        $colorCounter++;
                    }
                    $secKey = $cid.'-'.($alloc->section_id ?? 0);
                    if (! isset($classSummaries[$secKey])) {
                        $classSummaries[$secKey] = [
                            'class_name' => $alloc->academicClass?->name ?? 'শ্রেণিহীন',
                            'section_name' => $alloc->section?->name,
                            'color_idx' => $classColorIndex[$cid],
                            'count' => 0,
                            'rolls' => [],
                        ];
                    }
                    $classSummaries[$secKey]['count']++;
                    if ($alloc->student?->roll_number !== null) {
                        $classSummaries[$secKey]['rolls'][] = (int) $alloc->student->roll_number;
                    }
                }
            @endphp
            <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
                <!-- Selected Plan Header -->
                <div class="p-5 border-b border-slate-200 bg-gradient-to-r from-slate-50 to-emerald-50/40 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-xl font-extrabold text-slate-900">{{ $selectedPlan->room_name }}</h2>
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">
                                    {{ $seatedCount }} / {{ $capacity }} আসন বরাদ্দ
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-800">
                                    {{ $modeLabels[$selectedPlan->allocation_mode] ?? $selectedPlan->allocation_mode }}
                                </span>
                            </div>
                            <div class="text-xs text-slate-600 mt-1 flex flex-wrap items-center gap-x-4 gap-y-1">
                                <span><i class="fa-solid fa-file-signature text-emerald-600 mr-1"></i> {{ $selectedPlan->exam_title }}</span>
                                <span><i class="fa-regular fa-clock text-indigo-600 mr-1"></i> {{ $shiftLabels[$selectedPlan->shift] ?? $selectedPlan->shift }}</span>
                                @if($selectedPlan->exam_date)
                                <span><i class="fa-regular fa-calendar text-amber-600 mr-1"></i> {{ $selectedPlan->exam_date->format('d M, Y') }}</span>
                                @endif
                                @if($selectedPlan->invigilator)
                                <span><i class="fa-solid fa-user-tie text-slate-600 mr-1"></i> পরিদর্শক: {{ $selectedPlan->invigilator->name }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <button type="button" @click="regenerateModal = true"
                                    class="px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-bold transition flex items-center gap-1.5 shadow-sm">
                                <i class="fa-solid fa-arrows-rotate"></i>
                                <span>পুনর্বিন্যাস</span>
                            </button>

                            <a href="{{ route('institution.seat-plans.print', ['plan_id' => $selectedPlan->id, 'mode' => 'chart']) }}"
                               target="_blank"
                               class="px-3 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold transition flex items-center gap-1.5 shadow-sm">
                                <i class="fa-solid fa-print"></i>
                                <span>হল চার্ট প্রিন্ট</span>
                            </a>

                            <a href="{{ route('institution.seat-plans.print', ['plan_id' => $selectedPlan->id, 'mode' => 'slips']) }}"
                               target="_blank"
                               class="px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold transition flex items-center gap-1.5 shadow-sm">
                                <i class="fa-solid fa-ticket"></i>
                                <span>ডেস্ক স্লিপ প্রিন্ট</span>
                            </a>
                        </div>
                    </div>

                    <!-- Class-wise Roll Breakdown -->
                    @if(!empty($classSummaries))
                    <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-200/70">
                        <span class="text-[11px] font-bold text-slate-500 mr-1">শ্রেণি ভিত্তিক summary:</span>
                        @foreach($classSummaries as $summary)
                        @php
                            $rolls = $summary['rolls'];
                            sort($rolls);
                            $rollRange = !empty($rolls)
                                ? (min($rolls) === max($rolls) ? 'রোল '.min($rolls) : 'রোল '.min($rolls).'–'.max($rolls))
                                : '';
                        @endphp
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl border text-[11px] font-bold {{ $classBadgePalette[$summary['color_idx']] }}">
                            <span>{{ $summary['class_name'] }}@if($summary['section_name']) ({{ $summary['section_name'] }})@endif</span>
                            <span class="px-1.5 py-0.5 rounded-md text-[10px] {{ $classPillPalette[$summary['color_idx']] }}">
                                {{ $summary['count'] }} জন
                            </span>
                            @if($rollRange)
                            <span class="opacity-75 font-mono text-[10px]">{{ $rollRange }}</span>
                            @endif
                        </span>
                        @endforeach
                    </div>
                    @endif
                </div>

                <!-- Hall Layout Grid -->
                <div class="p-5 space-y-5">
                    <!-- Blackboard / Invigilator Desk -->
                    <div class="max-w-md mx-auto bg-slate-800 text-white rounded-2xl py-2.5 px-5 text-center shadow-sm border-b-4 border-emerald-500">
                        <div class="text-xs font-extrabold tracking-wide flex items-center justify-center gap-2">
                            <i class="fa-solid fa-chalkboard text-emerald-400"></i>
                            <span>ব্ল্যাকবোর্ড / হল পরিদর্শকের ডেস্ক (সামনের দিক)</span>
                        </div>
                    </div>

                    <!-- Benches Grid -->
                    <div class="overflow-x-auto pb-2">
                        <div class="grid gap-3.5 min-w-[600px]"
                             style="grid-template-columns: repeat({{ $selectedPlan->columns_count }}, minmax(0, 1fr));">
                            @for($row = 1; $row <= $selectedPlan->rows_count; $row++)
                                @for($col = 1; $col <= $selectedPlan->columns_count; $col++)
                                @php
                                    $benchNo = (($row - 1) * $selectedPlan->columns_count) + $col;
                                @endphp
                                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-2.5 space-y-2">
                                    <div class="flex items-center justify-between px-1 text-[10px] font-bold text-slate-500">
                                        <span>বেঞ্চ {{ str_pad((string) $benchNo, 2, '0', STR_PAD_LEFT) }}</span>
                                        <span class="font-mono">R{{ $row }}-C{{ $col }}</span>
                                    </div>

                                    <div class="grid gap-2"
                                         style="grid-template-columns: repeat({{ $selectedPlan->seats_per_bench }}, minmax(0, 1fr));">
                                        @for($seatIdx = 1; $seatIdx <= $selectedPlan->seats_per_bench; $seatIdx++)
                                        @php
                                            $alloc = $allocationsByPos["{$row}-{$col}-{$seatIdx}"] ?? null;
                                            $seatCode = sprintf('B%02d-%s', $benchNo, chr(64 + $seatIdx));
                                        @endphp
                                            @if($alloc && $alloc->student)
                                            @php
                                                $cIdx = $classColorIndex[$alloc->academic_class_id ?? 0] ?? 0;
                                            @endphp
                                            <div class="rounded-xl border p-2 relative group transition {{ $classBadgePalette[$cIdx] }}">
                                                <div class="flex items-center justify-between gap-1 mb-1">
                                                    <span class="text-[9px] font-mono font-extrabold px-1.5 py-0.5 rounded {{ $classPillPalette[$cIdx] }}">
                                                        {{ $alloc->seat_code }}
                                                    </span>
                                                    <form action="{{ route('institution.seat-plans.allocations.destroy', $alloc) }}" method="POST">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" title="আসন খালি করুন"
                                                                class="w-4 h-4 rounded-full bg-white/80 hover:bg-rose-600 hover:text-white text-slate-500 flex items-center justify-center text-[9px] transition">
                                                            <i class="fa-solid fa-xmark"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                                <div class="font-extrabold text-[11px] leading-tight truncate" title="{{ $alloc->student->name }}">
                                                    {{ $alloc->student->name }}
                                                </div>
                                                <div class="text-[10px] opacity-85 mt-0.5 truncate">
                                                    {{ $alloc->academicClass?->name ?? '' }}@if($alloc->section) • {{ $alloc->section->name }}@endif
                                                </div>
                                                <div class="text-[10px] font-mono font-bold mt-0.5">
                                                    রোল: {{ $alloc->student->roll_number ?? 'N/A' }}
                                                </div>
                                            </div>
                                            @else
                                            <button type="button"
                                                    @click="openAssignModal({{ $row }}, {{ $col }}, {{ $seatIdx }}, '{{ $seatCode }}')"
                                                    class="rounded-xl border border-dashed border-slate-300 bg-white hover:bg-emerald-50 hover:border-emerald-400 p-2 text-center transition flex flex-col items-center justify-center min-h-[72px] text-slate-400 hover:text-emerald-700">
                                                <span class="text-[9px] font-mono font-bold">{{ $seatCode }}</span>
                                                <span class="text-[10px] font-bold mt-1 flex items-center gap-1">
                                                    <i class="fa-solid fa-plus text-[9px]"></i> খালি আসন
                                                </span>
                                            </button>
                                            @endif
                                        @endfor
                                    </div>
                                </div>
                                @endfor
                            @endfor
                        </div>
                    </div>
                </div>
            </div>
            @endif
        </div>
    </div>

    <!-- Modal 1: Create Seat Plan -->
    <div x-show="createModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4" style="display: none;">
        <div @click.away="createModal = false" class="bg-white rounded-3xl max-w-2xl w-full max-h-[90vh] overflow-y-auto shadow-2xl border border-slate-200">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                <h3 class="font-extrabold text-slate-900 text-base flex items-center gap-2">
                    <i class="fa-solid fa-wand-magic-sparkles text-emerald-600"></i>
                    <span>নতুন পরীক্ষার সিট প্ল্যান তৈরি করুন</span>
                </h3>
                <button type="button" @click="createModal = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form action="{{ route('institution.seat-plans.store') }}" method="POST" class="p-6 space-y-4 text-xs">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">পরীক্ষা নির্বাচন করুন (ঐচ্ছিক)</label>
                        <select name="exam_id" x-model="selectedExamId" @change="onExamChange()"
                                class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                            <option value="">-- কাস্টম পরীক্ষার নাম লিখুন --</option>
                            @foreach($exams as $exam)
                            <option value="{{ $exam->id }}">
                                {{ $exam->title }} @if($exam->academicClass) ({{ $exam->academicClass->name }}) @endif
                            </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">পরীক্ষার শিরোনাম <span class="text-rose-500">*</span></label>
                        <input type="text" name="exam_title" x-model="examTitle" required
                               placeholder="যেমন: বার্ষিক পরীক্ষা ২০২৬"
                               class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">সংরক্ষিত হল / কক্ষ থেকে নিন (ঐচ্ছিক)</label>
                        <select name="exam_room_id" x-model="selectedRoomId" @change="onRoomChange()"
                                class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                            <option value="">-- ম্যানুয়ালি কক্ষের নাম লিখুন --</option>
                            @foreach($examRooms as $room)
                            <option value="{{ $room->id }}">
                                {{ $room->room_number }} @if($room->building) ({{ $room->building }}) @endif — {{ $room->capacity }} আসন
                            </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">কক্ষ / হলের নাম <span class="text-rose-500">*</span></label>
                        <input type="text" name="room_name" x-model="roomName" required
                               placeholder="যেমন: কক্ষ নং ১০১ (মূল ভবন)"
                               class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>
                </div>

                <!-- Grid Configuration -->
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-800">বেঞ্চ ও আসন কাঠামো</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">
                            মোট ধারণক্ষমতা: <span x-text="plannedCapacity()"></span> আসন
                        </span>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-slate-600 font-bold mb-1">সারি (Rows)</label>
                            <input type="number" name="rows_count" x-model="rowsCount" min="1" max="20" required
                                   class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 font-mono focus:outline-none focus:border-emerald-500">
                        </div>
                        <div>
                            <label class="block text-slate-600 font-bold mb-1">কলাম (Columns)</label>
                            <input type="number" name="columns_count" x-model="columnsCount" min="1" max="10" required
                                   class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 font-mono focus:outline-none focus:border-emerald-500">
                        </div>
                        <div>
                            <label class="block text-slate-600 font-bold mb-1">প্রতি বেঞ্চে আসন</label>
                            <input type="number" name="seats_per_bench" x-model="seatsPerBench" min="1" max="4" required
                                   class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 font-mono focus:outline-none focus:border-emerald-500">
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">হল পরিদর্শক (Invigilator)</label>
                        <select name="invigilator_id" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                            <option value="">-- নির্ধারিত নয় --</option>
                            @foreach($teachers as $teacher)
                            <option value="{{ $teacher->id }}">{{ $teacher->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">পরীক্ষার তারিখ</label>
                        <input type="date" name="exam_date" x-model="examDate"
                               class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">শিফট</label>
                        <select name="shift" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                            <option value="morning">মর্নিং শিফট</option>
                            <option value="day" selected>ডে শিফট</option>
                            <option value="evening">ইভিনিং শিফট</option>
                        </select>
                    </div>
                </div>

                <!-- Allocation Mode -->
                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">আসন বণ্টন পদ্ধতি (Allocation Mode)</label>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <label class="border border-slate-200 rounded-xl p-3 cursor-pointer hover:bg-emerald-50/50 flex items-start gap-2">
                            <input type="radio" name="allocation_mode" value="alternate_class" checked class="mt-0.5 text-emerald-600 focus:ring-0">
                            <div>
                                <div class="font-bold text-slate-800">বিকল্প (ভিন্ন শ্রেণি)</div>
                                <div class="text-[10px] text-slate-500">নকল প্রতিরোধে পাশাপাশি ভিন্ন শ্রেণির শিক্ষার্থী বসাবে।</div>
                            </div>
                        </label>
                        <label class="border border-slate-200 rounded-xl p-3 cursor-pointer hover:bg-emerald-50/50 flex items-start gap-2">
                            <input type="radio" name="allocation_mode" value="sequential" class="mt-0.5 text-emerald-600 focus:ring-0">
                            <div>
                                <div class="font-bold text-slate-800">ধারাবাহিক (রোল)</div>
                                <div class="text-[10px] text-slate-500">শ্রেণি ও রোল নম্বর অনুযায়ী পরপর আসন বণ্টন করবে।</div>
                            </div>
                        </label>
                        <label class="border border-slate-200 rounded-xl p-3 cursor-pointer hover:bg-emerald-50/50 flex items-start gap-2">
                            <input type="radio" name="allocation_mode" value="random" class="mt-0.5 text-emerald-600 focus:ring-0">
                            <div>
                                <div class="font-bold text-slate-800">র‍্যান্ডম (লটারি)</div>
                                <div class="text-[10px] text-slate-500">সকল শিক্ষার্থীকে এলোমেলোভাবে আসন বণ্টন করবে।</div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Class & Roll Filters -->
                <div class="bg-indigo-50/50 border border-indigo-100 rounded-2xl p-4 space-y-3">
                    <div class="font-bold text-indigo-900">কোন শ্রেণির শিক্ষার্থীরা এই কক্ষে বসবে?</div>
                    @if($classes->isEmpty())
                        <div class="text-slate-500">কোনো শ্রেণি পাওয়া যায়নি।</div>
                    @else
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            @foreach($classes as $cls)
                            <label class="flex items-center gap-2 bg-white border border-indigo-100 rounded-xl px-3 py-2 cursor-pointer hover:border-indigo-300">
                                <input type="checkbox" name="class_ids[]" value="{{ $cls->id }}" class="rounded text-indigo-600 focus:ring-0">
                                <span class="font-bold text-slate-800 truncate">{{ $cls->name }}</span>
                            </label>
                            @endforeach
                        </div>
                    @endif
                    <p class="text-[10px] text-slate-500">কোনো শ্রেণি না টিক দিলে সক্রিয় শিক্ষাবর্ষের সকল শ্রেণির শিক্ষার্থী অন্তর্ভুক্ত হবে।</p>

                    <div class="grid grid-cols-2 gap-3 pt-1">
                        <div>
                            <label class="block text-slate-600 font-bold mb-1">রোল থেকে (ঐচ্ছিক)</label>
                            <input type="number" name="roll_from" min="1" placeholder="যেমন: 1"
                                   class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 font-mono focus:outline-none focus:border-indigo-500">
                        </div>
                        <div>
                            <label class="block text-slate-600 font-bold mb-1">রোল পর্যন্ত (ঐচ্ছিক)</label>
                            <input type="number" name="roll_to" min="1" placeholder="যেমন: 50"
                                   class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 font-mono focus:outline-none focus:border-indigo-500">
                        </div>
                    </div>

                    <label class="flex items-center gap-2 pt-1 cursor-pointer">
                        <input type="checkbox" name="exclude_already_seated" value="1" checked class="rounded text-emerald-600 focus:ring-0">
                        <span class="font-bold text-slate-700">একই পরীক্ষার অন্য কক্ষে ইতোমধ্যে বসা শিক্ষার্থীদের বাদ দিন</span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="createModal = false" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">
                        বাতিল
                    </button>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-sm">
                        সিট প্ল্যান তৈরি করুন
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Create Exam Room -->
    <div x-show="roomModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4" style="display: none;">
        <div @click.away="roomModal = false" class="bg-white rounded-3xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="font-extrabold text-slate-900 text-base flex items-center gap-2">
                    <i class="fa-solid fa-door-open text-indigo-600"></i>
                    <span>নতুন পরীক্ষার হল / কক্ষ যোগ করুন</span>
                </h3>
                <button type="button" @click="roomModal = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form action="{{ route('institution.seat-plans.rooms.store') }}" method="POST" class="p-6 space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">কক্ষ নম্বর / নাম <span class="text-rose-500">*</span></label>
                    <input type="text" name="room_number" required placeholder="যেমন: রুম ২০২"
                           class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ভবন / ফ্লোর (ঐচ্ছিক)</label>
                    <input type="text" name="building" placeholder="যেমন: একাডেমিক ভবন - ২য় তলা"
                           class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-indigo-500">
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">সারি</label>
                        <input type="number" name="rows_count" x-model="roomRows" min="1" max="20" required
                               class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">কলাম</label>
                        <input type="number" name="columns_count" x-model="roomCols" min="1" max="10" required
                               class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">আসন/বেঞ্চ</label>
                        <input type="number" name="seats_per_bench" x-model="roomSeats" min="1" max="4" required
                               class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-mono">
                    </div>
                </div>

                <div class="bg-indigo-50 border border-indigo-100 rounded-xl px-3.5 py-2.5 font-bold text-indigo-800 flex items-center justify-between">
                    <span>হলের মোট আসন ক্ষমতা:</span>
                    <span class="text-sm font-mono"><span x-text="roomCapacity()"></span> টি</span>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="roomModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    @if($selectedPlan)
    <!-- Modal 3: Regenerate Selected Seat Plan -->
    <div x-show="regenerateModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4" style="display: none;">
        <div @click.away="regenerateModal = false" class="bg-white rounded-3xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="font-extrabold text-slate-900 text-base flex items-center gap-2">
                    <i class="fa-solid fa-arrows-rotate text-amber-500"></i>
                    <span>আসন পুনর্বিন্যাস — {{ $selectedPlan->room_name }}</span>
                </h3>
                <button type="button" @click="regenerateModal = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form action="{{ route('institution.seat-plans.regenerate', $selectedPlan) }}" method="POST" class="p-6 space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">বণ্টন পদ্ধতি</label>
                    <select name="allocation_mode" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 font-medium">
                        <option value="alternate_class" {{ $selectedPlan->allocation_mode === 'alternate_class' ? 'selected' : '' }}>বিকল্প (পাশাপাশি ভিন্ন শ্রেণি)</option>
                        <option value="sequential" {{ $selectedPlan->allocation_mode === 'sequential' ? 'selected' : '' }}>ধারাবাহিক (রোল অনুযায়ী)</option>
                        <option value="random" {{ $selectedPlan->allocation_mode === 'random' ? 'selected' : '' }}>র‍্যান্ডম (লটারি)</option>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">শ্রেণি নির্বাচন (ঐচ্ছিক)</label>
                    <div class="grid grid-cols-2 gap-2 max-h-40 overflow-y-auto">
                        @foreach($classes as $cls)
                        <label class="flex items-center gap-2 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 cursor-pointer">
                            <input type="checkbox" name="class_ids[]" value="{{ $cls->id }}" class="rounded text-amber-600 focus:ring-0">
                            <span class="font-bold text-slate-800 truncate">{{ $cls->name }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-600 font-bold mb-1">রোল থেকে</label>
                        <input type="number" name="roll_from" min="1" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-mono">
                    </div>
                    <div>
                        <label class="block text-slate-600 font-bold mb-1">রোল পর্যন্ত</label>
                        <input type="number" name="roll_to" min="1" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-mono">
                    </div>
                </div>

                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="exclude_already_seated" value="1" checked class="rounded text-emerald-600 focus:ring-0">
                    <span class="font-bold text-slate-700">অন্য কক্ষে বসা শিক্ষার্থীদের বাদ দিন</span>
                </label>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="regenerateModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-bold">পুনর্বিন্যাস করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 4: Manual Seat Assignment -->
    <div x-show="assignModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4" style="display: none;">
        <div @click.away="assignModal = false" class="bg-white rounded-3xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="font-extrabold text-slate-900 text-base flex items-center gap-2">
                    <i class="fa-solid fa-user-plus text-emerald-600"></i>
                    <span>আসন <span class="font-mono text-emerald-700" x-text="assignSeatCode"></span>-এ শিক্ষার্থী বসান</span>
                </h3>
                <button type="button" @click="assignModal = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form action="{{ route('institution.seat-plans.assign-seat', $selectedPlan) }}" method="POST" class="p-6 space-y-4 text-xs">
                @csrf
                <input type="hidden" name="row_no" :value="assignRow">
                <input type="hidden" name="col_no" :value="assignCol">
                <input type="hidden" name="seat_index" :value="assignSeatIndex">

                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">শিক্ষার্থী নির্বাচন করুন</label>
                    @if($unassignedStudents->isEmpty())
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-500">
                        এই কক্ষে বরাদ্দের জন্য অবশিষ্ট কোনো শিক্ষার্থী পাওয়া যায়নি।
                    </div>
                    @else
                    <select name="student_id" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                        <option value="">-- শিক্ষার্থী বাছাই করুন --</option>
                        @foreach($unassignedStudents as $stu)
                        <option value="{{ $stu->id }}">
                            {{ $stu->name }} — {{ $stu->academicClass?->name ?? '' }} (রোল: {{ $stu->roll_number ?? 'N/A' }})
                        </option>
                        @endforeach
                    </select>
                    @endif
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="assignModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">বাতিল</button>
                    @if($unassignedStudents->isNotEmpty())
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">আসন নিশ্চিত করুন</button>
                    @endif
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
