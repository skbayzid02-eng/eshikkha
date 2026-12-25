@extends('layouts.institution')

@section('page_title', 'শিক্ষক ও স্টাফ ব্যবস্থাপনা')

@section('content')
<div class="space-y-6" x-data="{
    addModal: false,
    reportModal: false,
    reportTab: 'send',
    activeTeacher: null,
    activeReports: [],
    category: 'জরুরী নির্দেশনা',
    title: '',
    message: '',
    attachmentPreview: null,
    attachmentKind: null,
    attachmentName: '',
    sendSms: true,
    sendApp: true,

    openReportModal(teacher, reports) {
        this.activeTeacher = teacher;
        this.activeReports = reports || [];
        this.reportTab = 'send';
        this.category = 'জরুরী নির্দেশনা';
        this.title = 'অফিসিয়াল নির্দেশনা ও বার্তা';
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
            <h1 class="text-2xl font-bold text-slate-900">শিক্ষক ও স্টাফ তালিকা</h1>
            <p class="text-xs text-slate-500 mt-1">{{ $institution->name }} এর অনুষদ সদস্য ও দায়িত্বপ্রাপ্ত শিক্ষকগণ</p>
        </div>

        <div class="flex items-center gap-2.5">
            <a href="{{ route('institution.id-cards', ['tab' => 'teacher']) }}" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-bold text-xs px-4 py-2.5 rounded-xl flex items-center gap-2 transition">
                <i class="fa-solid fa-id-card"></i>
                <span>শিক্ষক আইডি কার্ড</span>
            </a>
            <button type="button" @click="addModal = true" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs px-4 py-2.5 rounded-xl flex items-center gap-2 shadow-sm transition cursor-pointer">
                <i class="fa-solid fa-user-plus"></i>
                <span>নতুন শিক্ষক যুক্ত করুন</span>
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

    @if(session('generated_id_card'))
    @php
        $cardInfo = session('generated_id_card');
    @endphp
    <div class="bg-gradient-to-r from-indigo-50 via-blue-50 to-emerald-50 border border-indigo-200 p-4 rounded-2xl shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            @if(!empty($cardInfo['photo_url']))
            <img src="{{ $cardInfo['photo_url'] }}" alt="{{ $cardInfo['name'] }}" class="w-14 h-16 rounded-xl object-cover border-2 border-indigo-500 shadow-xs shrink-0">
            @else
            <div class="w-14 h-16 rounded-xl bg-indigo-100 text-indigo-700 font-bold flex items-center justify-center text-lg border-2 border-indigo-500 shrink-0">
                <i class="fa-solid fa-id-card"></i>
            </div>
            @endif
            <div class="space-y-0.5 text-xs">
                <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-indigo-600 text-white text-[10px] font-bold">
                    <i class="fa-solid fa-wand-magic-sparkles"></i>
                    <span>অটোমেটিক শিক্ষক আইডি কার্ড তৈরি সম্পন্ন</span>
                </div>
                <div class="font-extrabold text-slate-900 text-sm">{{ $cardInfo['name'] }}</div>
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
            <a href="{{ $cardInfo['download_url'] }}" target="_blank" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold shadow-sm transition flex items-center gap-1.5">
                <i class="fa-solid fa-download"></i>
                <span>আইডি কার্ড ডাউনলোড করুন</span>
            </a>
        </div>
    </div>
    @endif

    <!-- Teachers Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-700">
                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[11px] border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-3.5">শিক্ষকের নাম ও আইডি</th>
                        <th class="px-6 py-3.5">পদবী (Designation)</th>
                        <th class="px-6 py-3.5">বিভাগ (Department)</th>
                        <th class="px-6 py-3.5">মোবাইল ও ইমেইল</th>
                        <th class="px-6 py-3.5">শিক্ষাগত যোগ্যতা</th>
                        <th class="px-6 py-3.5 text-center">স্ট্যাটাস</th>
                        <th class="px-6 py-3.5 text-center">একশন / শিক্ষককে বার্তা</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($teachers as $t)
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center font-bold text-slate-600 shrink-0">
                                    @if($t->photo_url)
                                    <img src="{{ $t->photo_url }}" alt="{{ $t->name }}" class="w-full h-full object-cover">
                                    @else
                                    <span>{{ mb_substr($t->name, 0, 1) }}</span>
                                    @endif
                                </div>
                                <div>
                                    <div class="font-bold text-sm text-slate-900">{{ $t->name }}</div>
                                    <div class="text-[11px] font-mono text-emerald-600 font-semibold mt-0.5">{{ $t->employee_id }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 font-semibold text-slate-800">{{ $t->designation }}</td>
                        <td class="px-6 py-4">
                            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 font-medium text-[11px]">
                                {{ $t->department }}
                            </span>
                        </td>
                        <td class="px-6 py-4">
                            <div class="font-mono text-slate-800">{{ $t->phone }}</div>
                            <div class="text-[11px] text-slate-400">{{ $t->email }}</div>
                        </td>
                        <td class="px-6 py-4 text-slate-600">{{ $t->qualification ?? 'উল্লেখ নেই' }}</td>
                        <td class="px-6 py-4 text-center">
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-medium bg-emerald-100 text-emerald-800">
                                সক্রিয় (Active)
                            </span>
                        </td>
                        <td class="px-6 py-4 text-center">
                            <div class="inline-flex items-center gap-1.5 flex-wrap justify-center">
                                <a href="{{ route('institution.id-cards.print', ['type' => 'teacher', 'ids' => [$t->id], 'download' => 1]) }}"
                                   target="_blank"
                                   title="শিক্ষক আইডি কার্ড ডাউনলোড / প্রিন্ট"
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-bold text-[11px] transition">
                                    <i class="fa-solid fa-id-card"></i>
                                    <span>আইডি কার্ড</span>
                                </a>
                                <button type="button"
                                        @click="openReportModal(@js($t), @js($t->messages))"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-[11px] shadow-2xs transition cursor-pointer">
                                    <i class="fa-solid fa-paper-plane"></i>
                                    <span>রিপোর্ট / SMS পাঠান</span>
                                    @if($t->messages->count() > 0)
                                    <span class="ml-1 px-1.5 py-0.2 rounded-full bg-white/20 text-[10px] font-mono" title="{{ $t->messages->count() }}টি পূর্বে প্রেরিত বার্তা">
                                        {{ $t->messages->count() }}
                                    </span>
                                    @endif
                                </button>
                                <form action="{{ route('institution.teachers.status', $t) }}" method="POST" class="inline-flex">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $t->status === 'active' ? 'suspended' : 'active' }}">
                                    <button type="submit"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl font-bold text-[11px] border transition cursor-pointer {{ $t->status === 'active' ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border-emerald-200' }}"
                                            title="{{ $t->status === 'active' ? 'শিক্ষকের অ্যাকাউন্ট স্থগিত (Suspend) করুন' : 'শিক্ষকের অ্যাকাউন্ট পুনরায় সক্রিয় করুন' }}">
                                        <i class="fa-solid {{ $t->status === 'active' ? 'fa-user-slash' : 'fa-user-check' }}"></i>
                                        <span>{{ $t->status === 'active' ? 'স্থগিত' : 'সক্রিয়' }}</span>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center text-slate-400">কোনো শিক্ষক পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($teachers->hasPages())
        <div class="px-6 py-4 border-t border-slate-100">
            {{ $teachers->links() }}
        </div>
        @endif
    </div>

    <!-- Modal: Add Teacher -->
    <div x-show="addModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/60 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;">
        <div class="bg-white rounded-3xl max-w-xl w-full p-6 sm:p-8 shadow-2xl relative"
             @click.away="addModal = false"
             x-data="{
                teacherPhotoPreview: null,
                handleTeacherPhotoChange(e) {
                    const file = e.target.files[0];
                    if (this.teacherPhotoPreview && this.teacherPhotoPreview.startsWith('blob:')) {
                        URL.revokeObjectURL(this.teacherPhotoPreview);
                    }
                    this.teacherPhotoPreview = file ? URL.createObjectURL(file) : null;
                }
             }">
            <div class="flex items-center justify-between pb-4 border-b border-slate-200 mb-6">
                <h3 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-chalkboard-user text-emerald-600"></i>
                    <span>নতুন শিক্ষক নিবন্ধন ফরম</span>
                </h3>
                <button type="button" @click="addModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>

            <form action="{{ route('institution.teachers.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4 text-xs">
                @csrf

                <!-- Teacher Profile Photo -->
                <div class="p-3.5 rounded-2xl bg-emerald-50/70 border border-emerald-200 flex items-center gap-3.5">
                    <div class="w-16 h-20 rounded-xl bg-white border-2 border-dashed border-emerald-400 overflow-hidden flex flex-col items-center justify-center text-emerald-600 shrink-0">
                        <template x-if="teacherPhotoPreview">
                            <img :src="teacherPhotoPreview" alt="Teacher Photo Preview" class="w-full h-full object-cover">
                        </template>
                        <template x-if="!teacherPhotoPreview">
                            <div class="text-center p-1">
                                <i class="fa-solid fa-camera text-base"></i>
                                <div class="text-[8px] font-bold mt-0.5">ছবি দিন</div>
                            </div>
                        </template>
                    </div>
                    <div class="flex-1 space-y-1">
                        <label class="block text-slate-800 font-bold">শিক্ষকের প্রোফাইল ছবি (বাধ্যতামূলক) <span class="text-rose-500">*</span></label>
                        <input type="file" name="photo" required accept="image/jpeg,image/png,image/webp" @change="handleTeacherPhotoChange($event)"
                               class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-600 file:text-white hover:file:bg-emerald-700 cursor-pointer">
                        <p class="text-[10px] text-emerald-800">
                            এই ছবিটি শিক্ষকের প্রোফাইল ও অটোমেটিক আইডি কার্ডে যুক্ত হবে। শিক্ষক নিজে প্রোফাইল থেকে ছবি পরিবর্তন করতে পারবেন না।
                        </p>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label class="block text-slate-700 font-semibold mb-1">শিক্ষকের পূর্ণ নাম *</label>
                        <input type="text" name="name" required placeholder="যেমন: ড. মুহাম্মদ শফিকুর রহমান" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">পদবী (Designation) *</label>
                        <input type="text" name="designation" required placeholder="যেমন: সিনিয়র সহকারী শিক্ষক / মুহাদ্দিস" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">বিভাগ (Department) *</label>
                        <input type="text" name="department" required placeholder="যেমন: গণিত / আরবি ও কুরআন / ইংরেজি" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">মোবাইল নম্বর *</label>
                        <input type="text" name="phone" required placeholder="017XXXXXXXX" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">ইমেইল *</label>
                        <input type="email" name="email" required placeholder="teacher@institution.edu.bd" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">লগইন পাসওয়ার্ড (ঐচ্ছিক)</label>
                        <input type="password" name="password" minlength="6" placeholder="কমপক্ষে ৬ অক্ষর (ফাঁকা রাখলে অটো তৈরি হবে)" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">শিক্ষাগত যোগ্যতা</label>
                        <input type="text" name="qualification" placeholder="যেমন: M.Sc in Physics (DU), B.Ed" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200">
                    <button type="button" @click="addModal = false" class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100">বাতিল</button>
                    <button type="submit" class="px-6 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm">সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Send Individual Report / SMS / Media to Specific Teacher -->
    <div x-show="reportModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-6" style="display: none;">
        <div class="bg-white rounded-3xl max-w-2xl w-full shadow-2xl overflow-hidden flex flex-col max-h-[92vh]"
             @click.away="reportModal = false">

            <!-- Modal Header -->
            <div class="bg-gradient-to-r from-blue-600 to-indigo-700 px-6 py-4 flex items-center justify-between text-white shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center text-lg">
                        <i class="fa-solid fa-chalkboard-user"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-base sm:text-lg">শিক্ষককে একক বার্তা, ফাইল ও SMS পাঠান</h3>
                        <p class="text-[11px] text-blue-100">
                            শুধু নির্বাচিত শিক্ষকের মোবাইল ও অ্যাপে সরাসরি বার্তা, ছবি, ভিডিও বা PDF পাঠান
                        </p>
                    </div>
                </div>
                <button type="button" @click="reportModal = false" class="w-8 h-8 rounded-xl bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <!-- Selected Teacher Summary -->
            <div class="bg-slate-50 px-6 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs shrink-0" x-show="activeTeacher">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-700 font-bold flex items-center justify-center text-sm" x-text="activeTeacher?.name ? activeTeacher.name.charAt(0) : 'T'"></div>
                    <div>
                        <div class="font-bold text-slate-900 text-sm">
                            <span x-text="activeTeacher?.name"></span>
                            <span class="text-xs font-mono text-emerald-600 font-semibold ml-1" x-text="activeTeacher?.employee_id"></span>
                        </div>
                        <div class="text-[11px] text-slate-500">
                            <span x-text="activeTeacher?.designation"></span>
                            <span x-show="activeTeacher?.department"> • <span x-text="activeTeacher?.department"></span></span>
                        </div>
                    </div>
                </div>
                <div class="bg-emerald-50 border border-emerald-200 px-3 py-1.5 rounded-xl text-right">
                    <div class="text-[10px] text-emerald-700 font-semibold">শিক্ষকের মোবাইল</div>
                    <div class="font-bold text-emerald-900 font-mono" x-text="activeTeacher?.phone || 'নম্বর নেই'"></div>
                </div>
            </div>

            <!-- Tabs -->
            <div class="px-6 pt-3 border-b border-slate-200 flex items-center gap-4 text-xs shrink-0">
                <button type="button" @click="reportTab = 'send'"
                        :class="reportTab === 'send' ? 'text-blue-600 font-extrabold border-b-2 border-blue-600 pb-2.5' : 'text-slate-500 hover:text-slate-800 font-semibold pb-2.5'"
                        class="flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-pen-to-square"></i>
                    <span>নতুন বার্তা / SMS লিখুন</span>
                </button>
                <button type="button" @click="reportTab = 'history'"
                        :class="reportTab === 'history' ? 'text-blue-600 font-extrabold border-b-2 border-blue-600 pb-2.5' : 'text-slate-500 hover:text-slate-800 font-semibold pb-2.5'"
                        class="flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>পূর্বে পাঠানো বার্তা (<span x-text="activeReports.length"></span>)</span>
                </button>
            </div>

            <!-- TAB 1: FORM TO SEND MESSAGE -->
            <div x-show="reportTab === 'send'" class="p-5 sm:p-6 overflow-y-auto space-y-4 text-xs">
                <form :action="'/institution/teachers/' + (activeTeacher?.id || 0) + '/send-report'" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf

                    <!-- Quick Presets -->
                    <div>
                        <span class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1.5">দ্রুত টেমপ্লেট নির্বাচন করুন:</span>
                        <div class="flex flex-wrap gap-1.5">
                            <button type="button" @click="setPreset('জরুরী নির্দেশনা', 'জরুরী প্রশাসনিক নির্দেশনা')" class="px-2.5 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 font-semibold border border-blue-200 transition">
                                📢 জরুরী নির্দেশনা
                            </button>
                            <button type="button" @click="setPreset('ক্লাস রুটিন / দায়িত্ব', 'ক্লাস রুটিন ও পাঠদান সংক্রান্ত নির্দেশনা')" class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-semibold border border-emerald-200 transition">
                                📅 ক্লাস রুটিন / দায়িত্ব
                            </button>
                            <button type="button" @click="setPreset('মিটিং নোটিশ', 'শিক্ষক সমন্বয় সভা সংক্রান্ত নোটিশ')" class="px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 font-semibold border border-amber-200 transition">
                                🤝 মিটিং নোটিশ
                            </button>
                            <button type="button" @click="setPreset('সাধারণ বার্তা', 'প্রাতিষ্ঠানিক বার্তা ও তথ্য')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold border border-slate-200 transition">
                                💬 সাধারণ বার্তা
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-slate-700 font-bold mb-1">বার্তার ধরন / ক্যাটাগরি <span class="text-rose-500">*</span></label>
                            <select name="category" x-model="category" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 focus:outline-none focus:border-blue-500 font-semibold">
                                <option value="জরুরী নির্দেশনা">জরুরী নির্দেশনা</option>
                                <option value="ক্লাস রুটিন / দায়িত্ব">ক্লাস রুটিন / দায়িত্ব</option>
                                <option value="মিটিং নোটিশ">মিটিং নোটিশ</option>
                                <option value="পরীক্ষা ও খাতা মূল্যায়ন">পরীক্ষা ও খাতা মূল্যায়ন</option>
                                <option value="সাধারণ বার্তা">সাধারণ বার্তা</option>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-slate-700 font-bold mb-1">বার্তার শিরোনাম / বিষয় <span class="text-rose-500">*</span></label>
                            <input type="text" name="title" x-model="title" required placeholder="যেমন: জরুরী মিটিং ও ক্লাস রুটিন সংক্রান্ত" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-800 focus:outline-none focus:border-blue-500 font-bold">
                        </div>
                    </div>

                    <!-- Message Textarea -->
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="text-slate-700 font-bold">বার্তা / বিস্তারিত বিবরণ <span class="text-rose-500">*</span></label>
                            <span class="text-[10px] text-slate-400 font-mono" x-text="message.length + ' অক্ষর'"></span>
                        </div>
                        <textarea name="message" x-model="message" required rows="4" placeholder="শিক্ষকের উদ্দেশ্যে বিস্তারিত বার্তা বা নির্দেশনা লিখুন..." class="w-full bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:border-blue-500 leading-relaxed"></textarea>
                    </div>

                    <!-- Media / File Upload -->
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
                                <img :src="attachmentPreview" alt="Attachment Preview" class="max-h-40 rounded-xl border border-slate-300 shadow-sm object-cover">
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
                                <span>শিক্ষক অ্যাপে লাইভ নোটিফিকেশন (In-App)</span>
                            </label>

                            <label class="flex items-center gap-2 cursor-pointer font-semibold text-slate-800">
                                <input type="checkbox" name="send_sms" value="1" x-model="sendSms" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                <span>শিক্ষকের মোবাইলে সরাসরি SMS পাঠান</span>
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
                            <span>শিক্ষককে বার্তা / SMS পাঠান</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- TAB 2: SENT MESSAGES HISTORY -->
            <div x-show="reportTab === 'history'" class="p-5 sm:p-6 overflow-y-auto space-y-3 text-xs max-h-[60vh]">
                <template x-if="activeReports.length === 0">
                    <div class="text-center py-12 text-slate-400 space-y-2">
                        <i class="fa-regular fa-folder-open text-3xl text-slate-300"></i>
                        <div class="font-bold text-slate-600">এই শিক্ষককে পূর্বে কোনো বার্তা বা রিপোর্ট পাঠানো হয়নি।</div>
                        <div class="text-xs">নতুন বার্তা তৈরি করতে 'নতুন বার্তা / SMS লিখুন' ট্যাবে যান।</div>
                    </div>
                </template>

                <template x-for="(rep, idx) in activeReports" :key="'trep-' + idx">
                    <div class="p-4 rounded-2xl border border-slate-200 bg-white shadow-2xs space-y-2 hover:border-blue-300 transition">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-blue-100 text-blue-800" x-text="rep.category || 'বার্তা'"></span>
                                <h4 class="font-bold text-slate-900 text-sm" x-text="rep.title"></h4>
                            </div>
                            <div class="flex items-center gap-2 text-[10px] text-slate-400 font-mono">
                                <span x-text="new Date(rep.created_at).toLocaleString('bn-BD', { dateStyle: 'medium', timeStyle: 'short' })"></span>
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
