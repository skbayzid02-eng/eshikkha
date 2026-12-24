import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:flutter/foundation.dart';

import 'http_transport_stub.dart'
    if (dart.library.io) 'http_transport_io.dart'
    if (dart.library.js_interop) 'http_transport_web.dart' as raw_transport;
import 'http_transport_types.dart';

class TeacherOfflineStatus {
  final bool isOnline;
  final bool isSyncing;
  final int pendingCount;
  final int syncedCount;
  final int conflictCount;
  final String? lastSyncedAt;

  const TeacherOfflineStatus({
    this.isOnline = true,
    this.isSyncing = false,
    this.pendingCount = 0,
    this.syncedCount = 0,
    this.conflictCount = 0,
    this.lastSyncedAt,
  });

  TeacherOfflineStatus copyWith({
    bool? isOnline,
    bool? isSyncing,
    int? pendingCount,
    int? syncedCount,
    int? conflictCount,
    String? lastSyncedAt,
  }) {
    return TeacherOfflineStatus(
      isOnline: isOnline ?? this.isOnline,
      isSyncing: isSyncing ?? this.isSyncing,
      pendingCount: pendingCount ?? this.pendingCount,
      syncedCount: syncedCount ?? this.syncedCount,
      conflictCount: conflictCount ?? this.conflictCount,
      lastSyncedAt: lastSyncedAt ?? this.lastSyncedAt,
    );
  }
}

class OfflineSyncManager {
  static const String _outboxKey = 'eshikkha_teacher_offline_outbox_v1';
  static const String _syncedHistoryKey = 'eshikkha_teacher_offline_synced_v1';
  static const String _cacheIndexKey = 'eshikkha_teacher_offline_cache_v1';
  static const String _serverTsKey = 'eshikkha_teacher_server_ts_v1';
  static const String _tokenKey = 'eshikkha_teacher_token';
  static const String _originKey = 'eshikkha_teacher_server_origin';

  static final ValueNotifier<TeacherOfflineStatus> status =
      ValueNotifier<TeacherOfflineStatus>(const TeacherOfflineStatus());

  static Timer? _syncTimer;
  static bool _syncInProgress = false;
  static final Random _rng = Random();

  static void init() {
    _refreshStatusFromDisk();
    startAutoSync();
  }

  static void startAutoSync() {
    _syncTimer?.cancel();
    _syncTimer = Timer.periodic(const Duration(seconds: 8), (_) {
      if (getOutbox().isNotEmpty || !status.value.isOnline) {
        syncNow();
      }
    });
  }

  static void stopAutoSync() {
    _syncTimer?.cancel();
    _syncTimer = null;
  }

  static String _generateMutationId() {
    final now = DateTime.now().microsecondsSinceEpoch;
    final rand = _rng.nextInt(999999).toString().padLeft(6, '0');
    return 't-$now-$rand';
  }

  static String _cacheKeyForUri(Uri uri) => 'cache_${uri.path}?${uri.query}';

  static void cacheGetResponse(Uri uri, String body) {
    try {
      raw_transport.writeLocalValue(_cacheKeyForUri(uri), body);
      final rawIndex = raw_transport.readLocalValue(_cacheIndexKey);
      final keys = rawIndex != null ? (jsonDecode(rawIndex) as List).cast<String>().toSet() : <String>{};
      keys.add(_cacheKeyForUri(uri));
      raw_transport.writeLocalValue(_cacheIndexKey, jsonEncode(keys.toList()));
    } catch (_) {}
  }

  static String? readCachedGetResponse(Uri uri) {
    return raw_transport.readLocalValue(_cacheKeyForUri(uri));
  }

  static void saveLocalJsonList(String key, List<Map<String, dynamic>> list) {
    try {
      raw_transport.writeLocalValue('teacher_local_$key', jsonEncode(list));
    } catch (_) {}
  }

  static List<Map<String, dynamic>>? readLocalJsonList(String key) {
    final raw = raw_transport.readLocalValue('teacher_local_$key');
    if (raw == null || raw.isEmpty) return null;
    try {
      final decoded = jsonDecode(raw);
      if (decoded is List) {
        return decoded.whereType<Map<String, dynamic>>().toList();
      }
    } catch (_) {}
    return null;
  }

  static List<Map<String, dynamic>> getSyncedHistory() {
    final raw = raw_transport.readLocalValue(_syncedHistoryKey);
    if (raw == null || raw.isEmpty) return [];
    try {
      final decoded = jsonDecode(raw);
      if (decoded is List) {
        return decoded.whereType<Map<String, dynamic>>().toList();
      }
    } catch (_) {}
    return [];
  }

