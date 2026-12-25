import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:flutter/foundation.dart';

import 'secure_token_storage.dart';

class StudentOfflineStatus {
  final bool isOnline;
  final bool isSyncing;
  final int pendingCount;
  final int failedCount;
  final int syncedCount;
  final int conflictCount;
  final int cachedModulesCount;
  final String? lastSyncedAt;
  final String? lastSyncError;

  const StudentOfflineStatus({
    this.isOnline = true,
    this.isSyncing = false,
    this.pendingCount = 0,
    this.failedCount = 0,
    this.syncedCount = 0,
    this.conflictCount = 0,
    this.cachedModulesCount = 0,
    this.lastSyncedAt,
    this.lastSyncError,
  });

  StudentOfflineStatus copyWith({
    bool? isOnline,
    bool? isSyncing,
    int? pendingCount,
    int? failedCount,
    int? syncedCount,
    int? conflictCount,
    int? cachedModulesCount,
    String? lastSyncedAt,
    String? lastSyncError,
    bool clearLastSyncError = false,
  }) {
    return StudentOfflineStatus(
      isOnline: isOnline ?? this.isOnline,
      isSyncing: isSyncing ?? this.isSyncing,
      pendingCount: pendingCount ?? this.pendingCount,
      failedCount: failedCount ?? this.failedCount,
      syncedCount: syncedCount ?? this.syncedCount,
      conflictCount: conflictCount ?? this.conflictCount,
      cachedModulesCount: cachedModulesCount ?? this.cachedModulesCount,
      lastSyncedAt: lastSyncedAt ?? this.lastSyncedAt,
      lastSyncError: clearLastSyncError ? null : (lastSyncError ?? this.lastSyncError),
    );
  }
}

class StudentOfflineSyncManager {
  static const String _outboxKey = 'student_offline_outbox_v1';
  static const String _syncedHistoryKey = 'student_offline_synced_v1';
  static const String _cacheMetaKey = 'student_offline_cache_meta_v1';
  static const String _serverTsKey = 'student_server_ts_v1';
  static const Duration defaultCacheTtl = Duration(hours: 24);
  static const Set<String> _preservedKeysOnLogout = {
    'cache_app_language_pref_v1',
    'cache_app_notification_permission_v1',
  };
  static const Set<String> _serverSupportedEntityTypes = {
    'homework_submission',
    'student_leave',
    'student_notification_read',
    'notice_read',
    'study_progress_update',
    'exam_prep_update',
  };

  static final ValueNotifier<StudentOfflineStatus> status =
      ValueNotifier<StudentOfflineStatus>(const StudentOfflineStatus());

  static final Map<String, String> _store = {};
  static final Map<String, String> _webDownloads = {};
  static bool _loaded = false;
  static Timer? _timer;
  static Timer? _connectivityTimer;
  static bool _syncing = false;
  static bool _resyncRequested = false;
  static bool _checkingConnectivity = false;
  static int _mutationSeq = 0;
  static final Random _rng = Random();

  @visibleForTesting
  static Future<bool> Function()? connectivityCheckerOverride;

  static String? Function()? _tokenProvider;
  static String Function()? _baseUrlProvider;
  static int? Function()? _studentIdProvider;

  static void init({
    required String? Function() tokenProvider,
    required String Function() baseUrlProvider,
    int? Function()? studentIdProvider,
  }) {
    _tokenProvider = tokenProvider;
    _baseUrlProvider = baseUrlProvider;
    _studentIdProvider = studentIdProvider;
    _ensureLoaded();
    purgeExpiredCaches();
    _refreshStatus();
    unawaited(refreshConnectivity());
    startAutoSync();
  }

  static void startAutoSync() {
    _timer?.cancel();
    _timer = Timer.periodic(const Duration(seconds: 20), (_) {
      if (getOutbox().isNotEmpty || !status.value.isOnline) {
        syncNow();
      }
    });
    _connectivityTimer?.cancel();
    _connectivityTimer = Timer.periodic(const Duration(seconds: 5), (_) {
      unawaited(refreshConnectivity());
    });
  }

