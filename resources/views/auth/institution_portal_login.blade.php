@extends('layouts.app')

@section('title', 'শিক্ষা প্রতিষ্ঠান প্যানেল | লগইন')

@section('content')
<div class="min-h-screen bg-slate-900 flex flex-col justify-center py-12 sm:px-6 lg:px-8 relative overflow-hidden">
    <div class="absolute -top-40 -right-40 w-96 h-96 rounded-full bg-emerald-600/10 blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-40 -left-40 w-96 h-96 rounded-full bg-teal-600/10 blur-3xl pointer-events-none"></div>

    <div class="sm:mx-auto sm:w-full sm:max-w-md text-center z-10 px-4">
        <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white shadow-lg shadow-emerald-500/25 mb-4">
            <i class="fa-solid fa-building-columns text-2xl"></i>
        </div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight">শিক্ষা প্রতিষ্ঠান প্যানেল</h1>
        <p class="mt-1.5 text-xs text-slate-400">সুপার অ্যাডমিন প্রদত্ত স্কুল কোড, ইউজারনেম ও পাসওয়ার্ড দিয়ে প্রবেশ করুন</p>
    </div>

    <div class="mt-8 sm:mx-auto sm:w-full sm:max-w-md z-10 px-4 sm:px-0">
        <div class="bg-slate-950 border border-slate-800 py-8 px-6 shadow-2xl rounded-3xl sm:px-9" x-data="{ showPassword: false }">
            @if($invalidLink)
                <div class="text-center space-y-4 py-4">
                    <div class="mx-auto w-14 h-14 rounded-full bg-rose-500/15 border border-rose-500/30 text-rose-400 flex items-center justify-center text-2xl">
                        <i class="fa-solid fa-lock"></i>
                    </div>
                    <h2 class="text-lg font-bold text-white">অ্যাক্সেস লিংক বৈধ নয়</h2>
                    <p class="text-xs text-slate-400 leading-relaxed">
                        এই শিক্ষা প্রতিষ্ঠান প্যানেলের লিংকটি সঠিক নয়, মেয়াদোত্তীর্ণ অথবা সুপার অ্যাডমিন কর্তৃক স্থগিত করা হয়েছে। অনুগ্রহ করে সুপার অ্যাডমিনের সাথে যোগাযোগ করুন।
                    </p>
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold transition">
                        <i class="fa-solid fa-arrow-left"></i> মূল ওয়েবসাইটে ফিরে যান
                    </a>
                </div>
            @else
                @if($errors->any())
                    <div class="mb-5 bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs p-3.5 rounded-xl flex items-start gap-2">
                        <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                <form class="space-y-5" action="{{ route('manage.login.post', ['token' => $portalToken]) }}" method="POST">
                    @csrf

                    <div>
                        <label for="school_code" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">
                            School code (প্রতিষ্ঠান কোড)
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500 text-sm">
                                <i class="fa-solid fa-hashtag"></i>
                            </div>
                            <input
                                id="school_code"
                                name="school_code"
                                type="text"
                                value="{{ old('school_code') }}"
                                required
                                autofocus
                                placeholder="যেমন: 1164"
                                class="w-full bg-slate-900 border border-slate-700 text-white text-sm font-mono rounded-xl pl-10 pr-4 py-3 focus:outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 placeholder-slate-500"
                            >
                        </div>
                    </div>

                    <div>
                        <label for="email" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">
                            Username (ইমেইল)
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500 text-sm">
                                <i class="fa-regular fa-envelope"></i>
                            </div>
                            <input
                                id="email"
                                name="email"
                                type="email"
                                value="{{ old('email') }}"
                                required
                                autocomplete="username"
                                placeholder="info@institution.edu.bd"
                                class="w-full bg-slate-900 border border-slate-700 text-white text-sm rounded-xl pl-10 pr-4 py-3 focus:outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 placeholder-slate-500"
                            >
                        </div>
                    </div>

                    <div>
                        <label for="password" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">
                            Password (পাসওয়ার্ড)
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500 text-sm">
                                <i class="fa-solid fa-lock"></i>
                            </div>
                            <input
                                id="password"
                                name="password"
                                :type="showPassword ? 'text' : 'password'"
                                required
                                autocomplete="current-password"
                                placeholder="পাসওয়ার্ড লিখুন"
                                class="w-full bg-slate-900 border border-slate-700 text-white text-sm rounded-xl pl-10 pr-11 py-3 focus:outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 placeholder-slate-500"
                            >
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-200"
                            >
                                <i class="fa-regular" :class="showPassword ? 'fa-eye-slash' : 'fa-eye'"></i>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center justify-between text-xs">
                        <label class="flex items-center gap-2 text-slate-400 cursor-pointer">
                            <input type="checkbox" name="remember" class="rounded bg-slate-900 border-slate-700 text-emerald-600 focus:ring-0">
                            <span>মনে রাখুন</span>
                        </label>
                    </div>

                    <button
                        type="submit"
                        class="w-full flex justify-center items-center gap-2 py-3.5 px-4 rounded-xl shadow-lg shadow-emerald-600/30 text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-500 transition focus:outline-none"
                    >
                        <i class="fa-solid fa-arrow-right-to-bracket"></i>
                        <span>শিক্ষা প্রতিষ্ঠান প্যানেলে প্রবেশ করুন</span>
                    </button>
                </form>

                <div class="mt-6 pt-5 border-t border-slate-800 text-center">
                    <a href="{{ route('home') }}" class="text-xs text-slate-400 hover:text-white transition">
                        <i class="fa-solid fa-arrow-left mr-1"></i> মূল ওয়েবসাইটে ফিরে যান
                    </a>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
