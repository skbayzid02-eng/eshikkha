import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/services/api_service.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';
import 'package:eshikkhastudent/widgets/offline_sync_banner.dart';

void main() {
  setUp(() {
    StudentOfflineSyncManager.stopAutoSync();
    StudentOfflineSyncManager.clearUserDataOnLogout();
    AppLanguage.changeLanguage('bn');
  });

  tearDown(() {
    StudentOfflineSyncManager.stopAutoSync();
    StudentOfflineSyncManager.connectivityCheckerOverride = null;
  });

  test('Item 76: Cache Expiry automatically evicts stale data while preserving permanent prefs', () {
    // 1. Fresh cache is readable
    StudentOfflineSyncManager.cacheJson(
      'portal_data_101',
      {'attendance_rate': 92.5},
      ttl: const Duration(hours: 2),
    );
    expect(StudentOfflineSyncManager.readCachedJson('portal_data_101')?['attendance_rate'], 92.5);

    // 2. Expired cache (updated 48 hours ago with 24h TTL) is automatically evicted
    StudentOfflineSyncManager.cacheJson(
      'portal_data_102',
      {'attendance_rate': 50.0},
      ttl: const Duration(hours: 24),
      updatedAtOverride: DateTime.now().subtract(const Duration(hours: 48)),
    );
    expect(StudentOfflineSyncManager.isCacheExpired('portal_data_102'), isTrue);
    expect(StudentOfflineSyncManager.readCachedJson('portal_data_102'), isNull);

    // 3. Permanent preference (AppLanguage) never expires
    AppLanguage.changeLanguage('en');
    expect(StudentOfflineSyncManager.isCacheExpired('app_language_pref_v1'), isFalse);
    AppLanguage.current.value = 'bn';
    AppLanguage.loadSavedLanguage();
    expect(AppLanguage.isEnglish, isTrue);
  });

  test('Item 78: Duplicate Sync prevention via unique client_mutation_id and dedupKey', () {
    final first = StudentOfflineSyncManager.enqueueMutation(
      entityType: 'homework_submission',
      payload: {'homework_id': 55, 'note': 'Completed'},
      dedupKey: 'hw_55',
      forceOffline: false,
    );
    final dupByDedupKey = StudentOfflineSyncManager.enqueueMutation(
      entityType: 'homework_submission',
      payload: {'homework_id': 55, 'note': 'Completed again'},
      dedupKey: 'hw_55',
      forceOffline: false,
    );
    final dupByPayload = StudentOfflineSyncManager.enqueueMutation(
      entityType: 'homework_submission',
      payload: {'homework_id': 55, 'note': 'Completed'},
      forceOffline: false,
    );

    expect(dupByDedupKey['client_mutation_id'], first['client_mutation_id']);
    expect(dupByPayload['client_mutation_id'], first['client_mutation_id']);
    expect(StudentOfflineSyncManager.getOutbox().length, 1);

    // Distinct mutation gets a strictly unique ID
    final second = StudentOfflineSyncManager.enqueueMutation(
      entityType: 'student_leave',
      payload: {'title': 'Sick Leave'},
      forceOffline: false,
    );
    expect(second['client_mutation_id'], isNot(first['client_mutation_id']));
    expect(StudentOfflineSyncManager.getOutbox().length, 2);
  });

  test('Items 77, 79 & 80: Reliable offline queue sync, failed status tracking, and conflict handling', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));

    bool failPush = true;
    server.listen((req) async {
      req.response.headers.contentType = ContentType.json;
      if (req.uri.path == '/api/student/sync/push') {
        final raw = await utf8.decoder.bind(req).join();
        final decoded = jsonDecode(raw) as Map<String, dynamic>;
        final ops = (decoded['operations'] as List).cast<Map<String, dynamic>>();

        if (failPush) {
          req.response.statusCode = 500;
          req.response.write(jsonEncode({'success': false, 'message': 'Server error'}));
        } else {
          req.response.statusCode = 200;
          final results = ops.map((op) {
            final isConflict = op['entity_type'] == 'homework_submission';
            return {
              'client_mutation_id': op['client_mutation_id'],
              'entity_type': op['entity_type'],
              'status': isConflict ? 'conflict_preserved' : 'applied',
              if (isConflict) 'conflict_id': 777,
              'message': isConflict ? 'Conflict safely preserved' : 'Synced',
            };
          }).toList();
          req.response.write(jsonEncode({
            'success': true,
            'data': {
              'server_timestamp': DateTime.now().toIso8601String(),
              'results': results,
            },
          }));
        }
      } else if (req.uri.path == '/api/student/sync/pull') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'data': {
            'server_timestamp': DateTime.now().toIso8601String(),
            'student': {'id': 301},
          },
        }));
      } else {
        req.response.statusCode = 404;
      }
      await req.response.close();
    });

    StudentOfflineSyncManager.init(
      tokenProvider: () => 'sync-token',
      baseUrlProvider: () => 'http://127.0.0.1:${server.port}/api/student',
      studentIdProvider: () => 301,
    );
    StudentOfflineSyncManager.stopAutoSync();

    StudentOfflineSyncManager.enqueueMutation(
      entityType: 'homework_submission',
      payload: {'homework_id': 90},
      forceOffline: false,
    );
    StudentOfflineSyncManager.enqueueMutation(
      entityType: 'student_notification_read',
      payload: {'notification_id': 12},
      forceOffline: false,
    );

    // 1. Failed push marks outbox items as failed (Item 77)
    final failedRes = await StudentOfflineSyncManager.syncNow();
    expect(failedRes, isFalse);
    expect(StudentOfflineSyncManager.status.value.failedCount, 2);
    expect(StudentOfflineSyncManager.status.value.lastSyncError, isNotNull);

    // 2. Retry succeeds: applies normal op + preserves conflict accurately (Items 79 & 80)
    failPush = false;
    final okRes = await StudentOfflineSyncManager.syncNow();
    expect(okRes, isTrue);
    expect(StudentOfflineSyncManager.getOutbox(), isEmpty);
    expect(StudentOfflineSyncManager.status.value.failedCount, 0);
    expect(StudentOfflineSyncManager.status.value.conflictCount, greaterThanOrEqualTo(1));
    expect(
      StudentOfflineSyncManager.getSyncedHistory()
          .any((h) => h['status'] == 'conflict_preserved' && h['conflict_id'] == 777),
      isTrue,
    );
  });

  test('Items 81 & 82: Student-specific cache isolation and complete cache clear on Logout', () {
    final childAKey = StudentOfflineSyncManager.scopedCacheKey('portal_data', 101, isGuardian: true);
    final childBKey = StudentOfflineSyncManager.scopedCacheKey('portal_data', 202, isGuardian: true);

    StudentOfflineSyncManager.cacheJson(childAKey, {'name': 'Child A', 'due': 1000});
    StudentOfflineSyncManager.cacheJson(childBKey, {'name': 'Child B', 'due': 0});
    AppLanguage.changeLanguage('en');

    // Child A and Child B caches are strictly isolated
    expect(StudentOfflineSyncManager.readCachedJson(childAKey)?['name'], 'Child A');
    expect(StudentOfflineSyncManager.readCachedJson(childBKey)?['name'], 'Child B');

    // Clearing Child A cache does NOT touch Child B
    StudentOfflineSyncManager.clearStudentCache(101);
    expect(StudentOfflineSyncManager.readCachedJson(childAKey), isNull);
    expect(StudentOfflineSyncManager.readCachedJson(childBKey)?['name'], 'Child B');

    // Enqueue an outbox mutation, then Logout via ApiService.clearSession()
    StudentOfflineSyncManager.enqueueMutation(
      entityType: 'student_leave',
      payload: {'title': 'Leave'},
      forceOffline: false,
    );
    expect(StudentOfflineSyncManager.getOutbox().length, 1);

    ApiService.clearSession();

    // All user caches and outbox are wiped, while language preference is preserved
    expect(StudentOfflineSyncManager.readCachedJson(childBKey), isNull);
    expect(StudentOfflineSyncManager.getOutbox(), isEmpty);
    expect(StudentOfflineSyncManager.getSyncedHistory(), isEmpty);
    expect(StudentOfflineSyncManager.readCachedJson('app_language_pref_v1')?['lang'], 'en');
  });

  testWidgets('Item 77 UI: StudentOfflineSyncBanner displays failed sync status clearly', (tester) async {
    StudentOfflineSyncManager.status.value = const StudentOfflineStatus(
      isOnline: true,
      isSyncing: false,
      pendingCount: 0,
      failedCount: 2,
    );

    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: StudentOfflineSyncBanner(),
        ),
      ),
    );

    expect(find.textContaining('2টি কাজ সিঙ্ক ব্যর্থ হয়েছে'), findsOneWidget);
  });
}