  static void stopAutoSync() {
    _timer?.cancel();
    _timer = null;
    _connectivityTimer?.cancel();
    _connectivityTimer = null;
  }

  static Future<bool> checkInternetConnection() async {
    if (connectivityCheckerOverride != null) {
      return connectivityCheckerOverride!();
    }
    if (kIsWeb || Platform.environment.containsKey('FLUTTER_TEST')) {
      return true;
    }
    for (final host in const ['google.com', 'cloudflare.com']) {
      try {
        final result = await InternetAddress.lookup(host).timeout(const Duration(seconds: 3));
        if (result.isNotEmpty && result.first.rawAddress.isNotEmpty) {
          return true;
        }
      } catch (_) {}
    }
    return false;
  }

  static Future<bool> refreshConnectivity() async {
    if (_checkingConnectivity) return status.value.isOnline;
    _checkingConnectivity = true;
    try {
      final hasInternet = await checkInternetConnection();
      final wasOffline = !status.value.isOnline;
      if (status.value.isOnline != hasInternet) {
        status.value = status.value.copyWith(isOnline: hasInternet);
      }
      if (hasInternet && wasOffline && getOutbox().isNotEmpty) {
        unawaited(syncNow());
      }
      return hasInternet;
    } finally {
      _checkingConnectivity = false;
    }
  }

  static Directory? offlineRootDir() {
    if (kIsWeb) return null;
    if (Platform.isAndroid) {
      try {
        final filesDir = Directory(
          '${Directory.systemTemp.parent.path}${Platform.pathSeparator}files${Platform.pathSeparator}eshikkha_student_offline',
        );
        if (!filesDir.existsSync()) {
          filesDir.createSync(recursive: true);
        }
        // Migrate legacy cache store if present
        final newStore = File('${filesDir.path}${Platform.pathSeparator}store.json');
        if (!newStore.existsSync()) {
          final oldStore = File(
            '${Directory.systemTemp.path}${Platform.pathSeparator}eshikkha_student_offline${Platform.pathSeparator}store.json',
          );
          if (oldStore.existsSync()) {
            oldStore.copySync(newStore.path);
          }
        }
        return filesDir;
      } catch (_) {}
    }
    final dir = Directory('${Directory.systemTemp.path}${Platform.pathSeparator}eshikkha_student_offline');
    if (!dir.existsSync()) {
      dir.createSync(recursive: true);
    }
    return dir;
  }

  static Directory? downloadsDir() {
    if (kIsWeb) return null;
    final root = offlineRootDir();
    if (root == null) return null;
    final dir = Directory('${root.path}${Platform.pathSeparator}downloads');
    if (!dir.existsSync()) {
      dir.createSync(recursive: true);
    }
    return dir;
  }

  static File? _storageFile() {
    if (kIsWeb) return null;
    final root = offlineRootDir();
    if (root == null) return null;
    return File('${root.path}${Platform.pathSeparator}store.json');
  }

  static String _sanitizeFileId(String id) {
    final cleaned = id.replaceAll(RegExp(r'[^A-Za-z0-9_\-]'), '_');
    return cleaned.isEmpty ? 'file' : cleaned;
  }

  static bool hasDownloadedFile(String id) {
    final safeId = _sanitizeFileId(id);
    if (kIsWeb) {
      return _webDownloads.containsKey(safeId);
    }
    try {
      final dir = downloadsDir();
      if (dir == null) return _webDownloads.containsKey(safeId);
      return File('${dir.path}${Platform.pathSeparator}$safeId.txt').existsSync();
    } catch (_) {
      return _webDownloads.containsKey(safeId);
    }
  }

