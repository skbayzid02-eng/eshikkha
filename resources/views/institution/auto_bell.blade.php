@extends('layouts.institution')

@section('page_title', 'অটো ঘন্টা (Auto Bell System)')

@section('content')
@php
    $schedulesPayload = $bellSchedules->map(fn ($b) => [
        'id' => $b->id,
        'title' => $b->title,
        'bell_time' => $b->bell_time,
        'bell_type' => $b->bell_type,
        'shift' => $b->shift,
        'days' => $b->days ?? ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
        'ring_duration' => $b->ring_duration,
        'ring_count' => $b->ring_count,
        'sound_tone' => $b->sound_tone,
        'voice_announcement' => (bool) $b->voice_announcement,
        'is_active' => (bool) $b->is_active,
    ])->values();

    $bellTypeMeta = [
        'assembly' => ['label' => 'সমাবেশ', 'badge' => 'bg-indigo-100 text-indigo-800', 'icon' => 'fa-people-group'],
        'period_start' => ['label' => 'ক্লাস শুরু', 'badge' => 'bg-emerald-100 text-emerald-800', 'icon' => 'fa-chalkboard-user'],
        'period_end' => ['label' => 'ক্লাস শেষ', 'badge' => 'bg-sky-100 text-sky-800', 'icon' => 'fa-hourglass-end'],
        'break' => ['label' => 'টিফিন / বিরতি', 'badge' => 'bg-amber-100 text-amber-800', 'icon' => 'fa-mug-hot'],
        'prayer' => ['label' => 'নামাজের বিরতি', 'badge' => 'bg-teal-100 text-teal-800', 'icon' => 'fa-mosque'],
        'dismissal' => ['label' => 'ছুটির ঘন্টা', 'badge' => 'bg-rose-100 text-rose-800', 'icon' => 'fa-door-open'],
        'warning' => ['label' => 'সতর্কতা ঘন্টা', 'badge' => 'bg-orange-100 text-orange-800', 'icon' => 'fa-triangle-exclamation'],
        'custom' => ['label' => 'কাস্টম ঘন্টা', 'badge' => 'bg-slate-200 text-slate-800', 'icon' => 'fa-bell'],
    ];

    $toneLabels = [
        'classic_bell' => 'ক্ল্যাসিক পিতলের ঘন্টা',
        'digital_chime' => 'ডিজিটাল স্কুল চাইম',
        'gong' => 'গভীর গং / বড় ঘন্টা',
        'melody' => 'সুরেলা বিরতি ঘন্টা',
    ];

    $shiftLabels = [
        'day' => 'ডে শিফট',
        'morning' => 'মর্নিং শিফট',
        'all' => 'সকল শিফট',
    ];

    $dayOptions = [
        'Saturday' => 'শনি',
        'Sunday' => 'রবি',
        'Monday' => 'সোম',
        'Tuesday' => 'মঙ্গল',
        'Wednesday' => 'বুধ',
        'Thursday' => 'বৃহঃ',
        'Friday' => 'শুক্র',
    ];
@endphp

