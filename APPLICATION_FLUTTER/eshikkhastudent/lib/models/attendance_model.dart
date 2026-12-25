class TodayAttendance {
  final bool? isPresent;
  final String? status;
  final String? statusLabel;
  final String? remarks;
  final String? date;

  TodayAttendance({
    required this.isPresent,
    required this.status,
    required this.statusLabel,
    required this.remarks,
    required this.date,
  });

  factory TodayAttendance.fromJson(Map<String, dynamic> json) {
    final rawStatus = json['status']?.toString().trim();
    final rawStatusLabel = json['status_label']?.toString().trim();
    final rawRemarks = json['remarks']?.toString().trim();
    final rawDate = json['date']?.toString().trim();

    return TodayAttendance(
      isPresent: json['is_present'] is bool ? json['is_present'] as bool : null,
      status: (rawStatus != null && rawStatus.isNotEmpty) ? rawStatus : null,
      statusLabel: (rawStatusLabel != null && rawStatusLabel.isNotEmpty) ? rawStatusLabel : null,
      remarks: (rawRemarks != null && rawRemarks.isNotEmpty) ? rawRemarks : null,
      date: (rawDate != null && rawDate.isNotEmpty) ? rawDate : null,
    );
  }
}

class AbsentDay {
  final int id;
  final String date;
  final String formattedDate;
  final String dayName;
  final String remarks;

  AbsentDay({
    required this.id,
    required this.date,
    required this.formattedDate,
    required this.dayName,
    required this.remarks,
  });

  factory AbsentDay.fromJson(Map<String, dynamic> json) {
    return AbsentDay(
      id: (json['id'] as num?)?.toInt() ?? 0,
      date: json['date']?.toString() ?? '',
      formattedDate: (json['formatted_date'] ?? json['date'] ?? '').toString(),
      dayName: json['day_name']?.toString() ?? '',
      remarks: json['remarks']?.toString() ?? '',
    );
  }
}

class LateDay {
  final int id;
  final String date;
  final String formattedDate;
  final String dayName;
  final String remarks;

  LateDay({
    required this.id,
    required this.date,
    required this.formattedDate,
    required this.dayName,
    required this.remarks,
  });

  factory LateDay.fromJson(Map<String, dynamic> json) {
    return LateDay(
      id: (json['id'] as num?)?.toInt() ?? 0,
      date: json['date']?.toString() ?? '',
      formattedDate: (json['formatted_date'] ?? json['date'] ?? '').toString(),
      dayName: json['day_name']?.toString() ?? '',
      remarks: json['remarks']?.toString() ?? '',
    );
  }
}

class MonthlyAttendance {
  final String monthName;
  final int totalDays;
  final int presentCount;
  final int lateCount;
  final int absentCount;
  final int leaveCount;
  final double? percentage;

  MonthlyAttendance({
    required this.monthName,
    required this.totalDays,
    required this.presentCount,
    required this.lateCount,
    required this.absentCount,
    required this.leaveCount,
    required this.percentage,
  });

  factory MonthlyAttendance.fromJson(Map<String, dynamic> json) {
    return MonthlyAttendance(
      monthName: json['month_name']?.toString() ?? '',
      totalDays: (json['total_days'] as num?)?.toInt() ?? 0,
      presentCount: (json['present_count'] as num?)?.toInt() ?? 0,
      lateCount: (json['late_count'] as num?)?.toInt() ?? 0,
      absentCount: (json['absent_count'] as num?)?.toInt() ?? 0,
      leaveCount: (json['leave_count'] as num?)?.toInt() ?? 0,
      percentage: (json['percentage'] as num?)?.toDouble(),
    );
  }
}

class LeaveRecord {
  final int id;
  final String leaveType;
  final String title;
  final String startDate;
  final String endDate;
  final int daysCount;
  final String reason;
  final String status;
  final String approvedBy;

  LeaveRecord({
    required this.id,
    required this.leaveType,
    required this.title,
    required this.startDate,
    required this.endDate,
    required this.daysCount,
    required this.reason,
    required this.status,
    required this.approvedBy,
  });

  factory LeaveRecord.fromJson(Map<String, dynamic> json) {
    return LeaveRecord(
      id: (json['id'] as num?)?.toInt() ?? 0,
      leaveType: json['leave_type']?.toString() ?? '',
      title: json['title']?.toString() ?? '',
      startDate: json['start_date']?.toString() ?? '',
      endDate: json['end_date']?.toString() ?? '',
      daysCount: (json['days_count'] as num?)?.toInt() ?? 0,
      reason: json['reason']?.toString() ?? '',
      status: json['status']?.toString() ?? '',
      approvedBy: json['approved_by']?.toString() ?? '',
    );
  }
}

class AttendanceAnalytics {
  final int studentId;
  final String studentName;
  final TodayAttendance? today;
  final double? overallPercentage;
  final int totalDays;
  final int presentCount;
  final int lateCount;
  final int absentCount;
  final int leaveCount;
  final List<AbsentDay> absentDays;
  final List<LateDay> lateDays;
  final List<MonthlyAttendance> monthlyHistory;
  final List<LeaveRecord> leavesHistory;

  AttendanceAnalytics({
    required this.studentId,
    required this.studentName,
    required this.today,
    required this.overallPercentage,
    required this.totalDays,
    required this.presentCount,
    required this.lateCount,
    required this.absentCount,
    required this.leaveCount,
    required this.absentDays,
    required this.lateDays,
    required this.monthlyHistory,
    required this.leavesHistory,
  });

  factory AttendanceAnalytics.fromJson(Map<String, dynamic> json) {
    final todayJson = json['today'] is Map<String, dynamic>
        ? json['today'] as Map<String, dynamic>
        : null;
    final overallJson = json['overall'] is Map<String, dynamic>
        ? json['overall'] as Map<String, dynamic>
        : const <String, dynamic>{};
    final absList = json['absent_days'] as List? ?? [];
    final lateList = json['late_days'] as List? ?? [];
    final monthList = json['monthly_history'] as List? ?? [];
    final leaveList = json['leaves_history'] as List? ?? [];

    return AttendanceAnalytics(
      studentId: (json['student_id'] as num?)?.toInt() ?? 0,
      studentName: json['student_name']?.toString() ?? '',
      today: (todayJson != null && todayJson.isNotEmpty)
          ? TodayAttendance.fromJson(todayJson)
          : null,
      overallPercentage: (overallJson['percentage'] as num?)?.toDouble(),
      totalDays: (overallJson['total_days'] as num?)?.toInt() ?? 0,
      presentCount: (overallJson['present_count'] as num?)?.toInt() ?? 0,
      lateCount: (overallJson['late_count'] as num?)?.toInt() ?? 0,
      absentCount: (overallJson['absent_count'] as num?)?.toInt() ?? 0,
      leaveCount: (overallJson['leave_count'] as num?)?.toInt() ?? 0,
      absentDays: absList.map((e) => AbsentDay.fromJson(e)).toList(),
      lateDays: lateList.map((e) => LateDay.fromJson(e)).toList(),
      monthlyHistory: monthList.map((e) => MonthlyAttendance.fromJson(e)).toList(),
      leavesHistory: leaveList.map((e) => LeaveRecord.fromJson(e)).toList(),
    );
  }
}
