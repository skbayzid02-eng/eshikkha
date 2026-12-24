@extends('layouts.institution')

@section('page_title', 'সিলেবাস অগ্রগতি (Syllabus Progress)')

@section('content')
<div class="space-y-6">
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-slate-900">সিলেবাস অগ্রগতি রিপোর্ট</h1>
                <p class="text-sm text-slate-500 mt-1">শ্রেণি ও বিষয়ভিত্তিক সিলেবাস সম্পন্ন হওয়ার প্রকৃত হিসাব</p>
            </div>
            <form method="GET" action="{{ route('institution.syllabus-progress') }}" class="flex flex-wrap items-center gap-2">
                <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                    <option value="">সকল শ্রেণি</option>
                    @foreach($classes as $cls)
                        <option value="{{ $cls->id }}" @selected((string)$selectedClassId === (string)$cls->id)>{{ $cls->name }}</option>
                    @endforeach
                </select>
                <select name="status" class="rounded-lg border-slate-300 text-sm">
                    <option value="">সকল অবস্থা</option>
                    <option value="completed" @selected($selectedStatus === 'completed')>সম্পন্ন (Completed)</option>
                    <option value="in_progress" @selected($selectedStatus === 'in_progress')>চলমান (In Progress)</option>
                    <option value="pending" @selected($selectedStatus === 'pending')>বাকি (Pending)</option>
                </select>
                <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-700">
                    ফিল্টার
                </button>
            </form>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-6">
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200">
                <div class="text-xs font-semibold text-emerald-700">সামগ্রিক অগ্রগতি</div>
                <div class="text-2xl font-extrabold text-emerald-900 mt-1">{{ $summary['completion_percentage'] }}%</div>
            </div>
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">মোট অধ্যায়</div>
                <div class="text-2xl font-extrabold text-slate-900 mt-1">{{ $summary['total'] }}</div>
            </div>
            <div class="p-4 rounded-xl bg-blue-50 border border-blue-200">
                <div class="text-xs font-semibold text-blue-700">সম্পন্ন / চলমান</div>
                <div class="text-2xl font-extrabold text-blue-900 mt-1">{{ $summary['completed'] }} / {{ $summary['in_progress'] }}</div>
            </div>
            <div class="p-4 rounded-xl bg-amber-50 border border-amber-200">
                <div class="text-xs font-semibold text-amber-700">বাকি অধ্যায়</div>
                <div class="text-2xl font-extrabold text-amber-900 mt-1">{{ $summary['pending'] }}</div>
            </div>
        </div>
    </div>

    @if(!empty($summary['by_class_subject']))
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
        <h2 class="text-base font-bold text-slate-900 mb-4">শ্রেণি ও বিষয়ভিত্তিক অগ্রগতি</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($summary['by_class_subject'] as $group)
                <div class="p-4 rounded-xl border border-slate-200 bg-slate-50">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-800 text-sm">{{ $group['class_name'] }} • {{ $group['subject'] }}</span>
                        <span class="text-sm font-extrabold text-emerald-700">{{ $group['completion_percentage'] }}%</span>
                    </div>
                    <div class="w-full bg-slate-200 rounded-full h-2 mt-2">
                        <div class="bg-emerald-600 h-2 rounded-full" style="width: {{ $group['completion_percentage'] }}%"></div>
                    </div>
                    <div class="text-xs text-slate-600 mt-2">
                        সম্পন্ন: {{ $group['completed'] }} • চলমান: {{ $group['in_progress'] }} • বাকি: {{ $group['pending'] }}
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif

    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200">
            <h2 class="text-base font-bold text-slate-900">অধ্যায় তালিকা</h2>
        </div>
        @if($chapters->isEmpty())
            <div class="p-8 text-center text-sm text-slate-500">
                এখনও কোনো সিলেবাস অধ্যায় যুক্ত করা হয়নি।
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">শ্রেণি</th>
                            <th class="px-4 py-3 text-left font-semibold">বিষয়</th>
                            <th class="px-4 py-3 text-left font-semibold">অধ্যায়</th>
                            <th class="px-4 py-3 text-left font-semibold">শিক্ষক</th>
                            <th class="px-4 py-3 text-left font-semibold">অবস্থা</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($chapters as $ch)
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800">{{ $ch->academicClass?->name ?? 'সকল শ্রেণি' }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $ch->subject_name }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ $ch->chapter_title }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $ch->teacher?->name ?? $ch->creator?->name ?? '-' }}</td>
                                <td class="px-4 py-3">
                                    @if($ch->status === 'completed')
                                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">সম্পন্ন</span>
                                    @elseif($ch->status === 'in_progress')
                                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">চলমান</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">বাকি</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
