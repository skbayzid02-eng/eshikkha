import 'dart:async';
import 'dart:convert';

import '../models/academic_models.dart';
import '../models/activity_models.dart';
import '../models/ai_insight_model.dart';
import '../models/teacher_profile.dart';
import '../models/yearly_attendance_model.dart';
import 'http_transport.dart';

class ApiResult<T> {
  final bool success;
  final String message;
  final T? data;
  final int statusCode;

  const ApiResult({
    required this.success,
    required this.message,
    this.data,
    this.statusCode = 0,
  });
}

class TeacherApiService {
  static const String _tokenKey = 'eshikkha_teacher_token';
  static const String _teacherKey = 'eshikkha_teacher_profile';
  static const String _institutionKey = 'eshikkha_teacher_institution';
  static const String _originKey = 'eshikkha_teacher_server_origin';

  static String? authToken;
  static TeacherProfile? currentTeacher;
  static InstitutionInfo? currentInstitution;
  static String _serverOrigin = defaultServerOrigin();

  static String get serverOrigin => _serverOrigin;
  static String get baseUrl => '$_serverOrigin/api/teacher';

  static void initSession() {
    final savedOrigin = readLocalValue(_originKey);
    if (savedOrigin != null && savedOrigin.trim().isNotEmpty) {
      _serverOrigin = _normalizeOrigin(savedOrigin);
    }

    final savedToken = readLocalValue(_tokenKey);
    if (savedToken != null && savedToken.isNotEmpty) {
      authToken = savedToken;
    }

    final savedTeacher = readLocalValue(_teacherKey);
    if (savedTeacher != null && savedTeacher.isNotEmpty) {
      try {
        currentTeacher = TeacherProfile.fromJson(
          jsonDecode(savedTeacher) as Map<String, dynamic>,
        );
      } catch (_) {}
    }

    final savedInst = readLocalValue(_institutionKey);
    if (savedInst != null && savedInst.isNotEmpty) {
      try {
        currentInstitution = InstitutionInfo.fromJson(
          jsonDecode(savedInst) as Map<String, dynamic>,
        );
      } catch (_) {}
    }
  }

  static void setServerOrigin(String origin) {
    _serverOrigin = _normalizeOrigin(origin);
    writeLocalValue(_originKey, _serverOrigin);
  }

  static String _normalizeOrigin(String raw) {
    var trimmed = raw.trim();
    if (trimmed.isEmpty) return defaultServerOrigin();
    if (!trimmed.startsWith('http://') && !trimmed.startsWith('https://')) {
      trimmed = 'http://$trimmed';
    }
    while (trimmed.endsWith('/')) {
      trimmed = trimmed.substring(0, trimmed.length - 1);
    }
    if (trimmed.endsWith('/api/teacher')) {
      trimmed = trimmed.substring(0, trimmed.length - '/api/teacher'.length);
    } else if (trimmed.endsWith('/api')) {
      trimmed = trimmed.substring(0, trimmed.length - '/api'.length);
    }
    return trimmed;
  }

  static void _saveSession({
    required String token,
    required TeacherProfile teacher,
    InstitutionInfo? institution,
  }) {
    authToken = token;
    currentTeacher = teacher;
    currentInstitution = institution;
    writeLocalValue(_tokenKey, token);
    writeLocalValue(_teacherKey, jsonEncode(teacher.toJson()));
    if (institution != null) {
      writeLocalValue(_institutionKey, jsonEncode(institution.toJson()));
    } else {
      removeLocalValue(_institutionKey);
    }
  }

  static void clearSession() {
    authToken = null;
    currentTeacher = null;
    currentInstitution = null;
    removeLocalValue(_tokenKey);
    removeLocalValue(_teacherKey);
    removeLocalValue(_institutionKey);
  }

  static Map<String, String> _headers({bool includeAuth = true}) {
    final map = <String, String>{
      'Accept': 'application/json',
      'Content-Type': 'application/json',
    };
    if (includeAuth && authToken != null && authToken!.isNotEmpty) {
      map['Authorization'] = 'Bearer $authToken';
    }
    return map;
  }

  static String _friendlyError(Object e) {
    if (e is TimeoutException) {
      return 'সার্ভার থেকে সাড়া পাওয়া যায়নি (Timeout)। সার্ভার চালু আছে কিনা যাচাই করুন।';
    }
    final text = e.toString();
    if (text.contains('Failed to fetch') ||
        text.contains('SocketException') ||
        text.contains('Connection refused') ||
        text.contains('NetworkError')) {
      return 'সার্ভারে সংযোগ স্থাপন করা যায়নি ($_serverOrigin)। লারাভেল সার্ভার চালু আছে কিনা নিশ্চিত করুন।';
    }
    return 'সংযোগ ত্রুটি: $text';
  }

