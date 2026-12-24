import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/screens/attendance_detail_screen.dart';
import 'package:eshikkhastudent/services/api_service.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';

void main() {
  setUp(() {
    AppLanguage.changeLanguage('en');
    ApiService.clearSession();
    ApiService.lastAttendanceFromCache = false;
    ApiService.lastAttendanceCachedAt = null;
    ApiService.lastAttendanceError = null;
  });

  tearDown(() {
    ApiService.clearSession();
  });

  test('31, 32, 33, 35, 36: Gate, Class, Guardian attendance APIs, 403 ownership check, and offline cache warning', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    final originalOrigin = ApiService.serverOrigin;

    server.listen((HttpRequest req) async {
      req.response.headers.contentType = ContentType.json;
      final path = req.uri.path;

      if (req.uri.queryParameters['student_id'] == '999') {
        req.response.statusCode = 403;
        req.response.write(jsonEncode({'success': false, 'message': 'Forbidden student ID'}));
      } else if (path == '/api/student/gate-attendance' || path == '/api/guardian/children/401/gate-attendance') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'student_id': 401,
          'records': [
            {
              'id': 1,
              'date': '2026-12-24',
              'entry_time': '07:48:00',
              'exit_time': '13:30:00',
              'device_id': 'RFID-GATE-01',
              'status': 'present',
            }
          ],
        }));
      } else if (path == '/api/student/class-attendance' || path == '/api/guardian/children/401/class-attendance') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'student_id': 401,
          'records': [
            {
              'id': 1,
              'date': '2026-12-24',
              'period_number': 1,
              'subject_name': 'Physics',
              'status': 'present',
            }
          ],
        }));
      } else if (path == '/api/student/attendance-analytics' || path == '/api/guardian/children/401/attendance-analytics') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'data': {
            'student_id': 401,
            'student_name': 'Hasan Mahmud',
            'today': {
              'is_present': true,
              'status': 'present',
              'status_label': 'Present',
              'remarks': 'RFID Gate 07:48 AM',
              'date': '2026-12-24',
            },
            'overall': {
              'percentage': 66.7,
              'total_days': 3,
              'present_count': 2,
              'absent_count': 1,
              'late_count': 0,
              'leave_count': 0,
            },
            'absent_days': [],
            'late_days': [],
            'monthly_history': [
              {
                'month_name': 'December 2026',
                'total_days': 3,
                'present_count': 2,
                'late_count': 0,
                'absent_count': 1,
                'leave_count': 0,
                'percentage': 66.7,
              }
            ],
            'leaves_history': [],
          },
        }));
      } else {
        req.response.statusCode = 403;
        req.response.write(jsonEncode({'success': false, 'message': 'Forbidden'}));
      }
      await req.response.close();
    });

    addTearDown(() async {
      HttpOverrides.global = prevOverrides;
      ApiService.setServerOrigin(originalOrigin);
      await server.close(force: true);
    });

    ApiService.setServerOrigin('http://${server.address.address}:${server.port}');
    ApiService.currentAuthToken = 'token-401';
    ApiService.currentStudentId = 401;

    // 31 & 32: Student Gate & Class attendance return real server records
    final gate = await ApiService.getStudentGateAttendance(studentId: 401);
    expect(gate['success'], isTrue);
    expect(gate['is_offline_cache'], isFalse);
    expect((gate['records'] as List).first['device_id'], 'RFID-GATE-01');

    final cls = await ApiService.getStudentClassAttendance(studentId: 401);
    expect(cls['success'], isTrue);
    expect((cls['records'] as List).first['subject_name'], 'Physics');

    // 33: Guardian attendance uses guardian endpoint
    final gAnalytics = await ApiService.getAttendanceAnalytics(studentId: 401, isGuardian: true);
    expect(gAnalytics, isNotNull);
    expect(gAnalytics!.overallPercentage, 66.7);
    expect(ApiService.lastAttendanceFromCache, isFalse);

    // 35: Wrong student ID returns 403 -> null (never returns cache or demo)
    final forbidden = await ApiService.getAttendanceAnalytics(studentId: 999);
    expect(forbidden, isNull);
    expect(ApiService.lastAttendanceError, contains('Forbidden'));

    // 36: Close server -> offline cache returns saved attendance with stale cache flag
    await server.close(force: true);
    final cachedAnalytics = await ApiService.getAttendanceAnalytics(studentId: 401, isGuardian: true);
    expect(cachedAnalytics, isNotNull);
    expect(cachedAnalytics!.overallPercentage, 66.7);
    expect(ApiService.lastAttendanceFromCache, isTrue);
    expect(ApiService.lastAttendanceCachedAt, isNotNull);
  });

  testWidgets('34 & 36: AttendanceDetailScreen displays offline cache stale warning banner & Gate/Class summary', (WidgetTester tester) async {
    tester.view.physicalSize = const Size(800, 1400);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(() {
      tester.view.resetPhysicalSize();
      tester.view.resetDevicePixelRatio();
    });

    // Seed real cached attendance for student 402 (simulating offline device reopening Attendance)
    StudentOfflineSyncManager.cacheJson('attendance_analytics_s_402', {
      'cached_at': '2026-12-23T08:15:00',
      'data': {
        'student_id': 402,
        'student_name': 'Hasan Mahmud',
        'today': {
          'is_present': true,
          'status': 'present',
          'status_label': 'Present',
          'remarks': 'RFID Gate 07:48 AM',
          'date': '2026-12-23',
        },
        'overall': {
          'percentage': 75.0,
          'total_days': 4,
          'present_count': 3,
          'absent_count': 1,
          'late_count': 0,
          'leave_count': 0,
        },
        'absent_days': [],
        'late_days': [],
        'monthly_history': [
          {
            'month_name': 'December 2026',
            'total_days': 4,
            'present_count': 3,
            'late_count': 0,
            'absent_count': 1,
            'leave_count': 0,
            'percentage': 75.0,
          }
        ],
        'leaves_history': [],
      },
    });
    StudentOfflineSyncManager.cacheJson('gate_attendance_s_402', {
      'success': true,
      'cached_at': '2026-12-23T08:15:00',
      'records': [
        {
          'id': 1,
          'date': '2026-12-23',
          'entry_time': '07:48:00',
          'exit_time': '13:30:00',
          'status': 'present',
        }
      ],
    });
    StudentOfflineSyncManager.cacheJson('class_attendance_s_402', {
      'success': true,
      'cached_at': '2026-12-23T08:15:00',
      'records': [
        {
          'id': 1,
          'date': '2026-12-23',
          'subject_name': 'Physics',
          'status': 'present',
        }
      ],
    });

    await tester.pumpWidget(
      const MaterialApp(
        home: AttendanceDetailScreen(
          studentId: 402,
          studentName: 'Hasan Mahmud',
        ),
      ),
    );
    await tester.pumpAndSettle();

    // 36: Offline stale cache warning banner is visible
    expect(find.textContaining('Showing cached offline attendance'), findsOneWidget);
    // 31 & 32: Gate & Class attendance summary visible
    expect(find.textContaining('07:48:00'), findsOneWidget);
    expect(find.textContaining('Physics'), findsOneWidget);
    // 34: Real 75.0% overall rate (not fake 92.5%)
    expect(find.text('75.0%'), findsOneWidget);
    expect(find.text('92.5%'), findsNothing);
  });
}
