@extends('layouts.superadmin')

@section('title', 'ডেলিভারি ও রিড রিপোর্ট — ' . $notice->title)

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <a href="{{ route('super-admin.notices') }}" class="text-xs text-slate-400 hover:text-white inline-flex items-center gap-1.5 mb-2">
                <i class="fa-solid fa-arrow-left"></i> ন্যাশনাল কমিউনিকেশন সেন্টারে ফিরে যান
            </a>
            <h1 class="text-2xl font-extrabold text-white">{{ $notice->title }}</h1>
            <p class="text-xs text-slate-400 mt-1">{{ $notice->content }}</p>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 text-xs">
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">মোট প্রাপক</div>
            <div class="text-2xl font-extrabold font-mono text-white mt-1">{{ $totalRecipients }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-emerald-500/30">
            <div class="text-emerald-400">পৌঁছেছে (Delivered)</div>
            <div class="text-2xl font-extrabold font-mono text-emerald-400 mt-1">{{ $deliveredCount }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-sky-500/30">
            <div class="text-sky-400">পড়েছে (Read)</div>
            <div class="text-2xl font-extrabold font-mono text-sky-400 mt-1">{{ $readCount }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-amber-500/30">
            <div class="text-amber-400">অপঠিত (Unread)</div>
            <div class="text-2xl font-extrabold font-mono text-amber-400 mt-1">{{ $unreadCount }}</div>
        </div>
        <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800">
            <div class="text-slate-400">পড়ার হার</div>
            <div class="text-2xl font-extrabold font-mono text-indigo-400 mt-1">{{ $readRate }}%</div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-slate-950 p-4 rounded-2xl border border-slate-800 flex flex-wrap items-center justify-between gap-3 text-xs">
        <div class="flex flex-wrap items-center gap-2">
            @foreach(['all' => 'সব প্রাপক', 'read' => 'পড়েছে', 'unread' => 'অপঠিত'] as $key => $label)
                <a href="{{ route('super-admin.notices.report', ['notice' => $notice->id, 'status' => $key, 'role' => $roleFilter]) }}"
                   class="px-3 py-1.5 rounded-xl font-bold border transition {{ $statusFilter === $key ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-900 text-slate-300 border-slate-700 hover:border-slate-600' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @foreach(['all' => 'সকল রোল', 'institution_admin' => 'প্রতিষ্ঠান অ্যাডমিন', 'teacher' => 'শিক্ষক', 'student' => 'শিক্ষার্থী', 'guardian' => 'অভিভাবক'] as $rk => $rLabel)
                <a href="{{ route('super-admin.notices.report', ['notice' => $notice->id, 'status' => $statusFilter, 'role' => $rk]) }}"
                   class="px-2.5 py-1 rounded-lg font-semibold border transition {{ $roleFilter === $rk ? 'bg-indigo-600 text-white border-indigo-500' : 'bg-slate-900 text-slate-400 border-slate-800 hover:text-white' }}">
                    {{ $rLabel }}
                </a>
            @endforeach
        </div>
    </div>

    <!-- Recipient Delivery & Read Table -->
    <div class="bg-slate-950 rounded-2xl border border-slate-800 shadow-lg overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-300">
                <thead class="bg-slate-900 text-slate-400 uppercase tracking-wider text-[11px] border-b border-slate-800">
                    <tr>
                        <th class="px-5 py-3">প্রাপক ও রোল</th>
                        <th class="px-5 py-3">প্রতিষ্ঠান</th>
                        <th class="px-5 py-3">চ্যানেল স্ট্যাটাস (Push / SMS / Email)</th>
                        <th class="px-5 py-3">পৌঁছেছে (Delivered)</th>
                        <th class="px-5 py-3 text-right">পড়েছে কি না (Read Status)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse($deliveries as $item)
                    <tr class="hover:bg-slate-900/60 transition">
                        <td class="px-5 py-3.5">
                            <div class="font-bold text-white">{{ $item->recipient_name }}</div>
                            <div class="text-[11px] text-slate-400 font-mono">
                                {{ strtoupper($item->recipient_role) }} • {{ $item->recipient_email ?? $item->recipient_phone ?? 'N/A' }}
                            </div>
                        </td>
                        <td class="px-5 py-3.5">
                            <div class="text-slate-200">{{ $item->institution?->name ?? 'N/A' }}</div>
                            @if($item->institution?->code)
                                <div class="text-[10px] text-slate-500 font-mono">#{{ $item->institution->code }}</div>
                            @endif
                        </td>
                        <td class="px-5 py-3.5">
                            <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-mono">
                                <span class="px-2 py-0.5 rounded {{ $item->push_status === 'delivered' ? 'bg-teal-500/20 text-teal-300' : 'bg-slate-800 text-slate-500' }}">
                                    Push: {{ $item->push_status }}
                                </span>
                                <span class="px-2 py-0.5 rounded {{ $item->sms_status === 'delivered' ? 'bg-amber-500/20 text-amber-300' : 'bg-slate-800 text-slate-500' }}">
                                    SMS: {{ $item->sms_status }}
                                </span>
                                <span class="px-2 py-0.5 rounded {{ $item->email_status === 'delivered' ? 'bg-sky-500/20 text-sky-300' : 'bg-slate-800 text-slate-500' }}">
                                    Email: {{ $item->email_status }}
                                </span>
                            </div>
                        </td>
                        <td class="px-5 py-3.5 font-mono text-[11px]">
                            @if($item->delivered_at)
                                <span class="text-emerald-400"><i class="fa-solid fa-check-double mr-1"></i>{{ $item->delivered_at->format('d M, h:i A') }}</span>
                            @else
                                <span class="text-slate-500">পৌঁছায়নি</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            @if($item->read_at)
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-sky-500/15 text-sky-300 border border-sky-500/30 font-bold text-[11px]">
                                    <i class="fa-solid fa-eye"></i> পড়েছে ({{ $item->read_at->format('d M, h:i A') }})
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-500/10 text-amber-300 border border-amber-500/25 font-bold text-[11px]">
                                    <i class="fa-regular fa-clock"></i> অপঠিত
                                </span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-10 text-center text-slate-500">এই ফিল্টারে কোনো প্রাপক পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($deliveries->hasPages())
        <div class="p-4 border-t border-slate-800">{{ $deliveries->links() }}</div>
        @endif
    </div>
</div>
@endsection
