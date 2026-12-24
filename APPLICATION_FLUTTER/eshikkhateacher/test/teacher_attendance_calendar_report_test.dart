import 'dart:convert';
import 'dart:io';

import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/absent_student_report_screen.dart';
import 'package:eshikkhateacher/screens/attendance_calendar_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-cal-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 133-140: Calendar shows Institution holidays & daily totals; Absent Report notifies guardians', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    bool notifyHit = false;
    final today = DateTime.now();
    final todayKey =
        '${today.year.toString().padLeft(4, '0')}-${today.month.toString().padLeft(2, '0')}-${today.day.toString().padLeft(2, '0')}';

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/attendance/yearly') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'year': today.year,
            'selected_month': today.month,
            'weekly_holidays': [5, 6],
            'holidays': {todayKey: 'প্রতিষ্ঠানের বিশেষ ছুটি'},
            'yearly_summary': {'present_days': 18, 'total_days': 20, 'percentage': 90.0},
            'months': [
              {
                'month': today.month,
                'month_name_bn': 'মাস',
                'month_name_en': 'Month',
                'short_name_bn': 'মা',
                'present_days': 1,
                'on_time_days': 1,
                'late_days': 0,
                'absent_days': 1,
                'excused_days': 0,
                'total_days': 2,
                'percentage': 50.0,
              },
            ],
            'students_summary': [],
          }));
        } else if (req.uri.path == '/api/teacher/students') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'students': [
              {
                'id': 501,
                'name': 'অনুপস্থিত শিক্ষার্থী',
                'roll_number': 4,
                'guardian_name': 'অভিভাবক ক',
                'guardian_phone': '01711000099',
                'attendance_status': 'absent',
              },
              {
                'id': 502,
                'name': 'উপস্থিত শিক্ষার্থী',
                'roll_number': 5,
                'attendance_status': 'present',
              },
              {
                'id': 503,
                'name': 'অচিহ্নিত শিক্ষার্থী',
                'roll_number': 6,
                'attendance_status': 'not_marked',
              },
            ],
          }));
        } else if (req.uri.path == '/api/teacher/attendance/notify-absent' && req.method == 'POST') {
          notifyHit = true;
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'notified_students_count': 1,
            'notified_guardians_count': 1,
            'message': '১ জন অনুপস্থিত শিক্ষার্থীর অভিভাবককে নোটিফিকেশন পাঠানো হয়েছে।',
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
    const classes = [AcademicClassModel(id: 1, name: 'Class 9', numericLevel: 9, sections: [])];

    // 1. AttendanceCalendarScreen renders yearly % and Institution holiday title
    await tester.runAsync(() async {
      await tester.pumpWidget(const MaterialApp(home: AttendanceCalendarScreen(classes: classes)));
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    expect(find.textContaining('বার্ষিক: 90.0%'), findsOneWidget);
    await tester.drag(find.byType(ListView).first, const Offset(0, -450));
    await tester.pumpAndSettle();
    expect(find.textContaining('প্রতিষ্ঠানের বিশেষ ছুটি'), findsOneWidget);

    // 2. AbsentStudentReportScreen shows only absent student, accurate present count (1, not 2), and notifies guardian
    await tester.runAsync(() async {
      await tester.pumpWidget(const MaterialApp(home: AbsentStudentReportScreen(classes: classes)));
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    expect(find.text('অনুপস্থিত শিক্ষার্থী'), findsOneWidget);
    expect(find.textContaining('উপস্থিত: 1 / মোট: 3'), findsOneWidget);

    await tester.runAsync(() async {
      await tester.tap(find.text('সকল অনুপস্থিত অভিভাবককে নোটিফিকেশন পাঠান'));
      await tester.pump();
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    expect(notifyHit, isTrue);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
