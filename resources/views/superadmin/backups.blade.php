@extends('layouts.superadmin')

@section('title', 'Backup & Restore System')
@section('page-title', 'ব্যাকআপ ও রিস্টোর সিস্টেম')

@section('content')
@php
    $totalSizeFormatted = $totalSizeBytes >= 1048576
        ? number_format($totalSizeBytes / 1048576, 2) . ' MB'
        : ($totalSizeBytes >= 1024 ? number_format($totalSizeBytes / 1024, 1) . ' KB' : $totalSizeBytes . ' B');
@endphp

<div
    class="space-y-6"
    x-data="{
        restoreModalOpen: false,
        restoreBackupId: null,
        restoreFilename: '',
        restoreCreatedAt: '',
        confirmRestore: false,
        openRestoreModal(id, filename, createdAt) {
            this.restoreBackupId = id;
            this.restoreFilename = filename;
            this.restoreCreatedAt = createdAt;
            this.confirmRestore = false;
            this.restoreModalOpen = true;
        },
        restoreActionUrl() {
            return '{{ url('/super-admin/backups') }}/' + this.restoreBackupId + '/restore';
        }
    }"
>
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-purple-950/50 border border-slate-800 rounded-2xl p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 text-xs font-semibold px-3 py-1 rounded-full bg-purple-500/15 text-purple-300 border border-purple-500/30 mb-2">
                <i class="fa-solid fa-database"></i>
                <span>Automated Database Backup, Safe Restore &amp; History</span>
            </div>
            <h1 class="text-2xl font-bold text-white">Backup &amp; Restore System</h1>
            <p class="text-sm text-slate-400 mt-1">
                তাৎক্ষণিক Database Backup তৈরি, নির্ধারিত সময়ে স্বয়ংক্রিয় ব্যাকআপ সিডিউল, প্রাক-নিরাপত্তা স্ন্যাপশটসহ নিরাপদ Restore এবং সম্পূর্ণ ব্যাকআপ ইতিহাস সংরক্ষণ।
            </p>
        </div>

        <form action="{{ route('super-admin.backups.store') }}" method="POST" class="shrink-0">
            @csrf
            <input type="hidden" name="notes" value="দ্রুত ম্যানুয়াল ব্যাকআপ">
            <button type="submit" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-lg shadow-emerald-600/20 transition cursor-pointer">
                <i class="fa-solid fa-cloud-arrow-up"></i>
                <span>এখনই Database Backup নিন</span>
            </button>
        </form>
    </div>

    <!-- Validation Errors -->
    @if($errors->any())
    <div class="bg-rose-950/60 border border-rose-500/40 rounded-2xl p-4 text-rose-200 text-xs">
        <i class="fa-solid fa-triangle-exclamation text-rose-400 mr-1.5"></i>{{ $errors->first() }}
    </div>
    @endif

    <!-- KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-slate-950/80 border border-emerald-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>মোট সফল Backup</span>
                <i class="fa-solid fa-hard-drive text-emerald-400"></i>
            </div>
            <div class="text-2xl font-bold text-white mt-1.5 font-mono">{{ number_format($totalBackups) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">সংরক্ষিত স্ন্যাপশট</div>
        </div>

        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>মোট স্টোরেজ</span>
                <i class="fa-solid fa-server text-cyan-400"></i>
            </div>
            <div class="text-2xl font-bold text-cyan-300 mt-1.5 font-mono">{{ $totalSizeFormatted }}</div>
            <div class="text-[11px] text-slate-400 mt-1">ডিস্ক ব্যবহার</div>
        </div>

        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>সর্বশেষ Backup</span>
                <i class="fa-solid fa-clock text-sky-400"></i>
            </div>
            <div class="text-sm font-bold text-sky-300 mt-2 font-mono">
                {{ $latestBackup?->created_at?->format('d M Y, h:i A') ?? 'এখনো নেই' }}
            </div>
            <div class="text-[11px] text-slate-400 mt-1">{{ $latestBackup?->created_at?->diffForHumans() ?? 'প্রথম ব্যাকআপ নিন' }}</div>
        </div>

        <div class="bg-slate-950/80 border {{ $setting->auto_backup_enabled ? 'border-emerald-500/30' : 'border-amber-500/30' }} rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>স্বয়ংক্রিয় সিডিউল</span>
                <i class="fa-solid fa-calendar-check {{ $setting->auto_backup_enabled ? 'text-emerald-400' : 'text-amber-400' }}"></i>
            </div>
            <div class="text-lg font-bold mt-1.5 {{ $setting->auto_backup_enabled ? 'text-emerald-400' : 'text-amber-300' }}">
                {{ $setting->auto_backup_enabled ? 'চালু (Active)' : 'বন্ধ (Paused)' }}
            </div>
            <div class="text-[11px] text-slate-400 mt-1 font-mono">{{ $setting->frequencyLabel() }} • {{ $setting->scheduled_time }}</div>
        </div>

        <div class="bg-slate-950/80 border border-purple-500/30 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>মোট Restore সংখ্যা</span>
                <i class="fa-solid fa-rotate-left text-purple-400"></i>
            </div>
            <div class="text-2xl font-bold text-purple-300 mt-1.5 font-mono">{{ number_format($totalRestores) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">নিরাপদ রিস্টোর সম্পন্ন</div>
        </div>
    </div>

    <!-- Manual Backup & Automatic Schedule Configuration -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Manual Backup Form -->
        <div class="lg:col-span-5 bg-slate-950 border border-slate-800 rounded-2xl p-6 shadow-lg space-y-4">
            <div>
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-cloud-arrow-up text-emerald-400"></i>
                    <span>ম্যানুয়াল Database Backup তৈরি করুন</span>
                </h2>
                <p class="text-xs text-slate-400 mt-1">গুরুত্বপূর্ণ পরিবর্তনের আগে বা যেকোনো সময় নোটসহ পূর্ণাঙ্গ ডেটাবেজ ব্যাকআপ সংরক্ষণ করুন।</p>
            </div>

            <form action="{{ route('super-admin.backups.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">ব্যাকআপ নোট / বিবরণ (ঐচ্ছিক)</label>
                    <textarea
                        name="notes"
                        rows="3"
                        placeholder="যেমন: বার্ষিক পরীক্ষার ফলাফল প্রকাশের আগের ব্যাকআপ..."
                        class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none"
                    >{{ old('notes') }}</textarea>
                </div>

                <button type="submit" class="w-full py-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold shadow-lg shadow-emerald-600/20 transition cursor-pointer">
                    <i class="fa-solid fa-database mr-1.5"></i> সম্পূর্ণ Database Backup সংরক্ষণ করুন
                </button>
            </form>

            <div class="bg-slate-900/80 border border-slate-800 rounded-xl p-3.5 text-[11px] text-slate-400 space-y-1">
                <div class="font-semibold text-slate-200"><i class="fa-solid fa-shield-halved text-emerald-400 mr-1"></i>নিরাপত্তা নিশ্চয়তা:</div>
                <p>• রিস্টোর করার আগে সিস্টেম স্বয়ংক্রিয়ভাবে একটি <strong>Pre-Restore Safety Backup</strong> তৈরি করে নেয়।</p>
                <p>• স্বয়ংক্রিয় ব্যাকআপ চালাতে সার্ভার ক্রন জবে <code class="text-emerald-300">php artisan schedule:run</code> চালু রাখুন।</p>
            </div>
        </div>

        <!-- Automatic Scheduled Backup Config -->
        <div class="lg:col-span-7 bg-slate-950 border border-slate-800 rounded-2xl p-6 shadow-lg space-y-4" x-data="{ freq: @js(old('frequency', $setting->frequency)) }">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-clock-rotate-left text-sky-400"></i>
                        <span>নির্ধারিত সময়ে স্বয়ংক্রিয় Backup সিডিউল</span>
                    </h2>
                    <p class="text-xs text-slate-400 mt-1">প্রতি ঘণ্টা, প্রতিদিন বা প্রতি সপ্তাহের নির্ধারিত সময়ে স্বয়ংক্রিয় ব্যাকআপ ও পুরোনো ফাইল পরিষ্কার নিয়ন্ত্রণ করুন।</p>
                </div>
                @if($setting->last_scheduled_run_at)
                    <span class="text-[11px] font-mono text-slate-400">সর্বশেষ রান: {{ $setting->last_scheduled_run_at->format('d M Y, h:i A') }}</span>
                @endif
            </div>

            <form action="{{ route('super-admin.backups.schedule') }}" method="POST" class="space-y-4 text-xs">
                @csrf

                <label class="flex items-center justify-between p-3.5 rounded-xl bg-slate-900 border border-slate-800 cursor-pointer">
                    <div>
                        <div class="font-bold text-white">স্বয়ংক্রিয় ব্যাকআপ চালু রাখুন</div>
                        <div class="text-[11px] text-slate-400">নির্ধারিত সময় অনুযায়ী <code class="text-sky-300">app:database-backup</code> স্বয়ংক্রিয়ভাবে চলবে।</div>
                    </div>
                    <input type="checkbox" name="auto_backup_enabled" value="1" {{ $setting->auto_backup_enabled ? 'checked' : '' }} class="w-5 h-5 rounded bg-slate-950 border-slate-700 text-emerald-500">
                </label>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-slate-300 font-semibold mb-1.5">ফ্রিকোয়েন্সি *</label>
                        <select name="frequency" x-model="freq" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                            <option value="hourly">প্রতি ঘণ্টা (Hourly)</option>
                            <option value="daily">প্রতিদিন (Daily)</option>
                            <option value="weekly">প্রতি সপ্তাহে (Weekly)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-300 font-semibold mb-1.5">নির্ধারিত সময় (HH:MM) *</label>
                        <input type="time" name="scheduled_time" value="{{ old('scheduled_time', $setting->scheduled_time) }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-slate-300 font-semibold mb-1.5">সপ্তাহের দিন (Weekly)</label>
                        <select name="scheduled_day" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                            @foreach(\App\Models\BackupSetting::DAYS_OF_WEEK as $dayKey => $dayLabel)
                                <option value="{{ $dayKey }}" {{ old('scheduled_day', $setting->scheduled_day) === $dayKey ? 'selected' : '' }}>{{ $dayLabel }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-300 font-semibold mb-1.5">সংরক্ষণ সীমা (Retention) *</label>
                        <input type="number" name="retention_count" min="1" max="100" value="{{ old('retention_count', $setting->retention_count) }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                    </div>
                </div>

                <div class="flex items-center justify-end">
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 text-white font-bold transition cursor-pointer">
                        <i class="fa-solid fa-floppy-disk mr-1.5"></i> সিডিউল সেটিংস সংরক্ষণ করুন
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Backup & Restore History Table -->
    <div class="bg-slate-950 border border-slate-800 rounded-2xl overflow-hidden shadow-lg">
        <div class="px-5 py-4 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-list-check text-emerald-400"></i>
                    <span>Backup ও Restore ইতিহাস</span>
                </h2>
                <p class="text-[11px] text-slate-400 mt-0.5">প্রতিটি ব্যাকআপের তারিখ, সময়, ফাইল সাইজ, টেবিল/রেকর্ড সংখ্যা ও রিস্টোর তথ্য।</p>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                @foreach(['all' => 'সব', 'manual' => 'ম্যানুয়াল', 'scheduled' => 'স্বয়ংক্রিয়', 'pre_restore' => 'নিরাপত্তা'] as $tKey => $tLabel)
                    <a
                        href="{{ route('super-admin.backups', ['trigger' => $tKey]) }}"
                        class="px-3 py-1.5 rounded-lg border font-semibold transition {{ $triggerFilter === $tKey ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-900 text-slate-300 border-slate-800 hover:text-white' }}"
                    >
                        {{ $tLabel }}
                    </a>
                @endforeach
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-900 text-slate-400 uppercase text-[11px] border-b border-slate-800">
                        <th class="px-4 py-3">ব্যাকআপ ফাইল ও নোট</th>
                        <th class="px-4 py-3">ধরন ও স্ট্যাটাস</th>
                        <th class="px-4 py-3">ডেটা ও সাইজ</th>
                        <th class="px-4 py-3">তৈরি ও রিস্টোর ইতিহাস</th>
                        <th class="px-4 py-3 text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/80">
                    @forelse($backups as $backup)
                    <tr class="hover:bg-slate-900/50">
                        <td class="px-4 py-3.5 align-top">
                            <div class="font-mono font-bold text-emerald-400">{{ $backup->filename }}</div>
                            @if($backup->notes)
                                <div class="text-[11px] text-slate-300 mt-0.5">{{ $backup->notes }}</div>
                            @endif
                            @if($backup->error_message)
                                <div class="text-[11px] text-rose-400 mt-0.5">{{ $backup->error_message }}</div>
                            @endif
                        </td>

                        <td class="px-4 py-3.5 align-top space-y-1">
                            <div>
                                <span class="inline-flex px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $backup->triggerBadgeClass() }}">
                                    {{ $backup->triggerLabel() }}
                                </span>
                            </div>
                            <div>
                                <span class="inline-flex px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $backup->statusBadgeClass() }}">
                                    {{ $backup->statusLabel() }}
                                </span>
                            </div>
                        </td>

                        <td class="px-4 py-3.5 align-top font-mono text-[11px]">
                            <div class="text-white font-bold">{{ $backup->humanSize() }}</div>
                            <div class="text-slate-400">{{ $backup->tables_count }} টেবিল • {{ number_format($backup->rows_count) }} রেকর্ড</div>
                            <div class="text-[10px] text-slate-500 uppercase">{{ $backup->driver }} ({{ $backup->format }})</div>
                        </td>

                        <td class="px-4 py-3.5 align-top text-[11px]">
                            <div class="text-slate-200 font-semibold">{{ $backup->created_by_name }}</div>
                            <div class="font-mono text-slate-400">{{ $backup->created_at?->format('d M Y, h:i:s A') }}</div>
                            @if($backup->restored_at)
                                <div class="text-purple-300 mt-1 font-mono text-[10px]">
                                    <i class="fa-solid fa-rotate-left mr-0.5"></i>রিস্টোর: {{ $backup->restored_at->format('d M Y, h:i A') }} ({{ $backup->restored_count }} বার)
                                </div>
                            @endif
                        </td>

                        <td class="px-4 py-3.5 align-top text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                @if($backup->status === 'completed' && $backup->fileExists())
                                    <a
                                        href="{{ route('super-admin.backups.download', $backup->id) }}"
                                        class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 font-semibold transition"
                                        title="ডাউনলোড করুন"
                                    >
                                        <i class="fa-solid fa-download"></i>
                                    </a>

                                    <button
                                        type="button"
                                        @click="openRestoreModal({{ $backup->id }}, @js($backup->filename), @js($backup->created_at?->format('d M Y, h:i:s A')))"
                                        class="px-3 py-1.5 rounded-lg bg-purple-600/20 hover:bg-purple-600 text-purple-300 hover:text-white border border-purple-500/30 font-semibold transition cursor-pointer"
                                    >
                                        <i class="fa-solid fa-rotate-left mr-1"></i>Restore
                                    </button>
                                @endif

                                <form action="{{ route('super-admin.backups.destroy', $backup->id) }}" method="POST" class="inline" onsubmit="return confirm('আপনি কি নিশ্চিতভাবে এই ব্যাকআপ ফাইলটি মুছে ফেলতে চান?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-600/20 hover:bg-rose-600 text-rose-300 hover:text-white border border-rose-500/30 font-semibold transition cursor-pointer" title="মুছে ফেলুন">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-10 text-center text-slate-500">
                            <i class="fa-solid fa-database text-3xl text-slate-700 mb-2 block"></i>
                            এখনো কোনো Database Backup তৈরি করা হয়নি।
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($backups->hasPages())
        <div class="px-5 py-3.5 border-t border-slate-800">
            {{ $backups->links() }}
        </div>
        @endif
    </div>

    <!-- Safe Restore Confirmation Modal -->
    <div
        x-show="restoreModalOpen"
        style="display: none;"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 backdrop-blur-sm p-4"
        @keydown.escape.window="restoreModalOpen = false"
    >
        <div @click.away="restoreModalOpen = false" class="w-full max-w-md bg-slate-900 border border-rose-500/40 rounded-2xl p-6 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <div class="text-[11px] font-bold text-rose-400 uppercase tracking-wider">Database Restore Confirmation</div>
                    <h3 class="text-base font-bold text-white mt-0.5">ডেটাবেজ রিস্টোর নিশ্চিত করুন</h3>
                </div>
                <button type="button" @click="restoreModalOpen = false" class="text-slate-400 hover:text-white cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="bg-slate-950 border border-slate-800 rounded-xl p-3.5 text-xs space-y-1">
                <div class="text-slate-400">নির্বাচিত ব্যাকআপ ফাইল:</div>
                <div class="font-mono font-bold text-emerald-400 break-all" x-text="restoreFilename"></div>
                <div class="text-[11px] text-slate-400 font-mono" x-text="'তারিখ: ' + restoreCreatedAt"></div>
            </div>

            <div class="bg-amber-950/40 border border-amber-500/30 rounded-xl p-3 text-[11px] text-amber-200 leading-relaxed">
                <i class="fa-solid fa-shield-halved text-amber-400 mr-1"></i>
                রিস্টোর শুরু হওয়ার আগে বর্তমান ডেটাবেজের একটি স্বয়ংক্রিয় <strong>Pre-Restore Safety Backup</strong> সংরক্ষণ করা হবে।
            </div>

            <form :action="restoreActionUrl()" method="POST" class="space-y-4 text-xs">
                @csrf
                <label class="flex items-start gap-2 text-slate-300 cursor-pointer">
                    <input type="checkbox" name="confirm_restore" value="1" x-model="confirmRestore" required class="mt-0.5 rounded bg-slate-950 border-slate-700 text-rose-500">
                    <span>আমি নিশ্চিত যে এই ব্যাকআপ থেকে ডেটাবেজ রিস্টোর করতে চাই।</span>
                </label>

                <div class="flex items-center justify-end gap-2">
                    <button type="button" @click="restoreModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-semibold cursor-pointer">
                        বাতিল
                    </button>
                    <button type="submit" :disabled="!confirmRestore" class="px-5 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 disabled:opacity-40 text-white font-bold transition cursor-pointer">
                        <i class="fa-solid fa-rotate-left mr-1.5"></i> এখনই Restore করুন
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
