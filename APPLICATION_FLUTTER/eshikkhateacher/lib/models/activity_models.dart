import 'academic_models.dart';
import 'teacher_profile.dart';

int _asInt(dynamic v, [int fallback = 0]) {
  if (v == null) return fallback;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString()) ?? fallback;
}

int? _asIntOrNull(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

String _shortDate(dynamic value) {
  if (value == null) return '';
  final s = value.toString();
  return s.length >= 10 ? s.substring(0, 10) : s;
}

class DashboardStats {
  final int totalClasses;
  final int totalStudents;
  final int attendanceTodayCount;
  final int todayRoutinesCount;
  final int todayReportsCount;
  final int homeworkCount;
  final int unreadMessagesCount;
  final int pendingLeavesCount;

  const DashboardStats({
    required this.totalClasses,
    required this.totalStudents,
    required this.attendanceTodayCount,
    required this.todayRoutinesCount,
    required this.todayReportsCount,
    required this.homeworkCount,
    required this.unreadMessagesCount,
    required this.pendingLeavesCount,
  });

  factory DashboardStats.fromJson(Map<String, dynamic> json) {
    return DashboardStats(
      totalClasses: _asInt(json['total_classes']),
      totalStudents: _asInt(json['total_students']),
      attendanceTodayCount: _asInt(json['attendance_today_count']),
      todayRoutinesCount: _asInt(json['today_routines_count']),
      todayReportsCount: _asInt(json['today_reports_count']),
      homeworkCount: _asInt(json['homework_count']),
      unreadMessagesCount: _asInt(json['unread_messages_count']),
      pendingLeavesCount: _asInt(json['pending_leaves_count']),
    );
  }
}

class DashboardData {
  final TeacherProfile teacher;
  final InstitutionInfo? institution;
  final String todayDate;
  final String todayDay;
  final DashboardStats stats;
  final List<ClassRoutineModel> todayRoutines;
  final List<AcademicClassModel> classes;
  final List<NoticeModel> recentNotices;
  final bool isOfflineCached;
  final String? cachedAt;

  const DashboardData({
    required this.teacher,
    this.institution,
    required this.todayDate,
    required this.todayDay,
    required this.stats,
    required this.todayRoutines,
    required this.classes,
    required this.recentNotices,
    this.isOfflineCached = false,
    this.cachedAt,
  });

  factory DashboardData.fromJson(Map<String, dynamic> json) {
    return DashboardData(
      teacher: TeacherProfile.fromJson(
        (json['teacher'] as Map<String, dynamic>?) ?? const {},
      ),
      institution: json['institution'] is Map<String, dynamic>
          ? InstitutionInfo.fromJson(json['institution'] as Map<String, dynamic>)
          : null,
      todayDate: _shortDate(json['today_date']),
      todayDay: (json['today_day'] ?? '').toString(),
      stats: DashboardStats.fromJson(
        (json['stats'] as Map<String, dynamic>?) ?? const {},
      ),
      todayRoutines: (json['today_routines'] is List ? json['today_routines'] as List : const [])
          .whereType<Map<String, dynamic>>()
          .map(ClassRoutineModel.fromJson)
          .toList(),
      classes: (json['classes'] is List ? json['classes'] as List : const [])
          .whereType<Map<String, dynamic>>()
          .map(AcademicClassModel.fromJson)
          .toList(),
      recentNotices: (json['recent_notices'] is List ? json['recent_notices'] as List : const [])
          .whereType<Map<String, dynamic>>()
          .map(NoticeModel.fromJson)
          .toList(),
      isOfflineCached: json['offline_cached'] == true,
      cachedAt: json['cached_at']?.toString(),
    );
  }
}

class ClassReportModel {
  final int id;
  final int? teacherId;
  final String teacherName;
  final String? teacherDesignation;
  final int academicClassId;
  final String className;
  final int? sectionId;
  final String? sectionName;
  final String subjectName;
  final String? bookName;
  final String? chapterName;
  final String? pageNumber;
  final int periodNumber;
  final String date;
  final bool classConducted;
  final String planType; // completed, cancelled, planned
  final String timelineStatus; // past, today, upcoming
  final String? cancellationReason;
  final String? topicsCovered;
  final String? homeworkAssigned;
  final String? nextClassPlan;
  final String? nextClassDate;
  final String? remarks;
  final bool canEdit;

  const ClassReportModel({
    required this.id,
    this.teacherId,
    required this.teacherName,
    this.teacherDesignation,
    required this.academicClassId,
    required this.className,
    this.sectionId,
    this.sectionName,
    required this.subjectName,
    this.bookName,
    this.chapterName,
    this.pageNumber,
    required this.periodNumber,
    required this.date,
    required this.classConducted,
    required this.planType,
    required this.timelineStatus,
    this.cancellationReason,
    this.topicsCovered,
    this.homeworkAssigned,
    this.nextClassPlan,
    this.nextClassDate,
    this.remarks,
    required this.canEdit,
  });

  factory ClassReportModel.fromJson(Map<String, dynamic> json) {
    final cls = json['academic_class'] as Map<String, dynamic>?;
    final sec = json['section'] as Map<String, dynamic>?;
    final conducted = json['class_conducted'] == true || json['class_conducted'] == 1;
    return ClassReportModel(
      id: _asInt(json['id']),
      teacherId: _asIntOrNull(json['teacher_id']),
      teacherName: (json['teacher_name'] ?? 'শিক্ষক').toString(),
      teacherDesignation: json['teacher_designation']?.toString(),
      academicClassId: _asInt(json['academic_class_id']),
      className: (cls?['name'] ?? 'শ্রেণি').toString(),
      sectionId: _asIntOrNull(json['section_id']),
      sectionName: sec?['name']?.toString(),
      subjectName: (json['subject_name'] ?? '').toString(),
      bookName: json['book_name']?.toString(),
      chapterName: json['chapter_name']?.toString(),
      pageNumber: json['page_number']?.toString(),
      periodNumber: _asInt(json['period_number'], 1),
      date: _shortDate(json['date']),
      classConducted: conducted,
      planType: (json['plan_type'] ?? (conducted ? 'completed' : 'cancelled')).toString(),
      timelineStatus: (json['timeline_status'] ?? 'today').toString(),
      cancellationReason: json['cancellation_reason']?.toString(),
      topicsCovered: json['topics_covered']?.toString(),
      homeworkAssigned: json['homework_assigned']?.toString(),
      nextClassPlan: json['next_class_plan']?.toString(),
      nextClassDate: json['next_class_date'] != null ? _shortDate(json['next_class_date']) : null,
      remarks: json['remarks']?.toString(),
      canEdit: json['can_edit'] == true,
    );
  }
}

class HomeworkModel {
  final int id;
  final int? teacherId;
  final String teacherName;
  final String? teacherDesignation;
  final int academicClassId;
  final String className;
  final int? sectionId;
  final String? sectionName;
  final String subject;
  final String? bookName;
  final String? chapterName;
  final String? pageNumber;
  final String title;
  final String description;
  final String assignedDate;
  final String dueDate;
  final int totalMarks;
  final String status;
  final int submissionsCount;
  final int gradedCount;
  final String timelineStatus; // past, today, upcoming
  final bool canEdit;

  const HomeworkModel({
    required this.id,
    this.teacherId,
    required this.teacherName,
    this.teacherDesignation,
    required this.academicClassId,
    required this.className,
    this.sectionId,
    this.sectionName,
    required this.subject,
    this.bookName,
    this.chapterName,
    this.pageNumber,
    required this.title,
    required this.description,
    required this.assignedDate,
    required this.dueDate,
    required this.totalMarks,
    required this.status,
    this.submissionsCount = 0,
    this.gradedCount = 0,
    required this.timelineStatus,
    required this.canEdit,
  });

  factory HomeworkModel.fromJson(Map<String, dynamic> json) {
    final cls = json['academic_class'] as Map<String, dynamic>?;
    final sec = json['section'] as Map<String, dynamic>?;
    final due = _shortDate(json['due_date']);
    final assigned = json['assigned_date'] != null ? _shortDate(json['assigned_date']) : due;
    return HomeworkModel(
      id: _asInt(json['id']),
      teacherId: _asIntOrNull(json['teacher_id']),
      teacherName: (json['teacher_name'] ?? 'শিক্ষক').toString(),
      teacherDesignation: json['teacher_designation']?.toString(),
      academicClassId: _asInt(json['academic_class_id']),
      className: (cls?['name'] ?? 'শ্রেণি').toString(),
      sectionId: _asIntOrNull(json['section_id']),
      sectionName: sec?['name']?.toString(),
      subject: (json['subject'] ?? '').toString(),
      bookName: json['book_name']?.toString(),
      chapterName: json['chapter_name']?.toString(),
      pageNumber: json['page_number']?.toString(),
      title: (json['title'] ?? '').toString(),
      description: (json['description'] ?? '').toString(),
      assignedDate: assigned,
      dueDate: due,
      totalMarks: _asInt(json['total_marks'], 100),
      status: (json['status'] ?? 'pending').toString(),
      submissionsCount: _asInt(json['submissions_count'], 0),
      gradedCount: _asInt(json['graded_count'], 0),
      timelineStatus: (json['timeline_status'] ?? 'today').toString(),
      canEdit: json['can_edit'] == true,
    );
  }
}

class HomeworkSubmissionModel {
  final int id;
  final int homeworkId;
  final int studentId;
  final String studentName;
  final int? rollNumber;
  final String? sectionName;
  final String? answerText;
  final String? attachmentUrl;
  final String? attachmentName;
  final String? attachmentType;
  final String status; // submitted, checked, graded
  final int? marksObtained;
  final int totalMarks;
  final String? teacherFeedback;
  final String? submittedAt;
  final String? gradedAt;

  const HomeworkSubmissionModel({
    required this.id,
    required this.homeworkId,
    required this.studentId,
    required this.studentName,
    this.rollNumber,
    this.sectionName,
    this.answerText,
    this.attachmentUrl,
    this.attachmentName,
    this.attachmentType,
    required this.status,
    this.marksObtained,
    required this.totalMarks,
    this.teacherFeedback,
    this.submittedAt,
    this.gradedAt,
  });

  factory HomeworkSubmissionModel.fromJson(Map<String, dynamic> json) {
    return HomeworkSubmissionModel(
      id: _asInt(json['id']),
      homeworkId: _asInt(json['homework_id']),
      studentId: _asInt(json['student_id']),
      studentName: (json['student_name'] ?? 'শিক্ষার্থী').toString(),
      rollNumber: _asIntOrNull(json['roll_number']),
      sectionName: json['section_name']?.toString(),
      answerText: json['answer_text']?.toString(),
      attachmentUrl: json['attachment_url']?.toString(),
      attachmentName: json['attachment_name']?.toString(),
      attachmentType: json['attachment_type']?.toString(),
      status: (json['status'] ?? 'submitted').toString(),
      marksObtained: _asIntOrNull(json['marks_obtained']),
      totalMarks: _asInt(json['total_marks'], 100),
      teacherFeedback: json['teacher_feedback']?.toString(),
      submittedAt: json['submitted_at']?.toString(),
      gradedAt: json['graded_at']?.toString(),
    );
  }
}

class StudentLeaveModel {
  final int id;
  final int studentId;
  final String studentName;
  final int studentRoll;
  final String? className;
  final String? sectionName;
  final String leaveType;
  final String title;
  final String startDate;
  final String endDate;
  final int daysCount;
  final String reason;
  final String status;
  final String? approvedBy;

  const StudentLeaveModel({
    required this.id,
    required this.studentId,
    required this.studentName,
    required this.studentRoll,
    this.className,
    this.sectionName,
    required this.leaveType,
    required this.title,
    required this.startDate,
    required this.endDate,
    required this.daysCount,
    required this.reason,
    required this.status,
    this.approvedBy,
  });

  factory StudentLeaveModel.fromJson(Map<String, dynamic> json) {
    final student = json['student'] as Map<String, dynamic>?;
    final cls = student?['academic_class'] as Map<String, dynamic>?;
    final sec = student?['section'] as Map<String, dynamic>?;
    return StudentLeaveModel(
      id: _asInt(json['id']),
      studentId: _asInt(json['student_id']),
      studentName: (student?['name'] ?? 'শিক্ষার্থী').toString(),
      studentRoll: _asInt(student?['roll_number']),
      className: cls?['name']?.toString(),
      sectionName: sec?['name']?.toString(),
      leaveType: (json['leave_type'] ?? 'general').toString(),
      title: (json['title'] ?? 'ছুটির আবেদন').toString(),
      startDate: _shortDate(json['start_date']),
      endDate: _shortDate(json['end_date']),
      daysCount: _asInt(json['days_count'], 1),
      reason: (json['reason'] ?? '').toString(),
      status: (json['status'] ?? 'pending').toString(),
      approvedBy: json['approved_by']?.toString(),
    );
  }
}

class NoticeModel {
  final int id;
  final int? institutionId;
  final String title;
  final String content;
  final String audience;
  final String publishedAt;
  final bool isPinned;

  const NoticeModel({
    required this.id,
    this.institutionId,
    required this.title,
    required this.content,
    required this.audience,
    required this.publishedAt,
    required this.isPinned,
  });

  bool get isGlobal => institutionId == null;

  factory NoticeModel.fromJson(Map<String, dynamic> json) {
    return NoticeModel(
      id: _asInt(json['id']),
      institutionId: _asIntOrNull(json['institution_id']),
      title: (json['title'] ?? '').toString(),
      content: (json['content'] ?? '').toString(),
      audience: (json['audience'] ?? 'all').toString(),
      publishedAt: _shortDate(json['published_at'] ?? json['created_at']),
      isPinned: json['is_pinned'] == true || json['is_pinned'] == 1,
    );
  }
}

class TeacherMessageModel {
  final int id;
  final String senderName;
  final String senderRole;
  final String category;
  final String title;
  final String message;
  final bool isRead;
  final String createdAt;

  const TeacherMessageModel({
    required this.id,
    required this.senderName,
    required this.senderRole,
    required this.category,
    required this.title,
    required this.message,
    required this.isRead,
    required this.createdAt,
  });

  factory TeacherMessageModel.fromJson(Map<String, dynamic> json) {
    return TeacherMessageModel(
      id: _asInt(json['id']),
      senderName: (json['sender_name'] ?? 'প্রশাসন').toString(),
      senderRole: (json['sender_role'] ?? 'admin').toString(),
      category: (json['category'] ?? 'বার্তা').toString(),
      title: (json['title'] ?? '').toString(),
      message: (json['message'] ?? '').toString(),
      isRead: json['is_read'] == true || json['is_read'] == 1,
      createdAt: _shortDate(json['created_at']),
    );
  }
}
