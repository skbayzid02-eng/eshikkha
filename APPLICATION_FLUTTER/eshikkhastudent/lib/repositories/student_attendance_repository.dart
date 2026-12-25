import '../models/attendance_model.dart';
import '../services/api_service.dart';

/// Focused domain repository for student attendance queries, extracted from ApiService.
class StudentAttendanceRepository {
  const StudentAttendanceRepository();

  Future<AttendanceAnalytics?> fetchAnalytics({
    required int studentId,
    bool isGuardian = false,
  }) {
    return ApiService.getAttendanceAnalytics(
      studentId: studentId,
      isGuardian: isGuardian,
    );
  }
}
