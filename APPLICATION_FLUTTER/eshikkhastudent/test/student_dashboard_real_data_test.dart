import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/models/student_model.dart';
import 'package:eshikkhastudent/screens/student_dashboard_screen.dart';
import 'package:eshikkhastudent/services/api_service.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';

void main() {
  setUp(() {
    AppLanguage.changeLanguage('en');
    ApiService.clearSession();
  });

  tearDown(() {
    ApiService.clearSession();
  });

  test('19 & 20: StudentProfile.fromJson uses real DB fields with zero demo defaults', () {
    final emptyProfile = StudentProfile.fromJson({});
    expect(emptyProfile.id, 0);
    expect(emptyProfile.name, '');
    expect(emptyProfile.className, '');
    expect(emptyProfile.sectionName, '');
    expect(emptyProfile.institutionName, '');

    final realProfile = StudentProfile.fromJson({
      'id': 55,
      'name': 'Mim Akter',
      'roll_number': 7,
      'photo_url': '/storage/students/mim.jpg',
      'academic_class': {'name': 'Class 9', 'group': 'science'},
      'section': {'name': 'Padma', 'room_number': 'Room 204'},
      'institution': {'name': 'Rajshahi Model School', 'code': 'RMS-101'},
    });
    expect(realProfile.id, 55);
    expect(realProfile.name, 'Mim Akter');
    expect(realProfile.className, 'Class 9');
    expect(realProfile.sectionName, 'Padma');
    expect(realProfile.rollNumber, 7);
    expect(realProfile.photo, '/storage/students/mim.jpg');
  });

  test('16: ApiService.getStudentPortalData & getStudentProfileHub disable mock fallback on API failure', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    final originalOrigin = ApiService.serverOrigin;

    server.listen((HttpRequest req) async {
      req.response.statusCode = 500;
      req.response.headers.contentType = ContentType.json;
      req.response.write(jsonEncode({'success': false, 'message': 'Server unavailable'}));
      await req.response.close();
    });

    addTearDown(() async {
      HttpOverrides.global = prevOverrides;
      ApiService.setServerOrigin(originalOrigin);
      await server.close(force: true);
    });

    ApiService.setServerOrigin('http://${server.address.address}:${server.port}');
    ApiService.currentAuthToken = 'valid-token-55';
    ApiService.currentStudentId = 55;
    StudentOfflineSyncManager.removeString('cache_portal_data_55');
    StudentOfflineSyncManager.removeString('cache_profile_hub_55');

    final portalRes = await ApiService.getStudentPortalData(studentId: 55);
    expect(portalRes['success'], isFalse);
    expect(portalRes['profile'], isNull);

    final hubRes = await ApiService.getStudentProfileHub(studentId: 55);
    expect(hubRes['success'], isFalse);
    expect(hubRes['fees_and_payments'], isNull);
  });

  testWidgets('16 & 18: Dashboard shows clean Error/Empty state with Retry button when API fails', (WidgetTester tester) async {
    ApiService.currentAuthToken = 'valid-token-55';
    ApiService.currentStudentId = 55;
    StudentOfflineSyncManager.removeString('cache_portal_data_55');
    StudentOfflineSyncManager.removeString('cache_profile_hub_55');

    await tester.pumpWidget(
      const MaterialApp(home: StudentDashboardScreen(studentId: 55)),
    );
    await tester.pumpAndSettle();

    // Must show error/empty state with Retry, NEVER demo Tanvir Ahmed / 3500 / 96.4%
    expect(find.text('Dashboard Data Unavailable'), findsOneWidget);
    expect(find.text('Retry'), findsOneWidget);
    expect(find.textContaining('Tanvir Ahmed'), findsNothing);
    expect(find.textContaining('3500'), findsNothing);
  });

  testWidgets('11-15, 17, 18, 19, 20: Dashboard renders real cached/live data, empty states, and refreshes cleanly', (WidgetTester tester) async {
    tester.view.physicalSize = const Size(800, 1400);
    tester.view.devicePixelRatio = 1.0;

    final prevOverrides = HttpOverrides.current;
    final originalOrigin = ApiService.serverOrigin;
    late HttpServer server;
    var portalHits = 0;

    await tester.runAsync(() async {
      HttpOverrides.global = null;
      server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      server.listen((HttpRequest req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/student/portal-data') {
          portalHits++;
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'profile': {
              'id': 66,
              'name': portalHits == 1 ? 'Mim Akter' : 'Mim Akter Updated',
              'roll_number': 7,
              'class': {'name': 'Class 9', 'group': 'science'},
              'section': {'name': 'Padma'},
              'institution': {'name': 'Rajshahi Model School'},
            },
            'dashboard': {
              'attendance': {
                'today_status': 'present',
                'today_remarks': 'Checked in',
                'percentage': 75.0,
              },
              'results_summary': {
                'overall_percentage': 85.0,
                'gpa': 5.0,
              },
              'fees_summary': {
                'due_amount': 1250.0,
              },
            },
            'results': {
              'overall_percentage': 85.0,
              'terms': [],
            },
            'homework': {'homeworks': []},
            'routine': {'all_routines': []},
            'exam_routine': {'exam_schedules': []},
            'messages': {'messages': []},
            'notices': [],
            'study': {
              'subjects': [
                {
                  'id': 10,
                  'name': 'Bangla 1st Paper',
                  'bangla_name': 'বাংলা প্রথম পত্র',
                  'code': 'BAN-101',
                  'chapters_count': 0,
                  'completed_chapters': 0,
                  'progress': 0,
                  'teacher_name': 'Md. Karim',
                  'room': 'Room 204',
                  'color_theme': 'blue',
                  'icon': 'menu_book_rounded',
                  'materials_count': 0,
                  'topics': [],
                },
              ],
              'practicals': [],
            },
          }));
        } else if (req.uri.path == '/api/student/profile-hub') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'fees_and_payments': {
              'total_payable': 2000.0,
              'total_paid': 750.0,
              'due_amount': 1250.0,
              'recent_history': [],
            },
          }));
        } else {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({'success': true, 'reports': [], 'notifications': [], 'books': []}));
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
    ApiService.currentAuthToken = 'valid-token-66';
    ApiService.currentStudentId = 66;
    StudentOfflineSyncManager.removeString('cache_portal_data_66');
    StudentOfflineSyncManager.removeString('cache_profile_hub_66');

    await tester.pumpWidget(
      const MaterialApp(home: StudentDashboardScreen(studentId: 66)),
    );
    for (var i = 0; i < 8; i++) {
      await tester.runAsync(() => Future.delayed(const Duration(milliseconds: 100)));
      await tester.pump();
    }
    await tester.pumpAndSettle();

    // Real name, Class & Section match DB
    expect(find.text('Mim Akter'), findsOneWidget);
    expect(find.textContaining('Class 9 • Padma • Roll: 7'), findsOneWidget);
    expect(find.text('Tanvir Ahmed'), findsNothing);

    // Study tab shows real subject and empty state for practicals (no demo Chemistry/Physics labs)
    await tester.tap(find.text('Study'));
    await tester.pumpAndSettle();
    expect(find.text('Bangla 1st Paper'), findsOneWidget);
    expect(find.text('Higher Mathematics'), findsNothing);

    await tester.ensureVisible(find.text('Practicals & Labs'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Practicals & Labs'));
    await tester.pumpAndSettle();
    expect(find.text('No practical labs are assigned for your class.'), findsOneWidget);
    expect(find.textContaining('Organic Compounds'), findsNothing);

    // Results tab shows real 85% (not 58%)
    await tester.tap(find.text('Results'));
    await tester.pumpAndSettle();
    expect(find.textContaining('85'), findsWidgets);
    expect(find.text('58%'), findsNothing);

    // Pull-to-refresh on Home tab fetches fresh data from server
    await tester.tap(find.text('Home'));
    await tester.pumpAndSettle();
    final refreshIndicator = tester.widget<RefreshIndicator>(find.byType(RefreshIndicator));
    await tester.runAsync(() => refreshIndicator.onRefresh());
    await tester.pumpAndSettle();

    expect(portalHits, greaterThanOrEqualTo(2));
    expect(find.text('Mim Akter Updated'), findsOneWidget);

    // Unmount widget cleanly and flush HttpClient 15s keep-alive timers
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