  static void _saveSyncedHistory(List<Map<String, dynamic>> items) {
    final trimmed = items.length > 50 ? items.sublist(0, 50) : items;
    raw_transport.writeLocalValue(_syncedHistoryKey, jsonEncode(trimmed));
    _refreshStatusFromDisk();
  }

  static void recordSyncedItem({
    required String entityType,
    required String title,
    String? detail,
  }) {
    final history = getSyncedHistory();
    history.insert(0, {
      'client_mutation_id': _generateMutationId(),
      'entity_type': entityType,
      'title': title,
      'detail': detail ?? '',
      'synced_at': DateTime.now().toIso8601String(),
    });
    _saveSyncedHistory(history);
  }

  static void removeOutboxItem(String clientMutationId) {
    final remaining = getOutbox()
        .where((item) => item['client_mutation_id']?.toString() != clientMutationId)
        .toList();
    _saveOutbox(remaining);
  }

  static String labelForEntityType(String entityType) {
    switch (entityType) {
      case 'attendance_bulk':
        return 'অফলাইন হাজিরা';
      case 'qr_attendance':
        return 'অফলাইন QR হাজিরা';
      case 'homework':
        return 'অফলাইন হোমওয়ার্ক';
      case 'class_report':
        return 'ক্লাস রিপোর্ট / বাতিল রিপোর্ট';
      case 'class_notice':
        return 'ক্লাসভিত্তিক নোটিশ';
      case 'guardian_message':
        return 'অভিভাবক বার্তা';
      case 'syllabus_progress':
        return 'সিলেবাস অগ্রগতি';
      case 'teaching_material':
        return 'শিক্ষা উপকরণ';
      default:
        return entityType;
    }
  }

  static List<Map<String, dynamic>> getOutbox() {
    final raw = raw_transport.readLocalValue(_outboxKey);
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
    raw_transport.writeLocalValue(_outboxKey, jsonEncode(items));
    _refreshStatusFromDisk();
  }

  static void _refreshStatusFromDisk() {
    final outbox = getOutbox();
    final synced = getSyncedHistory();
    final lastTs = raw_transport.readLocalValue(_serverTsKey);
    status.value = status.value.copyWith(
      pendingCount: outbox.length,
      syncedCount: synced.length,
      lastSyncedAt: lastTs,
    );
  }

  static String? mapPathToEntityType(String path) {
    if (path.endsWith('/api/teacher/qr-attendance/scan')) {
      return 'qr_attendance';
    }
    if (path.endsWith('/api/teacher/attendance') ||
        path.endsWith('/api/teacher/class-attendance') ||
        path.endsWith('/api/teacher/gate-attendance')) {
      return 'attendance_bulk';
    }
    if (path.endsWith('/api/teacher/homework')) {
      return 'homework';
    }
    if (path.endsWith('/api/teacher/class-reports')) {
      return 'class_report';
    }
    return null;
  }

  static Map<String, dynamic> normalizePayload(String entityType, Map<String, dynamic> raw) {
    if (entityType == 'attendance_bulk' && raw['records'] == null && raw['attendance'] is List) {
      return {
        'date': raw['date'] ?? DateTime.now().toIso8601String().substring(0, 10),
        'records': raw['attendance'],
      };
    }
    if (entityType == 'attendance_bulk' && raw['records'] == null && raw['student_id'] != null) {
      return {
        'date': raw['date'] ?? DateTime.now().toIso8601String().substring(0, 10),
        'records': [
          {
            'student_id': raw['student_id'],
            'date': raw['date'] ?? DateTime.now().toIso8601String().substring(0, 10),
            'status': raw['status'] ?? 'present',
            'remarks': raw['remarks'],
          }
        ],
      };
    }
    return raw;
  }

  static Map<String, dynamic> enqueueMutation({
    required String entityType,
    required Map<String, dynamic> payload,
    String operation = 'upsert',
    String? title,
    String? detail,
  }) {
    final outbox = getOutbox();
    final item = <String, dynamic>{
      'client_mutation_id': _generateMutationId(),
      'entity_type': entityType,
      'operation': operation,
      'title': title ?? labelForEntityType(entityType),
      'detail': detail ?? '',
      'payload': normalizePayload(entityType, payload),
      'base_version_at': raw_transport.readLocalValue(_serverTsKey),
      'client_updated_at': DateTime.now().toUtc().toIso8601String(),
    };
    outbox.insert(0, item);
    _saveOutbox(outbox);
    return item;
  }

