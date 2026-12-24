import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/models/child_model.dart';
import 'package:eshikkhastudent/screens/add_child_screen.dart';
import 'package:eshikkhastudent/screens/child_detail_screen.dart';
import 'package:eshikkhastudent/screens/guardian_home_screen.dart';
import 'package:eshikkhastudent/services/api_service.dart';

void main() {
  setUp(() {
    AppLanguage.changeLanguage('en');
    ApiService.clearSession();
    ApiService.lastGuardianError = null;
    ApiService.currentGuardianProfile = null;
  });

  tearDown(() {
    ApiService.clearSession();
    ApiService.lastGuardianError = null;
    ApiService.currentGuardianProfile = null;
  });

  test('21, 22, 23, 24, 25, 28: Guardian API has zero demo children, rejects failed link/OTP, and verifies server responses', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    final originalOrigin = ApiService.serverOrigin;

    server.listen((HttpRequest req) async {
      final bodyStr = await utf8.decoder.bind(req).join();
      final body = bodyStr.isNotEmpty ? jsonDecode(bodyStr) as Map<String, dynamic> : <String, dynamic>{};
      req.response.headers.contentType = ContentType.json;

      if (req.uri.path == '/api/guardian/children') {
        req.response.statusCode = 500;
        req.response.write(jsonEncode({'success': false, 'message': 'Server error'}));
      } else if (req.uri.path == '/api/guardian/children/lookup') {
        if (body['student_id'] == 'DIS-ADM-2026-003') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'student': {
              'id': 301,
              'name': 'Nadia Kamal',
              'admission_number': 'DIS-ADM-2026-003',
              'roll_number': 3,
              'institution_name': 'Dhaka Ideal School',
              'institution_type': 'school',
              'institution_code': 'DIS-101',
              'class_name': 'Class 7',
              'section_name': 'Shapla',
              'masked_guardian_phone': '01711***111',
            },
          }));
        } else {
          req.response.statusCode = 404;
          req.response.write(jsonEncode({'success': false, 'message': 'Student not found'}));
        }
      } else if (req.uri.path == '/api/guardian/children/request-link') {
        if (body['student_id'] == 999) {
          req.response.statusCode = 422;
          req.response.write(jsonEncode({'success': false, 'message': 'Already linked'}));
        } else {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({'success': true, 'message': 'OTP sent'}));
        }
      } else if (req.uri.path == '/api/guardian/children/verify-otp') {
        if (body['otp'] == '849201') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({'success': true, 'message': 'Linked'}));
        } else {
          req.response.statusCode = 422;
          req.response.write(jsonEncode({'success': false, 'message': 'Invalid OTP'}));
        }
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
    ApiService.currentAuthToken = 'guardian-token-1';

    // 21: No demo children returned when API fails
    final children = await ApiService.getChildren();
    expect(children, isEmpty);

    // 22: Unknown admission number returns null (no fake fallback)
    final missing = await ApiService.lookupStudent('RCS-ADM-2024-008');
    expect(missing, isNull);

    final found = await ApiService.lookupStudent('DIS-ADM-2026-003');
    expect(found, isNotNull);
    expect(found!['id'], 301);

    // 28: Invalid relationship rejected client-side
    final badRel = await ApiService.requestLink(301, 'friend');
    expect(badRel, isFalse);

    // 25: Failed requestLink returns false (never true on failure)
    final failedLink = await ApiService.requestLink(999, 'father');
    expect(failedLink, isFalse);

    final okLink = await ApiService.requestLink(301, 'father');
    expect(okLink, isTrue);

    // 23 & 24: Demo OTP 123456 rejected by server and returns false (never adds local child)
    final badOtp = await ApiService.verifyOtp(301, '123456', found, 'father');
    expect(badOtp, isFalse);

    // Real server OTP succeeds
    final okOtp = await ApiService.verifyOtp(301, '849201', found, 'father');
    expect(okOtp, isTrue);

    // 29: Unauthorized child returns 403
    final forbidden = await ApiService.getChildDashboard(9999);
    expect(forbidden['success'], isFalse);
    expect(forbidden['status_code'], 403);
  });

  testWidgets('21, 22, 23: AddChildScreen has no prefilled demo admission number or demo OTP', (WidgetTester tester) async {
    await tester.pumpWidget(const MaterialApp(home: AddChildScreen()));
    await tester.pumpAndSettle();

    expect(find.textContaining('RCS-ADM-2024-008'), findsNothing);
    expect(find.textContaining('Demo IDs'), findsNothing);
    expect(find.textContaining('123456'), findsNothing);
  });

  testWidgets('21 & 26: GuardianHomeScreen renders empty state without demo children when API returns empty', (WidgetTester tester) async {
    await tester.pumpWidget(const MaterialApp(home: GuardianHomeScreen()));
    await tester.pumpAndSettle();

    expect(find.textContaining('Farhan Ahmed'), findsNothing);
    expect(find.textContaining('Tanvir Ahmed'), findsNothing);
    expect(find.textContaining('Hafiz Abdullah'), findsNothing);
    expect(find.textContaining('Sumaiya Akter'), findsNothing);
    expect(find.text('Refresh'), findsOneWidget);
  });

  testWidgets('27 & 30: ChildDetailScreen switches between multiple children and refreshes latest data from server', (WidgetTester tester) async {
    tester.view.physicalSize = const Size(800, 1400);
    tester.view.devicePixelRatio = 1.0;

    final prevOverrides = HttpOverrides.current;
    final originalOrigin = ApiService.serverOrigin;
    late HttpServer server;
    var child1Hits = 0;

    await tester.runAsync(() async {
      HttpOverrides.global = null;
      server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      server.listen((HttpRequest req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/guardian/children/301/dashboard') {
          child1Hits++;
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'relationship': 'father',
            'attendance_today': 'present',
            'attendance_rate': child1Hits == 1 ? 80.0 : 95.0,
            'overall_gpa': 4.80,
            'unpaid_fees_count': 1,
            'unpaid_fees_amount': child1Hits == 1 ? 1500.0 : 500.0,
            'student': {
              'id': 301,
              'name': child1Hits == 1 ? 'Nadia Kamal' : 'Nadia Kamal Refreshed',
              'admission_number': 'DIS-ADM-2026-003',
              'roll_number': 3,
              'academic_class': {'name': 'Class 7'},
              'section': {'name': 'Shapla'},
              'institution': {'name': 'Dhaka Ideal School', 'type': 'school', 'code': 'DIS-101'},
            },
            'notices': [],
            'messages': [],
          }));
        } else if (req.uri.path == '/api/guardian/children/302/dashboard') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'relationship': 'mother',
            'attendance_today': 'present',
            'attendance_rate': 90.0,
            'overall_gpa': 4.90,
            'unpaid_fees_count': 0,
            'unpaid_fees_amount': 0.0,
            'student': {
              'id': 302,
              'name': 'Tariq Kamal',
              'admission_number': 'DIS-ADM-2026-009',
              'roll_number': 9,
              'academic_class': {'name': 'Class 5'},
              'section': {'name': 'Padma'},
              'institution': {'name': 'Dhaka Ideal School', 'type': 'school', 'code': 'DIS-101'},
            },
            'notices': [],
            'messages': [],
          }));
        } else {
          req.response.statusCode = 403;
          req.response.write(jsonEncode({'success': false, 'message': 'Forbidden'}));
        }
        await req.response.close();
      });
    });

    addTearDown(() async {
      tester.view.resetPhysicalSize();
      tester.view.resetDevicePixelRatio();
      await tester.runAsync(() async {
        await server.close(force: true);
        HttpOverrides.global = prevOverrides;
      });
      ApiService.setServerOrigin(originalOrigin);
    });

    ApiService.setServerOrigin('http://${server.address.address}:${server.port}');
    ApiService.currentAuthToken = 'guardian-token-1';

    final child1 = ChildSummary(
      studentId: 301,
      admissionNumber: 'DIS-ADM-2026-003',
      rollNumber: 3,
      relationship: 'father',
      photo: '',
      name: 'Nadia Kamal',
      institutionName: 'Dhaka Ideal School',
      institutionType: 'school',
      institutionCode: 'DIS-101',
      classOrSemester: 'Class 7',
      section: 'Shapla',
      todayAttendanceStatus: 'pending',
      todayAttendanceTime: '',
      latestGpa: 0.0,
      latestGrade: 'N/A',
      examTitle: '',
      dueFeesCount: 0,
      dueFeesAmount: 0.0,
      newNoticesCount: 0,
      newMessagesCount: 0,
    );

    final child2 = ChildSummary(
      studentId: 302,
      admissionNumber: 'DIS-ADM-2026-009',
      rollNumber: 9,
      relationship: 'mother',
      photo: '',
      name: 'Tariq Kamal',
      institutionName: 'Dhaka Ideal School',
      institutionType: 'school',
      institutionCode: 'DIS-101',
      classOrSemester: 'Class 5',
      section: 'Padma',
      todayAttendanceStatus: 'pending',
      todayAttendanceTime: '',
      latestGpa: 0.0,
      latestGrade: 'N/A',
      examTitle: '',
      dueFeesCount: 0,
      dueFeesAmount: 0.0,
      newNoticesCount: 0,
      newMessagesCount: 0,
    );

    await tester.pumpWidget(
      MaterialApp(
        home: ChildDetailScreen(child: child1, allChildren: [child1, child2]),
      ),
    );
    for (var i = 0; i < 6; i++) {
      await tester.runAsync(() => Future.delayed(const Duration(milliseconds: 80)));
      await tester.pump();
    }
    await tester.pumpAndSettle();

    expect(find.text('Nadia Kamal'), findsWidgets);

    // 30: Refresh fetches latest data from server
    final refreshIndicator = tester.widget<RefreshIndicator>(find.byType(RefreshIndicator));
    await tester.runAsync(() => refreshIndicator.onRefresh());
    await tester.pumpAndSettle();
    expect(child1Hits, greaterThanOrEqualTo(2));
    expect(find.text('Nadia Kamal Refreshed'), findsWidgets);

    // 27: Switch to Child 2 (Tariq Kamal)
    await tester.tap(find.byIcon(Icons.swap_horiz));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tariq Kamal').last);
    for (var i = 0; i < 6; i++) {
      await tester.runAsync(() => Future.delayed(const Duration(milliseconds: 80)));
      await tester.pump();
    }
    await tester.pumpAndSettle();

    expect(find.text('Tariq Kamal'), findsWidgets);
    expect(find.textContaining('DIS-ADM-2026-009'), findsWidgets);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
