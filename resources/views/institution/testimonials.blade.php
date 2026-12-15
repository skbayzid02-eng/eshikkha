@extends('layouts.institution')

@section('page_title', 'প্রশংসাপত্র ও প্রত্যয়নপত্র (Testimonials)')

@section('content')
@php
    $typeLabels = [
        'testimonial' => 'প্রশংসাপত্র (Testimonial)',
        'character' => 'চারিত্রিক সনদপত্র (Character)',
        'studentship' => 'অধ্যয়নরত প্রত্যয়নপত্র (Studentship)',
        'transfer' => 'ছাড়পত্র / টিসি (Transfer Certificate)',
    ];

    $styleLabels = [
        'classic_gold' => 'ক্লাসিক গোল্ড বর্ডার',
        'royal_emerald' => 'রয়্যাল এমেরাল্ড গ্রিন',
        'modern_navy' => 'মডার্ন নেভি ব্লু',
    ];

    $studentsPayload = $students->map(function ($st) {
        $addrParts = array_filter([
            $st->permanent_village ?: $st->present_village,
            $st->permanent_post_office ?: $st->present_post_office,
            $st->permanent_upazila ?: $st->present_upazila,
            $st->permanent_district ?: $st->present_district,
        ]);
        $address = ! empty($addrParts) ? implode(', ', $addrParts) : ($st->permanent_address ?: $st->address);
        $latestSummary = $st->examSummaries->first();

        return [
            'id' => $st->id,
            'name' => $st->name,
            'father_name' => $st->father_name ?: $st->guardian_name ?: '',
            'mother_name' => $st->mother_name ?: '',
            'dob' => $st->dob?->format('Y-m-d') ?? '',
            'gender' => in_array(strtolower((string) $st->gender), ['female', 'f', 'মেয়ে', 'ছাত্রী'], true) ? 'female' : 'male',
            'class_name' => $st->academicClass?->name ?? '',
            'section_name' => $st->section?->name ?? '',
            'group_name' => $st->group ?? '',
            'roll_number' => (string) ($st->roll_number ?? ''),
            'admission_number' => (string) ($st->admission_number ?? ''),
            'address' => (string) ($address ?? ''),
            'gpa' => $latestSummary ? number_format((float) $latestSummary->gpa, 2) : '',
            'grade' => $latestSummary?->grade ?? '',
        ];
    })->values();
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    studentsList: @js($studentsPayload),

    studentId: '',
    serialNo: @js($suggestedSerial),
    certificateType: 'testimonial',
    language: 'bn',
    templateStyle: 'classic_gold',
    studentName: '',
    fatherName: '',
    motherName: '',
    dob: '',
    gender: 'male',
    className: '',
    sectionName: '',
    groupName: '',
    sessionYear: @js($activeYear?->name ?? date('Y')),
    rollNumber: '',
    registrationNo: '',
    examName: 'এসএসসি / বার্ষিক পরীক্ষা',
    passingYear: @js(date('Y')),
    boardName: '',
    gpa: '',
    grade: '',
    address: '',
    conductRemarks: '',
    signatoryName: '',
    signatoryDesignation: 'প্রধান শিক্ষক / অধ্যক্ষ',
    issueDate: @js(now()->toDateString()),

    onStudentPick() {
        const st = this.studentsList.find(s => String(s.id) === String(this.studentId));
        if (!st) return;
        this.studentName = st.name;
        this.fatherName = st.father_name;
        this.motherName = st.mother_name;
        this.dob = st.dob;
        this.gender = st.gender;
        this.className = st.class_name;
        this.sectionName = st.section_name;
        this.groupName = st.group_name;
        this.rollNumber = st.roll_number;
        this.address = st.address;
        if (st.gpa) this.gpa = st.gpa;
        if (st.grade) this.grade = st.grade;
    },

    onLanguageChange() {
        if (this.language === 'en' && this.signatoryDesignation === 'প্রধান শিক্ষক / অধ্যক্ষ') {
            this.signatoryDesignation = 'Principal / Headmaster';
        } else if (this.language === 'bn' && this.signatoryDesignation === 'Principal / Headmaster') {
            this.signatoryDesignation = 'প্রধান শিক্ষক / অধ্যক্ষ';
        }
    },

    previewTitle() {
        if (this.language === 'en') {
            return {
                testimonial: 'TESTIMONIAL',
                character: 'CHARACTER CERTIFICATE',
                studentship: 'STUDENTSHIP CERTIFICATE',
                transfer: 'TRANSFER CERTIFICATE (TC)',
            }[this.certificateType] || 'TESTIMONIAL';
        }
        return {
            testimonial: 'প্রশংসাপত্র',
            character: 'চারিত্রিক সনদপত্র',
            studentship: 'অধ্যয়নরত প্রত্যয়নপত্র',
            transfer: 'ছাড়পত্র (Transfer Certificate)',
        }[this.certificateType] || 'প্রশংসাপত্র';
    },

    themeBorderClasses() {
        if (this.templateStyle === 'royal_emerald') {
            return 'border-emerald-700 bg-gradient-to-b from-emerald-50/40 via-white to-emerald-50/30';
        }
        if (this.templateStyle === 'modern_navy') {
            return 'border-indigo-800 bg-gradient-to-b from-indigo-50/40 via-white to-slate-50';
        }
        return 'border-amber-600 bg-gradient-to-b from-amber-50/50 via-white to-amber-50/30';
    },

    themeBadgeClasses() {
        if (this.templateStyle === 'royal_emerald') return 'bg-emerald-800 text-white';
        if (this.templateStyle === 'modern_navy') return 'bg-indigo-900 text-white';
        return 'bg-amber-700 text-white';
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
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-amber-500 to-orange-600 text-white flex items-center justify-center text-xl shadow-md shadow-amber-500/20 shrink-0">
                <i class="fa-solid fa-award"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">প্রশংসাপত্র ও প্রত্যয়নপত্র (Testimonials)</h2>
                    @if(isset($activeYear) && $activeYear)
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold font-mono bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {{ $activeYear->name }} শিক্ষাবর্ষ
                    </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">প্রশংসাপত্র, চারিত্রিক সনদপত্র, অধ্যয়নরত প্রত্যয়নপত্র ও ছাড়পত্র (TC) — বাংলা ও ইংরেজি লাইভ প্রিভিউ, ভেরিফিকেশন কোড ও A4 প্রিন্ট</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="activeTab = 'create'"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-plus text-xs"></i>
                <span>+ নতুন প্রশংসাপত্র</span>
            </button>

            <button type="button" @click="activeTab = 'register'"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-book-bookmark text-xs text-indigo-600"></i>
                <span>ইস্যু রেজিস্টার ({{ $stats['total'] }})</span>
            </button>

            @if($stats['issued'] > 0)
            <a href="{{ route('institution.testimonials.print-bulk', ['type' => $typeFilter]) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-slate-800 hover:bg-slate-900 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>বাল্ক প্রিন্ট ({{ $stats['issued'] }})</span>
            </a>
            @endif
        </div>
    </div>

    @if(session('created_testimonial_id'))
    <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-2.5 text-emerald-900 text-xs font-bold">
            <i class="fa-solid fa-certificate text-emerald-600 text-lg"></i>
            <span>প্রশংসাপত্রটি সফলভাবে সংরক্ষিত হয়েছে — এখনই A4 ল্যান্ডস্কেপ ফরম্যাটে প্রিন্ট বা PDF সংরক্ষণ করুন।</span>
        </div>
        <a href="{{ route('institution.testimonials.print', session('created_testimonial_id')) }}" target="_blank"
           class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs flex items-center gap-1.5 shrink-0">
            <i class="fa-solid fa-print"></i>
            <span>এখনই প্রিন্ট করুন</span>
        </a>
    </div>
    @endif

    @if($errors->any())
    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
        <div class="font-bold flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
            <span>ফর্ম পূরণে ত্রুটি হয়েছে:</span>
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
                <span class="text-xs font-semibold text-slate-500">মোট সনদপত্র</span>
                <span class="w-8 h-8 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center text-xs"><i class="fa-solid fa-file-signature"></i></span>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-2">{{ $stats['total'] }}</div>
            <div class="text-[11px] text-emerald-600 font-semibold mt-0.5">সক্রিয়: {{ $stats['issued'] }} টি</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-amber-800">প্রশংসাপত্র</span>
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xs"><i class="fa-solid fa-award"></i></span>
            </div>
            <div class="text-2xl font-black text-amber-700 mt-2">{{ $stats['testimonial'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">Testimonial</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-emerald-700">চারিত্রিক সনদ</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs"><i class="fa-solid fa-shield-heart"></i></span>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-2">{{ $stats['character'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">Character Certificate</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-indigo-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-indigo-700">অধ্যয়নরত প্রত্যয়ন</span>
                <span class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs"><i class="fa-solid fa-user-check"></i></span>
            </div>
            <div class="text-2xl font-black text-indigo-700 mt-2">{{ $stats['studentship'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">Studentship</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-rose-200 shadow-xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-rose-700">ছাড়পত্র (TC)</span>
                <span class="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-xs"><i class="fa-solid fa-right-from-bracket"></i></span>
            </div>
            <div class="text-2xl font-black text-rose-700 mt-2">{{ $stats['transfer'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">Transfer Certificate</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB SWITCHER                                                   -->
    <!-- ============================================================== -->
    <div class="bg-white p-1.5 rounded-2xl border border-slate-200 shadow-xs flex flex-wrap gap-1.5">
        <button type="button" @click="activeTab = 'create'"
                :class="activeTab === 'create' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-wand-magic-sparkles"></i>
            <span>প্রশংসাপত্র তৈরি ও লাইভ প্রিভিউ</span>
        </button>

        <button type="button" @click="activeTab = 'register'"
                :class="activeTab === 'register' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-list-check"></i>
            <span>ইস্যুকৃত রেজিস্টার তালিকা ({{ $stats['total'] }})</span>
        </button>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: GENERATOR FORM + LIVE CERTIFICATE PREVIEW               -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'create'" class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <!-- Left Form -->
        <form method="POST" action="{{ route('institution.testimonials.store') }}" class="xl:col-span-6 bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4 text-xs">
            @csrf

            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h3 class="text-sm font-black text-slate-900">সনদপত্রের তথ্য পূরণ করুন</h3>
                    <p class="text-[11px] text-slate-500">তালিকা থেকে শিক্ষার্থী বাছাই করলে সকল তথ্য স্বয়ংক্রিয়ভাবে পূরণ হবে</p>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 font-mono font-bold text-[11px]" x-text="serialNo"></span>
            </div>

            <!-- Auto-fill Student Picker -->
            <div class="p-3.5 rounded-2xl bg-emerald-50/70 border border-emerald-200 space-y-2">
                <label class="block font-bold text-emerald-900">
                    <i class="fa-solid fa-user-graduate mr-1"></i> বিদ্যমান শিক্ষার্থী বাছাই (অটো-ফিল) — প্রাক্তন শিক্ষার্থীর জন্য ফাঁকা রাখুন
                </label>
                <select name="student_id" x-model="studentId" @change="onStudentPick()" class="w-full rounded-xl border border-emerald-300 bg-white px-3 py-2 font-semibold text-slate-800">
                    <option value="">-- ম্যানুয়াল / প্রাক্তন শিক্ষার্থী --</option>
                    @foreach($students as $st)
                    <option value="{{ $st->id }}">{{ $st->name }} — {{ $st->academicClass?->name }} (রোল: {{ $st->roll_number }})</option>
                    @endforeach
                </select>
            </div>

            <!-- Certificate Type, Language, Style -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">সনদপত্রের ধরন *</label>
                    <select name="certificate_type" x-model="certificateType" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                        @foreach($typeLabels as $tk => $tl)
                        <option value="{{ $tk }}">{{ $tl }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ভাষা (Language) *</label>
                    <select name="language" x-model="language" @change="onLanguageChange()" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                        <option value="bn">বাংলা (Bengali)</option>
                        <option value="en">ইংরেজি (English)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ডিজাইন থিম *</label>
                    <select name="template_style" x-model="templateStyle" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                        @foreach($styleLabels as $sk => $sl)
                        <option value="{{ $sk }}">{{ $sl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Serial, Issue Date, Gender -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ক্রমিক নম্বর (Serial)</label>
                    <input type="text" name="serial_no" x-model="serialNo" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ইস্যুর তারিখ *</label>
                    <input type="date" name="issue_date" x-model="issueDate" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">লিঙ্গ (সর্বনাম) *</label>
                    <select name="gender" x-model="gender" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="male">ছাত্র (পুত্র / He)</option>
                        <option value="female">ছাত্রী (কন্যা / She)</option>
                    </select>
                </div>
            </div>

            <!-- Student & Parents Info -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">শিক্ষার্থীর পূর্ণ নাম *</label>
                    <input type="text" name="student_name" x-model="studentName" required placeholder="যেমন: মোঃ তানভীর আহমেদ" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">পিতার নাম</label>
                    <input type="text" name="father_name" x-model="fatherName" placeholder="পিতার নাম" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">মাতার নাম</label>
                    <input type="text" name="mother_name" x-model="motherName" placeholder="মাতার নাম" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">জন্ম তারিখ</label>
                    <input type="date" name="date_of_birth" x-model="dob" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ঠিকানা (গ্রাম, ডাকঘর, উপজেলা, জেলা)</label>
                    <input type="text" name="address" x-model="address" placeholder="গ্রাম, ডাকঘর, উপজেলা, জেলা" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
            </div>

            <!-- Academic & Board Result Details -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-2 border-t border-slate-100">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">শ্রেণি / প্রোগ্রাম</label>
                    <input type="text" name="class_name" x-model="className" placeholder="দশম শ্রেণি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">শাখা</label>
                    <input type="text" name="section_name" x-model="sectionName" placeholder="ক" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">বিভাগ (Group)</label>
                    <input type="text" name="group_name" x-model="groupName" placeholder="বিজ্ঞান / মানবিক" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">শিক্ষাবর্ষ / সেশন</label>
                    <input type="text" name="session_year" x-model="sessionYear" placeholder="২০২৫-২০২৬" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">রোল নম্বর</label>
                    <input type="text" name="roll_number" x-model="rollNumber" placeholder="101" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">রেজিস্ট্রেশন নং</label>
                    <input type="text" name="registration_no" x-model="registrationNo" placeholder="বোর্ড রেজি নং" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">পরীক্ষার নাম</label>
                    <input type="text" name="exam_name" x-model="examName" placeholder="এসএসসি / দাখিল / এইচএসসি" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">পাসের সন</label>
                    <input type="text" name="passing_year" x-model="passingYear" placeholder="2026" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>

                <div class="col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">শিক্ষা বোর্ড / বিশ্ববিদ্যালয়</label>
                    <input type="text" name="board_name" x-model="boardName" placeholder="যেমন: ঢাকা শিক্ষা বোর্ড / বাংলাদেশ মাদ্রাসা শিক্ষা বোর্ড" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">অর্জিত GPA</label>
                    <input type="text" name="gpa" x-model="gpa" placeholder="5.00" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">লেটার গ্রেড</label>
                    <input type="text" name="grade" x-model="grade" placeholder="A+" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold">
                </div>
            </div>

            <!-- Signatory & Custom Remarks -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">স্বাক্ষরকারীর নাম (ঐচ্ছিক)</label>
                    <input type="text" name="signatory_name" x-model="signatoryName" placeholder="অধ্যক্ষ / প্রধান শিক্ষকের নাম" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">স্বাক্ষরকারীর পদবি</label>
                    <input type="text" name="signatory_designation" x-model="signatoryDesignation" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">অতিরিক্ত চারিত্রিক মন্তব্য (ঐচ্ছিক)</label>
                    <textarea name="conduct_remarks" x-model="conductRemarks" rows="2" placeholder="ফাঁকা রাখলে স্বয়ংক্রিয় অফিশিয়াল ভাষা যুক্ত হবে..." class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>
            </div>

            <div class="pt-2 flex justify-end">
                <button type="submit" class="w-full sm:w-auto px-6 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm flex items-center justify-center gap-2 transition">
                    <i class="fa-solid fa-certificate"></i>
                    <span>প্রশংসাপত্র সংরক্ষণ ও ইস্যু করুন</span>
                </button>
            </div>
        </form>

        <!-- Right Live Ornamental Preview -->
        <div class="xl:col-span-6 sticky top-4 space-y-3">
            <div class="flex items-center justify-between px-1">
                <span class="text-xs font-bold text-slate-600 flex items-center gap-1.5">
                    <i class="fa-solid fa-eye text-emerald-600"></i>
                    <span>লাইভ প্রশংসাপত্র প্রিভিউ (A4 Landscape স্টাইল)</span>
                </span>
                <span class="text-[11px] text-slate-400">সংরক্ষণের পর পূর্ণ রেজুলেশনে প্রিন্ট করা যাবে</span>
            </div>

            <div :class="themeBorderClasses()" class="p-4 sm:p-6 rounded-3xl border-4 shadow-md transition-all">
                <div class="border-2 border-dashed border-slate-300/80 rounded-2xl p-5 sm:p-7 space-y-5 bg-white/80">
                    <!-- Header -->
                    <div class="text-center border-b border-slate-200 pb-4 space-y-1">
                        <div class="flex items-center justify-between text-[10px] text-slate-500 font-mono mb-2">
                            <span>ক্রমিক নং: <strong x-text="serialNo || 'PRO-2026-0001'"></strong></span>
                            <span>তারিখ: <strong x-text="issueDate"></strong></span>
                        </div>
                        <div class="text-lg sm:text-xl font-black text-slate-900">{{ $institution->name }}</div>
                        <div class="text-[11px] text-slate-500">EIIN: {{ $institution->eiin ?? 'N/A' }} • {{ $institution->address ?? $institution->district }}</div>
                        <div class="pt-2">
                            <span :class="themeBadgeClasses()" class="inline-block px-5 py-1.5 rounded-full text-xs sm:text-sm font-black tracking-wide shadow-xs" x-text="previewTitle()"></span>
                        </div>
                    </div>

                    <!-- Body Preview (Bengali) -->
                    <div x-show="language === 'bn'" class="text-xs sm:text-[13px] leading-7 text-slate-800 text-justify space-y-3">
                        <p>
                            এই মর্মে প্রত্যয়ন করা যাচ্ছে যে,
                            <strong class="underline decoration-dotted text-slate-950" x-text="studentName || 'শিক্ষার্থীর নাম'"></strong>,
                            পিতা: <strong x-text="fatherName || '—'"></strong>,
                            মাতা: <strong x-text="motherName || '—'"></strong>,
                            <span x-show="address">ঠিকানা: <strong x-text="address"></strong>, </span>
                            অত্র প্রতিষ্ঠানের একজন <span x-text="certificateType === 'studentship' ? 'নিয়মিত' : 'সুনামধন্য'"></span>
                            <span x-text="gender === 'female' ? 'ছাত্রী' : 'ছাত্র'"></span>।
                            <span x-show="className">শ্রেণি: <strong x-text="className"></strong></span>
                            <span x-show="groupName"> (বিভাগ: <strong x-text="groupName"></strong>)</span>
                            <span x-show="rollNumber">, রোল নং: <strong class="font-mono" x-text="rollNumber"></strong></span>
                            <span x-show="registrationNo">, রেজি নং: <strong class="font-mono" x-text="registrationNo"></strong></span>
                            <span x-show="sessionYear">, শিক্ষাবর্ষ: <strong x-text="sessionYear"></strong></span>।
                        </p>
                        <p x-show="certificateType === 'testimonial'">
                            <span x-text="gender === 'female' ? 'সে' : 'সে'"></span>
                            <strong x-text="passingYear || '২০২৬'"></strong> সনের
                            <strong x-text="examName || 'চূড়ান্ত পরীক্ষা'"></strong>-এ
                            <span x-show="boardName"><strong x-text="boardName"></strong>-এর অধীনে </span>
                            অংশগ্রহণ করে
                            <span x-show="gpa">জিপিএ <strong x-text="gpa"></strong></span>
                            <span x-show="grade"> (গ্রেড: <strong x-text="grade"></strong>)</span>
                            অর্জন করে কৃতিত্বের সাথে উত্তীর্ণ হয়েছে।
                        </p>
                        <p x-show="dob">
                            প্রতিষ্ঠানের ভর্তি রেজিস্টার অনুযায়ী <span x-text="gender === 'female' ? 'তাঁর' : 'তাঁর'"></span> জন্ম তারিখ: <strong class="font-mono" x-text="dob"></strong>।
                        </p>
                        <p x-text="conductRemarks || 'আমার জানামতে প্রতিষ্ঠানে অধ্যয়নকালীন সময়ে তাঁর স্বভাব-চরিত্র অত্যন্ত ভালো ও প্রশংসনীয় ছিল। সে রাষ্ট্র বা প্রতিষ্ঠানের শৃঙ্খলা পরিপন্থী কোনো কাজে জড়িত ছিল না। আমি তাঁর সর্বাঙ্গীণ উন্নতি ও উজ্জ্বল ভবিষ্যৎ কামনা করি।'"></p>
                    </div>

                    <!-- Body Preview (English) -->
                    <div x-show="language === 'en'" style="display: none;" class="text-xs sm:text-[13px] leading-7 text-slate-800 text-justify space-y-3">
                        <p>
                            This is to certify that
                            <strong class="underline decoration-dotted text-slate-950" x-text="studentName || 'Student Name'"></strong>,
                            <span x-text="gender === 'female' ? 'daughter' : 'son'"></span> of
                            <strong x-text="fatherName || 'Father Name'"></strong> and
                            <strong x-text="motherName || 'Mother Name'"></strong>,
                            <span x-show="address">residing at <strong x-text="address"></strong>, </span>
                            is a bonafide student of this institution
                            <span x-show="className">in <strong x-text="className"></strong></span>
                            <span x-show="groupName"> (<strong x-text="groupName"></strong>)</span>
                            <span x-show="rollNumber">, bearing Roll No. <strong class="font-mono" x-text="rollNumber"></strong></span>
                            <span x-show="registrationNo"> and Reg. No. <strong class="font-mono" x-text="registrationNo"></strong></span>
                            <span x-show="sessionYear"> for the session <strong x-text="sessionYear"></strong></span>.
                        </p>
                        <p x-show="certificateType === 'testimonial'">
                            <span x-text="gender === 'female' ? 'She' : 'He'"></span> duly passed the
                            <strong x-text="examName || 'Final Examination'"></strong> of
                            <strong x-text="passingYear || '2026'"></strong>
                            <span x-show="boardName">under <strong x-text="boardName"></strong></span>
                            <span x-show="gpa"> securing GPA <strong x-text="gpa"></strong></span>
                            <span x-show="grade"> (Grade <strong x-text="grade"></strong>)</span>.
                        </p>
                        <p x-text="conductRemarks || 'To the best of my knowledge, the student bears a good moral character and never took part in any activity subversive of the state or discipline. I wish every success in future life.'"></p>
                    </div>

                    <!-- Footer Signatures Preview -->
                    <div class="pt-6 grid grid-cols-3 gap-4 text-center text-[11px] text-slate-600">
                        <div>
                            <div class="border-t border-slate-400 pt-1 font-bold" x-text="language === 'en' ? 'Prepared By' : 'প্রস্তুতকারী'"></div>
                        </div>
                        <div class="flex items-center justify-center">
                            <span class="px-2.5 py-1 rounded border border-dashed border-slate-300 text-[9px] font-mono text-slate-400">VERIFIED SEAL</span>
                        </div>
                        <div>
                            <div class="font-bold text-slate-900" x-text="signatoryName"></div>
                            <div class="border-t border-slate-400 pt-1 font-bold" x-text="signatoryDesignation"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: ISSUED TESTIMONIALS REGISTER                            -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'register'" style="display: none;" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900">ইস্যুকৃত প্রশংসাপত্র ও প্রত্যয়নপত্র রেজিস্টার</h3>
                <p class="text-[11px] text-slate-500">ক্রমিক নম্বর ও ভেরিফিকেশন কোডসহ সকল সনদপত্রের স্থায়ী রেকর্ড</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('institution.testimonials') }}" class="flex items-center gap-2">
                    <input type="hidden" name="tab" value="register">
                    <select name="type" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-semibold">
                        <option value="">সকল ধরন</option>
                        @foreach($typeLabels as $tk => $tl)
                        <option value="{{ $tk }}" {{ $typeFilter === $tk ? 'selected' : '' }}>{{ $tl }}</option>
                        @endforeach
                    </select>
                </form>
                <div class="relative w-56">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                    <input type="text" x-model="searchQuery" placeholder="নাম, ক্রমিক নং বা কোড..."
                           class="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-300 text-xs">
                </div>
            </div>
        </div>

        @if($testimonials->isEmpty())
        <div class="p-10 text-center text-xs text-slate-500 space-y-2">
            <i class="fa-solid fa-award text-3xl text-slate-300"></i>
            <p class="font-semibold">এখনো কোনো প্রশংসাপত্র ইস্যু করা হয়নি।</p>
            <button type="button" @click="activeTab = 'create'" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold">+ প্রথম প্রশংসাপত্র তৈরি করুন</button>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">ক্রমিক ও কোড</th>
                        <th class="px-4 py-3">শিক্ষার্থী ও পিতা-মাতা</th>
                        <th class="px-4 py-3">সনদের ধরন ও ভাষা</th>
                        <th class="px-4 py-3">শ্রেণি / পরীক্ষা ও GPA</th>
                        <th class="px-4 py-3">ইস্যুর তারিখ</th>
                        <th class="px-4 py-3 text-center">অবস্থা</th>
                        <th class="px-4 py-3 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($testimonials as $item)
                    <tr x-show="matchesSearch(@js($item->serial_no.' '.$item->verification_code.' '.$item->student_name.' '.$item->father_name.' '.$item->roll_number))"
                        class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-mono font-bold text-slate-900">{{ $item->serial_no }}</div>
                            <div class="font-mono text-[10px] text-indigo-600">{{ $item->verification_code }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $item->student_name }}</div>
                            <div class="text-[11px] text-slate-400">পিতা: {{ $item->father_name ?: '—' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-bold text-[10px]">
                                {{ $typeLabels[$item->certificate_type] ?? $item->certificate_type }}
                            </span>
                            <div class="text-[10px] text-slate-400 mt-0.5">{{ $item->language === 'en' ? 'English' : 'বাংলা' }} • {{ $styleLabels[$item->template_style] ?? $item->template_style }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-800">{{ $item->class_name ?: ($item->exam_name ?: '—') }}</div>
                            <div class="text-[11px] text-slate-500">
                                @if($item->roll_number) রোল: {{ $item->roll_number }} @endif
                                @if($item->gpa) • GPA: <strong class="text-emerald-700">{{ $item->gpa }}</strong> @endif
                            </div>
                        </td>
                        <td class="px-4 py-3 font-mono text-slate-600">{{ $item->issue_date?->format('d M, Y') }}</td>
                        <td class="px-4 py-3 text-center">
                            @if($item->status === 'issued')
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">সক্রিয়</span>
                            @else
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700">বাতিল</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('institution.testimonials.print', $item) }}" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] transition">
                                    <i class="fa-solid fa-print"></i> প্রিন্ট
                                </a>
                                <form method="POST" action="{{ route('institution.testimonials.toggle-status', $item) }}">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-600 hover:text-white text-slate-700 font-bold text-[11px] transition">
                                        {{ $item->status === 'issued' ? 'বাতিল' : 'সক্রিয়' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('institution.testimonials.destroy', $item) }}" onsubmit="return confirm('এই প্রশংসাপত্রটি মুছে ফেলতে চান?')">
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

</div>
@endsection
