@extends('layouts.institution')

@section('page_title', 'গ্রন্থাগার ব্যবস্থাপনা (Library Management)')

@section('content')
@php
    $fineBadgeMap = [
        'none' => 'bg-slate-100 text-slate-600 border-slate-200',
        'unpaid' => 'bg-rose-50 text-rose-700 border-rose-200',
        'paid' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'waived' => 'bg-amber-50 text-amber-700 border-amber-200',
    ];
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    categoryModal: false,
    bookModal: false,
    issueModal: false,
    returnModal: false,

    issueBookId: '',
    returnAction: '',
    returnBookTitle: '',
    returnStudentName: '',
    returnDueDate: '',
    returnDate: '{{ now()->toDateString() }}',
    returnDailyRate: 5,

    openIssueModal(bookId = '') {
        this.issueBookId = bookId ? String(bookId) : '';
        this.issueModal = true;
    },

    openReturnModal(data) {
        this.returnAction = data.returnUrl;
        this.returnBookTitle = data.bookTitle;
        this.returnStudentName = data.studentName;
        this.returnDueDate = data.dueDate;
        this.returnDate = '{{ now()->toDateString() }}';
        this.returnDailyRate = Number(data.dailyRate || 0);
        this.returnModal = true;
    },

    get calculatedLateDays() {
        if (!this.returnDueDate || !this.returnDate) return 0;
        const d = new Date(this.returnDueDate);
        const r = new Date(this.returnDate);
        if (isNaN(d) || isNaN(r) || r <= d) return 0;
        return Math.floor((r - d) / (1000 * 60 * 60 * 24));
    },

    get calculatedFine() {
        return this.calculatedLateDays * this.returnDailyRate;
    },

    matchesSearch(text) {
        const q = this.searchQuery.trim().toLowerCase();
        if (!q) return true;
        return String(text || '').toLowerCase().includes(q);
    }
}">

    @if(session('error'))
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm font-semibold flex items-center gap-2.5">
        <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm">
        <div class="font-bold mb-1"><i class="fa-solid fa-circle-exclamation mr-1"></i>দয়া করে নিচের তথ্যগুলো সঠিকভাবে পূরণ করুন:</div>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- ============================================================== -->
    <!-- TOP HEADER & QUICK ACTIONS                                     -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-indigo-600 to-violet-600 text-white flex items-center justify-center text-xl shadow-md shadow-indigo-500/20 shrink-0">
                <i class="fa-solid fa-book-bookmark"></i>
            </div>
            <div>
                <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">গ্রন্থাগার ব্যবস্থাপনা (Library Management)</h2>
                <p class="text-xs text-slate-500 mt-0.5">বইয়ের তালিকা ও স্টক, বইয়ের ক্যাটাগরি, শিক্ষার্থীকে বই প্রদান, বই ফেরত নেওয়া এবং দেরিতে ফেরত দিলে জরিমানার হিসাব</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="openIssueModal()"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-hand-holding-hand text-xs"></i>
                <span>+ শিক্ষার্থীকে বই প্রদান</span>
            </button>

            <button type="button" @click="bookModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-book-medical text-xs"></i>
                <span>+ নতুন বই</span>
            </button>

            <button type="button" @click="categoryModal = true"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-violet-600 hover:bg-violet-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-folder-plus text-xs"></i>
                <span>+ ক্যাটাগরি</span>
            </button>

            <a href="{{ route('institution.library.print', ['mode' => 'catalog']) }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>তালিকা প্রিন্ট</span>
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- KPI SUMMARY CARDS                                              -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>মোট বই ও কপি</span>
                <i class="fa-solid fa-books text-indigo-600"></i>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-1.5">{{ $stats['total_titles'] }} <span class="text-xs font-semibold text-slate-400">শিরোনাম</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট কপি: <strong>{{ $stats['total_copies'] }}</strong> &bull; স্টকে: <strong class="text-emerald-700">{{ $stats['available_copies'] }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>প্রদানকৃত ও মেয়াদোত্তীর্ণ</span>
                <i class="fa-solid fa-book-open-reader text-amber-600"></i>
            </div>
            <div class="text-2xl font-black text-indigo-700 mt-1.5">{{ $stats['active_issued'] }} <span class="text-xs font-semibold text-rose-600">({{ $stats['overdue_count'] }} দেরি)</span></div>
            <div class="text-[11px] text-slate-500 mt-1">বইয়ের ক্যাটাগরি: <strong>{{ $stats['total_categories'] }}</strong> টি</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>বিলম্ব জরিমানা আদায়</span>
                <i class="fa-solid fa-bangladeshi-taka-sign text-emerald-600"></i>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-1.5">৳{{ number_format($stats['fine_collected'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">স্বয়ংক্রিয়ভাবে আয় লেজারে যুক্ত</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>বকেয়া / সম্ভাব্য জরিমানা</span>
                <i class="fa-solid fa-clock-rotate-left text-rose-600"></i>
            </div>
            <div class="text-2xl font-black text-rose-600 mt-1.5">৳{{ number_format($stats['fine_due'], 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">দেরিতে ফেরত ও মেয়াদোত্তীর্ণ বই</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- NAVIGATION TABS & SEARCH                                       -->
    <!-- ============================================================== -->
    <div class="bg-white rounded-2xl border border-slate-200 p-2 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="activeTab = 'books'"
                    :class="activeTab === 'books' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-book"></i>
                <span>বইয়ের তালিকা ({{ $books->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'issues'"
                    :class="activeTab === 'issues' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-right-left"></i>
                <span>বই প্রদান ও ফেরত ({{ $issues->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'fines'"
                    :class="activeTab === 'fines' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-coins"></i>
                <span>জরিমানার হিসাব ({{ $fineIssues->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'categories'"
                    :class="activeTab === 'categories' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-tags"></i>
                <span>বইয়ের ক্যাটাগরি ({{ $categories->count() }})</span>
            </button>
        </div>

        <div class="relative w-full lg:w-64">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
            <input type="text" x-model="searchQuery" placeholder="বই, লেখক, ISBN বা শিক্ষার্থী খুঁজুন..."
                   class="w-full pl-8 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:border-emerald-500 focus:ring-emerald-500">
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: BOOKS CATALOG (বইয়ের তালিকা)                            -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'books'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">গ্রন্থাগারের বইয়ের তালিকা</h3>
                <p class="text-xs text-slate-500">বইয়ের স্টক, শেলফ লোকেশন ও দৈনিক বিলম্ব জরিমানার হার</p>
            </div>
            <form method="GET" action="{{ route('institution.library') }}" class="flex items-center gap-2 text-xs">
                <input type="hidden" name="tab" value="books">
                <select name="category_id" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2">
                    <option value="">সকল ক্যাটাগরি</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" @selected((string)$filterCategoryId === (string)$cat->id)>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">অ্যাকসেশন ও বইয়ের নাম</th>
                        <th class="px-4 py-3 font-bold">ক্যাটাগরি ও শেলফ</th>
                        <th class="px-4 py-3 font-bold">লেখক ও ISBN</th>
                        <th class="px-4 py-3 font-bold text-center">স্টক (উপলব্ধ / মোট)</th>
                        <th class="px-4 py-3 font-bold text-center">বিলম্ব জরিমানা</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($books as $book)
                    <tr x-show="matchesSearch(@js($book->title.' '.$book->author.' '.$book->isbn.' '.$book->accession_no.' '.($book->category?->name ?? '')))" class="hover:bg-slate-50/80">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $book->title }}</div>
                            <div class="text-[11px] font-mono text-slate-500">{{ $book->accession_no }} @if($book->edition) &bull; {{ $book->edition }} @endif</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-violet-50 text-violet-700 border border-violet-200">{{ $book->category?->name ?? 'সাধারণ' }}</span>
                            @if($book->shelf_no)
                                <div class="text-[11px] text-slate-500 mt-0.5">শেলফ: {{ $book->shelf_no }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-800">{{ $book->author ?? '-' }}</div>
                            <div class="text-[11px] font-mono text-slate-500">{{ $book->isbn ?? 'ISBN নেই' }}</div>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $book->available_copies > 0 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                                {{ $book->available_copies }} / {{ $book->total_copies }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center font-bold text-amber-700">৳{{ number_format((float)$book->daily_fine_rate, 0) }} / দিন</td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                @if($book->available_copies > 0)
                                <button type="button" @click="openIssueModal({{ $book->id }})"
                                        class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold">
                                    প্রদান করুন
                                </button>
                                @endif
                                <form method="POST" action="{{ route('institution.library.books.destroy', $book) }}" onsubmit="return confirm('এই বইটি মুছে ফেলবেন?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg text-rose-600 hover:bg-rose-50 font-bold" title="মুছুন">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">গ্রন্থাগারে এখনো কোনো বই যুক্ত করা হয়নি। উপরের <strong>+ নতুন বই</strong> বাটনে ক্লিক করুন।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: ISSUE & RETURN (বই প্রদান ও ফেরত নেওয়া)                 -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'issues'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">শিক্ষার্থীকে বই প্রদান ও ফেরত রেজিস্টার</h3>
                <p class="text-xs text-slate-500">নির্ধারিত তারিখের পর বই ফেরত নিলে স্বয়ংক্রিয়ভাবে দেরির দিন ও জরিমানা হিসাব হবে</p>
            </div>
            <div class="flex items-center gap-2">
                <form method="GET" action="{{ route('institution.library') }}" class="text-xs">
                    <input type="hidden" name="tab" value="issues">
                    <select name="issue_status" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2">
                        <option value="">সকল অবস্থা</option>
                        <option value="issued" @selected($filterIssueStatus === 'issued')>প্রদানকৃত (চলমান)</option>
                        <option value="overdue" @selected($filterIssueStatus === 'overdue')>মেয়াদোত্তীর্ণ (Overdue)</option>
                        <option value="returned" @selected($filterIssueStatus === 'returned')>ফেরত প্রাপ্ত</option>
                    </select>
                </form>
                <a href="{{ route('institution.library.print', ['mode' => 'issues']) }}" target="_blank" class="px-3 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200">
                    <i class="fa-solid fa-print mr-1"></i>প্রিন্ট
                </a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">ইস্যু নং ও বই</th>
                        <th class="px-4 py-3 font-bold">শিক্ষার্থী ও শ্রেণি</th>
                        <th class="px-4 py-3 font-bold">প্রদান ও শেষ তারিখ</th>
                        <th class="px-4 py-3 font-bold">অবস্থা</th>
                        <th class="px-4 py-3 font-bold">দেরি ও জরিমানা</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($issues as $issue)
                    @php
                        $lateDays = $issue->currentLateDays();
                        $estFine = $issue->estimatedFine();
                    @endphp
                    <tr x-show="matchesSearch(@js($issue->issue_no.' '.($issue->book?->title ?? '').' '.($issue->student?->name ?? '')))" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $issue->book?->title ?? '-' }}</div>
                            <div class="text-[11px] font-mono text-slate-500">{{ $issue->issue_no }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $issue->student?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $issue->student?->academicClass?->name ?? '-' }} (রোল: {{ $issue->student?->roll_number ?? '-' }})</div>
                        </td>
                        <td class="px-4 py-3">
                            <div>প্রদান: <strong>{{ $issue->issue_date?->format('d M Y') }}</strong></div>
                            <div class="text-[11px] {{ $issue->isOverdue() ? 'text-rose-600 font-bold' : 'text-slate-500' }}">শেষ তারিখ: {{ $issue->due_date?->format('d M Y') }}</div>
                            @if($issue->returned_at)
                                <div class="text-[11px] text-emerald-700">ফেরত: {{ $issue->returned_at->format('d M Y') }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $issue->isOverdue() ? 'bg-rose-50 text-rose-700 border-rose-200' : ($issue->status === 'returned' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-sky-50 text-sky-700 border-sky-200') }}">
                                {{ $issue->statusLabel() }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            @if($lateDays > 0)
                                <div class="font-bold text-rose-600">{{ $lateDays }} দিন দেরি &bull; ৳{{ number_format($estFine, 0) }}</div>
                                <div class="text-[11px] text-slate-500">{{ $issue->fineStatusLabel() }}</div>
                            @else
                                <span class="text-emerald-700 font-semibold">সময়মতো</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if($issue->status === 'issued')
                            <button type="button"
                                    @click="openReturnModal(@js([
                                        'returnUrl' => route('institution.library.issues.return', $issue),
                                        'bookTitle' => $issue->book?->title ?? '',
                                        'studentName' => $issue->student?->name ?? '',
                                        'dueDate' => $issue->due_date?->toDateString(),
                                        'dailyRate' => (float) $issue->daily_fine_rate,
                                    ]))"
                                    class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold">
                                <i class="fa-solid fa-rotate-left mr-1"></i>বই ফেরত নিন
                            </button>
                            @else
                            <a href="{{ route('institution.library.print', ['mode' => 'receipt', 'issue_id' => $issue->id]) }}" target="_blank"
                               class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">
                                <i class="fa-solid fa-print mr-1"></i>রসিদ
                            </a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">কোনো বই প্রদানের রেকর্ড পাওয়া যায়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: LATE FINES ACCOUNTING (দেরিতে ফেরত জরিমানার হিসাব)      -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'fines'" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">বিলম্ব জরিমানার হিসাব ও আদায়</h3>
                <p class="text-xs text-slate-500">দেরিতে বই ফেরত দেওয়ায় ধার্যকৃত জরিমানা আদায় করলে তা স্বয়ংক্রিয়ভাবে প্রতিষ্ঠানের আয় লেজারে যুক্ত হবে</p>
            </div>
            <a href="{{ route('institution.library.print', ['mode' => 'fines']) }}" target="_blank" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200">
                <i class="fa-solid fa-print mr-1"></i>জরিমানা বিবরণী প্রিন্ট
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">শিক্ষার্থী ও বই</th>
                        <th class="px-4 py-3 font-bold">শেষ তারিখ ও ফেরত</th>
                        <th class="px-4 py-3 font-bold">দেরি ও হার</th>
                        <th class="px-4 py-3 font-bold">জরিমানার পরিমাণ</th>
                        <th class="px-4 py-3 font-bold">অবস্থা</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($fineIssues as $issue)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $issue->student?->name ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $issue->book?->title ?? '-' }} ({{ $issue->issue_no }})</div>
                        </td>
                        <td class="px-4 py-3">
                            <div>শেষ তারিখ: {{ $issue->due_date?->format('d M Y') }}</div>
                            <div class="text-[11px] text-slate-500">{{ $issue->returned_at ? 'ফেরত: '.$issue->returned_at->format('d M Y') : 'এখনো ফেরত দেয়নি' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <strong>{{ $issue->currentLateDays() }} দিন</strong> &times; ৳{{ number_format((float)$issue->daily_fine_rate, 0) }}
                        </td>
                        <td class="px-4 py-3 font-black text-rose-700">৳{{ number_format($issue->estimatedFine(), 0) }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $fineBadgeMap[$issue->fine_status] ?? 'bg-rose-50 text-rose-700' }}">
                                {{ $issue->status === 'issued' ? 'চলমান মেয়াদোত্তীর্ণ' : $issue->fineStatusLabel() }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if($issue->status !== 'issued' && $issue->dueFineAmount() > 0)
                            <div class="flex items-center justify-end gap-1.5">
                                <form method="POST" action="{{ route('institution.library.issues.collect-fine', $issue) }}" class="inline-flex items-center gap-1">
                                    @csrf
                                    <select name="payment_method" class="text-[11px] rounded-lg border border-slate-200 px-2 py-1">
                                        <option value="Cash">Cash</option>
                                        <option value="bKash">bKash</option>
                                        <option value="Nagad">Nagad</option>
                                    </select>
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold">আদায়</button>
                                </form>
                                <form method="POST" action="{{ route('institution.library.issues.waive-fine', $issue) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-700 font-bold">মওকুফ</button>
                                </form>
                            </div>
                            @elseif($issue->fine_status === 'paid')
                            <a href="{{ route('institution.library.print', ['mode' => 'receipt', 'issue_id' => $issue->id]) }}" target="_blank"
                               class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">
                                <i class="fa-solid fa-print mr-1"></i>রসিদ
                            </a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-400">কোনো বিলম্ব জরিমানার রেকর্ড নেই।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: BOOK CATEGORIES (বইয়ের ক্যাটাগরি)                       -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'categories'" x-cloak class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @forelse($categories as $cat)
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between gap-3">
            <div>
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-[11px] font-mono text-violet-600 font-bold">{{ $cat->code }}</span>
                        <h4 class="text-base font-bold text-slate-900">{{ $cat->name }}</h4>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">{{ $cat->books_count }} বই</span>
                </div>
                @if($cat->shelf_location)
                    <div class="text-xs text-slate-500 mt-1"><i class="fa-solid fa-location-dot mr-1 text-slate-400"></i>শেলফ: {{ $cat->shelf_location }}</div>
                @endif
                @if($cat->description)
                    <p class="text-xs text-slate-600 mt-2">{{ $cat->description }}</p>
                @endif
            </div>
            <div class="flex items-center justify-between pt-3 border-t border-slate-100 text-xs">
                <span class="text-slate-500">মোট কপি: <strong class="text-slate-800">{{ $cat->books_sum_total_copies ?? 0 }}</strong></span>
                <form method="POST" action="{{ route('institution.library.categories.destroy', $cat) }}" onsubmit="return confirm('এই ক্যাটাগরিটি মুছে ফেলবেন?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-2.5 py-1 rounded-lg text-rose-600 hover:bg-rose-50 font-bold"><i class="fa-solid fa-trash"></i></button>
                </form>
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-400 text-xs">
            কোনো বইয়ের ক্যাটাগরি তৈরি করা হয়নি। উপরের <strong>+ ক্যাটাগরি</strong> বাটনে ক্লিক করুন।
        </div>
        @endforelse
    </div>

    <!-- ============================================================== -->
    <!-- MODALS                                                         -->
    <!-- ============================================================== -->

    <!-- Modal 1: New Category -->
    <div x-show="categoryModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="categoryModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-4">নতুন বইয়ের ক্যাটাগরি</h3>
            <form method="POST" action="{{ route('institution.library.categories.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">ক্যাটাগরির নাম *</label>
                    <input type="text" name="name" required placeholder="যেমন: সাহিত্য ও উপন্যাস" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">কোড (ঐচ্ছিক)</label>
                        <input type="text" name="code" placeholder="LIT-01" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শেলফ লোকেশন</label>
                        <input type="text" name="shelf_location" placeholder="শেলফ A-১" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">বিবরণ</label>
                    <textarea name="description" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="categoryModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-violet-600 hover:bg-violet-700 text-white font-bold">সংরক্ষণ</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: New Book -->
    <div x-show="bookModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="bookModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <h3 class="text-lg font-black text-slate-900 mb-4">গ্রন্থাগারে নতুন বই যুক্ত করুন</h3>
            <form method="POST" action="{{ route('institution.library.books.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">বইয়ের নাম *</label>
                    <input type="text" name="title" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ক্যাটাগরি</label>
                        <select name="library_category_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">সাধারণ</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">লেখক</label>
                        <input type="text" name="author" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ISBN</label>
                        <input type="text" name="isbn" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">শেলফ নং</label>
                        <input type="text" name="shelf_no" placeholder="A-1" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মূল্য (৳)</label>
                        <input type="number" name="price" min="0" value="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মোট কপি *</label>
                        <input type="number" name="total_copies" required min="1" value="5" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">দৈনিক বিলম্ব জরিমানা (৳) *</label>
                        <input type="number" name="daily_fine_rate" required min="0" value="5" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="bookModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">বই সংরক্ষণ</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Issue Book to Student -->
    <div x-show="issueModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="issueModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-4">শিক্ষার্থীকে বই প্রদান করুন</h3>
            <form method="POST" action="{{ route('institution.library.issues.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="font-bold text-slate-700 block mb-1">বই নির্বাচন করুন *</label>
                    <select name="library_book_id" x-model="issueBookId" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">উপলব্ধ বই নির্বাচন করুন</option>
                        @foreach($availableBooks as $ab)
                            <option value="{{ $ab->id }}">{{ $ab->title }} (স্টক: {{ $ab->available_copies }} &bull; জরিমানা: ৳{{ number_format((float)$ab->daily_fine_rate, 0) }}/দিন)</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">শিক্ষার্থী নির্বাচন করুন *</label>
                    <select name="student_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">শিক্ষার্থী নির্বাচন করুন</option>
                        @foreach($students as $st)
                            <option value="{{ $st->id }}">{{ $st->name }} ({{ $st->academicClass?->name ?? '-' }}, রোল: {{ $st->roll_number }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">প্রদানের তারিখ *</label>
                        <input type="date" name="issue_date" required value="{{ now()->toDateString() }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ফেরত দেওয়ার শেষ তারিখ *</label>
                        <input type="date" name="due_date" required value="{{ now()->addDays(7)->toDateString() }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">মন্তব্য (ঐচ্ছিক)</label>
                    <input type="text" name="remarks" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="issueModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">বই প্রদান নিশ্চিত করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 4: Return Book & Late Fine Calculation -->
    <div x-show="returnModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="returnModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
            <h3 class="text-lg font-black text-slate-900 mb-1">বই ফেরত গ্রহণ ও জরিমানার হিসাব</h3>
            <p class="text-xs text-slate-500 mb-4" x-text="returnBookTitle + ' — ' + returnStudentName"></p>
            <form method="POST" :action="returnAction" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ফেরতের তারিখ *</label>
                        <input type="date" name="return_date" x-model="returnDate" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">হিসাবকৃত বিলম্ব</label>
                        <div class="rounded-xl px-3 py-2 font-black text-center"
                             :class="calculatedLateDays > 0 ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'"
                             x-text="calculatedLateDays > 0 ? (calculatedLateDays + ' দিন • ৳' + calculatedFine) : 'সময়মতো (৳০)'"></div>
                    </div>
                </div>
                <div x-show="calculatedLateDays > 0" class="grid grid-cols-2 gap-3 bg-amber-50 border border-amber-200 p-3 rounded-2xl">
                    <div>
                        <label class="font-bold text-amber-900 block mb-1">জরিমানার ব্যবস্থা</label>
                        <select name="fine_action" class="w-full rounded-xl border border-amber-300 px-2.5 py-2 bg-white">
                            <option value="pay_now">এখনই আদায় করুন</option>
                            <option value="unpaid">বকেয়া রাখুন</option>
                            <option value="waive">মওকুফ করুন</option>
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-amber-900 block mb-1">পেমেন্ট মাধ্যম</label>
                        <select name="payment_method" class="w-full rounded-xl border border-amber-300 px-2.5 py-2 bg-white">
                            <option value="Cash">Cash</option>
                            <option value="bKash">bKash</option>
                            <option value="Nagad">Nagad</option>
                            <option value="Bank">Bank</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">মন্তব্য (ঐচ্ছিক)</label>
                    <input type="text" name="remarks" placeholder="বইয়ের অবস্থা বা মন্তব্য" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="returnModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">বই ফেরত নিশ্চিত করুন</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
