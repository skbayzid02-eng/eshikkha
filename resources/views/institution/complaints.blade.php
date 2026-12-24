@extends('layouts.institution')

@section('page_title', 'অভিযোগ ও সাপোর্ট বক্স (সুপার অ্যাডমিন সাপোর্ট)')

@section('content')
@php
    $problemAreas = [
        'ড্যাশবোর্ড ও সাধারণ সমস্যা',
        'শিক্ষার্থী ভর্তি ও তালিকা',
        'শ্রেণি ও শিক্ষাবর্ষ',
        'ফি ও অ্যাকাউন্টস হিসাবরক্ষণ',
        'দৈনিক ও QR হাজিরা',
        'রেজাল্ট ইঞ্জিন ও মার্কশিট',
        'ক্লাস রুটিন ও অটো ঘন্টা',
        'আইডি কার্ড ও প্রশংসাপত্র',
        'পরিবহন / হোস্টেল / লাইব্রেরি',
        'শিক্ষক ও স্টুডেন্ট অ্যাপ সমস্যা',
        'লগইন / পাসওয়ার্ড / অ্যাক্সেস',
        'অন্যান্য সমস্যা',
    ];
@endphp

<div class="space-y-6" x-data="{
    selectedFiles: [],
    onFilesSelected(event) {
        const list = Array.from(event.target.files || []);
        this.selectedFiles = list.map(f => ({
            name: f.name,
            sizeMb: (f.size / (1024 * 1024)).toFixed(2),
            isVideo: f.type.startsWith('video/'),
            isImage: f.type.startsWith('image/')
        }));
    }
}">
    <!-- Top Header & Direct Support Contact Card -->
    <div class="bg-gradient-to-r from-slate-900 via-emerald-950 to-teal-950 text-white rounded-3xl p-6 shadow-lg flex flex-col lg:flex-row lg:items-center justify-between gap-5">
        <div class="space-y-1.5">
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/20 border border-emerald-400/30 text-emerald-200 text-xs font-bold">
                <i class="fa-solid fa-headset"></i>
                <span>সুপার অ্যাডমিন অভিযোগ ও সাপোর্ট বক্স</span>
            </div>
            <h2 class="text-2xl font-black tracking-tight">যেকোনো সমস্যা সরাসরি সুপার অ্যাডমিনকে জানান</h2>
            <p class="text-xs text-slate-300 max-w-2xl">
                প্রতিষ্ঠান প্যানেল, শিক্ষক অ্যাপ বা স্টুডেন্ট অ্যাপের যেকোনো সমস্যা বিস্তারিত লিখে ছবি, ভিডিও বা ফাইল আপলোড করে পাঠান — এটি সরাসরি সুপার অ্যাডমিন প্যানেলের অভিযোগ বক্সে যুক্ত হবে এবং দ্রুত সমাধান পাবেন।
            </p>
        </div>

        <!-- Direct Helpline Contact Box -->
        <div class="bg-white/10 backdrop-blur-sm border border-white/15 rounded-2xl p-4 space-y-2.5 shrink-0 min-w-[260px]">
            <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-300 flex items-center gap-1.5">
                <i class="fa-solid fa-phone-volume"></i>
                <span>সরাসরি যোগাযোগ ও হেল্পলাইন</span>
            </div>
            <a href="tel:{{ $supportPhone }}" class="flex items-center gap-2.5 text-sm font-black font-mono text-white hover:text-emerald-300 transition">
                <span class="w-8 h-8 rounded-xl bg-emerald-500/25 flex items-center justify-center text-emerald-300"><i class="fa-solid fa-phone"></i></span>
                <span>{{ $supportPhone }}</span>
            </a>
            <a href="mailto:{{ $supportEmail }}" class="flex items-center gap-2.5 text-xs font-bold text-slate-100 hover:text-emerald-300 transition">
                <span class="w-8 h-8 rounded-xl bg-sky-500/25 flex items-center justify-center text-sky-300"><i class="fa-solid fa-envelope"></i></span>
                <span>{{ $supportEmail }}</span>
            </a>
        </div>
    </div>

    @if(session('error'))
    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center gap-2.5">
        <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
        <div class="font-bold flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
            <span>অভিযোগ দাখিলে ত্রুটি হয়েছে:</span>
        </div>
        <ul class="list-disc list-inside text-[11px]">
            @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left Column: Submit New Complaint Form -->
        <div class="lg:col-span-5 bg-white rounded-3xl border border-slate-200 shadow-xs p-6 h-fit">
            <div class="flex items-center gap-2.5 pb-4 border-b border-slate-100 mb-5">
                <span class="w-10 h-10 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center text-base">
                    <i class="fa-solid fa-paper-plane"></i>
                </span>
                <div>
                    <h3 class="text-base font-black text-slate-900">নতুন অভিযোগ পাঠান</h3>
                    <p class="text-[11px] text-slate-500">তথ্য, ছবি বা ভিডিওসহ সুপার অ্যাডমিন বক্সে পাঠান</p>
                </div>
            </div>

            <form action="{{ route('institution.complaints.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4 text-xs">
                @csrf

                <div>
                    <label class="block font-bold text-slate-700 mb-1">কোথায় সমস্যা হচ্ছে? *</label>
                    <select name="problem_area" required class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5 font-semibold text-slate-800 focus:bg-white focus:border-emerald-500 focus:outline-none">
                        @foreach($problemAreas as $area)
                        <option value="{{ $area }}" {{ old('problem_area') === $area ? 'selected' : '' }}>{{ $area }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">ক্যাটাগরি *</label>
                        <select name="category" required class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5 font-semibold text-slate-800 focus:bg-white focus:border-emerald-500 focus:outline-none">
                            @foreach(\App\Models\Complaint::CATEGORIES as $cat)
                            <option value="{{ $cat }}" {{ old('category', 'technical') === $cat ? 'selected' : '' }}>{{ \App\Models\Complaint::categoryLabelFor($cat) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">অগ্রাধিকার *</label>
                        <select name="priority" required class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5 font-semibold text-slate-800 focus:bg-white focus:border-emerald-500 focus:outline-none">
                            <option value="low" {{ old('priority') === 'low' ? 'selected' : '' }}>নিম্ন (Low)</option>
                            <option value="medium" {{ old('priority', 'medium') === 'medium' ? 'selected' : '' }}>মধ্যম (Medium)</option>
                            <option value="high" {{ old('priority') === 'high' ? 'selected' : '' }}>উচ্চ (High)</option>
                            <option value="urgent" {{ old('priority') === 'urgent' ? 'selected' : '' }}>জরুরি (Urgent)</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">অভিযোগের বিষয় *</label>
                    <input type="text" name="subject" value="{{ old('subject') }}" required placeholder="যেমন: ফি কালেকশন পেজে রসিদ প্রিন্ট হচ্ছে না"
                           class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 font-semibold text-slate-900 focus:bg-white focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">সমস্যার বিস্তারিত বিবরণ *</label>
                    <textarea name="description" rows="4" required placeholder="কোথায় এবং কী সমস্যা হচ্ছে তা বিস্তারিত লিখুন..."
                              class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-slate-900 focus:bg-white focus:border-emerald-500 focus:outline-none">{{ old('description') }}</textarea>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">আপনার যোগাযোগের মোবাইল নম্বর</label>
                    <input type="text" name="phone" value="{{ old('phone', Auth::user()?->phone ?? $institution->phone) }}" placeholder="01XXXXXXXXX"
                           class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 font-mono text-slate-900 focus:bg-white focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">ছবি, ভিডিও বা ফাইল আপলোড (সর্বোচ্চ ৫টি, প্রতিটি ২৫ MB)</label>
                    <label class="block border-2 border-dashed border-slate-300 hover:border-emerald-400 bg-slate-50 rounded-2xl p-4 text-center cursor-pointer transition">
                        <input type="file" name="attachments[]" multiple accept="image/*,video/*,.pdf,.doc,.docx" @change="onFilesSelected($event)" class="hidden">
                        <i class="fa-solid fa-cloud-arrow-up text-2xl text-emerald-600 mb-1"></i>
                        <div class="font-bold text-slate-700">স্ক্রিনশট ছবি, ভিডিও বা ফাইল নির্বাচন করুন</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">JPG, PNG, WEBP, MP4, MOV, WEBM, PDF সাপোর্টেড</div>
                    </label>
                    <div x-show="selectedFiles.length > 0" class="mt-2 space-y-1.5">
                        <template x-for="(f, idx) in selectedFiles" :key="idx">
                            <div class="flex items-center justify-between px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-[11px]">
                                <span class="font-bold text-emerald-900 truncate flex items-center gap-1.5">
                                    <i class="fa-solid" :class="f.isVideo ? 'fa-video text-indigo-600' : (f.isImage ? 'fa-image text-emerald-600' : 'fa-file text-slate-600')"></i>
                                    <span x-text="f.name"></span>
                                </span>
                                <span class="font-mono text-slate-500 shrink-0 ml-2" x-text="f.sizeMb + ' MB'"></span>
                            </div>
                        </template>
                    </div>
                </div>

                <button type="submit" class="w-full py-3 rounded-2xl bg-rose-600 hover:bg-rose-700 text-white font-black text-xs shadow-sm transition flex items-center justify-center gap-2 cursor-pointer">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>সুপার অ্যাডমিন অভিযোগ বক্সে পাঠান</span>
                </button>
            </form>
        </div>

        <!-- Right Column: Submitted Complaints & Super Admin Replies -->
        <div class="lg:col-span-7 space-y-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-4 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-black text-slate-900">আমাদের দাখিলকৃত অভিযোগসমূহ ({{ $complaints->count() }} টি)</h3>
                    <p class="text-[11px] text-slate-500">সুপার অ্যাডমিন প্যানেল থেকে আপডেট ও সমাধান এখানে সাথে সাথে দেখাবে</p>
                </div>
            </div>

            @forelse($complaints as $cmp)
            @php
                $files = $cmp->normalizedAttachments();
                $statusBg = match ($cmp->status) {
                    'resolved', 'closed' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                    'in_progress', 'in_review' => 'bg-sky-100 text-sky-800 border-sky-200',
                    'rejected' => 'bg-slate-200 text-slate-700 border-slate-300',
                    default => 'bg-rose-100 text-rose-800 border-rose-200',
                };
            @endphp
            <div class="bg-white rounded-3xl border border-slate-200 shadow-xs p-5 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 font-mono font-bold text-[11px]">{{ $cmp->ticket_no }}</span>
                        <span class="px-2.5 py-0.5 rounded-full border text-[11px] font-bold {{ $statusBg }}">{{ $cmp->statusLabel() }}</span>
                        @if($cmp->problem_area)
                        <span class="px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-bold">{{ $cmp->problem_area }}</span>
                        @endif
                    </div>
                    <span class="text-[11px] text-slate-400 font-mono">{{ $cmp->created_at?->format('d M Y, h:i A') }}</span>
                </div>

                <div>
                    <h4 class="text-sm font-black text-slate-900">{{ $cmp->subject }}</h4>
                    <p class="text-xs text-slate-600 mt-1 whitespace-pre-line leading-relaxed">{{ $cmp->description }}</p>
                </div>

                @if(! empty($files))
                <div class="pt-2 border-t border-slate-100 space-y-2">
                    <div class="text-[11px] font-bold text-slate-500">সংযুক্ত ছবি / ভিডিও / ফাইল ({{ count($files) }}):</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach($files as $att)
                        @if($att['type'] === 'image')
                        <a href="{{ $att['url'] }}" target="_blank" class="block rounded-2xl overflow-hidden border border-slate-200 hover:border-emerald-400 transition">
                            <img src="{{ $att['url'] }}" alt="{{ $att['name'] }}" class="w-full h-36 object-cover">
                            <div class="px-2.5 py-1.5 bg-slate-50 text-[10px] font-semibold text-slate-600 truncate">{{ $att['name'] }}</div>
                        </a>
                        @elseif($att['type'] === 'video')
                        <div class="rounded-2xl overflow-hidden border border-slate-200 bg-slate-950">
                            <video controls class="w-full h-36 bg-black">
                                <source src="{{ $att['url'] }}" type="{{ $att['mime'] }}">
                            </video>
                            <div class="px-2.5 py-1.5 bg-slate-50 text-[10px] font-semibold text-slate-600 truncate">{{ $att['name'] }}</div>
                        </div>
                        @else
                        <a href="{{ $att['url'] }}" target="_blank" class="flex items-center gap-2 px-3 py-2.5 rounded-xl bg-slate-50 hover:bg-emerald-50 border border-slate-200 text-xs font-bold text-slate-700">
                            <i class="fa-solid fa-file-arrow-down text-emerald-600"></i>
                            <span class="truncate">{{ $att['name'] }}</span>
                        </a>
                        @endif
                        @endforeach
                    </div>
                </div>
                @endif

                @if($cmp->resolution_summary)
                <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs space-y-1">
                    <div class="font-black text-emerald-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-check text-emerald-600"></i>
                        <span>সুপার অ্যাডমিনের সমাধান:</span>
                    </div>
                    <p class="text-emerald-900 whitespace-pre-line">{{ $cmp->resolution_summary }}</p>
                </div>
                @endif
            </div>
            @empty
            <div class="bg-white rounded-3xl border border-slate-200 p-10 text-center space-y-2">
                <div class="w-14 h-14 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center text-2xl mx-auto">
                    <i class="fa-solid fa-inbox"></i>
                </div>
                <div class="text-sm font-bold text-slate-700">এখনো কোনো অভিযোগ দাখিল করা হয়নি</div>
                <p class="text-xs text-slate-500">যেকোনো সমস্যা হলে বাম পাশের ফর্ম থেকে ছবি বা ভিডিওসহ অভিযোগ পাঠান অথবা সরাসরি {{ $supportPhone }} নম্বরে কল করুন।</p>
            </div>
            @endforelse
        </div>
    </div>
</div>
@endsection
