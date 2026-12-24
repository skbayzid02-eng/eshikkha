import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/teacher_students_tab.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-token-students';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 16-22 & 24: Real API student list, class/section/search queries, guardian & academic details, and zero demo fallback on failure', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    bool failApi = false;
    Uri? lastRequestUri;

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        lastRequestUri = req.uri;
        req.response.headers.contentType = ContentType.json;
        if (failApi) {
          req.response.statusCode = 500;
          req.response.write(jsonEncode({'success': false, 'message': 'সার্ভার ত্রুটি হয়েছে'}));
        } else if (req.uri.path == '/api/teacher/students') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'students': [
              {
                'id': 10,
                'name': 'আরিফুল ইসলাম',
                'roll_number': 7,
                'admission_number': 'ADM-2026-007',
                'academic_class_id': 1,
                'class_name': 'Class 9',
                'section_id': 11,
                'section_name': 'Section A',
                'phone': '01811223344',
                'blood_group': 'O+',
                'guardian_name': 'মোঃ শহিদুল ইসলাম',
                'guardian_phone': '01711998877',
                'attendance_status': null,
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
      AcademicClassModel(
        id: 1,
        name: 'Class 9',
        numericLevel: 9,
        sections: const [SectionModel(id: 11, name: 'Section A')],
      ),
    ];

    await tester.runAsync(() async {
      await tester.pumpWidget(
        MaterialApp(home: TeacherStudentsTab(classes: classes)),
      );
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    // 1. Real student loaded from API (Item 16)
    expect(find.text('আরিফুল ইসলাম'), findsOneWidget);
    expect(find.text('নেওয়া হয়নি'), findsOneWidget);

    // 2. Tap student -> opens Detail modal with Guardian Info, Phone & Academic Info (Item 22)
    await tester.tap(find.text('আরিফুল ইসলাম'));
    await tester.pumpAndSettle();
    expect(find.text('একাডেমিক তথ্য'), findsOneWidget);
    expect(find.text('অভিভাবক ও যোগাযোগের তথ্য'), findsOneWidget);
    expect(find.text('মোঃ শহিদুল ইসলাম'), findsOneWidget);
    expect(find.text('01711998877'), findsOneWidget);
    expect(find.text('ADM-2026-007'), findsOneWidget);
    expect(find.text('O+'), findsOneWidget);

    // Close modal
    Navigator.of(tester.element(find.text('একাডেমিক তথ্য'))).pop();
    await tester.pumpAndSettle();

    // 3. Search by Admission Number / Roll / Name sends query to API (Items 19, 20, 21)
    await tester.enterText(find.byType(TextField), 'ADM-2026-007');
    await tester.runAsync(() async {
      await tester.tap(find.text('খুঁজুন'));
      await Future<void>.delayed(const Duration(milliseconds: 200));
    });
    await tester.pumpAndSettle();
    expect(lastRequestUri?.queryParameters['search'], 'ADM-2026-007');

    // 4. API failure clears list & shows Retry (zero demo students — Item 24)
    failApi = true;
    await tester.runAsync(() async {
      await tester.tap(find.byIcon(Icons.refresh));
      await Future<void>.delayed(const Duration(milliseconds: 200));
    });
    await tester.pumpAndSettle();
    expect(find.text('আরিফুল ইসলাম'), findsNothing);
    expect(find.text('পুনরায় চেষ্টা করুন'), findsOneWidget);

    // Flush HttpClient idle timers cleanly
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