  static Future<void> saveDownloadedFile(String id, String content) async {
    final safeId = _sanitizeFileId(id);
    _webDownloads[safeId] = content;
    if (kIsWeb) return;
    try {
      final dir = downloadsDir();
      if (dir == null) return;
      final file = File('${dir.path}${Platform.pathSeparator}$safeId.txt');
      await file.writeAsString(content, flush: true);
    } catch (_) {}
  }

  static String? readDownloadedFile(String id) {
    final safeId = _sanitizeFileId(id);
    if (kIsWeb) return _webDownloads[safeId];
    try {
      final dir = downloadsDir();
      if (dir != null) {
        final file = File('${dir.path}${Platform.pathSeparator}$safeId.txt');
        if (file.existsSync()) {
          return file.readAsStringSync();
        }
      }
    } catch (_) {}
    return _webDownloads[safeId];
  }

  static void deleteDownloadedFile(String id) {
    final safeId = _sanitizeFileId(id);
    _webDownloads.remove(safeId);
    if (kIsWeb) return;
    try {
      final dir = downloadsDir();
      if (dir == null) return;
      final file = File('${dir.path}${Platform.pathSeparator}$safeId.txt');
      if (file.existsSync()) {
        file.deleteSync();
      }
    } catch (_) {}
  }

  static void _ensureLoaded() {
    if (_loaded) return;
    _loaded = true;
    if (kIsWeb) return;
    try {
      final file = _storageFile();
      if (file != null && file.existsSync()) {
        final raw = file.readAsStringSync().trim();
        if (raw.isEmpty) return;
        final isEncrypted = raw.startsWith('encv2:');
        final plain = isEncrypted
            ? SecureTokenStorage.decryptPayload(raw)
            : raw;
        if (plain == null || plain.isEmpty) return;
        final decoded = jsonDecode(plain);
        if (decoded is Map) {
          decoded.forEach((k, v) {
            if (k is String && v is String) {
              _store[k] = v;
            }
          });
        }
        // Automatically migrate legacy plaintext store.json to encrypted encv2 format
        if (!isEncrypted) {
          _persist();
        }
      }
    } catch (_) {}
  }

  static void _persist() {
    if (kIsWeb) return;
    try {
      final file = _storageFile();
      if (file == null) return;
      final tmp = File('${file.path}.tmp');
      final encrypted = SecureTokenStorage.encryptPayload(jsonEncode(_store));
      tmp.writeAsStringSync(encrypted, flush: true);
      tmp.renameSync(file.path);
    } catch (_) {}
  }

  static String? readString(String key) {
    _ensureLoaded();
    return _store[key];
  }

  static void writeString(String key, String value) {
    _ensureLoaded();
    _store[key] = value;
    _persist();
  }

  static void removeString(String key) {
    _ensureLoaded();
    if (_store.remove(key) != null) {
      _persist();
    }
  }

  static Map<String, dynamic> getCacheMetadata() {
    _ensureLoaded();
    final raw = _store[_cacheMetaKey];
    if (raw == null || raw.isEmpty) return {};
    try {
      final decoded = jsonDecode(raw);
      if (decoded is Map<String, dynamic>) return decoded;
    } catch (_) {}
    return {};
  }

  static void _recordCacheMeta(
    String key,
    String? label,
    int itemCount, {
    Duration? ttl,
    bool permanent = false,
    DateTime? updatedAtOverride,
  }) {
    final now = updatedAtOverride ?? DateTime.now();
    final effectiveTtl = permanent ? null : (ttl ?? defaultCacheTtl);
    final meta = getCacheMetadata();
    meta[key] = {
      'key': key,
      'label': label ?? _labelForCacheKey(key),
      'updated_at': now.toIso8601String(),
      'expires_at': effectiveTtl != null ? now.add(effectiveTtl).toIso8601String() : null,
      'permanent': permanent,
      'item_count': itemCount,
    };
    _store[_cacheMetaKey] = jsonEncode(meta);
  }

