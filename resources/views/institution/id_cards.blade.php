@extends('layouts.institution')

@section('page_title', 'শিক্ষার্থী ও শিক্ষক আইডি কার্ড')

@section('content')
@php
    $classesPayload = $classes->map(fn ($c) => [
        'id' => $c->id,
        'name' => $c->name,
        'sections' => $c->sections->map(fn ($s) => [
            'id' => $s->id,
            'name' => $s->name,
        ])->values(),
    ])->values();

    $studentIdsOnPage = $students->pluck('id')->values();
    $teacherIdsOnPage = $teachers->pluck('id')->values();
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($tab),
    classesData: @js($classesPayload),
    filterClassId: @js((string) ($selectedClassId ?? '')),
    filterSectionId: @js((string) ($selectedSectionId ?? '')),
    searchQuery: @js($search),

    template: @js($template),
    orientation: @js($orientation),
    showBack: true,
    validUntil: @js($validUntil),
    principalLabel: @js($principalLabel),

    studentIdsOnPage: @js($studentIdsOnPage),
    teacherIdsOnPage: @js($teacherIdsOnPage),
    selectedStudentIds: [],
    selectedTeacherIds: [],

    themeConfig: {
        classic_emerald: {
            name: 'এমেরাল্ড ক্লাসিক',
            header: 'from-emerald-700 via-emerald-600 to-teal-600',
            badge: 'bg-emerald-100 text-emerald-800',
            accent: 'border-emerald-600',
            pill: 'bg-emerald-600',
        },
        modern_indigo: {
            name: 'মডার্ন ইন্ডিগো',
            header: 'from-indigo-700 via-indigo-600 to-blue-600',
            badge: 'bg-indigo-100 text-indigo-800',
            accent: 'border-indigo-600',
            pill: 'bg-indigo-600',
        },
        royal_teal: {
            name: 'রয়্যাল টিল',
            header: 'from-slate-800 via-teal-700 to-cyan-700',
            badge: 'bg-teal-100 text-teal-800',
            accent: 'border-teal-600',
            pill: 'bg-teal-600',
        },
        crimson_gold: {
            name: 'ক্রিমসন গোল্ড',
            header: 'from-rose-700 via-red-700 to-amber-600',
            badge: 'bg-rose-100 text-rose-800',
            accent: 'border-rose-700',
            pill: 'bg-rose-700',
        },
    },

    currentTheme() {
        return this.themeConfig[this.template] || this.themeConfig.classic_emerald;
    },

    sectionsFor(classId) {
        if (!classId) return [];
        const found = this.classesData.find(c => String(c.id) === String(classId));
        return found ? found.sections : [];
    },

    currentSelectedIds() {
        return this.activeTab === 'teacher' ? this.selectedTeacherIds : this.selectedStudentIds;
    },

    toggleSelectAll() {
        if (this.activeTab === 'teacher') {
            if (this.selectedTeacherIds.length === this.teacherIdsOnPage.length) {
                this.selectedTeacherIds = [];
            } else {
                this.selectedTeacherIds = [...this.teacherIdsOnPage];
            }
        } else {
            if (this.selectedStudentIds.length === this.studentIdsOnPage.length) {
                this.selectedStudentIds = [];
            } else {
                this.selectedStudentIds = [...this.studentIdsOnPage];
            }
        }
    },

    buildPrintUrl(ids = null) {
        const params = new URLSearchParams();
        params.set('type', this.activeTab);
        params.set('template', this.template);
        params.set('orientation', this.orientation);
        params.set('show_back', this.showBack ? '1' : '0');
        params.set('valid_until', this.validUntil);
        params.set('principal_label', this.principalLabel);

        if (Array.isArray(ids) && ids.length > 0) {
            ids.forEach(id => params.append('ids[]', id));
        } else {
            if (this.activeTab === 'student') {
                if (this.filterClassId) params.set('class_id', this.filterClassId);
                if (this.filterSectionId) params.set('section_id', this.filterSectionId);
            }
            if (this.searchQuery) params.set('search', this.searchQuery);
        }

        return '{{ route('institution.id-cards.print') }}?' + params.toString();
    }
}">
    <!-- Header -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-sm space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight flex items-center gap-3">
                    <span class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-600 to-indigo-600 text-white flex items-center justify-center text-lg shadow-md shadow-emerald-500/20">
                        <i class="fa-solid fa-id-card"></i>
                    </span>
                    <span>স্মার্ট আইডি কার্ড জেনারেটর ও প্রিন্ট</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1.5">
                    শিক্ষার্থী ও শিক্ষকদের জন্য QR কোডযুক্ত প্রফেশনাল আইডি কার্ড ডিজাইন, প্রিভিউ এবং A4 / PVC কার্ডে প্রিন্ট করুন।
                </p>
            </div>

            @if(isset($allAcademicYears) && $allAcademicYears->isNotEmpty())
            <div class="flex items-center gap-1.5 flex-wrap bg-slate-100 p-1.5 rounded-2xl border border-slate-200 self-start lg:self-center">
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
        </div>

        <!-- Tabs -->
        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
            <div class="inline-flex p-1 bg-slate-100 rounded-2xl border border-slate-200 gap-1">
                <button type="button"
                        @click="activeTab = 'student'"
                        :class="activeTab === 'student' ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white'"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-2">
                    <i class="fa-solid fa-user-graduate"></i>
                    <span>শিক্ষার্থী আইডি কার্ড</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono"
                          :class="activeTab === 'student' ? 'bg-emerald-700 text-white' : 'bg-slate-200 text-slate-700'">
                        {{ $idCardStats['students'] }}
                    </span>
                </button>

                <button type="button"
                        @click="activeTab = 'teacher'"
                        :class="activeTab === 'teacher' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white'"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-2">
                    <i class="fa-solid fa-chalkboard-user"></i>
                    <span>শিক্ষক ও স্টাফ আইডি কার্ড</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono"
                          :class="activeTab === 'teacher' ? 'bg-indigo-700 text-white' : 'bg-slate-200 text-slate-700'">
                        {{ $idCardStats['teachers'] }}
                    </span>
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                <a x-show="currentSelectedIds().length > 0"
                   :href="buildPrintUrl(currentSelectedIds())"
                   target="_blank"
                   class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-bold transition shadow-sm flex items-center gap-1.5"
                   style="display: none;">
                    <i class="fa-solid fa-print"></i>
                    <span>নির্বাচিত প্রিন্ট (<span x-text="currentSelectedIds().length"></span> টি)</span>
                </a>

                <a :href="buildPrintUrl()"
                   target="_blank"
                   class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold transition shadow-sm flex items-center gap-1.5">
                    <i class="fa-solid fa-print"></i>
                    <span>ফিল্টার করা সকল কার্ড প্রিন্ট</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Card Designer Options + Filter Bar -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Designer Controls -->
        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm lg:col-span-5 space-y-3 text-xs">
            <h3 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                <i class="fa-solid fa-palette text-emerald-600"></i>
                <span>আইডি কার্ড ডিজাইন সেটিংস</span>
            </h3>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-slate-600 font-bold mb-1">কালার থিম</label>
                    <select x-model="template" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-medium focus:outline-none focus:border-emerald-500">
                        <option value="classic_emerald">এমেরাল্ড ক্লাসিক</option>
                        <option value="modern_indigo">মডার্ন ইন্ডিগো</option>
                        <option value="royal_teal">রয়্যাল টিল</option>
                        <option value="crimson_gold">ক্রিমসন গোল্ড</option>
                    </select>
                </div>

                <div>
                    <label class="block text-slate-600 font-bold mb-1">কার্ড লেআউট</label>
                    <select x-model="orientation" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-medium focus:outline-none focus:border-emerald-500">
                        <option value="portrait">লম্বালম্বি (Portrait)</option>
                        <option value="landscape">আড়াআড়ি (Landscape)</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-slate-600 font-bold mb-1">মেয়াদোত্তীর্ণ তারিখ</label>
                    <input type="text" x-model="validUntil" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-emerald-500">
                </div>

                <div>
                    <label class="block text-slate-600 font-bold mb-1">স্বাক্ষরকারীর পদবী</label>
                    <input type="text" x-model="principalLabel" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-emerald-500">
                </div>
            </div>

            <label class="flex items-center gap-2 p-2.5 bg-slate-50 border border-slate-200 rounded-xl cursor-pointer">
                <input type="checkbox" x-model="showBack" class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                <span class="font-bold text-slate-700">প্রিন্ট শিটে পিছনের অংশ (Back Side) যুক্ত করুন</span>
            </label>
        </div>

        <!-- Filter Form -->
        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm lg:col-span-7 space-y-3 text-xs">
            <h3 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                <i class="fa-solid fa-filter text-indigo-600"></i>
                <span>তালিকা ফিল্টার ও নির্বাচন</span>
            </h3>

            <form method="GET" action="{{ route('institution.id-cards') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                <input type="hidden" name="tab" :value="activeTab">
                <input type="hidden" name="template" :value="template">
                <input type="hidden" name="orientation" :value="orientation">

                <div x-show="activeTab === 'student'">
                    <label class="block text-slate-600 font-bold mb-1">শ্রেণি (Class)</label>
                    <select name="class_id" x-model="filterClassId" @change="filterSectionId = ''" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-medium focus:outline-none focus:border-emerald-500">
                        <option value="">সকল শ্রেণি</option>
                        @foreach($classes as $cls)
                        <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="activeTab === 'student'">
                    <label class="block text-slate-600 font-bold mb-1">শাখা (Section)</label>
                    <select name="section_id" x-model="filterSectionId" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-medium focus:outline-none focus:border-emerald-500">
                        <option value="">সকল শাখা</option>
                        <template x-for="sec in sectionsFor(filterClassId)" :key="sec.id">
                            <option :value="sec.id" x-text="sec.name" :selected="String(sec.id) === String(filterSectionId)"></option>
                        </template>
                    </select>
                </div>

                <div :class="activeTab === 'teacher' ? 'sm:col-span-2' : ''">
                    <label class="block text-slate-600 font-bold mb-1">অনুসন্ধান (নাম / রোল / আইডি)</label>
                    <input type="text" name="search" x-model="searchQuery" placeholder="নাম বা রোল/আইডি লিখুন..." class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-emerald-500">
                </div>

                <div class="sm:col-span-3 flex flex-wrap items-center justify-between gap-2 pt-1">
                    <div class="flex items-center gap-2">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold transition flex items-center gap-1.5">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <span>ফিল্টার করুন</span>
                        </button>
                        <a :href="'{{ route('institution.id-cards') }}?tab=' + activeTab" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition">
                            রিসেট
                        </a>
                    </div>

                    <button type="button" @click="toggleSelectAll()" class="px-3.5 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-bold transition flex items-center gap-1.5">
                        <i class="fa-solid fa-check-double"></i>
                        <span>এই পেজের সব নির্বাচন / বাতিল</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- STUDENT ID CARDS GRID PREVIEW                                  -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'student'" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
            @forelse($students as $student)
            @php
                $qrPayload = $student->admission_number ?: ('STU-' . $student->id);
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col justify-between transition hover:shadow-md"
                 :class="selectedStudentIds.includes({{ $student->id }}) ? 'ring-2 ring-emerald-500' : ''">
                <!-- Card Top Header -->
                <div class="bg-gradient-to-r p-3.5 text-white relative" :class="currentTheme().header">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-[11px] font-extrabold leading-tight truncate">{{ $institution->name }}</div>
                            <div class="text-[10px] text-white/80 font-mono">EIIN: {{ $institution->eiin ?? 'N/A' }}</div>
                        </div>
                        <input type="checkbox"
                               value="{{ $student->id }}"
                               x-model.number="selectedStudentIds"
                               class="w-4 h-4 rounded border-white/50 text-emerald-600 focus:ring-0 cursor-pointer shrink-0">
                    </div>
                    <div class="mt-2 inline-block px-2 py-0.5 rounded-md bg-white/20 text-[9px] font-extrabold uppercase tracking-wider">
                        STUDENT IDENTITY CARD
                    </div>
                </div>

                <!-- Card Body -->
                <div class="p-4 space-y-3 text-xs flex-1">
                    <div class="flex items-center gap-3">
                        <div class="w-14 h-16 rounded-xl bg-slate-100 border-2 flex flex-col items-center justify-center font-extrabold text-slate-700 text-lg shrink-0" :class="currentTheme().accent">
                            @if($student->user?->avatar)
                            <img src="{{ asset('storage/' . $student->user->avatar) }}" alt="{{ $student->name }}" class="w-full h-full object-cover rounded-lg">
                            @else
                            <span>{{ mb_substr($student->name, 0, 1) }}</span>
                            @endif
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="font-extrabold text-slate-900 text-sm leading-tight truncate" title="{{ $student->name }}">{{ $student->name }}</div>
                            <div class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold" :class="currentTheme().badge">
                                {{ $student->academicClass?->name ?? 'শ্রেণি নেই' }}
                                @if($student->section) • {{ $student->section->name }} @endif
                            </div>
                            <div class="text-[11px] text-slate-500 font-mono">রোল: <strong class="text-slate-800">#{{ $student->roll_number ?? 'N/A' }}</strong></div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5 text-[11px] bg-slate-50 p-2.5 rounded-xl border border-slate-100">
                        <div>
                            <span class="text-slate-400 block text-[10px]">আইডি / ভর্তি নং</span>
                            <span class="font-mono font-bold text-slate-800">{{ $student->admission_number }}</span>
                        </div>
                        <div>
                            <span class="text-slate-400 block text-[10px]">রক্তের গ্রুপ</span>
                            <span class="font-bold text-rose-600">{{ $student->blood_group ?? 'N/A' }}</span>
                        </div>
                        <div class="col-span-2">
                            <span class="text-slate-400 block text-[10px]">অভিভাবকের ফোন</span>
                            <span class="font-mono font-semibold text-slate-700">{{ $student->guardian_phone ?? 'N/A' }}</span>
                        </div>
                    </div>

                    <!-- QR + Valid Until -->
                    <div class="flex items-center justify-between gap-2 pt-1">
                        <div class="text-[10px] text-slate-500 space-y-0.5">
                            <div>মেয়াদ: <strong class="text-slate-700" x-text="validUntil"></strong></div>
                            <div class="text-[9px] text-slate-400" x-text="principalLabel"></div>
                        </div>
                        <div class="p-1 bg-white border border-slate-200 rounded-lg shrink-0">
                            <div class="id-qr-box" data-qr="{{ $qrPayload }}" data-size="52"></div>
                        </div>
                    </div>
                </div>

                <!-- Card Footer Action -->
                <div class="px-4 py-2.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400 font-mono">{{ $activeYear?->name ?? date('Y') }}</span>
                    <a :href="buildPrintUrl([{{ $student->id }}])" target="_blank" class="font-bold text-emerald-700 hover:text-emerald-800 flex items-center gap-1">
                        <i class="fa-solid fa-print"></i>
                        <span>একক প্রিন্ট</span>
                    </a>
                </div>
            </div>
            @empty
            <div class="col-span-full bg-white rounded-2xl border border-dashed border-slate-300 p-12 text-center text-xs text-slate-500 space-y-2">
                <i class="fa-solid fa-id-card-clip text-3xl text-slate-300"></i>
                <div class="font-bold text-slate-700">কোনো শিক্ষার্থী পাওয়া যায়নি</div>
                <div>অন্য শ্রেণি বা শিক্ষাবর্ষ নির্বাচন করে চেষ্টা করুন।</div>
            </div>
            @endforelse
        </div>

        @if($students->hasPages())
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            {{ $students->links() }}
        </div>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- TEACHER ID CARDS GRID PREVIEW                                  -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'teacher'" class="space-y-4" style="display: none;">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
            @forelse($teachers as $teacher)
            @php
                $qrPayload = $teacher->employee_id ?: ('TCH-' . $teacher->id);
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col justify-between transition hover:shadow-md"
                 :class="selectedTeacherIds.includes({{ $teacher->id }}) ? 'ring-2 ring-indigo-500' : ''">
                <div class="bg-gradient-to-r p-3.5 text-white relative" :class="currentTheme().header">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-[11px] font-extrabold leading-tight truncate">{{ $institution->name }}</div>
                            <div class="text-[10px] text-white/80 font-mono">EIIN: {{ $institution->eiin ?? 'N/A' }}</div>
                        </div>
                        <input type="checkbox"
                               value="{{ $teacher->id }}"
                               x-model.number="selectedTeacherIds"
                               class="w-4 h-4 rounded border-white/50 text-indigo-600 focus:ring-0 cursor-pointer shrink-0">
                    </div>
                    <div class="mt-2 inline-block px-2 py-0.5 rounded-md bg-white/20 text-[9px] font-extrabold uppercase tracking-wider">
                        FACULTY &amp; STAFF ID CARD
                    </div>
                </div>

                <div class="p-4 space-y-3 text-xs flex-1">
                    <div class="flex items-center gap-3">
                        <div class="w-14 h-16 rounded-xl bg-slate-100 border-2 flex flex-col items-center justify-center font-extrabold text-slate-700 text-lg shrink-0" :class="currentTheme().accent">
                            @if($teacher->user?->avatar)
                            <img src="{{ asset('storage/' . $teacher->user->avatar) }}" alt="{{ $teacher->name }}" class="w-full h-full object-cover rounded-lg">
                            @else
                            <span>{{ mb_substr($teacher->name, 0, 1) }}</span>
                            @endif
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="font-extrabold text-slate-900 text-sm leading-tight truncate" title="{{ $teacher->name }}">{{ $teacher->name }}</div>
                            <div class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold" :class="currentTheme().badge">
                                {{ $teacher->designation ?? 'শিক্ষক' }}
                            </div>
                            <div class="text-[11px] text-slate-500 truncate">{{ $teacher->department ?? 'সাধারণ বিভাগ' }}</div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5 text-[11px] bg-slate-50 p-2.5 rounded-xl border border-slate-100">
                        <div>
                            <span class="text-slate-400 block text-[10px]">আইডি নং</span>
                            <span class="font-mono font-bold text-slate-800">{{ $teacher->employee_id ?? ('EMP-' . $teacher->id) }}</span>
                        </div>
                        <div>
                            <span class="text-slate-400 block text-[10px]">যোগদান</span>
                            <span class="font-mono font-semibold text-slate-700">{{ $teacher->joining_date?->format('d/m/Y') ?? 'N/A' }}</span>
                        </div>
                        <div class="col-span-2">
                            <span class="text-slate-400 block text-[10px]">মোবাইল নম্বর</span>
                            <span class="font-mono font-semibold text-slate-700">{{ $teacher->phone ?? 'N/A' }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-1">
                        <div class="text-[10px] text-slate-500 space-y-0.5">
                            <div>মেয়াদ: <strong class="text-slate-700" x-text="validUntil"></strong></div>
                            <div class="text-[9px] text-slate-400" x-text="principalLabel"></div>
                        </div>
                        <div class="p-1 bg-white border border-slate-200 rounded-lg shrink-0">
                            <div class="id-qr-box" data-qr="{{ $qrPayload }}" data-size="52"></div>
                        </div>
                    </div>
                </div>

                <div class="px-4 py-2.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400 font-mono">{{ $teacher->qualification ?? 'শিক্ষক প্যানেল' }}</span>
                    <a :href="buildPrintUrl([{{ $teacher->id }}])" target="_blank" class="font-bold text-indigo-700 hover:text-indigo-800 flex items-center gap-1">
                        <i class="fa-solid fa-print"></i>
                        <span>একক প্রিন্ট</span>
                    </a>
                </div>
            </div>
            @empty
            <div class="col-span-full bg-white rounded-2xl border border-dashed border-slate-300 p-12 text-center text-xs text-slate-500 space-y-2">
                <i class="fa-solid fa-chalkboard-user text-3xl text-slate-300"></i>
                <div class="font-bold text-slate-700">কোনো শিক্ষক পাওয়া যায়নি</div>
            </div>
            @endforelse
        </div>

        @if($teachers->hasPages())
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            {{ $teachers->links() }}
        </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (typeof QRCode === 'undefined') return;
        document.querySelectorAll('.id-qr-box').forEach((el) => {
            const text = el.dataset.qr || 'ESHIKKHA';
            const size = parseInt(el.dataset.size || '52', 10);
            new QRCode(el, {
                text: text,
                width: size,
                height: size,
                colorDark: '#0f172a',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M,
            });
        });
    });
</script>
@endpush
