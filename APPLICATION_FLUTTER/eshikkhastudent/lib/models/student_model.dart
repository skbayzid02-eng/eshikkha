class StudentProfile {
  final int id;
  final String name;
  final String admissionNumber;
  final int rollNumber;
  final String gender;
  final String bloodGroup;
  final String photo;
  final String address;
  final String status;
  final String className;
  final String? group;
  final String sectionName;
  final String roomNumber;
  final String institutionName;
  final String institutionCode;
  final String institutionType;
  final String institutionEiin;
  final bool hasHostel;
  final String guardianName;
  final String? fatherName;
  final String? motherName;
  final String guardianPhone;
  final String guardianRelation;

  StudentProfile({
    required this.id,
    required this.name,
    required this.admissionNumber,
    required this.rollNumber,
    required this.gender,
    required this.bloodGroup,
    required this.photo,
    required this.address,
    required this.status,
    required this.className,
    this.group,
    required this.sectionName,
    required this.roomNumber,
    required this.institutionName,
    required this.institutionCode,
    required this.institutionType,
    required this.institutionEiin,
    this.hasHostel = false,
    required this.guardianName,
    this.fatherName,
    this.motherName,
    required this.guardianPhone,
    required this.guardianRelation,
  });

  factory StudentProfile.fromJson(Map<String, dynamic> json) {
    final rawClass = json['class'] ?? json['academic_class'];
    final cls = rawClass is Map ? Map<String, dynamic>.from(rawClass) : <String, dynamic>{};
    final rawSection = json['section'];
    final sec = rawSection is Map ? Map<String, dynamic>.from(rawSection) : <String, dynamic>{};
    final rawInst = json['institution'];
    final inst = rawInst is Map ? Map<String, dynamic>.from(rawInst) : <String, dynamic>{};
    final rawGuard = json['guardian'];
    final guard = rawGuard is Map ? Map<String, dynamic>.from(rawGuard) : <String, dynamic>{};

    final resolvedClassName = (cls['name'] ?? json['class_name'] ?? '').toString().trim();
    final resolvedSectionName = (sec['name'] ?? json['section_name'] ?? '').toString().trim();
    final lowerClass = resolvedClassName.toLowerCase();

    return StudentProfile(
      id: int.tryParse(json['id']?.toString() ?? '') ?? 0,
      name: (json['name'] ?? '').toString().trim(),
      admissionNumber: (json['admission_number'] ?? '').toString().trim(),
      rollNumber: int.tryParse(json['roll_number']?.toString() ?? '') ?? 0,
      gender: (json['gender'] ?? '').toString().trim(),
      bloodGroup: (json['blood_group'] ?? '').toString().trim(),
      photo: (json['photo_url'] ?? json['photo'] ?? '').toString().trim(),
      address: (json['address'] ?? '').toString().trim(),
      status: (json['status'] ?? 'active').toString().trim(),
      className: resolvedClassName,
      group: (json['group'] ?? cls['group'])?.toString() ??
          (lowerClass.contains('science') || resolvedClassName.contains('বিজ্ঞান')
              ? 'science'
              : lowerClass.contains('humanities') || resolvedClassName.contains('মানবিক')
                  ? 'humanities'
                  : lowerClass.contains('business') || resolvedClassName.contains('ব্যবসায়')
                      ? 'business'
                      : null),
      sectionName: resolvedSectionName,
      roomNumber: (sec['room'] ?? sec['room_number'] ?? '').toString().trim(),
      institutionName: (inst['name'] ?? json['institution_name'] ?? '').toString().trim(),
      institutionCode: (inst['code'] ?? '').toString().trim(),
      institutionType: (inst['type'] ?? '').toString().trim(),
      institutionEiin: (inst['eiin'] ?? '').toString().trim(),
      hasHostel: inst['has_hostel'] == true || inst['has_hostel'] == 1 || inst['has_hostel'] == 'true',
      guardianName: (guard['name'] ?? json['guardian_name'] ?? '').toString().trim(),
      fatherName: (json['father_name'] ?? guard['father_name'] ?? '').toString().trim(),
      motherName: (json['mother_name'] ?? guard['mother_name'] ?? '').toString().trim(),
      guardianPhone: (guard['phone'] ?? json['guardian_phone'] ?? '').toString().trim(),
      guardianRelation: (guard['relation'] ?? json['guardian_relation'] ?? '').toString().trim(),
    );
  }
}

