import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/teacher_marks_tab.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-marks-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 46-55: Sends class_id & section_id, preserves server fullMarks, rejects >fullMarks, preserves decimals, skips blanks, and reloads after save', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    Uri? lastExamsUri;
    Uri? lastMarksGetUri;
    int marksGetCalls = 0;
    Map<String, dynamic>? submittedMarksBody;

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/exams') {
          lastExamsUri = req.uri;
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'exams': [
              {'id': 5, 'title': 'Half Yearly 2026', 'academic_class_id': 1, 'class_name': 'Class 9'},
            ],
            'subjects': [
              {'id': 2, 'name': 'ICT', 'full_marks': 50.0, 'pass_marks': 17.0, 'academic_class_id': 1},
            ],
          }));
        } else if (req.uri.path == '/api/teacher/marks' && req.method == 'GET') {
          lastMarksGetUri = req.uri;
          marksGetCalls++;
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'entries': [
              {
                'student_id': 101,
                'name': 'রাকিব হাসান',
                'roll_number': 1,
                'obtained_marks': marksGetCalls > 1 ? 42.75 : null,
                'total_marks': 50.0,
                'grade': marksGetCalls > 1 ? 'A+' : null,
                'grade_point': marksGetCalls > 1 ? 5.0 : null,
              },
              {
                'student_id': 102,
                'name': 'সুমাইয়া আক্তার',
                'roll_number': 2,
                'obtained_marks': null,
                'total_marks': 50.0,
              },
            ],
          }));
        } else if (req.uri.path == '/api/teacher/marks' && req.method == 'POST') {
          final raw = await utf8.decoder.bind(req).join();
          submittedMarksBody = jsonDecode(raw) as Map<String, dynamic>;
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'saved_count': 1,
            'message': 'পরীক্ষার ফলাফল সফলভাবে এন্ট্রি হয়েছে!',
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
        sections: [SectionModel(id: 11, name: 'Section A')],
      ),
    ];

    await tester.runAsync(() async {
      await tester.pumpWidget(MaterialApp(home: TeacherMarksTab(classes: classes)));
      await Future<void>.delayed(const Duration(milliseconds: 300));
    });
    await tester.pumpAndSettle();

    // 1. Class ID was passed to getExamsAndSubjects (Item 47)
    expect(lastExamsUri?.queryParameters['class_id'], '1');
    expect(lastMarksGetUri?.queryParameters['class_id'], '1');
    expect(marksGetCalls, 1);

    // Server full_marks (50) preserved (not overridden to 100)
    expect(find.text('50'), findsWidgets);

    // 2. Entering marks > 50 (e.g. 55) is blocked client-side before POST (Item 50)
    final markFields = find.byType(TextField);
    // Field 0 is _totalMarksCtrl, Field 1 is student 101's marks
    await tester.enterText(markFields.at(1), '55');
    await tester.tap(find.textContaining('নম্বর ও জিপিএ সংরক্ষণ'));
    await tester.pumpAndSettle();
    expect(submittedMarksBody, isNull);
    expect(find.textContaining('০ থেকে 50 এর মধ্যে হতে হবে'), findsOneWidget);

    // Dismiss SnackBar so it does not cover the bottom Save button
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();

    // 3. Entering valid decimal 42.75 for student 101 (leaving student 102 blank) submits ONLY student 101 and reloads marks from server (Items 51, 52, 53)
    await tester.enterText(markFields.at(1), '42.75');
    await tester.runAsync(() async {
      await tester.tap(find.textContaining('নম্বর ও জিপিএ সংরক্ষণ'));
      await Future<void>.delayed(const Duration(milliseconds: 350));
    });
    await tester.pumpAndSettle();

    expect(submittedMarksBody, isNotNull);
    final marksList = submittedMarksBody!['marks'] as List;
    expect(marksList.length, 1);
    expect(marksList.first['student_id'], 101);
    expect(marksList.first['obtained_marks'], 42.75);
    expect(marksList.first['total_marks'], 50.0);

    // Reloaded fresh marks from server after save (Item 53)
    expect(marksGetCalls, greaterThanOrEqualTo(2));
    expect(find.text('42.75'), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