  /// Build a strictly student-scoped cache key so multiple children never collide.
  static String scopedCacheKey(String module, int studentId, {bool isGuardian = false}) {
    return '${module}_${isGuardian ? 'g' : 's'}_$studentId';
  }

  /// Check whether a cached entry has expired beyond its TTL.
  static bool isCacheExpired(String key, {Duration? maxAge}) {
    _ensureLoaded();
    final meta = getCacheMetadata();
    final entry = meta[key];
    if (entry is! Map) return false;
    if (entry['permanent'] == true) return false;

    final now = DateTime.now();
    if (maxAge != null) {
      final updatedRaw = entry['updated_at']?.toString();
      final updatedAt = updatedRaw != null ? DateTime.tryParse(updatedRaw) : null;
      if (updatedAt != null && now.difference(updatedAt) > maxAge) {
        return true;
      }
    }

    final expiresRaw = entry['expires_at']?.toString();
    if (expiresRaw != null && expiresRaw.isNotEmpty) {
      final expiresAt = DateTime.tryParse(expiresRaw);
      if (expiresAt != null && now.isAfter(expiresAt)) {
        return true;
      }
    }
    return false;
  }

  /// Remove a single cached entry and its metadata.
  static void evictCache(String key) {
    _ensureLoaded();
    _store.remove('cache_$key');
    final meta = getCacheMetadata();
    if (meta.remove(key) != null) {
      _store[_cacheMetaKey] = jsonEncode(meta);
    }
    _persist();
    _refreshStatus();
  }

  /// Evict all expired cache entries to prevent stale data from being displayed.
  static int purgeExpiredCaches() {
    _ensureLoaded();
    final meta = getCacheMetadata();
    final expiredKeys = <String>[];
    for (final key in meta.keys) {
      if (isCacheExpired(key)) {
        expiredKeys.add(key);
      }
    }
    if (expiredKeys.isEmpty) return 0;
    for (final key in expiredKeys) {
      _store.remove('cache_$key');
      meta.remove(key);
    }
    _store[_cacheMetaKey] = jsonEncode(meta);
    _persist();
    _refreshStatus();
    return expiredKeys.length;
  }

  /// Clear all cached modules belonging to a specific student ID.
  static void clearStudentCache(int studentId) {
    _ensureLoaded();
    final suffix = '_$studentId';
    final keysToRemove = _store.keys
        .where((k) => k.startsWith('cache_') && k.endsWith(suffix))
        .toList();
    final meta = getCacheMetadata();
    for (final storeKey in keysToRemove) {
      _store.remove(storeKey);
      meta.remove(storeKey.substring('cache_'.length));
    }
    _store[_cacheMetaKey] = jsonEncode(meta);
    _persist();
    _refreshStatus();
  }

  /// Safely clear all user/student caches, outbox, and sync history on Logout,
  /// preserving non-sensitive app preferences (e.g., language, server URL).
  static void clearUserDataOnLogout() {
    _ensureLoaded();
    final keysToRemove = _store.keys.where((k) {
      if (_preservedKeysOnLogout.contains(k)) return false;
      return k.startsWith('cache_') ||
          k == _outboxKey ||
          k == _syncedHistoryKey ||
          k == _cacheMetaKey ||
          k == _serverTsKey;
    }).toList();
    for (final k in keysToRemove) {
      _store.remove(k);
    }
    // Keep only permanent preference metadata if any
    final preservedMeta = <String, dynamic>{};
    for (final preservedStoreKey in _preservedKeysOnLogout) {
      if (_store.containsKey(preservedStoreKey)) {
        final shortKey = preservedStoreKey.substring('cache_'.length);
        preservedMeta[shortKey] = {
          'key': shortKey,
          'label': _labelForCacheKey(shortKey),
          'updated_at': DateTime.now().toIso8601String(),
          'expires_at': null,
          'permanent': true,
          'item_count': 1,
        };
      }
    }
    if (preservedMeta.isNotEmpty) {
      _store[_cacheMetaKey] = jsonEncode(preservedMeta);
    }
    _webDownloads.clear();
    _persist();
    status.value = StudentOfflineStatus(
      isOnline: status.value.isOnline,
      isSyncing: false,
      pendingCount: 0,
      failedCount: 0,
      syncedCount: 0,
      conflictCount: 0,
      cachedModulesCount: preservedMeta.length,
      lastSyncedAt: null,
      lastSyncError: null,
    );
  }

