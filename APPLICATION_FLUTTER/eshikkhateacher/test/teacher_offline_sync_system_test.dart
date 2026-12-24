import 'dart:convert';
import 'dart:io';

import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:eshikkhateacher/services/teacher_secure_token_storage.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-sync-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  test('Items 184-198: Initial offline state, >100 batch chunking, failed status, duplicate guard & teacher isolation', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    // Finding #4: Fresh state does NOT optimistically assume online before real server ack
    expect(const TeacherOfflineStatus().isOnline, isFalse);
    expect(const TeacherOfflineStatus().hasConfirmedOnline, isFalse);

    // Item 195: Duplicate mutation within 3 seconds is deduplicated (under active Teacher 101)
    OfflineSyncManager.switchActiveTeacher(101, institutionId: 10);
    final m1 = OfflineSyncManager.enqueueMutation(
      entityType: 'syllabus_progress',
      operation: 'create',
      payload: {'subject': 'Math', 'chapter': 'Ch 1', 'status': 'pending'},
    );
    final m2 = OfflineSyncManager.enqueueMutation(
      entityType: 'syllabus_progress',
      operation: 'create',
      payload: {'subject': 'Math', 'chapter': 'Ch 1', 'status': 'pending'},
    );
    expect(m1['client_mutation_id'], m2['client_mutation_id']);
    expect(OfflineSyncManager.getOutbox().length, 1);

    // Item 198: Switching to a different Teacher wipes previous teacher's offline outbox & history
    OfflineSyncManager.switchActiveTeacher(202, institutionId: 20);
    expect(OfflineSyncManager.getOutbox(), isEmpty);

    // Finding #3 (>100 operations chunked <= 50) + Item 192 (Synced) + Item 193 (Failed status)
    final receivedBatchSizes = <int>[];
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));

    server.listen((req) async {
      req.response.headers.contentType = ContentType.json;
      if (req.uri.path == '/api/teacher/sync/push' && req.method == 'POST') {
        final rawBody = await utf8.decoder.bind(req).join();
        final decoded = jsonDecode(rawBody) as Map<String, dynamic>;
        final ops = (decoded['operations'] as List).cast<Map<String, dynamic>>();
        receivedBatchSizes.add(ops.length);

        final results = ops.map((op) {
          final cid = op['client_mutation_id'];
          final title = op['payload']?['title']?.toString() ?? '';
          if (title == 'FORCE_FAIL') {
            return {
              'client_mutation_id': cid,
              'status': 'failed',
              'message': 'Validation failed on server',
            };
          }
          return {
            'client_mutation_id': cid,
            'status': 'applied',
          };
        }).toList();

        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'data': {
            'results': results,
            'summary': {'total': ops.length, 'applied': ops.length, 'failed': 0},
          },
        }));
      } else if (req.uri.path == '/api/teacher/sync/pull') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'data': {
            'server_timestamp': DateTime.now().toUtc().toIso8601String(),
            'open_conflicts_count': 0,
          },
        }));
      } else {
        req.response.statusCode = 404;
      }
      await req.response.close();
    });

    TeacherApiService.setServerOrigin('http://127.0.0.1:${server.port}', enforceProductionHttps: false);
    TeacherSecureTokenStorage.writeToken('teacher-sync-token');

    // Enqueue 105 distinct items (including 1 forced failure) -> must be sent in chunks of 50, 50, 5!
    for (int i = 0; i < 104; i++) {
      OfflineSyncManager.enqueueMutation(
        entityType: 'teaching_material',
        operation: 'create',
        payload: {'subject': 'Math', 'title': 'Note #$i', 'type': 'note'},
      );
    }
    OfflineSyncManager.enqueueMutation(
      entityType: 'teaching_material',
      operation: 'create',
      payload: {'subject': 'Math', 'title': 'FORCE_FAIL', 'type': 'note'},
    );

    await OfflineSyncManager.syncNow();

    expect(receivedBatchSizes, equals([50, 50, 5]));
    expect(OfflineSyncManager.getOutbox().length, 1);
    expect(OfflineSyncManager.getOutbox().first['sync_status'], 'failed');
    expect(OfflineSyncManager.getOutbox().first['last_error'], 'Validation failed on server');
    expect(OfflineSyncManager.status.value.failedCount, 1);
    expect(OfflineSyncManager.getSyncedHistory(), isNotEmpty);
  });
}
