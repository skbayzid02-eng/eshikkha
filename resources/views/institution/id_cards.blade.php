@extends('layouts.institution')

@section('page_title', 'শিক্ষার্থী ও শিক্ষক আইডি কার্ড কাস্টমাইজার')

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
    $cs = $cardSettings ?? $institution->resolvedIdCardSettings($activeYear ?? null);
@endphp

<style>
    .id-pattern-dots {
        background-image: radial-gradient(rgba(15, 23, 42, 0.08) 1px, transparent 1px);
        background-size: 10px 10px;
    }
    .id-pattern-grid {
        background-image:
            linear-gradient(rgba(15, 23, 42, 0.045) 1px, transparent 1px),
            linear-gradient(90deg, rgba(15, 23, 42, 0.045) 1px, transparent 1px);
        background-size: 14px 14px;
    }
</style>

<div class="space-y-6" x-data="{
    activeTab: @js($tab),
    customizerOpen: true,
    customizerTab: 'design',

    classesData: @js($classesPayload),
    filterClassId: @js((string) ($selectedClassId ?? '')),
    filterSectionId: @js((string) ($selectedSectionId ?? '')),
    searchQuery: @js($search),

    // Saved & live customizable design state
    designStyle: @js($cs['design_style'] ?? 'classic'),
    template: @js($cs['template'] ?? $template ?? 'classic_emerald'),
    primaryColor: @js($cs['primary_color'] ?? '#059669'),
    secondaryColor: @js($cs['secondary_color'] ?? '#0f766e'),
    cardBgColor: @js($cs['card_bg_color'] ?? '#ffffff'),
    orientation: @js($cs['orientation'] ?? $orientation ?? 'portrait'),
    photoShape: @js($cs['photo_shape'] ?? 'rounded'),
    bgPattern: @js($cs['bg_pattern'] ?? 'none'),
    studentCardTitle: @js($cs['student_card_title'] ?? 'STUDENT IDENTITY CARD'),
    teacherCardTitle: @js($cs['teacher_card_title'] ?? 'FACULTY & STAFF ID CARD'),
    validUntil: @js($cs['valid_until'] ?? $validUntil),
    principalLabel: @js($cs['principal_label'] ?? $principalLabel),
    backNote: @js($cs['back_note'] ?? ''),
    footerText: @js($cs['footer_text'] ?? ''),

    showBack: @js((bool) ($cs['show_back'] ?? true)),
    showQr: @js((bool) ($cs['show_qr'] ?? true)),
    showBloodGroup: @js((bool) ($cs['show_blood_group'] ?? true)),
    showPhone: @js((bool) ($cs['show_phone'] ?? true)),
    showEiin: @js((bool) ($cs['show_eiin'] ?? true)),
    showLogo: @js((bool) ($cs['show_logo'] ?? true)),
    showSignature: @js((bool) ($cs['show_signature'] ?? true)),

    logoPreview: @js($cs['logo_url'] ?? null),
    signaturePreview: @js($cs['signature_url'] ?? null),
    removeLogo: false,
    removeSignature: false,

    studentIdsOnPage: @js($studentIdsOnPage),
    teacherIdsOnPage: @js($teacherIdsOnPage),
    selectedStudentIds: [],
    selectedTeacherIds: [],

    colorPresets: [
        { key: 'classic_emerald', name: 'এমেরাল্ড', primary: '#059669', secondary: '#0f766e', bg: '#ffffff' },
        { key: 'modern_indigo', name: 'ইন্ডিগো', primary: '#4f46e5', secondary: '#2563eb', bg: '#ffffff' },
        { key: 'royal_teal', name: 'রয়্যাল টিল', primary: '#0f766e', secondary: '#0e7490', bg: '#ffffff' },
        { key: 'crimson_gold', name: 'ক্রিমসন গোল্ড', primary: '#be123c', secondary: '#d97706', bg: '#fffdfb' },
        { key: 'navy_royal', name: 'নেভি রয়্যাল', primary: '#1e3a8a', secondary: '#1d4ed8', bg: '#ffffff' },
        { key: 'purple_slate', name: 'পার্পল স্লেট', primary: '#6d28d9', secondary: '#334155', bg: '#ffffff' },
        { key: 'forest_gold', name: 'ফরেস্ট গোল্ড', primary: '#14532d', secondary: '#b45309', bg: '#fefce8' },
    ],

    designStyles: [
        { key: 'classic', name: 'ক্লাসিক ব্যানার', desc: 'গ্রেডিয়েন্ট টপ হেডার' },
        { key: 'wave', name: 'মডার্ন ওয়েভ', desc: 'কার্ভড হেডার + সেন্টার ছবি' },
        { key: 'ribbon', name: 'রয়্যাল রিবন', desc: 'বাম পাশে কালার স্ট্রিপ' },
        { key: 'minimal', name: 'মিনিমাল ক্লিন', desc: 'সাদা ক্লিন + টপ বার' },
        { key: 'badge_gold', name: 'প্রিমিয়াম ক্রেস্ট', desc: 'ডাবল বর্ডার ও রয়েল লুক' },
    ],

    applyPreset(preset) {
        this.template = preset.key;
        this.primaryColor = preset.primary;
        this.secondaryColor = preset.secondary;
        this.cardBgColor = preset.bg;
    },

    headerGradient() {
        return `linear-gradient(135deg, ${this.primaryColor}, ${this.secondaryColor})`;
    },

    softTint() {
        return `${this.primaryColor}18`;
    },

    photoShapeClass() {
        if (this.photoShape === 'circle') return 'rounded-full';
        if (this.photoShape === 'square') return 'rounded-none';
        return 'rounded-xl';
    },

    patternClass() {
        if (this.bgPattern === 'dots') return 'id-pattern-dots';
        if (this.bgPattern === 'grid') return 'id-pattern-grid';
        return '';
    },

    handleLogoUpload(e) {
        const file = e.target.files[0];
        if (file) {
            this.removeLogo = false;
            this.logoPreview = URL.createObjectURL(file);
        }
    },

    handleSignatureUpload(e) {
        const file = e.target.files[0];
        if (file) {
            this.removeSignature = false;
            this.signaturePreview = URL.createObjectURL(file);
        }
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

    buildPrintUrl(ids = null, download = false) {
        const params = new URLSearchParams();
        params.set('type', this.activeTab);
        params.set('template', this.template);
        params.set('design_style', this.designStyle);
        params.set('primary_color', this.primaryColor);
        params.set('secondary_color', this.secondaryColor);
        params.set('card_bg_color', this.cardBgColor);
        params.set('orientation', this.orientation);
        params.set('photo_shape', this.photoShape);
        params.set('bg_pattern', this.bgPattern);
        params.set('student_card_title', this.studentCardTitle);
        params.set('teacher_card_title', this.teacherCardTitle);
        params.set('valid_until', this.validUntil);
        params.set('principal_label', this.principalLabel);
        if (this.backNote) params.set('back_note', this.backNote);
        if (this.footerText) params.set('footer_text', this.footerText);
        params.set('show_back', this.showBack ? '1' : '0');
        params.set('show_qr', this.showQr ? '1' : '0');
        params.set('show_blood_group', this.showBloodGroup ? '1' : '0');
        params.set('show_phone', this.showPhone ? '1' : '0');
        params.set('show_eiin', this.showEiin ? '1' : '0');
        params.set('show_logo', this.showLogo ? '1' : '0');
        params.set('show_signature', this.showSignature ? '1' : '0');

        if (download) {
            params.set('download', '1');
        }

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
    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-xs space-y-1">
        <div class="font-bold flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
            <span>ডিজাইন সেভ করার সময় ত্রুটি হয়েছে:</span>
        </div>
        <ul class="list-disc list-inside space-y-0.5 pl-1">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Header -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-sm space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight flex items-center gap-3">
                    <span class="w-11 h-11 rounded-2xl text-white flex items-center justify-center text-lg shadow-md" :style="{ background: headerGradient() }">
                        <i class="fa-solid fa-id-card"></i>
                    </span>
                    <span>স্মার্ট আইডি কার্ড জেনারেটর ও প্রিন্ট</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1.5">
                    প্রতিষ্ঠানের নিজস্ব ব্র্যান্ড কালার, লেআউট ডিজাইন, লোগো ও স্বাক্ষর যুক্ত করে শিক্ষার্থী ও শিক্ষকদের আইডি কার্ড নিজের মতো কাস্টমাইজ ও সেভ করুন।
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-start lg:self-center">
                <button type="button"
                        @click="customizerOpen = !customizerOpen"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold border transition flex items-center gap-1.5 cursor-pointer"
                        :class="customizerOpen ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100'">
                    <i class="fa-solid fa-wand-magic-sparkles"></i>
                    <span x-text="customizerOpen ? 'ডিজাইন স্টুডিও লুকান' : 'আইডি কার্ড কাস্টমাইজ করুন'"></span>
                </button>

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
            </div>
        </div>

        <!-- Tabs + Bulk Actions -->
        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
            <div class="inline-flex p-1 bg-slate-100 rounded-2xl border border-slate-200 gap-1">
                <button type="button"
                        @click="activeTab = 'student'"
                        :class="activeTab === 'student' ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white'"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-2 cursor-pointer">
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
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-2 cursor-pointer">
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

                <a :href="buildPrintUrl(null, true)"
                   target="_blank"
                   class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold transition shadow-sm flex items-center gap-1.5">
                    <i class="fa-solid fa-download"></i>
                    <span>সকল কার্ড ডাউনলোড</span>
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

    <!-- ============================================================== -->
    <!-- INTERACTIVE INSTITUTION ID CARD DESIGN CUSTOMIZER STUDIO       -->
    <!-- ============================================================== -->
    <div x-show="customizerOpen" x-transition class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
        <form method="POST" action="{{ route('institution.id-cards.settings.save') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="design_style" :value="designStyle">
            <input type="hidden" name="template" :value="template">
            <input type="hidden" name="remove_logo" :value="removeLogo ? '1' : '0'">
            <input type="hidden" name="remove_signature" :value="removeSignature ? '1' : '0'">

            <!-- Studio Top Bar -->
            <div class="px-5 sm:px-6 py-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center">
                        <i class="fa-solid fa-palette"></i>
                    </div>
                    <div>
                        <h2 class="font-extrabold text-slate-900 text-sm sm:text-base">প্রতিষ্ঠানের নিজস্ব আইডি কার্ড ডিজাইন স্টুডিও</h2>
                        <p class="text-[11px] text-slate-500">যেকোনো পরিবর্তন নিচের সব আইডি কার্ডে লাইভ দেখাবে — পছন্দ হলে <strong>ডিজাইন সেভ করুন</strong> বাটনে ক্লিক করুন</p>
                    </div>
                </div>

                <!-- Sub Tabs -->
                <div class="inline-flex p-1 bg-white rounded-xl border border-slate-200 text-xs gap-1 self-start sm:self-center">
                    <button type="button" @click="customizerTab = 'design'"
                            :class="customizerTab === 'design' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                            class="px-3 py-1.5 rounded-lg font-bold transition cursor-pointer">
                        <i class="fa-solid fa-swatchbook mr-1"></i>ডিজাইন ও কালার
                    </button>
                    <button type="button" @click="customizerTab = 'branding'"
                            :class="customizerTab === 'branding' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                            class="px-3 py-1.5 rounded-lg font-bold transition cursor-pointer">
                        <i class="fa-solid fa-stamp mr-1"></i>লোগো ও স্বাক্ষর
                    </button>
                    <button type="button" @click="customizerTab = 'content'"
                            :class="customizerTab === 'content' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                            class="px-3 py-1.5 rounded-lg font-bold transition cursor-pointer">
                        <i class="fa-solid fa-sliders mr-1"></i>টেক্সট ও তথ্য
                    </button>
                </div>
            </div>

            <!-- Studio Body -->
            <div class="p-5 sm:p-6 text-xs space-y-5">
                <!-- TAB 1: DESIGN & COLORS -->
                <div x-show="customizerTab === 'design'" class="space-y-5">
                    <!-- 5 Visual Card Layouts -->
                    <div>
                        <label class="block text-slate-700 font-extrabold mb-2">১. কার্ডের ডিজাইন লেআউট নির্বাচন করুন</label>
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                            <template x-for="style in designStyles" :key="style.key">
                                <button type="button"
                                        @click="designStyle = style.key"
                                        class="p-3 rounded-2xl border-2 text-left transition cursor-pointer relative overflow-hidden"
                                        :class="designStyle === style.key ? 'border-emerald-600 bg-emerald-50/60 shadow-sm' : 'border-slate-200 bg-white hover:border-slate-300'">
                                    <!-- Mini Layout Preview Illustration -->
                                    <div class="h-14 rounded-xl border border-slate-200 bg-white mb-2 overflow-hidden relative flex flex-col">
                                        <template x-if="style.key === 'classic'">
                                            <div class="h-full flex flex-col">
                                                <div class="h-5 w-full" :style="{ background: headerGradient() }"></div>
                                                <div class="p-1.5 flex items-center gap-1.5">
                                                    <div class="w-4 h-5 rounded bg-slate-200 border" :style="{ borderColor: primaryColor }"></div>
                                                    <div class="space-y-1 flex-1"><div class="h-1.5 bg-slate-300 rounded w-3/4"></div><div class="h-1 bg-slate-200 rounded w-1/2"></div></div>
                                                </div>
                                            </div>
                                        </template>
                                        <template x-if="style.key === 'wave'">
                                            <div class="h-full flex flex-col items-center">
                                                <div class="h-6 w-full rounded-b-[100%]" :style="{ background: headerGradient() }"></div>
                                                <div class="w-5 h-5 rounded-full bg-slate-200 border-2 border-white -mt-2.5 shadow-2xs"></div>
                                                <div class="h-1.5 bg-slate-300 rounded w-1/2 mt-1"></div>
                                            </div>
                                        </template>
                                        <template x-if="style.key === 'ribbon'">
                                            <div class="h-full flex">
                                                <div class="w-3 h-full" :style="{ background: headerGradient() }"></div>
                                                <div class="p-1.5 flex-1 flex items-center gap-1.5">
                                                    <div class="w-4 h-5 rounded bg-slate-200"></div>
                                                    <div class="space-y-1 flex-1"><div class="h-1.5 bg-slate-300 rounded w-4/5"></div><div class="h-1 bg-slate-200 rounded w-3/5"></div></div>
                                                </div>
                                            </div>
                                        </template>
                                        <template x-if="style.key === 'minimal'">
                                            <div class="h-full flex flex-col">
                                                <div class="h-1.5 w-full" :style="{ background: headerGradient() }"></div>
                                                <div class="p-1.5 flex items-center gap-1.5 flex-1">
                                                    <div class="w-4 h-5 rounded bg-slate-200 border" :style="{ borderColor: primaryColor }"></div>
                                                    <div class="space-y-1 flex-1"><div class="h-1.5 bg-slate-300 rounded w-3/4"></div><div class="h-1 bg-slate-200 rounded w-1/2"></div></div>
                                                </div>
                                            </div>
                                        </template>
                                        <template x-if="style.key === 'badge_gold'">
                                            <div class="h-full p-1" :style="{ background: headerGradient() }">
                                                <div class="h-full rounded-lg bg-white border border-amber-400 flex flex-col items-center justify-center gap-1">
                                                    <div class="w-4 h-4 rounded-full bg-amber-100 border border-amber-500"></div>
                                                    <div class="h-1 bg-slate-300 rounded w-1/2"></div>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                    <div class="font-extrabold text-slate-900 text-xs" x-text="style.name"></div>
                                    <div class="text-[10px] text-slate-500 mt-0.5" x-text="style.desc"></div>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Color Presets + Custom Color Pickers -->
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 pt-2 border-t border-slate-100">
                        <div class="lg:col-span-6 space-y-2">
                            <label class="block text-slate-700 font-extrabold">২. রেডিমেড কালার থিম (ক্লিক করুন)</label>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="preset in colorPresets" :key="preset.key">
                                    <button type="button"
                                            @click="applyPreset(preset)"
                                            class="px-3 py-1.5 rounded-xl border text-xs font-bold flex items-center gap-2 transition cursor-pointer"
                                            :class="template === preset.key ? 'border-slate-900 bg-slate-900 text-white shadow-xs' : 'border-slate-200 bg-white hover:bg-slate-50 text-slate-700'">
                                        <span class="w-4 h-4 rounded-full border border-white/50 shadow-2xs"
                                              :style="{ background: `linear-gradient(135deg, ${preset.primary}, ${preset.secondary})` }"></span>
                                        <span x-text="preset.name"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div class="lg:col-span-6 space-y-2">
                            <label class="block text-slate-700 font-extrabold">৩. নিজস্ব কাস্টম কালার বেছে নিন</label>
                            <div class="grid grid-cols-3 gap-3">
                                <label class="flex items-center gap-2 p-2 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                                    <input type="color" name="primary_color" x-model="primaryColor" @input="template = 'custom'" class="w-7 h-7 rounded cursor-pointer border-0 bg-transparent">
                                    <div>
                                        <div class="font-bold text-slate-700 text-[11px]">মূল কালার</div>
                                        <div class="font-mono text-[10px] text-slate-500" x-text="primaryColor"></div>
                                    </div>
                                </label>
                                <label class="flex items-center gap-2 p-2 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                                    <input type="color" name="secondary_color" x-model="secondaryColor" @input="template = 'custom'" class="w-7 h-7 rounded cursor-pointer border-0 bg-transparent">
                                    <div>
                                        <div class="font-bold text-slate-700 text-[11px]">গ্রেডিয়েন্ট</div>
                                        <div class="font-mono text-[10px] text-slate-500" x-text="secondaryColor"></div>
                                    </div>
                                </label>
                                <label class="flex items-center gap-2 p-2 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                                    <input type="color" name="card_bg_color" x-model="cardBgColor" @input="template = 'custom'" class="w-7 h-7 rounded cursor-pointer border-0 bg-transparent">
                                    <div>
                                        <div class="font-bold text-slate-700 text-[11px]">ব্যাকগ্রাউন্ড</div>
                                        <div class="font-mono text-[10px] text-slate-500" x-text="cardBgColor"></div>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Orientation, Photo Shape & Background Pattern -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-slate-100">
                        <div>
                            <label class="block text-slate-700 font-bold mb-1">কার্ডের ধরন (Orientation)</label>
                            <select name="orientation" x-model="orientation" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-semibold focus:outline-none focus:border-emerald-500">
                                <option value="portrait">লম্বালম্বি (Portrait - CR80)</option>
                                <option value="landscape">আড়াআড়ি (Landscape - CR80)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-slate-700 font-bold mb-1">ছবির ফ্রেম শেপ (Photo Shape)</label>
                            <select name="photo_shape" x-model="photoShape" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-semibold focus:outline-none focus:border-emerald-500">
                                <option value="rounded">গোলাকার কোণা (Rounded)</option>
                                <option value="circle">বৃত্তাকার (Circle)</option>
                                <option value="square">চতুর্ভুজ (Classic Square)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-slate-700 font-bold mb-1">কার্ড ব্যাকগ্রাউন্ড প্যাটার্ন</label>
                            <select name="bg_pattern" x-model="bgPattern" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-semibold focus:outline-none focus:border-emerald-500">
                                <option value="none">সলিড ক্লিন (প্যাটার্ন নেই)</option>
                                <option value="dots">সফট ডট প্যাটার্ন (Dots)</option>
                                <option value="grid">মডার্ন গ্রিড (Grid)</option>
                                <option value="watermark">প্রতিষ্ঠানের লোগো ওয়াটারমার্ক</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: BRANDING (LOGO & SIGNATURE) -->
                <div x-show="customizerTab === 'branding'" class="grid grid-cols-1 md:grid-cols-2 gap-5" style="display: none;">
                    <!-- Institution Logo Upload -->
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex items-center gap-4">
                        <div class="w-16 h-16 rounded-2xl bg-white border border-slate-300 flex items-center justify-center overflow-hidden shrink-0">
                            <template x-if="logoPreview && !removeLogo">
                                <img :src="logoPreview" alt="Institution Logo" class="w-full h-full object-contain p-1">
                            </template>
                            <template x-if="!logoPreview || removeLogo">
                                <i class="fa-solid fa-school text-2xl text-slate-300"></i>
                            </template>
                        </div>
                        <div class="flex-1 space-y-1.5">
                            <div class="flex items-center justify-between">
                                <label class="font-extrabold text-slate-800">প্রতিষ্ঠানের লোগো (Logo)</label>
                                <button type="button" x-show="logoPreview && !removeLogo" @click="removeLogo = true" class="text-[11px] text-rose-600 hover:underline font-bold cursor-pointer">মুছুন</button>
                            </div>
                            <input type="file" name="logo" accept="image/jpeg,image/png,image/webp" @change="handleLogoUpload($event)"
                                   class="w-full text-xs text-slate-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-600 file:text-white hover:file:bg-emerald-700 cursor-pointer">
                            <p class="text-[10px] text-slate-500">আইডি কার্ডের হেডারে ও ওয়াটারমার্কে দেখাবে (স্বচ্ছ PNG হলে সবচেয়ে ভালো)।</p>
                        </div>
                    </div>

                    <!-- Principal Signature Upload -->
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex items-center gap-4">
                        <div class="w-24 h-16 rounded-2xl bg-white border border-slate-300 flex items-center justify-center overflow-hidden shrink-0">
                            <template x-if="signaturePreview && !removeSignature">
                                <img :src="signaturePreview" alt="Principal Signature" class="max-w-full max-h-full object-contain p-1">
                            </template>
                            <template x-if="!signaturePreview || removeSignature">
                                <span class="text-[10px] text-slate-400 font-bold text-center px-1">স্বাক্ষর নেই</span>
                            </template>
                        </div>
                        <div class="flex-1 space-y-1.5">
                            <div class="flex items-center justify-between">
                                <label class="font-extrabold text-slate-800">অধ্যক্ষ / প্রধান শিক্ষকের স্বাক্ষর</label>
                                <button type="button" x-show="signaturePreview && !removeSignature" @click="removeSignature = true" class="text-[11px] text-rose-600 hover:underline font-bold cursor-pointer">মুছুন</button>
                            </div>
                            <input type="file" name="signature" accept="image/jpeg,image/png,image/webp" @change="handleSignatureUpload($event)"
                                   class="w-full text-xs text-slate-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-600 file:text-white hover:file:bg-indigo-700 cursor-pointer">
                            <p class="text-[10px] text-slate-500">প্রিন্ট শিটে স্বাক্ষর লাইনের উপরে স্বয়ংক্রিয়ভাবে প্রদর্শিত হবে।</p>
                        </div>
                    </div>
                </div>

                <!-- TAB 3: TEXT & FIELD TOGGLES -->
                <div x-show="customizerTab === 'content'" class="space-y-4" style="display: none;">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-slate-700 font-bold mb-1">শিক্ষার্থী কার্ড শিরোনাম</label>
                            <input type="text" name="student_card_title" x-model="studentCardTitle" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-emerald-500">
                        </div>
                        <div>
                            <label class="block text-slate-700 font-bold mb-1">শিক্ষক কার্ড শিরোনাম</label>
                            <input type="text" name="teacher_card_title" x-model="teacherCardTitle" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-emerald-500">
                        </div>
                        <div>
                            <label class="block text-slate-700 font-bold mb-1">মেয়াদোত্তীর্ণ তারিখ</label>
                            <input type="text" name="valid_until" x-model="validUntil" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-emerald-500">
                        </div>
                        <div>
                            <label class="block text-slate-700 font-bold mb-1">স্বাক্ষরকারীর পদবী</label>
                            <input type="text" name="principal_label" x-model="principalLabel" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-emerald-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-700 font-bold mb-1">পিছনের অংশের কাস্টম নোট (ঐচ্ছিক)</label>
                            <input type="text" name="back_note" x-model="backNote" placeholder="যেমন: কার্ডটি হারিয়ে গেলে প্রতিষ্ঠান অফিসে জমা দিন।" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-emerald-500">
                        </div>
                        <div>
                            <label class="block text-slate-700 font-bold mb-1">কার্ডের নিচের ফুটার টেক্সট (ঐচ্ছিক)</label>
                            <input type="text" name="footer_text" x-model="footerText" placeholder="যেমন: {{ $institution->name }} • ভেরিফাইড আইডি" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-emerald-500">
                        </div>
                    </div>

                    <!-- Field Visibility Toggles -->
                    <div class="pt-2 border-t border-slate-100">
                        <label class="block text-slate-700 font-extrabold mb-2">কার্ডে কোন কোন তথ্য দেখাবে (চালু/বন্ধ করুন):</label>
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5">
                            <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer font-semibold text-slate-700">
                                <input type="checkbox" name="show_logo" value="1" x-model="showLogo" class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                                <span>লোগো</span>
                            </label>
                            <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer font-semibold text-slate-700">
                                <input type="checkbox" name="show_blood_group" value="1" x-model="showBloodGroup" class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                                <span>রক্তের গ্রুপ</span>
                            </label>
                            <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer font-semibold text-slate-700">
                                <input type="checkbox" name="show_phone" value="1" x-model="showPhone" class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                                <span>মোবাইল নম্বর</span>
                            </label>
                            <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer font-semibold text-slate-700">
                                <input type="checkbox" name="show_qr" value="1" x-model="showQr" class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                                <span>QR কোড</span>
                            </label>
                            <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer font-semibold text-slate-700">
                                <input type="checkbox" name="show_signature" value="1" x-model="showSignature" class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                                <span>স্বাক্ষর</span>
                            </label>
                            <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer font-semibold text-slate-700">
                                <input type="checkbox" name="show_back" value="1" x-model="showBack" class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                                <span>পিছনের অংশ</span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Studio Footer Save Bar -->
                <div class="pt-4 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <div class="text-[11px] text-slate-500 flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-info text-indigo-500"></i>
                        <span>ডিজাইন সেভ করলে প্রতিষ্ঠানের নতুন ও পুরোনো সকল আইডি কার্ড এবং ডাউনলোডে এই ডিজাইন স্থায়ীভাবে চালু থাকবে।</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="submit" form="reset-id-card-settings-form"
                                onclick="return confirm('আইডি কার্ডের ডিজাইন ডিফল্ট অবস্থায় রিসেট করবেন?')"
                                class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition cursor-pointer">
                            <i class="fa-solid fa-rotate-left mr-1"></i>ডিফল্ট রিসেট
                        </button>
                        <button type="submit"
                                class="px-5 py-2.5 rounded-xl text-white font-bold shadow-sm transition flex items-center gap-2 cursor-pointer"
                                :style="{ background: headerGradient() }">
                            <i class="fa-solid fa-floppy-disk"></i>
                            <span>প্রতিষ্ঠানের ডিজাইন সেভ করুন</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>
        <form id="reset-id-card-settings-form" method="POST" action="{{ route('institution.id-cards.settings.reset') }}" class="hidden">
            @csrf
        </form>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-xs text-xs">
        <form method="GET" action="{{ route('institution.id-cards') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            <input type="hidden" name="tab" :value="activeTab">

            <div x-show="activeTab === 'student'">
                <label class="block text-slate-600 font-bold mb-1">শ্রেণি (Class)</label>
                <select name="class_id" x-model="filterClassId" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 font-medium focus:outline-none focus:border-emerald-500">
                    <option value="">সকল শ্রেণি</option>
                    @foreach($classes as $cls)
                    <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                    @endforeach
                </select>
            </div>

            <div :class="activeTab === 'teacher' ? 'sm:col-span-2' : ''">
                <label class="block text-slate-600 font-bold mb-1">অনুসন্ধান (নাম / রোল / আইডি)</label>
                <input type="text" name="search" x-model="searchQuery" placeholder="নাম বা রোল/আইডি লিখুন..." class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 focus:outline-none focus:border-emerald-500">
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold transition flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <span>ফিল্টার</span>
                </button>
                <a :href="'{{ route('institution.id-cards') }}?tab=' + activeTab" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition">
                    রিসেট
                </a>
                <button type="button" @click="toggleSelectAll()" class="px-3 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-bold transition flex items-center gap-1 cursor-pointer">
                    <i class="fa-solid fa-check-double"></i>
                    <span>সব নির্বাচন</span>
                </button>
            </div>
        </form>
    </div>

    <!-- ============================================================== -->
    <!-- STUDENT ID CARDS GRID PREVIEW (LIVE CUSTOMIZABLE)              -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'student'" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
            @forelse($students as $student)
            @php
                $qrPayload = 'ESHIKKHA:STUDENT:' . $student->id . ':' . ($student->admission_number ?: ('STU-' . $student->id));
            @endphp
            <div class="rounded-2xl border shadow-sm overflow-hidden flex flex-col justify-between transition hover:shadow-md relative"
                 :class="[
                    selectedStudentIds.includes({{ $student->id }}) ? 'ring-2 ring-emerald-500' : '',
                    designStyle === 'badge_gold' ? 'border-2' : 'border-slate-200',
                    patternClass()
                 ]"
                 :style="{
                    backgroundColor: cardBgColor,
                    borderColor: designStyle === 'badge_gold' ? primaryColor : ''
                 }">

                <!-- Watermark Logo (when bgPattern === 'watermark') -->
                <div x-show="bgPattern === 'watermark' && logoPreview && !removeLogo"
                     class="pointer-events-none absolute inset-0 flex items-center justify-center opacity-[0.07] z-0">
                    <img :src="logoPreview" alt="" class="w-32 h-32 object-contain">
                </div>

                <!-- Ribbon Left Strip (when designStyle === 'ribbon') -->
                <div x-show="designStyle === 'ribbon'" class="absolute inset-y-0 left-0 w-2.5 z-10" :style="{ background: headerGradient() }"></div>

                <!-- Minimal Top Strip (when designStyle === 'minimal') -->
                <div x-show="designStyle === 'minimal'" class="h-2 w-full" :style="{ background: headerGradient() }"></div>

                <!-- Card Top Header -->
                <div class="p-3.5 relative z-10"
                     :class="[
                        designStyle === 'wave' ? 'pb-7 rounded-b-[2rem] text-center' : '',
                        designStyle === 'ribbon' ? 'pl-5 border-b border-slate-200' : '',
                        designStyle === 'minimal' ? 'border-b border-slate-100' : '',
                        (designStyle === 'classic' || designStyle === 'wave' || designStyle === 'badge_gold') ? 'text-white' : 'text-slate-900'
                     ]"
                     :style="(designStyle === 'classic' || designStyle === 'wave' || designStyle === 'badge_gold') ? { background: headerGradient() } : {}">
                    <div class="flex items-start justify-between gap-2" :class="designStyle === 'wave' ? 'justify-center' : ''">
                        <div class="flex items-center gap-2 min-w-0">
                            <template x-if="showLogo && logoPreview && !removeLogo">
                                <img :src="logoPreview" alt="Logo" class="w-8 h-8 rounded-lg bg-white/90 p-0.5 object-contain shrink-0 shadow-2xs">
                            </template>
                            <div class="min-w-0" :class="designStyle === 'wave' ? 'text-center' : ''">
                                <div class="text-[11px] font-extrabold leading-tight truncate">{{ $institution->name }}</div>
                                @if($institution->district)
                                <div class="text-[10px]"
                                     :class="(designStyle === 'classic' || designStyle === 'wave' || designStyle === 'badge_gold') ? 'text-white/80' : 'text-slate-500'">
                                    {{ $institution->district }}
                                </div>
                                @endif
                            </div>
                        </div>
                        <input type="checkbox"
                               value="{{ $student->id }}"
                               x-model.number="selectedStudentIds"
                               class="w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-0 cursor-pointer shrink-0"
                               :class="designStyle === 'wave' ? 'absolute top-3 right-3' : ''">
                    </div>
                    <div class="mt-2 inline-block px-2 py-0.5 rounded-md text-[9px] font-extrabold uppercase tracking-wider"
                         :style="(designStyle === 'classic' || designStyle === 'wave' || designStyle === 'badge_gold') ? { backgroundColor: 'rgba(255,255,255,0.22)', color: '#ffffff' } : { backgroundColor: softTint(), color: primaryColor }"
                         x-text="studentCardTitle">
                    </div>
                </div>

                <!-- Card Body -->
                <div class="p-4 space-y-3 text-xs flex-1 relative z-10" :class="designStyle === 'ribbon' ? 'pl-5' : ''">
                    <div class="flex gap-3" :class="designStyle === 'wave' ? 'flex-col items-center text-center -mt-9' : 'items-center'">
                        <div class="w-14 h-16 bg-slate-100 border-2 flex flex-col items-center justify-center font-extrabold text-slate-700 text-lg shrink-0 overflow-hidden shadow-xs"
                             :class="[photoShapeClass(), designStyle === 'wave' ? 'w-16 h-16 ring-4 ring-white' : '']"
                             :style="{ borderColor: primaryColor }">
                            @if($student->photo_url)
                            <img src="{{ $student->photo_url }}" alt="{{ $student->name }}" class="w-full h-full object-cover">
                            @else
                            <span>{{ mb_substr($student->name, 0, 1) }}</span>
                            @endif
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="font-extrabold text-slate-900 text-sm leading-tight truncate" title="{{ $student->name }}">{{ $student->name }}</div>
                            <div class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold"
                                 :style="{ backgroundColor: softTint(), color: primaryColor }">
                                {{ $student->academicClass?->name ?? 'শ্রেণি নেই' }}
                                @if($student->displayGroupLabel()) • {{ $student->displayGroupLabel() }} @endif
                            </div>
                            <div class="text-[11px] text-slate-500 font-mono">রোল: <strong class="text-slate-800">#{{ $student->roll_number ?? 'N/A' }}</strong></div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5 text-[11px] bg-slate-50/90 p-2.5 rounded-xl border border-slate-100">
                        <div>
                            <span class="text-slate-400 block text-[10px]">আইডি / ভর্তি নং</span>
                            <span class="font-mono font-bold text-slate-800">{{ $student->admission_number }}</span>
                        </div>
                        <div x-show="showBloodGroup">
                            <span class="text-slate-400 block text-[10px]">রক্তের গ্রুপ</span>
                            <span class="font-bold text-rose-600">{{ $student->blood_group ?? 'N/A' }}</span>
                        </div>
                        <div x-show="showPhone" class="col-span-2">
                            <span class="text-slate-400 block text-[10px]">অভিভাবকের ফোন</span>
                            <span class="font-mono font-semibold text-slate-700">{{ $student->guardian_phone ?? 'N/A' }}</span>
                        </div>
                    </div>

                    <!-- QR + Signature + Valid Until -->
                    <div class="flex items-end justify-between gap-2 pt-1">
                        <div class="text-[10px] text-slate-500 space-y-0.5">
                            <template x-if="showSignature && signaturePreview && !removeSignature">
                                <img :src="signaturePreview" alt="Signature" class="h-6 max-w-[80px] object-contain mb-0.5">
                            </template>
                            <div>মেয়াদ: <strong class="text-slate-700" x-text="validUntil"></strong></div>
                            <div class="text-[9px] text-slate-400" x-text="principalLabel"></div>
                        </div>
                        <div x-show="showQr" class="p-1 bg-white border border-slate-200 rounded-lg shrink-0">
                            <div class="id-qr-box" data-qr="{{ $qrPayload }}" data-size="52"></div>
                        </div>
                    </div>
                </div>

                <!-- Card Footer Action -->
                <div class="px-4 py-2.5 bg-slate-50/90 border-t border-slate-100 flex items-center justify-between text-[11px] relative z-10" :class="designStyle === 'ribbon' ? 'pl-5' : ''">
                    <span class="text-slate-400 font-mono truncate max-w-[115px]">{{ $student->id_card_number ?? ($activeYear?->name ?? date('Y')) }}</span>
                    <div class="flex items-center gap-3">
                        <a :href="buildPrintUrl([{{ $student->id }}], true)" target="_blank" class="font-bold text-indigo-700 hover:text-indigo-800 flex items-center gap-1">
                            <i class="fa-solid fa-download"></i>
                            <span>ডাউনলোড</span>
                        </a>
                        <a :href="buildPrintUrl([{{ $student->id }}])" target="_blank" class="font-bold text-emerald-700 hover:text-emerald-800 flex items-center gap-1">
                            <i class="fa-solid fa-print"></i>
                            <span>প্রিন্ট</span>
                        </a>
                    </div>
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
    <!-- TEACHER ID CARDS GRID PREVIEW (LIVE CUSTOMIZABLE)              -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'teacher'" class="space-y-4" style="display: none;">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
            @forelse($teachers as $teacher)
            @php
                $qrPayload = 'ESHIKKHA:TEACHER:' . $teacher->id . ':' . ($teacher->employee_id ?: ('TCH-' . $teacher->id));
            @endphp
            <div class="rounded-2xl border shadow-sm overflow-hidden flex flex-col justify-between transition hover:shadow-md relative"
                 :class="[
                    selectedTeacherIds.includes({{ $teacher->id }}) ? 'ring-2 ring-indigo-500' : '',
                    designStyle === 'badge_gold' ? 'border-2' : 'border-slate-200',
                    patternClass()
                 ]"
                 :style="{
                    backgroundColor: cardBgColor,
                    borderColor: designStyle === 'badge_gold' ? primaryColor : ''
                 }">

                <div x-show="bgPattern === 'watermark' && logoPreview && !removeLogo"
                     class="pointer-events-none absolute inset-0 flex items-center justify-center opacity-[0.07] z-0">
                    <img :src="logoPreview" alt="" class="w-32 h-32 object-contain">
                </div>

                <div x-show="designStyle === 'ribbon'" class="absolute inset-y-0 left-0 w-2.5 z-10" :style="{ background: headerGradient() }"></div>
                <div x-show="designStyle === 'minimal'" class="h-2 w-full" :style="{ background: headerGradient() }"></div>

                <div class="p-3.5 relative z-10"
                     :class="[
                        designStyle === 'wave' ? 'pb-7 rounded-b-[2rem] text-center' : '',
                        designStyle === 'ribbon' ? 'pl-5 border-b border-slate-200' : '',
                        designStyle === 'minimal' ? 'border-b border-slate-100' : '',
                        (designStyle === 'classic' || designStyle === 'wave' || designStyle === 'badge_gold') ? 'text-white' : 'text-slate-900'
                     ]"
                     :style="(designStyle === 'classic' || designStyle === 'wave' || designStyle === 'badge_gold') ? { background: headerGradient() } : {}">
                    <div class="flex items-start justify-between gap-2" :class="designStyle === 'wave' ? 'justify-center' : ''">
                        <div class="flex items-center gap-2 min-w-0">
                            <template x-if="showLogo && logoPreview && !removeLogo">
                                <img :src="logoPreview" alt="Logo" class="w-8 h-8 rounded-lg bg-white/90 p-0.5 object-contain shrink-0 shadow-2xs">
                            </template>
                            <div class="min-w-0" :class="designStyle === 'wave' ? 'text-center' : ''">
                                <div class="text-[11px] font-extrabold leading-tight truncate">{{ $institution->name }}</div>
                                @if($institution->district)
                                <div class="text-[10px]"
                                     :class="(designStyle === 'classic' || designStyle === 'wave' || designStyle === 'badge_gold') ? 'text-white/80' : 'text-slate-500'">
                                    {{ $institution->district }}
                                </div>
                                @endif
                            </div>
                        </div>
                        <input type="checkbox"
                               value="{{ $teacher->id }}"
                               x-model.number="selectedTeacherIds"
                               class="w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-0 cursor-pointer shrink-0"
                               :class="designStyle === 'wave' ? 'absolute top-3 right-3' : ''">
                    </div>
                    <div class="mt-2 inline-block px-2 py-0.5 rounded-md text-[9px] font-extrabold uppercase tracking-wider"
                         :style="(designStyle === 'classic' || designStyle === 'wave' || designStyle === 'badge_gold') ? { backgroundColor: 'rgba(255,255,255,0.22)', color: '#ffffff' } : { backgroundColor: softTint(), color: primaryColor }"
                         x-text="teacherCardTitle">
                    </div>
                </div>

                <div class="p-4 space-y-3 text-xs flex-1 relative z-10" :class="designStyle === 'ribbon' ? 'pl-5' : ''">
                    <div class="flex gap-3" :class="designStyle === 'wave' ? 'flex-col items-center text-center -mt-9' : 'items-center'">
                        <div class="w-14 h-16 bg-slate-100 border-2 flex flex-col items-center justify-center font-extrabold text-slate-700 text-lg shrink-0 overflow-hidden shadow-xs"
                             :class="[photoShapeClass(), designStyle === 'wave' ? 'w-16 h-16 ring-4 ring-white' : '']"
                             :style="{ borderColor: primaryColor }">
                            @if($teacher->photo_url)
                            <img src="{{ $teacher->photo_url }}" alt="{{ $teacher->name }}" class="w-full h-full object-cover">
                            @else
                            <span>{{ mb_substr($teacher->name, 0, 1) }}</span>
                            @endif
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="font-extrabold text-slate-900 text-sm leading-tight truncate" title="{{ $teacher->name }}">{{ $teacher->name }}</div>
                            <div class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold"
                                 :style="{ backgroundColor: softTint(), color: primaryColor }">
                                {{ $teacher->designation ?? 'শিক্ষক' }}
                            </div>
                            <div class="text-[11px] text-slate-500 truncate">{{ $teacher->department ?? 'সাধারণ বিভাগ' }}</div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5 text-[11px] bg-slate-50/90 p-2.5 rounded-xl border border-slate-100">
                        <div>
                            <span class="text-slate-400 block text-[10px]">আইডি নং</span>
                            <span class="font-mono font-bold text-slate-800">{{ $teacher->employee_id ?? ('EMP-' . $teacher->id) }}</span>
                        </div>
                        <div>
                            <span class="text-slate-400 block text-[10px]">যোগদান</span>
                            <span class="font-mono font-semibold text-slate-700">{{ $teacher->joining_date?->format('d/m/Y') ?? 'N/A' }}</span>
                        </div>
                        <div x-show="showPhone" class="col-span-2">
                            <span class="text-slate-400 block text-[10px]">মোবাইল নম্বর</span>
                            <span class="font-mono font-semibold text-slate-700">{{ $teacher->phone ?? 'N/A' }}</span>
                        </div>
                    </div>

                    <div class="flex items-end justify-between gap-2 pt-1">
                        <div class="text-[10px] text-slate-500 space-y-0.5">
                            <template x-if="showSignature && signaturePreview && !removeSignature">
                                <img :src="signaturePreview" alt="Signature" class="h-6 max-w-[80px] object-contain mb-0.5">
                            </template>
                            <div>মেয়াদ: <strong class="text-slate-700" x-text="validUntil"></strong></div>
                            <div class="text-[9px] text-slate-400" x-text="principalLabel"></div>
                        </div>
                        <div x-show="showQr" class="p-1 bg-white border border-slate-200 rounded-lg shrink-0">
                            <div class="id-qr-box" data-qr="{{ $qrPayload }}" data-size="52"></div>
                        </div>
                    </div>
                </div>

                <div class="px-4 py-2.5 bg-slate-50/90 border-t border-slate-100 flex items-center justify-between text-[11px] relative z-10" :class="designStyle === 'ribbon' ? 'pl-5' : ''">
                    <span class="text-slate-400 font-mono truncate max-w-[115px]">{{ $teacher->id_card_number ?? ($teacher->qualification ?? 'শিক্ষক প্যানেল') }}</span>
                    <div class="flex items-center gap-3">
                        <a :href="buildPrintUrl([{{ $teacher->id }}], true)" target="_blank" class="font-bold text-emerald-700 hover:text-emerald-800 flex items-center gap-1">
                            <i class="fa-solid fa-download"></i>
                            <span>ডাউনলোড</span>
                        </a>
                        <a :href="buildPrintUrl([{{ $teacher->id }}])" target="_blank" class="font-bold text-indigo-700 hover:text-indigo-800 flex items-center gap-1">
                            <i class="fa-solid fa-print"></i>
                            <span>প্রিন্ট</span>
                        </a>
                    </div>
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
<script src="{{ asset('js/eshikkha-qr.js') }}"></script>
<script>
    (function () {
        const renderIdCardQrs = () => {
            if (window.EShikkhaQr) {
                window.EShikkhaQr.renderAll('.id-qr-box');
            }
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', renderIdCardQrs);
        } else {
            renderIdCardQrs();
        }
    })();
</script>
@endpush
