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

double _asDouble(dynamic v, [double fallback = 0.0]) {
  if (v == null) return fallback;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString()) ?? fallback;
}

double? _asDoubleOrNull(dynamic v) {
  if (v == null) return null;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString());
}

class SectionModel {
  final int id;
  final String name;
  final String? shift;
  final String? roomNumber;

  const SectionModel({
    required this.id,
    required this.name,
    this.shift,
    this.roomNumber,
  });

  factory SectionModel.fromJson(Map<String, dynamic> json) {
    return SectionModel(
      id: _asInt(json['id']),
      name: (json['name'] ?? '').toString(),
      shift: json['shift']?.toString(),
      roomNumber: json['room_number']?.toString(),
    );
  }
}

class AcademicClassModel {
  final int id;
  final String name;
  final int numericLevel;
  final String? medium;
  final String? group;
  final List<SectionModel> sections;

  const AcademicClassModel({
    required this.id,
    required this.name,
    required this.numericLevel,
    this.medium,
    this.group,
    required this.sections,
  });

  factory AcademicClassModel.fromJson(Map<String, dynamic> json) {
    final rawSections = json['sections'] is List ? json['sections'] as List : const [];
    return AcademicClassModel(
      id: _asInt(json['id']),
      name: (json['name'] ?? '').toString(),
      numericLevel: _asInt(json['numeric_level']),
      medium: json['medium']?.toString(),
      group: json['group']?.toString(),
      sections: rawSections
          .whereType<Map<String, dynamic>>()
          .map(SectionModel.fromJson)
          .toList(),
    );
  }
}

class SubjectModel {
  final int id;
  final String name;
  final String? code;
  final int? academicClassId;
  final double fullMarks;
  final double passMarks;

  const SubjectModel({
    required this.id,
    required this.name,
    this.code,
    this.academicClassId,
    required this.fullMarks,
    required this.passMarks,
  });

  factory SubjectModel.fromJson(Map<String, dynamic> json) {
    return SubjectModel(
      id: _asInt(json['id']),
      name: (json['name'] ?? '').toString(),
      code: json['code']?.toString(),
      academicClassId: _asIntOrNull(json['academic_class_id']),
      fullMarks: _asDouble(json['full_marks'], 100.0),
      passMarks: _asDouble(json['pass_marks'], 33.0),
    );
  }
}

class StudentModel {
  final int id;
  final String name;
  final int rollNumber;
  final String? admissionNumber;
  final int? academicClassId;
  final String? className;
  final int? sectionId;
  final String? sectionName;
  final String? phone;
  final String? email;
  final String? gender;
  final String? bloodGroup;
  final String status;
  final String? guardianName;
  final String? guardianPhone;
  String attendanceStatus;

  StudentModel({
    required this.id,
    required this.name,
    required this.rollNumber,
    this.admissionNumber,
    this.academicClassId,
    this.className,
    this.sectionId,
    this.sectionName,
    this.phone,
    this.email,
    this.gender,
    this.bloodGroup,
    this.status = 'active',
    this.guardianName,
    this.guardianPhone,
    this.attendanceStatus = 'not_marked',
  });

  factory StudentModel.fromJson(Map<String, dynamic> json) {
    final rawStatus = json['attendance_status']?.toString().trim();
    return StudentModel(
      id: _asInt(json['id']),
      name: (json['name'] ?? '').toString(),
      rollNumber: _asInt(json['roll_number']),
      admissionNumber: json['admission_number']?.toString(),
      academicClassId: _asIntOrNull(json['academic_class_id']),
      className: json['class_name']?.toString(),
      sectionId: _asIntOrNull(json['section_id']),
      sectionName: json['section_name']?.toString(),
      phone: json['phone']?.toString(),
      email: json['email']?.toString(),
      gender: json['gender']?.toString(),
      bloodGroup: json['blood_group']?.toString(),
      status: (json['status'] ?? 'active').toString(),
      guardianName: json['guardian_name']?.toString(),
      guardianPhone: json['guardian_phone']?.toString(),
      attendanceStatus: (rawStatus != null && rawStatus.isNotEmpty) ? rawStatus : 'not_marked',
    );
  }
}