  static Future<HttpResponseData> handleOfflineAwareRequest({
    required String method,
    required Uri uri,
    Map<String, String>? headers,
    String? body,
    Duration timeout = const Duration(seconds: 12),
  }) async {
    final upperMethod = method.toUpperCase();
    final isSyncEndpoint = uri.path.contains('/sync/');
    final isAuthEndpoint = uri.path.endsWith('/login') || uri.path.endsWith('/logout');

    try {
      final response = await raw_transport.sendHttpRequest(
        method: upperMethod,
        uri: uri,
        headers: headers,
        body: body,
        timeout: timeout,
      );

      if (!status.value.isOnline) {
        status.value = status.value.copyWith(isOnline: true);
        if (!isSyncEndpoint && getOutbox().isNotEmpty) {
          unawaited(syncNow());
        }
      }

      if (upperMethod == 'GET' && response.statusCode == 200 && !isSyncEndpoint) {
        cacheGetResponse(uri, response.body);
      }

      return response;
    } catch (e) {
      status.value = status.value.copyWith(isOnline: false);

      if (upperMethod == 'GET' && !isSyncEndpoint && !isAuthEndpoint) {
        final cached = readCachedGetResponse(uri);
        if (cached != null && cached.isNotEmpty) {
          return HttpResponseData(statusCode: 200, body: cached);
        }
      }

      if (upperMethod == 'POST' && !isSyncEndpoint && !isAuthEndpoint) {
        final entityType = mapPathToEntityType(uri.path);
        if (entityType != null) {
          Map<String, dynamic> decodedPayload = {};
          if (body != null && body.isNotEmpty) {
            try {
              final d = jsonDecode(body);
              if (d is Map<String, dynamic>) decodedPayload = d;
            } catch (_) {}
          }
          final queued = enqueueMutation(
            entityType: entityType,
            payload: decodedPayload,
            detail: entityType == 'qr_attendance'
                ? 'QR: ${decodedPayload['qr_data'] ?? ''} • সময়: ${decodedPayload['scanned_time'] ?? ''}'
                : null,
          );
          if (entityType == 'qr_attendance') {
            final scanTime = (decodedPayload['scanned_time'] ?? '').toString();
            final scanDate = (decodedPayload['date'] ?? DateTime.now().toIso8601String().substring(0, 10)).toString();
            return HttpResponseData(
              statusCode: 200,
              body: jsonEncode({
                'success': true,
                'offline_queued': true,
                'client_mutation_id': queued['client_mutation_id'],
                'date': scanDate,
                'time': scanTime,
                'scanned_at': decodedPayload['scanned_at'],
                'attendance_status': decodedPayload['status_override'] == 'late' ? 'late' : 'present',
                'message':
                    'অফলাইনে QR হাজিরা সংরক্ষিত হয়েছে${scanTime.isNotEmpty ? ' ($scanTime)' : ''} — নেট ফিরলেই অটো সিঙ্ক হয়ে স্টুডেন্ট অ্যাপে নোটিফিকেশন যাবে।',
              }),
            );
          }
          return HttpResponseData(
            statusCode: 200,
            body: jsonEncode({
              'success': true,
              'offline_queued': true,
              'client_mutation_id': queued['client_mutation_id'],
              'message': 'অফলাইনে সংরক্ষিত হয়েছে — ইন্টারনেট ফিরলেই স্বয়ংক্রিয়ভাবে সিঙ্ক হবে।',
            }),
          );
        }
      }

      rethrow;
    }
  }

