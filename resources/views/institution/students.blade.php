@extends('layouts.institution')

@section('page_title', 'শিক্ষার্থী ব্যবস্থাপনা ও ভর্তি')

@section('content')
<div class="space-y-6" x-data="{
    addModal: false,
    reportModal: false,
    reportTab: 'send',
    activeStudent: null,
    activeReports: [],
    category: 'দৈনিক অগ্রগতি রিপোর্ট',
    title: '',
    message: '',
    attachmentPreview: null,
    attachmentKind: null,
    attachmentName: '',
    sendSms: true,
    sendApp: true,

    openReportModal(student, reports) {
        this.activeStudent = student;
        this.activeReports = reports || [];
        this.reportTab = 'send';
        this.category = 'দৈনিক অগ্রগতি রিপোর্ট';
        this.title = 'আজকের ক্লাসে পারফরম্যান্স ও অগ্রগতি';
        this.message = '';
        this.clearAttachment();
        this.sendSms = true;
        this.sendApp = true;
        this.reportModal = true;
    },

    setPreset(type, titleText, descText = '') {
        this.category = type;
        this.title = titleText;
        if (descText && !this.message) {
            this.message = descText;
        }
    },

    handleAttachmentChange(e) {
        const file = e.target.files[0];
        if (this.attachmentPreview && this.attachmentPreview.startsWith('blob:')) {
            URL.revokeObjectURL(this.attachmentPreview);
        }
        if (file) {
            this.attachmentName = file.name;
            if (file.type.startsWith('image/')) {
                this.attachmentKind = 'image';
                this.attachmentPreview = URL.createObjectURL(file);
            } else if (file.type.startsWith('video/')) {
                this.attachmentKind = 'video';
                this.attachmentPreview = URL.createObjectURL(file);
            } else if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
                this.attachmentKind = 'pdf';
                this.attachmentPreview = null;
            } else {
                this.attachmentKind = 'file';
                this.attachmentPreview = null;
            }
        } else {
            this.attachmentPreview = null;
            this.attachmentKind = null;
            this.attachmentName = '';
        }
    },

    clearAttachment() {
        if (this.attachmentPreview && this.attachmentPreview.startsWith('blob:')) {
            URL.revokeObjectURL(this.attachmentPreview);
        }
        this.attachmentPreview = null;
        this.attachmentKind = null;
        this.attachmentName = '';
        if (this.$refs.attachmentInput) {
            this.$refs.attachmentInput.value = '';
        }
    }
}">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">শিক্ষার্থী তালিকা</h1>
            <p class="text-xs text-slate-500 mt-1">{{ $institution->name }} এর সকল শ্রেণির শিক্ষার্থী বিবরণ</p>
        </div>

        <div class="flex items-center gap-2.5">
            <a href="{{ route('institution.id-cards', ['tab' => 'student']) }}" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-bold text-xs px-4 py-2.5 rounded-xl flex items-center gap-2 transition">
                <i class="fa-solid fa-id-card"></i>
                <span>স্টুডেন্ট আইডি কার্ড</span>
            </a>
            <button type="button" @click="addModal = true" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs px-4 py-2.5 rounded-xl flex items-center gap-2 shadow-sm transition cursor-pointer">
                <i class="fa-solid fa-user-plus"></i>
                <span>নতুন শিক্ষার্থী ভর্তি করুন</span>
            </button>
        </div>
    </div>

    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-xs space-y-1">
        <div class="font-bold flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
            <span>ফরম জমা দেওয়ার সময় নিচের ত্রুটিগুলো ঠিক করুন:</span>
        </div>
        <ul class="list-disc list-inside space-y-0.5 pl-1">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    @if(session('generated_student_credentials'))
    @php
        $credInfo = session('generated_student_credentials');
    @endphp
    <div class="bg-amber-50 border border-amber-300 p-4 rounded-2xl shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4 text-xs">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center text-base shrink-0">
                <i class="fa-solid fa-key"></i>
            </div>
            <div>
                <div class="font-bold text-amber-950 text-sm">এককালীন অস্থায়ী লগইন তথ্য (নিরাপদে সংরক্ষণ করুন)</div>
                <p class="text-amber-800 mt-0.5">
                    শিক্ষার্থী <strong>{{ $credInfo['name'] }}</strong>-এর জন্য স্বয়ংক্রিয়ভাবে র‍্যান্ডম অস্থায়ী পাসওয়ার্ড তৈরি হয়েছে। প্রথমবার লগইনে পাসওয়ার্ড পরিবর্তন বাধ্যতামূলক। এই পাসওয়ার্ডটি আর দেখানো হবে না।
                </p>
                <div class="mt-2 flex flex-wrap items-center gap-3 font-mono text-xs">
                    <span class="px-2.5 py-1 rounded-lg bg-white border border-amber-200 text-slate-800">ইমেইল: <strong>{{ $credInfo['email'] }}</strong></span>
                    <span class="px-2.5 py-1 rounded-lg bg-white border border-amber-300 text-rose-700">অস্থায়ী পাসওয়ার্ড: <strong>{{ $credInfo['temporary_password'] }}</strong></span>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if(session('generated_id_card'))
    @php
        $cardInfo = session('generated_id_card');
    @endphp
    <div class="bg-gradient-to-r from-emerald-50 via-teal-50 to-indigo-50 border border-emerald-200 p-4 rounded-2xl shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            @if(!empty($cardInfo['photo_url']))
            <img src="{{ $cardInfo['photo_url'] }}" alt="{{ $cardInfo['name'] }}" class="w-14 h-16 rounded-xl object-cover border-2 border-emerald-500 shadow-xs shrink-0">
            @else
            <div class="w-14 h-16 rounded-xl bg-emerald-100 text-emerald-700 font-bold flex items-center justify-center text-lg border-2 border-emerald-500 shrink-0">
                <i class="fa-solid fa-id-card"></i>
            </div>
            @endif
            <div class="space-y-0.5 text-xs">
                <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-bold">
                    <i class="fa-solid fa-wand-magic-sparkles"></i>
                    <span>অটোমেটিক স্টুডেন্ট আইডি কার্ড তৈরি সম্পন্ন</span>
                </div>
                <div class="font-extrabold text-slate-900 text-sm">
                    {{ $cardInfo['name'] }}
                    @if(!empty($cardInfo['roll_number']))
                    <span class="text-emerald-700 font-mono text-xs">(রোল #{{ $cardInfo['roll_number'] }})</span>
                    @endif
                </div>
                <div class="text-slate-600">
                    আইডি কার্ড নং: <span class="font-mono font-bold text-slate-800">{{ $cardInfo['card_number'] }}</span> • প্রোফাইল ছবি সফলভাবে যুক্ত হয়েছে।
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs shrink-0">
            <a href="{{ $cardInfo['id_cards_url'] }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-200 font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-eye text-indigo-600"></i>
                <span>আইডি কার্ড দেখুন</span>
            </a>
            <a href="{{ $cardInfo['download_url'] }}" target="_blank" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-sm transition flex items-center gap-1.5">
                <i class="fa-solid fa-download"></i>
                <span>আইডি কার্ড ডাউনলোড করুন</span>
            </a>
        </div>
    </div>
    @endif

    <!-- Active Academic Year Bar -->
    @if(isset($activeYear))
    <div class="bg-indigo-50 border border-indigo-200 px-4 py-2.5 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-2 flex-wrap">
            <i class="fa-solid fa-graduation-cap text-indigo-600 text-sm"></i>
            <span class="text-slate-600">বর্তমান শিক্ষাবর্ষ:</span>
            <span class="font-bold text-indigo-800 font-mono text-sm">{{ $activeYear->name }}</span>
            <span class="text-slate-500">• এই শিক্ষাবর্ষে এনরোলকৃত শিক্ষার্থী তালিকা প্রদর্শিত হচ্ছে</span>
        </div>
        <div class="flex items-center gap-1.5 flex-wrap">
            @if(isset($allAcademicYears))
            @foreach($allAcademicYears as $ay)
            <a href="{{ route('institution.academic-years.switch', $ay->id) }}" class="px-2.5 py-1 rounded-lg text-xs font-bold font-mono transition {{ ($activeYear->id === $ay->id) ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-200' }}">
                {{ $ay->name }}
            </a>
            @endforeach
            @endif
        </div>
    </div>
    @endif

    <!-- Filters & Search -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('institution.students') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div>
                <label class="block text-slate-500 uppercase font-semibold mb-1">নাম / রোল / মোবাইল</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="অনুসন্ধান করুন..." class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 focus:outline-none focus:border-emerald-500">
            </div>

            <div>
                <label class="block text-slate-500 uppercase font-semibold mb-1">শ্রেণি অনুযায়ী ফিল্টার</label>
                <select name="class_id" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 focus:outline-none focus:border-emerald-500">
                    <option value="all">সকল শ্রেণি</option>
                    @foreach($classes as $c)
                    <option value="{{ $c->id }}" {{ request('class_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2 rounded-xl transition">
                    ফিল্টার
                </button>
                <a href="{{ route('institution.students') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold px-3 py-2 rounded-xl transition">
                    রিসেট
                </a>
            </div>
        </form>
    </div>

    <!-- Students Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-700">
                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[11px] border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-3.5">রোল</th>
                        <th class="px-6 py-3.5">শিক্ষার্থীর নাম ও ভর্তি নম্বর</th>
                        <th class="px-6 py-3.5">শ্রেণি ও বিভাগ</th>
                        <th class="px-6 py-3.5">অভিভাবক ও মোবাইল</th>
                        <th class="px-6 py-3.5">রক্তের গ্রুপ</th>
                        <th class="px-6 py-3.5">স্ট্যাটাস</th>
                        <th class="px-6 py-3.5 text-center">একশন / অভিভাবককে রিপোর্ট</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($students as $st)
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-6 py-4 font-bold text-slate-900 font-mono text-sm">#{{ $st->roll_number }}</td>
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center font-bold text-slate-600 shrink-0">
                                    @if($st->photo_url)
                                    <img src="{{ $st->photo_url }}" alt="{{ $st->name }}" class="w-full h-full object-cover">
                                    @else
                                    <span>{{ mb_substr($st->name, 0, 1) }}</span>
                                    @endif
                                </div>
                                <div>
                                    <a href="{{ route('institution.students.show', $st) }}" class="font-bold text-sm text-slate-900 hover:text-indigo-600 transition">
                                        {{ $st->name }}
                                    </a>
                                    <div class="text-[11px] font-mono text-slate-400 mt-0.5">{{ $st->admission_number }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="font-semibold text-slate-800">{{ $st->academicClass?->name }}</span>
                            @if($st->displayGroupLabel())
                            <div class="text-[11px] text-indigo-600 font-semibold mt-0.5">{{ $st->displayGroupLabel() }}</div>
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-slate-800 font-medium">{{ $st->guardian_name }}</div>
                            <div class="text-[11px] font-mono text-slate-500">{{ $st->guardian_phone }}</div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[11px] font-mono">
                                {{ $st->blood_group ?? 'N/A' }}
                            </span>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-medium bg-emerald-100 text-emerald-800">
                                সক্রিয় (Active)
                            </span>
                        </td>
                        <td class="px-6 py-4 text-center">
                            <div class="inline-flex items-center gap-1.5 flex-wrap justify-center">
                                <a href="{{ route('institution.students.show', $st) }}"
                                   title="শিক্ষার্থীর সম্পূর্ণ ফাইল ও বিস্তারিত তথ্য দেখুন"
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-bold text-[11px] transition">
                                    <i class="fa-solid fa-folder-open"></i>
                                    <span>ফাইল দেখুন</span>
                                </a>
                                <a href="{{ route('institution.students.show', ['student' => $st, 'edit' => 1]) }}"
                                   title="শিক্ষার্থীর তথ্য এডিট করুন"
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 font-bold text-[11px] transition">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    <span>এডিট</span>
                                </a>
                                <a href="{{ route('institution.id-cards.print', ['type' => 'student', 'ids' => [$st->id], 'download' => 1]) }}"
                                   target="_blank"
                                   title="স্টুডেন্ট আইডি কার্ড ডাউনলোড / প্রিন্ট"
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold text-[11px] transition">
                                    <i class="fa-solid fa-id-card"></i>
                                    <span>আইডি কার্ড</span>
                                </a>
                                <button type="button" 
                                        @click="openReportModal(@js($st), @js($st->messages))"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white font-bold text-xs shadow-2xs hover:shadow-sm transition hover:scale-102 cursor-pointer">
                                    <i class="fa-solid fa-paper-plane text-[10px]"></i>
                                    <span>রিপোর্ট / SMS পাঠান</span>
                                    @if($st->messages && $st->messages->count() > 0)
                                    <span class="ml-1 px-1.5 py-0.2 rounded-full bg-white/20 text-[10px] font-mono" title="{{ $st->messages->count() }}টি পূর্বে প্রেরিত রিপোর্ট">
                                        {{ $st->messages->count() }}
                                    </span>
                                    @endif
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center text-slate-400">
                            <div class="space-y-2">
                                <i class="fa-solid fa-user-graduate text-3xl text-slate-300"></i>
                                <div class="font-bold text-slate-600">শিক্ষাবর্ষ {{ $activeYear?->name ?? '' }}-এ কোনো শিক্ষার্থী তালিকাভুক্ত নেই।</div>
                                <div class="text-xs text-slate-400">নতুন শিক্ষার্থী ভর্তি করুন অথবা শিক্ষাবর্ষ ও এনরোলমেন্ট পেজ থেকে শিক্ষার্থীদের এনরোল সম্পন্ন করুন।</div>
                                <div class="pt-2 flex items-center justify-center gap-2">
                                    <button @click="addModal = true" class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition">
                                        + নতুন শিক্ষার্থী ভর্তি
                                    </button>
                                    <a href="{{ route('institution.academic-years') }}" class="px-3.5 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold text-xs border border-indigo-200 transition">
                                        + শিক্ষার্থী এনরোল পেজ
                                    </a>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($students->hasPages())
        <div class="p-4 border-t border-slate-200">
            {{ $students->links() }}
        </div>
        @endif
    </div>

    <!-- Modal: Add Student -->
    <div x-show="addModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-6" style="display: none;">
        <div class="bg-white rounded-3xl max-w-4xl w-full max-h-[90vh] my-auto flex flex-col shadow-2xl relative overflow-hidden border border-slate-200"
             @click.away="addModal = false"
             x-data="{
                photoPreview: null,
                selectedClassName: '',
                selectedGroup: 'science',
                classesMeta: @js($classes->map(fn ($c) => ['name' => $c->name, 'level' => (int) $c->numeric_level])->values()),
                classSupportsGroup() {
                    const name = (this.selectedClassName || '').trim().toLowerCase();
                    if (!name) return false;
                    const match = this.classesMeta.find(c => (c.name || '').trim().toLowerCase() === name);
                    if (match) return match.level >= 9;
                    return /(নবম|দশম|একাদশ|দ্বাদশ|class\s*(9|10|11|12)|\b(9|10|11|12)\b|৯ম|১০ম|১১শ|১২শ|ssc|hsc)/i.test(name);
                },
                sameAddress: false,
                presentVillage: '',
                presentPostOffice: '',
                presentUpazila: '',
                presentDistrict: '',
                permVillage: '',
                permPostOffice: '',
                permUpazila: '',
                permDistrict: '',
                handlePhotoChange(e) {
                    const file = e.target.files[0];
                    if (this.photoPreview && this.photoPreview.startsWith('blob:')) {
                        URL.revokeObjectURL(this.photoPreview);
                    }
                    this.photoPreview = file ? URL.createObjectURL(file) : null;
                },
                syncAddress() {
                    if (this.sameAddress) {
                        this.permVillage = this.presentVillage;
                        this.permPostOffice = this.presentPostOffice;
                        this.permUpazila = this.presentUpazila;
                        this.permDistrict = this.presentDistrict;
                    }
                }
             }">
            <!-- Modal Header -->
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200 bg-white shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-emerald-100 text-emerald-600 flex items-center justify-center text-lg shrink-0">
                        <i class="fa-solid fa-user-plus"></i>
                    </div>
                    <div>
                        <h3 class="text-base sm:text-lg font-bold text-slate-900">নতুন শিক্ষার্থী ভর্তি ফরম</h3>
                        <p class="text-xs text-slate-500">শিক্ষার্থীর যাবতীয় তথ্য ও ছবি পূরণ করে সাবমিট করলেই অটোমেটিক স্টুডেন্ট আইডি কার্ড তৈরি হবে</p>
                    </div>
                </div>
                <button type="button" @click="addModal = false" class="w-9 h-9 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center transition shrink-0">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <!-- Form Content (Scrollable) -->
            <form action="{{ route('institution.students.store') }}" method="POST" enctype="multipart/form-data" class="overflow-y-auto p-5 sm:p-7 space-y-6 text-xs">
                @csrf

                <!-- Section 0: শিক্ষার্থীর প্রোফাইল ও আইডি কার্ড ছবি -->
                <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 flex flex-col sm:flex-row items-start sm:items-center gap-4">
                    <div class="w-20 h-24 rounded-2xl bg-white border-2 border-dashed border-emerald-400 overflow-hidden flex flex-col items-center justify-center text-emerald-600 shrink-0 shadow-2xs">
                        <template x-if="photoPreview">
                            <img :src="photoPreview" alt="Student Photo Preview" class="w-full h-full object-cover">
                        </template>
                        <template x-if="!photoPreview">
                            <div class="text-center p-2">
                                <i class="fa-solid fa-camera text-xl"></i>
                                <div class="text-[9px] font-bold mt-1">পাসপোর্ট ছবি</div>
                            </div>
                        </template>
                    </div>
                    <div class="flex-1 space-y-1.5">
                        <label class="block text-slate-800 font-bold text-xs">
                            শিক্ষার্থীর প্রোফাইল ছবি (বাধ্যতামূলক) <span class="text-rose-500">*</span>
                        </label>
                        <input type="file" name="photo" required accept="image/jpeg,image/png,image/webp" @change="handlePhotoChange($event)"
                               class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-emerald-600 file:text-white hover:file:bg-emerald-700 cursor-pointer">
                        <p class="text-[11px] text-emerald-800 leading-relaxed">
                            <i class="fa-solid fa-shield-halved mr-1"></i>
                            এই ছবিটি শিক্ষার্থীর প্রোফাইল ও অটোমেটিক স্টুডেন্ট আইডি কার্ডে সংরক্ষিত থাকবে। শিক্ষার্থী নিজে প্রোফাইল থেকে ছবি পরিবর্তন বা যুক্ত করতে পারবে না। (JPG/PNG/WEBP, সর্বোচ্চ 4MB)
                        </p>
                    </div>
                </div>

                <!-- Section 1: শিক্ষার্থীর মৌলিক তথ্য -->
                <div class="space-y-3">
                    <div class="flex items-center gap-2 pb-2 border-b border-slate-100 text-slate-800 font-bold text-sm">
                        <i class="fa-solid fa-id-card text-emerald-600"></i>
                        <span>১. শিক্ষার্থীর মৌলিক তথ্য</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        <div class="lg:col-span-1">
                            <label class="block text-slate-700 font-semibold mb-1">শিক্ষার্থীর পূর্ণ নাম *</label>
                            <input type="text" name="name" required placeholder="যেমন: তানভীর আহমেদ" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">শিক্ষার্থীর ইমেইল (Gmail — অ্যাপ লগইন) *</label>
                            <input type="email" name="email" required placeholder="যেমন: student@gmail.com" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                            <p class="text-[10px] text-indigo-600 mt-0.5">এই Gmail দিয়েই স্টুডেন্ট অ্যাপে লগইন করতে হবে</p>
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">অ্যাপ পাসওয়ার্ড (ঐচ্ছিক)</label>
                            <input type="text" name="password" minlength="6" placeholder="খালি রাখলে ডিফল্ট: 123456" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-slate-700 font-semibold">শ্রেণি (Class) *</label>
                                <span class="text-[10px] text-emerald-600 font-medium">নির্বাচন বা টাইপ</span>
                            </div>
                            <input type="text" name="class_name" x-model="selectedClassName" required list="classes-list" placeholder="যেমন: অষ্টম শ্রেণি, নবম শ্রেণি, দশম শ্রেণি" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                            <datalist id="classes-list">
                                @foreach($classes as $c)
                                <option value="{{ $c->name }}"></option>
                                @endforeach
                            </datalist>
                        </div>

                        <div x-show="classSupportsGroup()" style="display: none;">
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-slate-700 font-semibold">বিভাগ / গ্রুপ (Group) *</label>
                                <span class="text-[10px] text-indigo-600 font-semibold">৯ম–১০ম শ্রেণি</span>
                            </div>
                            <select name="group" x-model="selectedGroup" :disabled="!classSupportsGroup()" :required="classSupportsGroup()" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                                <option value="science">বিজ্ঞান (Science)</option>
                                <option value="humanities">মানবিক (Arts)</option>
                                <option value="business">ব্যবসায় শিক্ষা (Commerce)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">ক্লাস রোল নম্বর *</label>
                            <input type="number" name="roll_number" required placeholder="যেমন: ১, ১২" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">লিঙ্গ (Gender) *</label>
                            <select name="gender" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                                <option value="">-- লিঙ্গ নির্বাচন করুন --</option>
                                <option value="male">পুরুষ (Male)</option>
                                <option value="female">মহিলা (Female)</option>
                                <option value="other">তৃতীয় লিঙ্গ / অন্যান্য (Third Gender / Other)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">রক্তের গ্রুপ (Blood Group)</label>
                            <select name="blood_group" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                                <option value="">-- রক্তের গ্রুপ নির্বাচন করুন --</option>
                                <option value="A+">A+ (A Positive)</option>
                                <option value="A-">A- (A Negative)</option>
                                <option value="B+">B+ (B Positive)</option>
                                <option value="B-">B- (B Negative)</option>
                                <option value="O+">O+ (O Positive)</option>
                                <option value="O-">O- (O Negative)</option>
                                <option value="AB+">AB+ (AB Positive)</option>
                                <option value="AB-">AB- (AB Negative)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">জন্ম তারিখ (Date of Birth)</label>
                            <input type="date" name="dob" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-slate-700 font-semibold mb-1">জন্ম নিবন্ধন নম্বর (Birth Certificate No.)</label>
                            <input type="text" name="birth_certificate_no" maxlength="60" placeholder="ডুপ্লিকেট ভর্তি ঠেকাতে জন্ম নিবন্ধন নম্বর দিন (ঐচ্ছিক)" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>
                    </div>
                </div>

                <!-- Section 2: পিতা-মাতা ও যোগাযোগের তথ্য -->
                <div class="space-y-3 pt-2">
                    <div class="flex items-center gap-2 pb-2 border-b border-slate-100 text-slate-800 font-bold text-sm">
                        <i class="fa-solid fa-users text-emerald-600"></i>
                        <span>২. পিতা-মাতা ও যোগাযোগের তথ্য</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">পিতার নাম (Father's Name)</label>
                            <input type="text" name="father_name" placeholder="পিতার পূর্ণ নাম" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">মাতার নাম (Mother's Name)</label>
                            <input type="text" name="mother_name" placeholder="মাতার পূর্ণ নাম" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">অভিভাবকের মোবাইল নম্বর *</label>
                            <input type="text" name="guardian_phone" required placeholder="017XXXXXXXX" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                            <span class="inline-flex items-center gap-1 text-[10px] text-amber-700 font-medium bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200 mt-1">
                                <i class="fa-solid fa-circle-info"></i>
                                <span>শুধুমাত্র অ্যাপের ভেতর মেসেজিংয়ের জন্য, কোনো সাধারণ এসএমএস নয়</span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Section 3: বর্তমান ঠিকানা -->
                <div class="space-y-3 pt-2">
                    <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                        <div class="flex items-center gap-2 text-slate-800 font-bold text-sm">
                            <i class="fa-solid fa-map-location-dot text-emerald-600"></i>
                            <span>৩. বর্তমান ঠিকানা (Present Address)</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">বাসার ঠিকানা / হোল্ডিং নং / গ্রাম</label>
                            <input type="text" name="present_village" x-model="presentVillage" @input="syncAddress()" placeholder="যেমন: বাসা নং ১২, রোড ৩, গ্রাম" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">ডাকঘর / পোস্ট অফিস</label>
                            <input type="text" name="present_post_office" x-model="presentPostOffice" @input="syncAddress()" placeholder="যেমন: ধানমন্ডি - ১২০৫" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">উপজেলা বা থানা</label>
                            <input type="text" name="present_upazila" x-model="presentUpazila" @input="syncAddress()" placeholder="যেমন: ধানমন্ডি থানা" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">জেলা</label>
                            <input type="text" name="present_district" x-model="presentDistrict" @input="syncAddress()" placeholder="যেমন: ঢাকা" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>
                    </div>
                </div>

                <!-- Section 4: স্থায়ী ঠিকানা -->
                <div class="space-y-3 pt-2">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2 border-b border-slate-100">
                        <div class="flex items-center gap-2 text-slate-800 font-bold text-sm">
                            <i class="fa-solid fa-house-chimney text-emerald-600"></i>
                            <span>৪. স্থায়ী ঠিকানা (Permanent Address)</span>
                        </div>
                        <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-lg border border-emerald-200 hover:bg-emerald-100 transition">
                            <input type="checkbox" x-model="sameAddress" @change="syncAddress()" class="rounded border-emerald-400 text-emerald-600 focus:ring-emerald-500">
                            <span>স্থায়ী ঠিকানা বর্তমান ঠিকানার অনুরূপ</span>
                        </label>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">বাসার ঠিকানা / হোল্ডিং নং / গ্রাম</label>
                            <input type="text" name="permanent_village" x-model="permVillage" placeholder="গ্রাম / হোল্ডিং নম্বর" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">ডাকঘর / পোস্ট অফিস</label>
                            <input type="text" name="permanent_post_office" x-model="permPostOffice" placeholder="পোস্ট অফিসের নাম" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">উপজেলা বা থানা</label>
                            <input type="text" name="permanent_upazila" x-model="permUpazila" placeholder="উপজেলা / থানা" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>

                        <div>
                            <label class="block text-slate-700 font-semibold mb-1">জেলা</label>
                            <input type="text" name="permanent_district" x-model="permDistrict" placeholder="জেলার নাম" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 focus:bg-white text-slate-800 transition">
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200">
                    <button type="button" @click="addModal = false" class="px-5 py-2.5 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 transition">
                        বাতিল
                    </button>
                    <button type="submit" class="px-6 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm flex items-center gap-2 transition">
                        <i class="fa-solid fa-check"></i>
                        <span>ভর্তি নিশ্চিত করুন</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Send Individual Report / SMS to Specific Student Guardian -->
    <div x-show="reportModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-6" style="display: none;">
        <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[92vh] my-auto flex flex-col shadow-2xl relative overflow-hidden border border-slate-200"
             @click.away="reportModal = false">
            
            <!-- Modal Header -->
            <div class="bg-gradient-to-r from-blue-600 via-indigo-600 to-purple-600 text-white p-5 sm:p-6 flex items-center justify-between">
                <div class="flex items-center gap-3.5">
                    <div class="w-11 h-11 rounded-2xl bg-white/10 backdrop-blur-md flex items-center justify-center text-lg shadow-inner">
                        <i class="fa-solid fa-paper-plane"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="font-bold text-base sm:text-lg">অভিভাবককে একক রিপোর্ট ও SMS পাঠান</h3>
                            <span class="text-[10px] font-mono bg-white/20 px-2 py-0.5 rounded-full">একক শিক্ষার্থী</span>
                        </div>
                        <p class="text-xs text-blue-100 mt-0.5">
                            শুধু নির্বাচিত শিক্ষার্থীর অভিভাবকের অ্যাপে সরাসরি রিপোর্ট, ছবি ও নোটিফিকেশন প্রদান করুন
                        </p>
                    </div>
                </div>

                <button type="button" @click="reportModal = false" class="w-8 h-8 rounded-xl bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <!-- Target Student & Guardian Info Banner -->
            <div class="bg-slate-50 border-b border-slate-200 px-5 sm:px-6 py-3.5 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-indigo-100 text-indigo-700 font-bold flex items-center justify-center text-xs">
                        <i class="fa-solid fa-user-graduate"></i>
                    </div>
                    <div>
                        <div class="font-extrabold text-slate-900 text-sm flex items-center gap-2">
                            <span x-text="activeStudent?.name"></span>
                            <span class="text-slate-400 font-normal">|</span>
                            <span class="text-indigo-600 font-mono font-bold" x-text="'রোল #' + (activeStudent?.roll_number || '')"></span>
                        </div>
                        <div class="text-slate-500 text-[11px] mt-0.5">
                            <span x-text="activeStudent?.academic_class?.name || 'শ্রেণি'"></span>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-slate-200 rounded-xl px-3 py-1.5 text-right">
                    <div class="text-[10px] text-slate-400 font-semibold uppercase">অভিভাবক</div>
                    <div class="font-bold text-slate-800" x-text="activeStudent?.guardian_name || 'অভিভাবকের নাম নেই'"></div>
                    <div class="text-[11px] font-mono text-emerald-600 font-bold" x-text="activeStudent?.guardian_phone || 'মোবাইল নেই'"></div>
                </div>
            </div>

            <!-- Tabs: নতুন রিপোর্ট পাঠান vs পূর্বের ইতিহাস -->
            <div class="px-5 sm:px-6 pt-3 border-b border-slate-200 flex items-center gap-4 text-xs bg-white">
                <button type="button" @click="reportTab = 'send'" 
                        :class="reportTab === 'send' ? 'text-blue-600 font-extrabold border-b-2 border-blue-600 pb-2.5' : 'text-slate-500 hover:text-slate-800 font-semibold pb-2.5'"
                        class="flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-pen-fancy"></i>
                    <span>নতুন রিপোর্ট / SMS লিখুন</span>
                </button>
                <button type="button" @click="reportTab = 'history'" 
                        :class="reportTab === 'history' ? 'text-blue-600 font-extrabold border-b-2 border-blue-600 pb-2.5' : 'text-slate-500 hover:text-slate-800 font-semibold pb-2.5'"
                        class="flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>পূর্বে পাঠানো রিপোর্ট (<span x-text="activeReports.length"></span>)</span>
                </button>
            </div>

            <!-- TAB 1: FORM TO SEND REPORT -->
            <div x-show="reportTab === 'send'" class="p-5 sm:p-6 overflow-y-auto space-y-4 text-xs">
                <form :action="'/institution/students/' + (activeStudent?.id || 0) + '/send-report'" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf

                    <!-- Quick Preset Buttons -->
                    <div>
                        <label class="block text-slate-600 font-bold mb-1.5">দ্রুত বিষয় নির্বাচন (Presets):</label>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button type="button" @click="setPreset('দৈনিক অগ্রগতি রিপোর্ট', 'আজকের ক্লাসে পারফরম্যান্স ও পাঠোন্নতি')" class="px-2.5 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 font-semibold border border-blue-200 transition">
                                📊 অগ্রগতি রিপোর্ট
                            </button>
                            <button type="button" @click="setPreset('উপস্থিতি সংক্রান্ত', 'আজকের ক্লাসে অনুপস্থিতি / দেরি সতর্কতা')" class="px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 font-semibold border border-amber-200 transition">
                                ⏱️ উপস্থিতি সতর্কতা
                            </button>
                            <button type="button" @click="setPreset('শ্রেণি পরীক্ষা / হোমওয়ার্ক', 'ক্লাস টেস্ট ও হোমওয়ার্ক সংক্রান্ত রিপোর্ট')" class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-semibold border border-emerald-200 transition">
                                📝 পরীক্ষা / হোমওয়ার্ক
                            </button>
                            <button type="button" @click="setPreset('আচরণ / শৃঙ্খলা', 'শ্রেণিকক্ষে আচরণ ও শৃঙ্খলা সংক্রান্ত নোটিশ')" class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-800 font-semibold border border-rose-200 transition">
                                ⚠️ শৃঙ্খলা সংক্রান্ত
                            </button>
                            <button type="button" @click="setPreset('জরুরী নোটিশ', 'জরুরী নোটিশ ও বিশেষ বার্তা')" class="px-2.5 py-1 rounded-lg bg-purple-50 hover:bg-purple-100 text-purple-800 font-semibold border border-purple-200 transition">
                                🔔 জরুরী নোটিশ
                            </button>
                        </div>
                    </div>

                    <!-- Category & Title Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-slate-700 font-bold mb-1">রিপোর্টের ধরন / ক্যাটাগরি <span class="text-rose-500">*</span></label>
                            <select name="category" x-model="category" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 focus:outline-none focus:border-blue-500 font-semibold">
                                <option value="দৈনিক অগ্রগতি রিপোর্ট">দৈনিক অগ্রগতি রিপোর্ট</option>
                                <option value="উপস্থিতি সংক্রান্ত">উপস্থিতি সংক্রান্ত</option>
                                <option value="শ্রেণি পরীক্ষা / হোমওয়ার্ক">শ্রেণি পরীক্ষা / হোমওয়ার্ক</option>
                                <option value="আচরণ / শৃঙ্খলা">আচরণ / শৃঙ্খলা</option>
                                <option value="স্বাস্থ্য সংক্রান্ত">স্বাস্থ্য সংক্রান্ত</option>
                                <option value="জরুরী নোটিশ">জরুরী নোটিশ</option>
                                <option value="সাধারণ বার্তা">সাধারণ বার্তা</option>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-slate-700 font-bold mb-1">রিপোর্টের শিরোনাম / বিষয় <span class="text-rose-500">*</span></label>
                            <input type="text" name="title" x-model="title" required placeholder="যেমন: আজকের ক্লাসে মনোযোগ ও উপস্থিতি রিপোর্ট" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 focus:outline-none focus:border-blue-500 font-bold">
                        </div>
                    </div>

                    <!-- Message Textarea ("কিছু লিখে") -->
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="text-slate-700 font-bold">বার্তা / বিস্তারিত বিবরণ <span class="text-rose-500">*</span></label>
                            <span class="text-[10px] text-slate-400 font-mono" x-text="message.length + ' অক্ষর'"></span>
                        </div>
                        <textarea name="message" x-model="message" required rows="4" placeholder="অভিভাবকের উদ্দেশ্যে বিস্তারিত বার্তা বা রিপোর্ট লিখুন..." class="w-full bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:border-blue-500 leading-relaxed"></textarea>
                    </div>

                    <!-- Media / File Upload (Image, Video, PDF, Documents) -->
                    <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-2xl space-y-2">
                        <label class="block text-slate-700 font-bold flex items-center justify-between gap-2 flex-wrap">
                            <span class="flex items-center gap-1.5">
                                <i class="fa-solid fa-paperclip text-blue-600"></i>
                                <span>ছবি, ভিডিও, পিডিএফ (PDF) বা যেকোনো ফাইল যুক্ত করুন:</span>
                            </span>
                            <span class="text-[10px] font-normal text-slate-500">ঐচ্ছিক (JPG, PNG, MP4, MOV, PDF, DOC - সর্বোচ্চ 50MB)</span>
                        </label>

                        <div class="flex items-center gap-3">
                            <input type="file" name="attachment" x-ref="attachmentInput" @change="handleAttachmentChange($event)" accept="image/*,video/*,application/pdf,.doc,.docx,.xls,.xlsx,.txt" class="w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer">
                        </div>

                        <!-- Live Attachment Preview -->
                        <div x-show="attachmentKind" class="pt-2 relative inline-block max-w-full">
                            <template x-if="attachmentKind === 'image'">
                                <img :src="attachmentPreview" alt="Report Attachment Preview" class="max-h-40 rounded-xl border border-slate-300 shadow-sm object-cover">
                            </template>
                            <template x-if="attachmentKind === 'video'">
                                <video :src="attachmentPreview" controls class="max-h-48 rounded-xl border border-slate-300 shadow-sm bg-black"></video>
                            </template>
                            <template x-if="attachmentKind === 'pdf' || attachmentKind === 'file'">
                                <div class="inline-flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl bg-white border border-slate-300 shadow-2xs">
                                    <i class="fa-solid text-lg" :class="attachmentKind === 'pdf' ? 'fa-file-pdf text-rose-600' : 'fa-file-lines text-blue-600'"></i>
                                    <span class="font-bold text-slate-700 text-xs max-w-xs truncate" x-text="attachmentName"></span>
                                </div>
                            </template>
                            <button type="button" @click="clearAttachment()" class="absolute -top-1 -right-1 w-6 h-6 rounded-full bg-rose-600 text-white flex items-center justify-center text-xs shadow-md hover:bg-rose-700 transition">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Delivery Channels -->
                    <div class="p-3.5 bg-indigo-50/70 border border-indigo-100 rounded-2xl space-y-2">
                        <div class="font-bold text-indigo-900 text-xs flex items-center gap-1.5">
                            <i class="fa-solid fa-bullhorn text-indigo-600"></i>
                            <span>ডেলিভারি মাধ্যম নির্বাচন:</span>
                        </div>

                        <div class="flex flex-col sm:flex-row sm:items-center gap-4 text-xs">
                            <label class="flex items-center gap-2 cursor-pointer font-semibold text-slate-800">
                                <input type="checkbox" name="send_app" value="1" x-model="sendApp" checked class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                <span>অভিভাবক অ্যাপে লাইভ রিপোর্ট প্রদান (In-App)</span>
                            </label>

                            <label class="flex items-center gap-2 cursor-pointer font-semibold text-slate-800">
                                <input type="checkbox" name="send_sms" value="1" x-model="sendSms" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                <span>অভিভাবকের মোবাইলে সরাসরি SMS পাঠান</span>
                            </label>
                        </div>
                    </div>

                    <!-- Submit Actions -->
                    <div class="flex items-center justify-end gap-3 pt-2 border-t border-slate-200">
                        <button type="button" @click="reportModal = false" class="px-4 py-2.5 rounded-xl font-semibold text-slate-600 hover:bg-slate-100 transition">
                            বাতিল
                        </button>
                        <button type="submit" class="px-6 py-2.5 rounded-xl font-bold text-white bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 shadow-md transition flex items-center gap-2">
                            <i class="fa-solid fa-paper-plane"></i>
                            <span>অভিভাবককে রিপোর্ট পাঠান</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- TAB 2: SENT REPORTS HISTORY -->
            <div x-show="reportTab === 'history'" class="p-5 sm:p-6 overflow-y-auto space-y-3 text-xs max-h-[60vh]">
                <template x-if="activeReports.length === 0">
                    <div class="text-center py-12 text-slate-400 space-y-2">
                        <i class="fa-regular fa-folder-open text-3xl text-slate-300"></i>
                        <div class="font-bold text-slate-600">এই শিক্ষার্থীর অভিভাবককে পূর্বে কোনো রিপোর্ট পাঠানো হয়নি।</div>
                        <div class="text-xs">নতুন রিপোর্ট তৈরি করতে 'নতুন রিপোর্ট / SMS লিখুন' ট্যাবে যান।</div>
                    </div>
                </template>

                <template x-for="(rep, idx) in activeReports" :key="'rep-' + idx">
                    <div class="p-4 rounded-2xl border border-slate-200 bg-white shadow-2xs space-y-2 hover:border-blue-300 transition">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-blue-100 text-blue-800" x-text="rep.category || 'রিপোর্ট'"></span>
                                <h4 class="font-bold text-slate-900 text-sm" x-text="rep.title"></h4>
                            </div>
                            <div class="flex items-center gap-2 text-[10px] text-slate-400 font-mono">
                                <span x-text="new Date(rep.created_at).toLocaleString('bn-BD', { dateStyle: 'medium', timeStyle: 'short' })"></span>
                                <span x-show="rep.is_read" class="px-1.5 py-0.2 rounded bg-emerald-100 text-emerald-800 font-bold">পড়া হয়েছে</span>
                                <span x-show="!rep.is_read" class="px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 font-bold">অপঠিত</span>
                                <span x-show="rep.sent_via_sms" class="px-1.5 py-0.2 rounded bg-purple-100 text-purple-800 font-bold">SMS প্রেরিত</span>
                            </div>
                        </div>

                        <p class="text-slate-700 leading-relaxed text-xs whitespace-pre-line" x-text="rep.message"></p>

                        <!-- Attached Media / File -->
                        <template x-if="rep.attachment_url">
                            <div class="pt-2 space-y-2">
                                <template x-if="rep.attachment_type === 'video'">
                                    <video :src="rep.attachment_url" controls class="max-h-48 rounded-xl border border-slate-200 bg-black"></video>
                                </template>
                                <a :href="rep.attachment_url" target="_blank" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-slate-50 hover:bg-blue-50 border border-slate-200 text-blue-600 font-bold text-xs transition">
                                    <i class="fa-solid" :class="rep.attachment_type === 'video' ? 'fa-video text-purple-600' : (rep.attachment_type === 'pdf' ? 'fa-file-pdf text-rose-600' : (rep.attachment_type === 'image' ? 'fa-image text-blue-600' : 'fa-paperclip text-slate-600'))"></i>
                                    <span x-text="rep.attachment_type === 'video' ? 'সংযুক্ত ভিডিও দেখুন / ডাউনলোড' : (rep.attachment_type === 'pdf' ? 'সংযুক্ত PDF ফাইল দেখুন' : (rep.attachment_type === 'image' ? 'সংযুক্ত ছবি দেখুন' : 'সংযুক্ত ফাইল দেখুন'))"></span>
                                    <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                                </a>
                            </div>
                        </template>

                        <div class="pt-1 text-[10px] text-slate-400 flex items-center justify-between border-t border-slate-100">
                            <span>প্রেরক: <strong class="text-slate-600" x-text="rep.sender_name"></strong> (<span x-text="rep.sender_role"></span>)</span>
                            <span x-show="rep.sms_phone" class="font-mono">মোবাইল: <span x-text="rep.sms_phone"></span></span>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
@endsection
