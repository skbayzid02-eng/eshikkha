@extends('layouts.superadmin')

@section('title', 'অভিযোগ ' . $complaint->ticket_no)
@section('page-title', 'অভিযোগের বিস্তারিত, সমাধান ও ইতিহাস')

@section('content')
<div class="space-y-6">
    <!-- Top Breadcrumb & Ticket Header -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('super-admin.complaints') }}" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-400 hover:text-emerald-400 transition">
            <i class="fa-solid fa-arrow-left"></i>
            <span>Complaint &amp; Support Center-এ ফিরে যান</span>
        </a>
        <div class="text-xs text-slate-400 font-mono">
            দাখিলের সময়: {{ $complaint->created_at?->format('d M Y, h:i A') }}
        </div>
    </div>

    <!-- Validation Errors -->
    @if($errors->any())
    <div class="bg-rose-950/60 border border-rose-500/40 rounded-2xl p-4 text-rose-200 text-sm">
        <div class="font-semibold flex items-center gap-2 mb-1">
            <i class="fa-solid fa-triangle-exclamation text-rose-400"></i>
            <span>ত্রুটি পাওয়া গেছে:</span>
        </div>
        <ul class="list-disc list-inside space-y-0.5 text-xs text-rose-200/90">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Ticket Summary Banner -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950/50 border border-slate-800 rounded-2xl p-6 space-y-4">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="px-3 py-1 rounded-full bg-slate-900 border border-slate-700 font-mono font-bold text-emerald-400">
                {{ $complaint->ticket_no }}
            </span>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full border font-semibold {{ $complaint->complainantTypeBadgeClass() }}">
                <i class="fa-solid {{ $complaint->complainantTypeIcon() }}"></i>
                <span>{{ $complaint->complainantTypeLabel() }}</span>
            </span>
            <span class="px-3 py-1 rounded-full border font-bold {{ $complaint->statusBadgeClass() }}">
                {{ $complaint->statusLabel() }}
            </span>
            <span class="px-3 py-1 rounded-full border font-bold {{ $complaint->priorityBadgeClass() }}">
                অগ্রাধিকার: {{ $complaint->priorityLabel() }}
            </span>
            <span class="px-3 py-1 rounded-full bg-slate-900 border border-slate-700 text-slate-300">
                {{ $complaint->categoryLabel() }}
            </span>
            @if($complaint->problem_area)
            <span class="px-3 py-1 rounded-full bg-indigo-500/15 border border-indigo-500/30 text-indigo-300 font-semibold">
                সমস্যার স্থান: {{ $complaint->problem_area }}
            </span>
            @endif
        </div>

        <div>
            <h1 class="text-xl font-bold text-white">{{ $complaint->subject }}</h1>
            <p class="text-sm text-slate-300 mt-2 leading-relaxed whitespace-pre-line">{{ $complaint->description }}</p>
        </div>

        @php $complaintAttachments = $complaint->normalizedAttachments(); @endphp
        @if(! empty($complaintAttachments))
        <div class="pt-4 border-t border-slate-800/80 space-y-3">
            <div class="text-xs font-bold text-emerald-300 flex items-center gap-2">
                <i class="fa-solid fa-paperclip"></i>
                <span>সংযুক্ত ছবি, ভিডিও ও ফাইলসমূহ ({{ count($complaintAttachments) }} টি)</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach($complaintAttachments as $att)
                    @if($att['type'] === 'image')
                    <a href="{{ $att['url'] }}" target="_blank" class="group block rounded-2xl overflow-hidden border border-slate-700 hover:border-emerald-400 bg-slate-950 transition">
                        <img src="{{ $att['url'] }}" alt="{{ $att['name'] }}" class="w-full h-44 object-cover group-hover:scale-105 transition duration-300">
                        <div class="px-3 py-2 flex items-center justify-between text-[11px] text-slate-300">
                            <span class="truncate"><i class="fa-solid fa-image text-emerald-400 mr-1.5"></i>{{ $att['name'] }}</span>
                            <i class="fa-solid fa-up-right-from-square text-[10px] text-slate-400 shrink-0 ml-2"></i>
                        </div>
                    </a>
                    @elseif($att['type'] === 'video')
                    <div class="rounded-2xl overflow-hidden border border-slate-700 bg-slate-950">
                        <video controls class="w-full h-44 bg-black">
                            <source src="{{ $att['url'] }}" type="{{ $att['mime'] }}">
                        </video>
                        <div class="px-3 py-2 flex items-center justify-between text-[11px] text-slate-300">
                            <span class="truncate"><i class="fa-solid fa-video text-indigo-400 mr-1.5"></i>{{ $att['name'] }}</span>
                            <a href="{{ $att['url'] }}" target="_blank" class="text-emerald-400 hover:underline shrink-0 ml-2">ডাউনলোড</a>
                        </div>
                    </div>
                    @else
                    <a href="{{ $att['url'] }}" target="_blank" class="flex items-center justify-between gap-2 px-4 py-3 rounded-2xl bg-slate-950 hover:bg-slate-900 border border-slate-700 hover:border-emerald-400 text-xs text-slate-200 transition">
                        <span class="truncate font-semibold"><i class="fa-solid fa-file-arrow-down text-amber-400 mr-2"></i>{{ $att['name'] }}</span>
                        <span class="text-[11px] text-emerald-400 shrink-0">খুলুন</span>
                    </a>
                    @endif
                @endforeach
            </div>
        </div>
        @endif

        <!-- Complainant & Institution Meta Strip -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 pt-3 border-t border-slate-800/80 text-xs">
            <div class="bg-slate-950/70 border border-slate-800 rounded-xl p-3">
                <div class="text-[11px] text-slate-400">অভিযোগকারী</div>
                <div class="font-bold text-white mt-0.5">{{ $complaint->complainant_name }}</div>
                @if($complaint->complainant_phone)
                    <div class="text-[11px] text-slate-400 font-mono mt-0.5">{{ $complaint->complainant_phone }}</div>
                @endif
                @if($complaint->complainant_email)
                    <div class="text-[11px] text-slate-400 truncate">{{ $complaint->complainant_email }}</div>
                @endif
            </div>

            <div class="bg-slate-950/70 border border-slate-800 rounded-xl p-3">
                <div class="text-[11px] text-slate-400">সংশ্লিষ্ট প্রতিষ্ঠান</div>
                @if($complaint->institution)
                    <div class="font-bold text-emerald-400 mt-0.5">{{ $complaint->institution->name }}</div>
                    <div class="text-[11px] text-slate-400 font-mono mt-0.5">#{{ $complaint->institution->code }} • {{ $complaint->institution->district }}</div>
                @else
                    <div class="text-slate-500 mt-0.5">নির্দিষ্ট প্রতিষ্ঠান যুক্ত নেই</div>
                @endif
            </div>

            <div class="bg-slate-950/70 border border-slate-800 rounded-xl p-3">
                <div class="text-[11px] text-slate-400">সংশ্লিষ্ট শিক্ষক / শিক্ষার্থী</div>
                @if($complaint->teacher)
                    <div class="font-bold text-teal-300 mt-0.5">{{ $complaint->teacher->name }}</div>
                    <div class="text-[11px] text-slate-400 font-mono">শিক্ষক ID: {{ $complaint->teacher->employee_id ?? '#'.$complaint->teacher->id }}</div>
                @elseif($complaint->student)
                    <div class="font-bold text-indigo-300 mt-0.5">{{ $complaint->student->name }}</div>
                    <div class="text-[11px] text-slate-400 font-mono">রোল: {{ $complaint->student->roll_number ?? 'N/A' }} • ভর্তি: {{ $complaint->student->admission_number ?? 'N/A' }}</div>
                @else
                    <div class="text-slate-500 mt-0.5">প্রযোজ্য নয়</div>
                @endif
            </div>

            <div class="bg-slate-950/70 border border-slate-800 rounded-xl p-3">
                <div class="text-[11px] text-slate-400">দায়িত্বপ্রাপ্ত কর্মকর্তা</div>
                @if($complaint->assignedTo)
                    <div class="font-bold text-sky-300 mt-0.5">{{ $complaint->assignedTo->name }}</div>
                    <div class="text-[11px] text-slate-400">{{ $complaint->assignedTo->admin_role_title ?? $complaint->assignedTo->adminRoleBadgeLabel() }}</div>
                @else
                    <div class="text-amber-400 font-semibold mt-0.5">এখনো নির্ধারিত হয়নি</div>
                @endif
            </div>
        </div>
    </div>

    <!-- Resolution Summary Highlight (when resolved) -->
    @if($complaint->resolution_summary)
    <div class="bg-emerald-950/40 border border-emerald-500/40 rounded-2xl p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <h2 class="text-sm font-bold text-emerald-300 flex items-center gap-2">
                <i class="fa-solid fa-circle-check"></i>
                <span>সমাধানের চূড়ান্ত বিবরণ (Resolution Summary)</span>
            </h2>
            <div class="text-[11px] text-emerald-300/80 font-mono">
                @if($complaint->resolvedBy)
                    সমাধানকারী: {{ $complaint->resolvedBy->name }}
                @endif
                @if($complaint->resolved_at)
                    • {{ $complaint->resolved_at->format('d M Y, h:i A') }}
                @endif
            </div>
        </div>
        <p class="text-sm text-emerald-100 leading-relaxed whitespace-pre-line">{{ $complaint->resolution_summary }}</p>
    </div>
    @endif

    <!-- Action Forms + Full Chronological History Timeline -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left Column: Resolution, Status Update & Follow-up Note Forms -->
        <div class="lg:col-span-5 space-y-6">
            <!-- 1. Resolve Complaint Form -->
            <div class="bg-slate-950 border border-emerald-500/30 rounded-2xl p-5 shadow-lg">
                <h2 class="text-sm font-bold text-white flex items-center gap-2 mb-3">
                    <i class="fa-solid fa-check-double text-emerald-400"></i>
                    <span>অভিযোগ সমাধান ও সংরক্ষণ</span>
                </h2>
                <form action="{{ route('super-admin.complaints.resolve', $complaint->id) }}" method="POST" class="space-y-3 text-xs">
                    @csrf
                    <div>
                        <label class="block text-slate-300 font-semibold mb-1">সমাধানের বিস্তারিত বিবরণ *</label>
                        <textarea name="resolution_summary" rows="4" required placeholder="অভিযোগটি কীভাবে সমাধান করা হয়েছে তা বিস্তারিত লিখুন..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">{{ old('resolution_summary', $complaint->resolution_summary) }}</textarea>
                    </div>

                    <label class="flex items-center gap-2 text-slate-300 cursor-pointer">
                        <input type="checkbox" name="close_ticket" value="1" class="rounded bg-slate-900 border-slate-700 text-emerald-600">
                        <span>সমাধানের সাথে সাথে টিকিটটি চূড়ান্তভাবে বন্ধ (Closed) করুন</span>
                    </label>

                    <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-500 text-white font-bold py-2.5 rounded-xl transition shadow-lg shadow-emerald-600/20 cursor-pointer">
                        <i class="fa-solid fa-circle-check mr-1.5"></i> সমাধান নিশ্চিত করুন
                    </button>
                </form>
            </div>

            <!-- 2. Update Status / Priority / Assignment -->
            <div class="bg-slate-950 border border-slate-800 rounded-2xl p-5 shadow-lg">
                <h2 class="text-sm font-bold text-white flex items-center gap-2 mb-3">
                    <i class="fa-solid fa-sliders text-sky-400"></i>
                    <span>স্ট্যাটাস, অগ্রাধিকার ও দায়িত্ব আপডেট</span>
                </h2>
                <form action="{{ route('super-admin.complaints.status', $complaint->id) }}" method="POST" class="space-y-3 text-xs">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">নতুন স্ট্যাটাস *</label>
                            <select name="status" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
                                @foreach(\App\Models\Complaint::STATUSES as $st)
                                    <option value="{{ $st }}" {{ $complaint->status === $st ? 'selected' : '' }}>
                                        {{ \App\Models\Complaint::statusLabelFor($st) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">অগ্রাধিকার</label>
                            <select name="priority" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
                                <option value="low" {{ $complaint->priority === 'low' ? 'selected' : '' }}>নিম্ন (Low)</option>
                                <option value="medium" {{ $complaint->priority === 'medium' ? 'selected' : '' }}>মধ্যম (Medium)</option>
                                <option value="high" {{ $complaint->priority === 'high' ? 'selected' : '' }}>উচ্চ (High)</option>
                                <option value="urgent" {{ $complaint->priority === 'urgent' ? 'selected' : '' }}>জরুরি (Urgent)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-slate-300 font-semibold mb-1">দায়িত্বপ্রাপ্ত কর্মকর্তা</label>
                        <select name="assigned_to_user_id" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
                            <option value="">— অনির্ধারিত —</option>
                            @foreach($supportStaff as $staff)
                                <option value="{{ $staff->id }}" {{ $complaint->assigned_to_user_id === $staff->id ? 'selected' : '' }}>
                                    {{ $staff->name }} ({{ $staff->admin_role_title ?? $staff->adminRoleBadgeLabel() }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-300 font-semibold mb-1">পরিবর্তনের নোট / কারণ (ঐচ্ছিক)</label>
                        <textarea name="note" rows="2" placeholder="স্ট্যাটাস পরিবর্তনের কারণ বা পর্যবেক্ষণ..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none"></textarea>
                    </div>

                    <label class="flex items-center gap-2 text-slate-400 cursor-pointer">
                        <input type="checkbox" name="is_internal" value="1" class="rounded bg-slate-900 border-slate-700 text-amber-500">
                        <span>অভ্যন্তরীণ নোট হিসেবে রাখুন (অভিযোগকারী দেখবে না)</span>
                    </label>

                    <button type="submit" class="w-full bg-sky-600 hover:bg-sky-500 text-white font-bold py-2.5 rounded-xl transition cursor-pointer">
                        <i class="fa-solid fa-floppy-disk mr-1.5"></i> স্ট্যাটাস আপডেট করুন
                    </button>
                </form>
            </div>

            <!-- 3. Add Follow-up Note -->
            <div class="bg-slate-950 border border-slate-800 rounded-2xl p-5 shadow-lg">
                <h2 class="text-sm font-bold text-white flex items-center gap-2 mb-3">
                    <i class="fa-solid fa-comment-dots text-amber-400"></i>
                    <span>ফলো-আপ মন্তব্য যুক্ত করুন</span>
                </h2>
                <form action="{{ route('super-admin.complaints.notes.store', $complaint->id) }}" method="POST" class="space-y-3 text-xs">
                    @csrf
                    <div>
                        <textarea name="note" rows="3" required placeholder="অভিযোগকারীর সাথে যোগাযোগের বিবরণ বা পরবর্তী পদক্ষেপ লিখুন..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none"></textarea>
                    </div>
                    <label class="flex items-center gap-2 text-slate-400 cursor-pointer">
                        <input type="checkbox" name="is_internal" value="1" class="rounded bg-slate-900 border-slate-700 text-amber-500">
                        <span>শুধুমাত্র অভ্যন্তরীণ নোট (Internal Staff Note)</span>
                    </label>
                    <button type="submit" class="w-full bg-slate-800 hover:bg-slate-700 text-white font-semibold py-2.5 rounded-xl border border-slate-700 transition cursor-pointer">
                        <i class="fa-solid fa-plus mr-1.5"></i> মন্তব্য সংরক্ষণ করুন
                    </button>
                </form>
            </div>
        </div>

        <!-- Right Column: Complete Chronological History Timeline -->
        <div class="lg:col-span-7 bg-slate-950 border border-slate-800 rounded-2xl p-6 shadow-lg h-fit">
            <div class="flex items-center justify-between mb-5">
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-clock-rotate-left text-emerald-400"></i>
                    <span>সমাধান ও কার্যক্রমের সম্পূর্ণ ইতিহাস</span>
                </h2>
                <span class="text-xs px-2.5 py-1 rounded-full bg-slate-900 border border-slate-800 text-slate-300 font-mono">
                    মোট {{ $complaint->histories->count() }}টি ধাপ
                </span>
            </div>

            <div class="relative border-l-2 border-slate-800 ml-3 pl-6 space-y-5">
                @forelse($complaint->histories as $history)
                <div class="relative bg-slate-900/90 border border-slate-800 rounded-xl p-4 text-xs space-y-2">
                    <span class="w-3 h-3 rounded-full bg-emerald-500 border-2 border-slate-950 absolute -left-[31px] top-4"></span>

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-bold {{ $history->actionBadgeClass() }}">
                                {{ $history->actionLabel() }}
                            </span>
                            @if($history->from_status && $history->to_status && $history->from_status !== $history->to_status)
                                <span class="text-[11px] font-mono text-slate-400">
                                    {{ \App\Models\Complaint::statusLabelFor($history->from_status) }}
                                    <i class="fa-solid fa-arrow-right mx-1 text-emerald-400"></i>
                                    <span class="text-white font-semibold">{{ \App\Models\Complaint::statusLabelFor($history->to_status) }}</span>
                                </span>
                            @endif
                            @if($history->is_internal)
                                <span class="px-2 py-0.5 rounded bg-amber-500/15 text-amber-300 border border-amber-500/30 text-[10px] font-semibold">
                                    <i class="fa-solid fa-lock mr-0.5"></i> Internal
                                </span>
                            @endif
                        </div>
                        <span class="text-[11px] text-slate-500 font-mono">{{ $history->created_at?->format('d M Y, h:i A') }}</span>
                    </div>

                    @if($history->note)
                    <p class="text-slate-200 leading-relaxed whitespace-pre-line">{{ $history->note }}</p>
                    @endif

                    <div class="text-[11px] text-slate-400 flex items-center gap-2 pt-1 border-t border-slate-800/80">
                        <i class="fa-solid fa-user-shield text-slate-500"></i>
                        <span class="font-semibold text-slate-300">{{ $history->actor_name }}</span>
                        @if($history->actor_role)
                            <span class="text-slate-500">({{ $history->actor_role }})</span>
                        @endif
                    </div>
                </div>
                @empty
                <div class="text-center py-8 text-xs text-slate-500">কোনো ইতিহাস পাওয়া যায়নি।</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
