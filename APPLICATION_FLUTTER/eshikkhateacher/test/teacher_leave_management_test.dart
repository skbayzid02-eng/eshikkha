import 'dart:convert';
import 'dart:io';

import 'package:eshikkhateacher/screens/teacher_leave_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-leave-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 141-150: TeacherLeaveScreen renders leave balance, approval status, and admin remarks', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/my-leaves' && req.method == 'GET') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'year': 2026,
            'policy': {'allow_backdated_leave': false, 'max_backdated_days': 0},
            'summary': {
              'total_quota': 44,
              'used_days': 3,
              'pending_days': 0,
              'remaining_days': 41,
            },
            'by_type': {
              'casual': {'label_bn': 'নৈমিত্তিক ছুটি', 'quota': 15, 'used': 3, 'pending': 0},
            },
            'leaves': [
              {
                'id': 11,
                'leave_type': 'casual',
                'leave_type_bn': 'নৈমিত্তিক ছুটি',
                'title': 'পারিবারিক কাজ',
                'start_date': '2026-12-26',
                'end_date': '2026-12-28',
                'days_count': 3,
                'reason': 'জরুরি পারিবারিক প্রয়োজনে ছুটি।',
                'status': 'approved',
                'approved_by': 'প্রধান শিক্ষক',
                'admin_remarks': 'অনুমোদন করা হলো',
              },
            ],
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
      await tester.pumpWidget(const MaterialApp(home: TeacherLeaveScreen()));
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    expect(find.text('44 দিন'), findsOneWidget);
    expect(find.text('41 দিন'), findsOneWidget);
    expect(find.text('পারিবারিক কাজ'), findsOneWidget);
    expect(find.text('অ্যাডমিনের মন্তব্য: অনুমোদন করা হলো'), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