  static String _extractMessage(Map<String, dynamic> data, String fallback) {
    if (data['message'] is String && (data['message'] as String).trim().isNotEmpty) {
      return data['message'] as String;
    }
    if (data['errors'] is Map) {
      final errors = data['errors'] as Map;
      for (final value in errors.values) {
        if (value is List && value.isNotEmpty) {
          return value.first.toString();
        }
      }
    }
    return fallback;
  }

  static Map<String, dynamic> _decodeJson(String body) {
    if (body.trim().isEmpty) return {};
    try {
      final decoded = jsonDecode(body);
      if (decoded is Map<String, dynamic>) return decoded;
    } catch (_) {}
    return {};
  }

  static List<Map<String, dynamic>> _extractList(dynamic raw) {
    if (raw is List) {
      return raw.whereType<Map<String, dynamic>>().toList();
    }
    if (raw is Map<String, dynamic> && raw['data'] is List) {
      return (raw['data'] as List).whereType<Map<String, dynamic>>().toList();
    }
    return [];
  }

  static Future<ApiResult<bool>> checkHealth() async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$_serverOrigin/api/health'),
        headers: const {'Accept': 'application/json'},
        timeout: const Duration(seconds: 6),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['status'] == 'online') {
        return const ApiResult(
          success: true,
          message: 'সার্ভার সংযোগ সফল (Online)',
          data: true,
          statusCode: 200,
        );
      }
      return ApiResult(
        success: false,
        message: 'সার্ভার থেকে সঠিক সাড়া পাওয়া যায়নি (HTTP ${res.statusCode})',
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static const List<String> _fallbackOrigins = [
    'http://192.168.0.7/eshikkha/public',
    'http://192.168.42.113/eshikkha/public',
    'http://192.168.0.7:8000',
    'http://192.168.42.113:8000',
    'http://10.0.2.2/eshikkha/public',
    'http://10.0.2.2:8000',
    'http://eshikkha.test',
    'http://localhost/eshikkha/public',
    'http://localhost:8000',
    'http://127.0.0.1:8000',
  ];

  static Future<bool> _tryDiscoverReachableOrigin() async {
    final candidates = _fallbackOrigins.where((c) => c != _serverOrigin).toList();
    if (candidates.isEmpty) return false;

    final completer = Completer<String?>();
    var remaining = candidates.length;

    for (final candidate in candidates) {
      sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$candidate/api/health'),
        headers: const {'Accept': 'application/json'},
        timeout: const Duration(seconds: 3),
      ).then((res) {
        final data = _decodeJson(res.body);
        if (!completer.isCompleted && res.statusCode == 200 && data['status'] == 'online') {
          completer.complete(candidate);
        }
      }).catchError((_) {}).whenComplete(() {
        remaining--;
        if (remaining == 0 && !completer.isCompleted) {
          completer.complete(null);
        }
      });
    }

    final found = await completer.future;
    if (found != null) {
      setServerOrigin(found);
      return true;
    }
    return false;
  }

  static Future<ApiResult<TeacherProfile>> login(String identifier, String password) async {
    return _attemptLogin(identifier, password, allowAutoDiscover: true);
  }

  static Future<ApiResult<TeacherProfile>> _attemptLogin(
    String identifier,
    String password, {
    required bool allowAutoDiscover,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/login'),
        headers: _headers(includeAuth: false),
        body: jsonEncode({
          'email': identifier.trim(),
          'identifier': identifier.trim(),
          'password': password,
        }),
      );

      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true && data['token'] != null) {
        final teacher = TeacherProfile.fromJson(
          (data['teacher'] as Map<String, dynamic>?) ?? const {},
        );
        final inst = data['institution'] is Map<String, dynamic>
            ? InstitutionInfo.fromJson(data['institution'] as Map<String, dynamic>)
            : null;

        _saveSession(
          token: data['token'].toString(),
          teacher: teacher,
          institution: inst,
        );

        return ApiResult(
          success: true,
          message: _extractMessage(data, 'সফলভাবে লগইন হয়েছে'),
          data: teacher,
          statusCode: res.statusCode,
        );
      }

      return ApiResult(
        success: false,
        message: _extractMessage(data, 'ইমেইল/আইডি অথবা পাসওয়ার্ড সঠিক নয়।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      if (allowAutoDiscover) {
        final switched = await _tryDiscoverReachableOrigin();
        if (switched) {
          return _attemptLogin(identifier, password, allowAutoDiscover: false);
        }
      }
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<void> logout() async {
    try {
      if (authToken != null && authToken!.isNotEmpty) {
        await sendHttpRequest(
          method: 'POST',
          uri: Uri.parse('$baseUrl/logout'),
          headers: _headers(),
          timeout: const Duration(seconds: 5),
        );
      }
    } catch (_) {}
    clearSession();
  }

  static Future<ApiResult<bool>> changePassword({
    required String currentPassword,
    required String newPassword,
    required String confirmPassword,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/change-password'),
        headers: _headers(),
        body: jsonEncode({
          'current_password': currentPassword,
          'new_password': newPassword,
          'new_password_confirmation': confirmPassword,
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'পাসওয়ার্ড পরিবর্তন হয়েছে।' : 'পাসওয়ার্ড পরিবর্তন ব্যর্থ হয়েছে।'),
        data: ok,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<DashboardData>> getDashboard() async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/dashboard'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final dashboard = DashboardData.fromJson(data);
        currentTeacher = dashboard.teacher;
        if (dashboard.institution != null) {
          currentInstitution = dashboard.institution;
        }
        return ApiResult(
          success: true,
          message: 'OK',
          data: dashboard,
          statusCode: res.statusCode,
        );
      }
      if (res.statusCode == 401) {
        clearSession();
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'ড্যাশবোর্ড লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<ClassRoutineModel>>> getRoutine({String? day}) async {
    try {
      final uri = Uri.parse('$baseUrl/routine').replace(
        queryParameters: day != null && day.isNotEmpty ? {'day': day} : null,
      );
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final items = _extractList(data['routines']).map(ClassRoutineModel.fromJson).toList();
        return ApiResult(success: true, message: 'OK', data: items, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'রুটিন লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<StudentModel>>> getStudents({
    int? classId,
    int? sectionId,
    String? search,
    String? date,
    String mode = 'class',
    int periodNumber = 1,
  }) async {
    try {
      final query = <String, String>{};
      if (classId != null) query['class_id'] = classId.toString();
      if (sectionId != null) query['section_id'] = sectionId.toString();
      if (search != null && search.trim().isNotEmpty) query['search'] = search.trim();
      if (date != null && date.isNotEmpty) {
        query['date'] = date;
        query['mode'] = mode;
        query['period_number'] = periodNumber.toString();
      }
      final uri = Uri.parse('$baseUrl/students').replace(queryParameters: query.isEmpty ? null : query);
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final items = _extractList(data['students']).map(StudentModel.fromJson).toList();
        return ApiResult(success: true, message: 'OK', data: items, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'শিক্ষার্থীর তালিকা পাওয়া যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<int>> submitClassAttendance({
    required int academicClassId,
    int? sectionId,
    int? subjectId,
    String? subjectName,
    int periodNumber = 1,
    required String date,
    required List<Map<String, dynamic>> attendances,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/class-attendance'),
        headers: _headers(),
        body: jsonEncode({
          'academic_class_id': academicClassId,
          if (sectionId != null) 'section_id': sectionId,
          if (subjectId != null) 'subject_id': subjectId,
          if (subjectName != null && subjectName.isNotEmpty) 'subject_name': subjectName,
          'period_number': periodNumber,
          'date': date,
          'attendances': attendances,
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'ক্লাস উপস্থিতি সংরক্ষিত হয়েছে!' : 'হাজিরা সংরক্ষণ ব্যর্থ হয়েছে।'),
        data: data['saved_count'] is int ? data['saved_count'] as int : attendances.length,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<int>> submitGateAttendance({
    required String date,
    required List<Map<String, dynamic>> attendances,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/gate-attendance'),
        headers: _headers(),
        body: jsonEncode({
          'date': date,
          'attendances': attendances,
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'গেট উপস্থিতি সংরক্ষিত হয়েছে!' : 'গেট উপস্থিতি সংরক্ষণ ব্যর্থ হয়েছে।'),
        data: data['saved_count'] is int ? data['saved_count'] as int : attendances.length,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<bool>> registerDeviceToken({
    required String deviceToken,
    String platform = 'web',
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/device-token'),
        headers: _headers(),
        body: jsonEncode({
          'device_token': deviceToken,
          'platform': platform,
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(success: ok, message: _extractMessage(data, 'OK'), data: ok, statusCode: res.statusCode);
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> getPushNotifications({int? afterId}) async {
    try {
      final uri = Uri.parse('$baseUrl/notifications').replace(
        queryParameters: afterId != null && afterId > 0 ? {'after_id': afterId.toString()} : null,
      );
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(success: true, message: 'OK', data: data, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'নোটিফিকেশন লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<bool>> markPushNotificationRead(int notificationId) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/notifications/$notificationId/read'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(success: ok, message: _extractMessage(data, 'OK'), data: ok, statusCode: res.statusCode);
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<bool>> markAllPushNotificationsRead() async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/notifications/read-all'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(success: ok, message: _extractMessage(data, 'OK'), data: ok, statusCode: res.statusCode);
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<Map<String, dynamic>>>> getChatContacts({
    String? search,
    int? classId,
  }) async {
    try {
      final query = <String, String>{
        if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
        if (classId != null) 'class_id': classId.toString(),
      };
      final uri = Uri.parse('$baseUrl/chat/contacts')
          .replace(queryParameters: query.isEmpty ? null : query);
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: 'OK',
          data: _extractList(data['contacts']),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'কন্টাক্ট তালিকা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<Map<String, dynamic>>>> getChatThreads() async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/chat/threads'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: 'OK',
          data: _extractList(data['threads']),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'মেসেজ তালিকা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> getChatMessages(int peerUserId) async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/chat/messages/$peerUserId'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(success: true, message: 'OK', data: data, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'বার্তা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> sendChatMessage({
    required int receiverUserId,
    required String body,
    String? subject,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/chat/messages'),
        headers: _headers(),
        body: jsonEncode({
          'receiver_user_id': receiverUserId,
          'body': body.trim(),
          if (subject != null && subject.trim().isNotEmpty) 'subject': subject.trim(),
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'বার্তা পাঠানো হয়েছে।' : 'বার্তা পাঠানো ব্যর্থ হয়েছে।'),
        data: data,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> getMyLeaves({
    int? year,
    String? status,
  }) async {
    try {
      final query = <String, String>{
        if (year != null) 'year': year.toString(),
        if (status != null && status.isNotEmpty) 'status': status,
      };
      final uri = Uri.parse('$baseUrl/my-leaves')
          .replace(queryParameters: query.isEmpty ? null : query);
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(success: true, message: 'OK', data: data, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'ছুটির তথ্য লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> applyMyLeave({
    required String leaveType,
    required String title,
    required String startDate,
    required String endDate,
    required String reason,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/my-leaves'),
        headers: _headers(),
        body: jsonEncode({
          'leave_type': leaveType,
          'title': title.trim(),
          'start_date': startDate,
          'end_date': endDate,
          'reason': reason.trim(),
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'ছুটির আবেদন জমা হয়েছে!' : 'আবেদন জমা ব্যর্থ হয়েছে।'),
        data: data,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> getMyAttendance({
    int? year,
    int? month,
  }) async {
    try {
      final query = <String, String>{
        if (year != null) 'year': year.toString(),
        if (month != null) 'month': month.toString(),
      };
      final uri = Uri.parse('$baseUrl/my-attendance')
          .replace(queryParameters: query.isEmpty ? null : query);
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(success: true, message: 'OK', data: data, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'আপনার হাজিরার তথ্য লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> myAttendanceCheckIn({
    String status = 'auto',
    String? remarks,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/my-attendance/check-in'),
        headers: _headers(),
        body: jsonEncode({
          'status': status,
          if (remarks != null && remarks.trim().isNotEmpty) 'remarks': remarks.trim(),
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'আজকের হাজিরা রেকর্ড হয়েছে!' : 'হাজিরা রেকর্ড ব্যর্থ হয়েছে।'),
        data: data,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> scanQrAttendance({
    required String qrData,
    String? date,
    DateTime? scannedAt,
    String? scannedTime,
    int? classId,
    int? sectionId,
    int periodNumber = 1,
    String? subjectName,
    String statusOverride = 'auto',
  }) async {
    try {
      final scanTs = (scannedAt ?? DateTime.now()).toIso8601String();
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/qr-attendance/scan'),
        headers: _headers(),
        body: jsonEncode({
          'qr_data': qrData.trim(),
          if (date != null && date.isNotEmpty) 'date': date,
          'scanned_at': scanTs,
          if (scannedTime != null && scannedTime.isNotEmpty) 'scanned_time': scannedTime,
          if (classId != null) 'class_id': classId,
          if (sectionId != null) 'section_id': sectionId,
          'period_number': periodNumber,
          if (subjectName != null && subjectName.isNotEmpty) 'subject_name': subjectName,
          'status_override': statusOverride,
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'হাজিরা সফলভাবে নেওয়া হয়েছে!' : 'QR স্ক্যান ব্যর্থ হয়েছে।'),
        data: data,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> getQrAttendanceToday({
    String? date,
    int? classId,
    int? sectionId,
  }) async {
    try {
      final query = <String, String>{
        if (date != null && date.isNotEmpty) 'date': date,
        if (classId != null) 'class_id': classId.toString(),
        if (sectionId != null) 'section_id': sectionId.toString(),
      };
      final uri = Uri.parse('$baseUrl/qr-attendance/today')
          .replace(queryParameters: query.isEmpty ? null : query);
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(success: true, message: 'OK', data: data, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'আজকের QR হাজিরা তালিকা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<YearlyAttendanceReport>> getYearlyAttendance({
    required int year,
    int? classId,
    int? sectionId,
    int? studentId,
    int? month,
  }) async {
    try {
      final query = <String, String>{
        'year': year.toString(),
        if (classId != null) 'class_id': classId.toString(),
        if (sectionId != null) 'section_id': sectionId.toString(),
        if (studentId != null) 'student_id': studentId.toString(),
        if (month != null) 'month': month.toString(),
      };
      final uri = Uri.parse('$baseUrl/attendance/yearly').replace(queryParameters: query);
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: 'OK',
          data: YearlyAttendanceReport.fromJson(data),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, '১২ মাসের হাজিরা রিপোর্ট লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<TeacherAiInsights>> getAiInsights({int? year}) async {
    try {
      final uri = Uri.parse('$baseUrl/ai-insights').replace(
        queryParameters: year != null ? {'year': year.toString()} : null,
      );
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true && data['insights'] is Map<String, dynamic>) {
        return ApiResult(
          success: true,
          message: 'OK',
          data: TeacherAiInsights.fromJson(data['insights'] as Map<String, dynamic>),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'AI বিশ্লেষণ লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<ClassReportModel>>> getClassReports({
    int? year,
    int? month,
    int? classId,
    int? sectionId,
    String timeline = 'all',
  }) async {
    try {
      final query = <String, String>{
        if (year != null) 'year': year.toString(),
        if (month != null) 'month': month.toString(),
        if (classId != null) 'class_id': classId.toString(),
        if (sectionId != null) 'section_id': sectionId.toString(),
        if (timeline != 'all') 'timeline': timeline,
      };
      final uri = Uri.parse('$baseUrl/class-reports')
          .replace(queryParameters: query.isEmpty ? null : query);
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final items = _extractList(data['reports']).map(ClassReportModel.fromJson).toList();
        return ApiResult(success: true, message: 'OK', data: items, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'ক্লাস রিপোর্ট লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<ClassReportModel>> submitClassReport({
    required int academicClassId,
    int? sectionId,
    int? subjectId,
    required String subjectName,
    String? bookName,
    String? chapterName,
    String? pageNumber,
    required String date,
    int periodNumber = 1,
    required bool classConducted,
    String? planType,
    String? topicsCovered,
    String? homeworkAssigned,
    String? nextClassPlan,
    String? nextClassDate,
    String? cancellationReason,
    String? remarks,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/class-reports'),
        headers: _headers(),
        body: jsonEncode({
          'academic_class_id': academicClassId,
          if (sectionId != null) 'section_id': sectionId,
          if (subjectId != null) 'subject_id': subjectId,
          'subject_name': subjectName,
          if (bookName != null && bookName.isNotEmpty) 'book_name': bookName,
          if (chapterName != null && chapterName.isNotEmpty) 'chapter_name': chapterName,
          if (pageNumber != null && pageNumber.isNotEmpty) 'page_number': pageNumber,
          'date': date,
          'period_number': periodNumber,
          'class_conducted': classConducted,
          if (planType != null && planType.isNotEmpty) 'plan_type': planType,
          if (topicsCovered != null && topicsCovered.isNotEmpty) 'topics_covered': topicsCovered,
          if (homeworkAssigned != null && homeworkAssigned.isNotEmpty)
            'homework_assigned': homeworkAssigned,
          if (nextClassPlan != null && nextClassPlan.isNotEmpty) 'next_class_plan': nextClassPlan,
          if (nextClassDate != null && nextClassDate.isNotEmpty) 'next_class_date': nextClassDate,
          if (cancellationReason != null && cancellationReason.isNotEmpty)
            'cancellation_reason': cancellationReason,
          if (remarks != null && remarks.isNotEmpty) 'remarks': remarks,
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'রিপোর্ট সংরক্ষিত হয়েছে!' : 'রিপোর্ট সংরক্ষণ ব্যর্থ হয়েছে।'),
        data: ok && data['report'] is Map<String, dynamic>
            ? ClassReportModel.fromJson(data['report'] as Map<String, dynamic>)
            : null,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<ClassReportModel>> updateClassReport({
    required int reportId,
    required String subjectName,
    String? bookName,
    String? chapterName,
    String? pageNumber,
    required String date,
    int periodNumber = 1,
    required bool classConducted,
    String? planType,
    String? topicsCovered,
    String? homeworkAssigned,
    String? nextClassPlan,
    String? nextClassDate,
    String? cancellationReason,
    String? remarks,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'PUT',
        uri: Uri.parse('$baseUrl/class-reports/$reportId'),
        headers: _headers(),
        body: jsonEncode({
          'subject_name': subjectName,
          if (bookName != null && bookName.isNotEmpty) 'book_name': bookName,
          if (chapterName != null && chapterName.isNotEmpty) 'chapter_name': chapterName,
          if (pageNumber != null && pageNumber.isNotEmpty) 'page_number': pageNumber,
          'date': date,
          'period_number': periodNumber,
          'class_conducted': classConducted,
          if (planType != null && planType.isNotEmpty) 'plan_type': planType,
          'topics_covered': topicsCovered ?? '',
          'homework_assigned': homeworkAssigned ?? '',
          'next_class_plan': nextClassPlan ?? '',
          if (nextClassDate != null && nextClassDate.isNotEmpty) 'next_class_date': nextClassDate,
          'cancellation_reason': cancellationReason ?? '',
          'remarks': remarks ?? '',
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'রিপোর্ট হালনাগাদ হয়েছে!' : 'হালনাগাদ ব্যর্থ হয়েছে।'),
        data: ok && data['report'] is Map<String, dynamic>
            ? ClassReportModel.fromJson(data['report'] as Map<String, dynamic>)
            : null,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<HomeworkModel>>> getHomeworks({
    int? year,
    int? month,
    int? classId,
    int? sectionId,
    String timeline = 'all',
  }) async {
    try {
      final query = <String, String>{
        if (year != null) 'year': year.toString(),
        if (month != null) 'month': month.toString(),
        if (classId != null) 'class_id': classId.toString(),
        if (sectionId != null) 'section_id': sectionId.toString(),
        if (timeline != 'all') 'timeline': timeline,
      };
      final uri = Uri.parse('$baseUrl/homework')
          .replace(queryParameters: query.isEmpty ? null : query);
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final items = _extractList(data['homeworks']).map(HomeworkModel.fromJson).toList();
        return ApiResult(success: true, message: 'OK', data: items, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'হোমওয়ার্ক লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<HomeworkModel>> submitHomework({
    required int academicClassId,
    int? sectionId,
    required String subject,
    String? bookName,
    String? chapterName,
    String? pageNumber,
    required String title,
    required String description,
    required String assignedDate,
    required String dueDate,
    int totalMarks = 100,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/homework'),
        headers: _headers(),
        body: jsonEncode({
          'academic_class_id': academicClassId,
          if (sectionId != null) 'section_id': sectionId,
          'subject': subject,
          if (bookName != null && bookName.isNotEmpty) 'book_name': bookName,
          if (chapterName != null && chapterName.isNotEmpty) 'chapter_name': chapterName,
          if (pageNumber != null && pageNumber.isNotEmpty) 'page_number': pageNumber,
          'title': title,
          'description': description,
          'assigned_date': assignedDate,
          'due_date': dueDate,
          'total_marks': totalMarks,
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'হোমওয়ার্ক দেওয়া হয়েছে!' : 'হোমওয়ার্ক সংরক্ষণ ব্যর্থ হয়েছে।'),
        data: ok && data['homework'] is Map<String, dynamic>
            ? HomeworkModel.fromJson(data['homework'] as Map<String, dynamic>)
            : null,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<HomeworkSubmissionModel>>> getHomeworkSubmissions(int homeworkId) async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/homework/$homeworkId/submissions'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      final list = ok && data['submissions'] is List
          ? (data['submissions'] as List)
              .whereType<Map<String, dynamic>>()
              .map(HomeworkSubmissionModel.fromJson)
              .toList()
          : <HomeworkSubmissionModel>[];
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'সফল' : 'জমা তালিকা লোড করা যায়নি।'),
        data: list,
      );
    } catch (e) {
      return ApiResult(success: false, message: 'নেটওয়ার্ক ত্রুটি: $e');
    }
  }

  static Future<ApiResult<HomeworkSubmissionModel>> gradeHomeworkSubmission({
    required int submissionId,
    int? marksObtained,
    String? teacherFeedback,
    String? status,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/homework-submissions/$submissionId/grade'),
        headers: _headers(),
        body: jsonEncode({
          if (marksObtained != null) 'marks_obtained': marksObtained,
          if (teacherFeedback != null) 'teacher_feedback': teacherFeedback,
          if (status != null) 'status': status,
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'মূল্যায়ন সংরক্ষিত হয়েছে!' : 'মূল্যায়ন ব্যর্থ হয়েছে।'),
        data: ok && data['submission'] is Map<String, dynamic>
            ? HomeworkSubmissionModel.fromJson(data['submission'] as Map<String, dynamic>)
            : null,
      );
    } catch (e) {
      return ApiResult(success: false, message: 'নেটওয়ার্ক ত্রুটি: $e');
    }
  }

  static Future<ApiResult<HomeworkModel>> updateHomework({
    required int homeworkId,
    required String subject,
    String? bookName,
    String? chapterName,
    String? pageNumber,
    required String title,
    required String description,
    required String assignedDate,
    required String dueDate,
    int totalMarks = 100,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'PUT',
        uri: Uri.parse('$baseUrl/homework/$homeworkId'),
        headers: _headers(),
        body: jsonEncode({
          'subject': subject,
          if (bookName != null && bookName.isNotEmpty) 'book_name': bookName,
          if (chapterName != null && chapterName.isNotEmpty) 'chapter_name': chapterName,
          if (pageNumber != null && pageNumber.isNotEmpty) 'page_number': pageNumber,
          'title': title,
          'description': description,
          'assigned_date': assignedDate,
          'due_date': dueDate,
          'total_marks': totalMarks,
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'হোমওয়ার্ক হালনাগাদ হয়েছে!' : 'হালনাগাদ ব্যর্থ হয়েছে।'),
        data: ok && data['homework'] is Map<String, dynamic>
            ? HomeworkModel.fromJson(data['homework'] as Map<String, dynamic>)
            : null,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<({List<ExamModel> exams, List<SubjectModel> subjects})>> getExamsAndSubjects({
    int? classId,
  }) async {
    try {
      final uri = Uri.parse('$baseUrl/exams').replace(
        queryParameters: classId != null ? {'class_id': classId.toString()} : null,
      );
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final exams = _extractList(data['exams']).map(ExamModel.fromJson).toList();
        final subjects = _extractList(data['subjects']).map(SubjectModel.fromJson).toList();
        return ApiResult(
          success: true,
          message: 'OK',
          data: (exams: exams, subjects: subjects),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'পরীক্ষা ও বিষয়ের তালিকা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<MarkEntryModel>>> getMarks({
    required int examId,
    required String subjectName,
    int? classId,
    int? sectionId,
    double defaultTotal = 100.0,
  }) async {
    try {
      final query = <String, String>{
        'exam_id': examId.toString(),
        'subject_name': subjectName,
        if (classId != null) 'class_id': classId.toString(),
        if (sectionId != null) 'section_id': sectionId.toString(),
      };
      final uri = Uri.parse('$baseUrl/marks').replace(queryParameters: query);
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final entries = _extractList(data['entries'])
            .map((e) => MarkEntryModel.fromJson(e, defaultTotal: defaultTotal))
            .toList();
        return ApiResult(success: true, message: 'OK', data: entries, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'নম্বর তালিকা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<int>> submitMarks({
    required int examId,
    int? subjectId,
    required String subjectName,
    required List<Map<String, dynamic>> marks,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/marks'),
        headers: _headers(),
        body: jsonEncode({
          'exam_id': examId,
          if (subjectId != null) 'subject_id': subjectId,
          'subject_name': subjectName,
          'marks': marks,
        }),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'নম্বর সফলভাবে সংরক্ষিত হয়েছে!' : 'নম্বর সংরক্ষণ ব্যর্থ হয়েছে।'),
        data: data['saved_count'] is int ? data['saved_count'] as int : marks.length,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<StudentLeaveModel>>> getLeaves({String? status}) async {
    try {
      final uri = Uri.parse('$baseUrl/leaves').replace(
        queryParameters: status != null && status.isNotEmpty ? {'status': status} : null,
      );
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final items = _extractList(data['leaves']).map(StudentLeaveModel.fromJson).toList();
        return ApiResult(success: true, message: 'OK', data: items, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'ছুটির আবেদন লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<bool>> updateLeaveStatus(int leaveId, String status) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/leaves/$leaveId/status'),
        headers: _headers(),
        body: jsonEncode({'status': status}),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'স্ট্যাটাস আপডেট হয়েছে।' : 'স্ট্যাটাস আপডেট ব্যর্থ হয়েছে।'),
        data: ok,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<NoticeModel>>> getNotices() async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/notices'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final items = _extractList(data['notices']).map(NoticeModel.fromJson).toList();
        return ApiResult(success: true, message: 'OK', data: items, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'নোটিশ লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<({int unreadCount, List<TeacherMessageModel> messages})>> getMessages() async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/messages'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final items = _extractList(data['messages']).map(TeacherMessageModel.fromJson).toList();
        final unread = data['unread_count'] is int ? data['unread_count'] as int : 0;
        return ApiResult(
          success: true,
          message: 'OK',
          data: (unreadCount: unread, messages: items),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'বার্তা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<bool>> markMessageRead(int messageId) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/messages/$messageId/read'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, 'আপডেট সম্পন্ন'),
        data: ok,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<({TeacherSalaryStructure? structure, List<TeacherPayroll> payrolls})>>
      getPayrolls() async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/payrolls'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final structure = data['salary_structure'] is Map<String, dynamic>
            ? TeacherSalaryStructure.fromJson(data['salary_structure'] as Map<String, dynamic>)
            : null;
        final payrolls = _extractList(data['payrolls']).map(TeacherPayroll.fromJson).toList();
        return ApiResult(
          success: true,
          message: 'OK',
          data: (structure: structure, payrolls: payrolls),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'বেতন-ভাতা তথ্য লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> getStudentFees({
    int? classId,
    String? search,
    String? balanceStatus,
  }) async {
    try {
      final query = <String, String>{
        if (classId != null) 'class_id': classId.toString(),
        if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
        if (balanceStatus != null && balanceStatus.isNotEmpty) 'balance_status': balanceStatus,
      };
      final uri = Uri.parse('$baseUrl/student-fees')
          .replace(queryParameters: query.isEmpty ? null : query);
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(success: true, message: 'OK', data: data, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'শিক্ষার্থীদের ফি তালিকা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> getStudentFeeLedger(int studentId) async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/student-fees/$studentId'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(success: true, message: 'OK', data: data, statusCode: res.statusCode);
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'শিক্ষার্থীর ফি লেজার লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> collectStudentFee({
    required int studentId,
    int? feeId,
    String? category,
    String? title,
    double? billAmount,
    required double receivedAmount,
    String paymentMethod = 'Cash',
    String? notes,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/student-fees/$studentId/collect'),
        headers: _headers(),
        body: jsonEncode({
          if (feeId != null) 'fee_id': feeId,
          if (category != null && category.isNotEmpty) 'category': category,
          if (title != null && title.isNotEmpty) 'title': title,
          if (billAmount != null && billAmount > 0) 'bill_amount': billAmount,
          'received_amount': receivedAmount,
          'payment_method': paymentMethod,
          if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
        }),
      );
      final data = _decodeJson(res.body);
      if ((res.statusCode == 200 || res.statusCode == 201) && data['success'] == true) {
        return ApiResult(
          success: true,
          message: _extractMessage(data, 'ফি সফলভাবে জমা হয়েছে!'),
          data: data,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'ফি জমা দেওয়া যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> createStudentFeeCharge({
    required int studentId,
    required String category,
    required String title,
    required double amount,
    String? dueDate,
    String? notes,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/student-fees/$studentId/charge'),
        headers: _headers(),
        body: jsonEncode({
          'category': category,
          'title': title,
          'amount': amount,
          if (dueDate != null && dueDate.isNotEmpty) 'due_date': dueDate,
          if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
        }),
      );
      final data = _decodeJson(res.body);
      if ((res.statusCode == 200 || res.statusCode == 201) && data['success'] == true) {
        return ApiResult(
          success: true,
          message: _extractMessage(data, 'নতুন ফি সফলভাবে যোগ হয়েছে!'),
          data: data,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'নতুন ফি যোগ করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  // =======================================================================
  // SUPER ADMIN COMPLAINT & SUPPORT BOX
  // =======================================================================

  static Future<ApiResult<List<Map<String, dynamic>>>> getComplaints() async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/complaints'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200) {
        final rawList = (data['complaints'] as List?) ?? [];
        final list = rawList
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        return ApiResult(
          success: true,
          message: 'অভিযোগ তালিকা লোড হয়েছে।',
          data: list,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'অভিযোগ তালিকা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> submitComplaint({
    required String subject,
    required String description,
    String? problemArea,
    String category = 'app_issue',
    String priority = 'medium',
    String? phone,
    List<Map<String, dynamic>> attachmentsBase64 = const [],
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/complaints'),
        headers: _headers(),
        timeout: const Duration(seconds: 30),
        body: jsonEncode({
          'subject': subject.trim(),
          'description': description.trim(),
          if (problemArea != null && problemArea.trim().isNotEmpty) 'problem_area': problemArea.trim(),
          'category': category,
          'priority': priority,
          if (phone != null && phone.trim().isNotEmpty) 'phone': phone.trim(),
          if (attachmentsBase64.isNotEmpty) 'attachments_base64': attachmentsBase64,
        }),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 || res.statusCode == 201) {
        return ApiResult(
          success: true,
          message: _extractMessage(data, 'আপনার অভিযোগ সুপার অ্যাডমিন প্যানেলে পাঠানো হয়েছে!'),
          data: data,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'অভিযোগ পাঠানো যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }
}
