@extends('layouts.institution')

@section('page_title', 'শ্রেণি, বিভাগ ও বই ব্যবস্থাপনা')

@section('content')
<div class="space-y-6" x-data="{
    createModal: false,
    subjectModal: false,
    activeClassId: null,
    activeClassName: '',
    activeClassSupportsGroups: false,
    newClassLevel: '',
    openSubjectModal(id, name, supportsGroups) {
        this.activeClassId = id;
        this.activeClassName = name;
        this.activeClassSupportsGroups = Boolean(supportsGroups);
        this.subjectModal = true;
    }
}">
    <!-- Top Action Banner -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 flex items-center gap-2.5">
                <i class="fa-solid fa-shapes text-emerald-600"></i>
                <span>শ্রেণি, বিভাগ ও বই/বিষয় ব্যবস্থাপনা</span>
            </h1>
            <p class="text-xs text-slate-500 mt-1">{{ $institution->name }} এর প্রতিটি শ্রেণি, ৯ম–১০ম শ্রেণির বিভাগ (বিজ্ঞান, মানবিক, ব্যবসায় শিক্ষা) এবং শ্রেণিভিত্তিক বই/বিষয় পরিচালনা করুন</p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('institution.classes', ! empty($showArchived) ? [] : ['show_archived' => 1]) }}"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold border transition flex items-center gap-1.5 {{ ! empty($showArchived) ? 'bg-amber-100 text-amber-900 border-amber-300' : 'bg-white hover:bg-slate-50 text-slate-700 border-slate-200' }}">
                <i class="fa-solid fa-box-archive"></i>
                <span>{{ ! empty($showArchived) ? 'সক্রিয় শ্রেণি দেখুন' : 'আর্কাইভ শ্রেণি ('.($archivedClassesCount ?? 0).')' }}</span>
            </a>
            <button type="button" @click="createModal = true" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs px-4 py-2.5 rounded-xl flex items-center gap-2 shadow-sm transition cursor-pointer">
                <i class="fa-solid fa-plus"></i>
                <span>নতুন শ্রেণি তৈরি করুন</span>
            </button>
        </div>
    </div>

    <!-- Academic Policy Info Strip -->
    <div class="bg-emerald-50/80 border border-emerald-200 rounded-2xl px-4 py-3 text-xs text-emerald-900 flex items-start gap-2.5">
        <i class="fa-solid fa-circle-info text-emerald-600 mt-0.5 text-sm shrink-0"></i>
        <div>
            <strong>শ্রেণি ও বিভাগ নীতিমালা:</strong> ১ম থেকে ৮ম শ্রেণি পর্যন্ত সাধারণ পাঠ্যক্রম থাকবে।
            শুধুমাত্র <strong>নবম ও দশম (এবং উচ্চতর)</strong> শ্রেণিতে <strong>বিজ্ঞান (Science)</strong>, <strong>মানবিক (Arts)</strong> এবং <strong>ব্যবসায় শিক্ষা (Commerce)</strong>—এই ৩টি বিভাগ থাকবে। প্রতিটি শ্রেণি ও বিভাগের পাঠ্যবই/বিষয় নিচ থেকে যুক্ত করুন।
        </div>
    </div>

    <!-- Alert Messages -->
    @if(session('success'))
    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs flex items-center gap-2">
        <i class="fa-solid fa-circle-check text-emerald-600 text-sm"></i>
        <span>{{ session('success') }}</span>
    </div>
    @endif

    @if(session('error'))
    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-center gap-2">
        <i class="fa-solid fa-triangle-exclamation text-rose-600 text-sm"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
        @foreach($errors->all() as $err)
        <div class="flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
            <span>{{ $err }}</span>
        </div>
        @endforeach
    </div>
    @endif

    <!-- Academic Year Selector & Switcher Bar -->
    @if(isset($allAcademicYears) && $allAcademicYears->isNotEmpty())
    <div class="bg-indigo-50/60 border border-indigo-100 rounded-2xl p-3 sm:p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-2.5">
            <div class="w-8 h-8 rounded-xl bg-indigo-600 text-white flex items-center justify-center text-sm shadow-xs shrink-0">
                <i class="fa-solid fa-graduation-cap"></i>
            </div>
            <div>
                <span class="text-slate-500 font-semibold">সক্রিয় শিক্ষাবর্ষ:</span>
                <span class="font-extrabold text-indigo-900 ml-1 font-mono text-sm">{{ $activeYear?->name ?? '২০২৬' }}</span>
                @if($activeYear?->is_current)
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 ml-1.5">বর্তমান</span>
                @endif
            </div>
        </div>

        <div class="flex items-center gap-1.5 flex-wrap">
            <span class="text-slate-400 font-bold mr-1 text-[11px]">বছর পরিবর্তন:</span>
            @foreach($allAcademicYears as $ay)
            <a href="{{ route('institution.academic-years.switch', $ay->id) }}" class="px-2.5 py-1 rounded-lg text-xs font-bold font-mono transition {{ ($activeYear?->id === $ay->id) ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-200' }}">
                {{ $ay->name }}
            </a>
            @endforeach
        </div>
    </div>
    @endif

    <!-- Metrics Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">মোট শ্রেণি</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-base">
                    <i class="fa-solid fa-shapes"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900 font-mono">{{ $classes->count() }}</div>
            <div class="text-[11px] text-slate-400 mt-1">ক্যাম্পাসে সক্রিয় শ্রেণি</div>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">মোট বই / বিষয়</span>
                <span class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-base">
                    <i class="fa-solid fa-book-open"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900 font-mono">{{ $classes->sum('subjects_count') }}</div>
            <div class="text-[11px] text-slate-400 mt-1">সকল শ্রেণির যুক্ত বই ও বিষয়</div>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">ভর্তি শিক্ষার্থী</span>
                <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-base">
                    <i class="fa-solid fa-user-graduate"></i>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900 font-mono">{{ $classes->sum('students_count') }}</div>
            <div class="text-[11px] text-slate-400 mt-1">শিক্ষাবর্ষ {{ $activeYear?->name ?? '' }}-এ ভর্তি শিক্ষার্থী</div>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">বিভাগ কাঠামো</span>
                <span class="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center text-base">
                    <i class="fa-solid fa-diagram-project"></i>
                </span>
            </div>
            <div class="text-xs font-bold text-slate-800 mt-2">১ম–৮ম: সাধারণ</div>
            <div class="text-[11px] text-indigo-600 font-semibold mt-0.5">৯ম–১০ম: বিজ্ঞান, মানবিক, ব্যবসায়</div>
        </div>
    </div>

    <!-- Classes Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        @forelse($classes as $c)
        @php
            $hasGroups = $c->supportsGroups();
        @endphp
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 hover:border-emerald-300 transition flex flex-col justify-between">
            <div>
                <!-- Header: Class Title and Badges -->
                <div class="flex items-start justify-between gap-3 mb-3">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-base font-bold text-slate-900">{{ $c->name }}</h3>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-mono">
                                Lvl: {{ $c->numeric_level }}
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-100">
                                {{ $c->medium == 'bangla' ? 'বাংলা মাধ্যম' : 'English Version' }}
                            </span>
                            @if($hasGroups)
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-100">বিজ্ঞান</span>
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 border border-amber-100">মানবিক</span>
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-purple-50 text-purple-700 border border-purple-100">ব্যবসায় শিক্ষা</span>
                            @else
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200">
                                সাধারণ (বিভাগবিহীন)
                            </span>
                            @endif
                        </div>
                    </div>

                    <div class="flex items-center gap-1 shrink-0">
                        <form action="{{ route('institution.classes.archive', $c->id) }}" method="POST" onsubmit="return confirm('{{ $c->is_archived ? 'এই শ্রেণিটি আর্কাইভ থেকে পুনরুদ্ধার করবেন?' : 'এই শ্রেণিটি আর্কাইভ করবেন? পূর্ববর্তী সকল রেকর্ড সংরক্ষিত থাকবে।' }}')">
                            @csrf
                            <button type="submit" class="text-slate-400 hover:text-amber-600 transition p-1 cursor-pointer" title="{{ $c->is_archived ? 'পুনরুদ্ধার করুন' : 'আর্কাইভ করুন' }}">
                                <i class="fa-solid {{ $c->is_archived ? 'fa-box-open' : 'fa-box-archive' }} text-xs"></i>
                            </button>
                        </form>
                        <form action="{{ route('institution.classes.destroy', $c->id) }}" method="POST" onsubmit="return confirm('আপনি কি নিশ্চিত যে এই শ্রেণিটি মুছে ফেলতে চান?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-slate-300 hover:text-rose-600 transition p-1 cursor-pointer" title="শ্রেণি ডিলিট করুন">
                                <i class="fa-solid fa-trash text-xs"></i>
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Students count banner -->
                <div class="mb-4">
                    <a href="{{ route('institution.students', ['class_id' => $c->id]) }}" class="inline-flex items-center gap-1.5 text-xs text-slate-600 hover:text-emerald-700 font-medium">
                        <i class="fa-solid fa-user-graduate text-emerald-600"></i>
                        <span class="font-bold font-mono text-slate-800">{{ $c->students_count }}</span> জন শিক্ষার্থী ({{ $activeYear?->name ?? '' }})
                        <i class="fa-solid fa-chevron-right text-[9px] text-slate-400"></i>
                    </a>
                </div>

                <!-- Subjects / Books List -->
                <div class="space-y-2 border-t border-slate-100 pt-3">
                    <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider flex items-center justify-between">
                        <span>শ্রেণির বই / বিষয় তালিকা ({{ $c->subjects->count() }}টি)</span>
                        <button type="button"
                                @click="openSubjectModal({{ $c->id }}, @js($c->name), {{ $hasGroups ? 'true' : 'false' }})"
                                class="text-emerald-600 hover:text-emerald-700 text-xs font-bold flex items-center gap-1 cursor-pointer">
                            <i class="fa-solid fa-plus text-[10px]"></i> বই / বিষয় যোগ
                        </button>
                    </div>

                    <div class="space-y-1.5 max-h-44 overflow-y-auto pr-1">
                        @forelse($c->subjects as $sub)
                        <div class="flex items-center justify-between bg-slate-50 rounded-xl px-3 py-2 text-xs border border-slate-100 gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold text-slate-800 truncate">
                                    {{ $sub->name }}
                                    @if($sub->code)
                                    <span class="text-[10px] font-mono text-slate-400">({{ $sub->code }})</span>
                                    @endif
                                </div>
                                @if($hasGroups)
                                <div class="mt-0.5">
                                    <span class="text-[9px] font-bold px-1.5 py-0.5 rounded {{ $sub->group === 'science' ? 'bg-blue-100 text-blue-700' : ($sub->group === 'humanities' ? 'bg-amber-100 text-amber-700' : ($sub->group === 'business' ? 'bg-purple-100 text-purple-700' : 'bg-slate-200 text-slate-700')) }}">
                                        {{ $sub->groupLabel() }}
                                    </span>
                                </div>
                                @endif
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="text-[10px] bg-white px-2 py-0.5 rounded border border-slate-200 font-mono text-slate-600">
                                    {{ (int) $sub->full_marks }}
                                </span>
                                <form action="{{ route('institution.subjects.destroy', $sub) }}" method="POST" onsubmit="return confirm('এই বই / বিষয়টি মুছে ফেলবেন?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-slate-300 hover:text-rose-500 p-0.5 cursor-pointer" title="বিষয় মুছুন">
                                        <i class="fa-solid fa-xmark text-[11px]"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                        @empty
                        <div class="text-center py-3 text-[11px] text-slate-400 bg-slate-50 rounded-xl">
                            এখনো কোনো বই / বিষয় যোগ করা হয়নি।
                        </div>
                        @endforelse
                    </div>
                </div>
            </div>

            <!-- Footer Action -->
            <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 flex-wrap">
                <a href="{{ route('institution.students', ['class_id' => $c->id]) }}" class="text-xs font-bold text-emerald-600 hover:text-emerald-700 flex items-center gap-1">
                    <span>শিক্ষার্থী দেখুন</span>
                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                </a>
                <div class="flex items-center gap-1.5">
                    <a href="{{ route('institution.fees-accounts.class', $c) }}"
                       class="text-xs bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 px-2.5 py-1 rounded-lg font-bold transition flex items-center gap-1">
                        <i class="fa-solid fa-scale-balanced text-[10px]"></i>
                        <span>হিসাবরক্ষণ</span>
                    </a>
                    <button type="button"
                            @click="openSubjectModal({{ $c->id }}, @js($c->name), {{ $hasGroups ? 'true' : 'false' }})"
                            class="text-xs bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 px-2.5 py-1 rounded-lg font-bold transition cursor-pointer">
                        + বই / বিষয় যোগ
                    </button>
                </div>
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-3xl border border-slate-200 p-12 text-center shadow-xs">
            <div class="w-16 h-16 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center text-2xl mx-auto mb-4">
                <i class="fa-solid fa-shapes"></i>
            </div>
            <h3 class="text-base font-bold text-slate-800">শিক্ষাবর্ষ {{ $activeYear?->name ?? '' }}-এ এখনো কোনো শ্রেণি যোগ করা হয়নি</h3>
            <p class="text-xs text-slate-500 max-w-md mx-auto mt-1 mb-6">
                পাঠদান শুরু করতে নতুন শ্রেণি তৈরি করুন এবং শ্রেণিভিত্তিক বই/বিষয় যুক্ত করুন।
            </p>
            <button type="button" @click="createModal = true" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs px-5 py-2.5 rounded-xl inline-flex items-center gap-2 shadow-sm transition cursor-pointer">
                <i class="fa-solid fa-plus"></i>
                <span>+ নতুন শ্রেণি তৈরি করুন</span>
            </button>
        </div>
        @endforelse
    </div>

    <!-- Modal: Add New Class -->
    <div x-show="createModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/60 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;">
        <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-8 shadow-2xl relative" @click.away="createModal = false">
            <div class="flex items-center justify-between pb-4 border-b border-slate-200 mb-6">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-shapes text-emerald-600"></i>
                    <span>নতুন শ্রেণি তৈরি করুন</span>
                </h3>
                <button type="button" @click="createModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>

            <form action="{{ route('institution.classes.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block text-slate-700 font-semibold mb-1">শ্রেণির নাম *</label>
                    <input type="text" name="name" required placeholder="যেমন: প্রথম শ্রেণি, অষ্টম শ্রেণি, নবম শ্রেণি, দশম শ্রেণি" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 focus:outline-none focus:border-emerald-500">
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">শ্রেণি লেভেল *</label>
                    <select name="numeric_level" x-model="newClassLevel" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 focus:outline-none focus:border-emerald-500">
                        <option value="">-- শ্রেণি লেভেল নির্বাচন করুন --</option>
                        <option value="-2">Play Group (প্লে)</option>
                        <option value="-1">Nursery (নার্সারি)</option>
                        <option value="0">KG (কেজি)</option>
                        @for($i=1; $i<=12; $i++)
                        <option value="{{ $i }}">Class {{ $i }} ({{ $i <= 8 ? 'সাধারণ' : 'বিজ্ঞান / মানবিক / ব্যবসায় শিক্ষা' }})</option>
                        @endfor
                    </select>
                </div>

                <!-- Dynamic Info Banner for Level 1-8 vs 9+ -->
                <div x-show="newClassLevel !== '' && Number(newClassLevel) <= 8" class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-[11px]" style="display: none;">
                    <i class="fa-solid fa-check-circle text-emerald-600 mr-1"></i>
                    ১ম থেকে ৮ম শ্রেণিতে কোনো আলাদা বিভাগ নেই। সরাসরি বই/বিষয় যুক্ত করা যাবে।
                </div>

                <div x-show="newClassLevel !== '' && Number(newClassLevel) >= 9" class="p-3 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-800 text-[11px]" style="display: none;">
                    <i class="fa-solid fa-diagram-project text-indigo-600 mr-1"></i>
                    নবম ও তদূর্ধ্ব শ্রেণিতে <strong>বিজ্ঞান (Science)</strong>, <strong>মানবিক (Arts)</strong> এবং <strong>ব্যবসায় শিক্ষা (Commerce)</strong>—এই ৩টি বিভাগ সক্রিয় থাকবে।
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">শিক্ষার মাধ্যম *</label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="flex items-center gap-2 p-2.5 border border-slate-200 rounded-xl cursor-pointer hover:bg-slate-50">
                            <input type="radio" name="medium" value="bangla" checked class="text-emerald-600 focus:ring-emerald-500">
                            <span class="font-semibold text-slate-800">বাংলা মাধ্যম</span>
                        </label>
                        <label class="flex items-center gap-2 p-2.5 border border-slate-200 rounded-xl cursor-pointer hover:bg-slate-50">
                            <input type="radio" name="medium" value="english" class="text-emerald-600 focus:ring-emerald-500">
                            <span class="font-semibold text-slate-800">ইংলিশ ভার্সন</span>
                        </label>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200">
                    <button type="button" @click="createModal = false" class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 font-semibold transition">বাতিল</button>
                    <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2.5 rounded-xl shadow-sm transition cursor-pointer">
                        শ্রেণি সংরক্ষণ করুন
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Add Book / Subject to Class -->
    <div x-show="subjectModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/60 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;">
        <div class="bg-white rounded-3xl max-w-md w-full p-6 sm:p-8 shadow-2xl relative" @click.away="subjectModal = false">
            <div class="flex items-center justify-between pb-4 border-b border-slate-200 mb-6">
                <div>
                    <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <i class="fa-solid fa-book-open text-emerald-600"></i>
                        <span>শ্রেণিতে বই / বিষয় যোগ করুন</span>
                    </h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">শ্রেণি: <span class="font-bold text-slate-800" x-text="activeClassName"></span></p>
                </div>
                <button type="button" @click="subjectModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>

            <form action="{{ route('institution.subjects.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <input type="hidden" name="academic_class_id" :value="activeClassId">

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">বই / বিষয়ের নাম *</label>
                    <input type="text" name="name" required placeholder="যেমন: বাংলা ১ম পত্র, গণিত, পদার্থবিজ্ঞান, হিসাববিজ্ঞান" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 focus:outline-none focus:border-emerald-500">
                </div>

                <!-- Only shown for Class 9+ -->
                <div x-show="activeClassSupportsGroups">
                    <label class="block text-slate-700 font-semibold mb-1">কোন বিভাগের বই / বিষয়? *</label>
                    <select name="group" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 focus:outline-none focus:border-emerald-500">
                        <option value="common">আবশ্যিক / সবার জন্য (বাংলা, ইংরেজি, গণিত, আইসিটি)</option>
                        <option value="science">বিজ্ঞান বিভাগ (Science)</option>
                        <option value="humanities">মানবিক বিভাগ (Arts / Humanities)</option>
                        <option value="business">ব্যবসায় শিক্ষা বিভাগ (Commerce)</option>
                    </select>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">বিষয় কোড</label>
                        <input type="text" name="code" placeholder="১০১" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-900 focus:outline-none focus:border-emerald-500">
                    </div>
                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">পূর্ণমান</label>
                        <input type="number" name="full_marks" value="100" min="1" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-900 focus:outline-none focus:border-emerald-500">
                    </div>
                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">পাশ নম্বর</label>
                        <input type="number" name="pass_marks" value="33" min="0" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-900 focus:outline-none focus:border-emerald-500">
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200">
                    <button type="button" @click="subjectModal = false" class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 font-semibold transition">বাতিল</button>
                    <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2.5 rounded-xl shadow-sm transition cursor-pointer">
                        বই / বিষয় সংরক্ষণ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
