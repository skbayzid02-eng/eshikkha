<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Institution Management Panel') | ই-শিক্ষা</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Hind Siliguri"', '"Plus Jakarta Sans"', 'sans-serif'],
                    },
                    colors: {
                        brand: {
                            50: '#ecfdf5',
                            100: '#d1fae5',
                            500: '#10b981',
                            600: '#059669',
                            700: '#047857',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        [x-cloak] { display: none !important; }
    </style>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.3/dist/cdn.min.js"></script>
</head>
<body class="bg-slate-100 text-slate-800 antialiased font-sans">

    @if(session('success'))
    <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)" class="fixed bottom-5 right-5 z-50 bg-emerald-600 text-white px-5 py-3.5 rounded-xl shadow-xl flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-xl"></i>
        <div class="font-medium text-sm">{{ session('success') }}</div>
        <button @click="show = false" class="ml-2 text-white/80 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
    </div>
    @endif

    <div class="flex h-screen overflow-hidden">
        <!-- Sidebar -->
        <aside class="w-68 bg-white border-r border-slate-200 flex flex-col flex-shrink-0 shadow-sm">
            <!-- Active Institution Card -->
            <div class="p-4 border-b border-slate-200 bg-slate-50/60">
                <div class="flex items-start gap-3">
                    <div class="w-11 h-11 rounded-xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white flex items-center justify-center font-bold text-lg shadow-sm flex-shrink-0">
                        @if($institution->type === 'madrasah')
                            <i class="fa-solid fa-mosque"></i>
                        @elseif($institution->type === 'college')
                            <i class="fa-solid fa-building-columns"></i>
                        @elseif($institution->type === 'university')
                            <i class="fa-solid fa-graduation-cap"></i>
                        @else
                            <i class="fa-solid fa-school"></i>
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="font-bold text-slate-900 text-sm leading-tight truncate" title="{{ $institution->name }}">{{ $institution->name }}</div>
                        <div class="flex items-center gap-2 mt-1">
                            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 uppercase tracking-wide">
                                {{ $institution->type === 'madrasah' ? 'মাদ্রাসা' : ($institution->type === 'college' ? 'কলেজ' : ($institution->type === 'university' ? 'বিশ্ববিদ্যালয়' : 'স্কুল')) }}
                            </span>
                            <span class="text-xs text-slate-500 font-mono">EIIN: {{ $institution->eiin ?? 'N/A' }}</span>
                        </div>
                    </div>
                </div>

                <!-- Locked Single-Institution Security Badge -->
                <div class="mt-3 flex items-center justify-between text-[11px] bg-emerald-50/80 border border-emerald-200/80 rounded-lg px-2.5 py-1.5 text-emerald-800 font-semibold">
                    <span class="truncate"><i class="fa-solid fa-shield-halved text-emerald-600 mr-1.5"></i>সুরক্ষিত প্রতিষ্ঠান প্যানেল</span>
                    <span class="font-mono text-emerald-700 ml-2 flex-shrink-0">#{{ $institution->code }}</span>
                </div>
            </div>

            <!-- Navigation Links -->
            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1 text-sm">
                <a href="{{ route('institution.dashboard') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.dashboard') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-chart-line w-5"></i>
                    <span>ড্যাশবোর্ড</span>
                </a>

                <a href="{{ route('institution.academic-years') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.academic-years*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-calendar-check w-5"></i>
                    <span>শিক্ষাবর্ষ ও এনরোলমেন্ট</span>
                </a>

                <a href="{{ route('institution.classes') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.classes*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-shapes w-5"></i>
                    <span>শ্রেণি ও শাখা ব্যবস্থাপনা</span>
                    <span class="ml-auto text-xs px-2 py-0.5 rounded-full {{ request()->routeIs('institution.classes*') ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600' }}">
                        @if(isset($activeYear) && $activeYear)
                            {{ $institution->academicClasses()->where(function($q) use ($activeYear) { $q->where('academic_year_id', $activeYear->id); if ($activeYear->name === '2026') { $q->orWhereNull('academic_year_id'); } })->count() }}
                        @else
                            {{ $institution->academicClasses()->count() }}
                        @endif
                    </span>
                </a>

                <a href="{{ route('institution.students') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.students*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-user-graduate w-5"></i>
                    <span>শিক্ষার্থী তালিকা ও ভর্তি</span>
                    <span class="ml-auto text-xs px-2 py-0.5 rounded-full {{ request()->routeIs('institution.students*') ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600' }}">
                        @if(isset($activeYear) && $activeYear)
                            {{ $activeYear->enrollments()->exists() ? $activeYear->enrollments()->count() : ($activeYear->name === '2026' ? $institution->students()->count() : 0) }}
                        @else
                            {{ $institution->students()->count() }}
                        @endif
                    </span>
                </a>

                <a href="{{ route('institution.admissions') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.admissions*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-user-plus w-5"></i>
                    <span>ভর্তি ব্যবস্থাপনা (Admission)</span>
                </a>

                <a href="{{ route('institution.student-leaves') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.student-leaves*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-file-pen w-5"></i>
                    <span>শিক্ষার্থী ছুটি (Student Leave)</span>
                </a>

                <a href="{{ route('institution.teachers') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.teachers*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-chalkboard-user w-5"></i>
                    <span>শিক্ষক ও স্টাফ</span>
                    <span class="ml-auto text-xs px-2 py-0.5 rounded-full {{ request()->routeIs('institution.teachers*') ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600' }}">
                        {{ $institution->teachers()->count() }}
                    </span>
                </a>

                <a href="{{ route('institution.payroll') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.payroll*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-money-check-dollar w-5"></i>
                    <span>শিক্ষক পে-রোল (Payroll)</span>
                </a>

                <a href="{{ route('institution.teacher-leaves') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.teacher-leaves*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-calendar-xmark w-5"></i>
                    <span>শিক্ষক ও স্টাফ ছুটি (Leave)</span>
                </a>

                <a href="{{ route('institution.attendance') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.attendance') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-clipboard-check w-5"></i>
                    <span>দৈনিক হাজিরা ও RFID</span>
                </a>

                <a href="{{ route('institution.qr-attendance') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.qr-attendance*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-qrcode w-5"></i>
                    <span>QR হাজিরা স্ক্যানার</span>
                </a>

                <a href="{{ route('institution.id-cards') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.id-cards*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-id-card w-5"></i>
                    <span>আইডি কার্ড (ID Card)</span>
                </a>

                <a href="{{ route('institution.fees') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.fees') || request()->routeIs('institution.fees.store') || request()->routeIs('institution.fees.pay') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-receipt w-5"></i>
                    <span>ফি আদায় ও হিসাবরক্ষণ</span>
                </a>

                <a href="{{ route('institution.fees-accounts') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.fees-accounts*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-scale-balanced w-5"></i>
                    <span>ফি ও অ্যাকাউন্টস (Accounts)</span>
                </a>

                <a href="{{ route('institution.result-engine') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.result-engine*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-calculator w-5"></i>
                    <span>রেজাল্ট ইঞ্জিন (Result Engine)</span>
                </a>

                <a href="{{ route('institution.seat-plans') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.seat-plans*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-chair w-5"></i>
                    <span>সিট প্ল্যান (Seat Plan)</span>
                </a>

                <a href="{{ route('institution.routines') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.routines*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-calendar-days w-5"></i>
                    <span>ক্লাস রুটিন ও শিডিউল</span>
                </a>

                <a href="{{ route('institution.homework-diary') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.homework-diary*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-book-open-reader w-5"></i>
                    <span>হোমওয়ার্ক ও ডায়েরি</span>
                </a>

                <a href="{{ route('institution.auto-bell') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.auto-bell*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-bell-concierge w-5"></i>
                    <span>অটো ঘন্টা (Auto Bell)</span>
                </a>

                <a href="{{ route('institution.hostel') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.hostel*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-bed w-5"></i>
                    <span>আবাসিক ব্যবস্থাপনা</span>
                </a>

                <a href="{{ route('institution.library') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.library*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-book-bookmark w-5"></i>
                    <span>গ্রন্থাগার (Library)</span>
                </a>

                <a href="{{ route('institution.transport') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.transport*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-bus w-5"></i>
                    <span>পরিবহন (Transport)</span>
                </a>

                <a href="{{ route('institution.inventory') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.inventory*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-boxes-stacked w-5"></i>
                    <span>ইনভেন্টরি ও স্টোর (Inventory)</span>
                </a>

                <a href="{{ route('institution.calendar') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.calendar*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-calendar-days w-5"></i>
                    <span>শিক্ষাপঞ্জি ও ছুটি (Calendar)</span>
                </a>

                <a href="{{ route('institution.documents') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.documents*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-folder-closed w-5"></i>
                    <span>ডকুমেন্ট ভল্ট (Documents)</span>
                </a>

                <a href="{{ route('institution.reports') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.reports*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-chart-pie w-5"></i>
                    <span>উন্নত রিপোর্ট (Reports)</span>
                </a>

                <a href="{{ route('institution.roles') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.roles*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-user-shield w-5"></i>
                    <span>রোল ও পারমিশন (RBAC)</span>
                </a>

                <a href="{{ route('institution.testimonials') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.testimonials*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-award w-5"></i>
                    <span>প্রশংসাপত্র (Testimonial)</span>
                </a>

                <a href="{{ route('institution.notices') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.notices*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-bell w-5"></i>
                    <span>নোটিশ ও SMS অ্যালার্ট</span>
                </a>

                <a href="{{ route('institution.push-notifications') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.push-notifications*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-paper-plane w-5"></i>
                    <span>পুশ নোটিফিকেশন কেন্দ্র</span>
                </a>

                <div class="pt-4 border-t border-slate-200 mt-4">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 px-3 mb-2">অন্যান্য লিঙ্ক</div>

                    <a href="{{ route('home') }}" target="_blank" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium text-slate-600 hover:bg-slate-100 transition">
                        <i class="fa-solid fa-globe w-5"></i>
                        <span>মূল ওয়েবসাইট (Homepage)</span>
                    </a>
                </div>
            </nav>

            <!-- Bottom Info -->
            <div class="p-3 border-t border-slate-200 bg-slate-50 flex items-center justify-between text-xs text-slate-500">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span>সক্রিয় ক্যাম্পাস</span>
                </div>
                <a href="{{ route('logout') }}" title="লগআউট" class="text-rose-600 hover:text-rose-700 font-medium">লগআউট</a>
            </div>
        </aside>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- Top Header -->
            <header class="h-16 bg-white border-b border-slate-200 px-6 flex items-center justify-between z-10 shadow-xs">
                <div class="flex items-center gap-4">
                    <h1 class="text-lg font-bold text-slate-800">
                        @yield('page_title', 'প্রতিষ্ঠান ম্যানেজমেন্ট প্যানেল')
                    </h1>
                    <span class="text-xs text-slate-500 hidden sm:inline">
                        <i class="fa-regular fa-clock mr-1"></i> {{ \Carbon\Carbon::now()->format('d M, Y') }} (আজ)
                    </span>
                </div>

                <div class="flex items-center gap-3">
                    @if(isset($layoutAcademicYears) && $layoutAcademicYears->isNotEmpty())
                    <div class="relative" x-data="{ openYearDropdown: false }">
                        <button @click="openYearDropdown = !openYearDropdown" type="button" class="text-xs bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 text-indigo-700 font-bold px-3 py-1.5 rounded-lg flex items-center gap-1.5 transition">
                            <i class="fa-solid fa-graduation-cap text-indigo-600"></i>
                            <span>শিক্ষাবর্ষ: {{ $layoutActiveYear?->name ?? '২০২৬' }}</span>
                            <i class="fa-solid fa-chevron-down text-[10px] ml-0.5"></i>
                        </button>
                        <div x-show="openYearDropdown" @click.away="openYearDropdown = false" class="absolute right-0 mt-1.5 w-52 bg-white border border-slate-200 rounded-xl shadow-lg py-1.5 z-50 text-xs" style="display: none;">
                            <div class="px-3 py-1 text-[11px] font-bold text-slate-400 uppercase tracking-wider">শিক্ষাবর্ষ পরিবর্তন</div>
                            @foreach($layoutAcademicYears as $ay)
                            <a href="{{ route('institution.academic-years.switch', $ay->id) }}" class="flex items-center justify-between px-3 py-2 hover:bg-indigo-50 transition {{ ($layoutActiveYear?->id === $ay->id) ? 'font-bold text-indigo-600 bg-indigo-50/50' : 'text-slate-700' }}">
                                <span>{{ $ay->name }} @if($ay->is_current) <span class="text-[10px] text-emerald-600 font-normal">(চলতি)</span> @endif</span>
                                @if($layoutActiveYear?->id === $ay->id)
                                <i class="fa-solid fa-check text-indigo-600 text-xs"></i>
                                @endif
                            </a>
                            @endforeach
                            <div class="border-t border-slate-100 mt-1 pt-1">
                                <a href="{{ route('institution.academic-years') }}" class="flex items-center gap-1.5 px-3 py-1.5 text-slate-500 hover:text-indigo-600 transition text-[11px]">
                                    <i class="fa-solid fa-gear"></i>
                                    <span>শিক্ষাবর্ষ ও এনরোলমেন্ট পরিচালনা</span>
                                </a>
                            </div>
                        </div>
                    </div>
                    @endif

                </div>
            </header>

            <!-- Page Body -->
            <main class="flex-1 overflow-y-auto p-6 md:p-8">
                @yield('content')
            </main>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
