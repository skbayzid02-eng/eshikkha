import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:flutter/foundation.dart';

import 'http_transport_stub.dart'
    if (dart.library.io) 'http_transport_io.dart'
    if (dart.library.js_interop) 'http_transport_web.dart' as raw_transport;
import 'http_transport_types.dart';
import 'teacher_secure_token_storage.dart';

class TeacherOfflineStatus {
  final bool isOnline;
  final bool hasConfirmedOnline;
  final bool isSyncing;
  final int pendingCount;
  final int failedCount;
  final int syncedCount;
  final int conflictCount;
  final String? lastSyncedAt;

  const TeacherOfflineStatus({
    this.isOnline = false,
    this.hasConfirmedOnline = false,
    this.isSyncing = false,
    this.pendingCount = 0,
    this.failedCount = 0,
    this.syncedCount = 0,
    this.conflictCount = 0,
    this.lastSyncedAt,
  });

  TeacherOfflineStatus copyWith({
    bool? isOnline,
    bool? hasConfirmedOnline,
    bool? isSyncing,
    int? pendingCount,
    int? failedCount,
    int? syncedCount,
    int? conflictCount,
    String? lastSyncedAt,
  }) {
    return TeacherOfflineStatus(
      isOnline: isOnline ?? this.isOnline,
      hasConfirmedOnline: hasConfirmedOnline ?? this.hasConfirmedOnline,
      isSyncing: isSyncing ?? this.isSyncing,
      pendingCount: pendingCount ?? this.pendingCount,
      failedCount: failedCount ?? this.failedCount,
      syncedCount: syncedCount ?? this.syncedCount,
      conflictCount: conflictCount ?? this.conflictCount,
      lastSyncedAt: lastSyncedAt ?? this.lastSyncedAt,
    );
  }
}

class OfflineSyncManager {
  static const int maxPushBatchSize = 50;
  static const String _legacyOutboxKey = 'eshikkha_teacher_offline_outbox_v1';
  static const String _legacySyncedHistoryKey = 'eshikkha_teacher_offline_synced_v1';
  static const String _cacheIndexKey = 'eshikkha_teacher_offline_cache_v1';
  static const String _localListIndexKey = 'eshikkha_teacher_local_lists_v1';
  static const String _serverTsKey = 'eshikkha_teacher_server_ts_v1';
  static const String _activeUserIdKey = 'eshikkha_teacher_active_uid_v1';
  static const String _activeInstitutionIdKey = 'eshikkha_teacher_active_inst_v1';
  static const String _originKey = 'eshikkha_teacher_server_origin';

  static int? _activeUserId;
  static int? _activeInstitutionId;

  static int? get activeUserId => _activeUserId ?? int.tryParse(raw_transport.readLocalValue(_activeUserIdKey) ?? '');
  static int? get activeInstitutionId =>
      _activeInstitutionId ?? int.tryParse(raw_transport.readLocalValue(_activeInstitutionIdKey) ?? '');

  static String get _scopePrefix => 'u${activeUserId ?? 0}_i${activeInstitutionId ?? 0}';
  static String get _outboxKey => 'eshikkha_teacher_outbox_${_scopePrefix}_v2';
  static String get _syncedHistoryKey => 'eshikkha_teacher_synced_${_scopePrefix}_v2';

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

  static const Duration defaultCacheTtl = Duration(hours: 24);

  /// Item 202: Cache keys strictly include active Teacher User ID & Institution ID.
  static String _cacheKeyForUri(Uri uri) => 'cache_${_scopePrefix}_${uri.path}?${uri.query}';

  static void cacheGetResponse(Uri uri, String body, {DateTime? cachedAtOverride}) {
    try {
      final envelope = jsonEncode({
        'cached_at': (cachedAtOverride ?? DateTime.now()).toIso8601String(),
        'body': body,
      });
      raw_transport.writeLocalValue(_cacheKeyForUri(uri), envelope);
      final rawIndex = raw_transport.readLocalValue(_cacheIndexKey);
      final keys = rawIndex != null ? (jsonDecode(rawIndex) as List).cast<String>().toSet() : <String>{};
      keys.add(_cacheKeyForUri(uri));
      raw_transport.writeLocalValue(_cacheIndexKey, jsonEncode(keys.toList()));
    } catch (_) {}
  }

