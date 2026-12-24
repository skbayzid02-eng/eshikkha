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
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  test('Items 199-206: Encrypted offline store, Teacher/Institution scoped cache & outbox, zero cross-account sync, and full logout wipe', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    // 1. Teacher A (user 101, institution 10) caches Student PII & Chat + queues pending mutation
    OfflineSyncManager.switchActiveTeacher(101, institutionId: 10);
    TeacherSecureTokenStorage.writeToken('secret-token-teacher-A');

    final studentsUri = Uri.parse('https://eshikkha.edu.bd/api/teacher/students?class_id=9');
    final chatUri = Uri.parse('https://eshikkha.edu.bd/api/teacher/chat/messages/55');

    OfflineSyncManager.cacheGetResponse(
      studentsUri,
      jsonEncode({
        'success': true,
        'students': [
          {'id': 1, 'name': 'গোপন শিক্ষার্থী রহিম', 'guardian_phone': '01799887766'},
        ],
      }),
    );
    OfflineSyncManager.cacheGetResponse(
      chatUri,
      jsonEncode({
        'success': true,
        'messages': [
          {'id': 1, 'body': 'অতি গোপন চ্যাট বার্তা'},
        ],
      }),
    );
    final queuedA = OfflineSyncManager.enqueueMutation(
      entityType: 'homework',
      operation: 'create',
      payload: {'title': 'Teacher A Secret HW', 'subject': 'Physics'},
    );
    expect(queuedA['owner_user_id'], 101);
    expect(queuedA['owner_institution_id'], 10);

    // Item 204 & 205 & 203: Verify BOTH auth vault AND store.json on disk are encrypted (no plaintext!)
    final rawVault = TeacherSecureTokenStorage.readRawVaultForTesting() ?? '';
    expect(rawVault.startsWith('v2:'), isTrue);
    expect(rawVault.contains('secret-token-teacher-A'), isFalse);

    final storeFile = File(
      '${Directory.systemTemp.path}${Platform.pathSeparator}eshikkha_teacher_offline${Platform.pathSeparator}store.json',
    );
    expect(storeFile.existsSync(), isTrue);
    final rawStore = storeFile.readAsStringSync();
    expect(rawStore.startsWith('encv2:'), isTrue);
    expect(rawStore.contains('01799887766'), isFalse);
    expect(rawStore.contains('অতি গোপন চ্যাট বার্তা'), isFalse);
    expect(rawStore.contains('Teacher A Secret HW'), isFalse);

    // Items 200, 201, 202: Switching to Teacher B (user 202, institution 20) isolates cache & prevents syncing Teacher A's data
    int pushedCountForB = 0;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));
    server.listen((req) async {
      req.response.headers.contentType = ContentType.json;
      if (req.uri.path == '/api/teacher/sync/push') {
        pushedCountForB++;
      }
      req.response.statusCode = 200;
      req.response.write(jsonEncode({
        'success': true,
        'data': {
          'server_timestamp': DateTime.now().toUtc().toIso8601String(),
          'open_conflicts_count': 0,
        },
      }));
      await req.response.close();
    });

    OfflineSyncManager.switchActiveTeacher(202, institutionId: 20);
    TeacherSecureTokenStorage.writeToken('secret-token-teacher-B');
    TeacherApiService.setServerOrigin('http://127.0.0.1:${server.port}', enforceProductionHttps: false);

    // Teacher B CANNOT read Teacher A's cached students or chat!
    expect(OfflineSyncManager.readCachedGetResponse(studentsUri), isNull);
    expect(OfflineSyncManager.readCachedGetResponse(chatUri), isNull);
    // Teacher B's outbox is empty and syncNow does NOT push Teacher A's mutation!
    expect(OfflineSyncManager.getOutbox(), isEmpty);
    await OfflineSyncManager.syncNow();
    expect(pushedCountForB, 0);

    // Items 199 & 206: Teacher B caches data, then logs out -> everything wiped cleanly!
    OfflineSyncManager.cacheGetResponse(studentsUri, jsonEncode({'success': true, 'students': []}));
    OfflineSyncManager.cacheGetResponse(chatUri, jsonEncode({'success': true, 'messages': []}));
    OfflineSyncManager.saveLocalJsonList('temp_notes', [{'id': 1}]);
    expect(OfflineSyncManager.readCachedGetResponse(studentsUri), isNotNull);

    TeacherApiService.clearSession();
    expect(OfflineSyncManager.readCachedGetResponse(studentsUri), isNull);
    expect(OfflineSyncManager.readCachedGetResponse(chatUri), isNull);
    expect(OfflineSyncManager.readLocalJsonList('temp_notes'), isNull);
    expect(OfflineSyncManager.getOutbox(), isEmpty);
    expect(TeacherSecureTokenStorage.readToken(), isNull);
  });
}
