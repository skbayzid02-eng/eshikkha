import 'dart:convert';
import 'dart:io';

import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/student_performance_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-perf-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 118-123: Zero demo students on API error; real metrics and Class Report render cleanly', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    bool failMode = true;
    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/student-performance') {
          if (failMode) {
            req.response.statusCode = 500;
            req.response.write(jsonEncode({'success': false, 'message': 'সার্ভার ত্রুটি'}));
          } else {
            req.response.statusCode = 200;
            req.response.write(jsonEncode({
              'success': true,
              'students': [
                {
                  'student_id': 77,
                  'name': 'রহিম উদ্দিন',
                  'roll_number': 3,
                  'class_name': 'Class 9',
                  'section_name': 'A',
                  'guardian_name': 'করিম উদ্দিন',
                  'guardian_phone': '01711223344',
                  'attendance_percentage': 60,
                  'exam_average': 42,
                  'homework_completion_rate': null,
                  'overall_score': 51,
                  'is_weak': true,
                  'weak_reasons': ['কম উপস্থিতি (60%)', 'পরীক্ষায় কম নম্বর (42%)'],
                },
              ],
              'weak_students': [],
              'class_report': {
                'total_students': 1,
                'weak_students_count': 1,
                'average_attendance': 60,
                'average_exam_score': 42,
                'average_homework_rate': null,
                'by_class': [],
              },
            }));
          }
        } else {
          req.response.statusCode = 404;
        }
        await req.response.close();
      });
      return s;
    }))!;
    addTearDown(() => server.close(force: true));

    TeacherApiService.setServerOrigin('http://127.0.0.1:${server.port}', enforceProductionHttps: false);

    // 1. API failure -> zero hardcoded demo students (তানভীর আহমেদ, সাদিয়া আফরিন, etc.)
    await tester.runAsync(() async {
      await tester.pumpWidget(
        const MaterialApp(
          home: StudentPerformanceScreen(
            classes: [AcademicClassModel(id: 1, name: 'Class 9', numericLevel: 9, sections: [])],
          ),
        ),
      );
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    expect(find.textContaining('তানভীর আহমেদ'), findsNothing);
    expect(find.textContaining('সাদিয়া আফরিন'), findsNothing);
    expect(find.textContaining('সার্ভার থেকে শিক্ষার্থীর তথ্য লোড করা যায়নি'), findsOneWidget);

    // 2. Real backend response -> exact server percentages, Class Report card, real Guardian info
    failMode = false;
    await tester.runAsync(() async {
      await tester.tap(find.text('আবার চেষ্টা'));
      await tester.pump();
      await Future<void>.delayed(const Duration(milliseconds: 300));
    });
    await tester.pumpAndSettle();

    expect(find.text('শ্রেণিভিত্তিক পারফরম্যান্স রিপোর্ট'), findsOneWidget);
    expect(find.text('রহিম উদ্দিন'), findsOneWidget);
    expect(find.text('60%'), findsWidgets);
    expect(find.text('42%'), findsWidgets);
    expect(find.text('তথ্য নেই'), findsWidgets);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