  /// Reads cached GET response only if it has NOT expired beyond [maxAge] (default 24h),
  /// tagging JSON payloads with `offline_cached: true` and `cached_at`.
  static String? readCachedGetResponse(Uri uri, {Duration? maxAge}) {
    final key = _cacheKeyForUri(uri);
    final raw = raw_transport.readLocalValue(key);
    if (raw == null || raw.isEmpty) return null;

    final ttl = maxAge ?? defaultCacheTtl;
    String body = raw;
    String? cachedAtIso;

    try {
      final parsed = jsonDecode(raw);
      if (parsed is Map<String, dynamic> && parsed.containsKey('body') && parsed.containsKey('cached_at')) {
        cachedAtIso = parsed['cached_at']?.toString();
        body = (parsed['body'] ?? '').toString();
        final cachedAt = cachedAtIso != null ? DateTime.tryParse(cachedAtIso) : null;
        if (cachedAt != null && DateTime.now().difference(cachedAt) > ttl) {
          raw_transport.removeLocalValue(key);
          return null;
        }
      }
    } catch (_) {}

    if (body.isEmpty) return null;
    try {
      final decodedBody = jsonDecode(body);
      if (decodedBody is Map<String, dynamic>) {
        decodedBody['offline_cached'] = true;
        if (cachedAtIso != null) {
          decodedBody['cached_at'] = cachedAtIso;
        }
        return jsonEncode(decodedBody);
      }
    } catch (_) {}
    return body;
  }

  /// Items 199 & 206: Safely wipe ALL cached GET responses (chat, students, profile),
  /// local lists, offline bundle, outbox, and synced history on Logout.
  static void clearUserDataOnLogout() {
    try {
      final rawIndex = raw_transport.readLocalValue(_cacheIndexKey);
      if (rawIndex != null && rawIndex.isNotEmpty) {
        final keys = (jsonDecode(rawIndex) as List).cast<String>();
        for (final key in keys) {
          raw_transport.removeLocalValue(key);
        }
      }
    } catch (_) {}
    try {
      final rawLocalIndex = raw_transport.readLocalValue(_localListIndexKey);
      if (rawLocalIndex != null && rawLocalIndex.isNotEmpty) {
        final keys = (jsonDecode(rawLocalIndex) as List).cast<String>();
        for (final key in keys) {
          raw_transport.removeLocalValue(key);
        }
      }
    } catch (_) {}
    raw_transport.removeLocalValue(_cacheIndexKey);
    raw_transport.removeLocalValue(_localListIndexKey);
    raw_transport.removeLocalValue(_outboxKey);
    raw_transport.removeLocalValue(_syncedHistoryKey);
    raw_transport.removeLocalValue(_legacyOutboxKey);
    raw_transport.removeLocalValue(_legacySyncedHistoryKey);
    raw_transport.removeLocalValue('eshikkha_teacher_offline_bundle_v1');
    raw_transport.removeLocalValue(_serverTsKey);
    raw_transport.removeLocalValue(_activeUserIdKey);
    raw_transport.removeLocalValue(_activeInstitutionIdKey);
    _activeUserId = null;
    _activeInstitutionId = null;
    status.value = const TeacherOfflineStatus(
      isOnline: false,
      hasConfirmedOnline: false,
      isSyncing: false,
      pendingCount: 0,
      failedCount: 0,
      syncedCount: 0,
      conflictCount: 0,
      lastSyncedAt: null,
    );
  }

  /// Items 198, 200, 201: Isolate offline cache, outbox, and synced history by Teacher ID & Institution ID.
  static void switchActiveTeacher(int teacherUserId, {int? institutionId}) {
    final prevUid = activeUserId;
    final prevInst = activeInstitutionId;
    final changedUser = prevUid != null && prevUid != teacherUserId;
    final changedInst = institutionId != null && prevInst != null && prevInst != institutionId;
    if (changedUser || changedInst) {
      clearUserDataOnLogout();
    }
    _activeUserId = teacherUserId;
    raw_transport.writeLocalValue(_activeUserIdKey, '$teacherUserId');
    if (institutionId != null) {
      _activeInstitutionId = institutionId;
      raw_transport.writeLocalValue(_activeInstitutionIdKey, '$institutionId');
    }
    _refreshStatusFromDisk();
  }

  static void saveLocalJsonList(String key, List<Map<String, dynamic>> list) {
    try {
      final scopedKey = 'teacher_local_${_scopePrefix}_$key';
      raw_transport.writeLocalValue(scopedKey, jsonEncode(list));
      final rawIndex = raw_transport.readLocalValue(_localListIndexKey);
      final keys = rawIndex != null ? (jsonDecode(rawIndex) as List).cast<String>().toSet() : <String>{};
      keys.add(scopedKey);
      raw_transport.writeLocalValue(_localListIndexKey, jsonEncode(keys.toList()));
    } catch (_) {}
  }

