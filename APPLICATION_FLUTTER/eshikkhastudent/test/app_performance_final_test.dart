import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/main.dart';
import 'package:eshikkhastudent/screens/settings_screen.dart';
import 'package:eshikkhastudent/services/api_service.dart';
import 'package:eshikkhastudent/services/secure_token_storage.dart';
import 'package:eshikkhastudent/services/student_http_helper.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';

void main() {
  setUp(() {
    StudentOfflineSyncManager.stopAutoSync();
    ApiService.clearSession();
    ApiService.setNotificationsEnabled(true);
    AppLanguage.changeLanguage('bn');
  });

  tearDown(() {
    StudentOfflineSyncManager.stopAutoSync();
    StudentOfflineSyncManager.connectivityCheckerOverride = null;
    ApiService.clearSession();
  });

  testWidgets('Items 91 & 96: Fast cold startup renders login screen smoothly without blocking or crashes', (tester) async {
    final sw = Stopwatch()..start();
    await tester.pumpWidget(const EShikkhaStudentApp());
    await tester.pump();
    sw.stop();

    expect(sw.elapsedMilliseconds, lessThan(3000));
    expect(find.byType(MaterialApp), findsOneWidget);
  });

  test('Items 92 & 93: Internet off enters Offline Mode; Internet on triggers Automatic Sync', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    bool pushReceived = false;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));

    server.listen((req) async {
      req.response.headers.contentType = ContentType.json;
      if (req.uri.path == '/api/student/sync/push') {
        pushReceived = true;
        final raw = await utf8.decoder.bind(req).join();
        final ops = (jsonDecode(raw)['operations'] as List).cast<Map<String, dynamic>>();
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'data': {
            'server_timestamp': DateTime.now().toIso8601String(),
            'results': ops
                .map((o) => {
                      'client_mutation_id': o['client_mutation_id'],
                      'entity_type': o['entity_type'],
                      'status': 'applied',
                    })
                .toList(),
          },
        }));
      } else if (req.uri.path == '/api/student/sync/pull') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'data': {'server_timestamp': DateTime.now().toIso8601String()},
        }));
      } else {
        req.response.statusCode = 404;
      }
      await req.response.close();
    });

    // 1. Internet OFF -> offline mode
    StudentOfflineSyncManager.connectivityCheckerOverride = () async => false;
    StudentOfflineSyncManager.init(
      tokenProvider: () => 'auto-sync-token',
      baseUrlProvider: () => 'http://127.0.0.1:${server.port}/api/student',
      studentIdProvider: () => 501,
    );
    StudentOfflineSyncManager.stopAutoSync();
    await Future<void>.delayed(const Duration(milliseconds: 50));

    final offline = await StudentOfflineSyncManager.refreshConnectivity();
    expect(offline, isFalse);
    expect(StudentOfflineSyncManager.status.value.isOnline, isFalse);

    StudentOfflineSyncManager.enqueueMutation(
      entityType: 'student_leave',
      payload: {'title': 'Offline Leave'},
      forceOffline: false,
    );
    expect(StudentOfflineSyncManager.getOutbox().length, 1);

    // 2. Internet ON -> automatically triggers syncNow()
    StudentOfflineSyncManager.connectivityCheckerOverride = () async => true;
    final online = await StudentOfflineSyncManager.refreshConnectivity();
    expect(online, isTrue);

    // Wait briefly for unawaited auto-sync to complete
    await Future<void>.delayed(const Duration(milliseconds: 300));
    expect(pushReceived, isTrue);
    expect(StudentOfflineSyncManager.getOutbox(), isEmpty);
  });

  test('Item 94: Slow internet enforces strict HTTP timeout without hanging', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));

    server.listen((req) async {
      // Intentionally hang longer than timeout
      await Future<void>.delayed(const Duration(seconds: 3));
      try {
        req.response.statusCode = 200;
        await req.response.close();
      } catch (_) {}
    });

    await expectLater(
      studentHttpGet(
        Uri.parse('http://127.0.0.1:${server.port}/slow'),
        timeout: const Duration(milliseconds: 250),
      ),
      throwsA(isA<TimeoutException>()),
    );
  });

  test('Item 97: App Update preserves encrypted session, student cache, and language preference', () {
    ApiService.currentAuthToken = 'persist-across-update-token';
    ApiService.currentStudentId = 808;
    ApiService.currentStudentData = {'id': 808, 'name': 'তাসনিম'};
    ApiService.saveSession();
    AppLanguage.changeLanguage('en');
    StudentOfflineSyncManager.cacheJson('portal_data_808', {'attendance_rate': 95.0});

    // Simulate app restart after update (clear in-memory state only)
    SecureTokenStorage.clearMemoryCacheForTesting();
    ApiService.currentAuthToken = null;
    ApiService.currentStudentId = 0;
    AppLanguage.current.value = 'bn';

    ApiService.initSession();
    AppLanguage.loadSavedLanguage();

    expect(ApiService.currentAuthToken, 'persist-across-update-token');
    expect(ApiService.currentStudentId, 808);
    expect(AppLanguage.isEnglish, isTrue);
    expect(StudentOfflineSyncManager.readCachedJson('portal_data_808')?['attendance_rate'], 95.0);
  });

  testWidgets('Items 98 & 99: Bangla/English translation switching and Notification Permission toggle', (tester) async {
    final manifest = File('android/app/src/main/AndroidManifest.xml').readAsStringSync();
    expect(manifest.contains('android.permission.POST_NOTIFICATIONS'), isTrue);

    await tester.pumpWidget(const MaterialApp(home: SettingsScreen()));

    // Default Bangla
    expect(find.text('পুশ নোটিফিকেশন অনুমতি'), findsOneWidget);

    // Disable notification permission -> registerPushDeviceToken respects it
    await tester.tap(find.byType(SwitchListTile));
    await tester.pumpAndSettle();
    expect(ApiService.notificationsEnabled.value, isFalse);

    final skippedRes = await ApiService.registerPushDeviceToken('fcm-token-123');
    expect(skippedRes['success'], isFalse);
    expect(skippedRes['skipped'], isTrue);

    // Switch to English -> translates immediately
    await tester.tap(find.text('English (International)'));
    await tester.pumpAndSettle();
    expect(find.text('Push Notification Permission'), findsOneWidget);
  });
}
