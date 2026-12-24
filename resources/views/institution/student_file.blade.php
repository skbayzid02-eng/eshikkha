@extends('layouts.institution')

@section('page_title', 'শিক্ষার্থীর ফাইল — ' . $student->name)

@section('content')
@php
    $isEditInitially = request()->boolean('edit') || $errors->any();
    $qrPayload = 'ESHIKKHA:STUDENT:' . $student->id . ':' . ($student->admission_number ?: ('STU-' . $student->id));
    $genderLabel = match ($student->gender) {
        'male' => 'ছাত্র (Male)',
        'female' => 'ছাত্রী (Female)',
        default => 'অন্যান্য (Other)',
    };
    $statusLabel = match ($student->status) {
        'active' => 'সক্রিয় (Active)',
        'inactive' => 'নিষ্ক্রিয় (Inactive)',
        'graduated' => 'উত্তীর্ণ (Graduated)',
        'transferred' => 'বদলি (Transferred)',
        default => $student->status ?? 'সক্রিয়',
    };
    $statusBadgeClass = match ($student->status) {
        'active' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'inactive' => 'bg-rose-100 text-rose-800 border-rose-200',
        'graduated' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
        default => 'bg-amber-100 text-amber-800 border-amber-200',
    };
@endphp

<div x-data="{ editMode: @js($isEditInitially), photoPreview: @js($student->photo_url) }" class="space-y-6">
    @if(session('success'))
    <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold flex items-center gap-2">
        <i class="fa-solid fa-circle-check text-emerald-600"></i>
        <span>{{ session('success') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
        <div class="font-bold text-sm">অনুগ্রহ করে নিচের ভুলগুলো সংশোধন করুন:</div>
        <ul class="list-disc pl-5 space-y-0.5">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Top Action Bar -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('institution.students') }}"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 font-bold text-xs shadow-2xs transition">
            <i class="fa-solid fa-arrow-left"></i>
            <span>শিক্ষার্থী তালিকায় ফিরুন</span>
        </a>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                    @click="editMode = !editMode"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl font-bold text-xs transition shadow-2xs cursor-pointer"
                    :class="editMode ? 'bg-slate-800 hover:bg-slate-900 text-white' : 'bg-amber-500 hover:bg-amber-600 text-white'">
                <i class="fa-solid" :class="editMode ? 'fa-eye' : 'fa-pen-to-square'"></i>
                <span x-text="editMode ? 'ফাইল ভিউ দেখুন' : 'তথ্য এডিট করুন'"></span>
            </button>

            <a href="{{ route('institution.id-cards.print', ['type' => 'student', 'ids' => [$student->id], 'download' => 1]) }}"
               target="_blank"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition">
                <i class="fa-solid fa-id-card"></i>
                <span>আইডি কার্ড প্রিন্ট</span>
            </a>

            <button type="button"
                    onclick="window.print()"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-2xs transition cursor-pointer">
                <i class="fa-solid fa-print"></i>
                <span>ফাইল প্রিন্ট</span>
            </button>
        </div>
    </div>

    <!-- Student Header Summary Card -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div class="flex items-center gap-5">
                <div class="w-24 h-24 rounded-2xl bg-slate-100 border-2 border-indigo-100 overflow-hidden flex items-center justify-center shrink-0 shadow-xs">
                    @if($student->photo_url)
                    <img src="{{ $student->photo_url }}" alt="{{ $student->name }}" class="w-full h-full object-cover">
                    @else
                    <span class="text-3xl font-extrabold text-indigo-600">{{ mb_substr($student->name, 0, 1) }}</span>
                    @endif
                </div>
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-xl font-extrabold text-slate-900">{{ $student->name }}</h1>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $statusBadgeClass }}">
                            {{ $statusLabel }}
                        </span>
                    </div>
                    <div class="text-xs text-slate-600 font-semibold flex flex-wrap items-center gap-x-4 gap-y-1">
                        <span><i class="fa-solid fa-graduation-cap text-indigo-500 mr-1"></i>{{ $student->academicClass?->name ?? 'N/A' }}@if($student->displayGroupLabel()) ({{ $student->displayGroupLabel() }})@endif</span>
                        <span><i class="fa-solid fa-hashtag text-emerald-500 mr-1"></i>রোল: <strong class="font-mono text-slate-900">#{{ $student->roll_number }}</strong></span>
                        <span><i class="fa-solid fa-droplet text-rose-500 mr-1"></i>রক্তের গ্রুপ: <strong class="text-rose-700">{{ $student->blood_group ?? 'N/A' }}</strong></span>
                    </div>
                    <div class="text-[11px] font-mono text-slate-500 flex flex-wrap items-center gap-x-4 gap-y-1">
                        <span>ভর্তি নং: <strong class="text-slate-800">{{ $student->admission_number }}</strong></span>
                        @if($student->id_card_number)
                        <span>আইডি কার্ড: <strong class="text-slate-800">{{ $student->id_card_number }}</strong></span>
                        @endif
                        <span>ভর্তির তারিখ: <strong class="text-slate-800">{{ $student->created_at?->format('d/m/Y') }}</strong></span>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-3 self-start md:self-center bg-slate-50 p-3 rounded-2xl border border-slate-200">
                <div class="p-1.5 bg-white rounded-xl border border-slate-200">
                    <div class="student-file-qr" data-qr="{{ $qrPayload }}" data-size="76"></div>
                </div>
                <div class="text-[11px] text-slate-600 space-y-0.5">
                    <div class="font-bold text-slate-800">ইউনিক শিক্ষার্থী QR</div>
                    <div class="font-mono text-[10px] text-indigo-600">{{ $student->admission_number }}</div>
                    <div class="text-[10px] text-slate-400">রোল কল ও যাচাইয়ের জন্য</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- MODE 1: FULL READ-ONLY ADMISSION FILE VIEW -->
    <!-- ========================================== -->
    <div x-show="!editMode" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- 1. Personal & Academic Info -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
            <div class="flex items-center gap-2.5 pb-3 border-b border-slate-100">
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                    <i class="fa-solid fa-user-graduate"></i>
                </div>
                <div>
                    <h2 class="font-extrabold text-sm text-slate-900">ব্যক্তিগত ও প্রাতিষ্ঠানিক তথ্য</h2>
                    <p class="text-[11px] text-slate-400">ভর্তির সময় প্রদত্ত শিক্ষার্থীর মূল তথ্য</p>
                </div>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">শিক্ষার্থীর পূর্ণ নাম</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->name }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">ভর্তি নম্বর</dt>
                    <dd class="font-bold font-mono text-slate-900 mt-0.5">{{ $student->admission_number ?? 'N/A' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">শ্রেণি</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->academicClass?->name ?? 'N/A' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">বিভাগ / রোল নম্বর</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">
                        রোল #{{ $student->roll_number }}
                        @if($student->displayGroupLabel())
                        • {{ $student->displayGroupLabel() }}
                        @endif
                    </dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">লিঙ্গ (Gender)</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $genderLabel }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">জন্ম তারিখ (Date of Birth)</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->dob?->format('d/m/Y') ?? 'দেওয়া হয়নি' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">রক্তের গ্রুপ</dt>
                    <dd class="font-bold text-rose-700 mt-0.5">{{ $student->blood_group ?? 'দেওয়া হয়নি' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">স্ট্যাটাস</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $statusLabel }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-100 sm:col-span-2">
                    <dt class="text-[11px] text-indigo-600 font-semibold">স্টুডেন্ট অ্যাপ লগইন ইমেইল (Gmail)</dt>
                    <dd class="font-extrabold font-mono text-xs text-indigo-900 mt-0.5">{{ $student->user?->email ?? 'এখনো সেট করা হয়নি — এডিট করে ইমেইল যোগ করুন' }}</dd>
                </div>
            </dl>
        </div>

        <!-- 2. Parents & Guardian Info -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
            <div class="flex items-center gap-2.5 pb-3 border-b border-slate-100">
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <i class="fa-solid fa-people-roof"></i>
                </div>
                <div>
                    <h2 class="font-extrabold text-sm text-slate-900">পিতা-মাতা ও অভিভাবকের তথ্য</h2>
                    <p class="text-[11px] text-slate-400">পারিবারিক ও জরুরি যোগাযোগের তথ্য</p>
                </div>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">পিতার নাম</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->father_name ?: 'দেওয়া হয়নি' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">মাতার নাম</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->mother_name ?: 'দেওয়া হয়নি' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">অভিভাবকের নাম</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->guardian_name ?: 'দেওয়া হয়নি' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">অভিভাবকের সাথে সম্পর্ক</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->guardian_relation ?: 'পিতা / মাতা' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-emerald-50/60 border border-emerald-100 sm:col-span-2">
                    <dt class="text-[11px] text-emerald-700 font-semibold">অভিভাবকের মোবাইল নম্বর</dt>
                    <dd class="font-extrabold font-mono text-sm text-emerald-900 mt-0.5">{{ $student->guardian_phone ?: 'দেওয়া হয়নি' }}</dd>
                </div>
            </dl>
        </div>

        <!-- 3. Present Address -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
            <div class="flex items-center gap-2.5 pb-3 border-b border-slate-100">
                <div class="w-9 h-9 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center">
                    <i class="fa-solid fa-location-dot"></i>
                </div>
                <div>
                    <h2 class="font-extrabold text-sm text-slate-900">বর্তমান ঠিকানা (Present Address)</h2>
                    <p class="text-[11px] text-slate-400">শিক্ষার্থীর বর্তমান বসবাসের ঠিকানা</p>
                </div>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">গ্রাম / মহল্লা / বাসা</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->present_village ?: '—' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">ডাকঘর (Post Office)</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->present_post_office ?: '—' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">উপজেলা / থানা</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->present_upazila ?: '—' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">জেলা (District)</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->present_district ?: '—' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 sm:col-span-2">
                    <dt class="text-[11px] text-slate-400 font-semibold">পূর্ণ বর্তমান ঠিকানা</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->address ?: 'দেওয়া হয়নি' }}</dd>
                </div>
            </dl>
        </div>

        <!-- 4. Permanent Address -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
            <div class="flex items-center gap-2.5 pb-3 border-b border-slate-100">
                <div class="w-9 h-9 rounded-xl bg-violet-50 text-violet-600 flex items-center justify-center">
                    <i class="fa-solid fa-house-chimney"></i>
                </div>
                <div>
                    <h2 class="font-extrabold text-sm text-slate-900">স্থায়ী ঠিকানা (Permanent Address)</h2>
                    <p class="text-[11px] text-slate-400">শিক্ষার্থীর স্থায়ী ঠিকানার বিবরণ</p>
                </div>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">গ্রাম / মহল্লা / বাসা</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->permanent_village ?: '—' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">ডাকঘর (Post Office)</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->permanent_post_office ?: '—' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">উপজেলা / থানা</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->permanent_upazila ?: '—' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                    <dt class="text-[11px] text-slate-400 font-semibold">জেলা (District)</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->permanent_district ?: '—' }}</dd>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 sm:col-span-2">
                    <dt class="text-[11px] text-slate-400 font-semibold">পূর্ণ স্থায়ী ঠিকানা</dt>
                    <dd class="font-bold text-slate-900 mt-0.5">{{ $student->permanent_address ?: 'দেওয়া হয়নি' }}</dd>
                </div>
            </dl>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- MODE 2: EDIT STUDENT FILE FORM             -->
    <!-- ========================================== -->
    <form x-show="editMode"
          style="display: none;"
          method="POST"
          action="{{ route('institution.students.update', $student) }}"
          enctype="multipart/form-data"
          class="bg-white rounded-2xl border border-amber-200 shadow-xs p-6 space-y-6">
        @csrf
        @method('PUT')

        <div class="flex items-center justify-between pb-4 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                    <i class="fa-solid fa-pen-to-square"></i>
                </div>
                <div>
                    <h2 class="font-extrabold text-base text-slate-900">শিক্ষার্থীর তথ্য সংশোধন / এডিট করুন</h2>
                    <p class="text-xs text-slate-500">যেকোনো ভুল তথ্য পরিবর্তন করে সংরক্ষণ করুন</p>
                </div>
            </div>
        </div>

        <!-- Photo Upload -->
        <div class="flex flex-wrap items-center gap-4 p-4 rounded-2xl bg-slate-50 border border-slate-200">
            <div class="w-20 h-20 rounded-xl bg-white border border-slate-200 overflow-hidden flex items-center justify-center shrink-0">
                <template x-if="photoPreview">
                    <img :src="photoPreview" alt="Preview" class="w-full h-full object-cover">
                </template>
                <template x-if="!photoPreview">
                    <span class="text-2xl font-bold text-slate-400">{{ mb_substr($student->name, 0, 1) }}</span>
                </template>
            </div>
            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">শিক্ষার্থীর ছবি পরিবর্তন (ঐচ্ছিক)</label>
                <input type="file"
                       name="photo"
                       accept="image/*"
                       @change="if ($event.target.files[0]) photoPreview = URL.createObjectURL($event.target.files[0])"
                       class="block text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                <p class="text-[11px] text-slate-400">JPG, PNG বা WEBP (সর্বোচ্চ ৪ MB)</p>
            </div>
        </div>

        <!-- Section 1: Basic & Academic -->
        <div class="space-y-3">
            <h3 class="text-xs font-extrabold uppercase tracking-wider text-indigo-600">১. ব্যক্তিগত ও প্রাতিষ্ঠানিক তথ্য</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">শিক্ষার্থীর নাম *</label>
                    <input type="text" name="name" value="{{ old('name', $student->name) }}" required
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">শ্রেণি *</label>
                    <select name="academic_class_id" required
                            class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                        @foreach($classes as $cls)
                        <option value="{{ $cls->id }}" @selected(old('academic_class_id', $student->academic_class_id) == $cls->id)>
                            {{ $cls->name }}
                        </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">বিভাগ (৯ম-১২শ শ্রেণির জন্য)</label>
                    <select name="group"
                            class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">প্রযোজ্য নয় / সাধারণ</option>
                        <option value="science" @selected(old('group', $student->group) === 'science')>বিজ্ঞান (Science)</option>
                        <option value="humanities" @selected(old('group', $student->group) === 'humanities')>মানবিক (Humanities)</option>
                        <option value="business" @selected(old('group', $student->group) === 'business')>ব্যবসায় শিক্ষা (Business Studies)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">রোল নম্বর *</label>
                    <input type="number" name="roll_number" min="1" value="{{ old('roll_number', $student->roll_number) }}" required
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">লিঙ্গ *</label>
                    <select name="gender" required
                            class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="male" @selected(old('gender', $student->gender) === 'male')>ছাত্র (Male)</option>
                        <option value="female" @selected(old('gender', $student->gender) === 'female')>ছাত্রী (Female)</option>
                        <option value="other" @selected(old('gender', $student->gender) === 'other')>অন্যান্য (Other)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">জন্ম তারিখ</label>
                    <input type="date" name="dob" value="{{ old('dob', $student->dob?->format('Y-m-d')) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">রক্তের গ্রুপ</label>
                    <select name="blood_group"
                            class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">নির্বাচন করুন</option>
                        @foreach(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bg)
                        <option value="{{ $bg }}" @selected(old('blood_group', $student->blood_group) === $bg)>{{ $bg }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">স্ট্যাটাস *</label>
                    <select name="status" required
                            class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="active" @selected(old('status', $student->status) === 'active')>সক্রিয় (Active)</option>
                        <option value="inactive" @selected(old('status', $student->status) === 'inactive')>নিষ্ক্রিয় (Inactive)</option>
                        <option value="graduated" @selected(old('status', $student->status) === 'graduated')>উত্তীর্ণ (Graduated)</option>
                        <option value="transferred" @selected(old('status', $student->status) === 'transferred')>বদলি (Transferred)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-indigo-700 mb-1">স্টুডেন্ট অ্যাপ লগইন ইমেইল (Gmail)</label>
                    <input type="email" name="email" value="{{ old('email', $student->user?->email) }}"
                           placeholder="student@gmail.com"
                           class="w-full rounded-xl border-indigo-200 text-xs font-mono focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">নতুন অ্যাপ পাসওয়ার্ড (পরিবর্তন করতে চাইলে)</label>
                    <input type="text" name="password" minlength="6" placeholder="খালি রাখলে আগের পাসওয়ার্ড থাকবে"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
            </div>
        </div>

        <!-- Section 2: Parents & Guardian -->
        <div class="space-y-3 pt-2 border-t border-slate-100">
            <h3 class="text-xs font-extrabold uppercase tracking-wider text-emerald-600">২. পিতা-মাতা ও অভিভাবকের তথ্য</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">পিতার নাম</label>
                    <input type="text" name="father_name" value="{{ old('father_name', $student->father_name) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">মাতার নাম</label>
                    <input type="text" name="mother_name" value="{{ old('mother_name', $student->mother_name) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">অভিভাবকের নাম</label>
                    <input type="text" name="guardian_name" value="{{ old('guardian_name', $student->guardian_name) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">অভিভাবকের সাথে সম্পর্ক</label>
                    <input type="text" name="guardian_relation" value="{{ old('guardian_relation', $student->guardian_relation) }}"
                           placeholder="যেমন: পিতা / মাতা / ভাই"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">অভিভাবকের মোবাইল নম্বর *</label>
                    <input type="text" name="guardian_phone" value="{{ old('guardian_phone', $student->guardian_phone) }}" required
                           class="w-full rounded-xl border-slate-200 text-xs font-mono focus:border-indigo-500 focus:ring-indigo-500">
                </div>
            </div>
        </div>

        <!-- Section 3: Present Address -->
        <div class="space-y-3 pt-2 border-t border-slate-100">
            <h3 class="text-xs font-extrabold uppercase tracking-wider text-sky-600">৩. বর্তমান ঠিকানা</h3>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">গ্রাম / মহল্লা</label>
                    <input type="text" name="present_village" value="{{ old('present_village', $student->present_village) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ডাকঘর</label>
                    <input type="text" name="present_post_office" value="{{ old('present_post_office', $student->present_post_office) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">উপজেলা / থানা</label>
                    <input type="text" name="present_upazila" value="{{ old('present_upazila', $student->present_upazila) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">জেলা</label>
                    <input type="text" name="present_district" value="{{ old('present_district', $student->present_district) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div class="md:col-span-4">
                    <label class="block font-bold text-slate-700 mb-1">পূর্ণ বর্তমান ঠিকানা (ঐচ্ছিক)</label>
                    <input type="text" name="address" value="{{ old('address', $student->address) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
            </div>
        </div>

        <!-- Section 4: Permanent Address -->
        <div class="space-y-3 pt-2 border-t border-slate-100">
            <h3 class="text-xs font-extrabold uppercase tracking-wider text-violet-600">৪. স্থায়ী ঠিকানা</h3>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">গ্রাম / মহল্লা</label>
                    <input type="text" name="permanent_village" value="{{ old('permanent_village', $student->permanent_village) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ডাকঘর</label>
                    <input type="text" name="permanent_post_office" value="{{ old('permanent_post_office', $student->permanent_post_office) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">উপজেলা / থানা</label>
                    <input type="text" name="permanent_upazila" value="{{ old('permanent_upazila', $student->permanent_upazila) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">জেলা</label>
                    <input type="text" name="permanent_district" value="{{ old('permanent_district', $student->permanent_district) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div class="md:col-span-4">
                    <label class="block font-bold text-slate-700 mb-1">পূর্ণ স্থায়ী ঠিকানা (ঐচ্ছিক)</label>
                    <input type="text" name="permanent_address" value="{{ old('permanent_address', $student->permanent_address) }}"
                           class="w-full rounded-xl border-slate-200 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                </div>
            </div>
        </div>

        <!-- Submit Buttons -->
        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
            <button type="button"
                    @click="editMode = false"
                    class="px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition cursor-pointer">
                বাতিল করুন
            </button>
            <button type="submit"
                    class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-sm transition cursor-pointer">
                <i class="fa-solid fa-floppy-disk"></i>
                <span>পরিবর্তন সংরক্ষণ করুন</span>
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/eshikkha-qr.js') }}"></script>
<script>
    (function () {
        const renderFileQr = () => {
            if (window.EShikkhaQr) {
                window.EShikkhaQr.renderAll('.student-file-qr');
            }
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', renderFileQr);
        } else {
            renderFileQr();
        }
    })();
</script>
@endpush
