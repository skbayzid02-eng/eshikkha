<?php

namespace App\Services;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\AccountTransaction;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentFeePayment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudentFeeLedgerService
{
    /**
     * Standard fee categories supported across Institution Panel, Teacher App, Student App & Super Admin.
     *
     * @return list<string>
     */
    public static function categories(): array
    {
        return [
            'মাসিক বেতন',
            'পরীক্ষার ফি',
            'আবাসিক ফি',
            'ভর্তি ফি',
            'সেশন ফি',
            'পরিবহন ফি',
            'অন্যান্য ফি',
        ];
    }

    /**
     * Build complete financial summary, itemized fees, and payment history for a single student.
     *
     * @return array{
     *     summary: array{
     *         total_billed: float,
     *         total_paid: float,
     *         total_due: float,
     *         advance_balance: float,
     *         net_balance: float,
     *         balance_status: string,
     *         balance_label: string,
     *         total_fees_count: int,
     *         unpaid_fees_count: int,
     *         payments_count: int
     *     },
     *     fees: list<array<string, mixed>>,
     *     payments: list<array<string, mixed>>
     * }
     */
    public function buildStudentLedger(Student $student): array
    {
        $fees = Fee::where('student_id', $student->id)
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->get();

        $payments = StudentFeePayment::where('student_id', $student->id)
            ->with('fee:id,invoice_no,title,category')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        $paymentsByFee = $payments->groupBy('fee_id');

        $totalBilled = 0.0;
        $legacyPaidNotInLedger = 0.0;
        $unpaidCount = 0;

        $formattedFees = [];
        foreach ($fees as $fee) {
            $billed = (float) $fee->amount;
            $recordedFromPayments = (float) ($paymentsByFee->get($fee->id)?->sum('amount') ?? 0.0);
            $feePaidCol = (float) $fee->paid_amount;

            // Backward compatibility: if fee was paid before student_fee_payments existed
            $effectivePaid = max($recordedFromPayments, $feePaidCol);
            if ($feePaidCol > $recordedFromPayments) {
                $legacyPaidNotInLedger += ($feePaidCol - $recordedFromPayments);
            }

            $due = max(0.0, round($billed - $effectivePaid, 2));
            $overpaid = max(0.0, round($effectivePaid - $billed, 2));

            $computedStatus = $effectivePaid <= 0
                ? 'unpaid'
                : ($overpaid > 0 ? 'overpaid' : ($due > 0 ? 'partial' : 'paid'));

            if ($due > 0) {
                $unpaidCount++;
            }

            $totalBilled += $billed;

            $formattedFees[] = [
                'id' => $fee->id,
                'invoice_no' => $fee->invoice_no,
                'title' => $fee->title,
                'category' => $fee->category ?: $this->inferCategory($fee->title),
                'amount' => round($billed, 2),
                'paid_amount' => round($effectivePaid, 2),
                'due_amount' => $due,
                'overpaid_amount' => $overpaid,
                'status' => $computedStatus,
                'due_date' => $fee->due_date?->toDateString(),
                'payment_method' => $fee->payment_method,
                'transaction_id' => $fee->transaction_id,
                'notes' => $fee->notes,
                'paid_at' => $fee->paid_at?->toIso8601String(),
                'created_at' => $fee->created_at?->toIso8601String(),
            ];
        }

        $totalPaid = round((float) $payments->sum('amount') + $legacyPaidNotInLedger, 2);
        $totalBilled = round($totalBilled, 2);
        $totalDue = max(0.0, round($totalBilled - $totalPaid, 2));
        $advanceBalance = max(0.0, round($totalPaid - $totalBilled, 2));
        $netBalance = round($totalPaid - $totalBilled, 2);

        $balanceStatus = $totalDue > 0 ? 'due' : ($advanceBalance > 0 ? 'advance' : 'settled');
        $balanceLabel = match ($balanceStatus) {
            'due' => 'বকেয়া আছে',
            'advance' => 'অগ্রিম / অতিরিক্ত জমা',
            default => 'পরিশোধিত',
        };

        $formattedPayments = $payments->map(function (StudentFeePayment $payment): array {
            return [
                'id' => $payment->id,
                'fee_id' => $payment->fee_id,
                'receipt_no' => $payment->receipt_no,
                'invoice_no' => $payment->fee?->invoice_no,
                'category' => $payment->category,
                'title' => $payment->title,
                'amount' => round((float) $payment->amount, 2),
                'payment_method' => $payment->payment_method,
                'transaction_ref' => $payment->transaction_ref,
                'collected_by_teacher_id' => $payment->collected_by_teacher_id,
                'collected_by_name' => $payment->collected_by_name ?: 'প্রতিষ্ঠান কর্তৃপক্ষ',
                'collected_by_role' => $payment->collected_by_role,
                'collected_by_role_label' => $payment->roleLabel(),
                'source' => $payment->source,
                'source_label' => $payment->sourceLabel(),
                'notes' => $payment->notes,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'paid_date' => $payment->paid_at?->format('d/m/Y h:i A'),
                'receipt_url' => url("/api/student/payments/{$payment->id}/receipt"),
            ];
        })->values()->all();

        return [
            'summary' => [
                'total_billed' => $totalBilled,
                'total_paid' => $totalPaid,
                'total_due' => $totalDue,
                'advance_balance' => $advanceBalance,
                'net_balance' => $netBalance,
                'balance_status' => $balanceStatus,
                'balance_label' => $balanceLabel,
                'total_fees_count' => $fees->count(),
                'unpaid_fees_count' => $unpaidCount,
                'payments_count' => $payments->count(),
            ],
            'fees' => $formattedFees,
            'payments' => $formattedPayments,
        ];
    }

