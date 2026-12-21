import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:flutter/foundation.dart';

class StudentOfflineStatus {
  final bool isOnline;
  final bool isSyncing;
  final int pendingCount;
  final int conflictCount;
  final String? lastSyncedAt;

  const StudentOfflineStatus({
    this.isOnline = true,
    this.isSyncing = false,
    this.pendingCount = 0,
    this.conflictCount = 0,
    this.lastSyncedAt,
  });

  StudentOfflineStatus copyWith({
    bool? isOnline,
    bool? isSyncing,
    int? pendingCount,
    int? conflictCount,
    String? lastSyncedAt,
  }) {
    return StudentOfflineStatus(
      isOnline: isOnline ?? this.isOnline,
      isSyncing: isSyncing ?? this.isSyncing,
      pendingCount: pendingCount ?? this.pendingCount,
      conflictCount: conflictCount ?? this.conflictCount,
      lastSyncedAt: lastSyncedAt ?? this.lastSyncedAt,
    );
  }
}

class StudentOfflineSyncManager {
  static const String _outboxKey = 'student_offline_outbox_v1';
  static const String _serverTsKey = 'student_server_ts_v1';

  static final ValueNotifier<StudentOfflineStatus> status =
      ValueNotifier<StudentOfflineStatus>(const StudentOfflineStatus());

  static final Map<String, String> _store = {};
  static bool _loaded = false;
  static Timer? _timer;
  static bool _syncing = false;
  static final Random _rng = Random();

  static String? Function()? _tokenProvider;
  static String Function()? _baseUrlProvider;

  static void init({
    required String? Function() tokenProvider,
    required String Function() baseUrlProvider,
  }) {
    _tokenProvider = tokenProvider;
    _baseUrlProvider = baseUrlProvider;
    _ensureLoaded();
    _refreshStatus();
    startAutoSync();
  }

  static void startAutoSync() {
    _timer?.cancel();
    _timer = Timer.periodic(const Duration(seconds: 20), (_) {
      if (getOutbox().isNotEmpty || !status.value.isOnline) {
        syncNow();
      }
    });
  }

  static void stopAutoSync() {
    _timer?.cancel();
    _timer = null;
  }

  static File _storageFile() {
    final dir = Directory('${Directory.systemTemp.path}${Platform.pathSeparator}eshikkha_student_offline');
    if (!dir.existsSync()) {
      dir.createSync(recursive: true);
    }
    return File('${dir.path}${Platform.pathSeparator}store.json');
  }

  static void _ensureLoaded() {
    if (_loaded) return;
    _loaded = true;
    try {
      final file = _storageFile();
      if (file.existsSync()) {
        final decoded = jsonDecode(file.readAsStringSync());
        if (decoded is Map) {
          decoded.forEach((k, v) {
            if (k is String && v is String) {
              _store[k] = v;
            }
          });
        }
      }
    } catch (_) {}
  }

  static void _persist() {
    try {
      final file = _storageFile();
      final tmp = File('${file.path}.tmp');
      tmp.writeAsStringSync(jsonEncode(_store), flush: true);
      tmp.renameSync(file.path);
    } catch (_) {}
  }

  static void cacheJson(String key, Map<String, dynamic> data) {
    _ensureLoaded();
    _store['cache_$key'] = jsonEncode(data);
    _persist();
  }

  static Map<String, dynamic>? readCachedJson(String key) {
    _ensureLoaded();
    final raw = _store['cache_$key'];
    if (raw == null || raw.isEmpty) return null;
    try {
      final decoded = jsonDecode(raw);
      if (decoded is Map<String, dynamic>) return decoded;
    } catch (_) {}
    return null;
  }

  static List<Map<String, dynamic>> getOutbox() {
    _ensureLoaded();
    final raw = _store[_outboxKey];
    if (raw == null || raw.isEmpty) return [];
    try {
      final decoded = jsonDecode(raw);
      if (decoded is List) {
        return decoded.whereType<Map<String, dynamic>>().toList();
      }
    } catch (_) {}
    return [];
  }

  static void _saveOutbox(List<Map<String, dynamic>> items) {
    _ensureLoaded();
    _store[_outboxKey] = jsonEncode(items);
    _persist();
    _refreshStatus();
  }

  static void _refreshStatus() {
    _ensureLoaded();
    status.value = status.value.copyWith(
      pendingCount: getOutbox().length,
      lastSyncedAt: _store[_serverTsKey],
    );
  }