<div class="space-y-6" x-data="{
    schedules: @js($schedulesPayload),
    autoEnabled: localStorage.getItem('eshikkha_auto_bell_{{ $institution->id }}') === '1',
    audioUnlocked: false,
    volume: parseFloat(localStorage.getItem('eshikkha_bell_volume_{{ $institution->id }}') || '0.85'),
    nowTimeStr: '--:--:--',
    nowAmPm: '',
    nowDateStr: '',
    todayDayName: '',
    nextBell: null,
    countdownStr: '--:--:--',
    isRinging: false,
    ringingTitle: '',
    ringLog: [],
    triggeredKeys: {},
    audioCtx: null,
    ringTimers: [],

    init() {
        const cacheKey = 'eshikkha_bell_schedule_cache_{{ $institution->id }}';
        try {
            if (Array.isArray(this.schedules) && this.schedules.length > 0) {
                localStorage.setItem(cacheKey, JSON.stringify({
                    cached_at: new Date().toISOString(),
                    schedules: this.schedules,
                }));
            } else {
                const cached = JSON.parse(localStorage.getItem(cacheKey) || 'null');
                if (cached && Array.isArray(cached.schedules)) {
                    this.schedules = cached.schedules;
                }
            }
        } catch (e) {}

        this.tick();
        setInterval(() => this.tick(), 1000);
    },

    ensureAudioContext() {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) return null;
        if (!this.audioCtx) {
            this.audioCtx = new AudioContextClass();
        }
        if (this.audioCtx.state === 'suspended') {
            this.audioCtx.resume();
        }
        this.audioUnlocked = this.audioCtx.state === 'running';
        return this.audioCtx;
    },

    toggleAutoBell() {
        this.autoEnabled = !this.autoEnabled;
        localStorage.setItem('eshikkha_auto_bell_{{ $institution->id }}', this.autoEnabled ? '1' : '0');
        if (this.autoEnabled) {
            this.ensureAudioContext();
            this.playSingleStrike('digital_chime', 0.25);
        } else {
            this.stopRinging();
        }
    },

    updateVolume() {
        localStorage.setItem('eshikkha_bell_volume_{{ $institution->id }}', String(this.volume));
    },

    tick() {
        const now = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        const h24 = now.getHours();
        const m = now.getMinutes();
        const s = now.getSeconds();
        const h12 = h24 % 12 || 12;

        this.nowTimeStr = `${pad(h12)}:${pad(m)}:${pad(s)}`;
        this.nowAmPm = h24 >= 12 ? 'PM' : 'AM';

        const dayNamesEn = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const dayNamesBn = ['রবিবার', 'সোমবার', 'মঙ্গলবার', 'বুধবার', 'বৃহস্পতিবার', 'শুক্রবার', 'শনিবার'];
        const monthNamesBn = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

        this.todayDayName = dayNamesEn[now.getDay()];
        this.nowDateStr = `${dayNamesBn[now.getDay()]}, ${now.getDate()} ${monthNamesBn[now.getMonth()]} ${now.getFullYear()}`;

        const currentHHMM = `${pad(h24)}:${pad(m)}`;
        const todayKey = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;

        // Compute next active bell for today
        const nowTotalSeconds = h24 * 3600 + m * 60 + s;
        const activeToday = this.schedules
            .filter(b => b.is_active && Array.isArray(b.days) && b.days.includes(this.todayDayName))
            .map(b => {
                const [bh, bm] = b.bell_time.split(':').map(Number);
                return { ...b, totalSec: bh * 3600 + bm * 60 };
            })
            .sort((a, b) => a.totalSec - b.totalSec);

        const upcoming = activeToday.find(b => b.totalSec > nowTotalSeconds);
        if (upcoming) {
            this.nextBell = upcoming;
            const diff = upcoming.totalSec - nowTotalSeconds;
            const dh = Math.floor(diff / 3600);
            const dm = Math.floor((diff % 3600) / 60);
            const ds = diff % 60;
            this.countdownStr = `${pad(dh)}:${pad(dm)}:${pad(ds)}`;
        } else {
            this.nextBell = null;
            this.countdownStr = '--:--:--';
        }

        // Auto-ring trigger check at second 0..2 of matching minute
        if (this.autoEnabled && s <= 2) {
            activeToday.forEach(bell => {
                if (bell.bell_time === currentHHMM) {
                    const triggerKey = `${bell.id}_${todayKey}_${currentHHMM}`;
                    if (!this.triggeredKeys[triggerKey]) {
                        this.triggeredKeys[triggerKey] = true;
                        this.ringBell(bell, false);
                    }
                }
            });
        }
    },

    ringBell(bell, isManualTest = true) {
        this.stopRinging();
        this.ensureAudioContext();

        const count = Math.max(1, Math.min(5, Number(bell.ring_count || 1)));
        const tone = bell.sound_tone || 'classic_bell';
        const intervalMs = tone === 'gong' ? 1900 : 1350;

        this.isRinging = true;
        this.ringingTitle = bell.title + (isManualTest ? ' (টেস্ট)' : '');

        for (let i = 0; i < count; i++) {
            const t = setTimeout(() => {
                this.playSingleStrike(tone, this.volume);
            }, i * intervalMs);
            this.ringTimers.push(t);
        }

        const totalTimeMs = count * intervalMs + 900;
        if (bell.voice_announcement && 'speechSynthesis' in window) {
            const voiceTimer = setTimeout(() => {
                try {
                    const utter = new SpeechSynthesisUtterance(bell.title);
                    utter.lang = 'bn-BD';
                    utter.rate = 0.95;
                    window.speechSynthesis.speak(utter);
                } catch (e) {}
            }, count * intervalMs);
            this.ringTimers.push(voiceTimer);
        }

        const stopTimer = setTimeout(() => {
            this.isRinging = false;
            this.ringingTitle = '';
        }, totalTimeMs);
        this.ringTimers.push(stopTimer);

        const now = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        this.ringLog.unshift({
            title: bell.title,
            time: `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`,
            mode: isManualTest ? 'ম্যানুয়াল' : 'অটো',
            count: count,
        });
        if (this.ringLog.length > 15) {
            this.ringLog.pop();
        }
    },

    manualRing(title, count, tone) {
        this.ringBell({
            title: title,
            ring_count: count,
            sound_tone: tone,
            voice_announcement: false,
        }, true);
    },

    stopRinging() {
        this.ringTimers.forEach(t => clearTimeout(t));
        this.ringTimers = [];
        this.isRinging = false;
        this.ringingTitle = '';
        if ('speechSynthesis' in window) {
            try { window.speechSynthesis.cancel(); } catch (e) {}
        }
    },

    playSingleStrike(tone, vol) {
        const ctx = this.ensureAudioContext();
        if (!ctx) return;

        const now = ctx.currentTime;
        const masterGain = ctx.createGain();
        masterGain.gain.setValueAtTime(Math.max(0.05, Math.min(1, vol)), now);
        masterGain.connect(ctx.destination);

        if (tone === 'digital_chime') {
            const notes = [523.25, 659.25, 783.99];
            notes.forEach((freq, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.16);
                gain.gain.setValueAtTime(0.001, now + idx * 0.16);
                gain.gain.exponentialRampToValueAtTime(0.45, now + idx * 0.16 + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.16 + 0.65);
                osc.connect(gain);
                gain.connect(masterGain);
                osc.start(now + idx * 0.16);
                osc.stop(now + idx * 0.16 + 0.7);
            });
        } else if (tone === 'melody') {
            const notes = [587.33, 659.25, 783.99, 1046.5];
            notes.forEach((freq, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(freq, now + idx * 0.15);
                gain.gain.setValueAtTime(0.001, now + idx * 0.15);
                gain.gain.exponentialRampToValueAtTime(0.4, now + idx * 0.15 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.15 + 0.55);
                osc.connect(gain);
                gain.connect(masterGain);
                osc.start(now + idx * 0.15);
                osc.stop(now + idx * 0.15 + 0.6);
            });
        } else if (tone === 'gong') {
            const partials = [
                { freq: 220, amp: 0.6, dur: 2.4 },
                { freq: 330, amp: 0.35, dur: 1.9 },
                { freq: 440, amp: 0.25, dur: 1.5 },
                { freq: 660, amp: 0.15, dur: 1.0 },
            ];
            partials.forEach(p => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(p.freq, now);
                gain.gain.setValueAtTime(0.001, now);
                gain.gain.exponentialRampToValueAtTime(p.amp, now + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, now + p.dur);
                osc.connect(gain);
                gain.connect(masterGain);
                osc.start(now);
                osc.stop(now + p.dur + 0.05);
            });
        } else {
            // classic_bell: metallic brass school bell harmonics
            const partials = [
                { freq: 784, amp: 0.5, dur: 1.3 },
                { freq: 1568, amp: 0.3, dur: 1.0 },
                { freq: 2352, amp: 0.18, dur: 0.7 },
                { freq: 3136, amp: 0.1, dur: 0.45 },
            ];
            partials.forEach(p => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(p.freq, now);
                gain.gain.setValueAtTime(0.001, now);
                gain.gain.exponentialRampToValueAtTime(p.amp, now + 0.01);
                gain.gain.exponentialRampToValueAtTime(0.001, now + p.dur);
                osc.connect(gain);
                gain.connect(masterGain);
                osc.start(now);
                osc.stop(now + p.dur + 0.05);
            });
        }
    }
}">
    @if(session('error'))
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl flex items-center gap-3 text-xs font-semibold">
        <i class="fa-solid fa-circle-exclamation text-base text-rose-600"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-xs space-y-1">
        <div class="font-bold flex items-center gap-2">
            <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
            <span>অনুগ্রহ করে নিচের তথ্যগুলো সঠিকভাবে পূরণ করুন:</span>
        </div>
        <ul class="list-disc list-inside pl-5 space-y-0.5">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Live Ringing Alert Banner -->
    <div x-show="isRinging" x-transition class="bg-gradient-to-r from-amber-500 via-orange-500 to-rose-500 text-white px-6 py-4 rounded-2xl shadow-lg flex flex-col sm:flex-row sm:items-center justify-between gap-3" style="display: none;">
        <div class="flex items-center gap-3">
            <span class="w-11 h-11 rounded-2xl bg-white/20 flex items-center justify-center text-xl animate-bounce">
                <i class="fa-solid fa-bell"></i>
            </span>
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-amber-100">এখন ঘন্টা বাজছে...</div>
                <div class="text-lg font-extrabold" x-text="ringingTitle"></div>
            </div>
        </div>
        <button type="button" @click="stopRinging()" class="px-4 py-2 rounded-xl bg-white text-rose-700 font-bold text-xs hover:bg-rose-50 transition shadow-sm self-start sm:self-center">
            <i class="fa-solid fa-volume-xmark mr-1"></i> ঘন্টা থামান
        </button>
    </div>

    <!-- Live Digital Clock & Auto-Bell Control Hero -->
    <div class="bg-gradient-to-br from-slate-900 via-emerald-950 to-slate-900 rounded-3xl p-6 md:p-8 text-white shadow-xl relative overflow-hidden">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-center relative z-10">
            <!-- Clock Display -->
            <div class="lg:col-span-1 space-y-2">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-xs font-semibold text-emerald-200">
                    <span class="w-2 h-2 rounded-full" :class="autoEnabled ? 'bg-emerald-400 animate-ping' : 'bg-slate-400'"></span>
                    <span x-text="autoEnabled ? 'অটো ঘন্টা সক্রিয় (Auto Mode ON)' : 'অটো ঘন্টা বন্ধ (Manual Mode)'"></span>
                </div>

                <div class="flex items-baseline gap-2.5">
                    <span class="text-4xl sm:text-5xl font-black font-mono tracking-tight text-white" x-text="nowTimeStr"></span>
                    <span class="text-lg font-bold text-emerald-400 font-mono" x-text="nowAmPm"></span>
                </div>

                <div class="text-xs sm:text-sm text-slate-300 flex items-center gap-2">
                    <i class="fa-regular fa-calendar text-emerald-400"></i>
                    <span x-text="nowDateStr"></span>
                </div>
            </div>

            <!-- Next Bell Countdown -->
            <div class="lg:col-span-1 bg-white/10 backdrop-blur border border-white/15 rounded-2xl p-4 sm:p-5 space-y-2">
                <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-300 flex items-center justify-between">
                    <span>পরবর্তী নির্ধারিত ঘন্টা</span>
                    <i class="fa-solid fa-hourglass-half"></i>
                </div>

                <template x-if="nextBell">
                    <div class="space-y-1">
                        <div class="text-base font-bold text-white truncate" x-text="nextBell.title"></div>
                        <div class="flex items-center justify-between text-xs text-slate-300">
                            <span>সময়: <strong class="font-mono text-white" x-text="nextBell.bell_time"></strong></span>
                            <span>বাকি: <strong class="font-mono text-amber-300 text-sm" x-text="countdownStr"></strong></span>
                        </div>
                    </div>
                </template>
                <template x-if="!nextBell">
                    <div class="text-xs text-slate-300 py-1">
                        আজকের জন্য আর কোনো সক্রিয় ঘন্টা বাকি নেই।
                    </div>
                </template>
            </div>

            <!-- Master Toggle & Volume -->
            <div class="lg:col-span-1 flex flex-col gap-3">
                <button type="button"
                        @click="toggleAutoBell()"
                        :class="autoEnabled ? 'bg-emerald-500 hover:bg-emerald-400 text-slate-950 shadow-emerald-500/30' : 'bg-white hover:bg-slate-100 text-slate-900'"
                        class="w-full px-5 py-3.5 rounded-2xl font-extrabold text-sm transition shadow-lg flex items-center justify-center gap-2.5">
                    <i class="fa-solid" :class="autoEnabled ? 'fa-bell' : 'fa-bell-slash'"></i>
                    <span x-text="autoEnabled ? 'অটো ঘন্টা চালু আছে (বন্ধ করুন)' : 'অটো ঘন্টা চালু করুন (Activate)'"></span>
                </button>

                <div class="bg-white/10 border border-white/15 rounded-xl px-4 py-2.5 flex items-center gap-3 text-xs">
                    <i class="fa-solid fa-volume-high text-emerald-300"></i>
                    <span class="text-slate-200 font-semibold whitespace-nowrap">ভলিউম</span>
                    <input type="range" min="0.1" max="1" step="0.05" x-model="volume" @input="updateVolume()" class="w-full accent-emerald-400 cursor-pointer">
                    <span class="font-mono text-emerald-200 w-9 text-right" x-text="Math.round(volume * 100) + '%'"></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Manual Instant Ring Panel + Presets Bar -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Manual Instant Ring -->
        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm lg:col-span-2 space-y-3">
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-hand-pointer text-emerald-600"></i>
                    <span>তাৎক্ষণিক ম্যানুয়াল ঘন্টা (Manual Instant Bell)</span>
                </h3>
                <span class="text-[11px] text-slate-500">ক্লিক করলেই তাৎক্ষণিক শব্দ বাজবে</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs">
                <button type="button" @click="manualRing('সাধারণ ঘন্টা (১ বার)', 1, 'classic_bell')" class="p-3 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold transition flex flex-col items-center gap-1.5">
                    <i class="fa-solid fa-bell text-lg"></i>
                    <span>১টি ঘন্টা (ক্লাস)</span>
                </button>

                <button type="button" @click="manualRing('টিফিন / বিরতির ঘন্টা (২ বার)', 2, 'melody')" class="p-3 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold transition flex flex-col items-center gap-1.5">
                    <i class="fa-solid fa-mug-hot text-lg"></i>
                    <span>২টি ঘন্টা (বিরতি)</span>
                </button>

                <button type="button" @click="manualRing('ছুটির ঘন্টা (৩ বার)', 3, 'gong')" class="p-3 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 font-bold transition flex flex-col items-center gap-1.5">
                    <i class="fa-solid fa-door-open text-lg"></i>
                    <span>৩টি ঘন্টা (ছুটি)</span>
                </button>

                <button type="button" @click="manualRing('জরুরি সতর্কতা ঘন্টা', 4, 'digital_chime')" class="p-3 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-200 font-bold transition flex flex-col items-center gap-1.5">
                    <i class="fa-solid fa-triangle-exclamation text-lg"></i>
                    <span>জরুরি সতর্কতা</span>
                </button>
            </div>
        </div>

        <!-- Quick Presets & Routine Import -->
        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm lg:col-span-1 space-y-3">
            <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-wand-magic-sparkles text-indigo-600"></i>
                <span>দ্রুত সময়সূচি সেটআপ</span>
            </h3>

            <div class="space-y-2 text-xs">
                <form action="{{ route('institution.auto-bell.preset') }}" method="POST">
                    @csrf
                    <input type="hidden" name="preset" value="day_school">
                    <button type="submit" class="w-full px-3.5 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 font-bold transition flex items-center justify-between">
                        <span>ডে শিফট আদর্শ সময়সূচি (৯:০০ - ৩:১৫)</span>
                        <i class="fa-solid fa-plus"></i>
                    </button>
                </form>

                <form action="{{ route('institution.auto-bell.preset') }}" method="POST">
                    @csrf
                    <input type="hidden" name="preset" value="morning_school">
                    <button type="submit" class="w-full px-3.5 py-2 rounded-xl bg-teal-50 hover:bg-teal-100 text-teal-800 border border-teal-200 font-bold transition flex items-center justify-between">
                        <span>মর্নিং শিফট সময়সূচি (৭:৩০ - ১২:০০)</span>
                        <i class="fa-solid fa-plus"></i>
                    </button>
                </form>

                <form action="{{ route('institution.auto-bell.import-routine') }}" method="POST">
                    @csrf
                    <button type="submit" class="w-full px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold transition flex items-center justify-between {{ ! $hasRoutines ? 'opacity-70' : '' }}">
                        <span>ক্লাস রুটিন থেকে সময় ইম্পোর্ট করুন</span>
                        <i class="fa-solid fa-file-import"></i>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Stats Summary -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
            <div class="text-xs text-slate-500 font-semibold">মোট নির্ধারিত ঘন্টা</div>
            <div class="text-2xl font-extrabold text-slate-900 font-mono mt-1">{{ $bellStats['total'] }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
            <div class="text-xs text-slate-500 font-semibold">সক্রিয় ঘন্টা</div>
            <div class="text-2xl font-extrabold text-emerald-600 font-mono mt-1">{{ $bellStats['active'] }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
            <div class="text-xs text-slate-500 font-semibold">বিরতি ও নামাজ</div>
            <div class="text-2xl font-extrabold text-amber-600 font-mono mt-1">{{ $bellStats['breaks'] }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
            <div class="text-xs text-slate-500 font-semibold">বন্ধ / নিষ্ক্রিয়</div>
            <div class="text-2xl font-extrabold text-slate-500 font-mono mt-1">{{ $bellStats['inactive'] }}</div>
        </div>
    </div>

    <!-- Main Form & Schedule Table -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Add New Bell Form -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm lg:col-span-1 self-start">
            <h3 class="text-base font-bold text-slate-900 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-clock text-emerald-600"></i>
                <span>নতুন ঘন্টার সময় যুক্ত করুন</span>
            </h3>

            <form action="{{ route('institution.auto-bell.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">ঘন্টার শিরোনাম *</label>
                    <input type="text" name="title" value="{{ old('title') }}" required placeholder="যেমন: ১ম ঘন্টা শুরু / টিফিন বিরতি" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:outline-none focus:border-emerald-500">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">সময় (Time) *</label>
                        <input type="time" name="bell_time" value="{{ old('bell_time', '09:00') }}" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500 font-mono font-bold">
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">ঘন্টার ধরন *</label>
                        <select name="bell_type" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500 font-medium">
                            @foreach($bellTypeMeta as $typeKey => $meta)
                            <option value="{{ $typeKey }}" {{ old('bell_type', 'period_start') === $typeKey ? 'selected' : '' }}>{{ $meta['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">শিফট *</label>
                        <select name="shift" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                            <option value="day" {{ old('shift', 'day') === 'day' ? 'selected' : '' }}>ডে শিফট</option>
                            <option value="morning" {{ old('shift') === 'morning' ? 'selected' : '' }}>মর্নিং শিফট</option>
                            <option value="all" {{ old('shift') === 'all' ? 'selected' : '' }}>সকল শিফট</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-700 font-semibold mb-1">কতবার বাজবে?</label>
                        <select name="ring_count" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500 font-mono">
                            <option value="1" {{ old('ring_count', 1) == 1 ? 'selected' : '' }}>১ বার (সাধারণ)</option>
                            <option value="2" {{ old('ring_count') == 2 ? 'selected' : '' }}>২ বার (বিরতি)</option>
                            <option value="3" {{ old('ring_count') == 3 ? 'selected' : '' }}>৩ বার (ছুটি)</option>
                            <option value="4" {{ old('ring_count') == 4 ? 'selected' : '' }}>৪ বার (সতর্কতা)</option>
                            <option value="5" {{ old('ring_count') == 5 ? 'selected' : '' }}>৫ বার (জরুরি)</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1">ঘন্টার সাউন্ড / টোন *</label>
                    <select name="sound_tone" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                        @foreach($toneLabels as $toneKey => $toneLabel)
                        <option value="{{ $toneKey }}" {{ old('sound_tone', 'classic_bell') === $toneKey ? 'selected' : '' }}>{{ $toneLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-slate-700 font-semibold mb-1.5">সক্রিয় দিনসমূহ</label>
                    <div class="grid grid-cols-4 gap-1.5">
                        @foreach($dayOptions as $dayEn => $dayBn)
                        @php
                            $defaultChecked = $dayEn !== 'Friday';
                            $checked = old('days') ? in_array($dayEn, old('days'), true) : $defaultChecked;
                        @endphp
                        <label class="flex items-center gap-1.5 px-2 py-1.5 rounded-lg border border-slate-200 bg-slate-50 cursor-pointer hover:bg-emerald-50">
                            <input type="checkbox" name="days[]" value="{{ $dayEn }}" {{ $checked ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                            <span class="font-medium text-slate-700">{{ $dayBn }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>

                <div class="space-y-2 pt-1">
                    <label class="flex items-center gap-2.5 p-2.5 bg-indigo-50 rounded-xl border border-indigo-200 cursor-pointer">
                        <input type="checkbox" name="voice_announcement" value="1" {{ old('voice_announcement') ? 'checked' : '' }} class="rounded border-slate-300 text-indigo-600 focus:ring-0">
                        <span class="font-bold text-indigo-900">ঘন্টার সাথে ভয়েস ঘোষণা (Voice TTS)</span>
                    </label>

                    <label class="flex items-center gap-2.5 p-2.5 bg-emerald-50 rounded-xl border border-emerald-200 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-emerald-600 focus:ring-0">
                        <span class="font-bold text-emerald-900">সংরক্ষণের সাথে সাথে সক্রিয় রাখুন</span>
                    </label>
                </div>

                <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-3 rounded-xl transition shadow-md shadow-emerald-600/20 flex items-center justify-center gap-2">
                    <i class="fa-solid fa-plus-circle"></i>
                    <span>সময়সূচি সংরক্ষণ করুন</span>
                </button>
            </form>
        </div>

        <!-- Bell Schedule List & Live Ring Log -->
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <i class="fa-solid fa-bell text-emerald-600"></i>
                        <span>অটো ঘন্টার সময়সূচি তালিকা</span>
                    </h3>

                    <div class="inline-flex p-1 bg-slate-100 rounded-xl border border-slate-200 text-xs gap-1">
                        <a href="{{ route('institution.auto-bell', ['shift' => 'all']) }}" class="px-3 py-1 rounded-lg font-bold transition {{ $selectedShift === 'all' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">সকল</a>
                        <a href="{{ route('institution.auto-bell', ['shift' => 'day']) }}" class="px-3 py-1 rounded-lg font-bold transition {{ $selectedShift === 'day' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">ডে শিফট</a>
                        <a href="{{ route('institution.auto-bell', ['shift' => 'morning']) }}" class="px-3 py-1 rounded-lg font-bold transition {{ $selectedShift === 'morning' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">মর্নিং শিফট</a>
                    </div>
                </div>

                <div class="space-y-2.5">
                    @forelse($bellSchedules as $bell)
                    @php
                        $meta = $bellTypeMeta[$bell->bell_type] ?? $bellTypeMeta['custom'];
                        $formattedTime = \Carbon\Carbon::createFromFormat('H:i', $bell->bell_time)->format('h:i A');
                    @endphp
                    <div class="p-3.5 rounded-2xl border {{ $bell->is_active ? 'border-slate-200 bg-slate-50/70 hover:bg-white' : 'border-slate-200/70 bg-slate-100/60 opacity-70' }} transition flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-start sm:items-center gap-3.5">
                            <div class="px-3 py-2 rounded-xl bg-slate-900 text-white font-mono font-extrabold text-sm shrink-0 text-center min-w-[84px]">
                                {{ $formattedTime }}
                            </div>

                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold text-slate-900 text-sm">{{ $bell->title }}</span>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ $meta['badge'] }}">
                                        <i class="fa-solid {{ $meta['icon'] }} mr-1"></i>{{ $meta['label'] }}
                                    </span>
                                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-slate-200 text-slate-700">
                                        {{ $shiftLabels[$bell->shift] ?? 'সকল শিফট' }}
                                    </span>
                                </div>

                                <div class="flex flex-wrap items-center gap-3 text-[11px] text-slate-500">
                                    <span><i class="fa-solid fa-music text-slate-400 mr-1"></i>{{ $toneLabels[$bell->sound_tone] ?? $bell->sound_tone }}</span>
                                    <span class="font-mono"><i class="fa-solid fa-repeat text-slate-400 mr-1"></i>{{ $bell->ring_count }} বার</span>
                                    @if($bell->voice_announcement)
                                    <span class="text-indigo-600 font-semibold"><i class="fa-solid fa-microphone mr-1"></i>ভয়েস চালু</span>
                                    @endif
                                    <span>
                                        @php
                                            $activeDays = collect($bell->days ?? [])->map(fn ($d) => $dayOptions[$d] ?? $d)->implode(', ');
                                        @endphp
                                        <i class="fa-regular fa-calendar text-slate-400 mr-1"></i>{{ $activeDays ?: 'প্রতিদিন' }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 self-end sm:self-center shrink-0 text-xs">
                            <button type="button"
                                    @click='ringBell(@js([
                                        "title" => $bell->title,
                                        "ring_count" => $bell->ring_count,
                                        "sound_tone" => $bell->sound_tone,
                                        "voice_announcement" => (bool) $bell->voice_announcement,
                                    ]), true)'
                                    class="px-2.5 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-bold transition"
                                    title="সাউন্ড টেস্ট করুন">
                                <i class="fa-solid fa-volume-high mr-1"></i>টেস্ট
                            </button>

                            <form action="{{ route('institution.auto-bell.toggle', $bell->id) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="px-2.5 py-1.5 rounded-xl font-bold transition {{ $bell->is_active ? 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200' : 'bg-slate-200 hover:bg-slate-300 text-slate-700' }}">
                                    <i class="fa-solid {{ $bell->is_active ? 'fa-toggle-on' : 'fa-toggle-off' }} mr-1"></i>
                                    {{ $bell->is_active ? 'চালু' : 'বন্ধ' }}
                                </button>
                            </form>

                            <form action="{{ route('institution.auto-bell.destroy', $bell->id) }}" method="POST" onsubmit="return confirm('এই ঘন্টার সময়সূচি মুছে ফেলতে চান?');" class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold transition" title="মুছে ফেলুন">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                    @empty
                    <div class="text-center py-12 text-slate-400 text-xs space-y-2 border border-dashed border-slate-200 rounded-2xl">
                        <i class="fa-solid fa-bell-slash text-3xl text-slate-300"></i>
                        <div class="font-semibold text-slate-500">এখনো কোনো অটো ঘন্টার সময়সূচি যুক্ত করা হয়নি</div>
                        <div>উপরের "দ্রুত সময়সূচি সেটআপ" বাটন থেকে এক-ক্লিকে লোড করুন অথবা বাম পাশের ফর্ম থেকে নতুন সময় যোগ করুন।</div>
                    </div>
                    @endforelse
                </div>
            </div>

            <!-- Today's Session Ring Log -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                <div class="flex items-center justify-between">
                    <h4 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i class="fa-solid fa-clock-rotate-left text-indigo-600"></i>
                        <span>সেশন রিং লগ (Ring History)</span>
                    </h4>
                    <span class="text-[11px] text-slate-400">এই ব্রাউজার সেশনে বাজানো ঘন্টা</span>
                </div>

                <template x-if="ringLog.length === 0">
                    <div class="text-xs text-slate-400 py-3 text-center border border-dashed border-slate-200 rounded-xl">
                        এই সেশনে এখনো কোনো ঘন্টা বাজানো হয়নি।
                    </div>
                </template>

                <div class="divide-y divide-slate-100" x-show="ringLog.length > 0">
                    <template x-for="(log, idx) in ringLog" :key="idx">
                        <div class="py-2 flex items-center justify-between text-xs">
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                      :class="log.mode === 'অটো' ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800'"
                                      x-text="log.mode"></span>
                                <span class="font-semibold text-slate-800" x-text="log.title"></span>
                                <span class="text-slate-400 font-mono" x-text="'(' + log.count + ' বার)'"></span>
                            </div>
                            <span class="font-mono text-slate-500" x-text="log.time"></span>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
