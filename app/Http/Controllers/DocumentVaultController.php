<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\DocumentVerificationLog;
use App\Models\Institution;
use App\Models\InstitutionDocument;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentVaultController extends Controller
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

        $activeYear = $institution->academicYears()->where('is_current', true)->first()
            ?? $institution->academicYears()->latest('id')->first();

        if ($activeYear) {
            session(['active_academic_year_id' => $activeYear->id]);
        }

        return $activeYear;
    }

    /**
     * Institution Panel: Secure Student & Teacher Document Management Vault.
     */
    public function index(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allInstitutions = Institution::orderBy('name')->get();
        $allAcademicYears = $institution->academicYears()->orderByDesc('is_current')->orderByDesc('id')->get();

        $activeTab = $request->query('tab', 'student_required');
        if (! in_array($activeTab, ['student_required', 'teacher_certificate', 'appointment_letter', 'other_important'], true)) {
            $activeTab = 'student_required';
        }

        $students = $institution->students()
            ->with('academicClass')
            ->where('status', 'active')
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->get();

        $teachers = $institution->teachers()
            ->orderBy('name')
            ->get();

        $allDocuments = $institution->documents()
            ->with(['student.academicClass', 'teacher'])
            ->latest('id')
            ->get();

        $studentDocs = $allDocuments->where('document_category', InstitutionDocument::CATEGORY_STUDENT_REQUIRED)->values();
        $teacherCertDocs = $allDocuments->where('document_category', InstitutionDocument::CATEGORY_TEACHER_CERTIFICATE)->values();
        $appointmentDocs = $allDocuments->where('document_category', InstitutionDocument::CATEGORY_APPOINTMENT_LETTER)->values();
        $otherDocs = $allDocuments->where('document_category', InstitutionDocument::CATEGORY_OTHER_IMPORTANT)->values();

        $stats = [
            'total_documents' => $allDocuments->count(),
            'student_docs_count' => $studentDocs->count(),
            'teacher_certs_count' => $teacherCertDocs->count(),
            'appointments_count' => $appointmentDocs->count(),
            'other_docs_count' => $otherDocs->count(),
            'verified_count' => $allDocuments->where('is_verified', true)->count(),
            'total_size_mb' => round(((int) $allDocuments->sum('file_size')) / 1048576, 2),
        ];

        return view('institution.documents', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'students',
            'teachers',
            'allDocuments',
            'studentDocs',
            'teacherCertDocs',
            'appointmentDocs',
            'otherDocs',
            'stats'
        ));
    }

    /**
     * Securely upload and store a document on private local disk with SHA-256 checksum.
     */
    public function store(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'owner_type' => 'required|in:student,teacher,institution',
            'student_id' => [
                'required_if:owner_type,student',
                'nullable',
                'integer',
                Rule::exists('students', 'id')->where('institution_id', $institution->id),
            ],
            'teacher_id' => [
                'required_if:owner_type,teacher',
                'nullable',
                'integer',
                Rule::exists('teachers', 'id')->where('institution_id', $institution->id),
            ],
            'document_category' => 'required|in:student_required,teacher_certificate,appointment_letter,other_important',
            'title' => 'required|string|max:255',
            'document_number' => 'nullable|string|max:100',
            'issue_date' => 'nullable|date',
            'expiry_date' => 'nullable|date|after_or_equal:issue_date',
            'document_file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,doc,docx|max:10240',
            'is_confidential' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $studentId = null;
        $teacherId = null;

        if ($validated['owner_type'] === 'student') {
            $student = $institution->students()->findOrFail($validated['student_id']);
            $studentId = $student->id;
        } elseif ($validated['owner_type'] === 'teacher') {
            $teacher = $institution->teachers()->findOrFail($validated['teacher_id']);
            $teacherId = $teacher->id;
        }

        $file = $request->file('document_file');

        // Inspect actual file content MIME type (prevents spoofed file extensions)
        $allowedMimes = [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ];
        $detectedMime = (string) $file->getMimeType();
        if (! in_array($detectedMime, $allowedMimes, true)) {
            throw ValidationException::withMessages([
                'document_file' => "অননুমোদিত ফাইল কন্টেন্ট ({$detectedMime})। শুধুমাত্র PDF, JPG, PNG, WEBP বা DOC/DOCX আপলোড করুন।",
            ]);
        }

        // Detect duplicate upload via SHA-256 checksum before storing file
        $checksum = hash_file('sha256', $file->getRealPath());
        $duplicateDoc = InstitutionDocument::where('institution_id', $institution->id)
            ->where('sha256_checksum', $checksum)
            ->first();

        if ($duplicateDoc) {
            throw ValidationException::withMessages([
                'document_file' => "এই একই ফাইলটি ইতিমধ্যেই ভল্টে সংরক্ষিত আছে ('{$duplicateDoc->title}')।",
            ]);
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $storedName = Str::uuid()->toString().'.'.$extension;
        $directory = "private_documents/inst_{$institution->id}";
        $safeOriginalName = preg_replace('/[^\pL\pN\.\-_ ]+/u', '_', basename((string) $file->getClientOriginalName())) ?: $storedName;

        $filePath = Storage::disk('local')->putFileAs($directory, $file, $storedName);

        $document = InstitutionDocument::create([
            'institution_id' => $institution->id,
            'owner_type' => $validated['owner_type'],
            'student_id' => $studentId,
            'teacher_id' => $teacherId,
            'document_category' => $validated['document_category'],
            'title' => trim($validated['title']),
            'document_number' => $validated['document_number'] ?? null,
            'issue_date' => $validated['issue_date'] ?? null,
            'expiry_date' => $validated['expiry_date'] ?? null,
            'disk' => 'local',
            'file_path' => $filePath,
            'original_name' => $safeOriginalName,
            'mime_type' => $detectedMime,
            'file_size' => (int) $file->getSize(),
            'sha256_checksum' => $checksum,
            'is_confidential' => $request->boolean('is_confidential', true),
            'is_verified' => false,
            'uploaded_by' => Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন',
            'notes' => $validated['notes'] ?? null,
        ]);

        ActivityLogger::record(
            'document',
            'document.uploaded',
            "নিরাপদ ভল্টে নতুন ডকুমেন্ট '{$document->title}' ({$document->categoryLabel()}) আপলোড করা হয়েছে।",
            $document,
            $institution->id,
            ['category' => $document->document_category, 'sha256' => $checksum],
            'success'
        );

        return redirect()
            ->route('institution.documents', ['tab' => $document->document_category])
            ->with('success', "ডকুমেন্ট '{$document->title}' নিরাপদে সংরক্ষণ করা হয়েছে!");
    }

    /**
     * Authenticated, Tenant-Isolated Secure File Download.
     */
    public function download(InstitutionDocument $document): StreamedResponse
    {
        $institution = $this->getActiveInstitution();
        if ($document->institution_id !== $institution->id) {
            abort(404);
        }

        if ($document->is_confidential && ! Auth::user()?->hasInstitutionPermission('view_confidential_documents')) {
            abort(403, 'গোপনীয় ডকুমেন্ট ডাউনলোডের অনুমতি আপনার রোলে নেই।');
        }

        $disk = $document->disk ?: 'local';
        if (! Storage::disk($disk)->exists($document->file_path)) {
            abort(404, 'ডকুমেন্ট ফাইলটি সার্ভারে পাওয়া যায়নি।');
        }

        ActivityLogger::record(
            'document',
            'document.downloaded',
            "ডকুমেন্ট '{$document->title}' ডাউনলোড করা হয়েছে।",
            $document,
            $institution->id,
            [
                'original_name' => $document->original_name,
                'user_id' => Auth::id(),
                'ip' => request()->ip(),
                'sha256_checksum' => $document->sha256_checksum,
            ],
            'info'
        );

        return Storage::disk($disk)->download($document->file_path, $document->original_name);
    }

    /**
     * Toggle Document Verification Status and record verification history.
     */
    public function toggleVerify(InstitutionDocument $document): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($document->institution_id !== $institution->id) {
            abort(404);
        }

        $nextVerified = ! $document->is_verified;
        $document->update([
            'is_verified' => $nextVerified,
            'verified_by' => $nextVerified ? (Auth::user()?->name ?? 'অ্যাডমিন') : null,
            'verified_at' => $nextVerified ? now() : null,
        ]);

        DocumentVerificationLog::create([
            'institution_id' => $institution->id,
            'institution_document_id' => $document->id,
            'action' => $nextVerified ? 'verified' : 'unverified',
            'verified_by_user_id' => Auth::id(),
            'ip_address' => request()->ip(),
        ]);

        return redirect()
            ->route('institution.documents', ['tab' => $document->document_category])
            ->with('success', $nextVerified ? "ডকুমেন্ট '{$document->title}' যাচাইকৃত হিসেবে চিহ্নিত হয়েছে।" : "ডকুমেন্ট '{$document->title}' এর যাচাই স্ট্যাটাস বাতিল করা হয়েছে।");
    }

    /**
     * Permanently delete document record and private file from storage.
     */
    public function destroy(InstitutionDocument $document): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($document->institution_id !== $institution->id) {
            abort(404);
        }

        $category = $document->document_category;
        $title = $document->title;
        $disk = $document->disk ?: 'local';

        if ($document->file_path && Storage::disk($disk)->exists($document->file_path)) {
            Storage::disk($disk)->delete($document->file_path);
        }

        $document->delete();

        return redirect()
            ->route('institution.documents', ['tab' => $category])
            ->with('success', "ডকুমেন্ট '{$title}' স্থায়ীভাবে মুছে ফেলা হয়েছে।");
    }

    /**
     * Printable Document Inventory Register.
     */
    public function print(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $category = $request->query('category');

        $documents = $institution->documents()
            ->with(['student.academicClass', 'teacher'])
            ->when($category, fn ($q) => $q->where('document_category', $category))
            ->latest('id')
            ->get();

        return view('institution.documents_print', compact(
            'institution',
            'category',
            'documents'
        ));
    }
}
