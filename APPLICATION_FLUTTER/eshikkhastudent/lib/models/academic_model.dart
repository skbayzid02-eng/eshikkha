class InternalAssessmentItem {
  final String name;
  final int marksObtained;
  final int totalMarks;
  final String display;
  final double? attendanceRate;

  InternalAssessmentItem({
    required this.name,
    required this.marksObtained,
    required this.totalMarks,
    required this.display,
    required this.attendanceRate,
  });

  factory InternalAssessmentItem.fromJson(Map<String, dynamic> json) {
    return InternalAssessmentItem(
      name: json['name']?.toString() ?? '',
      marksObtained: (json['marks_obtained'] as num?)?.toInt() ?? 0,
      totalMarks: (json['total_marks'] as num?)?.toInt() ?? 0,
      display: json['display']?.toString() ?? '',
      attendanceRate: (json['attendance_rate'] as num?)?.toDouble(),
    );
  }
}

class AcademicSubjectMark {
  final int id;
  final String subject;
  final int credits;
  final int totalMarks;
  final int internalMarks;
  final int theoryMarks;
  final int practicalMarks;
  final int obtainedMarks;
  final int highestMarks;
  final String? grade;
  final double? gradePoint;
  final double? attendanceRate;
  final String? status;
  final List<InternalAssessmentItem> internalItems;

  AcademicSubjectMark({
    required this.id,
    required this.subject,
    required this.credits,
    required this.totalMarks,
    required this.internalMarks,
    required this.theoryMarks,
    required this.practicalMarks,
    required this.obtainedMarks,
    required this.highestMarks,
    required this.grade,
    required this.gradePoint,
    required this.attendanceRate,
    required this.status,
    required this.internalItems,
  });

  factory AcademicSubjectMark.fromJson(Map<String, dynamic> json) {
    final itemsList = json['internal_items'] as List? ?? [];
    final rawGrade = json['grade']?.toString().trim();
    final rawStatus = json['status']?.toString().trim();

    return AcademicSubjectMark(
      id: (json['id'] as num?)?.toInt() ?? 0,
      subject: json['subject']?.toString() ?? '',
      credits: (json['credits'] as num?)?.toInt() ?? 0,
      totalMarks: (json['total_marks'] as num?)?.toInt() ?? 0,
      internalMarks: (json['internal_marks'] as num?)?.toInt() ?? 0,
      theoryMarks: (json['theory_marks'] as num?)?.toInt() ?? 0,
      practicalMarks: (json['practical_marks'] as num?)?.toInt() ?? 0,
      obtainedMarks: (json['obtained_marks'] as num?)?.toInt() ?? 0,
      highestMarks: (json['highest_marks'] as num?)?.toInt() ?? 0,
      grade: (rawGrade != null && rawGrade.isNotEmpty) ? rawGrade : null,
      gradePoint: (json['grade_point'] as num?)?.toDouble(),
      attendanceRate: (json['attendance_rate'] as num?)?.toDouble(),
      status: (rawStatus != null && rawStatus.isNotEmpty) ? rawStatus : null,
      internalItems: itemsList.map((e) => InternalAssessmentItem.fromJson(e)).toList(),
    );
  }
}

class AcademicMeritPosition {
  final int sectionRank;
  final int classRank;
  final int totalStudentsSection;
  final int totalStudentsClass;
  final String badge;
  final String description;

  AcademicMeritPosition({
    required this.sectionRank,
    required this.classRank,
    required this.totalStudentsSection,
    required this.totalStudentsClass,
    required this.badge,
    required this.description,
  });

  factory AcademicMeritPosition.fromJson(Map<String, dynamic> json) {
    return AcademicMeritPosition(
      sectionRank: (json['section_rank'] as num?)?.toInt() ?? 0,
      classRank: (json['class_rank'] as num?)?.toInt() ?? 0,
      totalStudentsSection: (json['total_students_section'] as num?)?.toInt() ?? 0,
      totalStudentsClass: (json['total_students_class'] as num?)?.toInt() ?? 0,
      badge: json['badge']?.toString() ?? '',
      description: json['description']?.toString() ?? '',
    );
  }
}

