<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>অভিভাবকের মাধ্যমে ছুটির আবেদন | {{ $institution->name }}</title>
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
        <div class="bg-gradient-to-r from-sky-700 to-indigo-700 text-white rounded-3xl p-6 sm:p-8 shadow-lg">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 text-xs font-bold mb-2">
                        <i class="fa-solid fa-user-shield"></i>
                        <span>অভিভাবক অনলাইন ছুটি আবেদন পোর্টাল</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold">{{ $institution->name }}</h1>
                    <p class="text-sky-100 text-sm mt-1">{{ $institution->address ?? '' }} @if($institution->eiin) &bull; EIIN: {{ $institution->eiin }} @endif</p>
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

        @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-sm font-semibold">
            <i class="fa-solid fa-triangle-exclamation text-rose-600 mr-1.5"></i>{{ session('error') }}
        </div>
        @endif

        @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <!-- Leave Status Tracker -->
        <div class="bg-white rounded-3xl border border-slate-200 p-5 sm:p-6 shadow-xs">
            <h2 class="text-base font-bold text-slate-900 mb-3"><i class="fa-solid fa-magnifying-glass text-sky-600 mr-1.5"></i>শিক্ষার্থীর ছুটির আবেদনের অবস্থা ও ইতিহাস দেখুন</h2>
            <form method="GET" action="{{ route('public.student-leave.form', ['institutionCode' => $institution->code]) }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <input type="text" name="admission_number" value="{{ $trackAdmissionNo }}" placeholder="শিক্ষার্থীর ভর্তি নম্বর (Admission No)" class="rounded-xl border border-slate-300 px-3.5 py-2.5">
                <input type="text" name="guardian_phone" value="{{ $trackPhone }}" placeholder="নিবন্ধিত অভিভাবকের মোবাইল নম্বর" class="rounded-xl border border-slate-300 px-3.5 py-2.5">
                <button type="submit" class="rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold px-4 py-2.5">অবস্থা যাচাই করুন</button>
            </form>

            @if($trackAdmissionNo !== '' && $trackPhone !== '')
                @if($trackedStudent)
                <div class="mt-4 bg-sky-50/70 border border-sky-200 rounded-2xl p-4 space-y-2 text-xs">
                    <div class="font-bold text-slate-900 text-sm">{{ $trackedStudent->name }} ({{ $trackedStudent->academicClass?->name ?? '-' }}, রোল: {{ $trackedStudent->roll_number }})</div>
                    @forelse($trackedLeaves as $tl)
                    <div class="bg-white border border-slate-200 rounded-xl p-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-bold text-slate-800">{{ $tl->title }} ({{ $tl->leaveTypeLabel() }})</div>
                            <div class="text-[11px] text-slate-500">{{ $tl->start_date?->format('d M Y') }} – {{ $tl->end_date?->format('d M Y') }} ({{ $tl->days_count }} দিন)</div>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $tl->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($tl->status === 'pending' ? 'bg-amber-50 text-amber-700' : 'bg-rose-50 text-rose-700') }}">
                            {{ $tl->statusLabel() }}
                        </span>
                    </div>
                    @empty
                    <div class="text-slate-500">এই শিক্ষার্থীর কোনো ছুটির রেকর্ড পাওয়া যায়নি।</div>
                    @endforelse
                </div>
                @else
                <div class="mt-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3 text-xs font-semibold">
                    প্রদত্ত ভর্তি নম্বর ও মোবাইল নম্বরের সাথে কোনো শিক্ষার্থী মেলেনি।
                </div>
                @endif
            @endif
        </div>

        <!-- Guardian Leave Application Form -->
        <div class="bg-white rounded-3xl border border-slate-200 p-5 sm:p-8 shadow-xs">
            <h2 class="text-xl font-extrabold text-slate-900 mb-1">অভিভাবকের মাধ্যমে ছুটির আবেদন ফরম</h2>
            <p class="text-xs text-slate-500 mb-5">শিক্ষার্থীর ভর্তি নম্বর (অথবা শ্রেণি ও রোল) এবং প্রতিষ্ঠানে নিবন্ধিত অভিভাবকের মোবাইল নম্বর দিয়ে আবেদন জমা দিন।</p>

            <form method="POST" action="{{ route('public.student-leave.submit', ['institutionCode' => $institution->code]) }}" class="space-y-4 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ভর্তি নম্বর (Admission No)</label>
                        <input type="text" name="admission_number" value="{{ old('admission_number') }}" placeholder="যেমন: SCH-ADM-2026-001" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">অথবা শ্রেণি</label>
                        <select name="academic_class_id" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                            <option value="">শ্রেণি নির্বাচন করুন</option>
                            @foreach($classes as $cls)
                                <option value="{{ $cls->id }}" @selected(old('academic_class_id') == $cls->id)>{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">এবং রোল নম্বর</label>
                        <input type="number" name="roll_number" value="{{ old('roll_number') }}" min="1" placeholder="যেমন: ১" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">অভিভাবকের নাম *</label>
                        <input type="text" name="guardian_name" value="{{ old('guardian_name') }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">নিবন্ধিত মোবাইল নম্বর *</label>
                        <input type="text" name="guardian_phone" value="{{ old('guardian_phone') }}" required placeholder="017XXXXXXXX" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শিক্ষার্থীর সাথে সম্পর্ক *</label>
                        <input type="text" name="guardian_relation" value="{{ old('guardian_relation', 'পিতা') }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ছুটির ধরন *</label>
                        <select name="leave_type" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                            @foreach(\App\Models\StudentLeave::LEAVE_TYPES as $k => $lbl)
                                <option value="{{ $k }}" @selected(old('leave_type') === $k)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ছুটির বিষয় *</label>
                        <input type="text" name="title" value="{{ old('title') }}" required placeholder="যেমন: অসুস্থতার কারণে ছুটি" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শুরুর তারিখ *</label>
                        <input type="date" name="start_date" value="{{ old('start_date', now()->toDateString()) }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শেষ তারিখ *</label>
                        <input type="date" name="end_date" value="{{ old('end_date', now()->toDateString()) }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">
                    </div>
                </div>

                <div>
                    <label class="font-bold text-slate-700 block mb-1">বিস্তারিত কারণ *</label>
                    <textarea name="reason" rows="3" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5">{{ old('reason') }}</textarea>
                </div>

                <button type="submit" class="px-8 py-3 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold text-sm shadow-md shadow-sky-600/20">
                    <i class="fa-solid fa-paper-plane mr-1.5"></i>ছুটির আবেদন জমা দিন
                </button>
            </form>
        </div>
    </div>
</body>
</html>
