<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamResultRevision;
use App\Models\Institution;
use App\Models\ResultEngineSetting;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResultEngineService
{
    /**
     * Supported grading scales for Bangladeshi institutions.
     *
     * @return array<string, array{label: string, short_label: string, max_gpa: float, default_pass: float, grades: array<int, string>}>
     */
    public function availableScales(): array
    {
        return [
            'bd_5' => [
                'label' => 'বাংলাদেশ শিক্ষা বোর্ড / NCTB (GPA 5.00 স্কেল)',
                'short_label' => 'NCTB 5.00',
                'max_gpa' => 5.0,
                'default_pass' => 33.0,
                'grades' => ['A+', 'A', 'A-', 'B', 'C', 'D', 'F'],
            ],
            'uni_4' => [
                'label' => 'বিশ্ববিদ্যালয় / UGC স্ট্যান্ডার্ড (CGPA 4.00 স্কেল)',
                'short_label' => 'UGC 4.00',
                'max_gpa' => 4.0,
                'default_pass' => 40.0,
                'grades' => ['A+', 'A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'D', 'F'],
            ],
            'percentage' => [
                'label' => 'শতকরা / বিভাগ ভিত্তিক মূল্যায়ন (Division Scale)',
                'short_label' => 'Division %',
                'max_gpa' => 5.0,
                'default_pass' => 33.0,
                'grades' => ['Star', '1st', '2nd', '3rd', 'F'],
            ],
        ];
    }

    /**
     * Evaluate a single subject score into grade, grade point, percentage, and pass status.
     * Supports optional institution-specific custom grading tiers: [['min' => 80, 'grade' => 'A+', 'gp' => 5.0], ...].
     *
     * @param  list<array{min: float|int, grade: string, gp: float|int}>|null  $customScale
     * @return array{grade: string, grade_point: float, percentage: float, passed: bool}
     */
    public function evaluateSubject(
        float $obtained,
        float $total,
        string $scale = 'bd_5',
        float $passPercentage = 33.0,
        ?array $customScale = null
    ): array {
        $percentage = $total > 0 ? round(($obtained / $total) * 100, 2) : 0.0;

        if ($percentage < $passPercentage) {
            return [
                'grade' => 'F',
                'grade_point' => 0.0,
                'percentage' => $percentage,
                'passed' => false,
            ];
        }

        if (! empty($customScale)) {
            $sorted = collect($customScale)->sortByDesc('min')->values();
            foreach ($sorted as $tier) {
                if ($percentage >= (float) ($tier['min'] ?? 0)) {
                    return [
                        'grade' => (string) ($tier['grade'] ?? 'D'),
                        'grade_point' => (float) ($tier['gp'] ?? 1.0),
                        'percentage' => $percentage,
                        'passed' => true,
                    ];
                }
            }
        }

        if ($scale === 'uni_4') {
            [$grade, $gp] = match (true) {
                $percentage >= 80 => ['A+', 4.00],
                $percentage >= 75 => ['A', 3.75],
                $percentage >= 70 => ['A-', 3.50],
                $percentage >= 65 => ['B+', 3.25],
                $percentage >= 60 => ['B', 3.00],
                $percentage >= 55 => ['B-', 2.75],
                $percentage >= 50 => ['C+', 2.50],
                $percentage >= 45 => ['C', 2.25],
                default => ['D', 2.00],
            };

            return [
                'grade' => $grade,
                'grade_point' => $gp,
                'percentage' => $percentage,
                'passed' => true,
            ];
        }

        if ($scale === 'percentage') {
            [$grade, $gp] = match (true) {
                $percentage >= 80 => ['Star', 5.00],
                $percentage >= 60 => ['1st', 4.00],
                $percentage >= 45 => ['2nd', 3.00],
                default => ['3rd', 2.00],
            };

            return [
                'grade' => $grade,
                'grade_point' => $gp,
                'percentage' => $percentage,
                'passed' => true,
            ];
        }

        [$grade, $gp] = match (true) {
            $percentage >= 80 => ['A+', 5.00],
            $percentage >= 70 => ['A', 4.00],
            $percentage >= 60 => ['A-', 3.50],
            $percentage >= 50 => ['B', 3.00],
            $percentage >= 40 => ['C', 2.00],
            default => ['D', 1.00],
        };

        return [
            'grade' => $grade,
            'grade_point' => $gp,
            'percentage' => $percentage,
            'passed' => true,
        ];
    }

    /**
     * Derive overall letter grade from GPA and scale.
     */
    public function letterGradeFromGpa(float $gpa, string $scale = 'bd_5', bool $hasFail = false, float $overallPercentage = 0.0): string
    {
        if ($hasFail) {
            return 'F';
        }

        if ($scale === 'uni_4') {
            return match (true) {
                $gpa >= 4.00 => 'A+',
                $gpa >= 3.75 => 'A',
                $gpa >= 3.50 => 'A-',
                $gpa >= 3.25 => 'B+',
                $gpa >= 3.00 => 'B',
                $gpa >= 2.75 => 'B-',
                $gpa >= 2.50 => 'C+',
                $gpa >= 2.25 => 'C',
                $gpa >= 2.00 => 'D',
                default => 'F',
            };
        }

        if ($scale === 'percentage') {
            return match (true) {
                $overallPercentage >= 80 => 'Star',
                $overallPercentage >= 60 => '1st',
                $overallPercentage >= 45 => '2nd',
                default => '3rd',
            };
        }

        return match (true) {
            $gpa >= 5.00 => 'A+',
            $gpa >= 4.00 => 'A',
            $gpa >= 3.50 => 'A-',
            $gpa >= 3.00 => 'B',
            $gpa >= 2.00 => 'C',
            $gpa >= 1.00 => 'D',
            default => 'F',
        };
    }

    /**
     * Get or initialize ResultEngineSetting for an exam.
     */
    public function getSettingForExam(Institution $institution, Exam $exam): ResultEngineSetting
    {
        return ResultEngineSetting::firstOrNew(
            [
                'institution_id' => $institution->id,
                'exam_id' => $exam->id,
            ],
            [
                'grading_scale' => $this->defaultScaleForInstitution($institution),
                'pass_percentage' => $this->defaultScaleForInstitution($institution) === 'uni_4' ? 40.0 : 33.0,
                'optional_subject_name' => null,
                'is_published' => false,
                'processed_count' => 0,
            ]
        );
    }

    /**
     * Pick a sensible default grading scale based on institution type.
     */
    public function defaultScaleForInstitution(Institution $institution): string
    {
        return in_array($institution->type, ['university', 'engineering_college', 'medical_college'], true)
            ? 'uni_4'
            : 'bd_5';
    }

    /**
     * Run the full Result Engine for an exam:
     * recalculates subject grades, subject highest marks, student summaries, GPA/CGPA, and class/section merit ranks.
     *
     * @return array{processed_students: int, passed_count: int, failed_count: int, setting: ResultEngineSetting}
     */
    public function processExam(
        Institution $institution,
        Exam $exam,
        string $gradingScale = 'bd_5',
        float $passPercentage = 33.0,
        ?string $optionalSubjectName = null
    ): array {
        $scales = $this->availableScales();
        if (! isset($scales[$gradingScale])) {
            $gradingScale = 'bd_5';
        }
        $maxGpa = $scales[$gradingScale]['max_gpa'];
        $normalizedOptional = $optionalSubjectName !== null && trim($optionalSubjectName) !== ''
            ? mb_strtolower(trim($optionalSubjectName))
            : null;

        return DB::transaction(function () use ($institution, $exam, $gradingScale, $passPercentage, $optionalSubjectName, $normalizedOptional, $maxGpa): array {
            /** @var Collection<int, ExamResult> $results */
            $results = ExamResult::where('institution_id', $institution->id)
                ->where('exam_id', $exam->id)
                ->with('student')
                ->get();

            // 1. Subject-wise highest marks across the exam
            $subjectHighest = [];
            foreach ($results as $row) {
                $key = mb_strtolower(trim((string) $row->subject_name));
                $current = (float) $row->obtained_marks;
                if (! isset($subjectHighest[$key]) || $current > $subjectHighest[$key]) {
                    $subjectHighest[$key] = $current;
                }
            }

            // 2. Re-evaluate every ExamResult row with selected scale, pass%, and subject highest marks
            foreach ($results as $row) {
                $eval = $this->evaluateSubject(
                    (float) $row->obtained_marks,
                    (float) $row->total_marks,
                    $gradingScale,
                    $passPercentage
                );
                $subjectKey = mb_strtolower(trim((string) $row->subject_name));
                $highest = $subjectHighest[$subjectKey] ?? (float) $row->obtained_marks;

                if (
                    $row->grade !== $eval['grade'] ||
                    abs((float) $row->grade_point - $eval['grade_point']) > 0.001 ||
                    abs((float) $row->highest_marks - $highest) > 0.001
                ) {
                    $row->grade = $eval['grade'];
                    $row->grade_point = $eval['grade_point'];
                    $row->highest_marks = $highest;
                    $row->save();
                }
            }

            // 3. Evaluate each student
            $groupedByStudent = $results->groupBy('student_id');
            $studentEvaluations = [];

            foreach ($groupedByStudent as $studentId => $studentRows) {
                /** @var Student|null $student */
                $student = $studentRows->first()?->student;
                if (! $student) {
                    continue;
                }

                $totalPossible = (float) $studentRows->sum('total_marks');
                $totalObtained = (float) $studentRows->sum('obtained_marks');
                $overallPercentage = $totalPossible > 0 ? round(($totalObtained / $totalPossible) * 100, 2) : 0.0;

                $mandatoryRows = $studentRows->filter(function (ExamResult $r) use ($normalizedOptional): bool {
                    if ($normalizedOptional === null) {
                        return true;
                    }

                    return mb_strtolower(trim((string) $r->subject_name)) !== $normalizedOptional;
                });

                $optionalRows = $studentRows->filter(function (ExamResult $r) use ($normalizedOptional): bool {
                    if ($normalizedOptional === null) {
                        return false;
                    }

                    return mb_strtolower(trim((string) $r->subject_name)) === $normalizedOptional;
                });

                if ($mandatoryRows->isEmpty()) {
                    $mandatoryRows = $studentRows;
                    $optionalRows = collect();
                }

                $failedMandatory = $mandatoryRows->filter(fn (ExamResult $r): bool => $r->grade === 'F');
                $hasFail = $failedMandatory->isNotEmpty();

                if ($hasFail) {
                    $overallGpa = 0.0;
                } else {
                    $baseGpa = (float) $mandatoryRows->avg('grade_point');
                    $bonusGpa = 0.0;

                    if ($optionalRows->isNotEmpty() && $gradingScale === 'bd_5') {
                        $optionalGp = (float) $optionalRows->avg('grade_point');
                        if ($optionalGp > 2.0) {
                            $bonusGpa = ($optionalGp - 2.0) / max(1, $mandatoryRows->count());
                        }
                    }

                    $overallGpa = round(min($maxGpa, $baseGpa + $bonusGpa), 2);
                }

                $overallGrade = $this->letterGradeFromGpa($overallGpa, $gradingScale, $hasFail, $overallPercentage);
                $status = $hasFail ? 'failed' : 'passed';

                $studentEvaluations[] = [
                    'student_id' => (int) $studentId,
                    'section_id' => $student->section_id,
                    'roll_sort' => (int) preg_replace('/\D+/', '', (string) $student->roll_number) ?: 999999,
                    'roll_raw' => (string) $student->roll_number,
                    'total_possible' => $totalPossible,
                    'total_obtained' => $totalObtained,
                    'percentage' => $overallPercentage,
                    'gpa' => $overallGpa,
                    'grade' => $overallGrade,
                    'status' => $status,
                    'failed_count' => $failedMandatory->count(),
                ];
            }

            // 4. Sort for Merit Ranking: passed first -> GPA desc -> total obtained desc -> percentage desc -> roll asc
            usort($studentEvaluations, function (array $a, array $b): int {
                $passCmp = ($b['status'] === 'passed' ? 1 : 0) <=> ($a['status'] === 'passed' ? 1 : 0);
                if ($passCmp !== 0) {
                    return $passCmp;
                }

                $gpaCmp = $b['gpa'] <=> $a['gpa'];
                if ($gpaCmp !== 0) {
                    return $gpaCmp;
                }

                $marksCmp = $b['total_obtained'] <=> $a['total_obtained'];
                if ($marksCmp !== 0) {
                    return $marksCmp;
                }

                $pctCmp = $b['percentage'] <=> $a['percentage'];
                if ($pctCmp !== 0) {
                    return $pctCmp;
                }

                return $a['roll_sort'] <=> $b['roll_sort'];
            });

            $totalInClass = count($studentEvaluations);
            $sectionTotals = [];
            foreach ($studentEvaluations as $eval) {
                $secKey = $eval['section_id'] ?? 0;
                $sectionTotals[$secKey] = ($sectionTotals[$secKey] ?? 0) + 1;
            }

            $sectionRankCounters = [];
            $passedCount = 0;
            $failedCount = 0;
            $processedStudentIds = [];

            foreach ($studentEvaluations as $index => $eval) {
                $classRank = $index + 1;
                $secKey = $eval['section_id'] ?? 0;
                $sectionRankCounters[$secKey] = ($sectionRankCounters[$secKey] ?? 0) + 1;
                $sectionRank = $sectionRankCounters[$secKey];

                if ($eval['status'] === 'passed') {
                    $passedCount++;
                    $remarks = match (true) {
                        $eval['gpa'] >= $maxGpa => "অসাধারণ ফলাফল! সর্বোচ্চ গ্রেড ({$eval['grade']}) অর্জন করেছে। মেধাক্রম #{$classRank}।",
                        $eval['percentage'] >= 70 => "চমৎকার ফলাফল ({$eval['grade']} / GPA {$eval['gpa']})। মেধাক্রম #{$classRank}।",
                        $eval['percentage'] >= 50 => "ভালো ফলাফল ({$eval['grade']})। আরও উন্নতির সুযোগ রয়েছে।",
                        default => "উত্তীর্ণ ({$eval['grade']})। নিয়মিত অনুশীলন প্রয়োজন।",
                    };
                } else {
                    $failedCount++;
                    $remarks = "অকৃতকার্য — {$eval['failed_count']}টি বাধ্যতামূলক বিষয়ে অনুত্তীর্ণ। বিশেষ মনোযোগ প্রয়োজন।";
                }

                $processedStudentIds[] = $eval['student_id'];

                StudentExamSummary::updateOrCreate(
                    [
                        'institution_id' => $institution->id,
                        'exam_id' => $exam->id,
                        'student_id' => $eval['student_id'],
                    ],
                    [
                        'total_marks_possible' => $eval['total_possible'],
                        'total_marks_obtained' => $eval['total_obtained'],
                        'percentage' => $eval['percentage'],
                        'gpa' => $eval['gpa'],
                        'cgpa' => $eval['gpa'],
                        'grade' => $eval['grade'],
                        'section_merit_rank' => $sectionRank,
                        'class_merit_rank' => $classRank,
                        'total_students_section' => $sectionTotals[$secKey] ?? $totalInClass,
                        'total_students_class' => $totalInClass,
                        'status' => $eval['status'],
                        'remarks' => $remarks,
                    ]
                );
            }

            // Clean up stale summaries if any student's marks were removed
            $staleQuery = StudentExamSummary::where('institution_id', $institution->id)
                ->where('exam_id', $exam->id);
            if (! empty($processedStudentIds)) {
                $staleQuery->whereNotIn('student_id', $processedStudentIds);
            }
            $staleQuery->delete();

            // 5. Persist ResultEngineSetting
            $setting = ResultEngineSetting::updateOrCreate(
                [
                    'institution_id' => $institution->id,
                    'exam_id' => $exam->id,
                ],
                [
                    'grading_scale' => $gradingScale,
                    'pass_percentage' => $passPercentage,
                    'optional_subject_name' => $optionalSubjectName !== null && trim($optionalSubjectName) !== ''
                        ? trim($optionalSubjectName)
                        : null,
                    'last_processed_at' => now(),
                    'processed_count' => $totalInClass,
                ]
            );

            return [
                'processed_students' => $totalInClass,
                'passed_count' => $passedCount,
                'failed_count' => $failedCount,
                'setting' => $setting,
            ];
        });
    }

    /**
     * Save bulk marks for one subject across multiple students and immediately re-run the engine.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function saveBulkMarks(
        Institution $institution,
        Exam $exam,
        string $subjectName,
        float $totalMarks,
        ?int $subjectId,
        array $rows,
        ?AcademicYear $activeYear = null,
        ?User $actor = null,
        ?string $editReason = null,
        ?string $ipAddress = null
    ): int {
        $setting = $this->getSettingForExam($institution, $exam);
        $workflowStatus = $setting->workflow_status
            ?: ($setting->is_published ? ResultEngineSetting::STATUS_PUBLISHED : ResultEngineSetting::STATUS_DRAFT);

        if (($setting->is_published || $workflowStatus === ResultEngineSetting::STATUS_PUBLISHED)
            && $actor !== null
            && ! $actor->hasInstitutionPermission('edit_published_results')) {
            abort(403, 'প্রকাশিত ফলাফল সংশোধনের বিশেষ অনুমতি (edit_published_results) আপনার রোলে নেই।');
        }

        $scale = $setting->grading_scale ?: $this->defaultScaleForInstitution($institution);
        $passPct = $setting->pass_percentage > 0 ? (float) $setting->pass_percentage : 33.0;
        $customScale = is_array($setting->custom_grading_scale) ? $setting->custom_grading_scale : null;
        $yearId = $exam->academic_year_id ?: $activeYear?->id;
        $cleanSubjectName = trim($subjectName);

        $savedCount = DB::transaction(function () use (
            $institution,
            $exam,
            $cleanSubjectName,
            $totalMarks,
            $subjectId,
            $rows,
            $scale,
            $passPct,
            $customScale,
            $yearId,
            $workflowStatus,
            $actor,
            $editReason,
            $ipAddress
        ): int {
            $studentIds = collect($rows)
                ->pluck('student_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $validStudentIds = Student::where('institution_id', $institution->id)
                ->whereIn('id', $studentIds)
                ->pluck('id')
                ->flip();

            $existingResults = ExamResult::where('institution_id', $institution->id)
                ->where('exam_id', $exam->id)
                ->where('subject_name', $cleanSubjectName)
                ->whereIn('student_id', $validStudentIds->keys())
                ->get()
                ->keyBy('student_id');

            $count = 0;

            foreach ($rows as $rowIndex => $row) {
                $studentId = (int) ($row['student_id'] ?? 0);
                if (! $validStudentIds->has($studentId)) {
                    continue;
                }

                $hasTheory = isset($row['theory_marks']) && $row['theory_marks'] !== '' && $row['theory_marks'] !== null;
                $hasPractical = isset($row['practical_marks']) && $row['practical_marks'] !== '' && $row['practical_marks'] !== null;
                $hasInternal = isset($row['internal_marks']) && $row['internal_marks'] !== '' && $row['internal_marks'] !== null;
                $hasObtained = isset($row['obtained_marks']) && $row['obtained_marks'] !== '' && $row['obtained_marks'] !== null;

                if (! $hasTheory && ! $hasPractical && ! $hasInternal && ! $hasObtained) {
                    continue;
                }

                $theory = $hasTheory ? max(0.0, (float) $row['theory_marks']) : 0.0;
                $practical = $hasPractical ? max(0.0, (float) $row['practical_marks']) : 0.0;
                $internal = $hasInternal ? max(0.0, (float) $row['internal_marks']) : 0.0;

                $obtained = ($hasTheory || $hasPractical || $hasInternal)
                    ? round($theory + $practical + $internal, 2)
                    : round(max(0.0, (float) $row['obtained_marks']), 2);

                // Strictly reject marks exceeding Full Marks (never silently cap)
                if ($obtained > $totalMarks) {
                    throw ValidationException::withMessages([
                        "rows.{$rowIndex}" => "শিক্ষার্থী #{$studentId}-এর মোট প্রাপ্ত নম্বর ({$obtained}) পূর্ণমান ({$totalMarks}) অতিক্রম করতে পারবে না।",
                    ]);
                }

                $eval = $this->evaluateSubject($obtained, $totalMarks, $scale, $passPct, $customScale);

                $existing = $existingResults->get($studentId);
                $oldMarks = $existing ? (float) $existing->obtained_marks : null;
                $oldGrade = $existing?->grade;

                $result = ExamResult::updateOrCreate(
                    [
                        'institution_id' => $institution->id,
                        'exam_id' => $exam->id,
                        'student_id' => $studentId,
                        'subject_name' => $cleanSubjectName,
                    ],
                    [
                        'academic_year_id' => $yearId,
                        'exam_type_id' => $exam->exam_type_id,
                        'subject_id' => $subjectId,
                        'total_marks' => (int) round($totalMarks),
                        'theory_marks' => $theory,
                        'practical_marks' => $practical,
                        'internal_marks' => $internal,
                        'obtained_marks' => $obtained,
                        'grade' => $eval['grade'],
                        'grade_point' => $eval['grade_point'],
                    ]
                );

                // Record revision history when an existing result is modified
                if ($existing !== null && ($oldMarks !== $obtained || $oldGrade !== $eval['grade'])) {
                    ExamResultRevision::create([
                        'institution_id' => $institution->id,
                        'exam_id' => $exam->id,
                        'exam_result_id' => $result->id,
                        'student_id' => $studentId,
                        'subject_name' => $cleanSubjectName,
                        'old_obtained_marks' => $oldMarks,
                        'new_obtained_marks' => $obtained,
                        'old_grade' => $oldGrade,
                        'new_grade' => $eval['grade'],
                        'workflow_status_at_edit' => $workflowStatus,
                        'reason' => $editReason,
                        'edited_by_user_id' => $actor?->id,
                        'ip_address' => $ipAddress,
                    ]);
                }

                $count++;
            }

            return $count;
        });

        if ($savedCount > 0) {
            $this->processExam(
                $institution,
                $exam,
                $scale,
                $passPct,
                $setting->optional_subject_name
            );
        }

        return $savedCount;
    }

    /**
     * Build complete tabulation, merit list, KPI, grade distribution, and subject analytics for an exam.
     *
     * @return array<string, mixed>
     */
    public function buildExamReport(
        Institution $institution,
        Exam $exam,
        ?int $sectionId = null,
        ?string $statusFilter = null
    ): array {
        $setting = $this->getSettingForExam($institution, $exam);
        $scale = $setting->grading_scale ?: $this->defaultScaleForInstitution($institution);
        $passPct = $setting->pass_percentage > 0 ? (float) $setting->pass_percentage : 33.0;
        $scales = $this->availableScales();
        $maxGpa = $scales[$scale]['max_gpa'] ?? 5.0;
        $normalizedOptional = $setting->optional_subject_name
            ? mb_strtolower(trim($setting->optional_subject_name))
            : null;

        $results = ExamResult::where('institution_id', $institution->id)
            ->where('exam_id', $exam->id)
            ->with(['student.section', 'student.academicClass'])
            ->get();

        $summariesByStudent = StudentExamSummary::where('institution_id', $institution->id)
            ->where('exam_id', $exam->id)
            ->get()
            ->keyBy('student_id');

        // Build subject catalog from exam results
        $subjectCatalog = [];
        foreach ($results as $row) {
            $name = trim((string) $row->subject_name);
            if ($name === '') {
                continue;
            }
            if (! isset($subjectCatalog[$name])) {
                $subjectCatalog[$name] = [
                    'name' => $name,
                    'full_marks' => (float) $row->total_marks,
                    'highest_marks' => (float) $row->obtained_marks,
                    'is_optional' => $normalizedOptional !== null && mb_strtolower($name) === $normalizedOptional,
                ];
            } else {
                $subjectCatalog[$name]['full_marks'] = max($subjectCatalog[$name]['full_marks'], (float) $row->total_marks);
                $subjectCatalog[$name]['highest_marks'] = max($subjectCatalog[$name]['highest_marks'], (float) $row->obtained_marks);
            }
        }
        $subjects = array_values($subjectCatalog);

        // Build per-student rows
        $grouped = $results->groupBy('student_id');
        $allRows = [];

        foreach ($grouped as $studentId => $studentResults) {
            /** @var Student|null $student */
            $student = $studentResults->first()?->student;
            if (! $student) {
                continue;
            }

            if ($sectionId !== null && (int) $student->section_id !== $sectionId) {
                continue;
            }

            $marksBySubject = [];
            $subjectDetails = [];
            $failedSubjects = [];

            foreach ($studentResults as $r) {
                $subName = trim((string) $r->subject_name);
                $eval = $this->evaluateSubject((float) $r->obtained_marks, (float) $r->total_marks, $scale, $passPct);
                $isOptional = $normalizedOptional !== null && mb_strtolower($subName) === $normalizedOptional;

                $entry = [
                    'subject_name' => $subName,
                    'total_marks' => (float) $r->total_marks,
                    'theory_marks' => (float) $r->theory_marks,
                    'practical_marks' => (float) $r->practical_marks,
                    'internal_marks' => (float) $r->internal_marks,
                    'obtained_marks' => (float) $r->obtained_marks,
                    'highest_marks' => $subjectCatalog[$subName]['highest_marks'] ?? (float) $r->obtained_marks,
                    'grade' => $eval['grade'],
                    'grade_point' => $eval['grade_point'],
                    'passed' => $eval['passed'],
                    'is_optional' => $isOptional,
                ];

                $marksBySubject[$subName] = $entry;
                $subjectDetails[] = $entry;

                if (! $eval['passed'] && ! $isOptional) {
                    $failedSubjects[] = $subName;
                }
            }

            /** @var StudentExamSummary|null $summary */
            $summary = $summariesByStudent->get($studentId);
            $totalPossible = (float) $studentResults->sum('total_marks');
            $totalObtained = (float) $studentResults->sum('obtained_marks');
            $percentage = $totalPossible > 0 ? round(($totalObtained / $totalPossible) * 100, 2) : 0.0;

            $mandatoryEntries = array_values(array_filter($subjectDetails, fn (array $e): bool => ! $e['is_optional']));
            if (empty($mandatoryEntries)) {
                $mandatoryEntries = $subjectDetails;
            }
            $optionalEntries = array_values(array_filter($subjectDetails, fn (array $e): bool => $e['is_optional']));

            $hasFail = ! empty($failedSubjects);
            if ($hasFail) {
                $gpa = 0.0;
            } else {
                $baseGpa = array_sum(array_column($mandatoryEntries, 'grade_point')) / max(1, count($mandatoryEntries));
                $bonus = 0.0;
                if (! empty($optionalEntries) && $scale === 'bd_5') {
                    $optGp = array_sum(array_column($optionalEntries, 'grade_point')) / count($optionalEntries);
                    if ($optGp > 2.0) {
                        $bonus = ($optGp - 2.0) / max(1, count($mandatoryEntries));
                    }
                }
                $gpa = round(min($maxGpa, $baseGpa + $bonus), 2);
            }

            $grade = $this->letterGradeFromGpa($gpa, $scale, $hasFail, $percentage);
            $status = $hasFail ? 'failed' : 'passed';

            $allRows[] = [
                'student_id' => $student->id,
                'student_name' => $student->name,
                'roll_number' => $student->roll_number,
                'admission_number' => $student->admission_number,
                'father_name' => $student->father_name,
                'mother_name' => $student->mother_name,
                'class_name' => $student->academicClass?->name ?? $exam->academicClass?->name ?? 'N/A',
                'section_id' => $student->section_id,
                'section_name' => $student->section?->name ?? 'সাধারণ',
                'roll_sort' => (int) preg_replace('/\D+/', '', (string) $student->roll_number) ?: 999999,
                'marks_by_subject' => $marksBySubject,
                'subject_details' => $subjectDetails,
                'subjects_count' => count($subjectDetails),
                'total_possible' => $totalPossible,
                'total_obtained' => round($totalObtained, 2),
                'percentage' => $percentage,
                'gpa' => $gpa,
                'grade' => $grade,
                'status' => $status,
                'failed_subjects' => $failedSubjects,
                'failed_count' => count($failedSubjects),
                'class_merit_rank' => $summary?->class_merit_rank,
                'section_merit_rank' => $summary?->section_merit_rank,
                'remarks' => $summary?->remarks ?? ($hasFail ? 'অকৃতকার্য' : "উত্তীর্ণ ({$grade})"),
            ];
        }

        // Rank consistently in memory too (even before explicit process button click)
        usort($allRows, function (array $a, array $b): int {
            $passCmp = ($b['status'] === 'passed' ? 1 : 0) <=> ($a['status'] === 'passed' ? 1 : 0);
            if ($passCmp !== 0) {
                return $passCmp;
            }

            $gpaCmp = $b['gpa'] <=> $a['gpa'];
            if ($gpaCmp !== 0) {
                return $gpaCmp;
            }

            $marksCmp = $b['total_obtained'] <=> $a['total_obtained'];
            if ($marksCmp !== 0) {
                return $marksCmp;
            }

            return $a['roll_sort'] <=> $b['roll_sort'];
        });

        $secRankCounter = [];
        foreach ($allRows as $idx => &$row) {
            $row['computed_rank'] = $idx + 1;
            $row['class_merit_rank'] = $row['class_merit_rank'] ?: ($idx + 1);
            $sk = $row['section_id'] ?? 0;
            $secRankCounter[$sk] = ($secRankCounter[$sk] ?? 0) + 1;
            $row['section_merit_rank'] = $row['section_merit_rank'] ?: $secRankCounter[$sk];
        }
        unset($row);

        // Compute KPIs & distributions on unfiltered-by-status set
        $totalStudents = count($allRows);
        $passedRows = array_values(array_filter($allRows, fn (array $r): bool => $r['status'] === 'passed'));
        $failedRows = array_values(array_filter($allRows, fn (array $r): bool => $r['status'] === 'failed'));
        $passedCount = count($passedRows);
        $failedCount = count($failedRows);
        $passRate = $totalStudents > 0 ? round(($passedCount / $totalStudents) * 100, 1) : 0.0;

        $topGradeLabel = $scale === 'percentage' ? 'Star' : 'A+';
        $topGradeCount = count(array_filter($allRows, fn (array $r): bool => $r['grade'] === $topGradeLabel));
        $avgGpa = $totalStudents > 0 ? round(array_sum(array_column($allRows, 'gpa')) / $totalStudents, 2) : 0.0;
        $avgPercentage = $totalStudents > 0 ? round(array_sum(array_column($allRows, 'percentage')) / $totalStudents, 1) : 0.0;

        $highestRow = $passedRows[0] ?? ($allRows[0] ?? null);

        // Grade distribution
        $gradeOrder = $scales[$scale]['grades'] ?? ['A+', 'A', 'A-', 'B', 'C', 'D', 'F'];
        $gradeDistribution = [];
        foreach ($gradeOrder as $g) {
            $cnt = count(array_filter($allRows, fn (array $r): bool => $r['grade'] === $g));
            $gradeDistribution[] = [
                'grade' => $g,
                'count' => $cnt,
                'percentage' => $totalStudents > 0 ? round(($cnt / $totalStudents) * 100, 1) : 0.0,
            ];
        }

        // Subject-wise analytics
        $subjectAnalytics = [];
        foreach ($subjects as $sub) {
            $subName = $sub['name'];
            $scores = [];
            $subPassed = 0;
            $subFailed = 0;

            foreach ($allRows as $r) {
                if (! isset($r['marks_by_subject'][$subName])) {
                    continue;
                }
                $entry = $r['marks_by_subject'][$subName];
                $scores[] = $entry['obtained_marks'];
                if ($entry['passed']) {
                    $subPassed++;
                } else {
                    $subFailed++;
                }
            }

            $appeared = count($scores);
            $subjectAnalytics[] = [
                'subject_name' => $subName,
                'full_marks' => $sub['full_marks'],
                'is_optional' => $sub['is_optional'],
                'appeared' => $appeared,
                'passed' => $subPassed,
                'failed' => $subFailed,
                'pass_rate' => $appeared > 0 ? round(($subPassed / $appeared) * 100, 1) : 0.0,
                'highest' => $appeared > 0 ? max($scores) : 0.0,
                'lowest' => $appeared > 0 ? min($scores) : 0.0,
                'average' => $appeared > 0 ? round(array_sum($scores) / $appeared, 1) : 0.0,
            ];
        }

        // Apply optional status filter for table rendering
        $displayRows = $allRows;
        if ($statusFilter === 'passed') {
            $displayRows = $passedRows;
        } elseif ($statusFilter === 'failed') {
            $displayRows = $failedRows;
        }

        return [
            'setting' => $setting,
            'scale' => $scale,
            'scale_info' => $scales[$scale] ?? $scales['bd_5'],
            'pass_percentage' => $passPct,
            'subjects' => $subjects,
            'rows' => $displayRows,
            'all_rows' => $allRows,
            'top_three' => array_slice($passedRows, 0, 3),
            'kpis' => [
                'total_students' => $totalStudents,
                'passed_count' => $passedCount,
                'failed_count' => $failedCount,
                'pass_rate' => $passRate,
                'top_grade_label' => $topGradeLabel,
                'top_grade_count' => $topGradeCount,
                'avg_gpa' => $avgGpa,
                'avg_percentage' => $avgPercentage,
                'highest_total' => $highestRow['total_obtained'] ?? 0.0,
                'highest_possible' => $highestRow['total_possible'] ?? 0.0,
                'topper_name' => $highestRow['student_name'] ?? '—',
                'topper_roll' => $highestRow['roll_number'] ?? '—',
            ],
            'grade_distribution' => $gradeDistribution,
            'subject_analytics' => $subjectAnalytics,
        ];
    }

    /**
     * Build a weighted combined result report across multiple exams (e.g., Half Yearly 30% + Annual 70%).
     *
     * @param  array<int, float>  $examWeights  Map of exam_id => weight
     * @return array<string, mixed>
     */
    public function buildCombinedReport(
        Institution $institution,
        array $examWeights,
        string $gradingScale = 'bd_5',
        float $passPercentage = 33.0
    ): array {
        $cleanWeights = [];
        foreach ($examWeights as $examId => $weight) {
            $w = (float) $weight;
            if ($w > 0) {
                $cleanWeights[(int) $examId] = $w;
            }
        }

        if (empty($cleanWeights)) {
            return ['exams' => [], 'rows' => [], 'total_weight' => 0];
        }

        $exams = Exam::where('institution_id', $institution->id)
            ->whereIn('id', array_keys($cleanWeights))
            ->with('academicClass')
            ->get()
            ->keyBy('id');

        $validWeights = [];
        foreach ($cleanWeights as $examId => $weight) {
            if ($exams->has($examId)) {
                $validWeights[$examId] = $weight;
            }
        }

        $weightSum = array_sum($validWeights);
        if ($weightSum <= 0) {
            return ['exams' => [], 'rows' => [], 'total_weight' => 0];
        }

        $results = ExamResult::where('institution_id', $institution->id)
            ->whereIn('exam_id', array_keys($validWeights))
            ->with(['student.section', 'student.academicClass'])
            ->get();

        $scales = $this->availableScales();
        $maxGpa = $scales[$gradingScale]['max_gpa'] ?? 5.0;

        $byStudent = $results->groupBy('student_id');
        $combinedRows = [];

        foreach ($byStudent as $studentId => $stuResults) {
            /** @var Student|null $student */
            $student = $stuResults->first()?->student;
            if (! $student) {
                continue;
            }

            $examBreakdowns = [];
            $weightedPercentage = 0.0;
            $weightedGpa = 0.0;
            $anyFail = false;

            foreach ($validWeights as $examId => $weight) {
                $normalizedW = $weight / $weightSum;
                $rowsForExam = $stuResults->where('exam_id', $examId);

                if ($rowsForExam->isEmpty()) {
                    $examBreakdowns[$examId] = [
                        'obtained' => 0.0,
                        'possible' => 0.0,
                        'percentage' => 0.0,
                        'gpa' => 0.0,
                        'present' => false,
                    ];

                    continue;
                }

                $possible = (float) $rowsForExam->sum('total_marks');
                $obtained = (float) $rowsForExam->sum('obtained_marks');
                $pct = $possible > 0 ? ($obtained / $possible) * 100 : 0.0;

                $examHasFail = false;
                $gps = [];
                foreach ($rowsForExam as $r) {
                    $ev = $this->evaluateSubject((float) $r->obtained_marks, (float) $r->total_marks, $gradingScale, $passPercentage);
                    if (! $ev['passed']) {
                        $examHasFail = true;
                    }
                    $gps[] = $ev['grade_point'];
                }

                $examGpa = $examHasFail ? 0.0 : round(min($maxGpa, array_sum($gps) / max(1, count($gps))), 2);
                if ($examHasFail) {
                    $anyFail = true;
                }

                $weightedPercentage += $pct * $normalizedW;
                $weightedGpa += $examGpa * $normalizedW;

                $examBreakdowns[$examId] = [
                    'obtained' => round($obtained, 2),
                    'possible' => round($possible, 2),
                    'percentage' => round($pct, 2),
                    'gpa' => $examGpa,
                    'present' => true,
                ];
            }

            $finalPercentage = round($weightedPercentage, 2);
            $finalGpa = $anyFail ? 0.0 : round(min($maxGpa, $weightedGpa), 2);
            $finalGrade = $this->letterGradeFromGpa($finalGpa, $gradingScale, $anyFail, $finalPercentage);

            $combinedRows[] = [
                'student_id' => $student->id,
                'student_name' => $student->name,
                'roll_number' => $student->roll_number,
                'section_name' => $student->section?->name ?? 'সাধারণ',
                'class_name' => $student->academicClass?->name ?? 'N/A',
                'roll_sort' => (int) preg_replace('/\D+/', '', (string) $student->roll_number) ?: 999999,
                'exam_breakdowns' => $examBreakdowns,
                'final_percentage' => $finalPercentage,
                'final_gpa' => $finalGpa,
                'final_grade' => $finalGrade,
                'status' => $anyFail ? 'failed' : 'passed',
            ];
        }

        usort($combinedRows, function (array $a, array $b): int {
            $passCmp = ($b['status'] === 'passed' ? 1 : 0) <=> ($a['status'] === 'passed' ? 1 : 0);
            if ($passCmp !== 0) {
                return $passCmp;
            }

            $gpaCmp = $b['final_gpa'] <=> $a['final_gpa'];
            if ($gpaCmp !== 0) {
                return $gpaCmp;
            }

            $pctCmp = $b['final_percentage'] <=> $a['final_percentage'];
            if ($pctCmp !== 0) {
                return $pctCmp;
            }

            return $a['roll_sort'] <=> $b['roll_sort'];
        });

        foreach ($combinedRows as $i => &$row) {
            $row['rank'] = $i + 1;
        }
        unset($row);

        $selectedExamsList = [];
        foreach ($validWeights as $examId => $weight) {
            $ex = $exams->get($examId);
            $selectedExamsList[] = [
                'id' => $ex->id,
                'title' => $ex->title,
                'class_name' => $ex->academicClass?->name ?? '',
                'weight' => $weight,
                'normalized_percent' => round(($weight / $weightSum) * 100, 1),
            ];
        }

        return [
            'exams' => $selectedExamsList,
            'rows' => $combinedRows,
            'total_weight' => $weightSum,
        ];
    }
}