    /**
     * Build lightweight summaries for a collection of students in two aggregated queries (no N+1).
     *
     * @param  Collection<int, Student>  $students
     * @return array<int, array{total_billed: float, total_paid: float, total_due: float, advance_balance: float, net_balance: float, balance_status: string, payments_count: int, fees_count: int}>
     */
    public function summarizeForStudents(Collection $students): array
    {
        $studentIds = $students->pluck('id')->all();
        if (empty($studentIds)) {
            return [];
        }

        $feeRows = Fee::whereIn('student_id', $studentIds)
            ->select(['id', 'student_id', 'amount', 'paid_amount'])
            ->get();

        $paymentRows = StudentFeePayment::whereIn('student_id', $studentIds)
            ->select(['id', 'student_id', 'fee_id', 'amount'])
            ->get();

        $feesByStudent = $feeRows->groupBy('student_id');
        $paymentsByStudent = $paymentRows->groupBy('student_id');

        $result = [];
        foreach ($studentIds as $studentId) {
            $sFees = $feesByStudent->get($studentId, collect());
            $sPayments = $paymentsByStudent->get($studentId, collect());
            $sPaymentsByFee = $sPayments->groupBy('fee_id');

            $billed = 0.0;
            $legacyExtra = 0.0;
            foreach ($sFees as $f) {
                $billed += (float) $f->amount;
                $recPaid = (float) ($sPaymentsByFee->get($f->id)?->sum('amount') ?? 0.0);
                if ((float) $f->paid_amount > $recPaid) {
                    $legacyExtra += ((float) $f->paid_amount - $recPaid);
                }
            }

            $paid = round((float) $sPayments->sum('amount') + $legacyExtra, 2);
            $billed = round($billed, 2);
            $due = max(0.0, round($billed - $paid, 2));
            $advance = max(0.0, round($paid - $billed, 2));
            $net = round($paid - $billed, 2);

            $result[$studentId] = [
                'total_billed' => $billed,
                'total_paid' => $paid,
                'total_due' => $due,
                'advance_balance' => $advance,
                'net_balance' => $net,
                'balance_status' => $due > 0 ? 'due' : ($advance > 0 ? 'advance' : 'settled'),
                'payments_count' => $sPayments->count(),
                'fees_count' => $sFees->count(),
            ];
        }

        return $result;
    }

