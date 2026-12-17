<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AccountTransaction;
use App\Models\Institution;
use App\Models\LibraryBook;
use App\Models\LibraryCategory;
use App\Models\LibraryIssue;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LibraryController extends Controller
{
    protected function getActiveInstitution(): Institution
    {
        $user = Auth::user();

        if ($user && $user->role !== 'super_admin') {
            $institution = $user->institution_id ? Institution::find($user->institution_id) : null;
            if (! $institution) {
                abort(403, 'আপনার অ্যাকাউন্টের সাথে কোনো বৈধ শিক্ষা প্রতিষ্ঠান যুক্ত নেই।');
            }
            session(['active_institution_id' => $institution->id]);

            return $institution;
        }

        $sessionInstitutionId = session('active_institution_id');
        if ($sessionInstitutionId) {
            $institution = Institution::find($sessionInstitutionId);
            if ($institution) {
                return $institution;
            }
        }

        $default = Institution::where('status', 'active')->first() ?? Institution::firstOrFail();
        session(['active_institution_id' => $default->id]);

        return $default;
    }

    protected function getActiveAcademicYear(?Institution $institution = null): ?AcademicYear
    {
        $institution = $institution ?: $this->getActiveInstitution();

        $sessionYearId = session('active_academic_year_id');
        if ($sessionYearId) {
            $year = $institution->academicYears()->find($sessionYearId);
            if ($year) {
                return $year;
            }
        }

        $activeYear = $institution->academicYears()->where('is_active', true)->first()
            ?? $institution->academicYears()->latest('id')->first();

        if ($activeYear) {
            session(['active_academic_year_id' => $activeYear->id]);
        }

        return $activeYear;
    }

    protected function generateAccessionNo(Institution $institution): string
    {
        $seq = $institution->libraryBooks()->count() + 1;

        do {
            $candidate = 'BK-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while ($institution->libraryBooks()->where('accession_no', $candidate)->exists());

        return $candidate;
    }

    protected function generateIssueNo(Institution $institution): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $institution->code) ?: 'LIB');
        $seq = $institution->libraryIssues()->count() + 1;

        do {
            $candidate = "{$prefix}-LIB-".date('Y').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (LibraryIssue::where('issue_no', $candidate)->exists());

        return $candidate;
    }

    protected function postFineToLedger(Institution $institution, LibraryIssue $issue, float $amount, string $paymentMethod, string $actorName): AccountTransaction
    {
        $activeYear = $this->getActiveAcademicYear($institution);
        $head = $institution->accountHeads()
            ->where('type', 'income')
            ->where(function ($q) {
                $q->where('name', 'like', '%লাইব্রেরি%')
                    ->orWhere('name', 'like', '%জরিমানা%')
                    ->orWhere('name', 'like', '%ফি%');
            })
            ->first();

        return AccountTransaction::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'account_head_id' => $head?->id,
            'voucher_no' => 'VCH-LIB-'.date('Ymd').'-'.strtoupper(Str::random(5)),
            'type' => 'income',
            'category_name' => $head?->name ?? 'লাইব্রেরি বিলম্ব জরিমানা',
            'title' => "লাইব্রেরি জরিমানা — {$issue->book?->title} ({$issue->issue_no})",
            'amount' => $amount,
            'payment_method' => $paymentMethod,
            'transaction_ref' => $issue->issue_no,
            'party_name' => $issue->student?->name ?? 'শিক্ষার্থী',
            'transaction_date' => now()->toDateString(),
            'notes' => "দেরিতে বই ফেরত ({$issue->late_days} দিন) বাবদ জরিমানা আদায়",
            'recorded_by' => $actorName,
        ]);
    }

    /**
     * Institution Panel: Library Management Dashboard.
     */
    public function index(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allInstitutions = Institution::orderBy('name')->get();
        $allAcademicYears = $institution->academicYears()->orderByDesc('is_active')->orderByDesc('id')->get();

        $activeTab = $request->query('tab', 'books');
        if (! in_array($activeTab, ['books', 'issues', 'fines', 'categories'], true)) {
            $activeTab = 'books';
        }

        $filterCategoryId = $request->query('category_id');
        $filterIssueStatus = $request->query('issue_status');

        $categories = $institution->libraryCategories()
            ->withCount('books')
            ->withSum('books', 'total_copies')
            ->orderBy('name')
            ->get();

        $books = $institution->libraryBooks()
            ->with('category')
            ->when($filterCategoryId, fn ($q) => $q->where('library_category_id', $filterCategoryId))
            ->latest('id')
            ->get();

        $availableBooks = $institution->libraryBooks()
            ->with('category')
            ->where('status', 'active')
            ->where('available_copies', '>', 0)
            ->orderBy('title')
            ->get();

        $students = $institution->students()
            ->with(['academicClass', 'section'])
            ->where('status', 'active')
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->get();

        $allIssues = $institution->libraryIssues()
            ->with(['book.category', 'student.academicClass'])
            ->latest('id')
            ->get();

        $issues = $allIssues
            ->when($filterIssueStatus === 'overdue', fn ($c) => $c->filter(fn (LibraryIssue $i) => $i->isOverdue()))
            ->when($filterIssueStatus && $filterIssueStatus !== 'overdue', fn ($c) => $c->where('status', $filterIssueStatus))
            ->values();

        $fineIssues = $allIssues
            ->filter(fn (LibraryIssue $i) => $i->isOverdue() || (float) $i->fine_amount > 0)
            ->values();

        $stats = [
            'total_titles' => $books->count(),
            'total_copies' => (int) $books->sum('total_copies'),
            'available_copies' => (int) $books->sum('available_copies'),
            'total_categories' => $categories->count(),
            'active_issued' => $allIssues->where('status', LibraryIssue::STATUS_ISSUED)->count(),
            'overdue_count' => $allIssues->filter(fn (LibraryIssue $i) => $i->isOverdue())->count(),
            'fine_collected' => (float) $allIssues->sum('fine_paid_amount'),
            'fine_due' => (float) $allIssues->sum(fn (LibraryIssue $i) => $i->status === LibraryIssue::STATUS_ISSUED ? $i->estimatedFine() : $i->dueFineAmount()),
        ];

        return view('institution.library', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'categories',
            'books',
            'availableBooks',
            'students',
            'issues',
            'fineIssues',
            'stats',
            'filterCategoryId',
            'filterIssueStatus'
        ));
    }

    /**
     * Store a new Book Category.
     */
    public function storeCategory(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'code' => 'nullable|string|max:40',
            'shelf_location' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:500',
        ]);

        $exists = $institution->libraryCategories()
            ->where('name', trim($validated['name']))
            ->exists();

        if ($exists) {
            return back()->with('error', 'এই নামে একটি ক্যাটাগরি ইতিমধ্যেই রয়েছে।');
        }

        $category = LibraryCategory::create([
            'institution_id' => $institution->id,
            'name' => trim($validated['name']),
            'code' => ($validated['code'] ?? null) ? strtoupper(trim($validated['code'])) : 'CAT-'.strtoupper(Str::random(3)),
            'shelf_location' => $validated['shelf_location'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        return redirect()
            ->route('institution.library', ['tab' => 'categories'])
            ->with('success', "বইয়ের ক্যাটাগরি '{$category->name}' সফলভাবে যুক্ত হয়েছে।");
    }

    /**
     * Delete a Book Category.
     */
    public function destroyCategory(LibraryCategory $libraryCategory): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($libraryCategory->institution_id !== $institution->id) {
            abort(404);
        }

        $name = $libraryCategory->name;
        $libraryCategory->delete();

        return redirect()
            ->route('institution.library', ['tab' => 'categories'])
            ->with('success', "ক্যাটাগরি '{$name}' মুছে ফেলা হয়েছে।");
    }

    /**
     * Store a new Book in Catalog.
     */
    public function storeBook(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'library_category_id' => 'nullable|integer|exists:library_categories,id',
            'title' => 'required|string|max:255',
            'author' => 'nullable|string|max:255',
            'isbn' => 'nullable|string|max:60',
            'accession_no' => 'nullable|string|max:60',
            'publisher' => 'nullable|string|max:255',
            'edition' => 'nullable|string|max:50',
            'shelf_no' => 'nullable|string|max:60',
            'price' => 'nullable|numeric|min:0|max:500000',
            'total_copies' => 'required|integer|min:1|max:5000',
            'daily_fine_rate' => 'required|numeric|min:0|max:1000',
        ]);

        if (! empty($validated['library_category_id'])) {
            $institution->libraryCategories()->findOrFail($validated['library_category_id']);
        }

        $accessionNo = ($validated['accession_no'] ?? null)
            ? trim($validated['accession_no'])
            : $this->generateAccessionNo($institution);

        $copies = (int) $validated['total_copies'];

        $book = LibraryBook::create([
            'institution_id' => $institution->id,
            'library_category_id' => $validated['library_category_id'] ?? null,
            'title' => trim($validated['title']),
            'author' => $validated['author'] ?? null,
            'isbn' => $validated['isbn'] ?? null,
            'accession_no' => $accessionNo,
            'publisher' => $validated['publisher'] ?? null,
            'edition' => $validated['edition'] ?? null,
            'shelf_no' => $validated['shelf_no'] ?? null,
            'price' => (float) ($validated['price'] ?? 0),
            'total_copies' => $copies,
            'available_copies' => $copies,
            'daily_fine_rate' => (float) $validated['daily_fine_rate'],
            'status' => 'active',
        ]);

        ActivityLogger::record(
            'library',
            'library.book.added',
            "গ্রন্থাগারে নতুন বই '{$book->title}' ({$copies} কপি) যুক্ত করা হয়েছে।",
            $book,
            $institution->id,
            ['accession_no' => $book->accession_no, 'copies' => $copies],
            'success'
        );

        return redirect()
            ->route('institution.library', ['tab' => 'books'])
            ->with('success', "বই '{$book->title}' ({$copies} কপি) সফলভাবে তালিকায় যুক্ত হয়েছে।");
    }

    /**
     * Delete a Book from Catalog (blocked if copies are currently issued).
     */
    public function destroyBook(LibraryBook $libraryBook): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($libraryBook->institution_id !== $institution->id) {
            abort(404);
        }

        $hasActiveIssue = $libraryBook->issues()->where('status', LibraryIssue::STATUS_ISSUED)->exists();
        if ($hasActiveIssue) {
            return back()->with('error', 'এই বইটির কপি বর্তমানে শিক্ষার্থীদের কাছে প্রদানকৃত রয়েছে — ফেরত নেওয়ার পর মুছে ফেলুন।');
        }

        $title = $libraryBook->title;
        $libraryBook->delete();

        return redirect()
            ->route('institution.library', ['tab' => 'books'])
            ->with('success', "বই '{$title}' তালিকা থেকে মুছে ফেলা হয়েছে।");
    }

    /**
     * Issue a Book to a Student.
     */
    public function issueBook(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'library_book_id' => 'required|integer|exists:library_books,id',
            'student_id' => 'required|integer|exists:students,id',
            'issue_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:issue_date',
            'daily_fine_rate' => 'nullable|numeric|min:0|max:1000',
            'remarks' => 'nullable|string|max:500',
        ]);

        $book = $institution->libraryBooks()->findOrFail($validated['library_book_id']);
        $student = $institution->students()->findOrFail($validated['student_id']);

        if ($book->available_copies < 1) {
            return back()->with('error', "'{$book->title}' বইটির কোনো কপি বর্তমানে স্টকে নেই।");
        }

        $alreadyIssued = $institution->libraryIssues()
            ->where('library_book_id', $book->id)
            ->where('student_id', $student->id)
            ->where('status', LibraryIssue::STATUS_ISSUED)
            ->exists();

        if ($alreadyIssued) {
            return back()->with('error', "'{$student->name}' ইতিমধ্যেই '{$book->title}' বইটি গ্রহণ করেছে এবং এখনো ফেরত দেয়নি।");
        }

        $actorName = Auth::user()?->name ?? 'লাইব্রেরিয়ান';
        $fineRate = isset($validated['daily_fine_rate']) && $validated['daily_fine_rate'] !== null
            ? (float) $validated['daily_fine_rate']
            : (float) $book->daily_fine_rate;

        $issue = DB::transaction(function () use ($institution, $book, $student, $validated, $fineRate, $actorName): LibraryIssue {
            $book->decrement('available_copies');

            return LibraryIssue::create([
                'institution_id' => $institution->id,
                'library_book_id' => $book->id,
                'student_id' => $student->id,
                'issue_no' => $this->generateIssueNo($institution),
                'issue_date' => $validated['issue_date'],
                'due_date' => $validated['due_date'],
                'status' => LibraryIssue::STATUS_ISSUED,
                'daily_fine_rate' => $fineRate,
                'fine_status' => 'none',
                'issued_by' => $actorName,
                'remarks' => $validated['remarks'] ?? null,
            ]);
        });

        ActivityLogger::record(
            'library',
            'library.book.issued',
            "শিক্ষার্থী '{$student->name}' কে '{$book->title}' বইটি প্রদান করা হয়েছে ({$issue->issue_no})।",
            $issue,
            $institution->id,
            ['issue_no' => $issue->issue_no, 'due_date' => $issue->due_date?->toDateString()],
            'info'
        );

        return redirect()
            ->route('institution.library', ['tab' => 'issues'])
            ->with('success', "শিক্ষার্থী '{$student->name}' কে '{$book->title}' বইটি প্রদান করা হয়েছে (ইস্যু নং: {$issue->issue_no})।");
    }

    /**
     * Return an Issued Book and calculate late return fine.
     */
    public function returnBook(Request $request, LibraryIssue $libraryIssue): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($libraryIssue->institution_id !== $institution->id) {
            abort(404);
        }

        if ($libraryIssue->status !== LibraryIssue::STATUS_ISSUED) {
            return back()->with('error', 'এই বইটি ইতিমধ্যেই ফেরত নেওয়া হয়েছে।');
        }

        $validated = $request->validate([
            'return_date' => 'nullable|date',
            'fine_action' => 'nullable|in:unpaid,pay_now,waive',
            'payment_method' => 'nullable|in:Cash,Bank,bKash,Nagad,Rocket',
            'mark_lost' => 'nullable|boolean',
            'remarks' => 'nullable|string|max:500',
        ]);

        $returnDate = ! empty($validated['return_date'])
            ? Carbon::parse($validated['return_date'])->startOfDay()
            : now()->startOfDay();

        $dueDate = $libraryIssue->due_date->copy()->startOfDay();
        $lateDays = $returnDate->gt($dueDate) ? (int) $dueDate->diffInDays($returnDate) : 0;
        $fineAmount = round($lateDays * (float) $libraryIssue->daily_fine_rate, 2);
        $markLost = $request->boolean('mark_lost');
        $fineAction = $validated['fine_action'] ?? 'unpaid';
        $paymentMethod = $validated['payment_method'] ?? 'Cash';
        $actorName = Auth::user()?->name ?? 'লাইব্রেরিয়ান';

        DB::transaction(function () use (
            $institution,
            $libraryIssue,
            $returnDate,
            $lateDays,
            $fineAmount,
            $markLost,
            $fineAction,
            $paymentMethod,
            $actorName,
            $validated
        ): void {
            if (! $markLost && $libraryIssue->book) {
                $libraryIssue->book->increment('available_copies');
            }

            $fineStatus = 'none';
            $finePaidAmount = 0.0;
            $finePaidAt = null;
            $accountTxId = null;

            if ($fineAmount > 0) {
                if ($fineAction === 'pay_now') {
                    $fineStatus = 'paid';
                    $finePaidAmount = $fineAmount;
                    $finePaidAt = now();
                } elseif ($fineAction === 'waive') {
                    $fineStatus = 'waived';
                } else {
                    $fineStatus = 'unpaid';
                }
            }

            $libraryIssue->update([
                'status' => $markLost ? LibraryIssue::STATUS_LOST : LibraryIssue::STATUS_RETURNED,
                'returned_at' => $returnDate,
                'late_days' => $lateDays,
                'fine_amount' => $fineAmount,
                'fine_paid_amount' => $finePaidAmount,
                'fine_status' => $fineStatus,
                'fine_payment_method' => $fineStatus === 'paid' ? $paymentMethod : null,
                'fine_paid_at' => $finePaidAt,
                'returned_by' => $actorName,
                'remarks' => $validated['remarks'] ?? $libraryIssue->remarks,
            ]);

            if ($fineStatus === 'paid' && $fineAmount > 0) {
                $tx = $this->postFineToLedger($institution, $libraryIssue->fresh(['book', 'student']), $fineAmount, $paymentMethod, $actorName);
                $libraryIssue->update(['account_transaction_id' => $tx->id]);
            }
        });

        $msg = "বই '{$libraryIssue->book?->title}' সফলভাবে ফেরত নেওয়া হয়েছে।";
        if ($lateDays > 0) {
            $msg .= " ({$lateDays} দিন দেরি — জরিমানা: ৳".number_format($fineAmount, 0).')';
        }

        ActivityLogger::record(
            'library',
            'library.book.returned',
            $msg,
            $libraryIssue,
            $institution->id,
            ['late_days' => $lateDays, 'fine_amount' => $fineAmount, 'fine_status' => $libraryIssue->fine_status],
            $lateDays > 0 ? 'warning' : 'success'
        );

        return redirect()
            ->route('institution.library', ['tab' => $lateDays > 0 ? 'fines' : 'issues'])
            ->with('success', $msg);
    }

    /**
     * Collect unpaid late fine and post to Institution Account Ledger.
     */
    public function collectFine(Request $request, LibraryIssue $libraryIssue): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($libraryIssue->institution_id !== $institution->id) {
            abort(404);
        }

        $dueFine = $libraryIssue->dueFineAmount();
        if ($dueFine <= 0) {
            return back()->with('error', 'এই রেকর্ডে কোনো বকেয়া জরিমানা নেই।');
        }

        $validated = $request->validate([
            'payment_method' => 'required|in:Cash,Bank,bKash,Nagad,Rocket',
        ]);

        $actorName = Auth::user()?->name ?? 'হিসাবরক্ষক';

        DB::transaction(function () use ($institution, $libraryIssue, $dueFine, $validated, $actorName): void {
            $tx = $this->postFineToLedger($institution, $libraryIssue->load(['book', 'student']), $dueFine, $validated['payment_method'], $actorName);

            $libraryIssue->update([
                'fine_paid_amount' => (float) $libraryIssue->fine_amount,
                'fine_status' => 'paid',
                'fine_payment_method' => $validated['payment_method'],
                'fine_paid_at' => now(),
                'account_transaction_id' => $tx->id,
            ]);
        });

        return redirect()
            ->route('institution.library', ['tab' => 'fines'])
            ->with('success', "ইস্যু {$libraryIssue->issue_no} এর ৳".number_format($dueFine, 0).' বিলম্ব জরিমানা আদায় ও লেজারে পোস্ট করা হয়েছে!');
    }

    /**
     * Waive unpaid late fine.
     */
    public function waiveFine(Request $request, LibraryIssue $libraryIssue): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($libraryIssue->institution_id !== $institution->id) {
            abort(404);
        }

        if ($libraryIssue->dueFineAmount() <= 0) {
            return back()->with('error', 'মওকুফ করার মতো কোনো বকেয়া জরিমানা নেই।');
        }

        $validated = $request->validate([
            'remarks' => 'nullable|string|max:255',
        ]);

        $libraryIssue->update([
            'fine_status' => 'waived',
            'remarks' => ($validated['remarks'] ?? null) ?: 'কর্তৃপক্ষ কর্তৃক জরিমানা মওকুফ',
        ]);

        return redirect()
            ->route('institution.library', ['tab' => 'fines'])
            ->with('success', "ইস্যু {$libraryIssue->issue_no} এর জরিমানা মওকুফ করা হয়েছে।");
    }

    /**
     * Printable Library Reports: Book Catalog, Issue Register, Fine Report / Receipt.
     */
    public function print(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $mode = $request->query('mode', 'catalog');
        $issueId = $request->query('issue_id');

        $issue = null;
        if ($issueId) {
            $issue = $institution->libraryIssues()
                ->with(['book.category', 'student.academicClass'])
                ->findOrFail($issueId);
        }

        $books = $institution->libraryBooks()->with('category')->orderBy('title')->get();
        $issues = $institution->libraryIssues()->with(['book', 'student.academicClass'])->latest('id')->get();
        $fineIssues = $issues->filter(fn (LibraryIssue $i) => $i->isOverdue() || (float) $i->fine_amount > 0)->values();

        return view('institution.library_print', compact(
            'institution',
            'mode',
            'issue',
            'books',
            'issues',
            'fineIssues'
        ));
    }
}
