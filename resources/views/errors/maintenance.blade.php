<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $setting->maintenance_title }} | {{ $setting->platform_name_bn }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: 'Hind Siliguri', sans-serif; }</style>
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-6">
    <div class="max-w-lg w-full bg-slate-900 border border-amber-500/30 rounded-3xl p-8 text-center shadow-2xl space-y-5">
        <div class="w-16 h-16 mx-auto rounded-2xl bg-amber-500/15 border border-amber-500/30 flex items-center justify-center text-amber-400 text-3xl">
            <i class="fa-solid fa-screwdriver-wrench"></i>
        </div>
        <div>
            <div class="text-xs font-bold uppercase tracking-wider text-amber-400 mb-1">{{ $setting->platform_name_bn }}</div>
            <h1 class="text-2xl font-bold text-white">{{ $setting->maintenance_title }}</h1>
            <p class="text-sm text-slate-300 mt-3 leading-relaxed">
                {{ $setting->maintenance_message ?: 'আরও উন্নত সেবার জন্য সিস্টেম রক্ষণাবেক্ষণ চলছে। অনুগ্রহ করে কিছুক্ষণ পর আবার চেষ্টা করুন।' }}
            </p>
        </div>

        @if($setting->maintenance_ends_at)
        <div class="bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs text-slate-300">
            সম্ভাব্য শেষ হওয়ার সময়: <strong class="font-mono text-amber-300">{{ $setting->maintenance_ends_at->format('d M Y, h:i A') }}</strong>
        </div>
        @endif

        <div class="pt-3 border-t border-slate-800 text-xs text-slate-400 space-y-1">
            <div>জরুরি সহায়তা: <span class="font-mono text-emerald-400">{{ $setting->support_phone }}</span> • {{ $setting->support_email }}</div>
            <div>{{ $setting->helpline_hours }}</div>
        </div>
    </div>
</body>
</html>