  static String _labelForCacheKey(String key) {
    if (key.startsWith('portal_data')) return 'শিক্ষার্থী ড্যাশবোর্ড ও রুটিন';
    if (key.startsWith('class_reports')) return 'দৈনিক ক্লাস রিপোর্ট';
    if (key.startsWith('class_notices')) return 'শ্রেণির নোটিশ';
    if (key.startsWith('exam_prep')) return 'পরীক্ষার সিলেবাস ও প্রস্তুতি';
    if (key.startsWith('study_progress')) return 'পড়াশোনার অগ্রগতি';
    if (key.startsWith('teachers_info')) return 'শিক্ষক পরিচিতি';
    if (key.startsWith('class_discussion')) return 'ক্লাস আলোচনা';
    if (key.startsWith('download_center')) return 'ডাউনলোড সেন্টার তালিকা';
    if (key.startsWith('guardian_notifications')) return 'অভিভাবক নোটিফিকেশন';
    if (key.startsWith('profile_hub')) return 'শিক্ষার্থীর প্রোফাইল';
    if (key.startsWith('textbooks')) return 'পাঠ্যবই তালিকা';
    if (key.startsWith('student_bundle')) return 'সার্ভার অফলাইন ব্যাকআপ';
    return key;
  }

  static void cacheJson(
    String key,
    Map<String, dynamic> data, {
    String? label,
    int? itemCount,
    Duration? ttl,
    bool permanent = false,
    DateTime? updatedAtOverride,
  }) {
    _ensureLoaded();
    _store['cache_$key'] = jsonEncode(data);
    _recordCacheMeta(
      key,
      label,
      itemCount ?? data.length,
      ttl: ttl,
      permanent: permanent,
      updatedAtOverride: updatedAtOverride,
    );
    _persist();
    _refreshStatus();
  }

  static Map<String, dynamic>? readCachedJson(
    String key, {
    Duration? maxAge,
    bool allowExpired = false,
  }) {
    _ensureLoaded();
    if (!allowExpired && isCacheExpired(key, maxAge: maxAge)) {
      evictCache(key);
      return null;
    }
    final raw = _store['cache_$key'];
    if (raw == null || raw.isEmpty) return null;
    try {
      final decoded = jsonDecode(raw);
      if (decoded is Map<String, dynamic>) return decoded;
    } catch (_) {}
    return null;
  }

  static void cacheList(
    String key,
    List<Map<String, dynamic>> items, {
    String? label,
    Duration? ttl,
  }) {
    cacheJson(key, {'items': items}, label: label, itemCount: items.length, ttl: ttl);
  }

