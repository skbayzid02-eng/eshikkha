import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../models/activity_models.dart';
import '../models/ai_insight_model.dart';
import '../models/teacher_profile.dart';
import '../models/yearly_attendance_model.dart';
import 'http_transport.dart';
import 'offline_sync_manager.dart';
import 'teacher_secure_token_storage.dart';

enum TeacherAuthErrorType {
  none,
  validation,
  invalidCredentials,
  accountInactive,
  accountNotActivated,
  rateLimited,
  server,
  network,
  sessionExpired,
}

class ApiResult<T> {
  final bool success;
  final String message;
  final T? data;
  final int statusCode;
  final TeacherAuthErrorType errorType;
  final bool isOfflinePending;
  final String? errorCode;

  const ApiResult({
    required this.success,
    required this.message,
    this.data,
    this.statusCode = 0,
    this.errorType = TeacherAuthErrorType.none,
    this.isOfflinePending = false,
    this.errorCode,
  });
}

class TeacherApiService {
  static const String _tokenKey = 'eshikkha_teacher_token';
  static const String _teacherKey = 'eshikkha_teacher_profile';
  static const String _institutionKey = 'eshikkha_teacher_institution';
  static const String _originKey = 'eshikkha_teacher_server_origin';

  /// Production HTTPS domain (configurable at build time via --dart-define=ESHIKKHA_API_ORIGIN=https://...)
  static const String productionServerOrigin = String.fromEnvironment(
    'ESHIKKHA_API_ORIGIN',
    defaultValue: 'https://eshikkha.edu.bd',
  );

  static String? authToken;
  static TeacherProfile? currentTeacher;
  static InstitutionInfo? currentInstitution;
  static String _serverOrigin = defaultServerOrigin();
  static bool _handlingSessionExpiry = false;

  /// Centralized callback triggered when any authenticated call gets HTTP 401.
  static void Function()? onSessionExpired;

  static String get serverOrigin => _serverOrigin;
  static String get baseUrl => '$_serverOrigin/api/teacher';

  static bool isInsecureOrLocalHost(String host) {
    final h = host.trim().toLowerCase();
    return h.isEmpty ||
        h == 'localhost' ||
        h == '127.0.0.1' ||
        h == '10.0.2.2' ||
        h == 'eshikkha.test' ||
        h.endsWith('.test') ||
        h.endsWith('.local') ||
        h.startsWith('192.168.') ||
        h.startsWith('10.');
  }

  static bool isAllowedServerOrigin(String raw, {bool? enforceProductionHttps}) {
    final strictHttps = enforceProductionHttps ?? kReleaseMode;
    final uri = Uri.tryParse(_normalizeOrigin(raw));
    if (uri == null || !uri.hasScheme || uri.host.trim().isEmpty) {
      return false;
    }
    if (strictHttps) {
      if (uri.scheme.toLowerCase() != 'https') return false;
      if (isInsecureOrLocalHost(uri.host)) return false;
    }
    return uri.scheme == 'https' || uri.scheme == 'http';
  }

