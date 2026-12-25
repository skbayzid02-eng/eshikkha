import '../models/activity_models.dart';
import '../services/teacher_api_service.dart';

/// Focused domain repository for teacher attendance and dashboard operations, extracted from TeacherApiService.
class TeacherAttendanceRepository {
  const TeacherAttendanceRepository();

  Future<ApiResult<DashboardData>> fetchDashboard() {
    return TeacherApiService.getDashboard();
  }
}
