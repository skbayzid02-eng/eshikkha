<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('institution.default_title')) | {{ __('institution.brand_name') }}</title>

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
                        sans: {!! app()->getLocale() === 'en' ? '[\'"Plus Jakarta Sans"\', \'"Hind Siliguri"\', \'sans-serif\']' : '[\'"Hind Siliguri"\', \'"Plus Jakarta Sans"\', \'sans-serif\']' !!},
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
                                {{ __('institution.types.' . ($institution->type ?? 'school')) }}
                            </span>
                            <span class="text-xs text-slate-500 font-mono">{{ __('institution.eiin_label') }}: {{ $institution->eiin ?? __('institution.not_available') }}</span>
                        </div>
                    </div>
                </div>

                <!-- Locked Single-Institution Security Badge -->
                <div class="mt-3 flex items-center justify-between text-[11px] bg-emerald-50/80 border border-emerald-200/80 rounded-lg px-2.5 py-1.5 text-emerald-800 font-semibold">
                    <span class="truncate"><i class="fa-solid fa-shield-halved text-emerald-600 mr-1.5"></i>{{ __('institution.secure_panel_badge') }}</span>
                    <span class="font-mono text-emerald-700 ml-2 flex-shrink-0">#{{ $institution->code }}</span>
                </div>
            </div>

            <!-- Navigation Links -->
            @php
                $canAccessModule = function (string ...$permissions): bool {
                    $authUser = auth()->user();
                    if (! $authUser) {
                        return false;
                    }
                    foreach ($permissions as $permission) {
                        if ($authUser->hasInstitutionPermission($permission)) {
                            return true;
                        }
                    }

                    return false;
                };
            @endphp
            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1 text-sm">
                <a href="{{ route('institution.dashboard') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.dashboard') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-chart-line w-5"></i>
                    <span>{{ __('institution.nav.dashboard') }}</span>
                </a>

                @if($canAccessModule('manage_students'))
                <a href="{{ route('institution.academic-years') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.academic-years*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-calendar-check w-5"></i>
                    <span>{{ __('institution.nav.academic_years') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_students'))
                <a href="{{ route('institution.classes') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.classes*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-shapes w-5"></i>
                    <span>{{ __('institution.nav.classes') }}</span>
                    <span class="ml-auto text-xs px-2 py-0.5 rounded-full {{ request()->routeIs('institution.classes*') ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600' }}">
                        @if(isset($activeYear) && $activeYear)
                            {{ $institution->academicClasses()->where(function($q) use ($activeYear) { $q->where('academic_year_id', $activeYear->id); if ($activeYear->name === '2026') { $q->orWhereNull('academic_year_id'); } })->count() }}
                        @else
                            {{ $institution->academicClasses()->count() }}
                        @endif
                    </span>
                </a>
                @endif

                @if($canAccessModule('manage_students'))
                <a href="{{ route('institution.students') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.students*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-user-graduate w-5"></i>
                    <span>{{ __('institution.nav.students') }}</span>
                    <span class="ml-auto text-xs px-2 py-0.5 rounded-full {{ request()->routeIs('institution.students*') ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600' }}">
                        @if(isset($activeYear) && $activeYear)
                            {{ $activeYear->enrollments()->exists() ? $activeYear->enrollments()->count() : ($activeYear->name === '2026' ? $institution->students()->count() : 0) }}
                        @else
                            {{ $institution->students()->count() }}
                        @endif
                    </span>
                </a>
                @endif

                @if($canAccessModule('manage_admissions'))
                <a href="{{ route('institution.admissions') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.admissions*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-user-plus w-5"></i>
                    <span>{{ __('institution.nav.admissions') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_leaves'))
                <a href="{{ route('institution.student-leaves') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.student-leaves*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-file-pen w-5"></i>
                    <span>{{ __('institution.nav.student_leaves') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_teachers'))
                <a href="{{ route('institution.teachers') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.teachers*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-chalkboard-user w-5"></i>
                    <span>{{ __('institution.nav.teachers') }}</span>
                    <span class="ml-auto text-xs px-2 py-0.5 rounded-full {{ request()->routeIs('institution.teachers*') ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600' }}">
                        {{ $institution->teachers()->count() }}
                    </span>
                </a>
                @endif

                @if($canAccessModule('manage_payroll'))
                <a href="{{ route('institution.payroll') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.payroll*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-money-check-dollar w-5"></i>
                    <span>{{ __('institution.nav.payroll') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_leaves'))
                <a href="{{ route('institution.teacher-leaves') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.teacher-leaves*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-calendar-xmark w-5"></i>
                    <span>{{ __('institution.nav.teacher_leaves') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_attendance'))
                <a href="{{ route('institution.attendance') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.attendance') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-clipboard-check w-5"></i>
                    <span>{{ __('institution.nav.attendance') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_attendance'))
                <a href="{{ route('institution.qr-attendance') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.qr-attendance*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-qrcode w-5"></i>
                    <span>{{ __('institution.nav.qr_attendance') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_students', 'manage_teachers'))
                <a href="{{ route('institution.id-cards') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.id-cards*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-id-card w-5"></i>
                    <span>{{ __('institution.nav.id_cards') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_fees_accounts'))
                <a href="{{ route('institution.fees') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.fees') || request()->routeIs('institution.fees.store') || request()->routeIs('institution.fees.pay') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-receipt w-5"></i>
                    <span>{{ __('institution.nav.fees') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_fees_accounts'))
                <a href="{{ route('institution.fees-accounts') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.fees-accounts*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-scale-balanced w-5"></i>
                    <span>{{ __('institution.nav.fees_accounts') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_exams_results'))
                <a href="{{ route('institution.result-engine') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.result-engine*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-calculator w-5"></i>
                    <span>{{ __('institution.nav.result_engine') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_exams_results'))
                <a href="{{ route('institution.seat-plans') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.seat-plans*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-chair w-5"></i>
                    <span>{{ __('institution.nav.seat_plans') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_exams_results'))
                <a href="{{ route('institution.routines') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.routines*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-calendar-days w-5"></i>
                    <span>{{ __('institution.nav.routines') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_exams_results'))
                <a href="{{ route('institution.homework-diary') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.homework-diary*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-book-open-reader w-5"></i>
                    <span>{{ __('institution.nav.homework_diary') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_exams_results'))
                <a href="{{ route('institution.auto-bell') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.auto-bell*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-bell-concierge w-5"></i>
                    <span>{{ __('institution.nav.auto_bell') }}</span>
                </a>
                @endif

                @if($institution->has_hostel && $canAccessModule('manage_students'))
                <a href="{{ route('institution.hostel') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.hostel*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-bed w-5"></i>
                    <span>{{ __('institution.nav.hostel') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_library'))
                <a href="{{ route('institution.library') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.library*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-book-bookmark w-5"></i>
                    <span>{{ __('institution.nav.library') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_transport'))
                <a href="{{ route('institution.transport') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.transport*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-bus w-5"></i>
                    <span>{{ __('institution.nav.transport') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_inventory'))
                <a href="{{ route('institution.inventory') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.inventory*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-boxes-stacked w-5"></i>
                    <span>{{ __('institution.nav.inventory') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_calendar_notices'))
                <a href="{{ route('institution.calendar') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.calendar*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-calendar-days w-5"></i>
                    <span>{{ __('institution.nav.calendar') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_documents'))
                <a href="{{ route('institution.documents') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.documents*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-folder-closed w-5"></i>
                    <span>{{ __('institution.nav.documents') }}</span>
                </a>
                @endif

                @if($canAccessModule('view_reports'))
                <a href="{{ route('institution.reports') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.reports*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-chart-pie w-5"></i>
                    <span>{{ __('institution.nav.reports') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_roles_permissions'))
                <a href="{{ route('institution.roles') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.roles*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-user-shield w-5"></i>
                    <span>{{ __('institution.nav.roles') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_students'))
                <a href="{{ route('institution.testimonials') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.testimonials*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-award w-5"></i>
                    <span>{{ __('institution.nav.testimonials') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_calendar_notices'))
                <a href="{{ route('institution.notices') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.notices*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-bell w-5"></i>
                    <span>{{ __('institution.nav.notices') }}</span>
                </a>
                @endif

                @if($canAccessModule('manage_calendar_notices'))
                <a href="{{ route('institution.push-notifications') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.push-notifications*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <i class="fa-solid fa-paper-plane w-5"></i>
                    <span>{{ __('institution.nav.push_notifications') }}</span>
                </a>
                @endif

                <a href="{{ route('institution.complaints') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('institution.complaints*') ? 'bg-rose-600 text-white shadow-sm' : 'text-rose-700 bg-rose-50/60 hover:bg-rose-100' }}">
                    <i class="fa-solid fa-headset w-5"></i>
                    <span>{{ __('institution.nav.complaints') }}</span>
                </a>

                <div class="pt-4 border-t border-slate-200 mt-4">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 px-3 mb-2">{{ __('institution.other_links') }}</div>

                    <a href="{{ route('home') }}" target="_blank" class="flex items-center gap-3 px-3 py-2 rounded-lg font-medium text-slate-600 hover:bg-slate-100 transition">
                        <i class="fa-solid fa-globe w-5"></i>
                        <span>{{ __('institution.main_website') }}</span>
                    </a>
                </div>
            </nav>

            <!-- Bottom Info -->
            <div class="p-3 border-t border-slate-200 bg-slate-50 flex items-center justify-between text-xs text-slate-500">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span>{{ __('institution.active_campus') }}</span>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button type="submit" title="{{ __('institution.logout') }}" class="text-rose-600 hover:text-rose-700 font-medium bg-transparent border-0 p-0 cursor-pointer">{{ __('institution.logout') }}</button>
                </form>
            </div>
        </aside>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- Top Header -->
            <header class="h-16 bg-white border-b border-slate-200 px-6 flex items-center justify-between z-10 shadow-xs">
                <div class="flex items-center gap-4">
                    <h1 class="text-lg font-bold text-slate-800">
                        @yield('page_title', __('institution.panel_title'))
                    </h1>
                    <span class="text-xs text-slate-500 hidden sm:inline">
                        <i class="fa-regular fa-clock mr-1"></i> {{ \Carbon\Carbon::now()->format('d M, Y') }} ({{ __('institution.today') }})
                    </span>
                </div>

                <div class="flex items-center gap-3">
                    <!-- Offline-First Sync Status & Conflict Resolver -->
                    <div
                        x-data="{
                            online: navigator.onLine,
                            syncing: false,
                            pendingCount: 0,
                            conflicts: [],
                            conflictModal: false,
                            init() {
                                if (window.EShikkhaOfflineSync) {
                                    window.EShikkhaOfflineSync.subscribe((s) => {
                                        this.online = s.online;
                                        this.syncing = s.syncing;
                                        this.pendingCount = s.pendingCount;
                                        this.conflicts = s.conflicts || [];
                                    });
                                }
                            },
                            async triggerSync() {
                                if (window.EShikkhaOfflineSync) {
                                    await window.EShikkhaOfflineSync.syncNow();
                                }
                            },
                            async resolveItem(id, decision) {
                                if (window.EShikkhaOfflineSync) {
                                    await window.EShikkhaOfflineSync.resolveConflict(id, decision);
                                }
                            }
                        }"
                        class="flex items-center gap-2"
                    >
                        <button
                            type="button"
                            @click="triggerSync()"
                            :title="online ? '{{ app()->getLocale() === 'en' ? 'Online — Click to sync offline data' : 'অনলাইন — সিঙ্ক করতে ক্লিক করুন' }}' : '{{ app()->getLocale() === 'en' ? 'Offline Mode — Changes are saved locally' : 'অফলাইন মোড — পরিবর্তনগুলো লোকালভাবে সেভ হচ্ছে' }}'"
                            class="text-xs font-bold px-2.5 py-1.5 rounded-xl border flex items-center gap-1.5 transition"
                            :class="online ? 'bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100' : 'bg-amber-50 border-amber-300 text-amber-800'"
                        >
                            <span class="w-2 h-2 rounded-full" :class="online ? 'bg-emerald-500' : 'bg-amber-500 animate-pulse'"></span>
                            <span x-text="syncing ? '{{ app()->getLocale() === 'en' ? 'Syncing...' : 'সিঙ্ক হচ্ছে...' }}' : (online ? '{{ app()->getLocale() === 'en' ? 'Online' : 'অনলাইন' }}' : '{{ app()->getLocale() === 'en' ? 'Offline' : 'অফলাইন' }}')"></span>
                            <span x-show="pendingCount > 0" x-cloak class="px-1.5 py-0.5 rounded-full bg-amber-600 text-white text-[10px]" x-text="pendingCount"></span>
                        </button>

                        <button
                            type="button"
                            x-show="conflicts.length > 0"
                            x-cloak
                            @click="conflictModal = true"
                            class="text-xs font-bold px-2.5 py-1.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-100 flex items-center gap-1.5 transition"
                        >
                            <i class="fa-solid fa-code-branch"></i>
                            <span>{{ app()->getLocale() === 'en' ? 'Conflicts' : 'কনফ্লিক্ট' }}</span>
                            <span class="px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px]" x-text="conflicts.length"></span>
                        </button>

                        <!-- Zero-Data-Loss Conflict Resolution Modal -->
                        <div x-show="conflictModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
                            <div @click.away="conflictModal = false" class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-2xl w-full max-h-[80vh] flex flex-col overflow-hidden">
                                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                                    <h3 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                                        <i class="fa-solid fa-shield-halved text-rose-600"></i>
                                        <span>{{ app()->getLocale() === 'en' ? 'Offline Sync Conflicts (Zero Data Loss)' : 'অফলাইন সিঙ্ক কনফ্লিক্ট সমাধান (ডাটা সুরক্ষিত)' }}</span>
                                    </h3>
                                    <button type="button" @click="conflictModal = false" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
                                </div>
                                <div class="p-5 overflow-y-auto space-y-3 text-xs">
                                    <template x-for="c in conflicts" :key="c.id">
                                        <div class="p-4 rounded-xl border border-slate-200 bg-slate-50 space-y-2">
                                            <div class="flex items-center justify-between">
                                                <span class="font-bold text-slate-800" x-text="c.entity_type + ' #' + (c.entity_id || '-')"></span>
                                                <span class="text-[11px] text-slate-500" x-text="c.actor_type"></span>
                                            </div>
                                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                <div class="p-2.5 rounded-lg bg-white border border-slate-200">
                                                    <div class="font-bold text-emerald-700 mb-1">{{ app()->getLocale() === 'en' ? 'Server Version' : 'সার্ভারের ডাটা' }}</div>
                                                    <pre class="text-[10px] whitespace-pre-wrap text-slate-600" x-text="JSON.stringify(c.server_snapshot, null, 2)"></pre>
                                                </div>
                                                <div class="p-2.5 rounded-lg bg-white border border-amber-200">
                                                    <div class="font-bold text-amber-700 mb-1">{{ app()->getLocale() === 'en' ? 'Offline Version' : 'অফলাইন ডাটা' }}</div>
                                                    <pre class="text-[10px] whitespace-pre-wrap text-slate-600" x-text="JSON.stringify(c.client_snapshot, null, 2)"></pre>
                                                </div>
                                            </div>
                                            <div class="flex items-center justify-end gap-2 pt-1">
                                                <button type="button" @click="resolveItem(c.id, 'keep_server')" class="px-3 py-1.5 rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold transition">
                                                    {{ app()->getLocale() === 'en' ? 'Keep Server' : 'সার্ভারের ডাটা রাখুন' }}
                                                </button>
                                                <button type="button" @click="resolveItem(c.id, 'apply_client')" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold transition">
                                                    {{ app()->getLocale() === 'en' ? 'Apply Offline Data' : 'অফলাইন ডাটা প্রয়োগ করুন' }}
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Bangla / English Language Switcher -->
                    <div data-no-translate class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-100 p-0.5 text-xs font-bold shadow-2xs" role="group" aria-label="{{ __('institution.language_switcher') }}">
                        <a href="{{ route('institution.locale.switch', 'bn') }}"
                           class="px-2.5 py-1 rounded-lg transition {{ app()->getLocale() === 'bn' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                            বাংলা
                        </a>
                        <a href="{{ route('institution.locale.switch', 'en') }}"
                           class="px-2.5 py-1 rounded-lg transition {{ app()->getLocale() === 'en' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                            English
                        </a>
                    </div>

                    @if(isset($layoutAcademicYears) && $layoutAcademicYears->isNotEmpty())
                    <div class="relative" x-data="{ openYearDropdown: false }">
                        <button @click="openYearDropdown = !openYearDropdown" type="button" class="text-xs bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 text-indigo-700 font-bold px-3 py-1.5 rounded-lg flex items-center gap-1.5 transition cursor-pointer">
                            <i class="fa-solid fa-graduation-cap text-indigo-600"></i>
                            <span>{{ __('institution.year_dropdown.label') }}: {{ $layoutActiveYear?->name ?? (app()->getLocale() === 'en' ? '2026' : '২০২৬') }}</span>
                            <i class="fa-solid fa-chevron-down text-[10px] ml-0.5"></i>
                        </button>
                        <div x-show="openYearDropdown" @click.away="openYearDropdown = false" class="absolute right-0 mt-1.5 w-56 bg-white border border-slate-200 rounded-xl shadow-lg py-1.5 z-50 text-xs" style="display: none;">
                            <div class="px-3 py-1 text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('institution.year_dropdown.switch_heading') }}</div>
                            @foreach($layoutAcademicYears as $ay)
                            <a href="{{ route('institution.academic-years.switch', $ay->id) }}" class="flex items-center justify-between px-3 py-2 hover:bg-indigo-50 transition {{ ($layoutActiveYear?->id === $ay->id) ? 'font-bold text-indigo-600 bg-indigo-50/50' : 'text-slate-700' }}">
                                <span>{{ $ay->name }} @if($ay->is_current) <span class="text-[10px] text-emerald-600 font-normal">({{ __('institution.year_dropdown.current') }})</span> @endif</span>
                                @if($layoutActiveYear?->id === $ay->id)
                                <i class="fa-solid fa-check text-indigo-600 text-xs"></i>
                                @endif
                            </a>
                            @endforeach
                            <div class="border-t border-slate-100 mt-1 pt-1">
                                <button type="button" @click="openYearDropdown = false; $dispatch('open-quick-year-modal')" class="w-full text-left flex items-center gap-1.5 px-3 py-1.5 text-emerald-700 hover:bg-emerald-50 font-bold transition text-[11px] cursor-pointer">
                                    <i class="fa-solid fa-plus"></i>
                                    <span>{{ app()->getLocale() === 'en' ? 'Add New Academic Year' : 'নতুন শিক্ষাবর্ষ যুক্ত করুন' }}</span>
                                </button>
                                <a href="{{ route('institution.academic-years') }}" class="flex items-center gap-1.5 px-3 py-1.5 text-slate-500 hover:text-indigo-600 transition text-[11px]">
                                    <i class="fa-solid fa-gear"></i>
                                    <span>{{ __('institution.year_dropdown.manage') }}</span>
                                </a>
                            </div>
                        </div>
                    </div>
                    @endif

                </div>
            </header>

            @if(isset($superAdminAccessSession) && $superAdminAccessSession)
            @php
                $isSpecialWrite = $superAdminAccessSession->allowsWrite()
                    && auth()->user()?->hasAdminPermission('special_institution_access')
                    && (int) $superAdminAccessSession->institution_id === (int) session('active_institution_id');
            @endphp
            <div class="px-6 py-2.5 border-b flex flex-wrap items-center justify-between gap-3 text-xs {{ $isSpecialWrite ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-amber-50 border-amber-200 text-amber-950' }}">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full font-bold {{ $isSpecialWrite ? 'bg-rose-600 text-white' : 'bg-amber-500 text-white' }}">
                        <i class="fa-solid {{ $isSpecialWrite ? 'fa-shield-halved' : 'fa-eye' }}"></i>
                        <span>{{ $isSpecialWrite ? 'বিশেষ পরিবর্তন অ্যাক্সেস (Special Write — অডিট চালু)' : 'পর্যবেক্ষণ মোড (Read-Only — পরিবর্তন বন্ধ)' }}</span>
                    </span>
                    <span class="font-semibold">কারণ: {{ $superAdminAccessSession->reason }}</span>
                    @if($isSpecialWrite && $superAdminAccessSession->expires_at)
                    <span class="font-mono text-[11px] px-2 py-0.5 rounded bg-rose-100 text-rose-800">
                        মেয়াদ: {{ $superAdminAccessSession->expires_at->format('h:i A') }}
                    </span>
                    @endif
                </div>
                <form method="POST" action="{{ route('super-admin.portals.exit') }}">
                    @csrf
                    <button type="submit" class="px-3 py-1 rounded-lg font-bold text-white transition cursor-pointer {{ $isSpecialWrite ? 'bg-rose-600 hover:bg-rose-700' : 'bg-slate-800 hover:bg-slate-900' }}">
                        <i class="fa-solid fa-right-from-bracket mr-1"></i>প্যানেল থেকে প্রস্থান
                    </button>
                </form>
            </div>
            @endif

            <!-- Unified Global Academic Year Bar (Synced Across ALL Institution Admin Panel Pages) -->
            @if(isset($layoutAcademicYears) && $layoutAcademicYears->isNotEmpty())
            <div x-data="{ quickYearModal: false, quickYearName: '{{ ((int) ($layoutAcademicYears->max('name') ?: 2026)) + 1 }}' }"
                 @open-quick-year-modal.window="quickYearModal = true"
                 @keydown.escape.window="quickYearModal = false"
                 class="bg-indigo-50/80 border-b border-indigo-200/80 px-6 py-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="inline-flex items-center gap-1.5 font-bold text-indigo-900">
                        <i class="fa-solid fa-calendar-check text-indigo-600"></i>
                        <span>{{ app()->getLocale() === 'en' ? 'Active Academic Year:' : 'সক্রিয় শিক্ষাবর্ষ:' }}</span>
                    </span>
                    <span class="px-2.5 py-0.5 rounded-full bg-indigo-600 text-white font-mono font-black text-xs shadow-2xs">
                        {{ $layoutActiveYear?->name ?? '2026' }}
                    </span>
                    <span class="text-[11px] text-slate-500 hidden md:inline">
                        {{ app()->getLocale() === 'en' ? '• Any year added here syncs across all modules' : '• যেকোনো পেজ থেকে সাল যুক্ত বা পরিবর্তন করলে সকল মডিউলে স্বয়ংক্রিয়ভাবে যুক্ত হবে' }}
                    </span>
                </div>

                <div class="flex items-center gap-1.5 flex-wrap">
                    @foreach($layoutAcademicYears as $ay)
                    <a href="{{ route('institution.academic-years.switch', $ay->id) }}"
                       class="px-2.5 py-1 rounded-lg font-mono font-bold text-xs transition {{ ($layoutActiveYear?->id === $ay->id) ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-white hover:bg-indigo-100 text-slate-700 border border-indigo-200/80' }}">
                        {{ $ay->name }}
                    </a>
                    @endforeach
                    <button type="button" @click="quickYearModal = true"
                            class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs flex items-center gap-1 shadow-2xs transition cursor-pointer">
                        <i class="fa-solid fa-plus text-[10px]"></i>
                        <span>{{ app()->getLocale() === 'en' ? 'Add Year' : 'নতুন সাল' }}</span>
                    </button>
                </div>

                <!-- Quick Add Academic Year Modal -->
                <div x-show="quickYearModal" x-cloak @click.self="quickYearModal = false" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
                    <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
                        <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                            <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                                <i class="fa-solid fa-calendar-plus text-emerald-600"></i>
                                <span>{{ app()->getLocale() === 'en' ? 'Add New Academic Year' : 'নতুন শিক্ষাবর্ষ (সাল) যুক্ত করুন' }}</span>
                            </h3>
                            <button type="button" @click="quickYearModal = false" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 cursor-pointer"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                        <form method="POST" action="{{ route('institution.academic-years.store') }}" class="p-5 space-y-3.5 text-xs">
                            @csrf
                            <input type="hidden" name="switch_immediately" value="1">
                            <div class="p-3 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-900 text-[11px] font-medium">
                                {{ app()->getLocale() === 'en' ? 'Adding a year here makes it immediately available across every module in this institution panel.' : 'এখানে নতুন সাল যুক্ত করলে ড্যাশবোর্ড, শিক্ষার্থী, ফি ও অ্যাকাউন্টস, পরিবহন, ছুটি, আইডি কার্ড, অটো ঘন্টাসহ প্রতিষ্ঠানের সকল পেজে স্বয়ংক্রিয়ভাবে যুক্ত হয়ে যাবে।' }}
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">{{ app()->getLocale() === 'en' ? 'Academic Year (e.g. 2027, 2028, 2029) *' : 'শিক্ষাবর্ষ / সাল (যেমন: 2027, 2028, 2029) *' }}</label>
                                <input type="text" name="name" x-model="quickYearName" required placeholder="2027"
                                       class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono font-bold text-slate-900">
                            </div>
                            <label class="flex items-center gap-2 text-slate-700 font-semibold cursor-pointer">
                                <input type="checkbox" name="is_current" value="1" class="rounded border-slate-300 text-emerald-600">
                                <span>{{ app()->getLocale() === 'en' ? 'Set as default active year for institution' : 'প্রতিষ্ঠানের বর্তমান মূল শিক্ষাবর্ষ হিসেবে সেট করুন' }}</span>
                            </label>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" @click="quickYearModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold cursor-pointer">{{ app()->getLocale() === 'en' ? 'Cancel' : 'বাতিল' }}</button>
                                <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">{{ app()->getLocale() === 'en' ? 'Save & Sync Everywhere' : 'সংরক্ষণ করুন' }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            @endif

            <!-- Page Body -->
            <main class="flex-1 overflow-y-auto p-6 md:p-8">
                @yield('content')
            </main>
        </div>
    </div>

    <script src="/js/institution-offline-sync.js"></script>
    @stack('scripts')
</body>
</html>
