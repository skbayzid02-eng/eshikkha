<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Super Admin Secure Login | ই-শিক্ষা বাংলাদেশ</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.3/dist/cdn.min.js"></script>
    <style>
        body { font-family: 'Hind Siliguri', 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 antialiased flex items-center justify-center p-4 relative overflow-hidden">
    <div class="absolute -top-40 -right-40 w-96 h-96 rounded-full bg-emerald-600/10 blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-40 -left-40 w-96 h-96 rounded-full bg-cyan-600/10 blur-3xl pointer-events-none"></div>

    <div class="w-full max-w-md z-10 space-y-6">
        <!-- Brand Header -->
        <div class="text-center">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-400 flex items-center justify-center text-white shadow-xl shadow-emerald-500/20 mb-4">
                <i class="fa-solid fa-shield-halved text-2xl"></i>
            </div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-[11px] font-semibold mb-2">
                <i class="fa-solid fa-lock"></i>
                <span>Protected Command Center Access</span>
            </div>
            <h1 class="text-2xl font-extrabold text-white tracking-tight">Super Admin নিরাপদ লগইন</h1>
            <p class="text-xs text-slate-400 mt-1">শুধুমাত্র অনুমোদিত Super Admin, Platform Admin ও নির্ধারিত কর্মীদের জন্য</p>
        </div>

        <!-- Login Card -->
        <div class="bg-slate-900/90 border border-slate-800 rounded-3xl p-7 shadow-2xl backdrop-blur" x-data="{ showPassword: false }">
            @if(session('success'))
            <div class="mb-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-xs text-emerald-300 flex items-center gap-2">
                <i class="fa-solid fa-circle-check"></i>
                <span>{{ session('success') }}</span>
            </div>
            @endif

            @if($errors->any())
            <div class="mb-4 rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-300 flex items-start gap-2">
                <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
                <span>{{ $errors->first() }}</span>
            </div>
            @endif

            <form method="POST" action="{{ route('super-admin.login.post') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="email" class="block text-xs font-semibold text-slate-300 mb-1.5">অ্যাডমিন ইমেইল *</label>
                    <div class="relative">
                        <i class="fa-regular fa-envelope text-slate-500 text-sm absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="{{ old('email') }}"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="admin@eshikkha.com"
                            class="w-full bg-slate-950 border border-slate-700 text-white text-sm rounded-xl pl-10 pr-4 py-3 focus:outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 placeholder-slate-600"
                        >
                    </div>
                </div>

                <div>
                    <label for="password" class="block text-xs font-semibold text-slate-300 mb-1.5">পাসওয়ার্ড *</label>
                    <div class="relative">
                        <i class="fa-solid fa-key text-slate-500 text-sm absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                        <input
                            id="password"
                            name="password"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            autocomplete="current-password"
                            placeholder="••••••••••••"
                            class="w-full bg-slate-950 border border-slate-700 text-white text-sm rounded-xl pl-10 pr-11 py-3 focus:outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 placeholder-slate-600"
                        >
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-200 text-xs cursor-pointer"
                            title="পাসওয়ার্ড দেখুন/লুকান"
                        >
                            <i class="fa-regular" :class="showPassword ? 'fa-eye-slash' : 'fa-eye'"></i>
                        </button>
                    </div>
                </div>

                <label class="flex items-center gap-2 text-xs text-slate-400 cursor-pointer">
                    <input type="checkbox" name="remember" value="1" class="rounded bg-slate-950 border-slate-700 text-emerald-600">
                    <span>এই ডিভাইসে সেশন মনে রাখুন</span>
                </label>

                <button
                    type="submit"
                    class="w-full py-3.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm shadow-lg shadow-emerald-600/25 transition flex items-center justify-center gap-2 cursor-pointer"
                >
                    <i class="fa-solid fa-right-to-bracket"></i>
                    <span>নিরাপদ প্রবেশ করুন</span>
                </button>
            </form>

            <!-- Security Protections Notice -->
            <div class="mt-6 pt-5 border-t border-slate-800 grid grid-cols-2 gap-2 text-[10px] text-slate-400">
                <div class="flex items-center gap-1.5">
                    <i class="fa-solid fa-shield-check text-emerald-400"></i>
                    <span>Guest Access Blocked</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <i class="fa-solid fa-gauge-high text-amber-400"></i>
                    <span>Brute-Force Protected</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <i class="fa-solid fa-user-lock text-sky-400"></i>
                    <span>Role &amp; RBAC Enforced</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <i class="fa-solid fa-clock-rotate-left text-violet-400"></i>
                    <span>Security Audit Logged</span>
                </div>
            </div>
        </div>

        <div class="text-center text-xs text-slate-500">
            <a href="{{ route('home') }}" class="hover:text-slate-300 transition">
                <i class="fa-solid fa-arrow-left mr-1"></i> মূল ওয়েবসাইটে ফিরে যান
            </a>
        </div>
    </div>
</body>
</html>
