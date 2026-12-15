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

class AiRecommendation {
  final String type; // positive, warning, plan, info
  final String title;
  final String detail;

  const AiRecommendation({
    required this.type,
    required this.title,
    required this.detail,
  });

  factory AiRecommendation.fromJson(Map<String, dynamic> json) {
    return AiRecommendation(
      type: (json['type'] ?? 'info').toString(),
      title: (json['title'] ?? '').toString(),
      detail: (json['detail'] ?? '').toString(),
    );
  }
}

class AtRiskStudent {
  final int studentId;
  final String name;
  final int rollNumber;
  final String? className;
  final int presentDays;
  final int lateDays;
  final int absentDays;
  final double percentage;
  final String riskReason;

  const AtRiskStudent({
    required this.studentId,
    required this.name,
    required this.rollNumber,
    this.className,
    required this.presentDays,
    required this.lateDays,
    required this.absentDays,
    required this.percentage,
    required this.riskReason,
  });

  factory AtRiskStudent.fromJson(Map<String, dynamic> json) {
    return AtRiskStudent(
      studentId: _asInt(json['student_id']),
      name: (json['name'] ?? '').toString(),
      rollNumber: _asInt(json['roll_number']),
      className: json['class_name']?.toString(),
      presentDays: _asInt(json['present_days']),
      lateDays: _asInt(json['late_days']),
      absentDays: _asInt(json['absent_days']),
      percentage: _asDouble(json['percentage']),
      riskReason: (json['risk_reason'] ?? '').toString(),
    );
  }
}

class TeacherAiInsights {
  final int year;
  final double healthScore;
  final double attendanceRate;
  final double lateRate;
  final int totalPresentDays;
  final int totalLateDays;
  final int completedReportsCount;
  final int cancelledReportsCount;
  final int plannedReportsCount;
  final int pastHomeworksCount;
  final int upcomingHomeworksCount;
  final List<AtRiskStudent> atRiskStudents;
  final List<AiRecommendation> recommendations;

  const TeacherAiInsights({
    required this.year,
    required this.healthScore,
    required this.attendanceRate,
    required this.lateRate,
    required this.totalPresentDays,
    required this.totalLateDays,
    required this.completedReportsCount,
    required this.cancelledReportsCount,
    required this.plannedReportsCount,
    required this.pastHomeworksCount,
    required this.upcomingHomeworksCount,
    required this.atRiskStudents,
    required this.recommendations,
  });

  factory TeacherAiInsights.fromJson(Map<String, dynamic> json) {
    return TeacherAiInsights(
      year: _asInt(json['year'], DateTime.now().year),
      healthScore: _asDouble(json['health_score'], 85.0),
      attendanceRate: _asDouble(json['attendance_rate'], 100.0),
      lateRate: _asDouble(json['late_rate']),
      totalPresentDays: _asInt(json['total_present_days']),
      totalLateDays: _asInt(json['total_late_days']),
      completedReportsCount: _asInt(json['completed_reports_count']),
      cancelledReportsCount: _asInt(json['cancelled_reports_count']),
      plannedReportsCount: _asInt(json['planned_reports_count']),
      pastHomeworksCount: _asInt(json['past_homeworks_count']),
      upcomingHomeworksCount: _asInt(json['upcoming_homeworks_count']),
      atRiskStudents: (json['at_risk_students'] is List ? json['at_risk_students'] as List : const [])
          .whereType<Map<String, dynamic>>()
          .map(AtRiskStudent.fromJson)
          .toList(),
      recommendations:
          (json['recommendations'] is List ? json['recommendations'] as List : const [])
              .whereType<Map<String, dynamic>>()
              .map(AiRecommendation.fromJson)
              .toList(),
    );
  }
}
