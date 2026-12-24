import 'dart:convert';
import 'dart:io';

import 'package:eshikkhateacher/screens/student_fee_collection_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-fee-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 151-155: StudentFeeCollectionScreen loads real ledger totals and student due list', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/student-fees' && req.method == 'GET') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'totals': {
              'total_billed': 2000,
              'total_paid': 600,
              'total_due': 1400,
              'total_advance': 0,
            },
            'classes': [
              {'id': 1, 'name': 'Class 9'},
            ],
            'categories': ['মাসিক বেতন', 'পরীক্ষার ফি', 'অন্যান্য ফি'],
            'students': [
              {
                'id': 10,
                'name': 'ফি শিক্ষার্থী',
                'roll_number': '1',
                'class_name': 'Class 9',
                'section_name': 'A',
                'total_billed': 2000,
                'total_paid': 600,
                'total_due': 1400,
                'advance_balance': 0,
                'balance_status': 'due',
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
      await tester.pumpWidget(const MaterialApp(home: StudentFeeCollectionScreen()));
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    expect(find.text('ফি শিক্ষার্থী'), findsOneWidget);
    expect(find.textContaining('1400'), findsWidgets);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