class ClassRoutineModel {
  final int id;
  final String day;
  final int periodNumber;
  final String subject;
  final String startTime;
  final String endTime;
  final String? room;
  final bool isBreak;
  final int? academicClassId;
  final String className;
  final int? sectionId;
  final String sectionName;

  const ClassRoutineModel({
    required this.id,
    required this.day,
    required this.periodNumber,
    required this.subject,
    required this.startTime,
    required this.endTime,
    this.room,
    required this.isBreak,
    this.academicClassId,
    required this.className,
    this.sectionId,
    required this.sectionName,
  });

  factory ClassRoutineModel.fromJson(Map<String, dynamic> json) {
    return ClassRoutineModel(
      id: _asInt(json['id']),
      day: (json['day'] ?? '').toString(),
      periodNumber: _asInt(json['period_number'], 1),
      subject: (json['subject'] ?? '').toString(),
      startTime: (json['start_time'] ?? '').toString(),
      endTime: (json['end_time'] ?? '').toString(),
      room: json['room']?.toString(),
      isBreak: json['is_break'] == true || json['is_break'] == 1,
      academicClassId: _asIntOrNull(json['academic_class_id']),
      className: (json['class_name'] ?? '').toString(),
      sectionId: _asIntOrNull(json['section_id']),
      sectionName: (json['section_name'] ?? '').toString(),
    );
  }
}

class ExamModel {
  final int id;
  final String title;
  final int? academicClassId;
  final String? className;
  final String? startDate;
  final String? endDate;
  final String? sessionYear;

  const ExamModel({
    required this.id,
    required this.title,
    this.academicClassId,
    this.className,
    this.startDate,
    this.endDate,
    this.sessionYear,
  });

  factory ExamModel.fromJson(Map<String, dynamic> json) {
    return ExamModel(
      id: _asInt(json['id']),
      title: (json['title'] ?? '').toString(),
      academicClassId: _asIntOrNull(json['academic_class_id']),
      className: json['class_name']?.toString(),
      startDate: json['start_date']?.toString(),
      endDate: json['end_date']?.toString(),
      sessionYear: json['session_year']?.toString(),
    );
  }
}

class MarkEntryModel {
  final int studentId;
  final String name;
  final int rollNumber;
  final String? admissionNumber;
  double? obtainedMarks;
  double totalMarks;

  MarkEntryModel({
    required this.studentId,
    required this.name,
    required this.rollNumber,
    this.admissionNumber,
    this.obtainedMarks,
    this.totalMarks = 100.0,
  });

  factory MarkEntryModel.fromJson(Map<String, dynamic> json, {double defaultTotal = 100.0}) {
    return MarkEntryModel(
      studentId: _asInt(json['student_id']),
      name: (json['name'] ?? '').toString(),
      rollNumber: _asInt(json['roll_number']),
      admissionNumber: json['admission_number']?.toString(),
      obtainedMarks: _asDoubleOrNull(json['obtained_marks']),
      totalMarks: _asDouble(json['total_marks'], defaultTotal),
    );
  }

  double? get percentage {
    if (obtainedMarks == null || totalMarks <= 0) return null;
    return (obtainedMarks! / totalMarks) * 100.0;
  }

  String get grade {
    final pct = percentage;
    if (pct == null) return '-';
    if (pct >= 80) return 'A+';
    if (pct >= 70) return 'A';
    if (pct >= 60) return 'A-';
    if (pct >= 50) return 'B';
    if (pct >= 40) return 'C';
    if (pct >= 33) return 'D';
    return 'F';
  }

  double? get gpa {
    final pct = percentage;
    if (pct == null) return null;
    if (pct >= 80) return 5.00;
    if (pct >= 70) return 4.00;
    if (pct >= 60) return 3.50;
    if (pct >= 50) return 3.00;
    if (pct >= 40) return 2.00;
    if (pct >= 33) return 1.00;
    return 0.00;
  }
}
