int _asInt(dynamic v, [int fallback = 0]) {
  if (v == null) return fallback;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString()) ?? fallback;
}

double _asDouble(dynamic v, [double fallback = 0.0]) {
  if (v == null) return fallback;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString()) ?? fallback;
}

class MonthlyAttendanceSummary {
  final int month;
  final String monthNameBn;
  final String monthNameEn;
  final String shortNameBn;
  final int presentDays;
  final int onTimeDays;
  final int lateDays;
  final int absentDays;
  final int excusedDays;
  final int totalDays;
  final double percentage;

  const MonthlyAttendanceSummary({
    required this.month,
    required this.monthNameBn,
    required this.monthNameEn,
    required this.shortNameBn,
    required this.presentDays,
    required this.onTimeDays,
    required this.lateDays,
    required this.absentDays,
    required this.excusedDays,
    required this.totalDays,
    required this.percentage,
  });

  factory MonthlyAttendanceSummary.fromJson(Map<String, dynamic> json) {
    return MonthlyAttendanceSummary(
      month: _asInt(json['month'], 1),
      monthNameBn: (json['month_name_bn'] ?? '').toString(),
      monthNameEn: (json['month_name_en'] ?? '').toString(),
      shortNameBn: (json['short_name_bn'] ?? '').toString(),
      presentDays: _asInt(json['present_days']),
      onTimeDays: _asInt(json['on_time_days']),
      lateDays: _asInt(json['late_days']),
      absentDays: _asInt(json['absent_days']),
      excusedDays: _asInt(json['excused_days']),
      totalDays: _asInt(json['total_days']),
      percentage: _asDouble(json['percentage']),
    );
  }
}

class DailyAttendanceRecord {
  final String date;
  final int month;
  final String status;
  final bool isPresent;
  final bool isLate;

  const DailyAttendanceRecord({
    required this.date,
    required this.month,
    required this.status,
    required this.isPresent,
    required this.isLate,
  });

  factory DailyAttendanceRecord.fromJson(Map<String, dynamic> json) {
    return DailyAttendanceRecord(
      date: (json['date'] ?? '').toString(),
      month: _asInt(json['month'], 1),
      status: (json['status'] ?? 'absent').toString(),
      isPresent: json['is_present'] == true,
      isLate: json['is_late'] == true,
    );
  }
}

class StudentYearlyAttendance {
  final int studentId;
  final String name;
  final int rollNumber;
  final String? admissionNumber;
  final String? className;
  final String? sectionName;
  final int presentDays;
  final int onTimeDays;
  final int lateDays;
  final int absentDays;
  final int excusedDays;
  final int totalDays;
  final double percentage;
  final List<MonthlyAttendanceSummary> months;
  final List<DailyAttendanceRecord> dailyRecords;

  const StudentYearlyAttendance({
    required this.studentId,
    required this.name,
    required this.rollNumber,
    this.admissionNumber,
    this.className,
    this.sectionName,
    required this.presentDays,
    required this.onTimeDays,
    required this.lateDays,
    required this.absentDays,
    required this.excusedDays,
    required this.totalDays,
    required this.percentage,
    required this.months,
    required this.dailyRecords,
  });

  factory StudentYearlyAttendance.fromJson(Map<String, dynamic> json) {
    return StudentYearlyAttendance(
      studentId: _asInt(json['student_id']),
      name: (json['name'] ?? '').toString(),
      rollNumber: _asInt(json['roll_number']),
      admissionNumber: json['admission_number']?.toString(),
      className: json['class_name']?.toString(),
      sectionName: json['section_name']?.toString(),
      presentDays: _asInt(json['present_days']),
      onTimeDays: _asInt(json['on_time_days']),
      lateDays: _asInt(json['late_days']),
      absentDays: _asInt(json['absent_days']),
      excusedDays: _asInt(json['excused_days']),
      totalDays: _asInt(json['total_days']),
      percentage: _asDouble(json['percentage']),
      months: (json['months'] is List ? json['months'] as List : const [])
          .whereType<Map<String, dynamic>>()
          .map(MonthlyAttendanceSummary.fromJson)
          .toList(),
      dailyRecords: (json['daily_records'] is List ? json['daily_records'] as List : const [])
          .whereType<Map<String, dynamic>>()
          .map(DailyAttendanceRecord.fromJson)
          .toList(),
    );
  }
}

class YearlyAttendanceReport {
  final int year;
  final int? selectedMonth;
  final List<int> weeklyHolidays;
  final Map<String, String> holidays;
  final double yearlyPercentage;
  final int yearlyTotalDays;
  final List<MonthlyAttendanceSummary> months;
  final List<StudentYearlyAttendance> studentsSummary;

  const YearlyAttendanceReport({
    required this.year,
    this.selectedMonth,
    this.weeklyHolidays = const [DateTime.friday],
    this.holidays = const {},
    this.yearlyPercentage = 0.0,
    this.yearlyTotalDays = 0,
    required this.months,
    required this.studentsSummary,
  });

  factory YearlyAttendanceReport.fromJson(Map<String, dynamic> json) {
    final rawWeekly = json['weekly_holidays'] is List ? json['weekly_holidays'] as List : const [];
    final weekly = rawWeekly.map((e) => _asInt(e, -1)).where((d) => d >= 1 && d <= 7).toList();
    final rawHolidays = json['holidays'] is Map ? json['holidays'] as Map : const {};
    final holidaysMap = <String, String>{
      for (final entry in rawHolidays.entries)
        entry.key.toString(): entry.value.toString(),
    };
    final yearlyMap = json['yearly_summary'] is Map
        ? Map<String, dynamic>.from(json['yearly_summary'] as Map)
        : const <String, dynamic>{};

    return YearlyAttendanceReport(
      year: _asInt(json['year'], DateTime.now().year),
      selectedMonth: json['selected_month'] != null ? _asInt(json['selected_month']) : null,
      weeklyHolidays: weekly.isNotEmpty ? weekly : const [DateTime.friday],
      holidays: holidaysMap,
      yearlyPercentage: _asDouble(yearlyMap['percentage']),
      yearlyTotalDays: _asInt(yearlyMap['total_days']),
      months: (json['months'] is List ? json['months'] as List : const [])
          .whereType<Map<String, dynamic>>()
          .map(MonthlyAttendanceSummary.fromJson)
          .toList(),
      studentsSummary:
          (json['students_summary'] is List ? json['students_summary'] as List : const [])
              .whereType<Map<String, dynamic>>()
              .map(StudentYearlyAttendance.fromJson)
              .toList(),
    );
  }
}