  static List<Map<String, dynamic>>? readLocalJsonList(String key) {
    final scopedKey = 'teacher_local_${_scopePrefix}_$key';
    final raw = raw_transport.readLocalValue(scopedKey);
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
      case 'notice':
        return 'ক্লাসভিত্তিক নোটিশ';
      case 'guardian_message':
        return 'অভিভাবক বার্তা';
      case 'syllabus_progress':
        return 'সিলেবাস অগ্রগতি';
      case 'teaching_material':
        return 'শিক্ষা উপকরণ';
      case 'teacher_attendance':
        return 'শিক্ষকের নিজস্ব হাজিরা';
      case 'chat_message':
        return 'ইন-অ্যাপ চ্যাট বার্তা';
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
    final failed = outbox.where((m) => (m['sync_status'] ?? '') == 'failed').length;
    final lastTs = raw_transport.readLocalValue(_serverTsKey);
    status.value = status.value.copyWith(
      pendingCount: outbox.length,
      failedCount: failed,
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
    if (path.endsWith('/api/teacher/homework') ||
        RegExp(r'/api/teacher/homework/\d+$').hasMatch(path)) {
      return 'homework';
    }
    if (path.endsWith('/api/teacher/class-reports') ||
        RegExp(r'/api/teacher/class-reports/\d+$').hasMatch(path)) {
      return 'class_report';
    }
    if (path.endsWith('/api/teacher/guardian-messages')) {
      return 'guardian_message';
    }
    if (path.endsWith('/api/teacher/notices') ||
        RegExp(r'/api/teacher/notices/\d+$').hasMatch(path)) {
      return 'notice';
    }
    if (path.endsWith('/api/teacher/materials') ||
        RegExp(r'/api/teacher/materials/\d+$').hasMatch(path)) {
      return 'teaching_material';
    }
    if (path.endsWith('/api/teacher/syllabus-chapters') ||
        RegExp(r'/api/teacher/syllabus-chapters/\d+$').hasMatch(path)) {
      return 'syllabus_progress';
    }
    if (path.endsWith('/api/teacher/my-attendance/check-in') ||
        path.endsWith('/api/teacher/my-attendance/check-out')) {
      return 'teacher_attendance';
    }
    if (path.endsWith('/api/teacher/chat/messages')) {
      return 'chat_message';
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
    final normalized = normalizePayload(entityType, payload);
    final payloadJson = jsonEncode(normalized);
    final nowUtc = DateTime.now().toUtc();

    // 195: Deduplicate identical rapid mutation already queued within 3 seconds
    for (final existing in outbox) {
      if (existing['entity_type'] == entityType &&
          existing['operation'] == operation &&
          jsonEncode(existing['payload']) == payloadJson) {
        final ts = DateTime.tryParse((existing['client_updated_at'] ?? '').toString());
        if (ts != null && nowUtc.difference(ts).inSeconds.abs() <= 3) {
          return existing;
        }
      }
    }

    final item = <String, dynamic>{
      'client_mutation_id': _generateMutationId(),
      'owner_user_id': activeUserId,
      'owner_institution_id': activeInstitutionId,
      'entity_type': entityType,
      'operation': operation,
      'sync_status': 'pending',
      'title': title ?? labelForEntityType(entityType),
      'detail': detail ?? '',
      'payload': normalized,
      'base_version_at': raw_transport.readLocalValue(_serverTsKey),
      'client_updated_at': nowUtc.toIso8601String(),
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

      if (!status.value.isOnline || !status.value.hasConfirmedOnline) {
        status.value = status.value.copyWith(isOnline: true, hasConfirmedOnline: true);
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

      if ((upperMethod == 'POST' || upperMethod == 'PUT' || upperMethod == 'DELETE') &&
          !isSyncEndpoint &&
          !isAuthEndpoint) {
        final entityType = mapPathToEntityType(uri.path);
        if (entityType != null) {
          Map<String, dynamic> decodedPayload = {};
          if (body != null && body.isNotEmpty) {
            try {
              final d = jsonDecode(body);
              if (d is Map<String, dynamic>) decodedPayload = d;
            } catch (_) {}
          }
          final idMatch = RegExp(r'/(\d+)$').firstMatch(uri.path);
          if ((upperMethod == 'PUT' || upperMethod == 'DELETE') && idMatch != null) {
            decodedPayload['id'] = int.tryParse(idMatch.group(1)!) ?? decodedPayload['id'];
          }
          final op = upperMethod == 'DELETE'
              ? 'delete'
              : (upperMethod == 'PUT' ? 'update' : 'upsert');
          final queued = enqueueMutation(
            entityType: entityType,
            operation: op,
            payload: decodedPayload,
            detail: entityType == 'qr_attendance'
                ? 'QR: ${decodedPayload['qr_data'] ?? ''} • সময়: ${decodedPayload['scanned_time'] ?? ''}'
                : (upperMethod == 'PUT'
                    ? 'অফলাইন সম্পাদনা (Edit Pending Sync)'
                    : (upperMethod == 'DELETE' ? 'অফলাইন মুছে ফেলা (Delete Pending Sync)' : null)),
          );
          if (entityType == 'qr_attendance') {
            final scanTime = (decodedPayload['scanned_time'] ?? '').toString();
            final scanDate = (decodedPayload['date'] ?? DateTime.now().toIso8601String().substring(0, 10)).toString();
            return HttpResponseData(
              statusCode: 202,
              body: jsonEncode({
                'success': false,
                'offline_queued': true,
                'server_verified': false,
                'verification_status': 'offline_queued',
                'client_mutation_id': queued['client_mutation_id'],
                'date': scanDate,
                'time': scanTime,
                'scanned_at': decodedPayload['scanned_at'],
                'attendance_status': 'pending_sync',
                'message':
                    'অফলাইন Pending Sync: QR স্ক্যান কিউতে সংরক্ষিত হয়েছে${scanTime.isNotEmpty ? ' ($scanTime)' : ''} — ইন্টারনেট ফিরলে সার্ভার যাচাই করে নিশ্চিত করবে।',
              }),
            );
          }
          return HttpResponseData(
            statusCode: 202,
            body: jsonEncode({
              'success': true,
              'offline_queued': true,
              'sync_status': 'pending',
              'client_mutation_id': queued['client_mutation_id'],
              'message': 'অফলাইনে Pending Sync হিসেবে সংরক্ষিত হয়েছে — ইন্টারনেট ফিরলেই স্বয়ংক্রিয়ভাবে সিঙ্ক হবে।',
            }),
          );
        }
      }

      rethrow;
    }
  }

  static Future<void> syncNow() async {
    if (_syncInProgress) return;
    // Item 204: Strictly read token from encrypted TeacherSecureTokenStorage (never plaintext)
    final token = TeacherSecureTokenStorage.readToken();
    if (token == null || token.isEmpty) return;

    final currentUid = activeUserId;
    final currentInst = activeInstitutionId;

    final origin = raw_transport.readLocalValue(_originKey) ?? raw_transport.defaultServerOrigin();
    _syncInProgress = true;
    status.value = status.value.copyWith(isSyncing: true);

    try {
      final headers = <String, String>{
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'Authorization': 'Bearer $token',
      };

      // Item 201: Strictly prevent syncing any pending item that belongs to another Teacher or Institution
      final outbox = getOutbox().where((item) {
        final itemUid = item['owner_user_id'] is int
            ? item['owner_user_id'] as int
            : int.tryParse('${item['owner_user_id']}');
        final itemInst = item['owner_institution_id'] is int
            ? item['owner_institution_id'] as int
            : int.tryParse('${item['owner_institution_id']}');
        if (currentUid != null && itemUid != null && itemUid != currentUid) {
          return false;
        }
        if (currentInst != null && itemInst != null && itemInst != currentInst) {
          return false;
        }
        return true;
      }).toList();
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
        // Chunk operations into batches of maxPushBatchSize (50 <= backend max 100), oldest-first
        final chronological = standardOutbox.reversed.toList();
        for (int offset = 0; offset < chronological.length; offset += maxPushBatchSize) {
          final end = (offset + maxPushBatchSize > chronological.length)
              ? chronological.length
              : offset + maxPushBatchSize;
          final batch = chronological.sublist(offset, end);

          final pushRes = await raw_transport.sendHttpRequest(
            method: 'POST',
            uri: Uri.parse('$origin/api/teacher/sync/push'),
            headers: headers,
            body: jsonEncode({'operations': batch}),
            timeout: const Duration(seconds: 20),
          );

          if (pushRes.statusCode == 200) {
            final decoded = jsonDecode(pushRes.body);
            if (decoded is Map<String, dynamic> && decoded['data'] is Map<String, dynamic>) {
              final data = decoded['data'] as Map<String, dynamic>;
              final results = (data['results'] as List?)?.whereType<Map<String, dynamic>>().toList() ?? [];
              final completedIds = <String>{};
              final failedMessages = <String, String>{};

              for (final r in results) {
                final st = (r['status'] ?? '').toString();
                final cid = (r['client_mutation_id'] ?? '').toString();
                if (st == 'applied' || st == 'duplicate' || st == 'conflict_preserved' || st == 'conflict_merged') {
                  completedIds.add(cid);
                } else if (st == 'failed') {
                  failedMessages[cid] = (r['message'] ?? 'সিঙ্ক ব্যর্থ হয়েছে।').toString();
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
                    'sync_status': 'synced',
                    'synced_at': DateTime.now().toIso8601String(),
                  });
                } else if (failedMessages.containsKey(cid)) {
                  remaining.add({
                    ...item,
                    'sync_status': 'failed',
                    'last_error': failedMessages[cid],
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
