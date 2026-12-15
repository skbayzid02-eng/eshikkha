@extends('layouts.institution')

@section('page_title', 'হোমওয়ার্ক ও দৈনিক ক্লাস ডায়েরি')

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

    $subjectsPayload = $subjects->map(fn ($s) => [
        'id' => $s->id,
        'name' => $s->name,
        'academic_class_id' => $s->academic_class_id,
    ])->values();

    $themeStyles = [
        'indigo' => ['border' => 'border-l-indigo-500', 'badge' => 'bg-indigo-100 text-indigo-800', 'dot' => 'bg-indigo-500'],
        'emerald' => ['border' => 'border-l-emerald-500', 'badge' => 'bg-emerald-100 text-emerald-800', 'dot' => 'bg-emerald-500'],
        'amber' => ['border' => 'border-l-amber-500', 'badge' => 'bg-amber-100 text-amber-800', 'dot' => 'bg-amber-500'],
        'rose' => ['border' => 'border-l-rose-500', 'badge' => 'bg-rose-100 text-rose-800', 'dot' => 'bg-rose-500'],
        'blue' => ['border' => 'border-l-blue-500', 'badge' => 'bg-blue-100 text-blue-800', 'dot' => 'bg-blue-500'],
        'orange' => ['border' => 'border-l-orange-500', 'badge' => 'bg-orange-100 text-orange-800', 'dot' => 'bg-orange-500'],
        'teal' => ['border' => 'border-l-teal-500', 'badge' => 'bg-teal-100 text-teal-800', 'dot' => 'bg-teal-500'],
    ];
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($tab),
    classesData: @js($classesPayload),
    subjectsData: @js($subjectsPayload),

    filterClassId: @js((string) ($selectedClassId ?? '')),
    filterSectionId: @js((string) ($selectedSectionId ?? '')),

    hwClassId: @js((string) old('academic_class_id', $selectedClassId ?? ($classes->first()?->id ?? ''))),
    hwSectionId: @js((string) old('section_id', '')),
    hwColorTheme: @js(old('color_theme', 'indigo')),

    diaryClassId: @js((string) old('academic_class_id', $selectedClassId ?? ($classes->first()?->id ?? ''))),
    diarySectionId: @js((string) old('section_id', '')),
    diarySubjectId: @js((string) old('subject_id', '')),
    diarySubjectName: @js(old('subject_name', '')),
    diaryConducted: @js((string) old('class_conducted', '1')),

    sectionsFor(classId) {
        if (!classId) return [];
        const found = this.classesData.find(c => String(c.id) === String(classId));
        return found ? found.sections : [];
    },

    subjectsForDiary() {
        if (!this.diaryClassId) return this.subjectsData;
        const filtered = this.subjectsData.filter(s => !s.academic_class_id || String(s.academic_class_id) === String(this.diaryClassId));
        return filtered.length ? filtered : this.subjectsData;
    },

    onDiarySubjectChange() {
        if (!this.diarySubjectId) return;
        const found = this.subjectsData.find(s => String(s.id) === String(this.diarySubjectId));
        if (found) {
            this.diarySubjectName = found.name;
        }
    }
}">
    @if(session('error'))
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl flex items-center gap-3 text-xs font-semibold">
        <i class="fa-solid fa-circle-exclamation text-base text-rose-600"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-xs space-y-1">
        <div class="font-bold flex items-center gap-2">
            <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
            <span>অনুগ্রহ করে নিচের তথ্যগুলো সঠিকভাবে পূরণ করুন:</span>
        </div>
        <ul class="list-disc list-inside pl-5 space-y-0.5">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Page Header -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-sm space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight flex items-center gap-3">
                    <span class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-600 to-teal-600 text-white flex items-center justify-center text-lg shadow-md shadow-emerald-500/20">
                        <i class="fa-solid fa-book-open-reader"></i>
                    </span>
                    <span>হোমওয়ার্ক ও দৈনিক ক্লাস ডায়েরি</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1.5">
                    শ্রেণি ও শাখা অনুযায়ী বাড়ির কাজ (Homework) প্রদান এবং প্রতিদিন কী পড়ানো হয়েছে তার ক্লাস ডায়েরি সংরক্ষণ করুন — যা সরাসরি শিক্ষার্থী ও অভিভাবক অ্যাপে পৌঁছে যাবে।
                </p>
            </div>

            <!-- Academic Year Quick Switcher -->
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

        <!-- Main Tab Navigation -->
        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
            <div class="inline-flex p-1 bg-slate-100 rounded-2xl border border-slate-200 gap-1">
                <button type="button"
                        @click="activeTab = 'homework'"
                        :class="activeTab === 'homework' ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white'"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-2">
                    <i class="fa-solid fa-pen-to-square"></i>
                    <span>হোমওয়ার্ক (Homework)</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono"
                          :class="activeTab === 'homework' ? 'bg-emerald-700 text-white' : 'bg-slate-200 text-slate-700'">
                        {{ $homeworkStats['total'] }}
                    </span>
                </button>

                <button type="button"
                        @click="activeTab = 'diary'"
                        :class="activeTab === 'diary' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white'"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-2">
                    <i class="fa-solid fa-book-journal-whills"></i>
                    <span>দৈনিক ডায়েরি (Class Diary)</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono"
                          :class="activeTab === 'diary' ? 'bg-indigo-700 text-white' : 'bg-slate-200 text-slate-700'">
                        {{ $diaryStats['total'] }}
                    </span>
                </button>
            </div>

            <div class="text-xs text-slate-500 flex items-center gap-2">
                <i class="fa-solid fa-mobile-screen-button text-emerald-600"></i>
                <span>শিক্ষার্থী ও অভিভাবক অ্যাপে লাইভ সিঙ্ক সক্রিয়</span>
            </div>
        </div>
    </div>

    <!-- Summary Metrics (Homework) -->
    <div x-show="activeTab === 'homework'" class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500">মোট হোমওয়ার্ক</span>
                <span class="w-9 h-9 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center">
                    <i class="fa-solid fa-layer-group"></i>
                </span>
            </div>
            <div class="text-2xl font-extrabold text-slate-900 font-mono">{{ $homeworkStats['total'] }}</div>
        </div>

        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500">চলমান (Pending)</span>
                <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                    <i class="fa-solid fa-hourglass-half"></i>
                </span>
            </div>
            <div class="text-2xl font-extrabold text-amber-600 font-mono">{{ $homeworkStats['pending'] }}</div>
        </div>

        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500">সম্পন্ন / জমা</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <i class="fa-solid fa-circle-check"></i>
                </span>
            </div>
            <div class="text-2xl font-extrabold text-emerald-600 font-mono">{{ $homeworkStats['submitted'] }}</div>
        </div>

        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500">মেয়াদোত্তীর্ণ</span>
                <span class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center">
                    <i class="fa-solid fa-clock"></i>
                </span>
            </div>
            <div class="text-2xl font-extrabold text-rose-600 font-mono">{{ $homeworkStats['overdue'] }}</div>
        </div>
    </div>

    <!-- Summary Metrics (Diary) -->
    <div x-show="activeTab === 'diary'" class="grid grid-cols-2 lg:grid-cols-4 gap-4" style="display: none;">
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500">মোট ডায়েরি এন্ট্রি</span>
                <span class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                    <i class="fa-solid fa-book"></i>
                </span>
            </div>
            <div class="text-2xl font-extrabold text-slate-900 font-mono">{{ $diaryStats['total'] }}</div>
        </div>

        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500">আজকের ডায়েরি</span>
                <span class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                    <i class="fa-solid fa-calendar-day"></i>
                </span>
            </div>
            <div class="text-2xl font-extrabold text-blue-600 font-mono">{{ $diaryStats['today'] }}</div>
        </div>

        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500">ক্লাস অনুষ্ঠিত</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <i class="fa-solid fa-chalkboard-user"></i>
                </span>
            </div>
            <div class="text-2xl font-extrabold text-emerald-600 font-mono">{{ $diaryStats['conducted'] }}</div>
        </div>

        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500">ক্লাস বাতিল</span>
                <span class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center">
                    <i class="fa-solid fa-ban"></i>
                </span>
            </div>
            <div class="text-2xl font-extrabold text-rose-600 font-mono">{{ $diaryStats['cancelled'] }}</div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
        <form method="GET" action="{{ route('institution.homework-diary') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs items-end">
            <input type="hidden" name="tab" :value="activeTab">

            <div>
                <label class="block text-slate-600 font-bold mb-1">শ্রেণি অনুযায়ী ফিল্টার</label>
                <select name="class_id" x-model="filterClassId" @change="filterSectionId = ''" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 font-medium focus:outline-none focus:border-emerald-500">
                    <option value="">সকল শ্রেণি</option>
                    @foreach($classes as $cls)
                    <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-slate-600 font-bold mb-1">শাখা অনুযায়ী ফিল্টার</label>
                <select name="section_id" x-model="filterSectionId" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 font-medium focus:outline-none focus:border-emerald-500">
                    <option value="">সকল শাখা</option>
                    <template x-for="sec in sectionsFor(filterClassId)" :key="sec.id">
                        <option :value="sec.id" x-text="sec.name" :selected="String(sec.id) === String(filterSectionId)"></option>
                    </template>
                </select>
            </div>

            <div x-show="activeTab === 'homework'">
                <label class="block text-slate-600 font-bold mb-1">অবস্থা (Status)</label>
                <select name="status" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 font-medium focus:outline-none focus:border-emerald-500">
                    <option value="all" {{ $selectedStatus === 'all' ? 'selected' : '' }}>সকল অবস্থা</option>
                    <option value="pending" {{ $selectedStatus === 'pending' ? 'selected' : '' }}>চলমান (Pending)</option>
                    <option value="submitted" {{ $selectedStatus === 'submitted' ? 'selected' : '' }}>সম্পন্ন / জমা</option>
                    <option value="overdue" {{ $selectedStatus === 'overdue' ? 'selected' : '' }}>মেয়াদোত্তীর্ণ</option>
                </select>
            </div>

            <div x-show="activeTab === 'diary'" style="display: none;">
                <label class="block text-slate-600 font-bold mb-1">তারিখ (Diary Date)</label>
                <input type="date" name="date" value="{{ $selectedDate }}" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 font-medium focus:outline-none focus:border-indigo-500">
            </div>

            <div>
                <label class="block text-slate-600 font-bold mb-1">অনুসন্ধান (বিষয় / শিরোনাম)</label>
                <input type="text" name="search" value="{{ $search }}" placeholder="যেমন: গণিত বা অধ্যায় ৩..." class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 focus:outline-none focus:border-emerald-500">
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 bg-slate-800 hover:bg-slate-900 text-white font-bold py-2 px-4 rounded-xl transition flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <span>ফিল্টার</span>
                </button>
                <a :href="'{{ route('institution.homework-diary') }}?tab=' + activeTab" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition" title="রিসেট">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            </div>
        </form>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: HOMEWORK MANAGEMENT                                     -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'homework'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Create Homework Form -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm lg:col-span-1 self-start">
            <h3 class="text-base font-bold text-slate-900 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-plus-circle text-emerald-600"></i>
                <span>নতুন হোমওয়ার্ক যুক্ত করুন</span>
            </h3>

            <form action="{{ route('institution.homework-diary.homework.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">শ্রেণি *</label>
                        <select name="academic_class_id" x-model="hwClassId" @change="hwSectionId = ''" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500 font-medium">
                            <option value="">-- নির্বাচন করুন --</option>
                            @foreach($classes as $cls)
                            <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">শাখা (ঐচ্ছিক)</label>
                        <select name="section_id" x-model="hwSectionId" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500 font-medium">
                            <option value="">সকল শাখা</option>
                            <template x-for="sec in sectionsFor(hwClassId)" :key="sec.id">
                                <option :value="sec.id" x-text="sec.name" :selected="String(sec.id) === String(hwSectionId)"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">বিষয় (Subject) *</label>
                    <input type="text" name="subject" list="institutionSubjectsDatalist" value="{{ old('subject') }}" required placeholder="যেমন: গণিত / English / বিজ্ঞান" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                    <datalist id="institutionSubjectsDatalist">
                        @foreach($subjects as $sub)
                        <option value="{{ $sub->name }}"></option>
                        @endforeach
                    </datalist>
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">হোমওয়ার্কের শিরোনাম *</label>
                    <input type="text" name="title" value="{{ old('title') }}" required placeholder="যেমন: অধ্যায় ৩ এর অনুশীলনী সমাধান" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">বিস্তারিত নির্দেশনা</label>
                    <textarea name="description" rows="3" placeholder="শিক্ষার্থীদের জন্য করণীয় ও পৃষ্ঠা/প্রশ্ন নম্বর উল্লেখ করুন..." class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">{{ old('description') }}</textarea>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">জমা দেওয়ার শেষ তারিখ *</label>
                        <input type="date" name="due_date" value="{{ old('due_date', now()->addDays(2)->toDateString()) }}" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">পূর্ণমান (Marks)</label>
                        <input type="number" name="total_marks" value="{{ old('total_marks', 20) }}" min="1" max="1000" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500 font-mono">
                    </div>
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">দায়িত্বপ্রাপ্ত শিক্ষক</label>
                    <select name="teacher_id" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                        <option value="">-- প্রতিষ্ঠান অ্যাডমিন / ঐচ্ছিক --</option>
                        @foreach($teachers as $teacher)
                        <option value="{{ $teacher->id }}" {{ old('teacher_id') == $teacher->id ? 'selected' : '' }}>
                            {{ $teacher->name }} ({{ $teacher->designation ?? 'শিক্ষক' }})
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1.5">কার্ডের কালার থিম</label>
                    <input type="hidden" name="color_theme" :value="hwColorTheme">
                    <div class="flex items-center gap-2 flex-wrap">
                        @foreach(['indigo' => 'bg-indigo-500', 'emerald' => 'bg-emerald-500', 'blue' => 'bg-blue-500', 'amber' => 'bg-amber-500', 'orange' => 'bg-orange-500', 'teal' => 'bg-teal-500', 'rose' => 'bg-rose-500'] as $themeKey => $bgClass)
                        <button type="button"
                                @click="hwColorTheme = '{{ $themeKey }}'"
                                class="w-7 h-7 rounded-full {{ $bgClass }} transition flex items-center justify-center text-white text-[10px]"
                                :class="hwColorTheme === '{{ $themeKey }}' ? 'ring-2 ring-offset-2 ring-slate-800 scale-110' : 'opacity-75 hover:opacity-100'">
                            <i x-show="hwColorTheme === '{{ $themeKey }}'" class="fa-solid fa-check"></i>
                        </button>
                        @endforeach
                    </div>
                </div>

                <div class="p-3 bg-emerald-50 rounded-xl border border-emerald-200">
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="notify_students" value="1" checked class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                        <span class="font-bold text-emerald-900 text-xs">শিক্ষার্থী ও অভিভাবকদের অ্যাপে নোটিফিকেশন পাঠান</span>
                    </label>
                </div>

                <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-3 rounded-xl transition shadow-md shadow-emerald-600/20 flex items-center justify-center gap-2">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>হোমওয়ার্ক প্রকাশ করুন</span>
                </button>
            </form>
        </div>

        <!-- Homework List -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm lg:col-span-2 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-list-check text-emerald-600"></i>
                    <span>হোমওয়ার্ক তালিকা</span>
                </h3>
                <span class="text-xs text-slate-500 font-mono">মোট {{ $homeworks->total() }} টি</span>
            </div>

            <div class="space-y-3">
                @forelse($homeworks as $hw)
                @php
                    $style = $themeStyles[$hw->color_theme] ?? $themeStyles['indigo'];
                    $isDone = in_array($hw->status, ['submitted', 'completed'], true);
                    $isOverdue = ! $isDone && ($hw->status === 'overdue' || ($hw->due_date && $hw->due_date->lt(\Carbon\Carbon::today())));
                @endphp
                <div class="p-4 rounded-2xl border border-slate-200 border-l-4 {{ $style['border'] }} bg-slate-50/70 hover:bg-white transition space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full {{ $style['badge'] }}">
                                {{ $hw->subject }}
                            </span>
                            <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-slate-200 text-slate-700">
                                {{ $hw->academicClass?->name ?? 'শ্রেণি নেই' }}
                                @if($hw->section)
                                • {{ $hw->section->name }}
                                @endif
                            </span>

                            @if($isDone)
                            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800">
                                <i class="fa-solid fa-check mr-1"></i>সম্পন্ন
                            </span>
                            @elseif($isOverdue)
                            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800">
                                <i class="fa-solid fa-triangle-exclamation mr-1"></i>মেয়াদোত্তীর্ণ
                            </span>
                            @else
                            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800">
                                <i class="fa-solid fa-hourglass-half mr-1"></i>চলমান
                            </span>
                            @endif
                        </div>

                        <div class="text-xs font-mono text-slate-500 flex items-center gap-3">
                            <span>পূর্ণমান: <strong class="text-slate-800">{{ $hw->total_marks ?? 100 }}</strong></span>
                            <span class="{{ $isOverdue ? 'text-rose-600 font-bold' : '' }}">
                                <i class="fa-regular fa-calendar mr-1"></i>{{ $hw->due_date?->format('d M, Y') }}
                            </span>
                        </div>
                    </div>

                    <div>
                        <h4 class="text-sm font-bold text-slate-900">{{ $hw->title }}</h4>
                        @if($hw->description)
                        <p class="text-xs text-slate-600 mt-1 leading-relaxed whitespace-pre-line">{{ $hw->description }}</p>
                        @endif
                    </div>

                    <div class="pt-2 border-t border-slate-200/70 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="text-slate-500 flex items-center gap-1.5">
                            <i class="fa-solid fa-user-tie text-slate-400"></i>
                            <span>শিক্ষক: <strong class="text-slate-700">{{ $hw->teacher?->name ?? 'প্রতিষ্ঠান অ্যাডমিন' }}</strong></span>
                        </div>

                        <div class="flex items-center gap-2">
                            <form action="{{ route('institution.homework-diary.homework.status', $hw->id) }}" method="POST" class="inline">
                                @csrf
                                <input type="hidden" name="status" value="{{ $isDone ? 'pending' : 'submitted' }}">
                                <button type="submit" class="px-2.5 py-1 rounded-lg font-bold transition {{ $isDone ? 'bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200' }}">
                                    <i class="fa-solid {{ $isDone ? 'fa-rotate-left' : 'fa-check-double' }} mr-1"></i>
                                    {{ $isDone ? 'চলমান করুন' : 'সম্পন্ন চিহ্নিত করুন' }}
                                </button>
                            </form>

                            <form action="{{ route('institution.homework-diary.homework.destroy', $hw->id) }}" method="POST" onsubmit="return confirm('এই হোমওয়ার্কটি মুছে ফেলতে চান?');" class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold transition" title="মুছে ফেলুন">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                @empty
                <div class="text-center py-12 text-slate-400 text-xs space-y-2 border border-dashed border-slate-200 rounded-2xl">
                    <i class="fa-solid fa-book-open text-3xl text-slate-300"></i>
                    <div class="font-semibold text-slate-500">কোনো হোমওয়ার্ক পাওয়া যায়নি</div>
                    <div>বাম পাশের ফর্ম ব্যবহার করে শ্রেণি অনুযায়ী নতুন হোমওয়ার্ক যুক্ত করুন।</div>
                </div>
                @endforelse
            </div>

            @if($homeworks->hasPages())
            <div class="pt-3 border-t border-slate-100">
                {{ $homeworks->links() }}
            </div>
            @endif
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: DAILY CLASS DIARY (CLASS REPORT)                        -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'diary'" class="grid grid-cols-1 lg:grid-cols-3 gap-6" style="display: none;">
        <!-- Create Diary Form -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm lg:col-span-1 self-start">
            <h3 class="text-base font-bold text-slate-900 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-feather-pointed text-indigo-600"></i>
                <span>নতুন দৈনিক ডায়েরি লিখুন</span>
            </h3>

            <form action="{{ route('institution.homework-diary.diary.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">তারিখ *</label>
                        <input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-indigo-500">
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">পিরিয়ড নং</label>
                        <input type="number" name="period_number" value="{{ old('period_number') }}" min="1" max="15" placeholder="যেমন: 1" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-indigo-500 font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">শ্রেণি *</label>
                        <select name="academic_class_id" x-model="diaryClassId" @change="diarySectionId = ''" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-indigo-500 font-medium">
                            <option value="">-- নির্বাচন করুন --</option>
                            @foreach($classes as $cls)
                            <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">শাখা (ঐচ্ছিক)</label>
                        <select name="section_id" x-model="diarySectionId" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-indigo-500 font-medium">
                            <option value="">সকল শাখা</option>
                            <template x-for="sec in sectionsFor(diaryClassId)" :key="sec.id">
                                <option :value="sec.id" x-text="sec.name" :selected="String(sec.id) === String(diarySectionId)"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">বিষয় নির্বাচন / লিখুন *</label>
                    <div class="space-y-2">
                        <select name="subject_id" x-model="diarySubjectId" @change="onDiarySubjectChange()" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-indigo-500">
                            <option value="">-- তালিকা থেকে বিষয় বাছাই (ঐচ্ছিক) --</option>
                            <template x-for="sub in subjectsForDiary()" :key="sub.id">
                                <option :value="sub.id" x-text="sub.name" :selected="String(sub.id) === String(diarySubjectId)"></option>
                            </template>
                        </select>
                        <input type="text" name="subject_name" x-model="diarySubjectName" required placeholder="বিষয়ের নাম লিখুন (যেমন: সাধারণ গণিত)" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-indigo-500">
                    </div>
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">পাঠদানকারী শিক্ষক *</label>
                    <select name="teacher_id" {{ $teachers->isNotEmpty() ? 'required' : '' }} class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-indigo-500">
                        <option value="">-- শিক্ষক নির্বাচন করুন --</option>
                        @foreach($teachers as $teacher)
                        <option value="{{ $teacher->id }}" {{ old('teacher_id') == $teacher->id ? 'selected' : '' }}>
                            {{ $teacher->name }} ({{ $teacher->designation ?? 'শিক্ষক' }})
                        </option>
                        @endforeach
                    </select>
                </div>

                <!-- Class Conducted Toggle -->
                <div>
                    <label class="block text-slate-700 font-semibold mb-1.5">ক্লাসের অবস্থা *</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition"
                               :class="diaryConducted === '1' ? 'bg-emerald-50 border-emerald-400 text-emerald-900 font-bold' : 'bg-slate-50 border-slate-200 text-slate-600'">
                            <input type="radio" name="class_conducted" value="1" x-model="diaryConducted" class="text-emerald-600 focus:ring-0">
                            <span>ক্লাস হয়েছে</span>
                        </label>
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition"
                               :class="diaryConducted === '0' ? 'bg-rose-50 border-rose-400 text-rose-900 font-bold' : 'bg-slate-50 border-slate-200 text-slate-600'">
                            <input type="radio" name="class_conducted" value="0" x-model="diaryConducted" class="text-rose-600 focus:ring-0">
                            <span>ক্লাস বাতিল</span>
                        </label>
                    </div>
                </div>

                <!-- Cancellation Reason -->
                <div x-show="diaryConducted === '0'" style="display: none;">
                    <label class="block text-rose-700 font-semibold mb-1">ক্লাস না হওয়ার কারণ *</label>
                    <textarea name="cancellation_reason" rows="2" :required="diaryConducted === '0'" placeholder="কেন ক্লাস অনুষ্ঠিত হয়নি তা উল্লেখ করুন..." class="w-full bg-rose-50/50 border border-rose-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-rose-500">{{ old('cancellation_reason') }}</textarea>
                </div>

                <!-- Topics & Homework Assigned -->
                <div x-show="diaryConducted === '1'" class="space-y-3">
                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">আজকে কী পড়ানো হয়েছে (Topics Covered)</label>
                        <textarea name="topics_covered" rows="3" placeholder="যেমন: অধ্যায় ৩ এর বীজগণিতীয় সূত্র ও উদাহরণ আলোচনা সম্পন্ন।" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-indigo-500">{{ old('topics_covered') }}</textarea>
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">ডায়েরি / বাড়ির কাজ (Homework Assigned)</label>
                        <textarea name="homework_assigned" rows="2" placeholder="যেমন: অনুশীলনী ৩.১ এর ১ থেকে ৫ নম্বর বাড়ির কাজ।" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-indigo-500">{{ old('homework_assigned') }}</textarea>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">উপস্থিত শিক্ষার্থী</label>
                            <input type="number" name="present_count" value="{{ old('present_count') }}" min="0" placeholder="যেমন: 40" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-indigo-500 font-mono">
                        </div>
                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">অনুপস্থিত শিক্ষার্থী</label>
                            <input type="number" name="absent_count" value="{{ old('absent_count') }}" min="0" placeholder="যেমন: 4" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-indigo-500 font-mono">
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">শিক্ষকের মন্তব্য (Remarks)</label>
                    <input type="text" name="remarks" value="{{ old('remarks') }}" placeholder="অভিভাবক বা শ্রেণির জন্য বিশেষ কোনো মন্তব্য..." class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-indigo-500">
                </div>

                <div class="p-3 bg-indigo-50 rounded-xl border border-indigo-200">
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="notify_students" value="1" checked class="rounded border-slate-300 text-indigo-600 focus:ring-0">
                        <span class="font-bold text-indigo-900 text-xs">শিক্ষার্থী ও অভিভাবকদের অ্যাপে ডায়েরি নোটিফিকেশন পাঠান</span>
                    </label>
                </div>

                <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 rounded-xl transition shadow-md shadow-indigo-600/20 flex items-center justify-center gap-2">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>ডায়েরি সংরক্ষণ করুন</span>
                </button>
            </form>
        </div>

        <!-- Diary Entries List -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm lg:col-span-2 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-book-open text-indigo-600"></i>
                    <span>দৈনিক ক্লাস ডায়েরি ও পাঠ বিবরণী</span>
                </h3>
                <span class="text-xs text-slate-500 font-mono">মোট {{ $diaries->total() }} টি</span>
            </div>

            <div class="space-y-3.5">
                @forelse($diaries as $diary)
                <div class="p-4 rounded-2xl border {{ $diary->class_conducted ? 'border-slate-200 bg-slate-50/70' : 'border-rose-200 bg-rose-50/40' }} space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-800">
                                {{ $diary->subject_name }}
                            </span>
                            @if($diary->period_number)
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 font-mono">
                                পিরিয়ড #{{ $diary->period_number }}
                            </span>
                            @endif
                            <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-white border border-slate-200 text-slate-700">
                                {{ $diary->academicClass?->name ?? 'শ্রেণি নেই' }}
                                @if($diary->section)
                                • {{ $diary->section->name }}
                                @endif
                            </span>

                            @if($diary->class_conducted)
                            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800">
                                <i class="fa-solid fa-check mr-1"></i>ক্লাস অনুষ্ঠিত
                            </span>
                            @else
                            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800">
                                <i class="fa-solid fa-ban mr-1"></i>ক্লাস বাতিল
                            </span>
                            @endif
                        </div>

                        <div class="text-xs font-mono text-slate-500">
                            <i class="fa-regular fa-calendar mr-1"></i>{{ $diary->date?->format('d M, Y') }}
                        </div>
                    </div>

                    @if($diary->class_conducted)
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                        <div class="p-3 rounded-xl bg-white border border-slate-200/80">
                            <div class="text-[11px] font-bold text-indigo-700 mb-1 flex items-center gap-1.5">
                                <i class="fa-solid fa-chalkboard"></i>
                                <span>আজকের পাঠ (Topics Covered)</span>
                            </div>
                            <p class="text-slate-700 leading-relaxed whitespace-pre-line">{{ $diary->topics_covered ?: 'পাঠের বিবরণ উল্লেখ করা হয়নি।' }}</p>
                        </div>

                        <div class="p-3 rounded-xl bg-amber-50/60 border border-amber-200/80">
                            <div class="text-[11px] font-bold text-amber-800 mb-1 flex items-center gap-1.5">
                                <i class="fa-solid fa-pen-ruler"></i>
                                <span>বাড়ির কাজ / ডায়েরি (Homework)</span>
                            </div>
                            <p class="text-slate-700 leading-relaxed whitespace-pre-line">{{ $diary->homework_assigned ?: 'কোনো বাড়ির কাজ দেওয়া হয়নি।' }}</p>
                        </div>
                    </div>
                    @else
                    <div class="p-3 rounded-xl bg-white border border-rose-200 text-xs">
                        <div class="text-[11px] font-bold text-rose-700 mb-1">ক্লাস বাতিলের কারণ:</div>
                        <p class="text-slate-700">{{ $diary->cancellation_reason ?: 'অনিবার্য কারণবশত ক্লাস স্থগিত।' }}</p>
                    </div>
                    @endif

                    @if($diary->remarks)
                    <div class="text-xs text-slate-600 bg-white px-3 py-2 rounded-xl border border-slate-200/70">
                        <strong class="text-slate-800">মন্তব্য:</strong> {{ $diary->remarks }}
                    </div>
                    @endif

                    <div class="pt-2 border-t border-slate-200/70 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="flex flex-wrap items-center gap-3 text-slate-500">
                            <span>
                                <i class="fa-solid fa-user-tie text-slate-400 mr-1"></i>
                                শিক্ষক: <strong class="text-slate-700">{{ $diary->teacher?->name ?? 'অজানা' }}</strong>
                            </span>
                            @if($diary->present_count !== null || $diary->absent_count !== null)
                            <span class="font-mono">
                                উপস্থিত: <strong class="text-emerald-700">{{ $diary->present_count ?? 0 }}</strong> •
                                অনুপস্থিত: <strong class="text-rose-700">{{ $diary->absent_count ?? 0 }}</strong>
                            </span>
                            @endif
                        </div>

                        <form action="{{ route('institution.homework-diary.diary.destroy', $diary->id) }}" method="POST" onsubmit="return confirm('এই ডায়েরি এন্ট্রিটি মুছে ফেলতে চান?');" class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold transition" title="মুছে ফেলুন">
                                <i class="fa-solid fa-trash-can mr-1"></i>মুছুন
                            </button>
                        </form>
                    </div>
                </div>
                @empty
                <div class="text-center py-12 text-slate-400 text-xs space-y-2 border border-dashed border-slate-200 rounded-2xl">
                    <i class="fa-solid fa-book-journal-whills text-3xl text-slate-300"></i>
                    <div class="font-semibold text-slate-500">কোনো ক্লাস ডায়েরি পাওয়া যায়নি</div>
                    <div>বাম পাশের ফর্ম ব্যবহার করে আজকের ক্লাস ডায়েরি ও পাঠ বিবরণী যুক্ত করুন।</div>
                </div>
                @endforelse
            </div>

            @if($diaries->hasPages())
            <div class="pt-3 border-t border-slate-100">
                {{ $diaries->links() }}
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