  static void initSession() {
    onUnauthorizedHttpResponse = handleUnauthorizedResponse;
    final savedOrigin = readLocalValue(_originKey);
    if (savedOrigin != null && savedOrigin.trim().isNotEmpty && isAllowedServerOrigin(savedOrigin)) {
      _serverOrigin = _normalizeOrigin(savedOrigin);
    } else {
      _serverOrigin = defaultServerOrigin();
    }

    // Read token from encrypted vault; migrate & delete any legacy plaintext token
    final secureToken = TeacherSecureTokenStorage.readToken();
    if (secureToken != null && secureToken.isNotEmpty) {
      authToken = secureToken;
    } else {
      final legacyToken = readLocalValue(_tokenKey);
      if (legacyToken != null && legacyToken.trim().isNotEmpty) {
        authToken = legacyToken.trim();
        TeacherSecureTokenStorage.writeToken(authToken!);
        removeLocalValue(_tokenKey);
      } else {
        authToken = null;
      }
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

  static bool setServerOrigin(String origin, {bool? enforceProductionHttps}) {
    final normalized = _normalizeOrigin(origin);
    if (!isAllowedServerOrigin(normalized, enforceProductionHttps: enforceProductionHttps)) {
      return false;
    }
    _serverOrigin = normalized;
    writeLocalValue(_originKey, _serverOrigin);
    return true;
  }

  /// Verify server health BEFORE persisting the URL (prevents saving broken/wrong server URLs).
  static Future<ApiResult<bool>> verifyAndSetServerOrigin(
    String rawOrigin, {
    bool? enforceProductionHttps,
  }) async {
    final normalized = _normalizeOrigin(rawOrigin);
    if (!isAllowedServerOrigin(normalized, enforceProductionHttps: enforceProductionHttps)) {
      return const ApiResult(
        success: false,
        message: 'সঠিক HTTPS প্রোডাকশন সার্ভার ডোমেইন দিন (যেমন: https://eshikkha.edu.bd)',
        errorType: TeacherAuthErrorType.validation,
      );
    }
    final health = await checkHealthForOrigin(normalized);
    if (!health.success) {
      return health;
    }
    _serverOrigin = normalized;
    writeLocalValue(_originKey, _serverOrigin);
    return health;
  }

  static String _normalizeOrigin(String raw) {
    var trimmed = raw.trim();
    if (trimmed.isEmpty) return defaultServerOrigin();
    if (!trimmed.startsWith('http://') && !trimmed.startsWith('https://')) {
      trimmed = 'https://$trimmed';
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
    final activeUid = teacher.userId ?? teacher.id;
    if (activeUid != null) {
      OfflineSyncManager.switchActiveTeacher(
        activeUid,
        institutionId: institution?.id,
      );
    }
    TeacherSecureTokenStorage.writeToken(token);
    removeLocalValue(_tokenKey);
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
    TeacherSecureTokenStorage.deleteToken();
    removeLocalValue(_tokenKey);
    removeLocalValue(_teacherKey);
    removeLocalValue(_institutionKey);
    OfflineSyncManager.clearUserDataOnLogout();
  }

  /// Centralized handler invoked when any authenticated request gets HTTP 401.
  static void handleUnauthorizedResponse() {
    if (_handlingSessionExpiry) return;
    if (authToken == null || authToken!.isEmpty) return;
    _handlingSessionExpiry = true;
    try {
      clearSession();
      onSessionExpired?.call();
    } finally {
      _handlingSessionExpiry = false;
    }
  }

  static Map<String, String> _headers({bool includeAuth = true}) {
    final map = <String, String>{
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'Accept-Language': TeacherLanguage.current.value,
      'X-Report-Language': TeacherLanguage.reportLanguage.value,
    };
    if (includeAuth && authToken != null && authToken!.isNotEmpty) {
      map['Authorization'] = 'Bearer $authToken';
    }
    return map;
  }

  static String _friendlyError(Object e) {
    if (e is TimeoutException) {
      return TeacherLanguage.t(
        'Server response timed out. Please verify your internet connection.',
        'সার্ভার থেকে সাড়া পাওয়া যায়নি (Timeout)। সার্ভার চালু আছে কিনা যাচাই করুন।',
      );
    }
    final text = e.toString();
    if (text.contains('Failed to fetch') ||
        text.contains('SocketException') ||
        text.contains('Connection refused') ||
        text.contains('NetworkError')) {
      return TeacherLanguage.t(
        'Could not connect to server ($_serverOrigin). Please check your connection.',
        'সার্ভারে সংযোগ স্থাপন করা যায়নি ($_serverOrigin)। লারাভেল সার্ভার চালু আছে কিনা নিশ্চিত করুন।',
      );
    }
    return TeacherLanguage.t('Connection error: $text', 'সংযোগ ত্রুটি: $text');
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

  static Future<ApiResult<bool>> checkHealth() => checkHealthForOrigin(_serverOrigin);

  static Future<ApiResult<bool>> checkHealthForOrigin(String rawOrigin) async {
    final normalized = _normalizeOrigin(rawOrigin);
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$normalized/api/health'),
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
        errorType: TeacherAuthErrorType.server,
      );
    } catch (e) {
      return ApiResult(
        success: false,
        message: _friendlyError(e),
        errorType: TeacherAuthErrorType.network,
      );
    }
  }

  static TeacherAuthErrorType _classifyAuthError(int statusCode, Map<String, dynamic> data) {
    final code = (data['error_code'] ?? '').toString().trim();
    if (code == 'account_inactive') return TeacherAuthErrorType.accountInactive;
    if (code == 'account_not_activated') return TeacherAuthErrorType.accountNotActivated;
    if (code == 'invalid_credentials') return TeacherAuthErrorType.invalidCredentials;
    if (code == 'validation_error' || statusCode == 422) return TeacherAuthErrorType.validation;
    if (statusCode == 429) return TeacherAuthErrorType.rateLimited;
    if (statusCode == 401) return TeacherAuthErrorType.invalidCredentials;
    if (statusCode == 403) return TeacherAuthErrorType.accountInactive;
    if (statusCode >= 500) return TeacherAuthErrorType.server;
    return TeacherAuthErrorType.server;
  }

  /// Login directly against configured server (no production LAN auto-discovery).
  static Future<ApiResult<TeacherProfile>> login(
    String identifier,
    String password, {
    String? activationCode,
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
          if (activationCode != null && activationCode.trim().isNotEmpty)
            'activation_code': activationCode.trim(),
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

      final errType = _classifyAuthError(res.statusCode, data);
      final defaultMsg = switch (errType) {
        TeacherAuthErrorType.invalidCredentials => 'ইমেইল/আইডি অথবা পাসওয়ার্ড সঠিক নয়।',
        TeacherAuthErrorType.accountInactive =>
          'আপনার শিক্ষক অ্যাকাউন্টটি নিষ্ক্রিয় রয়েছে। প্রতিষ্ঠানের অ্যাডমিনের সাথে যোগাযোগ করুন।',
        TeacherAuthErrorType.accountNotActivated =>
          'আপনার অ্যাকাউন্টটি এখনো সক্রিয় (Activate) করা হয়নি। অ্যাডমিনের কাছ থেকে অ্যাক্টিভেশন কোড নিন।',
        TeacherAuthErrorType.rateLimited => 'অতিরিক্ত চেষ্টার কারণে সাময়িকভাবে ব্লক করা হয়েছে। কিছুক্ষণ পর চেষ্টা করুন।',
        TeacherAuthErrorType.server => 'সার্ভারে সাময়িক সমস্যা হয়েছে। অনুগ্রহ করে কিছুক্ষণ পর চেষ্টা করুন।',
        _ => 'লগইন সম্পন্ন করা যায়নি। তথ্য যাচাই করে আবার চেষ্টা করুন।',
      };

      return ApiResult(
        success: false,
        message: _extractMessage(data, defaultMsg),
        statusCode: res.statusCode,
        errorType: errType,
      );
    } catch (e) {
      return ApiResult(
        success: false,
        message: _friendlyError(e),
        errorType: TeacherAuthErrorType.network,
      );
    }
  }

  /// Fetch real Teacher Profile & Institution info from server and refresh session cache.
  static Future<ApiResult<TeacherProfile>> fetchProfile() async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/profile'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true && data['teacher'] is Map<String, dynamic>) {
        final teacher = TeacherProfile.fromJson(data['teacher'] as Map<String, dynamic>);
        final inst = data['institution'] is Map<String, dynamic>
            ? InstitutionInfo.fromJson(data['institution'] as Map<String, dynamic>)
            : null;
        if (authToken != null && authToken!.isNotEmpty) {
          _saveSession(token: authToken!, teacher: teacher, institution: inst);
        }
        return ApiResult(
          success: true,
          message: 'OK',
          data: teacher,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'শিক্ষক প্রোফাইল লোড করা যায়নি।'),
        statusCode: res.statusCode,
        errorType: _classifyAuthError(res.statusCode, data),
      );
    } catch (e) {
      return ApiResult(
        success: false,
        message: _friendlyError(e),
        errorType: TeacherAuthErrorType.network,
      );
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
    bool allowEdit = false,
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
          'allow_edit': allowEdit,
          'attendances': attendances,
        }),
      );
      final data = _decodeJson(res.body);
      final isOfflinePending = data['offline_queued'] == true;
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(
          data,
          isOfflinePending
              ? 'অফলাইন Pending: হাজিরা কিউতে সংরক্ষিত হয়েছে (সার্ভার নিশ্চিতকরণের অপেক্ষায়)।'
              : (ok ? 'ক্লাস উপস্থিতি সংরক্ষিত হয়েছে!' : 'হাজিরা সংরক্ষণ ব্যর্থ হয়েছে।'),
        ),
        data: data['saved_count'] is int ? data['saved_count'] as int : attendances.length,
        statusCode: res.statusCode,
        isOfflinePending: isOfflinePending,
        errorCode: data['error_code']?.toString(),
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<int>> submitGateAttendance({
    required String date,
    bool allowEdit = false,
    required List<Map<String, dynamic>> attendances,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/gate-attendance'),
        headers: _headers(),
        body: jsonEncode({
          'date': date,
          'allow_edit': allowEdit,
          'attendances': attendances,
        }),
      );
      final data = _decodeJson(res.body);
      final isOfflinePending = data['offline_queued'] == true;
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(
          data,
          isOfflinePending
              ? 'অফলাইন Pending: গেট হাজিরা কিউতে সংরক্ষিত হয়েছে (সার্ভার নিশ্চিতকরণের অপেক্ষায়)।'
              : (ok ? 'গেট উপস্থিতি সংরক্ষিত হয়েছে!' : 'গেট উপস্থিতি সংরক্ষণ ব্যর্থ হয়েছে।'),
        ),
        data: data['saved_count'] is int ? data['saved_count'] as int : attendances.length,
        statusCode: res.statusCode,
        isOfflinePending: isOfflinePending,
        errorCode: data['error_code']?.toString(),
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
      if (res.statusCode == 202 || data['offline_queued'] == true) {
        return ApiResult(
          success: true,
          message: 'ইন্টারনেট নেই — বার্তা Pending Sync হিসেবে সংরক্ষিত হয়েছে। নেট ফিরলে পাঠানো হবে।',
          data: data,
          statusCode: res.statusCode,
          isOfflinePending: true,
        );
      }
      final ok = (res.statusCode == 200 || res.statusCode == 201) && data['success'] == true;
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
    String method = 'app',
    double? latitude,
    double? longitude,
  }) async {
    try {
      final nowIso = DateTime.now().toIso8601String();
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/my-attendance/check-in'),
        headers: _headers(),
        body: jsonEncode({
          'action': 'check_in',
          'status': status,
          'method': method,
          'checked_in_at': nowIso,
          if (latitude != null) 'latitude': latitude,
          if (longitude != null) 'longitude': longitude,
          if (remarks != null && remarks.trim().isNotEmpty) 'remarks': remarks.trim(),
        }),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 202 || data['offline_queued'] == true) {
        return ApiResult(
          success: true,
          message: 'ইন্টারনেট নেই — আপনার Check-in Pending Sync হিসেবে সংরক্ষিত হয়েছে। নেট ফিরলে সিঙ্ক হবে।',
          data: data,
          statusCode: res.statusCode,
          isOfflinePending: true,
        );
      }
      final ok = (res.statusCode == 200 || res.statusCode == 201) && data['success'] == true;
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

  static Future<ApiResult<Map<String, dynamic>>> myAttendanceCheckOut({
    String? remarks,
    double? latitude,
    double? longitude,
  }) async {
    try {
      final nowIso = DateTime.now().toIso8601String();
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/my-attendance/check-out'),
        headers: _headers(),
        body: jsonEncode({
          'action': 'check_out',
          'checked_out_at': nowIso,
          if (latitude != null) 'latitude': latitude,
          if (longitude != null) 'longitude': longitude,
          if (remarks != null && remarks.trim().isNotEmpty) 'remarks': remarks.trim(),
        }),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 202 || data['offline_queued'] == true) {
        return ApiResult(
          success: true,
          message: 'ইন্টারনেট নেই — আপনার Check-out Pending Sync হিসেবে সংরক্ষিত হয়েছে।',
          data: data,
          statusCode: res.statusCode,
          isOfflinePending: true,
        );
      }
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'আজকের Check-out রেকর্ড হয়েছে!' : 'Check-out ব্যর্থ হয়েছে।'),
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
      final isOfflineQueued =
          data['offline_queued'] == true || data['verification_status'] == 'offline_queued';
      final isServerVerified = res.statusCode == 200 &&
          data['success'] == true &&
          !isOfflineQueued &&
          data['server_verified'] != false;
      return ApiResult(
        success: isServerVerified,
        message: _extractMessage(
          data,
          isOfflineQueued
              ? 'অফলাইন Pending Sync: সার্ভার যাচাইয়ের অপেক্ষায় রয়েছে।'
              : (isServerVerified ? 'হাজিরা সফলভাবে যাচাই ও নেওয়া হয়েছে!' : 'QR স্ক্যান ব্যর্থ হয়েছে।'),
        ),
        data: data,
        statusCode: res.statusCode,
        isOfflinePending: isOfflineQueued,
        errorCode: data['error_code']?.toString(),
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
    int? presentCount,
    int? absentCount,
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
          if (presentCount != null) 'present_count': presentCount,
          if (absentCount != null) 'absent_count': absentCount,
          if (remarks != null && remarks.isNotEmpty) 'remarks': remarks,
        }),
      );
      final data = _decodeJson(res.body);
      final isOfflinePending = data['offline_queued'] == true;
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'রিপোর্ট সংরক্ষিত হয়েছে!' : 'রিপোর্ট সংরক্ষণ ব্যর্থ হয়েছে।'),
        data: ok && data['report'] is Map<String, dynamic>
            ? ClassReportModel.fromJson(data['report'] as Map<String, dynamic>)
            : null,
        statusCode: res.statusCode,
        isOfflinePending: isOfflinePending,
        errorCode: data['error_code']?.toString(),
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
    int? presentCount,
    int? absentCount,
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
          if (presentCount != null) 'present_count': presentCount,
          if (absentCount != null) 'absent_count': absentCount,
          'remarks': remarks ?? '',
        }),
      );
      final data = _decodeJson(res.body);
      final isOfflinePending = data['offline_queued'] == true;
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'রিপোর্ট হালনাগাদ হয়েছে!' : 'হালনাগাদ ব্যর্থ হয়েছে।'),
        data: ok && data['report'] is Map<String, dynamic>
            ? ClassReportModel.fromJson(data['report'] as Map<String, dynamic>)
            : null,
        statusCode: res.statusCode,
        isOfflinePending: isOfflinePending,
        errorCode: data['error_code']?.toString(),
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
    String? status,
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
          if (status != null && status.isNotEmpty) 'status': status,
        }),
      );
      final data = _decodeJson(res.body);
      final isOfflinePending = data['offline_queued'] == true;
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(
          data,
          isOfflinePending
              ? 'অফলাইন Pending Sync: হোমওয়ার্ক পরিবর্তন কিউতে সংরক্ষিত হয়েছে।'
              : (ok ? 'হোমওয়ার্ক হালনাগাদ হয়েছে!' : 'হালনাগাদ ব্যর্থ হয়েছে।'),
        ),
        data: ok && data['homework'] is Map<String, dynamic>
            ? HomeworkModel.fromJson(data['homework'] as Map<String, dynamic>)
            : null,
        statusCode: res.statusCode,
        isOfflinePending: isOfflinePending,
        errorCode: data['error_code']?.toString(),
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

  static Future<ApiResult<List<Map<String, dynamic>>>> getRawNotices() async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/notices'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: 'OK',
          data: _extractList(data['notices']),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'নোটিশ তালিকা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> createClassNotice({
    required String title,
    required String content,
    String category = 'class',
    int? academicClassId,
    int? sectionId,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/notices'),
        headers: _headers(),
        body: jsonEncode({
          'title': title.trim(),
          'content': content.trim(),
          'category': category,
          if (academicClassId != null) 'academic_class_id': academicClassId,
          if (sectionId != null) 'section_id': sectionId,
        }),
      );
      final data = _decodeJson(res.body);
      final isOfflinePending = data['offline_queued'] == true;
      final ok = (res.statusCode == 200 || res.statusCode == 201) && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(
          data,
          isOfflinePending
              ? 'অফলাইন Pending Sync: নেট ফিরলে নোটিশ প্রকাশিত হবে।'
              : (ok ? 'নোটিশ প্রকাশিত হয়েছে!' : 'নোটিশ প্রকাশ করা যায়নি।'),
        ),
        data: data['notice'] is Map<String, dynamic> ? data['notice'] as Map<String, dynamic> : data,
        statusCode: res.statusCode,
        isOfflinePending: isOfflinePending,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> updateClassNotice({
    required int noticeId,
    required String title,
    required String content,
    String category = 'class',
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'PUT',
        uri: Uri.parse('$baseUrl/notices/$noticeId'),
        headers: _headers(),
        body: jsonEncode({
          'title': title.trim(),
          'content': content.trim(),
          'category': category,
        }),
      );
      final data = _decodeJson(res.body);
      final isOfflinePending = data['offline_queued'] == true;
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(
          data,
          isOfflinePending
              ? 'অফলাইন Pending Sync: নোটিশ পরিবর্তন কিউতে সংরক্ষিত হয়েছে।'
              : (ok ? 'নোটিশ হালনাগাদ হয়েছে!' : 'নোটিশ হালনাগাদ ব্যর্থ হয়েছে।'),
        ),
        data: data['notice'] is Map<String, dynamic> ? data['notice'] as Map<String, dynamic> : data,
        statusCode: res.statusCode,
        isOfflinePending: isOfflinePending,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<bool>> deleteClassNotice(int noticeId) async {
    try {
      final res = await sendHttpRequest(
        method: 'DELETE',
        uri: Uri.parse('$baseUrl/notices/$noticeId'),
        headers: _headers(),
      );
      final data = _decodeJson(res.body);
      final ok = res.statusCode == 200 && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(data, ok ? 'নোটিশ মুছে ফেলা হয়েছে।' : 'নোটিশ মুছে ফেলা যায়নি।'),
        data: ok,
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<List<Map<String, dynamic>>>> getGuardianMessages({int? studentId}) async {
    try {
      final uri = Uri.parse('$baseUrl/guardian-messages').replace(
        queryParameters: studentId != null ? {'student_id': studentId.toString()} : null,
      );
      final res = await sendHttpRequest(method: 'GET', uri: uri, headers: _headers());
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: 'OK',
          data: _extractList(data['messages']),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'অভিভাবক বার্তার তালিকা লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  static Future<ApiResult<Map<String, dynamic>>> sendGuardianMessage({
    required int studentId,
    required String category,
    required String message,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/guardian-messages'),
        headers: _headers(),
        body: jsonEncode({
          'student_id': studentId,
          'category': category,
          'title': category,
          'message': message.trim(),
        }),
      );
      final data = _decodeJson(res.body);
      final isOfflinePending = data['offline_queued'] == true;
      final ok = (res.statusCode == 200 || res.statusCode == 201) && data['success'] == true;
      return ApiResult(
        success: ok,
        message: _extractMessage(
          data,
          isOfflinePending
              ? 'অফলাইন Pending Sync: নেট ফিরলে অভিভাবকের কাছে বার্তা পৌঁছে যাবে।'
              : (ok ? 'অভিভাবকের কাছে বার্তা পাঠানো হয়েছে!' : 'বার্তা পাঠানো যায়নি।'),
        ),
        data: data['message_record'] is Map<String, dynamic>
            ? data['message_record'] as Map<String, dynamic>
            : data,
        statusCode: res.statusCode,
        isOfflinePending: isOfflinePending,
        errorCode: data['error_code']?.toString(),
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
        timeout: const Duration(seconds: 60),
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

  /// Fetch real teaching materials from server, filterable by class, subject, and type.
  static Future<ApiResult<List<Map<String, dynamic>>>> getTeachingMaterials({
    int? classId,
    String? subject,
    String? type,
  }) async {
    try {
      final params = <String, String>{};
      if (classId != null) params['academic_class_id'] = '$classId';
      if (subject != null && subject.trim().isNotEmpty) params['subject'] = subject.trim();
      if (type != null && type != 'all') params['type'] = type;

      final uri = Uri.parse('$baseUrl/materials')
          .replace(queryParameters: params.isEmpty ? null : params);
      final res = await sendHttpRequest(
        method: 'GET',
        uri: uri,
        headers: _headers(),
        timeout: const Duration(seconds: 20),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final rawList = (data['materials'] as List? ?? []);
        final items = rawList
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        return ApiResult(
          success: true,
          message: 'OK',
          data: items,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'শিক্ষা উপকরণ লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Upload and create a teaching material (PDF, Image, or Note) on the server, or queue Pending Sync when offline.
  static Future<ApiResult<Map<String, dynamic>>> createTeachingMaterial({
    required String title,
    required String subject,
    required String type,
    int? classId,
    int? sectionId,
    String? description,
    String? fileName,
    String? mimeType,
    String? fileBase64,
  }) async {
    try {
      final clientMutationId = 'mat_${DateTime.now().microsecondsSinceEpoch}';
      final payload = <String, dynamic>{
        'title': title.trim(),
        'subject': subject.trim(),
        'type': type,
        if (classId != null) 'academic_class_id': classId,
        if (sectionId != null) 'section_id': sectionId,
        if (description != null && description.trim().isNotEmpty) 'description': description.trim(),
        if (fileName != null && fileName.trim().isNotEmpty) 'file_name': fileName.trim(),
        if (mimeType != null && mimeType.trim().isNotEmpty) 'mime_type': mimeType.trim(),
        if (fileBase64 != null && fileBase64.isNotEmpty) 'file_base64': fileBase64,
        'client_mutation_id': clientMutationId,
      };
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/materials'),
        headers: _headers(),
        timeout: const Duration(seconds: 45),
        body: jsonEncode(payload),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 202 || data['offline_queued'] == true) {
        return ApiResult(
          success: true,
          message: 'ইন্টারনেট নেই — শিক্ষা উপকরণ Pending Sync হিসেবে সংরক্ষিত হয়েছে। নেট ফিরলে আপলোড হবে।',
          data: payload,
          statusCode: res.statusCode,
          isOfflinePending: true,
        );
      }
      if ((res.statusCode == 200 || res.statusCode == 201) && data['success'] == true) {
        final material = data['material'] is Map
            ? Map<String, dynamic>.from(data['material'] as Map)
            : data;
        return ApiResult(
          success: true,
          message: _extractMessage(data, 'শিক্ষা উপকরণ সফলভাবে সার্ভারে সংরক্ষণ করা হয়েছে!'),
          data: material,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'শিক্ষা উপকরণ আপলোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Update title, description, subject, or class of an existing teaching material.
  static Future<ApiResult<Map<String, dynamic>>> updateTeachingMaterial({
    required int materialId,
    required String title,
    required String subject,
    String? description,
    int? classId,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'PUT',
        uri: Uri.parse('$baseUrl/materials/$materialId'),
        headers: _headers(),
        timeout: const Duration(seconds: 20),
        body: jsonEncode({
          'id': materialId,
          'title': title.trim(),
          'subject': subject.trim(),
          'description': (description ?? '').trim(),
          if (classId != null) 'academic_class_id': classId,
        }),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 202 || data['offline_queued'] == true) {
        return ApiResult(
          success: true,
          message: 'অফলাইন সম্পাদনা Pending Sync হিসেবে সংরক্ষিত হয়েছে।',
          data: data,
          statusCode: res.statusCode,
          isOfflinePending: true,
        );
      }
      if (res.statusCode == 200 && data['success'] == true) {
        final material = data['material'] is Map
            ? Map<String, dynamic>.from(data['material'] as Map)
            : data;
        return ApiResult(
          success: true,
          message: _extractMessage(data, 'শিক্ষা উপকরণ হালনাগাদ করা হয়েছে।'),
          data: material,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'শিক্ষা উপকরণ হালনাগাদ করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Delete a teaching material from server and storage.
  static Future<ApiResult<void>> deleteTeachingMaterial(int materialId) async {
    try {
      final res = await sendHttpRequest(
        method: 'DELETE',
        uri: Uri.parse('$baseUrl/materials/$materialId'),
        headers: _headers(),
        timeout: const Duration(seconds: 20),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 202 || data['offline_queued'] == true) {
        return ApiResult(
          success: true,
          message: 'অফলাইন মুছে ফেলার অনুরোধ Pending Sync হিসেবে সংরক্ষিত হয়েছে।',
          statusCode: res.statusCode,
          isOfflinePending: true,
        );
      }
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: _extractMessage(data, 'শিক্ষা উপকরণ মুছে ফেলা হয়েছে।'),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'শিক্ষা উপকরণ মুছে ফেলা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Fetch real syllabus chapters and server-calculated completion summary.
  static Future<ApiResult<Map<String, dynamic>>> getSyllabusChapters({
    int? classId,
    String? subject,
    String? status,
  }) async {
    try {
      final params = <String, String>{};
      if (classId != null) params['academic_class_id'] = '$classId';
      if (subject != null && subject.trim().isNotEmpty) params['subject'] = subject.trim();
      if (status != null && status.trim().isNotEmpty) params['status'] = status.trim();

      final uri = Uri.parse('$baseUrl/syllabus-chapters')
          .replace(queryParameters: params.isEmpty ? null : params);
      final res = await sendHttpRequest(
        method: 'GET',
        uri: uri,
        headers: _headers(),
        timeout: const Duration(seconds: 20),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: 'OK',
          data: data,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'সিলেবাস তথ্য লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Create a new syllabus chapter in the database (or queue Pending Sync when offline).
  static Future<ApiResult<Map<String, dynamic>>> createSyllabusChapter({
    required String subject,
    required String chapter,
    int? classId,
    String status = 'pending',
    String? description,
  }) async {
    try {
      final clientMutationId = 'syl_${DateTime.now().microsecondsSinceEpoch}';
      final payload = <String, dynamic>{
        'subject': subject.trim(),
        'chapter': chapter.trim(),
        'status': status,
        if (classId != null) 'academic_class_id': classId,
        if (description != null && description.trim().isNotEmpty) 'description': description.trim(),
        'client_mutation_id': clientMutationId,
      };
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/syllabus-chapters'),
        headers: _headers(),
        timeout: const Duration(seconds: 20),
        body: jsonEncode(payload),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 202 || data['offline_queued'] == true) {
        return ApiResult(
          success: true,
          message: 'ইন্টারনেট নেই — নতুন অধ্যায় Pending Sync হিসেবে সংরক্ষিত হয়েছে।',
          data: payload,
          statusCode: res.statusCode,
          isOfflinePending: true,
        );
      }
      if ((res.statusCode == 200 || res.statusCode == 201) && data['success'] == true) {
        final item = data['chapter'] is Map
            ? Map<String, dynamic>.from(data['chapter'] as Map)
            : data;
        return ApiResult(
          success: true,
          message: _extractMessage(data, 'নতুন অধ্যায় ডেটাবেজে সংরক্ষণ করা হয়েছে।'),
          data: item,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'অধ্যায় সংরক্ষণ করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Update chapter progress status or edit chapter details on the server (or queue offline).
  static Future<ApiResult<Map<String, dynamic>>> updateSyllabusChapter({
    required int chapterId,
    String? subject,
    String? chapter,
    String? status,
    int? classId,
    String? description,
  }) async {
    try {
      final payload = <String, dynamic>{
        'id': chapterId,
        if (subject != null && subject.trim().isNotEmpty) 'subject': subject.trim(),
        if (chapter != null && chapter.trim().isNotEmpty) 'chapter': chapter.trim(),
        if (status != null && status.trim().isNotEmpty) 'status': status.trim(),
        if (classId != null) 'academic_class_id': classId,
        if (description != null) 'description': description.trim(),
      };
      final res = await sendHttpRequest(
        method: 'PUT',
        uri: Uri.parse('$baseUrl/syllabus-chapters/$chapterId'),
        headers: _headers(),
        timeout: const Duration(seconds: 20),
        body: jsonEncode(payload),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 202 || data['offline_queued'] == true) {
        return ApiResult(
          success: true,
          message: 'অফলাইন সিলেবাস আপডেট Pending Sync হিসেবে সংরক্ষিত হয়েছে।',
          data: payload,
          statusCode: res.statusCode,
          isOfflinePending: true,
        );
      }
      if (res.statusCode == 200 && data['success'] == true) {
        final item = data['chapter'] is Map
            ? Map<String, dynamic>.from(data['chapter'] as Map)
            : data;
        return ApiResult(
          success: true,
          message: _extractMessage(data, 'সিলেবাস অধ্যায় হালনাগাদ করা হয়েছে।'),
          data: item,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'সিলেবাস হালনাগাদ করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Delete a syllabus chapter from the database (or queue offline).
  static Future<ApiResult<void>> deleteSyllabusChapter(int chapterId) async {
    try {
      final res = await sendHttpRequest(
        method: 'DELETE',
        uri: Uri.parse('$baseUrl/syllabus-chapters/$chapterId'),
        headers: _headers(),
        timeout: const Duration(seconds: 20),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 202 || data['offline_queued'] == true) {
        return ApiResult(
          success: true,
          message: 'অফলাইন মুছে ফেলার অনুরোধ Pending Sync হিসেবে সংরক্ষিত হয়েছে।',
          statusCode: res.statusCode,
          isOfflinePending: true,
        );
      }
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: _extractMessage(data, 'সিলেবাস অধ্যায় মুছে ফেলা হয়েছে।'),
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'অধ্যায় মুছে ফেলা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Fetch real Student Performance, Weak Student Identification, and Class-wise Performance Report.
  static Future<ApiResult<Map<String, dynamic>>> getStudentPerformance({
    int? classId,
    int? sectionId,
  }) async {
    try {
      final params = <String, String>{};
      if (classId != null) params['class_id'] = '$classId';
      if (sectionId != null) params['section_id'] = '$sectionId';

      final uri = Uri.parse('$baseUrl/student-performance')
          .replace(queryParameters: params.isEmpty ? null : params);
      final res = await sendHttpRequest(
        method: 'GET',
        uri: uri,
        headers: _headers(),
        timeout: const Duration(seconds: 25),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: 'OK',
          data: data,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'শিক্ষার্থীর অগ্রগতি রিপোর্ট লোড করা যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Send push notifications to guardians of absent students for a date/class/section.
  static Future<ApiResult<Map<String, dynamic>>> notifyAbsentGuardians({
    required String date,
    int? classId,
    int? sectionId,
    List<int>? studentIds,
    String? message,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'POST',
        uri: Uri.parse('$baseUrl/attendance/notify-absent'),
        headers: _headers(),
        timeout: const Duration(seconds: 25),
        body: jsonEncode({
          'date': date,
          if (classId != null) 'class_id': classId,
          if (sectionId != null) 'section_id': sectionId,
          if (studentIds != null && studentIds.isNotEmpty) 'student_ids': studentIds,
          if (message != null && message.trim().isNotEmpty) 'message': message.trim(),
        }),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: _extractMessage(data, 'অনুপস্থিত শিক্ষার্থীদের অভিভাবকদের নোটিফিকেশন পাঠানো হয়েছে।'),
          data: data,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, 'অভিভাবকদের নোটিফিকেশন পাঠানো যায়নি।'),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Update Teacher Profile details and/or upload a new profile picture (Items 213 & 214).
  static Future<ApiResult<TeacherProfile>> updateProfile({
    String? name,
    String? phone,
    String? designation,
    String? department,
    String? photoBase64,
    String? photoName,
  }) async {
    try {
      final res = await sendHttpRequest(
        method: 'PUT',
        uri: Uri.parse('$baseUrl/profile'),
        headers: _headers(),
        timeout: const Duration(seconds: 30),
        body: jsonEncode({
          if (name != null && name.trim().isNotEmpty) 'name': name.trim(),
          if (phone != null) 'phone': phone.trim(),
          if (designation != null) 'designation': designation.trim(),
          if (department != null) 'department': department.trim(),
          if (photoBase64 != null && photoBase64.isNotEmpty) 'photo_base64': photoBase64,
          if (photoName != null && photoName.trim().isNotEmpty) 'photo_name': photoName.trim(),
        }),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true && data['teacher'] is Map<String, dynamic>) {
        final updated = TeacherProfile.fromJson(data['teacher'] as Map<String, dynamic>);
        currentTeacher = updated;
        writeLocalValue(_teacherKey, jsonEncode(updated.toJson()));
        return ApiResult(
          success: true,
          message: _extractMessage(data, TeacherLanguage.t('Profile updated successfully.', 'প্রোফাইল সফলভাবে হালনাগাদ করা হয়েছে।')),
          data: updated,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(data, TeacherLanguage.t('Failed to update profile.', 'প্রোফাইল হালনাগাদ করা যায়নি।')),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }

  /// Fetch institution Auto Bell Schedule (periods, tiffin break, closing bell) & teacher Class Routine.
  /// Automatically cached in encrypted offline storage for offline schedule playback (Item 229).
  static Future<ApiResult<Map<String, dynamic>>> getBellSchedule() async {
    try {
      final res = await sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$baseUrl/bell-schedule'),
        headers: _headers(),
        timeout: const Duration(seconds: 20),
      );
      final data = _decodeJson(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return ApiResult(
          success: true,
          message: 'OK',
          data: data,
          statusCode: res.statusCode,
        );
      }
      return ApiResult(
        success: false,
        message: _extractMessage(
          data,
          TeacherLanguage.t('Could not load Auto Bell schedule.', 'অটো বেল সিডিউল লোড করা যায়নি।'),
        ),
        statusCode: res.statusCode,
      );
    } catch (e) {
      return ApiResult(success: false, message: _friendlyError(e));
    }
  }
}
