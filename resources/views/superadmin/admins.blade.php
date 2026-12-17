@extends('layouts.superadmin')

@section('title', 'Admin & Employee Management')
@section('page-title', 'অ্যাডমিন ও কর্মী ব্যবস্থাপনা (RBAC)')

@section('content')
<div
    class="space-y-6"
    x-data="{
        showCreateForm: {{ $errors->any() ? 'true' : 'false' }},
        role: @js(old('role', 'super_admin_staff')),
        title: @js(old('admin_role_title', '')),
        department: @js(old('department', '')),
        selectedPermissions: @js(old('permissions', ['view_dashboard', 'global_search'])),
        presets: @js($rolePresets),
        applyPreset(key) {
            const preset = this.presets[key];
            if (!preset) return;
            this.role = preset.role;
            this.title = preset.title;
            this.department = preset.department;
            this.selectedPermissions = [...preset.permissions];
        },
        selectAll() {
            this.selectedPermissions = @js(array_keys($permissionCatalog));
        },
        clearAll() {
            this.selectedPermissions = ['view_dashboard'];
        },
        togglePermission(key) {
            if (this.selectedPermissions.includes(key)) {
                this.selectedPermissions = this.selectedPermissions.filter(p => p !== key);
            } else {
                this.selectedPermissions.push(key);
            }
        }
    }"