  static Future<void> syncNow() async {
    if (_syncInProgress) return;
    final token = raw_transport.readLocalValue(_tokenKey);
    if (token == null || token.isEmpty) return;

    final origin = raw_transport.readLocalValue(_originKey) ?? raw_transport.defaultServerOrigin();
    _syncInProgress = true;
    status.value = status.value.copyWith(isSyncing: true);

    try {
      final headers = <String, String>{
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'Authorization': 'Bearer $token',
      };

      // 1. Push queued offline mutations idempotently
      final outbox = getOutbox();
      int conflictsDetected = status.value.conflictCount;

      // 1a. Replay queued offline QR attendance scans directly with original scanned_at timestamp
      //     so exact scan time is preserved and Student App receives the push notification.
      final qrItems = outbox.where((i) => i['entity_type'] == 'qr_attendance').toList();
      final standardOutbox = outbox.where((i) => i['entity_type'] != 'qr_attendance').toList();

      if (qrItems.isNotEmpty) {
        final history = getSyncedHistory();
        final remainingQr = <Map<String, dynamic>>[];

        // Replay oldest first to preserve chronological scan order
        for (final item in qrItems.reversed) {
          final payload = item['payload'] is Map<String, dynamic>
              ? Map<String, dynamic>.from(item['payload'] as Map<String, dynamic>)
              : <String, dynamic>{};
          try {
            final qrRes = await raw_transport.sendHttpRequest(
              method: 'POST',
              uri: Uri.parse('$origin/api/teacher/qr-attendance/scan'),
              headers: headers,
              body: jsonEncode(payload),
              timeout: const Duration(seconds: 15),
            );
            if (qrRes.statusCode == 200) {
              history.insert(0, {
                ...item,
                'synced_at': DateTime.now().toIso8601String(),
              });
            } else if (qrRes.statusCode == 404 || qrRes.statusCode == 422 || qrRes.statusCode == 403) {
              // Invalid/forged/non-existent QR code: drop from outbox so it doesn't block future syncs
              history.insert(0, {
                ...item,
                'status': 'rejected',
                'synced_at': DateTime.now().toIso8601String(),
              });
            } else {
              remainingQr.insert(0, item);
            }
          } catch (_) {
            remainingQr.insert(0, item);
          }
        }
        _saveSyncedHistory(history);
        _saveOutbox([...remainingQr, ...standardOutbox]);
      }

      if (standardOutbox.isNotEmpty) {
        final pushRes = await raw_transport.sendHttpRequest(
          method: 'POST',
          uri: Uri.parse('$origin/api/teacher/sync/push'),
          headers: headers,
          body: jsonEncode({'operations': standardOutbox}),
          timeout: const Duration(seconds: 15),
        );

        if (pushRes.statusCode == 200) {
          final decoded = jsonDecode(pushRes.body);
          if (decoded is Map<String, dynamic> && decoded['data'] is Map<String, dynamic>) {
            final data = decoded['data'] as Map<String, dynamic>;
            final results = (data['results'] as List?)?.whereType<Map<String, dynamic>>().toList() ?? [];
            final completedIds = <String>{};

            for (final r in results) {
              final st = (r['status'] ?? '').toString();
              final cid = (r['client_mutation_id'] ?? '').toString();
              if (st == 'applied' || st == 'duplicate' || st == 'conflict_preserved' || st == 'conflict_merged') {
                completedIds.add(cid);
              }
              if (st == 'conflict_preserved') {
                conflictsDetected++;
              }
            }

            final history = getSyncedHistory();
            final remaining = <Map<String, dynamic>>[];
            for (final item in getOutbox()) {
              final cid = item['client_mutation_id']?.toString() ?? '';
              if (completedIds.contains(cid)) {
                history.insert(0, {
                  ...item,
                  'synced_at': DateTime.now().toIso8601String(),
                });
              } else {
                remaining.add(item);
              }
            }
            _saveSyncedHistory(history);
            _saveOutbox(remaining);
          }
        }
      }

      // 2. Pull fresh offline bundle snapshot
      final pullRes = await raw_transport.sendHttpRequest(
        method: 'GET',
        uri: Uri.parse('$origin/api/teacher/sync/pull'),
        headers: headers,
        timeout: const Duration(seconds: 15),
      );

      if (pullRes.statusCode == 200) {
        final decoded = jsonDecode(pullRes.body);
        if (decoded is Map<String, dynamic> && decoded['data'] is Map<String, dynamic>) {
          final data = decoded['data'] as Map<String, dynamic>;
          final serverTs = (data['server_timestamp'] ?? DateTime.now().toUtc().toIso8601String()).toString();
          raw_transport.writeLocalValue(_serverTsKey, serverTs);
          raw_transport.writeLocalValue('eshikkha_teacher_offline_bundle_v1', pullRes.body);
          final openConflicts = (data['open_conflicts_count'] as num?)?.toInt() ?? conflictsDetected;
          status.value = status.value.copyWith(
            isOnline: true,
            conflictCount: openConflicts,
            lastSyncedAt: serverTs,
          );
        }
      }
    } catch (_) {
      status.value = status.value.copyWith(isOnline: false);
    } finally {
      _syncInProgress = false;
      status.value = status.value.copyWith(
        isSyncing: false,
        pendingCount: getOutbox().length,
      );
    }
  }
}
