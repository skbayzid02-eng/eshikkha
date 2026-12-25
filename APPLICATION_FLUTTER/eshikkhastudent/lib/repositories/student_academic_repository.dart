import '../models/academic_model.dart';
import '../services/api_service.dart';

/// Focused domain repository for student exam results and academic details, extracted from ApiService.
class StudentAcademicRepository {
  const StudentAcademicRepository();

  Future<AcademicDetails?> fetchAcademicResults({
    required int studentId,
    bool isGuardian = false,
    int? examId,
  }) {
    return ApiService.getAcademicResults(
      studentId: studentId,
      isGuardian: isGuardian,
      examId: examId,
    );
  }
}