class HomeworkItem {
  final int id;
  final String subject;
  final String? bookName;
  final String? chapterName;
  final String? pageNumber;
  final String title;
  final String description;
  final String assignedDate;
  final String dueDate;
  final int totalMarks;
  final String teacherName;
  final String? className;
  final String? sectionName;
  final String timelineStatus; // 'past', 'today', 'upcoming'
  String status; // 'due', 'overdue', 'submitted', 'checked', 'graded'
  final String colorTheme; // 'orange', 'blue', 'amber', 'teal'
  String? answerText;
  String? attachmentUrl;
  String? attachmentName;
  String? attachmentType;
  int? marksObtained;
  String? teacherFeedback;
  String? submittedAt;
  String? gradedAt;

  HomeworkItem({
    required this.id,
    required this.subject,
    this.bookName,
    this.chapterName,
    this.pageNumber,
    required this.title,
    required this.description,
    this.assignedDate = '',
    required this.dueDate,
    required this.totalMarks,
    this.teacherName = 'শিক্ষক',
    this.className,
    this.sectionName,
    this.timelineStatus = 'today',
    required this.status,
    required this.colorTheme,
    this.answerText,
    this.attachmentUrl,
    this.attachmentName,
    this.attachmentType,
    this.marksObtained,
    this.teacherFeedback,
    this.submittedAt,
    this.gradedAt,
  });

  factory HomeworkItem.fromJson(Map<String, dynamic> json) {
    final cls = json['academic_class'] is Map ? json['academic_class'] as Map : null;
    final sec = json['section'] is Map ? json['section'] as Map : null;
    final teacher = json['teacher'] is Map ? json['teacher'] as Map : null;
    final rawDue = (json['due_date'] ?? '10/12/2026').toString();
    final rawAssigned = (json['assigned_date'] ?? rawDue).toString();
    return HomeworkItem(
      id: (json['id'] as num?)?.toInt() ?? 0,
      subject: (json['subject'] ?? 'Subject').toString(),
      bookName: json['book_name']?.toString(),
      chapterName: json['chapter_name']?.toString(),
      pageNumber: json['page_number']?.toString(),
      title: (json['title'] ?? 'Homework Assignment').toString(),
      description: (json['description'] ?? '').toString(),
      assignedDate: rawAssigned.length >= 10 ? rawAssigned.substring(0, 10) : rawAssigned,
      dueDate: rawDue.length >= 10 ? rawDue.substring(0, 10) : rawDue,
      totalMarks: (json['total_marks'] as num?)?.toInt() ?? 25,
      teacherName: (json['teacher_name'] ?? teacher?['name'] ?? 'শিক্ষক').toString(),
      className: (json['class_name'] ?? cls?['name'])?.toString(),
      sectionName: (json['section_name'] ?? sec?['name'])?.toString(),
      timelineStatus: (json['timeline_status'] ?? 'today').toString(),
      status: (json['status'] ?? 'due').toString(),
      colorTheme: (json['color_theme'] ?? 'orange').toString(),
      answerText: json['answer_text']?.toString(),
      attachmentUrl: json['attachment_url']?.toString(),
      attachmentName: json['attachment_name']?.toString(),
      attachmentType: json['attachment_type']?.toString(),
      marksObtained: (json['marks_obtained'] as num?)?.toInt(),
      teacherFeedback: json['teacher_feedback']?.toString(),
      submittedAt: json['submitted_at']?.toString(),
      gradedAt: json['graded_at']?.toString(),
    );
  }
}

class ClassReportItem {
  final int id;
  final String subjectName;
  final String? bookName;
  final String? chapterName;
  final String? pageNumber;
  final int periodNumber;
  final String date;
  final bool classConducted;
  final String planType; // 'completed', 'cancelled', 'planned'
  final String timelineStatus; // 'past', 'today', 'upcoming'
  final String? topicsCovered;
  final String? homeworkAssigned;
  final String? nextClassPlan;
  final String? nextClassDate;
  final String? cancellationReason;
  final String? remarks;
  final String teacherName;
  final String? className;
  final String? sectionName;