  static List<Map<String, dynamic>>? readCachedList(
    String key, {
    Duration? maxAge,
    bool allowExpired = false,
  }) {
    final data = readCachedJson(key, maxAge: maxAge, allowExpired: allowExpired);
    if (data == null) return null;
    final raw = data['items'];
    if (raw is List) {
      return raw.whereType<Map<String, dynamic>>().toList();
    }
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

  static List<Map<String, dynamic>> getSyncedHistory() {
    _ensureLoaded();
    final raw = _store[_syncedHistoryKey];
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

  static void _saveSyncedHistory(List<Map<String, dynamic>> items) {
    _ensureLoaded();
    final trimmed = items.length > 50 ? items.sublist(0, 50) : items;
    _store[_syncedHistoryKey] = jsonEncode(trimmed);
    _persist();
    _refreshStatus();
  }

  static void recordSyncedMutation({
    required String entityType,
    required String title,
    String? detail,
    Map<String, dynamic>? payload,
    String syncStatus = 'synced',
  }) {
    _ensureLoaded();
    final history = getSyncedHistory();
    history.insert(0, {
      'client_mutation_id': _generateMutationId(),
      'entity_type': entityType,
      'title': title,
      'detail': detail ?? '',
      'payload': payload ?? const {},
      'status': syncStatus,
      'synced_at': DateTime.now().toIso8601String(),
    });
    _store[_serverTsKey] = DateTime.now().toIso8601String();
    _saveSyncedHistory(history);
  }

  static void removeOutboxItem(String clientMutationId) {
    final remaining = getOutbox()
        .where((item) => item['client_mutation_id']?.toString() != clientMutationId)
        .toList();
    _saveOutbox(remaining);
  }

  static void clearSyncedHistory() {
    _saveSyncedHistory([]);
  }

  static void _refreshStatus() {
    _ensureLoaded();
    final outbox = getOutbox();
    final failed = outbox.where((i) => i['status']?.toString() == 'failed').length;
    final pending = outbox.length - failed;
    status.value = status.value.copyWith(
      pendingCount: pending,
      failedCount: failed,
      syncedCount: getSyncedHistory().length,
      cachedModulesCount: getCacheMetadata().length,
      lastSyncedAt: _store[_serverTsKey],
    );
  }

  static String _generateMutationId() {
    _mutationSeq++;
    final now = DateTime.now().microsecondsSinceEpoch;
    final rand = _rng.nextInt(999999).toString().padLeft(6, '0');
    return 's-$now-$_mutationSeq-$rand';
  }

  static String labelForEntityType(String entityType) {
    switch (entityType) {
      case 'homework_submission':
        return 'হোমওয়ার্ক জমা';
      case 'student_leave':
        return 'ছুটির আবেদন';
      case 'class_discussion_post':
        return 'ক্লাস আলোচনা পোস্ট';
      case 'class_discussion_reply':
        return 'ক্লাস আলোচনায় উত্তর';
      case 'exam_prep_update':
        return 'পরীক্ষার প্রস্তুতি আপডেট';
      case 'study_progress_update':
        return 'পড়াশোনার অগ্রগতি আপডেট';
      case 'notice_read':
        return 'নোটিশ পঠিত চিহ্নিতকরণ';
      case 'guardian_notification_read':
        return 'অভিভাবক নোটিফিকেশন পঠিত';
      default:
        return entityType;
    }
  }

  static Map<String, dynamic> enqueueMutation({
    required String entityType,
    required Map<String, dynamic> payload,
    String operation = 'upsert',
    String? title,
    String? detail,
    String? clientMutationId,
    String? dedupKey,
    bool forceOffline = true,
  }) {
    _ensureLoaded();
    final outbox = getOutbox();
    final normalizedPayloadJson = jsonEncode(payload);

    // Prevent duplicate mutations in the offline outbox
    for (final existing in outbox) {
      final sameId = clientMutationId != null &&
          clientMutationId.trim().isNotEmpty &&
          existing['client_mutation_id']?.toString() == clientMutationId.trim();
      final sameDedup = dedupKey != null &&
          dedupKey.trim().isNotEmpty &&
          existing['dedup_key']?.toString() == dedupKey.trim();
      final sameContent = existing['entity_type']?.toString() == entityType &&
          jsonEncode(existing['payload'] ?? const {}) == normalizedPayloadJson;

      if (sameId || sameDedup || sameContent) {
        return existing;
      }
    }

    final item = <String, dynamic>{
      'client_mutation_id': (clientMutationId != null && clientMutationId.trim().isNotEmpty)
          ? clientMutationId.trim()
          : _generateMutationId(),
      if (dedupKey != null && dedupKey.trim().isNotEmpty) 'dedup_key': dedupKey.trim(),
      'entity_type': entityType,
      'operation': operation,
      'title': title ?? labelForEntityType(entityType),
      'detail': detail ?? '',
      'payload': payload,
      'status': 'pending',
      'retry_count': 0,
      'base_version_at': _store[_serverTsKey],
      'client_updated_at': DateTime.now().toIso8601String(),
    };
    outbox.insert(0, item);
    _saveOutbox(outbox);
    if (forceOffline) {
      markOffline();
    }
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
    unawaited(refreshConnectivity());
  }

  static Future<bool> syncNow() async {
    if (_syncing) {
      _resyncRequested = true;
      return false;
    }
    final token = _tokenProvider?.call();
    final baseUrl = _baseUrlProvider?.call();

    _syncing = true;
    _resyncRequested = false;
    status.value = status.value.copyWith(isSyncing: true, clearLastSyncError: true);

    if (kIsWeb || token == null || token.isEmpty || baseUrl == null || baseUrl.isEmpty) {
      await Future<void>.delayed(const Duration(milliseconds: 50));
      _syncing = false;
      _refreshStatus();
      status.value = status.value.copyWith(isSyncing: false);
      return false;
    }

    HttpClient? client;
    bool syncedSuccessfully = false;
    String? syncError;
    try {
      client = HttpClient()..connectionTimeout = const Duration(seconds: 6);
      // 1. Push queued offline mutations idempotently
      final outbox = getOutbox();
      int conflictsDetected = status.value.conflictCount;

      if (outbox.isNotEmpty) {
        final pushable = outbox
            .where((op) => _serverSupportedEntityTypes.contains(op['entity_type']?.toString()))
            .toList();
        final localOnly = outbox
            .where((op) => !_serverSupportedEntityTypes.contains(op['entity_type']?.toString()))
            .toList();

        if (pushable.isNotEmpty) {
          final pushReq = await client.postUrl(Uri.parse('$baseUrl/sync/push'));
          pushReq.headers.set('Accept', 'application/json');
          pushReq.headers.set('Content-Type', 'application/json');
          pushReq.headers.set('Authorization', 'Bearer $token');
          pushReq.add(utf8.encode(jsonEncode({'operations': pushable})));
          final pushRes = await pushReq.close().timeout(const Duration(seconds: 10));
          final body = await pushRes.transform(utf8.decoder).join();

          if (pushRes.statusCode == 200) {
            final decoded = jsonDecode(body);
            if (decoded is Map<String, dynamic> && decoded['data'] is Map<String, dynamic>) {
              final data = decoded['data'] as Map<String, dynamic>;
              final results = (data['results'] as List?)?.whereType<Map<String, dynamic>>().toList() ?? [];
              final resultById = <String, Map<String, dynamic>>{};

              for (final r in results) {
                final cid = (r['client_mutation_id'] ?? '').toString();
                if (cid.isNotEmpty) {
                  resultById[cid] = r;
                }
              }

              final history = getSyncedHistory();
              final remaining = <Map<String, dynamic>>[...localOnly];

              for (final item in pushable) {
                final cid = item['client_mutation_id']?.toString() ?? '';
                final r = resultById[cid];
                final st = (r?['status'] ?? '').toString();

                if (st == 'applied' || st == 'duplicate' || st == 'conflict_preserved' || st == 'conflict_merged') {
                  if (st == 'conflict_preserved') {
                    conflictsDetected++;
                  }
                  history.insert(0, {
                    ...item,
                    'status': st == 'applied' ? 'synced' : st,
                    if (r?['conflict_id'] != null) 'conflict_id': r!['conflict_id'],
                    if (r?['message'] != null) 'resolution_note': r!['message'],
                    'synced_at': DateTime.now().toIso8601String(),
                  });
                } else {
                  final prevRetries = (item['retry_count'] as num?)?.toInt() ?? 0;
                  final errMsg = (r?['message'] ?? 'সিঙ্ক ব্যর্থ হয়েছে').toString();
                  syncError = errMsg;
                  remaining.add({
                    ...item,
                    'status': 'failed',
                    'retry_count': prevRetries + 1,
                    'last_error': errMsg,
                  });
                }
              }
              _saveSyncedHistory(history);
              _saveOutbox(remaining);
              syncedSuccessfully = syncError == null;
            }
          } else {
            syncError = 'সার্ভার সিঙ্ক ব্যর্থ হয়েছে (HTTP ${pushRes.statusCode})';
            final updatedOutbox = outbox.map((item) {
              if (!_serverSupportedEntityTypes.contains(item['entity_type']?.toString())) {
                return item;
              }
              final prevRetries = (item['retry_count'] as num?)?.toInt() ?? 0;
              return {
                ...item,
                'status': 'failed',
                'retry_count': prevRetries + 1,
                'last_error': syncError,
              };
            }).toList();
            _saveOutbox(updatedOutbox);
          }
        }
      }

      // 2. Pull fresh student-scoped offline bundle
      final pullReq = await client.getUrl(Uri.parse('$baseUrl/sync/pull'));
      pullReq.headers.set('Accept', 'application/json');
      pullReq.headers.set('Authorization', 'Bearer $token');
      final pullRes = await pullReq.close().timeout(const Duration(seconds: 10));

      if (pullRes.statusCode == 200) {
        final body = await pullRes.transform(utf8.decoder).join();
        final decoded = jsonDecode(body);
        if (decoded is Map<String, dynamic> && decoded['data'] is Map<String, dynamic>) {
          final data = decoded['data'] as Map<String, dynamic>;
          final serverTs = (data['server_timestamp'] ?? DateTime.now().toIso8601String()).toString();
          final sid = _studentIdProvider?.call() ?? (data['student'] is Map ? (data['student']['id'] as num?)?.toInt() : null) ?? 0;
          final bundleKey = 'student_bundle_$sid';
          _ensureLoaded();
          _store[_serverTsKey] = serverTs;
          _store['cache_$bundleKey'] = body;
          _recordCacheMeta(bundleKey, 'সার্ভার অফলাইন ব্যাকআপ', data.length);
          _persist();
          status.value = status.value.copyWith(
            isOnline: true,
            conflictCount: conflictsDetected,
            lastSyncedAt: serverTs,
            lastSyncError: syncError,
            clearLastSyncError: syncError == null,
          );
          if (syncError == null) {
            syncedSuccessfully = true;
          }
        }
      }
    } catch (_) {
      syncError = 'নেটওয়ার্ক ত্রুটির কারণে সিঙ্ক সম্পন্ন হয়নি';
      final hasInternet = await checkInternetConnection();
      final outbox = getOutbox();
      if (outbox.isNotEmpty) {
        final marked = outbox.map((item) {
          final prevRetries = (item['retry_count'] as num?)?.toInt() ?? 0;
          return {
            ...item,
            'status': hasInternet ? 'failed' : 'pending',
            'retry_count': prevRetries + 1,
            'last_error': syncError,
          };
        }).toList();
        _saveOutbox(marked);
      }
      status.value = status.value.copyWith(
        isOnline: hasInternet,
        lastSyncError: syncError,
      );
    } finally {
      client?.close(force: true);
      _syncing = false;
      _refreshStatus();
      status.value = status.value.copyWith(
        isSyncing: false,
        lastSyncError: syncError,
        clearLastSyncError: syncError == null,
      );
    }

    if (_resyncRequested && getOutbox().isNotEmpty) {
      _resyncRequested = false;
      return syncNow();
    }
    return syncedSuccessfully;
  }
}