  static String _generateMutationId() {
    final now = DateTime.now().microsecondsSinceEpoch;
    final rand = _rng.nextInt(999999).toString().padLeft(6, '0');
    return 's-$now-$rand';
  }

  static Map<String, dynamic> enqueueMutation({
    required String entityType,
    required Map<String, dynamic> payload,
    String operation = 'upsert',
  }) {
    _ensureLoaded();
    final outbox = getOutbox();
    final item = <String, dynamic>{
      'client_mutation_id': _generateMutationId(),
      'entity_type': entityType,
      'operation': operation,
      'payload': payload,
      'base_version_at': _store[_serverTsKey],
      'client_updated_at': DateTime.now().toUtc().toIso8601String(),
    };
    outbox.add(item);
    _saveOutbox(outbox);
    markOffline();
    return item;
  }

  static void markOnline() {
    final wasOffline = !status.value.isOnline;
    status.value = status.value.copyWith(isOnline: true);
    if (wasOffline && getOutbox().isNotEmpty) {
      unawaited(syncNow());
    }
  }

  static void markOffline() {
    status.value = status.value.copyWith(isOnline: false);
  }

  static Future<void> syncNow() async {
    if (_syncing) return;
    final token = _tokenProvider?.call();
    final baseUrl = _baseUrlProvider?.call();
    if (token == null || token.isEmpty || baseUrl == null || baseUrl.isEmpty) {
      return;
    }

    _syncing = true;
    status.value = status.value.copyWith(isSyncing: true);

    final client = HttpClient()..connectionTimeout = const Duration(seconds: 8);
    try {
      // 1. Push queued offline mutations idempotently
      final outbox = getOutbox();
      int conflictsDetected = status.value.conflictCount;

      if (outbox.isNotEmpty) {
        final pushReq = await client.postUrl(Uri.parse('$baseUrl/sync/push'));
        pushReq.headers.set('Accept', 'application/json');
        pushReq.headers.set('Content-Type', 'application/json');
        pushReq.headers.set('Authorization', 'Bearer $token');
        pushReq.add(utf8.encode(jsonEncode({'operations': outbox})));
        final pushRes = await pushReq.close().timeout(const Duration(seconds: 12));

        if (pushRes.statusCode == 200) {
          final body = await pushRes.transform(utf8.decoder).join();
          final decoded = jsonDecode(body);
          if (decoded is Map<String, dynamic> && decoded['data'] is Map<String, dynamic>) {
            final data = decoded['data'] as Map<String, dynamic>;
            final results = (data['results'] as List?)?.whereType<Map<String, dynamic>>().toList() ?? [];
            final doneIds = <String>{};

            for (final r in results) {
              final st = (r['status'] ?? '').toString();
              final cid = (r['client_mutation_id'] ?? '').toString();
              if (st == 'applied' || st == 'duplicate' || st == 'conflict_preserved' || st == 'conflict_merged') {
                doneIds.add(cid);
              }
              if (st == 'conflict_preserved') {
                conflictsDetected++;
              }
            }

            final remaining = outbox
                .where((item) => !doneIds.contains(item['client_mutation_id'].toString()))
                .toList();
            _saveOutbox(remaining);
          }
        }
      }

      // 2. Pull fresh offline bundle
      final pullReq = await client.getUrl(Uri.parse('$baseUrl/sync/pull'));
      pullReq.headers.set('Accept', 'application/json');
      pullReq.headers.set('Authorization', 'Bearer $token');
      final pullRes = await pullReq.close().timeout(const Duration(seconds: 12));

      if (pullRes.statusCode == 200) {
        final body = await pullRes.transform(utf8.decoder).join();
        final decoded = jsonDecode(body);
        if (decoded is Map<String, dynamic> && decoded['data'] is Map<String, dynamic>) {
          final data = decoded['data'] as Map<String, dynamic>;
          final serverTs = (data['server_timestamp'] ?? DateTime.now().toUtc().toIso8601String()).toString();
          _ensureLoaded();
          _store[_serverTsKey] = serverTs;
          _store['cache_student_bundle'] = body;
          _persist();
          status.value = status.value.copyWith(
            isOnline: true,
            conflictCount: conflictsDetected,
            lastSyncedAt: serverTs,
          );
        }
      }
    } catch (_) {
      status.value = status.value.copyWith(isOnline: false);
    } finally {
      client.close(force: true);
      _syncing = false;
      status.value = status.value.copyWith(
        isSyncing: false,
        pendingCount: getOutbox().length,
      );
    }
  }
}
