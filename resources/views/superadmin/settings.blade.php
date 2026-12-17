@extends('layouts.superadmin')

@section('title', 'System Settings & App Management')
@section('page-title', 'সিস্টেম সেটিংস ও অ্যাপ ম্যানেজমেন্ট')

@section('content')
<div class="space-y-6">
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-fuchsia-950/40 border border-slate-800 rounded-2xl p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 text-xs font-semibold px-3 py-1 rounded-full bg-fuchsia-500/15 text-fuchsia-300 border border-fuchsia-500/30 mb-2">
                <i class="fa-solid fa-sliders"></i>
                <span>Global Config, App Versions, Maintenance &amp; Server Telemetry</span>
            </div>
            <h1 class="text-2xl font-bold text-white">System Settings &amp; App Management</h1>
            <p class="text-sm text-slate-400 mt-1">
                eShikkha-এর Global Settings, Teacher/Student/Guardian অ্যাপের Version Management, Maintenance Mode, System Status এবং API ও Server Monitoring।
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 text-xs shrink-0">
            <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border font-bold {{ $systemStatus['overall_healthy'] ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30' : 'bg-amber-500/15 text-amber-300 border-amber-500/30' }}">
                <span class="w-2 h-2 rounded-full {{ $systemStatus['overall_healthy'] ? 'bg-emerald-400' : 'bg-amber-400 animate-pulse' }}"></span>
                <span>{{ $setting->maintenance_mode ? 'Maintenance Mode Active' : ($systemStatus['overall_healthy'] ? 'System Operational' : 'Attention Required') }}</span>
            </span>
        </div>
    </div>

    <!-- Validation Errors -->
    @if($errors->any())
    <div class="bg-rose-950/60 border border-rose-500/40 rounded-2xl p-4 text-rose-200 text-xs">
        <i class="fa-solid fa-triangle-exclamation text-rose-400 mr-1.5"></i>{{ $errors->first() }}
    </div>
    @endif

    <!-- Live System Status KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-slate-950/80 border {{ $systemStatus['db_healthy'] ? 'border-emerald-500/30' : 'border-rose-500/40' }} rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>Database Status</span>
                <i class="fa-solid fa-database {{ $systemStatus['db_healthy'] ? 'text-emerald-400' : 'text-rose-400' }}"></i>
            </div>
            <div class="text-lg font-bold mt-1.5 {{ $systemStatus['db_healthy'] ? 'text-emerald-400' : 'text-rose-400' }}">
                {{ $systemStatus['db_healthy'] ? 'Connected' : 'Error' }}
            </div>
            <div class="text-[11px] text-slate-400 mt-1 font-mono">{{ strtoupper($systemStatus['db_driver']) }} • {{ $systemStatus['db_latency_ms'] }}ms • {{ $systemStatus['db_tables_count'] }} tables</div>
        </div>

        <div class="bg-slate-950/80 border {{ $systemStatus['cache_healthy'] ? 'border-cyan-500/30' : 'border-rose-500/40' }} rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>Cache Engine</span>
                <i class="fa-solid fa-bolt {{ $systemStatus['cache_healthy'] ? 'text-cyan-400' : 'text-rose-400' }}"></i>
            </div>
            <div class="text-lg font-bold mt-1.5 {{ $systemStatus['cache_healthy'] ? 'text-cyan-300' : 'text-rose-400' }}">
                {{ $systemStatus['cache_healthy'] ? 'Healthy' : 'Degraded' }}
            </div>
            <div class="text-[11px] text-slate-400 mt-1 font-mono">Driver: {{ $systemStatus['cache_driver'] }}</div>
        </div>

        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>API Endpoints</span>
                <i class="fa-solid fa-plug text-sky-400"></i>
            </div>
            <div class="text-2xl font-bold text-sky-300 mt-1 font-mono">{{ $serverMetrics['total_api_routes'] }}</div>
            <div class="text-[11px] text-slate-400 mt-1 font-mono">Tokens: {{ $serverMetrics['active_sanctum_tokens'] }}</div>
        </div>

        <div class="bg-slate-950/80 border border-slate-800 rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>Server Memory</span>
                <i class="fa-solid fa-microchip text-indigo-400"></i>
            </div>
            <div class="text-2xl font-bold text-indigo-300 mt-1 font-mono">{{ $serverMetrics['memory_usage_mb'] }} MB</div>
            <div class="text-[11px] text-slate-400 mt-1 font-mono">Peak: {{ $serverMetrics['memory_peak_mb'] }} MB / {{ $serverMetrics['memory_limit'] }}</div>
        </div>

        <div class="bg-slate-950/80 border {{ $setting->maintenance_mode ? 'border-amber-500/50' : 'border-emerald-500/30' }} rounded-2xl p-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span>Maintenance Mode</span>
                <i class="fa-solid fa-screwdriver-wrench {{ $setting->maintenance_mode ? 'text-amber-400' : 'text-emerald-400' }}"></i>
            </div>
            <div class="text-lg font-bold mt-1.5 {{ $setting->maintenance_mode ? 'text-amber-300' : 'text-emerald-400' }}">
                {{ $setting->maintenance_mode ? 'চালু (ON)' : 'বন্ধ (OFF)' }}
            </div>
            <div class="text-[11px] text-slate-400 mt-1">PHP {{ $serverMetrics['php_version'] }} • Laravel {{ $serverMetrics['laravel_version'] }}</div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-800 pb-3 text-xs">
        @php
            $tabs = [
                'global' => ['label' => 'Global Settings', 'icon' => 'fa-globe'],
                'apps' => ['label' => 'App Version Management', 'icon' => 'fa-mobile-screen-button'],
                'maintenance' => ['label' => 'Maintenance Mode', 'icon' => 'fa-screwdriver-wrench'],
                'status' => ['label' => 'System Status & API/Server Monitor', 'icon' => 'fa-server'],
            ];
        @endphp
        @foreach($tabs as $tKey => $tMeta)
        <a
            href="{{ route('super-admin.settings', ['tab' => $tKey]) }}"
            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl font-semibold border transition {{ $tab === $tKey ? 'bg-emerald-600 text-white border-emerald-500 shadow-lg shadow-emerald-600/20' : 'bg-slate-950 text-slate-300 border-slate-800 hover:text-white' }}"
        >
            <i class="fa-solid {{ $tMeta['icon'] }}"></i>
            <span>{{ $tMeta['label'] }}</span>
        </a>
        @endforeach
    </div>

    <!-- TAB 1: Global Settings -->
    @if($tab === 'global')
    <div class="bg-slate-950 border border-slate-800 rounded-2xl p-6 shadow-lg">
        <h2 class="text-base font-bold text-white flex items-center gap-2 mb-4">
            <i class="fa-solid fa-globe text-emerald-400"></i>
            <span>eShikkha-এর Global Settings</span>
        </h2>

        <form action="{{ route('super-admin.settings.global') }}" method="POST" class="space-y-5 text-xs">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">প্ল্যাটফর্মের নাম (English) *</label>
                    <input type="text" name="platform_name" value="{{ old('platform_name', $setting->platform_name) }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">প্ল্যাটফর্মের নাম (বাংলা) *</label>
                    <input type="text" name="platform_name_bn" value="{{ old('platform_name_bn', $setting->platform_name_bn) }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">সাপোর্ট ইমেইল *</label>
                    <input type="email" name="support_email" value="{{ old('support_email', $setting->support_email) }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">সাপোর্ট হেল্পলাইন নম্বর *</label>
                    <input type="text" name="support_phone" value="{{ old('support_phone', $setting->support_phone) }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">হেল্পলাইন সময়সূচি</label>
                    <input type="text" name="helpline_hours" value="{{ old('helpline_hours', $setting->helpline_hours) }}" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">অফিসিয়াল ওয়েবসাইট URL</label>
                    <input type="url" name="official_website" value="{{ old('official_website', $setting->official_website) }}" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">ডিফল্ট স্টুডেন্ট অ্যাপ ফি (৳ / ডিভাইস) *</label>
                    <input type="number" name="default_student_app_price" min="0" max="10000" value="{{ old('default_student_app_price', $setting->default_student_app_price) }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">ডিফল্ট শিক্ষাবর্ষ *</label>
                    <input type="text" name="default_academic_year" value="{{ old('default_academic_year', $setting->default_academic_year) }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">সিস্টেম টাইমজোন *</label>
                    <input type="text" name="timezone" value="{{ old('timezone', $setting->timezone) }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
                </div>
                <div class="flex items-end">
                    <label class="w-full flex items-center justify-between p-3 rounded-xl bg-slate-900 border border-slate-700 cursor-pointer">
                        <span class="font-semibold text-white">নতুন প্রতিষ্ঠান অনলাইন রেজিস্ট্রেশন চালু রাখুন</span>
                        <input type="checkbox" name="allow_institution_registration" value="1" {{ $setting->allow_institution_registration ? 'checked' : '' }} class="w-4 h-4 rounded bg-slate-950 border-slate-600 text-emerald-500">
                    </label>
                </div>
            </div>

            <div>
                <label class="block text-slate-300 font-semibold mb-1.5">ফুটার / গ্লোবাল নোটিশ (ঐচ্ছিক)</label>
                <input type="text" name="footer_notice" value="{{ old('footer_notice', $setting->footer_notice) }}" placeholder="সারাদেশের সকল ব্যবহারকারীর জন্য সংক্ষিপ্ত বার্তা..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-emerald-500 focus:outline-none">
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold shadow-lg shadow-emerald-600/20 transition cursor-pointer">
                    <i class="fa-solid fa-floppy-disk mr-1.5"></i> Global Settings সংরক্ষণ করুন
                </button>
            </div>
        </form>
    </div>
    @endif

    <!-- TAB 2: App Version Management -->
    @if($tab === 'apps')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        @foreach($appVersions as $app)
        <div class="bg-slate-950 border border-slate-800 rounded-2xl p-5 shadow-lg space-y-4">
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-400 flex items-center justify-center">
                        <i class="fa-solid {{ $app->icon() }}"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-white">{{ $app->app_name }}</h3>
                        <div class="text-[11px] font-mono text-slate-400">API: /api/app-config/{{ $app->app_key }}</div>
                    </div>
                </div>
                <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $app->is_active ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30' : 'bg-rose-500/15 text-rose-300 border-rose-500/30' }}">
                    {{ $app->is_active ? 'Active' : 'Disabled' }}
                </span>
            </div>

            <form action="{{ route('super-admin.settings.apps.update', $app->id) }}" method="POST" class="space-y-3 text-xs">
                @csrf

                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-slate-400 font-semibold mb-1">Latest Ver *</label>
                        <input type="text" name="latest_version" value="{{ $app->latest_version }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-2.5 py-2 text-white font-mono focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-slate-400 font-semibold mb-1">Min Ver *</label>
                        <input type="text" name="min_supported_version" value="{{ $app->min_supported_version }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-2.5 py-2 text-white font-mono focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-slate-400 font-semibold mb-1">Build # *</label>
                        <input type="number" name="build_number" min="1" value="{{ $app->build_number }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-2.5 py-2 text-white font-mono focus:border-emerald-500 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-slate-400 font-semibold mb-1">Android / Play Store URL</label>
                    <input type="url" name="android_download_url" value="{{ $app->android_download_url }}" placeholder="https://play.google.com/store/apps/..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-slate-400 font-semibold mb-1">iOS / App Store URL</label>
                    <input type="url" name="ios_download_url" value="{{ $app->ios_download_url }}" placeholder="https://apps.apple.com/..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-slate-400 font-semibold mb-1">Release Notes (আপডেট বিবরণ)</label>
                    <textarea name="release_notes" rows="2" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white focus:border-emerald-500 focus:outline-none">{{ $app->release_notes }}</textarea>
                </div>

                <div class="flex flex-col gap-2 pt-1">
                    <label class="flex items-center gap-2 text-amber-300 cursor-pointer">
                        <input type="checkbox" name="force_update" value="1" {{ $app->force_update ? 'checked' : '' }} class="rounded bg-slate-900 border-slate-700 text-amber-500">
                        <span>Force Update বাধ্যতামূলক করুন</span>
                    </label>
                    <label class="flex items-center gap-2 text-slate-300 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" {{ $app->is_active ? 'checked' : '' }} class="rounded bg-slate-900 border-slate-700 text-emerald-500">
                        <span>অ্যাপটি সচল (Active) রাখুন</span>
                    </label>
                </div>

                <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold transition cursor-pointer">
                    <i class="fa-solid fa-cloud-arrow-up mr-1.5"></i> ভার্সন আপডেট সংরক্ষণ
                </button>
            </form>
        </div>
        @endforeach
    </div>
    @endif

    <!-- TAB 3: Maintenance Mode -->
    @if($tab === 'maintenance')
    <div class="bg-slate-950 border {{ $setting->maintenance_mode ? 'border-amber-500/50' : 'border-slate-800' }} rounded-2xl p-6 shadow-lg max-w-3xl">
        <h2 class="text-base font-bold text-white flex items-center gap-2 mb-2">
            <i class="fa-solid fa-screwdriver-wrench text-amber-400"></i>
            <span>প্ল্যাটফর্ম Maintenance Mode নিয়ন্ত্রণ</span>
        </h2>
        <p class="text-xs text-slate-400 mb-5">
            Maintenance Mode চালু করলে সাধারণ ওয়েবসাইট, প্রতিষ্ঠান প্যানেল এবং মোবাইল অ্যাপ API সাময়িকভাবে HTTP 503 রক্ষণাবেক্ষণ বার্তা দেখাবে। তবে Super Admin প্যানেল ও <code class="text-emerald-300">/api/health</code> সর্বদা সচল থাকবে।
        </p>

        <form action="{{ route('super-admin.settings.maintenance') }}" method="POST" class="space-y-4 text-xs">
            @csrf

            <label class="flex items-center justify-between p-4 rounded-xl border cursor-pointer {{ $setting->maintenance_mode ? 'bg-amber-950/40 border-amber-500/40' : 'bg-slate-900 border-slate-800' }}">
                <div>
                    <div class="font-bold text-white text-sm">Maintenance Mode চালু / বন্ধ</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">জরুরি আপগ্রেড বা ডেটাবেজ রক্ষণাবেক্ষণের সময় চালু করুন।</div>
                </div>
                <input type="checkbox" name="maintenance_mode" value="1" {{ $setting->maintenance_mode ? 'checked' : '' }} class="w-5 h-5 rounded bg-slate-950 border-slate-600 text-amber-500">
            </label>

            <div>
                <label class="block text-slate-300 font-semibold mb-1.5">রক্ষণাবেক্ষণ শিরোনাম *</label>
                <input type="text" name="maintenance_title" value="{{ old('maintenance_title', $setting->maintenance_title) }}" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-amber-500 focus:outline-none">
            </div>

            <div>
                <label class="block text-slate-300 font-semibold mb-1.5">ব্যবহারকারীদের জন্য বার্তা</label>
                <textarea name="maintenance_message" rows="3" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-amber-500 focus:outline-none">{{ old('maintenance_message', $setting->maintenance_message) }}</textarea>
            </div>

            <div>
                <label class="block text-slate-300 font-semibold mb-1.5">সম্ভাব্য শেষ হওয়ার সময় (ঐচ্ছিক)</label>
                <input type="datetime-local" name="maintenance_ends_at" value="{{ old('maintenance_ends_at', $setting->maintenance_ends_at?->format('Y-m-d\TH:i')) }}" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-2.5 text-white focus:border-amber-500 focus:outline-none">
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold shadow-lg shadow-amber-600/20 transition cursor-pointer">
                    <i class="fa-solid fa-shield-halved mr-1.5"></i> Maintenance সেটিংস সংরক্ষণ করুন
                </button>
            </div>
        </form>
    </div>
    @endif

    <!-- TAB 4: System Status & API/Server Monitoring -->
    @if($tab === 'status')
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Server & Runtime Monitoring -->
        <div class="bg-slate-950 border border-slate-800 rounded-2xl p-6 shadow-lg space-y-4">
            <h2 class="text-base font-bold text-white flex items-center gap-2">
                <i class="fa-solid fa-server text-emerald-400"></i>
                <span>সার্ভার ও সিস্টেম স্ট্যাটাস (Server Monitoring)</span>
            </h2>

            <div class="space-y-2.5 text-xs">
                <div class="flex justify-between py-2 border-b border-slate-800/80">
                    <span class="text-slate-400">PHP Version</span>
                    <span class="font-mono font-bold text-white">{{ $serverMetrics['php_version'] }}</span>
                </div>
                <div class="flex justify-between py-2 border-b border-slate-800/80">
                    <span class="text-slate-400">Laravel Framework</span>
                    <span class="font-mono font-bold text-emerald-400">v{{ $serverMetrics['laravel_version'] }}</span>
                </div>
                <div class="flex justify-between py-2 border-b border-slate-800/80">
                    <span class="text-slate-400">Environment &amp; Debug</span>
                    <span class="font-mono font-bold {{ $serverMetrics['debug_mode'] ? 'text-amber-300' : 'text-emerald-400' }}">
                        {{ $serverMetrics['environment'] }} (Debug: {{ $serverMetrics['debug_mode'] ? 'ON' : 'OFF' }})
                    </span>
                </div>
                <div class="flex justify-between py-2 border-b border-slate-800/80">
                    <span class="text-slate-400">Operating System</span>
                    <span class="font-mono text-slate-200">{{ $serverMetrics['os'] }}</span>
                </div>
                <div class="flex justify-between py-2 border-b border-slate-800/80">
                    <span class="text-slate-400">Queue / Session Driver</span>
                    <span class="font-mono text-slate-200">{{ $systemStatus['queue_driver'] }} / {{ $systemStatus['session_driver'] }}</span>
                </div>
                <div class="flex justify-between py-2 border-b border-slate-800/80">
                    <span class="text-slate-400">Failed Queue Jobs</span>
                    <span class="font-mono font-bold {{ $systemStatus['failed_jobs_count'] > 0 ? 'text-rose-400' : 'text-emerald-400' }}">{{ $systemStatus['failed_jobs_count'] }}</span>
                </div>
                <div class="flex justify-between py-2 border-b border-slate-800/80">
                    <span class="text-slate-400">সার্ভার সময় ও টাইমজোন</span>
                    <span class="font-mono text-slate-200">{{ $serverMetrics['server_time'] }} ({{ $serverMetrics['timezone'] }})</span>
                </div>
            </div>

            <!-- Disk Usage Meter -->
            <div class="pt-2 space-y-1.5 text-xs">
                <div class="flex justify-between text-slate-300 font-semibold">
                    <span>স্টোরেজ ডিস্ক ব্যবহার</span>
                    <span class="font-mono">{{ $serverMetrics['disk_used_percent'] }}% (ফ্রি: {{ $serverMetrics['disk_free_gb'] }} GB / {{ $serverMetrics['disk_total_gb'] }} GB)</span>
                </div>
                <div class="w-full h-2.5 rounded-full bg-slate-800 overflow-hidden">
                    <div class="h-full rounded-full {{ $serverMetrics['disk_used_percent'] > 85 ? 'bg-rose-500' : 'bg-emerald-500' }}" style="width: {{ min($serverMetrics['disk_used_percent'], 100) }}%"></div>
                </div>
            </div>
        </div>

        <!-- API Monitoring -->
        <div class="bg-slate-950 border border-slate-800 rounded-2xl p-6 shadow-lg space-y-4">
            <h2 class="text-base font-bold text-white flex items-center gap-2">
                <i class="fa-solid fa-plug-circle-check text-sky-400"></i>
                <span>API ও নিরাপত্তা মনিটরিং (API Monitoring)</span>
            </h2>

            <div class="grid grid-cols-2 gap-3 text-xs">
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-3.5">
                    <div class="text-slate-400">মোট API এন্ডপয়েন্ট</div>
                    <div class="text-2xl font-bold font-mono text-sky-300 mt-1">{{ $serverMetrics['total_api_routes'] }}</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-3.5">
                    <div class="text-slate-400">সক্রিয় Sanctum টোকেন</div>
                    <div class="text-2xl font-bold font-mono text-emerald-400 mt-1">{{ $serverMetrics['active_sanctum_tokens'] }}</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-3.5">
                    <div class="text-slate-400">২৪ ঘণ্টায় সিকিউরিটি অ্যালার্ট</div>
                    <div class="text-2xl font-bold font-mono {{ $serverMetrics['security_alerts_24h'] > 0 ? 'text-amber-300' : 'text-emerald-400' }} mt-1">{{ $serverMetrics['security_alerts_24h'] }}</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-xl p-3.5">
                    <div class="text-slate-400">সর্বশেষ ব্যাকআপ</div>
                    <div class="text-xs font-bold font-mono text-slate-200 mt-2">
                        {{ $systemStatus['last_backup_at']?->format('d M Y, h:i A') ?? 'কোনো ব্যাকআপ নেই' }}
                    </div>
                </div>
            </div>

            <div class="space-y-2 text-xs pt-2">
                <div class="flex items-center justify-between p-3 rounded-xl bg-slate-900 border border-slate-800">
                    <span class="font-semibold text-teal-300"><i class="fa-solid fa-chalkboard-user mr-1.5"></i>Teacher Mobile App API</span>
                    <span class="font-mono text-white font-bold">{{ $serverMetrics['teacher_api_routes'] }} routes • Online</span>
                </div>
                <div class="flex items-center justify-between p-3 rounded-xl bg-slate-900 border border-slate-800">
                    <span class="font-semibold text-indigo-300"><i class="fa-solid fa-user-graduate mr-1.5"></i>Student Mobile App API</span>
                    <span class="font-mono text-white font-bold">{{ $serverMetrics['student_api_routes'] }} routes • Online</span>
                </div>
                <div class="flex items-center justify-between p-3 rounded-xl bg-slate-900 border border-slate-800">
                    <span class="font-semibold text-amber-300"><i class="fa-solid fa-people-roof mr-1.5"></i>Guardian Mobile App API</span>
                    <span class="font-mono text-white font-bold">{{ $serverMetrics['guardian_api_routes'] }} routes • Online</span>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection
