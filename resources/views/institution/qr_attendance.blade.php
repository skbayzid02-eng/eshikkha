@extends('layouts.institution')

@section('page_title', 'QR হাজিরা স্ক্যানার')

@section('content')
<div class="space-y-6" x-data="{
    scanMode: 'camera',
    scanning: false,
    scanResult: null,
    scanStatus: null,
    scanLoading: false,
    lastScanned: null,
    scanLog: [],
    selectedClass: '',
    selectedSection: '',
    selectedDate: '{{ \Carbon\Carbon::today()->toDateString() }}',
    manualInput: '',
    cameraError: null,
    qrScannerInstance: null,

    async startCamera() {
        this.scanning = true;
        this.cameraError = null;
        await this.$nextTick();
        this.initQrScanner();
    },

    stopCamera() {
        this.scanning = false;
        if (this.qrScannerInstance) {
            this.qrScannerInstance.stop();
            this.qrScannerInstance.destroy();
            this.qrScannerInstance = null;
        }
    },

    initQrScanner() {
        if (!window.QrScanner) return;
        const videoEl = this.$refs.qrVideo;
        if (!videoEl) return;
        if (this.qrScannerInstance) {
            this.qrScannerInstance.stop();
            this.qrScannerInstance.destroy();
        }
        this.qrScannerInstance = new QrScanner(
            videoEl,
            result => this.onScan(result.data),
            {
                returnDetailedScanResult: true,
                highlightScanRegion: true,
                highlightCodeOutline: true,
            }
        );
        this.qrScannerInstance.start().catch(err => {
            this.cameraError = 'ক্যামেরা অ্যাক্সেস করা যায়নি। ব্রাউজার পারমিশন দিন।';
            this.scanning = false;
        });
    },

    async onScan(data) {
        if (this.scanLoading) return;
        if (this.lastScanned === data) return;
        this.lastScanned = data;
        this.scanLoading = true;
        this.scanResult = null;
        this.scanStatus = 'processing';
        await this.submitAttendance(data);
        setTimeout(() => { this.lastScanned = null; }, 3000);
    },

    async submitManual() {
        if (!this.manualInput.trim()) return;
        await this.onScan(this.manualInput.trim());
        this.manualInput = '';
    },

    async submitAttendance(qrData) {
        try {
            const resp = await fetch('{{ route('institution.qr-attendance.scan') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    qr_data: qrData,
                    date: this.selectedDate,
                    class_id: this.selectedClass || null,
                    section_id: this.selectedSection || null,
                }),
            });
            const json = await resp.json();
            this.scanResult = json;
            this.scanStatus = json.success ? 'success' : 'error';
            if (json.success && json.student) {
                this.scanLog.unshift({
                    name: json.student.name,
                    roll: json.student.roll_number,
                    class: json.student.class_name,
                    status: json.attendance_status,
                    time: new Date().toLocaleTimeString('bn-BD'),
                    duplicate: json.duplicate ?? false,
                });
                if (this.scanLog.length > 50) this.scanLog.pop();
            }
        } catch (e) {
            this.scanStatus = 'error';
            this.scanResult = { message: 'সার্ভার সংযোগ ব্যর্থ হয়েছে।' };
        } finally {
            this.scanLoading = false;
        }
    }
}">

    <!-- Page Header -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight flex items-center gap-3">
                    <span class="w-10 h-10 rounded-2xl bg-gradient-to-br from-violet-600 to-indigo-600 text-white flex items-center justify-center text-lg shadow-md shadow-violet-500/20">
                        <i class="fa-solid fa-qrcode"></i>
                    </span>
                    <span>QR হাজিরা স্ক্যানার</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1 pl-13">
                    {{ $institution->name }} — ক্যামেরা দিয়ে শিক্ষার্থীর QR কোড স্ক্যান করে তাৎক্ষণিক হাজিরা দিন
                </p>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                @if(isset($activeYear))
                <span class="px-3 py-1.5 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-800 text-xs font-bold flex items-center gap-1.5 shadow-2xs">
                    <i class="fa-solid fa-graduation-cap text-indigo-600"></i>
                    {{ $activeYear->name }}
                </span>
                @endif
                <span class="px-4 py-2 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold flex items-center gap-2 shadow-2xs">
                    <i class="fa-solid fa-calendar-day text-emerald-600"></i>
                    <span>{{ \Carbon\Carbon::today()->translatedFormat('d F, Y') }}</span>
                </span>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">

        <!-- LEFT: Scanner Panel -->
        <div class="xl:col-span-2 space-y-4">

            <!-- Settings Bar -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">তারিখ</label>
                        <input type="date" x-model="selectedDate"
                               class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs font-mono focus:outline-none focus:border-violet-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">শ্রেণি (ঐচ্ছিক)</label>
                        <select x-model="selectedClass" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-violet-500">
                            <option value="">— সকল শ্রেণি —</option>
                            @foreach($classes as $cls)
                            <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">শাখা (ঐচ্ছিক)</label>
                        <select x-model="selectedSection" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-violet-500">
                            <option value="">— সকল শাখা —</option>
                            @foreach($sections as $sec)
                            <option value="{{ $sec->id }}">{{ $sec->name }} @if($sec->academicClass) ({{ $sec->academicClass->name }}) @endif</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <!-- Mode Toggle -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3 mb-4">
                    <button @click="scanMode = 'camera'" type="button"
                            :class="scanMode === 'camera' ? 'bg-violet-600 text-white shadow-md shadow-violet-500/30' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                            class="flex-1 py-2.5 rounded-xl font-bold text-xs flex items-center justify-center gap-2 transition">
                        <i class="fa-solid fa-camera"></i>
                        ক্যামেরা স্ক্যান
                    </button>
                    <button @click="scanMode = 'manual'; stopCamera()" type="button"
                            :class="scanMode === 'manual' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-500/30' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                            class="flex-1 py-2.5 rounded-xl font-bold text-xs flex items-center justify-center gap-2 transition">
                        <i class="fa-solid fa-keyboard"></i>
                        ম্যানুয়াল / বারকোড রিডার
                    </button>
                </div>

                <!-- CAMERA MODE -->
                <div x-show="scanMode === 'camera'" class="space-y-3">
                    <div x-show="!scanning" class="text-center py-10">
                        <div class="w-20 h-20 rounded-3xl bg-violet-50 border-2 border-dashed border-violet-300 flex items-center justify-center mx-auto mb-4">
                            <i class="fa-solid fa-qrcode text-4xl text-violet-400"></i>
                        </div>
                        <p class="text-sm text-slate-500 mb-4">ক্যামেরা চালু করুন এবং শিক্ষার্থীর QR কোড স্ক্যান করুন</p>
                        <button @click="startCamera()" type="button"
                                class="px-8 py-3 bg-violet-600 hover:bg-violet-700 text-white font-bold rounded-2xl shadow-lg shadow-violet-500/30 transition flex items-center gap-2 mx-auto">
                            <i class="fa-solid fa-camera"></i>
                            ক্যামেরা চালু করুন
                        </button>
                    </div>

                    <div x-show="scanning" class="space-y-3">
                        <!-- Camera error -->
                        <div x-show="cameraError" class="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-700 font-semibold flex items-center gap-2">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <span x-text="cameraError"></span>
                        </div>

                        <!-- Video preview -->
                        <div class="relative bg-black rounded-2xl overflow-hidden" style="min-height: 320px;">
                            <video x-ref="qrVideo" class="w-full rounded-2xl" style="max-height: 400px; object-fit: cover;"></video>
                            <div class="absolute top-3 left-3 bg-black/50 text-white text-[10px] font-bold px-2.5 py-1 rounded-full flex items-center gap-1.5 backdrop-blur-sm">
                                <span class="w-2 h-2 rounded-full bg-red-500 animate-pulse"></span>
                                স্ক্যানিং চলছে...
                            </div>
                            <!-- Loading overlay -->
                            <div x-show="scanLoading" class="absolute inset-0 bg-black/60 flex items-center justify-center rounded-2xl backdrop-blur-sm">
                                <div class="text-white text-center">
                                    <i class="fa-solid fa-spinner fa-spin text-3xl mb-2"></i>
                                    <div class="text-sm font-bold">প্রক্রিয়া করা হচ্ছে...</div>
                                </div>
                            </div>
                        </div>

                        <button @click="stopCamera()" type="button"
                                class="w-full py-2.5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl transition text-sm flex items-center justify-center gap-2">
                            <i class="fa-solid fa-stop-circle"></i>
                            ক্যামেরা বন্ধ করুন
                        </button>
                    </div>
                </div>

                <!-- MANUAL MODE -->
                <div x-show="scanMode === 'manual'" class="space-y-3" style="display: none;">
                    <div class="p-4 bg-indigo-50 border border-indigo-200 rounded-xl">
                        <p class="text-xs text-indigo-800 font-semibold mb-3">
                            <i class="fa-solid fa-info-circle mr-1"></i>
                            বারকোড রিডার দিয়ে স্ক্যান করলে নিচের ইনপুটে অটো-পেস্ট হবে। অথবা হাতেও টাইপ করুন।
                        </p>
                        <div class="flex gap-2">
                            <input type="text" x-model="manualInput"
                                   @keyup.enter="submitManual()"
                                   placeholder="QR কোড বা ভর্তি নম্বর এখানে..."
                                   autofocus
                                   class="flex-1 bg-white border border-indigo-300 rounded-xl px-4 py-3 text-sm font-mono focus:outline-none focus:border-indigo-500 font-bold tracking-widest">
                            <button @click="submitManual()" type="button"
                                    :disabled="!manualInput.trim() || scanLoading"
                                    class="px-5 py-3 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-40 text-white font-bold rounded-xl transition flex items-center gap-2 text-sm">
                                <i class="fa-solid fa-paper-plane" x-show="!scanLoading"></i>
                                <i class="fa-solid fa-spinner fa-spin" x-show="scanLoading"></i>
                                দিন
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Scan Result Banner -->
            <div x-show="scanResult" x-transition class="rounded-2xl overflow-hidden shadow-sm">
                <!-- Success -->
                <div x-show="scanStatus === 'success'" class="p-4 flex items-start gap-4"
                     :class="scanResult?.duplicate ? 'bg-amber-50 border border-amber-200' : 'bg-emerald-50 border border-emerald-200'">
                    <div class="shrink-0 w-12 h-12 rounded-2xl flex items-center justify-center text-2xl"
                         :class="scanResult?.duplicate ? 'bg-amber-100 text-amber-600' : 'bg-emerald-100 text-emerald-600'">
                        <i :class="scanResult?.duplicate ? 'fa-solid fa-clock-rotate-left' : 'fa-solid fa-circle-check'"></i>
                    </div>
                    <div class="flex-1">
                        <div class="font-extrabold text-lg" :class="scanResult?.duplicate ? 'text-amber-900' : 'text-emerald-900'"
                             x-text="scanResult?.duplicate ? 'ইতিমধ্যে হাজিরা হয়েছে' : 'হাজিরা সফল!'"></div>
                        <div class="text-sm font-bold text-slate-800 mt-0.5" x-text="scanResult?.student?.name"></div>
                        <div class="text-xs text-slate-500 mt-0.5 flex items-center gap-3 flex-wrap">
                            <span x-text="'রোল #' + (scanResult?.student?.roll_number ?? 'N/A')"></span>
                            <span x-text="scanResult?.student?.class_name ?? ''"></span>
                            <span x-show="scanResult?.student?.section_name" x-text="scanResult?.student?.section_name"></span>
                        </div>
                    </div>
                    <div class="shrink-0 text-right">
                        <div class="text-xs font-bold px-2.5 py-1 rounded-full"
                             :class="scanResult?.attendance_status === 'present' ? 'bg-emerald-200 text-emerald-900' : (scanResult?.attendance_status === 'late' ? 'bg-amber-200 text-amber-900' : 'bg-rose-200 text-rose-900')"
                             x-text="scanResult?.attendance_status === 'present' ? 'উপস্থিত' : (scanResult?.attendance_status === 'late' ? 'দেরি' : 'অনুপস্থিত')">
                        </div>
                        <div class="text-[10px] text-slate-400 mt-1 font-mono" x-text="new Date().toLocaleTimeString('bn-BD')"></div>
                    </div>
                </div>
                <!-- Error -->
                <div x-show="scanStatus === 'error'" class="p-4 bg-rose-50 border border-rose-200 flex items-center gap-3">
                    <i class="fa-solid fa-triangle-exclamation text-rose-500 text-xl shrink-0"></i>
                    <div>
                        <div class="font-bold text-rose-900 text-sm">স্ক্যান ব্যর্থ</div>
                        <div class="text-xs text-rose-600" x-text="scanResult?.message ?? 'অজানা ত্রুটি'"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT: Stats + Log -->
        <div class="space-y-4">

            <!-- Today's Stats -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
                <h3 class="text-sm font-bold text-slate-900 mb-4 flex items-center gap-2">
                    <i class="fa-solid fa-chart-pie text-violet-600"></i>
                    আজকের হাজিরা সারসংক্ষেপ
                </h3>
                <div class="grid grid-cols-3 gap-2 mb-4">
                    <div class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-center">
                        <div class="text-2xl font-extrabold text-emerald-700">{{ $todayStats['present'] }}</div>
                        <div class="text-[10px] font-bold text-emerald-600 mt-0.5">উপস্থিত</div>
                    </div>
                    <div class="p-3 bg-rose-50 border border-rose-200 rounded-xl text-center">
                        <div class="text-2xl font-extrabold text-rose-700">{{ $todayStats['absent'] }}</div>
                        <div class="text-[10px] font-bold text-rose-600 mt-0.5">অনুপস্থিত</div>
                    </div>
                    <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-center">
                        <div class="text-2xl font-extrabold text-amber-700">{{ $todayStats['late'] }}</div>
                        <div class="text-[10px] font-bold text-amber-600 mt-0.5">দেরি</div>
                    </div>
                </div>
                <div class="text-xs text-slate-500 text-center font-mono">
                    মোট স্ক্যান: {{ $todayStats['total'] }} জন
                </div>

                <!-- Progress bar -->
                @if($todayStats['total'] > 0)
                <div class="mt-3">
                    <div class="flex h-2 rounded-full overflow-hidden bg-slate-100">
                        @if($todayStats['present'] > 0)
                        <div class="bg-emerald-500 transition-all" style="width: {{ round($todayStats['present'] / $todayStats['total'] * 100) }}%"></div>
                        @endif
                        @if($todayStats['late'] > 0)
                        <div class="bg-amber-400 transition-all" style="width: {{ round($todayStats['late'] / $todayStats['total'] * 100) }}%"></div>
                        @endif
                    </div>
                </div>
                @endif
            </div>

            <!-- QR Code Generator -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
                <h3 class="text-sm font-bold text-slate-900 mb-3 flex items-center gap-2">
                    <i class="fa-solid fa-id-card text-indigo-600"></i>
                    শিক্ষার্থীর QR কোড প্রিন্ট
                </h3>
                <form action="{{ route('institution.qr-attendance.print') }}" method="GET" target="_blank" class="space-y-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">শ্রেণি নির্বাচন *</label>
                        <select name="class_id" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-indigo-500">
                            <option value="">— শ্রেণি বাছাই করুন —</option>
                            @foreach($classes as $cls)
                            <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">শাখা (ঐচ্ছিক)</label>
                        <select name="section_id" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-indigo-500">
                            <option value="">— সকল শাখা —</option>
                            @foreach($sections as $sec)
                            <option value="{{ $sec->id }}">{{ $sec->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="w-full py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl transition text-xs flex items-center justify-center gap-2 shadow-sm">
                        <i class="fa-solid fa-print"></i>
                        QR কার্ড প্রিন্ট করুন
                    </button>
                </form>
            </div>

            <!-- Live Scan Log -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i class="fa-solid fa-list-check text-emerald-600"></i>
                        এই সেশনে স্ক্যান লগ
                    </h3>
                    <span class="text-xs font-mono text-slate-400" x-text="scanLog.length + 'টি'"></span>
                </div>
                <div class="space-y-2 max-h-72 overflow-y-auto" x-show="scanLog.length > 0">
                    <template x-for="(log, i) in scanLog" :key="i">
                        <div class="flex items-center gap-2.5 p-2.5 rounded-xl border text-xs"
                             :class="log.duplicate ? 'bg-amber-50 border-amber-200' : (log.status === 'present' ? 'bg-emerald-50 border-emerald-200' : (log.status === 'late' ? 'bg-amber-50 border-amber-200' : 'bg-rose-50 border-rose-200'))">
                            <div class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 font-extrabold text-[11px]"
                                 :class="log.duplicate ? 'bg-amber-200 text-amber-800' : (log.status === 'present' ? 'bg-emerald-200 text-emerald-800' : (log.status === 'late' ? 'bg-amber-200 text-amber-800' : 'bg-rose-200 text-rose-800'))"
                                 x-text="log.duplicate ? '↩' : (log.status === 'present' ? '✓' : (log.status === 'late' ? '⏱' : '✗'))">
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="font-bold text-slate-900 truncate" x-text="log.name"></div>
                                <div class="text-[10px] text-slate-500 font-mono" x-text="'রোল #' + log.roll + ' • ' + log.class"></div>
                            </div>
                            <div class="text-[10px] text-slate-400 font-mono shrink-0" x-text="log.time"></div>
                        </div>
                    </template>
                </div>
                <div x-show="scanLog.length === 0" class="text-center py-8 text-slate-400">
                    <i class="fa-regular fa-clock-rotate-left text-2xl mb-2 block"></i>
                    <div class="text-xs">এখনো কোনো QR স্ক্যান হয়নি</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Attendance Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
            <h3 class="font-bold text-slate-900 flex items-center gap-2 text-sm">
                <i class="fa-solid fa-clock-rotate-left text-violet-600"></i>
                আজকের QR হাজিরা রেকর্ড
                <span class="text-xs font-mono text-slate-400">({{ \Carbon\Carbon::today()->translatedFormat('d F, Y') }})</span>
            </h3>
            <a href="{{ route('institution.attendance') }}" class="text-xs font-bold text-violet-600 hover:text-violet-700 flex items-center gap-1 transition">
                সম্পূর্ণ হাজিরা দেখুন
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-700">
                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[11px] border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-3.5">রোল</th>
                        <th class="px-6 py-3.5">শিক্ষার্থীর নাম</th>
                        <th class="px-6 py-3.5">শ্রেণি ও শাখা</th>
                        <th class="px-6 py-3.5">স্ট্যাটাস</th>
                        <th class="px-6 py-3.5">স্ক্যান সময়</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($todayAttendances as $att)
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-6 py-3 font-mono font-bold text-slate-500">#{{ $att->student?->roll_number ?? '—' }}</td>
                        <td class="px-6 py-3">
                            <div class="font-bold text-slate-900">{{ $att->student?->name ?? '—' }}</div>
                            <div class="text-[10px] text-slate-400 font-mono">{{ $att->student?->admission_number ?? '' }}</div>
                        </td>
                        <td class="px-6 py-3">
                            <div>{{ $att->student?->academicClass?->name ?? '—' }}</div>
                            <div class="text-[10px] text-slate-400">{{ $att->student?->section?->name ?? '' }}</div>
                        </td>
                        <td class="px-6 py-3">
                            @if($att->status === 'present')
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[11px]">
                                <i class="fa-solid fa-circle-check text-[9px]"></i> উপস্থিত
                            </span>
                            @elseif($att->status === 'late')
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-bold text-[11px]">
                                <i class="fa-solid fa-clock text-[9px]"></i> দেরি
                            </span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 font-bold text-[11px]">
                                <i class="fa-solid fa-circle-xmark text-[9px]"></i> অনুপস্থিত
                            </span>
                            @endif
                        </td>
                        <td class="px-6 py-3 font-mono text-slate-400 text-[11px]">{{ $att->updated_at?->format('h:i A') ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-12 text-center text-slate-400">
                            <i class="fa-regular fa-qrcode text-3xl text-slate-200 mb-2 block"></i>
                            আজ এখনো কোনো QR হাজিরা নেওয়া হয়নি
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- QR Scanner JS (via CDN) -->
<script src="https://unpkg.com/qr-scanner@1.4.2/qr-scanner.umd.min.js"></script>
@endsection