  ClassReportItem({
    required this.id,
    required this.subjectName,
    this.bookName,
    this.chapterName,
    this.pageNumber,
    required this.periodNumber,
    required this.date,
    required this.classConducted,
    required this.planType,
    required this.timelineStatus,
    this.topicsCovered,
    this.homeworkAssigned,
    this.nextClassPlan,
    this.nextClassDate,
    this.cancellationReason,
    this.remarks,
    required this.teacherName,
    this.className,
    this.sectionName,
  });

  factory ClassReportItem.fromJson(Map<String, dynamic> json) {
    final cls = json['academic_class'] is Map ? json['academic_class'] as Map : null;
    final sec = json['section'] is Map ? json['section'] as Map : null;
    final teacher = json['teacher'] is Map ? json['teacher'] as Map : null;
    final rawDate = (json['date'] ?? '').toString();
    final rawNextDate = json['next_class_date']?.toString();
    final conducted = json['class_conducted'] == true || json['class_conducted'] == 1;
    return ClassReportItem(
      id: (json['id'] as num?)?.toInt() ?? 0,
      subjectName: (json['subject_name'] ?? 'Subject').toString(),
      bookName: json['book_name']?.toString(),
      chapterName: json['chapter_name']?.toString(),
      pageNumber: json['page_number']?.toString(),
      periodNumber: (json['period_number'] as num?)?.toInt() ?? 1,
      date: rawDate.length >= 10 ? rawDate.substring(0, 10) : rawDate,
      classConducted: conducted,
      planType: (json['plan_type'] ?? (conducted ? 'completed' : 'cancelled')).toString(),
      timelineStatus: (json['timeline_status'] ?? 'today').toString(),
      topicsCovered: json['topics_covered']?.toString(),
      homeworkAssigned: json['homework_assigned']?.toString(),
      nextClassPlan: json['next_class_plan']?.toString(),
      nextClassDate: rawNextDate != null && rawNextDate.length >= 10
          ? rawNextDate.substring(0, 10)
          : rawNextDate,
      cancellationReason: json['cancellation_reason']?.toString(),
      remarks: json['remarks']?.toString(),
      teacherName: (json['teacher_name'] ?? teacher?['name'] ?? 'শিক্ষক').toString(),
      className: (json['class_name'] ?? cls?['name'])?.toString(),
      sectionName: (json['section_name'] ?? sec?['name'])?.toString(),
    );
  }
}

class ExamScheduleItem {
  final int id;
  final String subject;
  final String examDate;
  final String startTime;
  final String endTime;
  final String room;
  final int marks;

  ExamScheduleItem({
    required this.id,
    required this.subject,
    required this.examDate,
    required this.startTime,
    required this.endTime,
    required this.room,
    required this.marks,
  });

  factory ExamScheduleItem.fromJson(Map<String, dynamic> json) {
    return ExamScheduleItem(
      id: json['id'] ?? 0,
      subject: json['subject'] ?? '',
      examDate: json['exam_date'] ?? '',
      startTime: json['start_time'] ?? '',
      endTime: json['end_time'] ?? '',
      room: json['room'] ?? '',
      marks: json['marks'] ?? 100,
    );
  }
}

class RoutineItem {
  final int id;
  final String day;
  final String subject;
  final String startTime;
  final String endTime;
  final String room;
  final String teacherName;

  RoutineItem({
    required this.id,
    required this.day,
    required this.subject,
    required this.startTime,
    required this.endTime,
    required this.room,
    required this.teacherName,
  });

  factory RoutineItem.fromJson(Map<String, dynamic> json) {
    final teacher = json['teacher'] as Map<String, dynamic>? ?? {};
    return RoutineItem(
      id: json['id'] ?? 0,
      day: json['day'] ?? 'Daily',
      subject: json['subject'] ?? '',
      startTime: json['start_time'] ?? '',
      endTime: json['end_time'] ?? '',
      room: json['room'] ?? '',
      teacherName: teacher['name'] ?? 'Faculty Member',
    );
  }
}

class SubjectResult {
  final int id;
  final String subject;
  final double marks;
  final int totalMarks;
  final String status; // 'PASS', 'FAILED'
  final String grade;
  final String date;

