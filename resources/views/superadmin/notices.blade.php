@extends('layouts.superadmin')

@section('title', 'ন্যাশনাল কমিউনিকেশন সেন্টার')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950/60 p-6 rounded-3xl border border-slate-800 shadow-xl">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/10 text-emerald-400 text-xs font-semibold mb-2 border border-emerald-500/20">
            <i class="fa-solid fa-tower-broadcast"></i>
            <span>National Communication Center</span>
        </div>
        <h1 class="text-2xl font-extrabold text-white">ন্যাশনাল কমিউনিকেশন সেন্টার</h1>
        <p class="text-xs text-slate-400 mt-1">
            সব প্রতিষ্ঠান, নির্দিষ্ট প্রতিষ্ঠান, বিভাগ বা জেলাভিত্তিক — শিক্ষক, শিক্ষার্থী ও অভিভাবকদের আলাদাভাবে Push Notification, SMS ও Email পাঠান এবং পৌঁছেছে ও পড়েছে কি না লাইভ ট্র্যাক করুন।
        </p>
    </div>

    <!-- Overall KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-xs text-slate-400 font-semibold">মোট প্রচারিত নোটিশ</div>
            <div class="text-2xl font-extrabold font-mono text-white mt-1">{{ $totalCampaigns }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-xs text-slate-400 font-semibold">পৌঁছেছে (Delivered)</div>
            <div class="text-2xl font-extrabold font-mono text-emerald-400 mt-1">{{ number_format($totalDelivered) }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-xs text-slate-400 font-semibold">পড়েছে (Read)</div>
            <div class="text-2xl font-extrabold font-mono text-sky-400 mt-1">{{ number_format($totalRead) }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-xs text-slate-400 font-semibold">গড় পড়ার হার (Read Rate)</div>
            <div class="text-2xl font-extrabold font-mono text-amber-400 mt-1">{{ $readRate }}%</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Multi-Scope & Multi-Channel Composer -->
        <div class="bg-slate-950 p-6 rounded-2xl border border-slate-800 lg:col-span-5 shadow-lg" x-data="{ scopeType: @js(old('scope_type', 'all_institutions')) }">
            <h2 class="text-base font-bold text-white mb-4 flex items-center gap-2">
                <i class="fa-solid fa-paper-plane text-emerald-400"></i>
                <span>নতুন নোটিশ পাঠান</span>
            </h2>

            @if($errors->any())
            <div class="mb-4 rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-300">
                <i class="fa-solid fa-circle-exclamation mr-1.5"></i>{{ $errors->first() }}
            </div>
            @endif

            <form action="{{ route('super-admin.notices.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf

                <!-- 1. Target Scope -->
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">১. কোন এলাকা / প্রতিষ্ঠানে পাঠাবেন *</label>
                    <div class="grid grid-cols-2 gap-2">
                        @php
                            $scopeOptions = [
                                'all_institutions' => ['label' => 'সব প্রতিষ্ঠান', 'icon' => 'fa-globe'],
                                'institution' => ['label' => 'নির্দিষ্ট প্রতিষ্ঠান', 'icon' => 'fa-building-columns'],
                                'division' => ['label' => 'বিভাগভিত্তিক', 'icon' => 'fa-map'],
                                'district' => ['label' => 'জেলাভিত্তিক', 'icon' => 'fa-location-dot'],
                            ];
                        @endphp
                        @foreach($scopeOptions as $val => $opt)
                        <label
                            class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition"
                            :class="scopeType === '{{ $val }}' ? 'bg-emerald-600/20 border-emerald-500 text-emerald-300 font-bold' : 'bg-slate-900 border-slate-700 text-slate-300 hover:border-slate-600'"
                        >
                            <input type="radio" name="scope_type" value="{{ $val }}" x-model="scopeType" class="hidden">
                            <i class="fa-solid {{ $opt['icon'] }}"></i>
                            <span>{{ $opt['label'] }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>

                <!-- Dynamic Scope Selector -->
                <div x-show="scopeType === 'institution'" style="display: none;">
                    <label class="block text-slate-300 font-semibold mb-1">নির্দিষ্ট প্রতিষ্ঠান নির্বাচন *</label>
                    <select name="institution_id" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:outline-none focus:border-emerald-500">
                        <option value="">— প্রতিষ্ঠান বেছে নিন —</option>
                        @foreach($institutions as $inst)
                            <option value="{{ $inst->id }}" {{ (string) old('institution_id') === (string) $inst->id ? 'selected' : '' }}>
                                {{ $inst->name }} (#{{ $inst->code }} • {{ $inst->district }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div x-show="scopeType === 'division' || scopeType === 'district'" style="display: none;">
                    <label class="block text-slate-300 font-semibold mb-1">বিভাগ নির্বাচন <span x-show="scopeType === 'division'">*</span></label>
                    <select name="target_division" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:outline-none focus:border-emerald-500">
                        <option value="">— বিভাগ বেছে নিন —</option>
                        @foreach($divisions as $div)
                            <option value="{{ $div }}" {{ old('target_division') === $div ? 'selected' : '' }}>{{ $div }} বিভাগ</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="scopeType === 'district'" style="display: none;">
                    <label class="block text-slate-300 font-semibold mb-1">জেলা নির্বাচন / লিখুন *</label>
                    <input type="text" name="target_district" list="district-list" value="{{ old('target_district') }}" placeholder="যেমন: Dhaka, Rajshahi, Sylhet..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:outline-none focus:border-emerald-500">
                    <datalist id="district-list">
                        @foreach($districts as $dist)
                            <option value="{{ $dist }}"></option>
                        @endforeach
                    </datalist>
                </div>

                <!-- 2. Audience Role -->
                <div>
                    <label class="block text-slate-300 font-semibold mb-1">২. প্রাপকের ধরন (আলাদা বা সবাই) *</label>
                    <select name="audience" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:outline-none focus:border-emerald-500">
                        <option value="all" {{ old('audience') === 'all' ? 'selected' : '' }}>সকল ব্যবহারকারী (প্রতিষ্ঠান, শিক্ষক, শিক্ষার্থী ও অভিভাবক)</option>
                        <option value="institutions" {{ old('audience') === 'institutions' ? 'selected' : '' }}>শুধুমাত্র প্রতিষ্ঠান অ্যাডমিন</option>
                        <option value="teachers" {{ old('audience') === 'teachers' ? 'selected' : '' }}>শুধুমাত্র শিক্ষক (Teacher App)</option>
                        <option value="students" {{ old('audience') === 'students' ? 'selected' : '' }}>শুধুমাত্র শিক্ষার্থী (Student App)</option>
                        <option value="guardians" {{ old('audience') === 'guardians' ? 'selected' : '' }}>শুধুমাত্র অভিভাবক (Guardian App)</option>
                    </select>
                </div>

                <!-- 3. Channels -->
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">৩. পাঠানোর মাধ্যম (Channels) *</label>
                    <div class="grid grid-cols-3 gap-2">
                        <label class="flex items-center justify-center gap-1.5 p-2.5 rounded-xl bg-slate-900 border border-slate-700 cursor-pointer hover:border-emerald-500 text-slate-200 font-semibold">
                            <input type="checkbox" name="channels[]" value="push" checked class="rounded bg-slate-950 border-slate-600 text-emerald-500">
                            <i class="fa-solid fa-bell text-emerald-400"></i>
                            <span>Push</span>
                        </label>
                        <label class="flex items-center justify-center gap-1.5 p-2.5 rounded-xl bg-slate-900 border border-slate-700 cursor-pointer hover:border-amber-500 text-slate-200 font-semibold">
                            <input type="checkbox" name="channels[]" value="sms" checked class="rounded bg-slate-950 border-slate-600 text-amber-500">
                            <i class="fa-solid fa-comment-sms text-amber-400"></i>
                            <span>SMS</span>
                        </label>
                        <label class="flex items-center justify-center gap-1.5 p-2.5 rounded-xl bg-slate-900 border border-slate-700 cursor-pointer hover:border-sky-500 text-slate-200 font-semibold">
                            <input type="checkbox" name="channels[]" value="email" checked class="rounded bg-slate-950 border-slate-600 text-sky-500">
                            <i class="fa-solid fa-envelope text-sky-400"></i>
                            <span>Email</span>
                        </label>
                    </div>
                </div>

                <!-- 4. Title & Body -->
                <div>
                    <label class="block text-slate-300 font-semibold mb-1">নোটিশের শিরোনাম *</label>
                    <input type="text" name="title" value="{{ old('title') }}" required placeholder="জরুরি জাতীয় বা প্রতিষ্ঠানিক বার্তা..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:outline-none focus:border-emerald-500">
                </div>

                <div>
                    <label class="block text-slate-300 font-semibold mb-1">বিস্তারিত বিবরণ *</label>
                    <textarea name="content" rows="4" required placeholder="নোটিশের বিস্তারিত বিবরণ লিখুন..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:outline-none focus:border-emerald-500">{{ old('content') }}</textarea>
                </div>

                <label class="flex items-center gap-2 text-slate-300 cursor-pointer">
                    <input type="checkbox" name="is_pinned" value="1" class="rounded bg-slate-900 border-slate-700 text-emerald-600">
                    <span>গুরুত্বপূর্ণ নোটিশ হিসেবে পিন করে রাখুন</span>
                </label>

                <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-500 text-white font-bold py-3 rounded-xl transition shadow-lg shadow-emerald-600/30">
                    <i class="fa-solid fa-paper-plane mr-1.5"></i> নোটিশ পাঠান ও ডেলিভারি ট্র্যাক করুন
                </button>
            </form>
        </div>

        <!-- Sent Notices & Live Delivery/Read Tracking -->
        <div class="bg-slate-950 p-6 rounded-2xl border border-slate-800 lg:col-span-7 shadow-lg space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-chart-simple text-emerald-400"></i>
                    <span>প্রেরিত নোটিশ ও ডেলিভারি/রিড স্ট্যাটাস</span>
                </h2>
            </div>

            <div class="space-y-4">
                @forelse($notices as $notice)
                @php
                    $total = (int) ($notice->deliveries_count ?? 0);
                    $delivered = (int) ($notice->delivered_count ?? 0);
                    $read = (int) ($notice->read_count ?? 0);
                    $unread = max($total - $read, 0);
                    $pct = $total > 0 ? round(($read / $total) * 100) : 0;

                    $scopeLabel = match ($notice->scope_type ?? 'all_institutions') {
                        'institution' => 'প্রতিষ্ঠান: ' . ($notice->institution?->name ?? '#' . $notice->institution_id),
                        'division' => 'বিভাগ: ' . ($notice->target_division ?? 'N/A'),
                        'district' => 'জেলা: ' . ($notice->target_district ?? 'N/A'),
                        default => 'সব প্রতিষ্ঠান (সারাদেশ)',
                    };

                    $audienceLabel = match ($notice->audience) {
                        'institutions' => 'প্রতিষ্ঠান অ্যাডমিন',
                        'teachers' => 'শিক্ষক',
                        'students' => 'শিক্ষার্থী',
                        'guardians' => 'অভিভাবক',
                        default => 'সকল ব্যবহারকারী',
                    };
                @endphp
                <div class="bg-slate-900 p-4 rounded-xl border border-slate-800 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1.5 text-[10px]">
                            <span class="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 font-bold">
                                {{ $scopeLabel }}
                            </span>
                            <span class="px-2 py-0.5 rounded-full bg-indigo-500/15 text-indigo-300 border border-indigo-500/30 font-bold">
                                {{ $audienceLabel }}
                            </span>
                            @if($notice->sent_via_push)
                                <span class="px-2 py-0.5 rounded bg-teal-500/15 text-teal-300 font-mono font-bold">Push</span>
                            @endif
                            @if($notice->sent_via_sms)
                                <span class="px-2 py-0.5 rounded bg-amber-500/15 text-amber-300 font-mono font-bold">SMS</span>
                            @endif
                            @if($notice->sent_via_email)
                                <span class="px-2 py-0.5 rounded bg-sky-500/15 text-sky-300 font-mono font-bold">Email</span>
                            @endif
                        </div>
                        <span class="text-[11px] text-slate-500 font-mono">{{ $notice->published_at?->format('d M, Y') }}</span>
                    </div>

                    <div>
                        <h3 class="font-bold text-white text-sm">{{ $notice->title }}</h3>
                        <p class="text-xs text-slate-300 mt-1 leading-relaxed">{{ $notice->content }}</p>
                    </div>

                    <!-- Delivery & Read Progress Bar -->
                    <div class="bg-slate-950/80 border border-slate-800 rounded-xl p-3 space-y-2 text-[11px]">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-3 font-mono">
                                <span class="text-slate-300">মোট: <strong class="text-white">{{ $total }}</strong></span>
                                <span class="text-emerald-400"><i class="fa-solid fa-check-double mr-0.5"></i>পৌঁছেছে: <strong>{{ $delivered }}</strong></span>
                                <span class="text-sky-400"><i class="fa-solid fa-eye mr-0.5"></i>পড়েছে: <strong>{{ $read }}</strong></span>
                                <span class="text-amber-400">অপঠিত: <strong>{{ $unread }}</strong></span>
                            </div>
                            <a href="{{ route('super-admin.notices.report', $notice->id) }}" class="text-emerald-400 hover:text-emerald-300 font-sans font-bold">
                                বিস্তারিত রিপোর্ট →
                            </a>
                        </div>
                        <div class="w-full h-1.5 bg-slate-800 rounded-full overflow-hidden">
                            <div class="h-full bg-gradient-to-r from-emerald-500 to-sky-400 rounded-full" style="width: {{ $pct }}%"></div>
                        </div>
                    </div>
                </div>
                @empty
                <div class="text-center py-10 text-xs text-slate-500">এখনো কোনো নোটিশ পাঠানো হয়নি।</div>
                @endforelse
            </div>

            @if($notices->hasPages())
            <div class="pt-2">{{ $notices->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