>
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950/60 border border-slate-800 rounded-2xl p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 text-xs font-semibold px-3 py-1 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 mb-2">
                <i class="fa-solid fa-user-shield"></i>
                <span>Role-Based Access Control (RBAC)</span>
            </div>
            <h1 class="text-2xl font-bold text-white">Admin &amp; Employee Management</h1>
            <p class="text-sm text-slate-400 mt-1">
                আলাদা Admin Account ও Super Admin কর্মী তৈরি করুন, তাদের Role ও Permission নির্ধারণ করুন, কে কোন কাজ করতে পারবে তা নিয়ন্ত্রণ করুন এবং যেকোনো সময় অ্যাকাউন্ট চালু বা বন্ধ করুন।
            </p>
        </div>
        <button
            type="button"
            @click="showCreateForm = !showCreateForm"
            class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold text-sm shadow-lg shadow-emerald-600/20 transition cursor-pointer shrink-0"
        >
            <i class="fa-solid" :class="showCreateForm ? 'fa-chevron-up' : 'fa-user-plus'"></i>
            <span x-text="showCreateForm ? 'ফর্ম বন্ধ করুন' : 'নতুন Admin / কর্মী তৈরি করুন'"></span>
        </button>
    </div>

    <!-- Validation Errors -->
    @if($errors->any())
    <div class="bg-rose-950/60 border border-rose-500/40 rounded-2xl p-4 text-rose-200 text-sm">
        <div class="font-semibold flex items-center gap-2 mb-1">
            <i class="fa-solid fa-triangle-exclamation text-rose-400"></i>
            <span>অনুগ্রহ করে নিচের ত্রুটিগুলো ঠিক করুন:</span>
        </div>
        <ul class="list-disc list-inside space-y-0.5 text-xs text-rose-200/90">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Newly Created Credentials Banner -->
    @if(session('created_admin_credentials'))
    @php
        $cred = session('created_admin_credentials');
    @endphp
    <div class="bg-emerald-950/60 border border-emerald-500/40 rounded-2xl p-5">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-semibold text-emerald-300 uppercase tracking-wider mb-1">
                    <i class="fa-solid fa-key mr-1"></i> নতুন অ্যাডমিন / কর্মী লগইন তথ্য
                </div>
                <div class="text-lg font-bold text-white">
                    {{ $cred['name'] }}
                    <span class="text-xs font-mono px-2 py-0.5 rounded bg-slate-800 text-emerald-300 ml-2">{{ $cred['employee_code'] }}</span>
                    <span class="text-xs font-medium px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-200 ml-1">{{ $cred['role_label'] }}</span>
                </div>
                <div class="mt-2 grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs text-slate-200">
                    <div class="bg-slate-950/70 border border-slate-800 rounded-lg px-3 py-2">
                        <span class="text-slate-400 block">Login URL</span>
                        <span class="font-mono text-emerald-300">{{ $cred['login_url'] }}</span>
                    </div>
                    <div class="bg-slate-950/70 border border-slate-800 rounded-lg px-3 py-2">
                        <span class="text-slate-400 block">Email / Username</span>
                        <span class="font-mono text-white">{{ $cred['email'] }}</span>
                    </div>
                    <div class="bg-slate-950/70 border border-slate-800 rounded-lg px-3 py-2">
                        <span class="text-slate-400 block">Password</span>
                        <span class="font-mono text-amber-300">{{ $cred['password'] }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    <!-- KPI Strip -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="text-xs text-slate-400">মোট অ্যাডমিন ও কর্মী</div>
            <div class="text-2xl font-bold text-white mt-1">{{ $counts['total'] }}</div>
        </div>
        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="text-xs text-slate-400">সক্রিয় (Active)</div>
            <div class="text-2xl font-bold text-emerald-400 mt-1">{{ $counts['active'] }}</div>
        </div>
        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="text-xs text-slate-400">বন্ধ (Disabled)</div>
            <div class="text-2xl font-bold text-rose-400 mt-1">{{ $counts['suspended'] }}</div>
        </div>
        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="text-xs text-slate-400">আলাদা Admin Account</div>
            <div class="text-2xl font-bold text-sky-400 mt-1">{{ $counts['platform_admins'] }}</div>
        </div>
        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="text-xs text-slate-400">Super Admin কর্মী</div>
            <div class="text-2xl font-bold text-amber-400 mt-1">{{ $counts['staff'] }}</div>
        </div>
    </div>

    <!-- Create New Admin / Employee Panel -->
    <div x-show="showCreateForm" x-transition class="bg-slate-950 border border-emerald-500/30 rounded-2xl p-6 shadow-2xl">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-4 border-b border-slate-800">
            <div>
                <h2 class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-user-plus text-emerald-400"></i>
                    <span>নতুন আলাদা Admin Account বা Super Admin কর্মী তৈরি করুন</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">দ্রুত শুরু করতে নিচের Role Preset ক্লিক করুন অথবা প্রতিটি কাজের অনুমতি আলাদাভাবে ঠিক করুন।</p>
            </div>
        </div>

        <!-- Role Presets -->
        <div class="mt-4">
            <div class="text-xs font-semibold text-slate-400 mb-2">দ্রুত Role Preset নির্বাচন করুন:</div>
            <div class="flex flex-wrap gap-2">
                @foreach($rolePresets as $presetKey => $preset)
                <button
                    type="button"
                    @click="applyPreset('{{ $presetKey }}')"
                    class="text-xs px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-emerald-600/20 text-slate-200 hover:text-emerald-300 border border-slate-700 hover:border-emerald-500/40 transition cursor-pointer"
                >
                    <i class="fa-solid fa-wand-magic-sparkles text-emerald-400 mr-1"></i>
                    {{ $preset['label'] }}
                </button>
                @endforeach
            </div>
        </div>

        <form action="{{ route('super-admin.admins.store') }}" method="POST" class="mt-5 space-y-5">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">অ্যাকাউন্টের ধরন *</label>
                    <select name="role" x-model="role" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                        <option value="super_admin_staff">Super Admin কর্মী (Staff / Officer)</option>
                        <option value="platform_admin">আলাদা Admin Account (Platform Admin)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">পূর্ণ নাম *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="যেমন: মো. তানভীর আহমেদ" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">পদবি / Role Title *</label>
                    <input type="text" name="admin_role_title" x-model="title" required placeholder="যেমন: Approval Officer / Operations Admin" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">ইমেইল (লগইন ইউজারনেম) *</label>
                    <input type="email" name="email" value="{{ old('email') }}" required placeholder="staff@eshikkha.com" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">মোবাইল নম্বর</label>
                    <input type="text" name="phone" value="{{ old('phone') }}" placeholder="017XXXXXXXX" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">বিভাগ (Department)</label>
                    <input type="text" name="department" x-model="department" placeholder="যেমন: Verification / Accounts / Support" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">পাসওয়ার্ড (কমপক্ষে ৬ অক্ষর) *</label>
                    <input type="text" name="password" required minlength="6" placeholder="শক্তিশালী পাসওয়ার্ড দিন" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">প্রাথমিক স্ট্যাটাস</label>
                    <select name="status" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                        <option value="active" selected>চালু (Active)</option>
                        <option value="suspended">বন্ধ (Disabled)</option>
                    </select>
                </div>
            </div>

            <!-- Granular Permission Selector -->
            <div class="bg-slate-900/70 border border-slate-800 rounded-2xl p-4">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <div>
                        <div class="text-sm font-bold text-white">কাজের অনুমতি নির্ধারণ করুন (Permissions) *</div>
                        <div class="text-xs text-slate-400">শুধুমাত্র টিক দেওয়া কাজগুলোই এই অ্যাকাউন্ট করতে পারবে; বাকি সব অংশে 403 ব্লক থাকবে।</div>
                    </div>
                    <div class="flex items-center gap-2 text-xs">
                        <button type="button" @click="selectAll()" class="px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-300 hover:bg-emerald-500/25 border border-emerald-500/30 cursor-pointer">সব নির্বাচন</button>
                        <button type="button" @click="clearAll()" class="px-2.5 py-1 rounded-lg bg-slate-800 text-slate-300 hover:bg-slate-700 border border-slate-700 cursor-pointer">রিসেট</button>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                    @foreach($permissionCatalog as $permKey => $perm)
                    <label
                        class="flex items-start gap-3 p-3 rounded-xl border transition cursor-pointer"
                        :class="selectedPermissions.includes('{{ $permKey }}') ? 'bg-emerald-500/10 border-emerald-500/40' : 'bg-slate-950/60 border-slate-800 hover:border-slate-700'"
                    >
                        <input
                            type="checkbox"
                            name="permissions[]"
                            value="{{ $permKey }}"
                            :checked="selectedPermissions.includes('{{ $permKey }}')"
                            @change="togglePermission('{{ $permKey }}')"
                            class="mt-1 rounded border-slate-600 text-emerald-500 focus:ring-emerald-500 bg-slate-900"
                        >
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-white flex items-center gap-1.5">
                                <i class="fa-solid {{ $perm['icon'] }} text-emerald-400"></i>
                                <span>{{ $perm['label'] }}</span>
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5 leading-snug">{{ $perm['description'] }}</div>
                        </div>
                    </label>
                    @endforeach
                </div>
            </div>

            <div class="flex items-center justify-end gap-3">
                <button type="button" @click="showCreateForm = false" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium cursor-pointer">
                    বাতিল
                </button>
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold shadow-lg shadow-emerald-600/20 cursor-pointer">
                    <i class="fa-solid fa-check mr-1.5"></i> অ্যাকাউন্ট তৈরি করুন
                </button>
            </div>
        </form>
    </div>

    <!-- Filter & Search Bar -->
    <form method="GET" action="{{ route('super-admin.admins') }}" class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4 flex flex-col md:flex-row items-stretch md:items-center gap-3">
        <div class="flex flex-wrap gap-1.5">
            @php
                $roleTabs = [
                    'all' => 'সকল অ্যাকাউন্ট',
                    'super_admin' => 'Root Super Admin',
                    'platform_admin' => 'Admin Account',
                    'super_admin_staff' => 'Super Admin কর্মী',
                ];
            @endphp
            @foreach($roleTabs as $tabKey => $tabLabel)
            <a
                href="{{ route('super-admin.admins', ['role' => $tabKey, 'status' => $statusFilter, 'search' => $search]) }}"
                class="px-3 py-2 rounded-xl text-xs font-semibold transition {{ $roleFilter === $tabKey ? 'bg-emerald-600 text-white' : 'bg-slate-900 text-slate-400 hover:text-white border border-slate-800' }}"
            >
                {{ $tabLabel }}
            </a>
            @endforeach
        </div>

        <select name="status" onchange="this.form.submit()" class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-200 focus:border-emerald-500 focus:outline-none">
            <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>সব স্ট্যাটাস</option>
            <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>শুধু চালু (Active)</option>
            <option value="suspended" {{ $statusFilter === 'suspended' ? 'selected' : '' }}>শুধু বন্ধ (Disabled)</option>
        </select>

        <input type="hidden" name="role" value="{{ $roleFilter }}">

        <div class="relative flex-1">
            <i class="fa-solid fa-magnifying-glass text-slate-500 text-xs absolute left-3.5 top-1/2 -translate-y-1/2"></i>
            <input
                type="text"
                name="search"
                value="{{ $search }}"
                placeholder="নাম, ইমেইল, কোড (ADM/EMP) বা পদবি দিয়ে খুঁজুন..."
                class="w-full bg-slate-900 border border-slate-800 rounded-xl pl-9 pr-4 py-2 text-xs text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none"
            >
        </div>

        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold cursor-pointer">
            ফিল্টার করুন
        </button>
    </form>

    <!-- Admin & Employee Directory -->
    <div class="space-y-4">
        @forelse($accounts as $account)
        @php
            $granted = $account->grantedAdminPermissions();
            $isRoot = $account->isSuperAdmin();
            $isSelf = auth()->id() === $account->id;
        @endphp
        <div x-data="{ editing: false, resetPwd: false }" class="bg-slate-950 border {{ $account->isActiveAccount() ? 'border-slate-800' : 'border-rose-500/40 bg-rose-950/10' }} rounded-2xl p-5">
            <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                <!-- Left Profile & Meta -->
                <div class="flex items-start gap-4 min-w-0">
                    <div class="w-12 h-12 rounded-2xl flex items-center justify-center font-bold text-sm shrink-0 {{ $isRoot ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : ($account->role === 'platform_admin' ? 'bg-sky-500/20 text-sky-300 border border-sky-500/40' : 'bg-amber-500/20 text-amber-300 border border-amber-500/40') }}">
                        {{ strtoupper(substr($account->name, 0, 2)) }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-bold text-white">{{ $account->name }}</h3>

                            @if($account->employee_code)
                            <span class="text-[11px] font-mono px-2 py-0.5 rounded bg-slate-800 text-slate-300">{{ $account->employee_code }}</span>
                            @endif

                            <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full {{ $isRoot ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : ($account->role === 'platform_admin' ? 'bg-sky-500/20 text-sky-300 border border-sky-500/30' : 'bg-amber-500/20 text-amber-300 border border-amber-500/30') }}">
                                {{ $account->adminRoleBadgeLabel() }}
                            </span>

                            @if($account->isActiveAccount())
                            <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                                <i class="fa-solid fa-circle text-[7px] mr-1"></i> চালু (Active)
                            </span>
                            @else
                            <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-rose-500/15 text-rose-400 border border-rose-500/30">
                                <i class="fa-solid fa-ban text-[9px] mr-1"></i> বন্ধ (Disabled)
                            </span>
                            @endif

                            @if($isSelf)
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-slate-800 text-emerald-400">আপনি (Current)</span>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-400 mt-1.5">
                            <span><i class="fa-solid fa-envelope text-slate-500 mr-1"></i>{{ $account->email }}</span>
                            @if($account->phone)
                            <span><i class="fa-solid fa-phone text-slate-500 mr-1"></i>{{ $account->phone }}</span>
                            @endif
                            @if($account->admin_role_title)
                            <span><i class="fa-solid fa-id-badge text-slate-500 mr-1"></i>{{ $account->admin_role_title }}</span>
                            @endif
                            @if($account->department)
                            <span><i class="fa-solid fa-sitemap text-slate-500 mr-1"></i>{{ $account->department }}</span>
                            @endif
                            @if($account->last_login_at)
                            <span><i class="fa-solid fa-clock text-slate-500 mr-1"></i>সর্বশেষ লগইন: {{ $account->last_login_at->diffForHumans() }}</span>
                            @endif
                        </div>

                        <!-- Permission Badges -->
                        <div class="flex flex-wrap gap-1.5 mt-3">
                            @if($isRoot)
                            <span class="text-[11px] font-semibold px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                                <i class="fa-solid fa-crown mr-1"></i> সকল মডিউলে পূর্ণ নিয়ন্ত্রণ (Unrestricted Root Access)
                            </span>
                            @else
                                @foreach($permissionCatalog as $permKey => $permMeta)
                                    @if(in_array($permKey, $granted, true))
                                    <span class="text-[11px] px-2.5 py-1 rounded-lg bg-emerald-500/10 text-emerald-300 border border-emerald-500/25">
                                        <i class="fa-solid fa-check text-[10px] mr-1"></i>{{ $permMeta['label'] }}
                                    </span>
                                    @endif
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Right Actions -->
                @if(! $isRoot)
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="editing = !editing; resetPwd = false"
                        class="px-3.5 py-2 rounded-xl text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-white border border-slate-700 transition cursor-pointer"
                    >
                        <i class="fa-solid fa-sliders mr-1 text-emerald-400"></i> Role ও Permission এডিট
                    </button>

                    <button
                        type="button"
                        @click="resetPwd = !resetPwd; editing = false"
                        class="px-3.5 py-2 rounded-xl text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 transition cursor-pointer"
                    >
                        <i class="fa-solid fa-key mr-1 text-amber-400"></i> পাসওয়ার্ড
                    </button>

                    @if(! $isSelf)
                    <form action="{{ route('super-admin.admins.toggle-status', $account->id) }}" method="POST">
                        @csrf
                        <input type="hidden" name="status" value="{{ $account->isActiveAccount() ? 'suspended' : 'active' }}">
                        <button
                            type="submit"
                            class="px-3.5 py-2 rounded-xl text-xs font-semibold transition cursor-pointer {{ $account->isActiveAccount() ? 'bg-rose-600/20 hover:bg-rose-600 text-rose-300 hover:text-white border border-rose-500/40' : 'bg-emerald-600 hover:bg-emerald-500 text-white shadow-lg shadow-emerald-600/20' }}"
                        >
                            @if($account->isActiveAccount())
                                <i class="fa-solid fa-power-off mr-1"></i> অ্যাকাউন্ট বন্ধ করুন
                            @else
                                <i class="fa-solid fa-play mr-1"></i> অ্যাকাউন্ট চালু করুন
                            @endif
                        </button>
                    </form>
                    @endif
                </div>
                @endif
            </div>

            <!-- Inline Role & Permission Editor -->
            @if(! $isRoot)
            <div x-show="editing" x-transition class="mt-5 pt-5 border-t border-slate-800">
                <form action="{{ route('super-admin.admins.update', $account->id) }}" method="POST" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-400 mb-1">নাম *</label>
                            <input type="text" name="name" value="{{ $account->name }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-400 mb-1">অ্যাকাউন্টের ধরন *</label>
                            <select name="role" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:outline-none">
                                <option value="super_admin_staff" {{ $account->role === 'super_admin_staff' ? 'selected' : '' }}>Super Admin কর্মী</option>
                                <option value="platform_admin" {{ $account->role === 'platform_admin' ? 'selected' : '' }}>আলাদা Admin Account</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-400 mb-1">পদবি / Role Title *</label>
                            <input type="text" name="admin_role_title" value="{{ $account->admin_role_title }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-400 mb-1">বিভাগ</label>
                            <input type="text" name="department" value="{{ $account->department }}" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-400 mb-1">মোবাইল</label>
                            <input type="text" name="phone" value="{{ $account->phone }}" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white focus:border-emerald-500 focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <div class="text-xs font-semibold text-slate-300 mb-2">অনুমোদিত কাজসমূহ (Permissions):</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                            @foreach($permissionCatalog as $permKey => $permMeta)
                            <label class="flex items-start gap-2.5 p-2.5 rounded-xl bg-slate-900/70 border border-slate-800 hover:border-emerald-500/40 cursor-pointer">
                                <input
                                    type="checkbox"
                                    name="permissions[]"
                                    value="{{ $permKey }}"
                                    {{ in_array($permKey, $granted, true) ? 'checked' : '' }}
                                    class="mt-0.5 rounded border-slate-600 text-emerald-500 focus:ring-emerald-500 bg-slate-950"
                                >
                                <div>
                                    <div class="text-xs font-semibold text-white">{{ $permMeta['label'] }}</div>
                                    <div class="text-[11px] text-slate-400 leading-tight">{{ $permMeta['description'] }}</div>
                                </div>
                            </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" @click="editing = false" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300 text-xs font-semibold cursor-pointer">বাতিল</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold cursor-pointer">
                            <i class="fa-solid fa-floppy-disk mr-1"></i> পরিবর্তন সংরক্ষণ করুন
                        </button>
                    </div>
                </form>
            </div>

            <!-- Inline Password Reset -->
            <div x-show="resetPwd" x-transition class="mt-4 pt-4 border-t border-slate-800">
                <form action="{{ route('super-admin.admins.reset-password', $account->id) }}" method="POST" class="flex flex-col sm:flex-row items-stretch sm:items-end gap-3">
                    @csrf
                    <div class="flex-1 max-w-sm">
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">নতুন পাসওয়ার্ড (কমপক্ষে ৬ অক্ষর)</label>
                        <input type="text" name="new_password" required minlength="6" placeholder="নতুন পাসওয়ার্ড লিখুন" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2 text-xs text-white focus:border-amber-500 focus:outline-none">
                    </div>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-semibold cursor-pointer">
                        <i class="fa-solid fa-key mr-1"></i> পাসওয়ার্ড পরিবর্তন করুন
                    </button>
                </form>
            </div>
            @endif
        </div>
        @empty
        <div class="bg-slate-950 border border-slate-800 rounded-2xl p-10 text-center text-slate-400">
            <i class="fa-solid fa-users-slash text-3xl text-slate-600 mb-2"></i>
            <div class="text-sm font-semibold text-slate-300">কোনো অ্যাডমিন বা কর্মী পাওয়া যায়নি</div>
        </div>
        @endforelse
    </div>

    <!-- Permission Access Matrix Table -->
    <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-table-cells text-emerald-400"></i>
                    <span>কে কোন কাজ করতে পারবে — Permission Matrix</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">প্রতিটি অ্যাডমিন ও কর্মীর অনুমোদিত মডিউল এক নজরে দেখুন</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-900/90 text-slate-400 border-b border-slate-800">
                    <tr>
                        <th class="px-4 py-3 font-semibold">অ্যাডমিন / কর্মী</th>
                        <th class="px-3 py-3 font-semibold text-center">স্ট্যাটাস</th>
                        @foreach($permissionCatalog as $permKey => $permMeta)
                        <th class="px-3 py-3 font-semibold text-center whitespace-nowrap">{{ $permMeta['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @foreach($accounts as $account)
                    @php
                        $granted = $account->grantedAdminPermissions();
                    @endphp
                    <tr class="hover:bg-slate-900/40">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-white">{{ $account->name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $account->adminRoleBadgeLabel() }} @if($account->admin_role_title) • {{ $account->admin_role_title }} @endif</div>
                        </td>
                        <td class="px-3 py-3 text-center">
                            @if($account->isActiveAccount())
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-500/15 text-emerald-400">চালু</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-500/15 text-rose-400">বন্ধ</span>
                            @endif
                        </td>
                        @foreach($permissionCatalog as $permKey => $permMeta)
                        <td class="px-3 py-3 text-center">
                            @if($account->isActiveAccount() && in_array($permKey, $granted, true))
                                <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-emerald-500/15 text-emerald-400" title="অনুমোদিত">
                                    <i class="fa-solid fa-check text-[10px]"></i>
                                </span>
                            @else
                                <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-slate-800/80 text-slate-600" title="অনুমতি নেই">
                                    <i class="fa-solid fa-xmark text-[10px]"></i>
                                </span>
                            @endif
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
