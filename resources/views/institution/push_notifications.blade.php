@extends('layouts.institution')

@section('page_title', 'পুশ নোটিফিকেশন কেন্দ্র')

@section('content')
<div class="space-y-6" x-data="{ targetType: 'all_teachers', selectedClassId: '' }">
    <!-- Header & Push Engine Status -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-xs">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 flex items-center gap-2.5">
                <span class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center">
                    <i class="fa-solid fa-paper-plane"></i>
                </span>
                <span>পুশ নোটিফিকেশন কেন্দ্র</span>
            </h1>
            <p class="text-xs text-slate-500 mt-1">টিচার অ্যাপ এবং স্টুডেন্ট অ্যাপে রিয়েল-টাইমে টার্গেটেড পুশ নোটিফিকেশন পাঠান</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($stats['fcm_configured'])
                <span class="px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <i class="fa-solid fa-circle-check mr-1"></i> FCM + কাস্টম পুশ সক্রিয়
                </span>
            @else
                <span class="px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200">
                    <i class="fa-solid fa-bolt mr-1"></i> কাস্টম রিয়েল-টাইম পুশ সার্ভার সক্রিয় (FCM .env অপশনাল)
                </span>
            @endif
        </div>
    </div>

    <!-- Metrics Row -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="text-xs text-slate-500">মোট ক্যাম্পেইন</div>
            <div class="text-2xl font-extrabold text-slate-900 mt-1">{{ $stats['campaigns_count'] }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="text-xs text-slate-500">মোট ডেলিভার্ড নোটিফিকেশন</div>
            <div class="text-2xl font-extrabold text-emerald-600 mt-1">{{ $stats['delivered_total'] }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="text-xs text-slate-500">অপঠিত নোটিফিকেশন</div>
            <div class="text-2xl font-extrabold text-amber-600 mt-1">{{ $stats['unread_total'] }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="text-xs text-slate-500">সংযুক্ত ডিভাইস টোকেন</div>
            <div class="text-2xl font-extrabold text-indigo-600 mt-1">{{ $stats['device_tokens_count'] }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Composer Form -->
        <div class="lg:col-span-5 bg-white p-6 rounded-2xl border border-slate-200 shadow-xs">
            <h2 class="text-base font-bold text-slate-900 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-bullhorn text-emerald-600"></i>
                <span>নতুন পুশ নোটিফিকেশন পাঠান</span>
            </h2>

            <form action="{{ route('institution.push-notifications.send') }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">টার্গেট প্রাপক নির্বাচন করুন</label>
                    <select name="target_type" x-model="targetType" class="w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500">
                        <option value="all_teachers">সকল শিক্ষক (টিচার অ্যাপ)</option>
                        <option value="specific_teacher">নির্দিষ্ট একজন শিক্ষক</option>
                        <option value="all_students">সকল শিক্ষার্থী (স্টুডেন্ট অ্যাপ)</option>
                        <option value="class_students">নির্দিষ্ট শ্রেণির শিক্ষার্থী</option>
                        <option value="specific_student">নির্দিষ্ট একজন শিক্ষার্থী</option>
                        <option value="all_users">সকল শিক্ষক ও শিক্ষার্থী</option>
                    </select>
                </div>

                <!-- Specific Teacher -->
                <div x-show="targetType === 'specific_teacher'" x-cloak>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">শিক্ষক নির্বাচন করুন</label>
                    <select name="teacher_id" class="w-full rounded-xl border-slate-300 text-sm">
                        <option value="">-- শিক্ষক বেছে নিন --</option>
                        @foreach($teachers as $t)
                            <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->employee_id }})</option>
                        @endforeach
                    </select>
                </div>

                <!-- Specific Class -->
                <div x-show="targetType === 'class_students'" x-cloak>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">শ্রেণি নির্বাচন করুন</label>
                    <select name="academic_class_id" x-model="selectedClassId" class="w-full rounded-xl border-slate-300 text-sm">
                        <option value="">-- শ্রেণি বেছে নিন --</option>
                        @foreach($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Specific Student -->
                <div x-show="targetType === 'specific_student'" x-cloak>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">শিক্ষার্থী নির্বাচন করুন</label>
                    <select name="student_id" class="w-full rounded-xl border-slate-300 text-sm">
                        <option value="">-- শিক্ষার্থী বেছে নিন --</option>
                        @foreach($students as $s)
                            <option value="{{ $s->id }}">{{ $s->name }} (রোল #{{ $s->roll_number }} - {{ $s->academicClass?->name }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">ক্যাটাগরি</label>
                    <select name="category" class="w-full rounded-xl border-slate-300 text-sm">
                        <option value="admin_announcement">সাধারণ ঘোষণা</option>
                        <option value="urgent_alert">জরুরি সতর্কতা</option>
                        <option value="exam_update">পরীক্ষা আপডেট</option>
                        <option value="attendance_alert">হাজিরা সতর্কতা</option>
                        <option value="fee_reminder">ফি রিমাইন্ডার</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">শিরোনাম (Title)</label>
                    <input type="text" name="title" required maxlength="255" placeholder="যেমন: আগামীকাল সকাল ১০টায় জরুরি মিটিং" class="w-full rounded-xl border-slate-300 text-sm">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">বিস্তারিত বার্তা (Message)</label>
                    <textarea name="body" rows="4" required maxlength="2000" placeholder="নোটিফিকেশনের বিস্তারিত এখানে লিখুন..." class="w-full rounded-xl border-slate-300 text-sm"></textarea>
                </div>

                <button type="submit" class="w-full py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm shadow-sm transition flex items-center justify-center gap-2">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>পুশ নোটিফিকেশন পাঠান</span>
                </button>
            </form>
        </div>

        <!-- Delivery History -->
        <div class="lg:col-span-7 bg-white p-6 rounded-2xl border border-slate-200 shadow-xs">
            <h2 class="text-base font-bold text-slate-900 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-clock-rotate-left text-indigo-600"></i>
                <span>সাম্প্রতিক প্রেরিত পুশ নোটিফিকেশন হিস্ট্রি</span>
            </h2>

            @if($campaigns->isEmpty())
                <div class="text-center py-12 text-slate-400 text-sm">
                    এখনো কোনো পুশ নোটিফিকেশন পাঠানো হয়নি।
                </div>
            @else
                <div class="space-y-3">
                    @foreach($campaigns as $camp)
                        <div class="p-4 rounded-xl border border-slate-200 hover:border-emerald-200 transition">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                <div class="flex items-center gap-2">
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700">
                                        {{ $camp->target_label }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700">
                                        প্রাপক: {{ $camp->recipient_count }} জন
                                    </span>
                                    @if($camp->fcm_sent_count > 0)
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-800">
                                            FCM: {{ $camp->fcm_sent_count }}
                                        </span>
                                    @endif
                                </div>
                                <span class="text-[11px] text-slate-400">{{ $camp->created_at?->format('d M Y, h:i A') }}</span>
                            </div>
                            <h3 class="font-bold text-sm text-slate-900">{{ $camp->title }}</h3>
                            <p class="text-xs text-slate-600 mt-1">{{ $camp->body }}</p>
                            <div class="text-[11px] text-slate-400 mt-2">প্রেরক: {{ $camp->sent_by_name }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