    /**
     * Build separate class-by-class accounting summaries for every AcademicClass (even classes with 0 students or fees).
     *
     * @param  Collection<int, AcademicClass>  $classes
     * @param  Collection<int, Student>  $students
     * @param  array<int, array{total_billed: float, total_paid: float, total_due: float, advance_balance: float, net_balance: float, balance_status: string, payments_count: int, fees_count: int}>|null  $studentLedgerMap
     * @return Collection<int, array{
     *     class: AcademicClass,
     *     total_students: int,
     *     active_students: int,
     *     paid_students_count: int,
     *     due_students_count: int,
     *     partial_students_count: int,
     *     unpaid_students_count: int,
     *     advance_students_count: int,
     *     no_fee_students_count: int,
     *     total_billed: float,
     *     total_paid: float,
     *     total_due: float,
     *     total_advance: float,
     *     collection_rate: float,
     *     payments_count: int
     * }>
     */
    public function summarizeByClasses(
        Collection $classes,
        Collection $students,
        ?array $studentLedgerMap = null,
    ): Collection {
        $ledgerMap = $studentLedgerMap ?? $this->summarizeForStudents($students);
        $studentsByClass = $students->groupBy('academic_class_id');

        return $classes->map(function (AcademicClass $class) use ($studentsByClass, $ledgerMap): array {
            /** @var Collection<int, Student> $classStudents */
            $classStudents = $studentsByClass->get($class->id, collect());

            $totalBilled = 0.0;
            $totalPaid = 0.0;
            $totalDue = 0.0;
            $totalAdvance = 0.0;
            $paymentsCount = 0;

            $paidStudentsCount = 0;
            $dueStudentsCount = 0;
            $partialStudentsCount = 0;
            $unpaidStudentsCount = 0;
            $advanceStudentsCount = 0;
            $noFeeStudentsCount = 0;

            foreach ($classStudents as $student) {
                $summary = $ledgerMap[$student->id] ?? [
                    'total_billed' => 0.0,
                    'total_paid' => 0.0,
                    'total_due' => 0.0,
                    'advance_balance' => 0.0,
                    'net_balance' => 0.0,
                    'balance_status' => 'settled',
                    'payments_count' => 0,
                    'fees_count' => 0,
                ];

                $billed = (float) $summary['total_billed'];
                $paid = (float) $summary['total_paid'];
                $due = (float) $summary['total_due'];
                $advance = (float) $summary['advance_balance'];

                $totalBilled += $billed;
                $totalPaid += $paid;
                $totalDue += $due;
                $totalAdvance += $advance;
                $paymentsCount += (int) $summary['payments_count'];

                if ($billed <= 0.0 && $paid <= 0.0) {
                    $noFeeStudentsCount++;
                } elseif ($due > 0.0) {
                    $dueStudentsCount++;
                    if ($paid > 0.0) {
                        $partialStudentsCount++;
                    } else {
                        $unpaidStudentsCount++;
                    }
                } elseif ($advance > 0.0) {
                    $advanceStudentsCount++;
                    $paidStudentsCount++;
                } else {
                    $paidStudentsCount++;
                }
            }

            $totalBilled = round($totalBilled, 2);
            $totalPaid = round($totalPaid, 2);
            $totalDue = round($totalDue, 2);
            $totalAdvance = round($totalAdvance, 2);

            $collectionRate = $totalBilled > 0.0
                ? round((max(0.0, $totalBilled - $totalDue) / $totalBilled) * 100, 1)
                : ($totalPaid > 0.0 ? 100.0 : 0.0);

            return [
                'class' => $class,
                'total_students' => $classStudents->count(),
                'active_students' => $classStudents->where('status', 'active')->count(),
                'paid_students_count' => $paidStudentsCount,
                'due_students_count' => $dueStudentsCount,
                'partial_students_count' => $partialStudentsCount,
                'unpaid_students_count' => $unpaidStudentsCount,
                'advance_students_count' => $advanceStudentsCount,
                'no_fee_students_count' => $noFeeStudentsCount,
                'total_billed' => $totalBilled,
                'total_paid' => $totalPaid,
                'total_due' => $totalDue,
                'total_advance' => $totalAdvance,
                'collection_rate' => $collectionRate,
                'payments_count' => $paymentsCount,
            ];
        })->values();
    }

