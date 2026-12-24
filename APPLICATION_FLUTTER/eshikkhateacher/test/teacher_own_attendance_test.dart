import 'dart:convert';
import 'dart:io';

import 'package:eshikkhateacher/screens/my_attendance_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-own-att-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 124-132: MyAttendanceScreen shows Check-in, Check-out, Holidays/Working days, Yearly Report, and Offline Pending Sync', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/my-attendance' && req.method == 'GET') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'year': 2026,
            'month': 12,
            'today': {
              'date': '2026-12-24',
              'checked_in': true,
              'checked_out': false,
              'status': 'late',
              'check_in_time': '09:25:00 AM',
              'check_out_time': null,
              'is_holiday': false,
              'holiday_title': null,
            },
            'month_stats': {
              'month': 12,
              'month_name_bn': 'ডিসেম্বর',
              'working_days': 22,
              'holiday_days': 9,
              'present_days': 18,
              'late_days': 3,
              'absent_days': 1,
              'leave_days': 1,
              'total_days': 20,
              'percentage': 90.0,
            },
            'year_stats': {
              'year': 2026,
              'working_days': 240,
              'holiday_days': 125,
              'present_days': 210,
              'late_days': 12,
              'absent_days': 5,
              'leave_days': 10,
              'total_days': 225,
              'percentage': 93.3,
            },
            'months': [],
            'records': [],
          }));
        } else {
          req.response.statusCode = 404;
        }
        await req.response.close();
      });
      return s;
    }))!;
    addTearDown(() => server.close(force: true));

    TeacherApiService.setServerOrigin('http://127.0.0.1:${server.port}', enforceProductionHttps: false);

    await tester.runAsync(() async {
      await tester.pumpWidget(const MaterialApp(home: MyAttendanceScreen()));
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    expect(find.text('Check-in: 09:25:00 AM'), findsOneWidget);
    expect(find.text('Check-out'), findsOneWidget);
    expect(find.textContaining('কর্মদিবস: 22 দিন • ছুটির দিন: 9 দিন'), findsOneWidget);

    await tester.drag(find.byType(ListView).first, const Offset(0, -400));
    await tester.pumpAndSettle();
    expect(find.textContaining('বার্ষিক হাজিরা রিপোর্ট'), findsOneWidget);
    expect(find.text('93.3%'), findsOneWidget);

    // Item 132: Offline check-in queues teacher_attendance with isOfflinePending=true
    await tester.runAsync(() async {
      TeacherApiService.setServerOrigin('http://127.0.0.1:1', enforceProductionHttps: false);
      final res = await TeacherApiService.myAttendanceCheckIn(method: 'gps', latitude: 23.7465, longitude: 90.3760);
      expect(res.isOfflinePending, isTrue);
      final outbox = OfflineSyncManager.getOutbox();
      expect(outbox.any((m) => m['entity_type'] == 'teacher_attendance'), isTrue);
    });

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
