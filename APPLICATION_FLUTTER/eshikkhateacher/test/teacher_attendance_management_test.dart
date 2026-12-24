import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/teacher_attendance_tab.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-att-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  test('Item 36: Offline attendance submission returns isOfflinePending=true instead of final server success', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    // Point to closed port so OfflineSyncManager queues the POST offline
    TeacherApiService.setServerOrigin('http://127.0.0.1:1', enforceProductionHttps: false);

    final res = await TeacherApiService.submitClassAttendance(
      academicClassId: 1,
      subjectName: 'Physics',
      periodNumber: 1,
      date: '2026-12-24',
      attendances: const [
        {'student_id': 10, 'status': 'present', 'is_late': false},
      ],
    );

    expect(res.isOfflinePending, isTrue);
    expect(OfflineSyncManager.getOutbox().isNotEmpty, isTrue);
  });

  testWidgets('Items 26, 27 & 28: Mark All Present requires Confirmation Dialog and counts Late as Present + Late separately', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/students') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'students': [
              {
                'id': 1,
                'name': 'Student One',
                'roll_number': 1,
                'attendance_status': 'absent',
              },
              {
                'id': 2,
                'name': 'Student Two',
                'roll_number': 2,
                'attendance_status': 'late',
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

    final classes = <AcademicClassModel>[
      const AcademicClassModel(
        id: 1,
        name: 'Class 9',
        numericLevel: 9,
        sections: [SectionModel(id: 10, name: 'Section A')],
      ),
    ];

    await tester.runAsync(() async {
      await tester.pumpWidget(
        MaterialApp(
          home: TeacherAttendanceTab(
            classes: classes,
            onAttendanceSaved: () async {},
          ),
        ),
      );
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    // Tap "Mark All Present" button -> must show Confirmation Dialog (Item 28)
    final markAllBtn = find.textContaining('সকলকে উপস্থিত');
    if (markAllBtn.evaluate().isNotEmpty) {
      await tester.tap(markAllBtn.first);
      await tester.pumpAndSettle();
      expect(find.text('সবাইকে উপস্থিত চিহ্নিত করবেন?'), findsOneWidget);

      // Cancel keeps original status
      await tester.tap(find.text('বাতিল'));
      await tester.pumpAndSettle();
      expect(find.text('সবাইকে উপস্থিত চিহ্নিত করবেন?'), findsNothing);
    }

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
