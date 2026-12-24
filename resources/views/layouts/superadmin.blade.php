<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Super Admin Panel') | ই-শিক্ষা বাংলাদেশ</title>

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
                            500: '#10b981',
                            600: '#059669',
                            700: '#047857',
                        }
                    }
                }
            }
        }
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.3/dist/cdn.min.js"></script>
</head>
<body class="bg-slate-900 text-slate-100 antialiased font-sans">

    @if(session('success'))
    <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)" class="fixed bottom-5 right-5 z-50 bg-emerald-600 text-white px-5 py-3.5 rounded-xl shadow-xl flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-xl"></i>
        <div class="font-medium text-sm">{{ session('success') }}</div>
        <button @click="show = false" class="ml-2 text-white/80 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
    </div>
    @endif

    <div class="flex h-screen overflow-hidden">
        <!-- Sidebar -->
        <aside class="w-72 bg-slate-950 border-r border-slate-800 flex flex-col flex-shrink-0">
            <!-- Brand -->
            <div class="p-5 border-b border-slate-800/80">
                <a href="{{ route('super-admin.dashboard') }}" class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-emerald-600 to-teal-400 flex items-center justify-center text-white shadow-lg shadow-emerald-500/20">
                        <i class="fa-solid fa-shield-halved text-xl"></i>
                    </div>
                    <div>
                        <div class="font-bold text-lg text-white tracking-tight flex items-center gap-1.5">
                            eShikkha <span class="text-xs px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">Super Admin</span>
                        </div>
                        <div class="text-xs text-slate-400">বাংলাদেশ শিক্ষা কমান্ড সেন্টার</div>
                    </div>
                </a>
            </div>

            <!-- Nav Links -->
            @php
                $panelUser = auth()->user();
                $canAccess = fn (string $permission): bool => $panelUser !== null && $panelUser->hasAdminPermission($permission);
                $pendingApprovalsBadge = \App\Models\Institution::where('status', 'pending')->count();
                $pendingFinanceBadge = \App\Models\PlatformTransaction::where('status', 'pending')->count();
                $openComplaintsBadge = \App\Models\Complaint::whereIn('status', \App\Models\Complaint::OPEN_STATUSES)->count();
                $isMaintenanceOn = (bool) (\App\Models\PlatformSetting::currentIfReady()?->maintenance_mode ?? false);
                $platformAdminsCount = \App\Models\User::whereIn('role', \App\Models\User::PLATFORM_ADMIN_ROLES)->count();
            @endphp
            <nav class="flex-1 overflow-y-auto px-4 py-5 space-y-1.5 text-sm">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 px-3 mb-2">সারাদেশ ওভারভিউ</div>

                @if($canAccess('view_dashboard'))
                <a href="{{ route('super-admin.dashboard') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.dashboard') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-chart-pie w-5"></i>
                    <span>ন্যাশনাল ড্যাশবোর্ড</span>
                </a>
                @endif

                @if($canAccess('global_search'))
                <a href="{{ route('super-admin.search') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.search*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-magnifying-glass w-5"></i>
                    <span>গ্লোবাল সার্চ</span>
                    <span class="ml-auto text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-800 text-slate-400">Ctrl+K</span>
                </a>
                @endif

                @if($canAccess('manage_institutions'))
                <a href="{{ route('super-admin.institutions') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.institutions*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-building-columns w-5"></i>
                    <span>শিক্ষা প্রতিষ্ঠানসমূহ</span>
                    <span class="ml-auto text-xs px-2 py-0.5 rounded-full bg-slate-800 text-slate-300">{{ \App\Models\Institution::count() }}</span>
                </a>
                @endif

                @if($canAccess('approve_institutions'))
                <a href="{{ route('super-admin.approvals') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.approvals*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-clipboard-check w-5"></i>
                    <span>আবেদন অনুমোদন</span>
                    @if($pendingApprovalsBadge > 0)
                        <span class="ml-auto text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-300 border border-amber-500/30">{{ $pendingApprovalsBadge }}</span>
                    @endif
                </a>
                @endif

                @if($canAccess('inspect_portals'))
                <a href="{{ route('super-admin.portals') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.portals') || request()->routeIs('super-admin.teachers.inspect') || request()->routeIs('super-admin.students.inspect') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-eye w-5"></i>
                    <span>সকল পোর্টাল পরিদর্শন</span>
                </a>
                @endif

                @if($canAccess('manage_subscriptions'))
                <a href="{{ route('super-admin.subscriptions') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.subscriptions') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-mobile-screen-button w-5"></i>
                    <span>স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন</span>
                </a>
                @endif

                @if($canAccess('manage_finances'))
                <a href="{{ route('super-admin.finance') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.finance*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-sack-dollar w-5"></i>
                    <span>ফাইন্যান্স ও আয়-ব্যয়</span>
                    @if($pendingFinanceBadge > 0)
                        <span class="ml-auto text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-300 border border-amber-500/30">{{ $pendingFinanceBadge }}</span>
                    @endif
                </a>
                <a href="{{ route('super-admin.student-fees') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.student-fees*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-hand-holding-dollar w-5"></i>
                    <span>শিক্ষার্থী ফি ও লেনদেন</span>
                </a>
                @endif

                @if($canAccess('manage_notices'))
                <a href="{{ route('super-admin.notices') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.notices*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-bullhorn w-5"></i>
                    <span>ন্যাশনাল কমিউনিকেশন</span>
                </a>
                @endif

                @if($canAccess('manage_complaints'))
                <a href="{{ route('super-admin.complaints') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.complaints*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-headset w-5"></i>
                    <span>অভিযোগ ও সাপোর্ট সেন্টার</span>
                    @if($openComplaintsBadge > 0)
                        <span class="ml-auto text-[11px] font-bold px-2 py-0.5 rounded-full bg-rose-500/20 text-rose-300 border border-rose-500/30">{{ $openComplaintsBadge }}</span>
                    @endif
                </a>
                @endif

                @if($canAccess('view_monitoring'))
                <a href="{{ route('super-admin.monitoring') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.monitoring*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-wave-square w-5"></i>
                    <span>অ্যাক্টিভিটি ও মনিটরিং</span>
                </a>
                @endif

                @if($canAccess('view_reports'))
                <a href="{{ route('super-admin.reports') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.reports*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-chart-line w-5"></i>
                    <span>জাতীয় পরিসংখ্যান ও রিপোর্ট</span>
                </a>
                @endif

                @if($canAccess('manage_backups'))
                <a href="{{ route('super-admin.backups') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.backups*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-database w-5"></i>
                    <span>ব্যাকআপ ও রিস্টোর</span>
                </a>
                @endif

                @if($canAccess('manage_settings'))
                <a href="{{ route('super-admin.settings') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.settings*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-sliders w-5"></i>
                    <span>সিস্টেম সেটিংস ও অ্যাপ</span>
                    @if($isMaintenanceOn)
                        <span class="ml-auto text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-300 border border-amber-500/30">Maint.</span>
                    @endif
                </a>
                @endif

                @if($canAccess('manage_admins'))
                <a href="{{ route('super-admin.admins') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('super-admin.admins*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/30' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60' }}">
                    <i class="fa-solid fa-users-gear w-5"></i>
                    <span>অ্যাডমিন ও কর্মী</span>
                    <span class="ml-auto text-xs px-2 py-0.5 rounded-full bg-slate-800 text-slate-300">{{ $platformAdminsCount }}</span>
                </a>
                @endif

                <div class="pt-5 text-[11px] font-semibold uppercase tracking-wider text-slate-500 px-3 mb-2">সুইচ ও পোর্টাল</div>

                @if($canAccess('inspect_portals'))
                <a href="{{ route('super-admin.enter-institution-panel') }}" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium text-emerald-400 bg-emerald-950/40 border border-emerald-800/50 hover:bg-emerald-900/40 transition">
                    <i class="fa-solid fa-school w-5"></i>
                    <span>প্রতিষ্ঠান ম্যানেজমেন্ট প্যানেল</span>
                    <i class="fa-solid fa-arrow-up-right-from-square text-xs ml-auto"></i>
                </a>
                @endif

                <a href="{{ route('home') }}" target="_blank" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl font-medium text-slate-400 hover:text-slate-200 hover:bg-slate-800/60 transition">
                    <i class="fa-solid fa-globe w-5"></i>
                    <span>মূল ওয়েবসাইট (Homepage)</span>
                    <i class="fa-solid fa-arrow-up-right-from-square text-xs ml-auto"></i>
                </a>
            </nav>

            <!-- Bottom User Profile -->
            @php
                $displayName = $panelUser?->name ?? 'Super Admin';
                $displayEmail = $panelUser?->email ?? 'skbayzid02@gmail.com';
                $displayRole = $panelUser ? $panelUser->adminRoleBadgeLabel() : 'Root Super Admin';
                $initials = collect(explode(' ', trim($displayName)))->filter()->take(2)->map(fn ($p) => strtoupper(substr($p, 0, 1)))->implode('') ?: 'SA';
            @endphp
            <div class="p-4 border-t border-slate-800 bg-slate-950/60">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-slate-800 border border-emerald-500 flex items-center justify-center font-bold text-emerald-400 text-xs">
                        {{ $initials }}
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="text-sm font-semibold text-white truncate">{{ $displayName }}</div>
                        <div class="text-[11px] text-emerald-400 truncate">{{ $displayRole }}</div>
                        <div class="text-[11px] text-slate-400 truncate">{{ $displayEmail }}</div>
                    </div>
                    <form action="{{ route('super-admin.logout') }}" method="POST" class="inline">
                        @csrf
                        <button type="submit" title="নিরাপদ লগআউট" class="text-slate-400 hover:text-rose-400 p-1.5 transition cursor-pointer">
                            <i class="fa-solid fa-right-from-bracket"></i>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col overflow-hidden bg-slate-900">
            <!-- Topbar -->
            <header class="h-16 bg-slate-950/80 backdrop-blur border-b border-slate-800 px-6 flex items-center justify-between gap-4 z-20">
                <!-- Live Global Search Bar (Ctrl+K) -->
                @if($canAccess('global_search'))
                <div
                    class="relative flex-1 max-w-xl"
                    x-data="{
                        q: @js(request('q', '')),
                        open: false,
                        loading: false,
                        results: { counts: { total: 0 }, institutions: [], teachers: [], students: [], guardians: [] },
                        timer: null,
                        fetchSuggestions() {
                            clearTimeout(this.timer);
                            const term = this.q.trim();
                            if (!term) {
                                this.open = false;
                                this.results = { counts: { total: 0 }, institutions: [], teachers: [], students: [], guardians: [] };
                                return;
                            }
                            this.loading = true;
                            this.open = true;
                            this.timer = setTimeout(async () => {
                                try {
                                    const res = await fetch(@js(route('super-admin.search.suggest')) + '?q=' + encodeURIComponent(term), {
                                        headers: { 'Accept': 'application/json' }
                                    });
                                    if (res.ok) {
                                        this.results = await res.json();
                                    }
                                } catch (_) {}
                                this.loading = false;
                            }, 220);
                        }
                    }"
                    @keydown.window.ctrl.k.prevent="$refs.globalSearchInput.focus(); $refs.globalSearchInput.select();"
                    @click.away="open = false"
                >
                    <form action="{{ route('super-admin.search') }}" method="GET" class="relative">
                        <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                        <input
                            x-ref="globalSearchInput"
                            x-model="q"
                            @input="fetchSuggestions()"
                            @focus="if (q.trim()) open = true"
                            type="text"
                            name="q"
                            autocomplete="off"
                            placeholder="গ্লোবাল সার্চ: প্রতিষ্ঠান, শিক্ষক, শিক্ষার্থী, অভিভাবক, EIIN, কোড বা User ID..."
                            class="w-full bg-slate-900 border border-slate-700/80 focus:border-emerald-500 rounded-xl pl-9 pr-16 py-2 text-xs text-white placeholder-slate-400 focus:outline-none transition"
                        >
                        <span class="hidden sm:inline-flex items-center px-1.5 py-0.5 rounded bg-slate-800 border border-slate-700 text-[10px] font-mono text-slate-400 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none">Ctrl+K</span>
                    </form>

                    <!-- Instant Dropdown Results -->
                    <div
                        x-show="open"
                        style="display: none;"
                        class="absolute left-0 right-0 mt-2 bg-slate-950 border border-slate-700 rounded-2xl shadow-2xl overflow-hidden z-50 max-h-[70vh] overflow-y-auto text-xs"
                    >
                        <template x-if="loading">
                            <div class="p-4 text-center text-slate-400">
                                <i class="fa-solid fa-spinner fa-spin mr-1.5 text-emerald-400"></i> অনুসন্ধান করা হচ্ছে...
                            </div>
                        </template>

                        <template x-if="!loading && results.counts.total === 0">
                            <div class="p-4 text-center text-slate-400">
                                "<span class="text-white font-semibold" x-text="q"></span>" এর কোনো ফলাফল পাওয়া যায়নি।
                            </div>
                        </template>

                        <template x-if="!loading && results.counts.total > 0">
                            <div class="divide-y divide-slate-800">
                                <template x-if="results.institutions.length > 0">
                                    <div class="p-2.5">
                                        <div class="px-2 pb-1 text-[10px] font-bold uppercase tracking-wider text-emerald-400">শিক্ষা প্রতিষ্ঠান</div>
                                        <template x-for="inst in results.institutions" :key="'i-' + inst.id">
                                            <a :href="inst.url" class="flex items-center justify-between px-2.5 py-2 rounded-lg hover:bg-slate-900 transition">
                                                <div class="min-w-0">
                                                    <div class="font-bold text-white truncate" x-text="inst.name"></div>
                                                    <div class="text-[10px] text-slate-400 font-mono" x-text="'কোড: ' + inst.code + (inst.eiin ? ' • EIIN: ' + inst.eiin : '') + ' • ' + inst.district"></div>
                                                </div>
                                                <span class="text-[10px] text-emerald-400 font-semibold ml-2 flex-shrink-0">বিস্তারিত →</span>
                                            </a>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="results.teachers.length > 0">
                                    <div class="p-2.5">
                                        <div class="px-2 pb-1 text-[10px] font-bold uppercase tracking-wider text-teal-400">শিক্ষক</div>
                                        <template x-for="t in results.teachers" :key="'t-' + t.id">
                                            <a :href="t.url" class="flex items-center justify-between px-2.5 py-2 rounded-lg hover:bg-slate-900 transition">
                                                <div class="min-w-0">
                                                    <div class="font-bold text-white truncate" x-text="t.name"></div>
                                                    <div class="text-[10px] text-slate-400 font-mono" x-text="(t.user_id ? 'UID #' + t.user_id + ' • ' : '') + (t.employee_id || '') + (t.institution_name ? ' • ' + t.institution_name : '')"></div>
                                                </div>
                                                <span class="text-[10px] text-teal-400 font-semibold ml-2 flex-shrink-0">শিক্ষক অ্যাপ →</span>
                                            </a>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="results.students.length > 0">
                                    <div class="p-2.5">
                                        <div class="px-2 pb-1 text-[10px] font-bold uppercase tracking-wider text-indigo-400">শিক্ষার্থী</div>
                                        <template x-for="s in results.students" :key="'s-' + s.id">
                                            <a :href="s.url" class="flex items-center justify-between px-2.5 py-2 rounded-lg hover:bg-slate-900 transition">
                                                <div class="min-w-0">
                                                    <div class="font-bold text-white truncate" x-text="s.name + ' (রোল #' + s.roll_number + ')'"></div>
                                                    <div class="text-[10px] text-slate-400 font-mono" x-text="(s.user_id ? 'UID #' + s.user_id + ' • ' : '') + (s.admission_number || '') + (s.institution_name ? ' • ' + s.institution_name : '')"></div>
                                                </div>
                                                <span class="text-[10px] text-indigo-400 font-semibold ml-2 flex-shrink-0">স্টুডেন্ট অ্যাপ →</span>
                                            </a>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="results.guardians.length > 0">
                                    <div class="p-2.5">
                                        <div class="px-2 pb-1 text-[10px] font-bold uppercase tracking-wider text-amber-400">অভিভাবক</div>
                                        <template x-for="g in results.guardians" :key="'g-' + g.id">
                                            <a :href="g.url" class="flex items-center justify-between px-2.5 py-2 rounded-lg hover:bg-slate-900 transition">
                                                <div class="min-w-0">
                                                    <div class="font-bold text-white truncate" x-text="g.name"></div>
                                                    <div class="text-[10px] text-slate-400 font-mono" x-text="'UID #' + g.id + ' • ' + (g.phone || g.email) + ' • সন্তান: ' + g.children_count + ' জন'"></div>
                                                </div>
                                                <span class="text-[10px] text-amber-400 font-semibold ml-2 flex-shrink-0">দেখুন →</span>
                                            </a>
                                        </template>
                                    </div>
                                </template>

                                <a :href="@js(route('super-admin.search')) + '?q=' + encodeURIComponent(q.trim())" class="block p-3 text-center bg-slate-900 hover:bg-emerald-600/20 text-emerald-400 font-bold transition">
                                    সকল ফলাফল দেখুন (<span x-text="results.counts.total"></span>টি) →
                                </a>
                            </div>
                        </template>
                    </div>
                </div>
                @else
                <div class="text-sm font-semibold text-slate-300">@yield('page-title', 'Super Admin Panel')</div>
                @endif

                <div class="flex items-center gap-2.5 flex-shrink-0">
                    @if($canAccess('inspect_portals'))
                    <a href="{{ route('super-admin.portals') }}" class="hidden md:flex text-xs bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 px-3 py-1.5 rounded-lg items-center gap-2 transition">
                        <i class="fa-solid fa-eye text-emerald-400"></i>
                        <span>শিক্ষক ও স্টুডেন্ট অ্যাপ</span>
                    </a>
                    <a href="{{ route('super-admin.enter-institution-panel') }}" class="text-xs bg-emerald-600 hover:bg-emerald-500 text-white font-medium px-3.5 py-1.5 rounded-lg flex items-center gap-1.5 shadow-md shadow-emerald-600/30 transition">
                        <i class="fa-solid fa-arrow-right-to-bracket"></i>
                        <span>প্রতিষ্ঠান প্যানেল</span>
                    </a>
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