class AcademicDetails {
  final bool hasResults;
  final Map<String, dynamic> student;
  final String examName;
  final int examId;
  final String examDate;
  final String startDate;
  final String endDate;
  final String sessionYear;
  final List<AcademicSubjectMark> subjectMarks;
  final int totalMarksPossible;
  final int totalMarksObtained;
  final String grade;
  final double? gpa;
  final double? cgpa;
  final String gpaCgpaLabel;
  final String totalMarks;
  final double percentage;
  final AcademicMeritPosition meritPosition;
  final String status;
  final String remarks;
  final String pdfMarksheetUrl;
  final List<Map<String, dynamic>> yearWiseHistory;

  AcademicDetails({
    this.hasResults = false,
    required this.student,
    required this.examName,
    required this.examId,
    required this.examDate,
    required this.startDate,
    required this.endDate,
    required this.sessionYear,
    required this.subjectMarks,
    required this.totalMarksPossible,
    required this.totalMarksObtained,
    required this.grade,
    required this.gpa,
    required this.cgpa,
    required this.gpaCgpaLabel,
    required this.totalMarks,
    required this.percentage,
    required this.meritPosition,
    required this.status,
    required this.remarks,
    required this.pdfMarksheetUrl,
    this.yearWiseHistory = const [],
  });

  factory AcademicDetails.fromJson(Map<String, dynamic> json) {
    final subList = json['subject_marks'] as List? ?? [];
    final subjects = subList.map((e) => AcademicSubjectMark.fromJson(e)).toList();
    final historyRaw = json['year_wise_history'] as List? ?? [];
    final history = historyRaw
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
    final totalPossible = (json['total_marks_possible'] as num?)?.toInt() ?? 0;
    final totalObtained = (json['total_marks_obtained'] as num?)?.toInt() ?? 0;
    final gpaVal = (json['gpa'] as num?)?.toDouble();
    final cgpaVal = (json['cgpa'] as num?)?.toDouble();
    final pctVal = (json['percentage'] as num?)?.toDouble() ?? 0.0;
    final hasRes = json['has_results'] == true || subjects.isNotEmpty || totalPossible > 0;
    final rawGrade = json['grade']?.toString().trim();
    final rawStatus = json['status']?.toString().trim();

    return AcademicDetails(
      hasResults: hasRes,
      student: json['student'] is Map ? Map<String, dynamic>.from(json['student'] as Map) : {},
      examName: (json['exam_name'] ?? '').toString(),
      examId: (json['exam_id'] as num?)?.toInt() ?? 0,
      examDate: (json['exam_date'] ?? '').toString(),
      startDate: (json['start_date'] ?? '').toString(),
      endDate: (json['end_date'] ?? '').toString(),
      sessionYear: (json['session_year'] ?? '').toString(),
      subjectMarks: subjects,
      totalMarksPossible: totalPossible,
      totalMarksObtained: totalObtained,
      grade: (rawGrade != null && rawGrade.isNotEmpty) ? rawGrade : '',
      gpa: gpaVal,
      cgpa: cgpaVal,
      gpaCgpaLabel: (json['gpa_cgpa_label'] ?? '').toString(),
      totalMarks: (json['total_marks'] ?? (hasRes ? '$totalObtained / $totalPossible (${pctVal.toStringAsFixed(1)}%)' : '')).toString(),
      percentage: pctVal,
      meritPosition: AcademicMeritPosition.fromJson(
        json['merit_position'] is Map ? Map<String, dynamic>.from(json['merit_position'] as Map) : {},
      ),
      status: (rawStatus != null && rawStatus.isNotEmpty) ? rawStatus : (hasRes ? '' : 'no_results'),
      remarks: (json['remarks'] ?? '').toString(),
      pdfMarksheetUrl: (json['pdf_marksheet_url'] ?? '').toString(),
      yearWiseHistory: history,
    );
  }
}
