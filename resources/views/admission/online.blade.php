<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>অনলাইন ভর্তি আবেদন | {{ $institution->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Hind Siliguri', sans-serif; }
    </style>
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen py-8 px-4">
    <div class="max-w-4xl mx-auto space-y-6">
        <!-- Institution Header -->
        <div class="bg-gradient-to-r from-emerald-700 to-teal-600 text-white rounded-3xl p-6 sm:p-8 shadow-lg">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 text-xs font-bold mb-2">
                        <i class="fa-solid fa-graduation-cap"></i>
                        <span>ই-শিক্ষা অনলাইন ভর্তি পোর্টাল</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold">{{ $institution->name }}</h1>
                    <p class="text-emerald-100 text-sm mt-1">
                        {{ $institution->address ?? '' }} @if($institution->eiin) &bull; EIIN: {{ $institution->eiin }} @endif
                    </p>
                </div>
                <a href="{{ route('home') }}" class="px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-bold self-start">
                    <i class="fa-solid fa-house mr-1"></i>হোমপেজ
                </a>
            </div>
        </div>

        @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-2xl p-4 text-sm font-semibold">
            <i class="fa-solid fa-circle-check text-emerald-600 mr-1.5"></i>{{ session('success') }}
        </div>
        @endif

        @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs">
            <div class="font-bold mb-1">দয়া করে নিচের ত্রুটিগুলো সংশোধন করুন:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <!-- Application Status & Result Tracker -->
        <div class="bg-white rounded-3xl border border-slate-200 p-5 sm:p-6 shadow-xs">
            <h2 class="text-base font-bold text-slate-900 mb-3"><i class="fa-solid fa-magnifying-glass text-emerald-600 mr-1.5"></i>আবেদনের অবস্থা ও ভর্তি পরীক্ষার ফলাফল যাচাই</h2>
            <form method="GET" action="{{ route('public.admission.form', ['institutionCode' => $institution->code]) }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <input type="text" name="application_no" value="{{ $trackQuery }}" placeholder="আবেদন নং অথবা ট্র্যাকিং কোড" class="rounded-xl border border-slate-300 px-3.5 py-2.5">
                <input type="text" name="guardian_phone" value="{{ $trackPhone }}" placeholder="অভিভাবকের মোবাইল নম্বর (ঐচ্ছিক)" class="rounded-xl border border-slate-300 px-3.5 py-2.5">
                <button type="submit" class="rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold px-4 py-2.5">
                    অবস্থা দেখুন
                </button>
            </form>

            @if($trackQuery !== '')
                @if($trackedApplication)
                <div class="mt-4 bg-emerald-50/70 border border-emerald-200 rounded-2xl p-4 grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div>
                        <div class="text-slate-500">আবেদনকারী ও শ্রেণি</div>
                        <div class="font-bold text-slate-900 text-sm">{{ $trackedApplication->applicant_name }}</div>
                        <div class="text-slate-600">{{ $trackedApplication->academicClass?->name ?? '-' }}</div>
                    </div>
                    <div>
                        <div class="text-slate-500">আবেদন নং ও ভর্তি অবস্থা</div>
                        <div class="font-mono font-bold text-slate-900">{{ $trackedApplication->application_no }}</div>
                        <div class="font-bold text-emerald-700 mt-0.5">
                            {{ $trackedApplication->statusLabel() }}
                            @if($trackedApplication->status === 'waitlisted' && $trackedApplication->waitlist_position)
                                (অপেক্ষমাণ সিরিয়াল #{{ $trackedApplication->waitlist_position }})
                            @endif
                        </div>
                    </div>
                    <div>
                        <div class="text-slate-500">পরীক্ষার রোল, ফলাফল ও ফি</div>
                        <div>রোল: <strong class="font-mono">{{ $trackedApplication->exam_roll ?? '-' }}</strong> &bull; ফলাফল: <strong>{{ $trackedApplication->examStatusLabel() }}</strong></div>
                        @if($trackedApplication->merit_position)
                            <div class="text-indigo-700 font-bold">মেধাক্রম: #{{ $trackedApplication->merit_position }} (স্কোর: {{ $trackedApplication->final_score }})</div>
                        @endif
                        <div>ফি: <strong>{{ $trackedApplication->feeStatusLabel() }}</strong> @if($trackedApplication->receipt_no) (রসিদ: {{ $trackedApplication->receipt_no }}) @endif</div>
                    </div>
                </div>
                @else
                <div class="mt-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3 text-xs font-semibold">
                    প্রদত্ত আবেদন নং বা ট্র্যাকিং কোডের কোনো আবেদন পাওয়া যায়নি।
                </div>
                @endif
            @endif
        </div>

        <!-- Online Application Form -->
        <div class="bg-white rounded-3xl border border-slate-200 p-5 sm:p-8 shadow-xs">
            <div class="mb-5">
                <h2 class="text-xl font-extrabold text-slate-900">অনলাইন ভর্তি আবেদন ফরম</h2>
                <p class="text-xs text-slate-500 mt-0.5">সঠিক তথ্য দিয়ে নিচের ফরমটি পূরণ করুন। আবেদন জমা দেওয়ার পর আপনি তাৎক্ষণিক আবেদন নং, ট্র্যাকিং কোড ও ভর্তি পরীক্ষার রোল পাবেন।</p>
            </div>

            <form method="POST" action="{{ route('public.admission.submit', ['institutionCode' => $institution->code]) }}" class="space-y-4 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @if($openSessions->isNotEmpty())
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ভর্তি সেশন</label>
                        <select name="admission_session_id" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                            @foreach($openSessions as $ses)
                                <option value="{{ $ses->id }}">{{ $ses->title }} (ভর্তি ফি: ৳{{ number_format((float)$ses->admission_fee, 0) }})</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ভর্তির শ্রেণি *</label>
                        <select name="academic_class_id" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                            <option value="">শ্রেণি নির্বাচন করুন</option>
                            @foreach($classes as $cls)
                                <option value="{{ $cls->id }}" @selected(old('academic_class_id') == $cls->id)>{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <label class="font-bold text-slate-700 block mb-1">শিক্ষার্থীর পূর্ণ নাম *</label>
                        <input type="text" name="applicant_name" value="{{ old('applicant_name') }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">লিঙ্গ *</label>
                        <select name="gender" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                            <option value="male" @selected(old('gender') === 'male')>ছাত্র (Male)</option>
                            <option value="female" @selected(old('gender') === 'female')>ছাত্রী (Female)</option>
                            <option value="other" @selected(old('gender') === 'other')>অন্যান্য</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">জন্ম তারিখ</label>
                        <input type="date" name="dob" value="{{ old('dob') }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">জন্ম নিবন্ধন নম্বর</label>
                        <input type="text" name="birth_certificate_no" value="{{ old('birth_certificate_no') }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">রক্তের গ্রুপ</label>
                        <input type="text" name="blood_group" value="{{ old('blood_group') }}" placeholder="যেমন: O+" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পিতার নাম *</label>
                        <input type="text" name="father_name" value="{{ old('father_name') }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মাতার নাম *</label>
                        <input type="text" name="mother_name" value="{{ old('mother_name') }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">অভিভাবকের মোবাইল নম্বর *</label>
                        <input type="text" name="guardian_phone" value="{{ old('guardian_phone') }}" required placeholder="017XXXXXXXX" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">অভিভাবকের ইমেইল (ঐচ্ছিক)</label>
                        <input type="email" name="guardian_email" value="{{ old('guardian_email') }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পূর্ববর্তী শিক্ষা প্রতিষ্ঠান</label>
                        <input type="text" name="previous_institution" value="{{ old('previous_institution') }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পূর্ববর্তী শ্রেণি</label>
                        <input type="text" name="previous_class" value="{{ old('previous_class') }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">কোটা</label>
                        <select name="quota" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                            <option value="general">সাধারণ (General)</option>
                            <option value="freedom_fighter">মুক্তিযোদ্ধা কোটা</option>
                            <option value="sibling">ভাই-বোন কোটা</option>
                            <option value="merit">মেধা কোটা</option>
                            <option value="orphan">এতিম / অসচ্ছল কোটা</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="font-bold text-slate-700 block mb-1">বর্তমান ঠিকানা *</label>
                    <textarea name="present_address" rows="2" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">{{ old('present_address') }}</textarea>
                </div>

                <div class="pt-2">
                    <button type="submit" class="w-full sm:w-auto px-8 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm shadow-md shadow-emerald-600/20">
                        <i class="fa-solid fa-paper-plane mr-1.5"></i>অনলাইন ভর্তি আবেদন জমা দিন
                    </button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
