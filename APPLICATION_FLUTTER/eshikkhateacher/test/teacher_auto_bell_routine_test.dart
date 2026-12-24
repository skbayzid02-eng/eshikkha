import 'dart:convert';
import 'dart:io';

import 'package:eshikkhateacher/screens/auto_bell_routine_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-bell-token';
    OfflineSyncManager.switchActiveTeacher(101, institutionId: 1);
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  test('Items 221-226, 229: AutoBellScheduleResolver resolves next bell offline using local clock', () {
    final bells = <Map<String, dynamic>>[
      {'title': '১ম পিরিয়ড', 'bell_type': 'period', 'period_number': 1, 'start_time': '09:00', 'end_time': '09:45', 'is_active': true},
      {'title': '২য় পিরিয়ড', 'bell_type': 'period', 'period_number': 2, 'start_time': '09:45', 'end_time': '10:30', 'is_active': true},
      {'title': 'টিফিন বিরতি', 'bell_type': 'tiffin', 'start_time': '11:15', 'end_time': '11:45', 'is_active': true},
      {'title': 'ছুটির ঘণ্টা', 'bell_type': 'closing', 'start_time': '14:00', 'is_active': true},
    ];

    final at0930 = DateTime(2026, 12, 24, 9, 30);
    final next1 = AutoBellScheduleResolver.findNextBell(bells, at0930);
    expect(next1, isNotNull);
    expect(next1!.bell['title'], '২য় পিরিয়ড');
    expect(next1.remaining.inMinutes, 15);

    final at1100 = DateTime(2026, 12, 24, 11, 0);
    final next2 = AutoBellScheduleResolver.findNextBell(bells, at1100);
    expect(next2!.bell['title'], 'টিফিন বিরতি');
  });

  testWidgets('Items 227 & 229: AutoBellRoutineScreen works offline from encrypted cache when internet is off', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/bell-schedule') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'bell_schedules': [
              {'id': 1, 'title': '১ম পিরিয়ড', 'bell_type': 'period', 'period_number': 1, 'start_time': '09:00', 'end_time': '09:45', 'is_active': true},
              {'id': 2, 'title': 'টিফিন বিরতি', 'bell_type': 'tiffin', 'start_time': '11:15', 'end_time': '11:45', 'is_active': true},
              {'id': 3, 'title': 'ছুটির ঘণ্টা', 'bell_type': 'closing', 'start_time': '14:00', 'is_active': true},
            ],
            'routines': [],
          }));
        } else {
          req.response.statusCode = 404;
        }
        await req.response.close();
      });
      return s;
    }))!;

    TeacherApiService.setServerOrigin('http://127.0.0.1:${server.port}', enforceProductionHttps: false);

    // 1. Prime cache while online, then shut down server completely (simulate offline!)
    await tester.runAsync(() async {
      final res = await TeacherApiService.getBellSchedule();
      expect(res.success, isTrue);
      await server.close(force: true);
    });

    // 2. Open AutoBellRoutineScreen while completely offline -> must render cached schedule + Offline banner!
    await tester.runAsync(() async {
      await tester.pumpWidget(const MaterialApp(home: AutoBellRoutineScreen()));
      await Future<void>.delayed(const Duration(milliseconds: 2200));
    });
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 200));

    expect(find.textContaining('অফলাইন সিডিউল সক্রিয়'), findsOneWidget);
    expect(find.text('১ম পিরিয়ড'), findsOneWidget);
    expect(find.text('টিফিন বিরতি'), findsOneWidget);
    expect(find.text('ছুটির ঘণ্টা'), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