  SubjectResult({
    required this.id,
    required this.subject,
    required this.marks,
    required this.totalMarks,
    required this.status,
    required this.grade,
    required this.date,
  });

  factory SubjectResult.fromJson(Map<String, dynamic> json) {
    return SubjectResult(
      id: json['id'] ?? 0,
      subject: json['subject'] ?? json['subject_name'] ?? 'Subject',
      marks: (json['marks'] as num?)?.toDouble() ?? (json['obtained_marks'] as num?)?.toDouble() ?? 0.0,
      totalMarks: json['total_marks'] ?? 100,
      status: json['status'] ?? (json['marks'] >= 33 ? 'PASS' : 'FAILED'),
      grade: json['grade'] ?? 'A',
      date: json['date'] ?? '28/08/2026',
    );
  }
}

class ExamTerm {
  final String termName;
  final String termPeriod;
  final String statusBadge;
  final bool isPromoted;
  final List<SubjectResult> subjects;

  ExamTerm({
    required this.termName,
    required this.termPeriod,
    required this.statusBadge,
    required this.isPromoted,
    required this.subjects,
  });

  factory ExamTerm.fromJson(Map<String, dynamic> json) {
    final subList = json['results'] as List? ?? [];
    return ExamTerm(
      termName: json['term_name'] ?? '1st Midterm',
      termPeriod: json['term_period'] ?? '15 Sep to 18 Sep',
      statusBadge: json['status_badge'] ?? 'Promoted',
      isPromoted: json['is_promoted'] ?? true,
      subjects: subList.map((e) => SubjectResult.fromJson(e)).toList(),
    );
  }
}

class StudySubjectItem {
  final int id;
  final String name;
  final String banglaName;
  final String code;
  final int chaptersCount;
  final int completedChapters;
  final int progress;
  final String teacherName;
  final String teacherDesignation;
  final String room;
  final String colorTheme;
  final String icon;
  final int materialsCount;
  final List<String> topics;

  StudySubjectItem({
    required this.id,
    required this.name,
    required this.banglaName,
    required this.code,
    required this.chaptersCount,
    required this.completedChapters,
    required this.progress,
    required this.teacherName,
    required this.teacherDesignation,
    required this.room,
    required this.colorTheme,
    required this.icon,
    required this.materialsCount,
    required this.topics,
  });

  factory StudySubjectItem.fromJson(Map<String, dynamic> json) {
    final rawTopics = json['topics'] as List? ?? [];
    return StudySubjectItem(
      id: json['id'] ?? 0,
      name: json['name'] ?? '',
      banglaName: json['bangla_name'] ?? json['name'] ?? '',
      code: json['code'] ?? '',
      chaptersCount: json['chapters_count'] ?? 10,
      completedChapters: json['completed_chapters'] ?? 5,
      progress: json['progress'] ?? 50,
      teacherName: json['teacher_name'] ?? 'Faculty Member',
      teacherDesignation: json['teacher_designation'] ?? 'Teacher',
      room: json['room'] ?? 'Room 301',
      colorTheme: json['color_theme'] ?? 'blue',
      icon: json['icon'] ?? 'menu_book_rounded',
      materialsCount: json['materials_count'] ?? 10,
      topics: rawTopics.map((e) => e.toString()).toList(),
    );
  }
}

class PracticalLabItem {
  final int id;
  final String title;
  final String banglaTitle;
  final String subject;
  final int experimentsCount;
  final String labRoom;
  final String icon;
  final String colorTheme;

  PracticalLabItem({
    required this.id,
    required this.title,
    required this.banglaTitle,
    required this.subject,
    required this.experimentsCount,
    required this.labRoom,
    required this.icon,
    required this.colorTheme,
  });

  factory PracticalLabItem.fromJson(Map<String, dynamic> json) {
    return PracticalLabItem(
      id: json['id'] ?? 0,
      title: json['title'] ?? '',
      banglaTitle: json['bangla_title'] ?? json['title'] ?? '',
      subject: json['subject'] ?? '',
      experimentsCount: json['experiments_count'] ?? 10,
      labRoom: json['lab_room'] ?? 'Lab Room',
      icon: json['icon'] ?? 'science_rounded',
      colorTheme: json['color_theme'] ?? 'emerald',
    );
  }
}
