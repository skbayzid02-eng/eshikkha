<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>৪০৩ — প্রবেশাধিকার সংরক্ষিত | ই-শিক্ষা</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-900 text-slate-100 flex items-center justify-center p-6" style="font-family: 'Hind Siliguri', sans-serif;">
    <div class="max-w-md w-full bg-slate-950 border border-slate-800 rounded-3xl p-8 text-center shadow-2xl space-y-5">
        <div class="mx-auto w-16 h-16 rounded-2xl bg-rose-500/15 border border-rose-500/30 text-rose-400 flex items-center justify-center text-2xl">
            <i class="fa-solid fa-lock"></i>
        </div>

        <div>
            <div class="text-xs font-mono uppercase tracking-widest text-rose-400 font-bold mb-1">HTTP 403 • Forbidden</div>
            <h1 class="text-xl font-extrabold text-white">প্রবেশাধিকার সংরক্ষিত</h1>
            <p class="text-sm text-slate-300 mt-2 leading-relaxed">
                {{ (isset($exception) && trim($exception->getMessage()) !== '') ? $exception->getMessage() : 'আপনার এই পেজে প্রবেশ করার অনুমতি নেই।' }}
            </p>
        </div>

        <div class="flex flex-col gap-2.5 pt-2">
            @if(auth()->check() && (auth()->user()->isPlatformAdmin() || in_array(auth()->user()->role, ['institution_admin', 'teacher'], true)))
            <a href="{{ route('institution.dashboard') }}" class="w-full py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm flex items-center justify-center gap-2 transition">
                <i class="fa-solid fa-school"></i>
                <span>প্রতিষ্ঠান প্যানেলে ফিরে যান</span>
            </a>
            @else
            <a href="{{ route('home') }}" class="w-full py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm flex items-center justify-center gap-2 transition">
                <i class="fa-solid fa-house"></i>
                <span>মূল পেজে ফিরে যান</span>
            </a>
            @endif
        </div>
    </div>
</body>
</html>
