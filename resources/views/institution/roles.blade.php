@extends('layouts.institution')

@section('page_title', 'রোল ও পারমিশন ব্যবস্থাপনা (Role & Permission Management)')

@section('content')
@php
    $roleIcons = [
        'head_teacher' => ['icon' => 'fa-user-tie', 'color' => 'from-emerald-600 to-teal-600'],
        'assistant_head_teacher' => ['icon' => 'fa-user-graduate', 'color' => 'from-indigo-600 to-blue-600'],
        'office_admin' => ['icon' => 'fa-briefcase', 'color' => 'from-sky-600 to-cyan-600'],
        'accountant' => ['icon' => 'fa-calculator', 'color' => 'from-amber-600 to-orange-600'],
        'teacher' => ['icon' => 'fa-chalkboard-user', 'color' => 'from-violet-600 to-purple-600'],
        'other_staff' => ['icon' => 'fa-users-gear', 'color' => 'from-slate-600 to-slate-800'],
    ];
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    roleModal: false,
    editRoleModal: false,
    staffModal: false,

    editRoleAction: '',
    editRoleName: '',
    editRoleDesc: '',
    editRolePermissions: [],
    editRoleActive: true,

    openEditRoleModal(role) {
        this.editRoleAction = role.updateUrl;
        this.editRoleName = role.name;
        this.editRoleDesc = role.description || '';
        this.editRolePermissions = Array.isArray(role.permissions) ? [...role.permissions] : [];
        this.editRoleActive = Boolean(role.is_active);
        this.editRoleModal = true;
    },

    toggleEditPerm(key) {
        if (this.editRolePermissions.includes(key)) {
            this.editRolePermissions = this.editRolePermissions.filter(p => p !== key);
        } else {
            this.editRolePermissions.push(key);
        }
    }
}">

    @if(session('error'))
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm font-semibold flex items-center gap-2.5">
        <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm">
        <div class="font-bold mb-1"><i class="fa-solid fa-circle-exclamation mr-1"></i>দয়া করে নিচের তথ্যগুলো সঠিকভাবে পূরণ করুন:</div>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- ============================================================== -->
    <!-- TOP HEADER & QUICK ACTIONS                                     -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-slate-900 to-emerald-600 text-white flex items-center justify-center text-xl shadow-md shadow-emerald-500/20 shrink-0">
                <i class="fa-solid fa-user-shield"></i>
            </div>
            <div>
                <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">রোল ও পারমিশন ব্যবস্থাপনা (Role &amp; Permission)</h2>
                <p class="text-xs text-slate-500 mt-0.5">প্রধান শিক্ষক, সহকারী প্রধান শিক্ষক, অফিস অ্যাডমিন, হিসাবরক্ষক, শিক্ষক ও অন্যান্য কর্মচারীদের অ্যাক্সেস ও পারমিশন নিয়ন্ত্রণ</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="staffModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-user-plus text-xs"></i>
                <span>+ নতুন স্টাফ ইউজার</span>
            </button>

            <button type="button" @click="roleModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-shield-halved text-xs"></i>
                <span>+ কাস্টম রোল</span>
            </button>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- KPI SUMMARY CARDS                                              -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>মোট রোল</span>
                <i class="fa-solid fa-user-shield text-indigo-600"></i>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-1.5">{{ $stats['total_roles'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">ডিফল্ট: <strong>{{ $stats['system_roles'] }}</strong> &bull; কাস্টম: <strong>{{ $stats['custom_roles'] }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>স্টাফ অ্যাকাউন্ট</span>
                <i class="fa-solid fa-users text-emerald-600"></i>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-1.5">{{ $stats['total_staff_users'] }} <span class="text-xs font-semibold text-slate-400">জন</span></div>
            <div class="text-[11px] text-slate-500 mt-1">রোল অ্যাসাইনকৃত: <strong>{{ $stats['assigned_users'] }}</strong> জন</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>পারমিশন মডিউল</span>
                <i class="fa-solid fa-key text-amber-600"></i>
            </div>
            <div class="text-2xl font-black text-amber-600 mt-1.5">{{ $stats['total_permissions'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">একাডেমিক, হিসাব, অপারেশন ও রিপোর্ট</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>টেন্যান্ট সুরক্ষা</span>
                <i class="fa-solid fa-lock text-teal-600"></i>
            </div>
            <div class="text-lg font-black text-teal-700 mt-2">সক্রিয় (Isolated)</div>
            <div class="text-[11px] text-slate-500 mt-1">প্রতিষ্ঠানভিত্তিক স্বতন্ত্র RBAC</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- NAVIGATION TABS                                                -->
    <!-- ============================================================== -->
    <div class="bg-white rounded-2xl border border-slate-200 p-2 flex flex-wrap items-center gap-1.5">
        <button type="button" @click="activeTab = 'roles'"
                :class="activeTab === 'roles' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
            <i class="fa-solid fa-id-card-clip"></i>
            <span>রোল ও পারমিশন ({{ $roles->count() }})</span>
        </button>

        <button type="button" @click="activeTab = 'users'"
                :class="activeTab === 'users' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
            <i class="fa-solid fa-users-gear"></i>
            <span>স্টাফ ও ইউজার অ্যাসাইনমেন্ট ({{ $staffUsers->count() }})</span>
        </button>

        <button type="button" @click="activeTab = 'matrix'"
                :class="activeTab === 'matrix' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
            <i class="fa-solid fa-table-cells"></i>
            <span>পারমিশন ম্যাট্রিক্স</span>
        </button>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: INSTITUTION ROLES CARDS                                 -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'roles'" x-cloak class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($roles as $role)
        @php
            $meta = $roleIcons[$role->slug] ?? ['icon' => 'fa-shield-halved', 'color' => 'from-teal-600 to-emerald-600'];
            $granted = $role->permissions ?? [];
            $rolePayload = [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'permissions' => $granted,
                'is_active' => $role->is_active,
                'updateUrl' => route('institution.roles.update', $role),
            ];
        @endphp
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between gap-4">
            <div>
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-xl bg-gradient-to-tr {{ $meta['color'] }} text-white flex items-center justify-center text-lg shrink-0">
                            <i class="fa-solid {{ $meta['icon'] }}"></i>
                        </div>
                        <div>
                            <h4 class="text-base font-black text-slate-900">{{ $role->name }}</h4>
                            <span class="text-[11px] font-mono text-slate-500">{{ $role->slug }}</span>
                        </div>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $role->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500' }}">
                        {{ $role->is_active ? 'সক্রিয়' : 'বন্ধ' }}
                    </span>
                </div>

                @if($role->description)
                    <p class="text-xs text-slate-600 mt-3">{{ $role->description }}</p>
                @endif

                <div class="mt-3 flex flex-wrap gap-1.5">
                    @foreach(array_slice($granted, 0, 5) as $pKey)
                        <span class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-700 text-[10px] font-semibold">
                            {{ $permissionCatalog[$pKey]['label'] ?? $pKey }}
                        </span>
                    @endforeach
                    @if(count($granted) > 5)
                        <span class="px-2 py-0.5 rounded-lg bg-indigo-50 text-indigo-700 text-[10px] font-bold">
                            +{{ count($granted) - 5 }} আরও
                        </span>
                    @endif
                </div>
            </div>

            <div class="flex items-center justify-between pt-3 border-t border-slate-100 text-xs">
                <span class="text-slate-500">
                    ইউজার: <strong class="text-slate-900">{{ $role->users_count }}</strong> &bull;
                    পারমিশন: <strong class="text-indigo-700">{{ count($granted) }}/{{ count($permissionCatalog) }}</strong>
                </span>
                <div class="flex items-center gap-1.5">
                    <button type="button" @click="openEditRoleModal(@js($rolePayload))"
                            class="px-3 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold">
                        <i class="fa-solid fa-sliders mr-1"></i>পারমিশন
                    </button>
                    @if(!$role->is_system_role)
                    <form method="POST" action="{{ route('institution.roles.destroy', $role) }}" onsubmit="return confirm('এই কাস্টম রোলটি মুছে ফেলবেন?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-2 py-1.5 rounded-lg text-rose-600 hover:bg-rose-50"><i class="fa-solid fa-trash"></i></button>
                    </form>
                    @endif
                </div>
            </div>
        </div>
        @endforeach
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: STAFF USER ROLE ASSIGNMENT                              -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'users'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">প্রতিষ্ঠানের স্টাফ ও ইউজার রোল অ্যাসাইনমেন্ট</h3>
                <p class="text-xs text-slate-500">প্রতিটি স্টাফ অ্যাকাউন্টে প্রধান শিক্ষক, সহকারী প্রধান শিক্ষক, অফিস অ্যাডমিন, হিসাবরক্ষক, শিক্ষক বা অন্যান্য কর্মচারী রোল নির্ধারণ করুন</p>
            </div>
            <button type="button" @click="staffModal = true" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white">
                + নতুন স্টাফ ইউজার
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">নাম ও ইমেইল</th>
                        <th class="px-4 py-3 font-bold">বর্তমান রোল</th>
                        <th class="px-4 py-3 font-bold">অবস্থা</th>
                        <th class="px-4 py-3 font-bold text-right">রোল ও স্ট্যাটাস পরিবর্তন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($staffUsers as $su)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $su->name }}</div>
                            <div class="text-[11px] text-slate-500">{{ $su->email }} @if($su->phone) &bull; {{ $su->phone }} @endif</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                {{ $su->institutionRole?->name ?? ($su->admin_role_title ?? ($su->role === 'institution_admin' ? 'প্রতিষ্ঠান অ্যাডমিন' : 'শিক্ষক')) }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ ($su->status ?? 'active') === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                {{ ($su->status ?? 'active') === 'active' ? 'সক্রিয়' : 'নিষ্ক্রিয়' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('institution.roles.users.assign', $su) }}" class="inline-flex items-center gap-2">
                                @csrf
                                <select name="institution_role_id" required class="text-xs rounded-xl border border-slate-200 px-2.5 py-1.5">
                                    @foreach($roles as $r)
                                        <option value="{{ $r->id }}" @selected((int)$su->institution_role_id === (int)$r->id)>{{ $r->name }}</option>
                                    @endforeach
                                </select>
                                <select name="status" class="text-xs rounded-xl border border-slate-200 px-2 py-1.5">
                                    <option value="active" @selected(($su->status ?? 'active') === 'active')>সক্রিয়</option>
                                    <option value="inactive" @selected(($su->status ?? 'active') === 'inactive')>নিষ্ক্রিয়</option>
                                </select>
                                <button type="submit" class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">সংরক্ষণ</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-10 text-center text-slate-400">কোনো স্টাফ ইউজার পাওয়া যায়নি।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: PERMISSION COMPARISON MATRIX                            -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'matrix'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200">
            <h3 class="text-base font-bold text-slate-900">রোলভিত্তিক পারমিশন ম্যাট্রিক্স</h3>
            <p class="text-xs text-slate-500">কোন রোলে কোন মডিউলের অনুমতি রয়েছে তার সম্পূর্ণ তুলনামূলক তালিকা</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">মডিউল / পারমিশন</th>
                        @foreach($roles as $r)
                            <th class="px-3 py-3 font-bold text-center whitespace-nowrap">{{ $r->name }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($permissionCatalog as $pKey => $pMeta)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-2.5">
                            <div class="font-bold text-slate-800">{{ $pMeta['label'] }}</div>
                            <div class="text-[10px] text-slate-400">{{ $pMeta['group'] }}</div>
                        </td>
                        @foreach($roles as $r)
                        <td class="px-3 py-2.5 text-center">
                            @if($r->hasPermission($pKey))
                                <i class="fa-solid fa-circle-check text-emerald-600 text-sm"></i>
                            @else
                                <i class="fa-solid fa-circle-minus text-slate-300 text-sm"></i>
                            @endif
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODALS                                                         -->
    <!-- ============================================================== -->

    <!-- Modal 1: Edit Role Permissions -->
    <div x-show="editRoleModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="editRoleModal = false" class="bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <h3 class="text-lg font-black text-slate-900 mb-4">রোলের পারমিশন সম্পাদনা করুন</h3>
            <form method="POST" :action="editRoleAction" class="space-y-4 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">রোলের নাম *</label>
                        <input type="text" name="name" x-model="editRoleName" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">বিবরণ</label>
                        <input type="text" name="description" x-model="editRoleDesc" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="font-bold text-slate-700 block mb-2">মডিউল পারমিশন নির্বাচন করুন:</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($permissionCatalog as $pKey => $pMeta)
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                            <input type="checkbox" name="permissions[]" value="{{ $pKey }}"
                                   :checked="editRolePermissions.includes('{{ $pKey }}')"
                                   @change="toggleEditPerm('{{ $pKey }}')"
                                   class="rounded text-emerald-600">
                            <div>
                                <div class="font-bold text-slate-800">{{ $pMeta['label'] }}</div>
                                <div class="text-[10px] text-slate-400">{{ $pMeta['group'] }}</div>
                            </div>
                        </label>
                        @endforeach
                    </div>
                </div>

                <label class="inline-flex items-center gap-2 font-semibold text-slate-700">
                    <input type="checkbox" name="is_active" value="1" x-model="editRoleActive" class="rounded text-emerald-600">
                    <span>এই রোলটি সক্রিয় রাখুন</span>
                </label>

                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="editRoleModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">পারমিশন সংরক্ষণ</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Create Custom Role -->
    <div x-show="roleModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="roleModal = false" class="bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <h3 class="text-lg font-black text-slate-900 mb-4">নতুন কাস্টম রোল তৈরি করুন</h3>
            <form method="POST" action="{{ route('institution.roles.store') }}" class="space-y-4 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">রোলের নাম *</label>
                        <input type="text" name="name" required placeholder="যেমন: লাইব্রেরিয়ান / হোস্টেল সুপার" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">বিবরণ</label>
                        <input type="text" name="description" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    @foreach($permissionCatalog as $pKey => $pMeta)
                    <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="permissions[]" value="{{ $pKey }}" class="rounded text-emerald-600">
                        <span class="font-semibold text-slate-800">{{ $pMeta['label'] }}</span>
                    </label>
                    @endforeach
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="roleModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">রোল তৈরি করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Create New Staff User -->
    <div x-show="staffModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="staffModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-4">নতুন স্টাফ ইউজার তৈরি করুন</h3>
            <form method="POST" action="{{ route('institution.roles.users.store') }}" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পূর্ণ নাম *</label>
                        <input type="text" name="name" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">রোল নির্বাচন করুন *</label>
                        <select name="institution_role_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($roles as $r)
                                <option value="{{ $r->id }}">{{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ইমেইল *</label>
                        <input type="email" name="email" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মোবাইল নম্বর</label>
                        <input type="text" name="phone" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">পাসওয়ার্ড *</label>
                        <input type="password" name="password" required minlength="6" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">বিভাগ (ঐচ্ছিক)</label>
                        <input type="text" name="department" placeholder="হিসাব / অফিস" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="staffModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">ইউজার তৈরি করুন</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