    /**
     * Create a new categorized fee charge for a student.
     *
     * @param  array{title: string, category?: ?string, amount: float|int|string, due_date?: ?string, notes?: ?string, academic_year_id?: ?int}  $data
     */
    public function createFeeCharge(Institution $institution, Student $student, array $data): Fee
    {
        $academicYearId = $data['academic_year_id'] ?? $this->resolveActiveAcademicYearId($institution);
        $category = ! empty($data['category']) ? trim((string) $data['category']) : $this->inferCategory($data['title']);

        return Fee::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $academicYearId,
            'student_id' => $student->id,
            'invoice_no' => 'INV-'.$institution->code.'-'.date('Y').'-'.strtoupper(Str::random(5)),
            'title' => trim($data['title']),
            'category' => $category,
            'amount' => round((float) $data['amount'], 2),
            'due_date' => ! empty($data['due_date']) ? $data['due_date'] : now()->toDateString(),
            'status' => 'unpaid',
            'paid_amount' => 0,
            'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
        ]);
    }

    /**
     * Collect a payment for a student (supports partial, full, overpayment/advance, and direct fee collection).
     * Automatically updates Fee, creates StudentFeePayment receipt, and posts to AccountTransaction ledger.
     *
     * @param  array{
     *     fee_id?: ?int,
     *     title?: ?string,
     *     category?: ?string,
     *     bill_amount?: float|int|string|null,
     *     received_amount: float|int|string,
     *     payment_method?: ?string,
     *     transaction_id?: ?string,
     *     notes?: ?string,
     *     due_date?: ?string,
     *     academic_year_id?: ?int
     * }  $data
     */
    public function collectPayment(
        Institution $institution,
        Student $student,
        array $data,
        ?User $actor = null,
        string $source = StudentFeePayment::SOURCE_INSTITUTION_PANEL,
        ?string $actorRoleOverride = null,
        ?string $actorNameOverride = null,
        ?int $collectedByTeacherId = null,
    ): StudentFeePayment {
        $received = round((float) $data['received_amount'], 2);
        $paymentMethod = ! empty($data['payment_method']) ? (string) $data['payment_method'] : 'Cash';
        $trxRef = ! empty($data['transaction_id'])
            ? trim((string) $data['transaction_id'])
            : 'TRX-'.strtoupper(Str::random(8));
        $notes = ! empty($data['notes']) ? trim((string) $data['notes']) : null;
        $academicYearId = $data['academic_year_id'] ?? $this->resolveActiveAcademicYearId($institution);

        $collectorName = $actorNameOverride ?: ($actor?->name ?? 'প্রতিষ্ঠান কর্তৃপক্ষ');
        $collectorRole = $actorRoleOverride ?: ($actor?->role ?? 'institution_admin');

        return DB::transaction(function () use (
            $institution,
            $student,
            $data,
            $received,
            $paymentMethod,
            $trxRef,
            $notes,
            $academicYearId,
            $actor,
            $collectorName,
            $collectorRole,
            $source,
            $collectedByTeacherId
        ): StudentFeePayment {
            $fee = null;
            if (! empty($data['fee_id'])) {
                $fee = Fee::where('id', $data['fee_id'])
                    ->where('institution_id', $institution->id)
                    ->where('student_id', $student->id)
                    ->lockForUpdate()
                    ->first();
            }

            // Prevent duplicate payment reference / transaction_ref within institution
            if (! empty($data['transaction_id'])) {
                $dupRef = StudentFeePayment::where('institution_id', $institution->id)
                    ->where('transaction_ref', $trxRef)
                    ->exists();
                if ($dupRef) {
                    throw ValidationException::withMessages([
                        'transaction_id' => 'এই পেমেন্ট রেফারেন্স / ট্রানজ্যাকশন আইডি ইতিমধ্যে ব্যবহৃত হয়েছে (ডুপ্লিকেট পেমেন্ট অনুমোদিত নয়)।',
                    ]);
                }
            }

            $category = ! empty($data['category'])
                ? trim((string) $data['category'])
                : ($fee?->category ?: $this->inferCategory((string) ($data['title'] ?? $fee?->title ?? 'শিক্ষার্থী ফি')));

            $title = ! empty($data['title'])
                ? trim((string) $data['title'])
                : ($fee?->title ?: $category);

            // If no existing fee invoice was selected, create one when bill_amount is provided (> 0).
            if (! $fee && isset($data['bill_amount']) && (float) $data['bill_amount'] > 0) {
                $fee = $this->createFeeCharge($institution, $student, [
                    'title' => $title,
                    'category' => $category,
                    'amount' => (float) $data['bill_amount'],
                    'discount_amount' => (float) ($data['discount_amount'] ?? 0),
                    'waiver_amount' => (float) ($data['waiver_amount'] ?? 0),
                    'waiver_reason' => $data['waiver_reason'] ?? null,
                    'due_date' => $data['due_date'] ?? now()->toDateString(),
                    'notes' => $notes,
                    'academic_year_id' => $academicYearId,
                    'recorded_by_user_id' => $actor?->id,
                ]);
            }

            if ($fee) {
                $netPayable = $fee->netPayableAmount();
                $newPaidTotal = round((float) $fee->paid_amount + $received, 2);
                $newStatus = $newPaidTotal >= $netPayable ? 'paid' : 'partial';

                $fee->update([
                    'paid_amount' => $newPaidTotal,
                    'status' => $newStatus,
                    'payment_method' => $paymentMethod,
                    'transaction_id' => $trxRef,
                    'paid_at' => now(),
                ]);
            }

            $receiptSeq = InstitutionSequenceService::nextNumber(
                $institution->id,
                'fee_receipt_'.date('Y'),
                StudentFeePayment::where('institution_id', $institution->id)->count()
            );
            $receiptNo = 'RCP-'.$institution->code.'-'.date('Y').'-'.str_pad((string) $receiptSeq, 5, '0', STR_PAD_LEFT);

            $payment = StudentFeePayment::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $fee?->academic_year_id ?? $academicYearId,
                'student_id' => $student->id,
                'fee_id' => $fee?->id,
                'receipt_no' => $receiptNo,
                'category' => $category,
                'title' => $title,
                'amount' => $received,
                'is_refund' => false,
                'payment_method' => $paymentMethod,
                'transaction_ref' => $trxRef,
                'collected_by_user_id' => $actor?->id,
                'collected_by_teacher_id' => $collectedByTeacherId,
                'collected_by_name' => $collectorName,
                'collected_by_role' => $collectorRole,
                'source' => $source,
                'notes' => $notes,
                'paid_at' => now(),
            ]);

            $feeHead = $institution->accountHeads()
                ->where('type', 'income')
                ->where('name', 'like', '%ফি%')
                ->first();

            AccountTransaction::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $payment->academic_year_id,
                'account_head_id' => $feeHead?->id,
                'fee_id' => $fee?->id,
                'voucher_no' => 'VCH-INC-'.date('Ymd').'-'.strtoupper(Str::random(5)),
                'type' => 'income',
                'is_reversal' => false,
                'category_name' => $feeHead?->name ?? $category,
                'title' => $fee ? "{$title} ({$fee->invoice_no})" : "{$title} ({$receiptNo})",
                'amount' => $received,
                'payment_method' => $paymentMethod,
                'transaction_ref' => $trxRef,
                'party_name' => $student->name,
                'transaction_date' => now()->toDateString(),
                'notes' => $notes ?: ($payment->sourceLabel().' থেকে স্বয়ংক্রিয় পোস্টিং'),
                'recorded_by' => $collectorName,
                'recorded_by_user_id' => $actor?->id,
            ]);

            return $payment->load('fee', 'student');
        });
    }

    /**
     * Refund a student fee payment atomically with row lock and a reverse AccountTransaction ledger entry.
     */
    public function refundPayment(
        Institution $institution,
        StudentFeePayment $payment,
        float $refundAmount,
        string $reason,
        ?User $actor = null,
    ): StudentFeePayment {
        $refundAmount = round($refundAmount, 2);

        return DB::transaction(function () use ($institution, $payment, $refundAmount, $reason, $actor): StudentFeePayment {
            $lockedPayment = StudentFeePayment::where('id', $payment->id)
                ->where('institution_id', $institution->id)
                ->lockForUpdate()
                ->firstOrFail();

            $alreadyRefunded = (float) StudentFeePayment::where('reversed_payment_id', $lockedPayment->id)
                ->where('is_refund', true)
                ->sum(DB::raw('ABS(amount)'));

            $maxRefundable = round((float) $lockedPayment->amount - $alreadyRefunded, 2);
            if ($refundAmount <= 0 || $refundAmount > $maxRefundable) {
                throw ValidationException::withMessages([
                    'refund_amount' => "রিফান্ডের পরিমাণ (৳{$refundAmount}) প্রকৃত পরিশোধিত অবশিষ্ট পরিমাণ (৳{$maxRefundable}) অতিক্রম করতে পারবে না।",
                ]);
            }

            if ($lockedPayment->fee_id) {
                $lockedFee = Fee::where('id', $lockedPayment->fee_id)->lockForUpdate()->first();
                if ($lockedFee) {
                    $newPaid = max(0.0, round((float) $lockedFee->paid_amount - $refundAmount, 2));
                    $netPayable = $lockedFee->netPayableAmount();
                    $newStatus = $newPaid <= 0 ? 'unpaid' : ($newPaid >= $netPayable ? 'paid' : 'partial');
                    $lockedFee->update([
                        'paid_amount' => $newPaid,
                        'status' => $newStatus,
                    ]);
                }
            }

            $receiptSeq = InstitutionSequenceService::nextNumber(
                $institution->id,
                'fee_refund_'.date('Y'),
                StudentFeePayment::where('institution_id', $institution->id)->where('is_refund', true)->count()
            );
            $refundReceiptNo = 'REF-'.$institution->code.'-'.date('Y').'-'.str_pad((string) $receiptSeq, 5, '0', STR_PAD_LEFT);
            $refundTxRef = 'REFTX-'.strtoupper(Str::random(8));

            $refundPayment = StudentFeePayment::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $lockedPayment->academic_year_id,
                'student_id' => $lockedPayment->student_id,
                'fee_id' => $lockedPayment->fee_id,
                'receipt_no' => $refundReceiptNo,
                'category' => $lockedPayment->category,
                'title' => "রিফান্ড: {$lockedPayment->title}",
                'amount' => -$refundAmount,
                'is_refund' => true,
                'reversed_payment_id' => $lockedPayment->id,
                'payment_method' => $lockedPayment->payment_method,
                'transaction_ref' => $refundTxRef,
                'collected_by_user_id' => $actor?->id,
                'collected_by_name' => $actor?->name ?? 'হিসাবরক্ষক',
                'collected_by_role' => $actor?->role ?? 'institution_admin',
                'source' => StudentFeePayment::SOURCE_INSTITUTION_PANEL,
                'notes' => $reason,
                'paid_at' => now(),
            ]);

            AccountTransaction::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $lockedPayment->academic_year_id,
                'fee_id' => $lockedPayment->fee_id,
                'voucher_no' => 'VCH-REV-'.date('Ymd').'-'.strtoupper(Str::random(5)),
                'type' => 'expense',
                'is_reversal' => true,
                'category_name' => 'ফি রিফান্ড / রিভার্সাল',
                'title' => "রিফান্ড ({$lockedPayment->receipt_no}) — {$reason}",
                'amount' => $refundAmount,
                'payment_method' => $lockedPayment->payment_method,
                'transaction_ref' => $refundTxRef,
                'party_name' => $lockedPayment->student?->name,
                'transaction_date' => now()->toDateString(),
                'notes' => $reason,
                'recorded_by' => $actor?->name ?? 'হিসাবরক্ষক',
                'recorded_by_user_id' => $actor?->id,
            ]);

            return $refundPayment;
        });
    }

    public function inferCategory(string $title): string
    {
        $lower = mb_strtolower($title);
        if (str_contains($lower, 'পরীক্ষা') || str_contains($lower, 'exam')) {
            return 'পরীক্ষার ফি';
        }
        if (str_contains($lower, 'আবাসিক') || str_contains($lower, 'হোস্টেল') || str_contains($lower, 'hostel')) {
            return 'আবাসিক ফি';
        }
        if (str_contains($lower, 'ভর্তি') || str_contains($lower, 'admission')) {
            return 'ভর্তি ফি';
        }
        if (str_contains($lower, 'সেশন') || str_contains($lower, 'session')) {
            return 'সেশন ফি';
        }
        if (str_contains($lower, 'পরিবহন') || str_contains($lower, 'transport') || str_contains($lower, 'বাস')) {
            return 'পরিবহন ফি';
        }
        if (str_contains($lower, 'মাসিক') || str_contains($lower, 'বেতন') || str_contains($lower, 'tuition') || str_contains($lower, 'monthly')) {
            return 'মাসিক বেতন';
        }

        return 'অন্যান্য ফি';
    }

    private function resolveActiveAcademicYearId(Institution $institution): ?int
    {
        $year = AcademicYear::where('institution_id', $institution->id)
            ->where('is_active', true)
            ->first();

        return $year?->id;
    }
}
