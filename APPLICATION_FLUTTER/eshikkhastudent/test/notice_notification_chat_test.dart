import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/screens/guardian_notification_screen.dart';
import 'package:eshikkhastudent/services/api_service.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';

void main() {
  setUp(() {
    AppLanguage.changeLanguage('en');
    ApiService.clearSession();
    ApiService.lastNotificationReadPendingSync = false;
  });

  tearDown(() {
    ApiService.clearSession();
  });

  test('60, 61, 62, 63, 64, 65: Empty notifications/notices/discussions have zero demo data, offline read queues Pending Sync, and FCM token registers', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    final originalOrigin = ApiService.serverOrigin;

    server.listen((HttpRequest req) async {
      req.response.headers.contentType = ContentType.json;
      final path = req.uri.path;
      if (path == '/api/guardian/notifications') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'notifications': {'data': []},
        }));
      } else if (path == '/api/student/notices') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'notices': [],
        }));
      } else if (path == '/api/student/device-token') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'fcm_enabled': true,
        }));
      } else {
        req.response.statusCode = 404;
        req.response.write(jsonEncode({'success': false}));
      }
      await req.response.close();
    });

    addTearDown(() async {
      HttpOverrides.global = prevOverrides;
      ApiService.setServerOrigin(originalOrigin);
      await server.close(force: true);
    });

    ApiService.setServerOrigin('http://${server.address.address}:${server.port}');
    ApiService.currentAuthToken = 'token-801';
    ApiService.currentStudentId = 801;
    StudentOfflineSyncManager.removeString('cache_guardian_notifications_801');
    StudentOfflineSyncManager.removeString('cache_class_notices_801');
    StudentOfflineSyncManager.removeString('cache_class_discussion_801');

    // 60 & 61: Empty guardian notification API returns [] (NO demo Tanvir/Farhan notifications!)
    final gNotifs = await ApiService.getGuardianNotifications(studentId: 801);
    expect(gNotifs, isEmpty);

    // 64: Empty class notices API returns [] (NO demo notices!)
    final notices = await ApiService.getClassNotices(studentId: 801);
    expect(notices, isEmpty);

    // 65: Class discussions returns [] when no real posts exist (NO 3 fake demo posts!)
    final discussions = ApiService.getClassDiscussions(
      studentId: 801,
      className: 'Class 9',
      sectionName: 'Teesta',
    );
    expect(discussions, isEmpty);

    // 63: FCM device token registration succeeds
    final fcmRes = await ApiService.registerPushDeviceToken('fcm-device-token-801');
    expect(fcmRes['success'], isTrue);
    expect(fcmRes['fcm_enabled'], isTrue);

    // 62: Close server -> marking notification read offline queues Pending Sync
    await server.close(force: true);
    final gRead = await ApiService.markGuardianNotificationRead(55);
    expect(gRead, isTrue);
    expect(ApiService.lastNotificationReadPendingSync, isTrue);

    final sRead = await ApiService.markStudentPushNotificationRead(56);
    expect(sRead, isTrue);
    expect(ApiService.lastNotificationReadPendingSync, isTrue);
  });

  testWidgets('60 & 61: GuardianNotificationScreen shows Empty State with zero demo notifications', (WidgetTester tester) async {
    StudentOfflineSyncManager.removeString('cache_guardian_notifications_802');

    await tester.pumpWidget(
      const MaterialApp(
        home: GuardianNotificationScreen(studentId: 802, studentName: 'Farzana Akter'),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.textContaining('তানভীর আহমেদ'), findsNothing);
    expect(find.textContaining('ফারহান আহমেদ'), findsNothing);
  });
}
