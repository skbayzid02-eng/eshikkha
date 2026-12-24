<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\Student;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ComplaintApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $expectedType = $this->resolveExpectedComplainantType($request);

        if (! $user || $user->role !== $expectedType) {
            return response()->json([
                'message' => 'এই অভিযোগ তালিকা দেখার অনুমতি নেই।',
            ], 403);
        }

        $complaints = Complaint::with([
            'institution:id,name,code',
            'student:id,name,roll_number',
            'histories' => fn ($q) => $q->where('is_internal', false)->latest('id'),
        ])
            ->where('complainant_type', $expectedType)
            ->where(function ($query) use ($user, $expectedType): void {
                $query->where('complainant_user_id', $user->id);

                if ($expectedType === 'teacher' && $user->teacher) {
                    $query->orWhere('teacher_id', $user->teacher->id);
                } elseif ($expectedType === 'student' && $user->student) {
                    $query->orWhere('student_id', $user->student->id);
                }
            })
            ->latest('id')
            ->get()
            ->map(fn (Complaint $complaint): array => $this->serializeComplaint($complaint))
            ->values();

        return response()->json([
            'support_contact' => [
                'phone' => Complaint::SUPPORT_PHONE,
                'email' => Complaint::SUPPORT_EMAIL,
            ],
            'complaints' => $complaints,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $expectedType = $this->resolveExpectedComplainantType($request);

        if (! $user || $user->role !== $expectedType) {
            return response()->json([
                'message' => 'এই পোর্টাল থেকে অভিযোগ দাখিল করার অনুমতি নেই।',
            ], 403);
        }

        $validated = $request->validate([
            'category' => ['nullable', Rule::in(Complaint::CATEGORIES)],
            'problem_area' => ['nullable', 'string', 'max:120'],
            'priority' => ['nullable', Rule::in(Complaint::PRIORITIES)],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:4000'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'phone' => ['nullable', 'string', 'max:40'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif,mp4,mov,webm,3gp,mkv,avi,pdf,doc,docx'],
            'attachments_base64' => ['nullable', 'array', 'max:5'],
            'attachments_base64.*.name' => ['nullable', 'string', 'max:200'],
            'attachments_base64.*.mime' => ['nullable', 'string', 'max:120'],
            'attachments_base64.*.data' => ['required_with:attachments_base64', 'string'],
        ]);

        // 183: Enforce strict per-file (10 MB) and combined total (20 MB) limits & safe extensions for Base64 uploads
        $maxPerFileBytes = 10 * 1024 * 1024;
        $maxTotalBytes = 20 * 1024 * 1024;
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'mov', 'webm', '3gp', 'mkv', 'avi', 'pdf', 'doc', 'docx'];
        $totalBytes = 0;

        if ($request->hasFile('attachments')) {
            foreach ((array) $request->file('attachments') as $uploadedFile) {
                if ($uploadedFile && $uploadedFile->isValid()) {
                    $totalBytes += (int) $uploadedFile->getSize();
                }
            }
        }

        if (! empty($validated['attachments_base64'])) {
            foreach ($validated['attachments_base64'] as $item) {
                $name = trim((string) ($item['name'] ?? ''));
                $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
                if ($ext !== '' && ! in_array($ext, $allowedExts, true)) {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'invalid_attachment_type',
                        'message' => 'শুধুমাত্র ছবি, PDF বা ভিডিও ফাইল সংযুক্ত করা যাবে।',
                    ], 422);
                }

                $rawB64 = (string) ($item['data'] ?? '');
                if (str_contains($rawB64, ',')) {
                    $rawB64 = substr($rawB64, strpos($rawB64, ',') + 1);
                }
                $decoded = base64_decode($rawB64, true);
                if ($decoded === false || $decoded === '') {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'invalid_attachment_data',
                        'message' => 'অবৈধ সংযুক্তি ফাইল ডেটা।',
                    ], 422);
                }
                $size = strlen($decoded);
                if ($size > $maxPerFileBytes) {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'attachment_too_large',
                        'message' => 'প্রতিটি ফাইলের আকার সর্বোচ্চ ১০ মেগাবাইট (10 MB) হতে পারবে।',
                    ], 422);
                }
                $totalBytes += $size;
            }
        }

        if ($totalBytes > $maxTotalBytes) {
            return response()->json([
                'success' => false,
                'error_code' => 'total_attachments_too_large',
                'message' => 'সব সংযুক্তি মিলিয়ে মোট আকার সর্বোচ্চ ২০ মেগাবাইট (20 MB) হতে পারবে।',
            ], 422);
        }

        $storedAttachments = array_merge(
            $request->hasFile('attachments') ? Complaint::storeUploadedAttachments((array) $request->file('attachments')) : [],
            ! empty($validated['attachments_base64']) ? Complaint::storeBase64Attachments($validated['attachments_base64']) : []
        );

        $institutionId = $user->institution_id;
        $teacherId = null;
        $studentId = null;

        if ($expectedType === 'teacher') {
            $teacher = $user->teacher;
            $teacherId = $teacher?->id;
            $institutionId = $teacher?->institution_id ?? $institutionId;
        } elseif ($expectedType === 'student') {
            $student = $user->student;
            $studentId = $student?->id;
            $institutionId = $student?->institution_id ?? $institutionId;
        } elseif ($expectedType === 'guardian') {
            $linkedChild = null;
            if (! empty($validated['student_id'])) {
                $linkedChild = $user->children()
                    ->where('students.id', (int) $validated['student_id'])
                    ->first();
            }

            if (! $linkedChild) {
                $linkedChild = $user->children()->first();
            }

            if ($linkedChild instanceof Student) {
                $studentId = $linkedChild->id;
                $institutionId = $linkedChild->institution_id ?? $institutionId;
            }
        }

        $complaint = DB::transaction(function () use ($user, $expectedType, $validated, $institutionId, $teacherId, $studentId, $storedAttachments): Complaint {
            $complaint = Complaint::create([
                'ticket_no' => Complaint::generateTicketNumber(),
                'complainant_type' => $expectedType,
                'institution_id' => $institutionId,
                'teacher_id' => $teacherId,
                'student_id' => $studentId,
                'complainant_user_id' => $user->id,
                'complainant_name' => $user->name,
                'complainant_phone' => filled($validated['phone'] ?? null) ? trim((string) $validated['phone']) : $user->phone,
                'complainant_email' => $user->email,
                'category' => $validated['category'] ?? 'general',
                'problem_area' => filled($validated['problem_area'] ?? null) ? trim((string) $validated['problem_area']) : null,
                'priority' => $validated['priority'] ?? 'medium',
                'status' => 'open',
                'subject' => trim($validated['subject']),
                'description' => trim($validated['description']),
                'attachments' => ! empty($storedAttachments) ? $storedAttachments : null,
                'created_by_user_id' => $user->id,
            ]);

            $complaint->recordHistory(
                action: 'submitted',
                note: 'মোবাইল অ্যাপ থেকে নতুন অভিযোগ দাখিল করা হয়েছে।',
                fromStatus: null,
                toStatus: 'open',
                actor: $user,
                isInternal: false
            );

            return $complaint;
        });

        ActivityLogger::record(
            'support',
            'complaint.submitted_via_app',
            "{$complaint->complainantTypeLabel()} অভিযোগ {$complaint->ticket_no} ({$complaint->subject}) অ্যাপ থেকে দাখিল হয়েছে।",
            $complaint,
            $complaint->institution_id,
            [
                'ticket_no' => $complaint->ticket_no,
                'complainant_type' => $complaint->complainant_type,
                'priority' => $complaint->priority,
                'status' => $complaint->status,
            ],
            'info',
            $user
        );

        $complaint->load([
            'institution:id,name,code',
            'student:id,name,roll_number',
            'histories' => fn ($q) => $q->where('is_internal', false)->latest('id'),
        ]);

        return response()->json([
            'message' => "আপনার অভিযোগ ({$complaint->ticket_no}) সফলভাবে গৃহীত হয়েছে।",
            'complaint' => $this->serializeComplaint($complaint),
        ], 201);
    }

    private function resolveExpectedComplainantType(Request $request): string
    {
        if ($request->is('api/teacher/*')) {
            return 'teacher';
        }

        if ($request->is('api/student/*')) {
            return 'student';
        }

        return 'guardian';
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeComplaint(Complaint $complaint): array
    {
        return [
            'id' => $complaint->id,
            'ticket_no' => $complaint->ticket_no,
            'complainant_type' => $complaint->complainant_type,
            'complainant_type_label' => $complaint->complainantTypeLabel(),
            'category' => $complaint->category,
            'category_label' => $complaint->categoryLabel(),
            'problem_area' => $complaint->problem_area,
            'priority' => $complaint->priority,
            'priority_label' => $complaint->priorityLabel(),
            'status' => $complaint->status,
            'status_label' => $complaint->statusLabel(),
            'subject' => $complaint->subject,
            'description' => $complaint->description,
            'attachments' => $complaint->normalizedAttachments(),
            'resolution_summary' => $complaint->resolution_summary,
            'institution' => $complaint->institution ? [
                'id' => $complaint->institution->id,
                'name' => $complaint->institution->name,
                'code' => $complaint->institution->code,
            ] : null,
            'student' => $complaint->student ? [
                'id' => $complaint->student->id,
                'name' => $complaint->student->name,
                'roll_number' => $complaint->student->roll_number,
            ] : null,
            'resolved_at' => $complaint->resolved_at?->toIso8601String(),
            'created_at' => $complaint->created_at?->toIso8601String(),
            'histories' => $complaint->histories->map(fn ($history): array => [
                'id' => $history->id,
                'action' => $history->action,
                'action_label' => $history->actionLabel(),
                'actor_name' => $history->actor_name,
                'from_status' => $history->from_status,
                'to_status' => $history->to_status,
                'note' => $history->note,
                'created_at' => $history->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
