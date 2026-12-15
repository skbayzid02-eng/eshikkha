@extends('layouts.institution')

@section('page_title', 'নোটিশ বোর্ড ও SMS অ্যালার্ট')

@section('content')
<div class="space-y-6" x-data="{
    audience: 'all',
    studentSearch: '',
    teacherSearch: '',
    attachmentPreview: null,
    attachmentKind: null,
    attachmentName: '',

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
        if (this.$refs.noticeAttachmentInput) {
            this.$refs.noticeAttachmentInput.value = '';
        }
    }
}">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">নোটিশ বোর্ড ও SMS সম্প্রচার</h1>
            <p class="text-xs text-slate-500 mt-1">শিক্ষক, শিক্ষার্থী ও অভিভাবকদের নিকট বা নির্দিষ্ট কাউকে অফিসিয়াল বিজ্ঞপ্তি, ছবি, ভিডিও, PDF ও SMS প্রেরণ</p>
        </div>
    </div>

    <!-- Active Academic Year Bar -->
    @if(isset($activeYear))
    <div class="bg-indigo-50 border border-indigo-200 px-4 py-2.5 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-2 flex-wrap">
            <i class="fa-solid fa-graduation-cap text-indigo-600 text-sm"></i>
            <span class="text-slate-600">বর্তমান শিক্ষাবর্ষ:</span>
            <span class="font-bold text-indigo-800 font-mono text-sm">{{ $activeYear->name }}</span>
            <span class="text-slate-500">• শুধুমাত্র এই শিক্ষাবর্ষের নোটিশ ও বিজ্ঞপ্তি প্রদর্শিত হচ্ছে</span>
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

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Publish Form -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs lg:col-span-1">
            <h3 class="text-base font-bold text-slate-900 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-comment-sms text-emerald-600"></i>
                <span>নতুন বিজ্ঞপ্তি ও SMS পাঠান</span>
            </h3>

            <form action="{{ route('institution.notices.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block text-slate-700 font-semibold mb-1">বিজ্ঞপ্তির শিরোনাম *</label>
                    <input type="text" name="title" required placeholder="যেমন: ছুটির নোটিশ / জরুরী নির্দেশনা" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">প্রাপক শ্রেণি / নির্দিষ্ট ব্যক্তি *</label>
                    <select name="audience" x-model="audience" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500 font-semibold">
                        <option value="all">সকলের জন্য (শিক্ষক, শিক্ষার্থী ও অভিভাবক)</option>
                        <option value="guardians">শুধুমাত্র অভিভাবকগণ (Guardian App & SMS)</option>
                        <option value="teachers">সকল শিক্ষকগণ (Teacher App & SMS)</option>
                        <option value="students">সকল শিক্ষার্থীগণ</option>
                        <option value="specific_student">নির্দিষ্ট শিক্ষার্থী / অভিভাবক (একক SMS)</option>
                        <option value="specific_teacher">নির্দিষ্ট শিক্ষক (একক SMS)</option>
                    </select>
                </div>

                <!-- Specific Student Selector -->
                <div x-show="audience === 'specific_student'" class="p-3 bg-blue-50/70 border border-blue-200 rounded-xl space-y-2" style="display: none;">
                    <label class="block text-blue-900 font-bold">নির্দিষ্ট শিক্ষার্থী নির্বাচন করুন *</label>
                    <input type="text" x-model="studentSearch" placeholder="শিক্ষার্থীর নাম বা রোল দিয়ে খুঁজুন..." class="w-full bg-white border border-blue-200 rounded-lg px-3 py-1.5 text-xs focus:outline-none focus:border-blue-500">
                    <select name="student_id" :required="audience === 'specific_student'" class="w-full bg-white border border-blue-300 rounded-xl px-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                        <option value="">-- শিক্ষার্থী বাছাই করুন --</option>
                        @foreach($students as $st)
                        <option value="{{ $st->id }}"
                                x-show="!studentSearch || '{{ strtolower($st->name . ' ' . $st->roll_number . ' ' . ($st->academicClass?->name ?? '') . ' ' . $st->guardian_phone) }}'.includes(studentSearch.toLowerCase())">
                            {{ $st->name }} (রোল #{{ $st->roll_number ?? 'N/A' }} • {{ $st->academicClass?->name ?? 'শ্রেণি নেই' }}) - {{ $st->guardian_phone ?? 'ফোন নেই' }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <!-- Specific Teacher Selector -->
                <div x-show="audience === 'specific_teacher'" class="p-3 bg-indigo-50/70 border border-indigo-200 rounded-xl space-y-2" style="display: none;">
                    <label class="block text-indigo-900 font-bold">নির্দিষ্ট শিক্ষক নির্বাচন করুন *</label>
                    <input type="text" x-model="teacherSearch" placeholder="শিক্ষকের নাম বা পদবী দিয়ে খুঁজুন..." class="w-full bg-white border border-indigo-200 rounded-lg px-3 py-1.5 text-xs focus:outline-none focus:border-indigo-500">
                    <select name="teacher_id" :required="audience === 'specific_teacher'" class="w-full bg-white border border-indigo-300 rounded-xl px-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-indigo-500">
                        <option value="">-- শিক্ষক বাছাই করুন --</option>
                        @foreach($teachers as $t)
                        <option value="{{ $t->id }}"
                                x-show="!teacherSearch || '{{ strtolower($t->name . ' ' . $t->employee_id . ' ' . $t->designation . ' ' . $t->phone) }}'.includes(teacherSearch.toLowerCase())">
                            {{ $t->name }} ({{ $t->designation }}) - {{ $t->phone ?? 'ফোন নেই' }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">বিজ্ঞপ্তি / বার্তার বিস্তারিত *</label>
                    <textarea name="content" rows="4" required placeholder="নোটিশ বা SMS-এর বিস্তারিত বার্তা এখানে লিখুন..." class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500"></textarea>
                </div>

                <!-- Media / File Attachment -->
                <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl space-y-2">
                    <label class="block text-slate-700 font-bold">
                        <i class="fa-solid fa-paperclip text-emerald-600 mr-1"></i>
                        ছবি, ভিডিও, PDF বা ফাইল যুক্ত করুন
                        <span class="block text-[10px] font-normal text-slate-500 mt-0.5">ঐচ্ছিক (JPG, PNG, MP4, MOV, PDF, DOC - সর্বোচ্চ 50MB)</span>
                    </label>
                    <input type="file" name="attachment" x-ref="noticeAttachmentInput" @change="handleAttachmentChange($event)" accept="image/*,video/*,application/pdf,.doc,.docx,.xls,.xlsx,.txt" class="w-full text-xs text-slate-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-600 file:text-white hover:file:bg-emerald-700 cursor-pointer">

                    <div x-show="attachmentKind" class="pt-2 relative inline-block max-w-full" style="display: none;">
                        <template x-if="attachmentKind === 'image'">
                            <img :src="attachmentPreview" alt="Attachment Preview" class="max-h-36 rounded-xl border border-slate-300 shadow-sm object-cover">
                        </template>
                        <template x-if="attachmentKind === 'video'">
                            <video :src="attachmentPreview" controls class="max-h-40 rounded-xl border border-slate-300 shadow-sm bg-black"></video>
                        </template>
                        <template x-if="attachmentKind === 'pdf' || attachmentKind === 'file'">
                            <div class="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-white border border-slate-300 shadow-2xs">
                                <i class="fa-solid text-base" :class="attachmentKind === 'pdf' ? 'fa-file-pdf text-rose-600' : 'fa-file-lines text-blue-600'"></i>
                                <span class="font-bold text-slate-700 text-xs max-w-[180px] truncate" x-text="attachmentName"></span>
                            </div>
                        </template>
                        <button type="button" @click="clearAttachment()" class="absolute -top-1 -right-1 w-5 h-5 rounded-full bg-rose-600 text-white flex items-center justify-center text-[10px] shadow-md hover:bg-rose-700 transition">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                </div>

                <div class="p-3 bg-emerald-50 rounded-xl border border-emerald-200">
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="send_sms" value="1" checked class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                        <span class="font-bold text-emerald-900 text-xs"
                              x-text="audience === 'specific_student' ? 'নির্বাচিত শিক্ষার্থীর অভিভাবকের মোবাইলে SMS প্রেরণ করুন' : (audience === 'specific_teacher' ? 'নির্বাচিত শিক্ষকের মোবাইলে সরাসরি SMS প্রেরণ করুন' : 'অভিভাবক ও প্রাপকদের মোবাইলে তাৎক্ষণিক SMS প্রেরণ করুন')"></span>
                    </label>
                    <div class="text-[11px] text-emerald-700 mt-1 pl-6">SMS Gateway: Teletalk/Greenweb API সক্রিয়</div>
                </div>

                <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-3 rounded-xl transition shadow-md shadow-emerald-600/20">
                    <i class="fa-solid fa-paper-plane mr-1.5"></i> প্রকাশ ও SMS প্রেরণ
                </button>
            </form>
        </div>

        <!-- Notices List -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs lg:col-span-2">
            <h3 class="text-base font-bold text-slate-900 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-bell text-emerald-600"></i>
                <span>সাম্প্রতিক নোটিশ ও SMS সমূহ</span>
            </h3>

            <div class="space-y-4">
                @forelse($notices as $notice)
                <div class="p-4 rounded-xl border {{ $notice->institution_id === null ? 'bg-amber-50/50 border-amber-200' : 'bg-slate-50 border-slate-200' }}">
                    <div class="flex items-center justify-between gap-2 flex-wrap mb-2">
                        <div class="flex items-center gap-2 flex-wrap">
                            @if($notice->institution_id === null)
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-500 text-white uppercase">
                                সুপার অ্যাডমিন জাতীয় বার্তা
                            </span>
                            @else
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 uppercase">
                                ক্যাম্পাস নোটিশ
                            </span>
                            @endif

                            @if($notice->recipient_name)
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-blue-100 text-blue-800">
                                {{ $notice->recipient_type === 'teacher' ? 'নির্দিষ্ট শিক্ষক' : 'নির্দিষ্ট শিক্ষার্থী' }}: {{ $notice->recipient_name }}
                            </span>
                            @else
                            <span class="text-[11px] text-slate-500">প্রাপক: {{ $notice->audience }}</span>
                            @endif

                            @if($notice->sent_via_sms)
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-purple-100 text-purple-800">SMS প্রেরিত</span>
                            @endif
                        </div>
                        <span class="text-xs text-slate-400 font-mono">{{ $notice->published_at->format('d M, Y') }}</span>
                    </div>

                    <h4 class="font-bold text-slate-900 text-sm mb-1.5">{{ $notice->title }}</h4>
                    <p class="text-xs text-slate-600 leading-relaxed whitespace-pre-line">{{ $notice->content }}</p>

                    @if($notice->attachment_url)
                    <div class="mt-3 space-y-2">
                        @if($notice->attachment_type === 'image')
                        <a href="{{ $notice->attachment_url }}" target="_blank" class="inline-block">
                            <img src="{{ $notice->attachment_url }}" alt="Notice Attachment" class="max-h-48 rounded-xl border border-slate-200 object-cover shadow-2xs">
                        </a>
                        @elseif($notice->attachment_type === 'video')
                        <video src="{{ $notice->attachment_url }}" controls class="max-h-56 rounded-xl border border-slate-200 bg-black"></video>
                        @endif

                        <div>
                            <a href="{{ $notice->attachment_url }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white hover:bg-emerald-50 border border-slate-200 text-emerald-700 font-bold text-xs transition">
                                @if($notice->attachment_type === 'pdf')
                                <i class="fa-solid fa-file-pdf text-rose-600"></i>
                                <span>সংযুক্ত PDF ফাইল দেখুন</span>
                                @elseif($notice->attachment_type === 'video')
                                <i class="fa-solid fa-video text-purple-600"></i>
                                <span>ভিডিও ডাউনলোড / দেখুন</span>
                                @elseif($notice->attachment_type === 'image')
                                <i class="fa-solid fa-image text-blue-600"></i>
                                <span>পূর্ণ ছবি দেখুন</span>
                                @else
                                <i class="fa-solid fa-paperclip text-slate-600"></i>
                                <span>সংযুক্ত ফাইল ডাউনলোড করুন</span>
                                @endif
                                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                            </a>
                        </div>
                    </div>
                    @endif
                </div>
                @empty
                <div class="text-center py-10 text-xs text-slate-400">কোনো নোটিশ পাওয়া যায়নি।</div>
                @endforelse
            </div>

            @if($notices->hasPages())
            <div class="mt-4">
                {{ $notices->links() }}
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
