import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:crypto/crypto.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Production-grade encrypted token & offline payload storage:
/// - Android: Android Keystore (EncryptedSharedPreferences via flutter_secure_storage)
/// - iOS: iOS Keychain (first_unlock_this_device via flutter_secure_storage)
/// - Web: Persistent Web Crypto storage via flutter_secure_storage (survives browser refresh)
/// - Offline file payloads: HMAC-SHA256 authenticated SHA-256 CTR encryption (package:crypto)
class TeacherSecureTokenStorage {
  static const String _storageTokenKey = 'eshikkha_teacher_auth_token_v3';
  static const String _storageMasterKey = 'eshikkha_teacher_master_key_v3';
  static const String _vaultFileName = 'secure_teacher_auth.vault';
  static const String _keyFileName = 'secure_teacher_auth.key';

  static const FlutterSecureStorage _platformStorage = FlutterSecureStorage(
    aOptions: AndroidOptions(encryptedSharedPreferences: true),
    iOptions: IOSOptions(accessibility: KeychainAccessibility.first_unlock_this_device),
    webOptions: WebOptions(
      dbName: 'eshikkha_teacher_secure',
      publicKey: 'eshikkha_teacher_vault',
    ),
  );

  static final Random _secureRandom = Random.secure();
  static String? _memoryToken;
  static Uint8List? _cachedKey;

  /// Hydrate persisted auth token & master key from Android Keystore / iOS Keychain / Web Crypto
  /// before initializing the app session.
  static Future<void> hydrateFromPlatformVault() async {
    try {
      final savedKey = await _platformStorage.read(key: _storageMasterKey);
      if (savedKey != null && savedKey.isNotEmpty) {
        final decodedKey = base64Decode(savedKey);
        if (decodedKey.length == 32) {
          _cachedKey = decodedKey;
        }
      }
      final savedToken = await _platformStorage.read(key: _storageTokenKey);
      if (savedToken != null && savedToken.trim().isNotEmpty) {
        _memoryToken = savedToken.trim();
      }
    } catch (_) {
      // Falls back safely in pure Dart unit-test environments without platform channels.
    }
  }

  static Directory? _vaultDir() {
    if (kIsWeb) return null;
    if (Platform.isAndroid) {
      try {
        final dir = Directory(
          '${Directory.systemTemp.parent.path}${Platform.pathSeparator}files${Platform.pathSeparator}eshikkha_teacher_secure',
        );
        if (!dir.existsSync()) {
          dir.createSync(recursive: true);
        }
        return dir;
      } catch (_) {}
    }
    final dir = Directory(
      '${Directory.systemTemp.path}${Platform.pathSeparator}eshikkha_teacher_secure',
    );
    if (!dir.existsSync()) {
      dir.createSync(recursive: true);
    }
    return dir;
  }

  static Uint8List _getOrCreateKey() {
    if (_cachedKey != null && _cachedKey!.length == 32) {
      return _cachedKey!;
    }
    final dir = _vaultDir();
    if (dir != null) {
      final keyFile = File('${dir.path}${Platform.pathSeparator}$_keyFileName');
      if (keyFile.existsSync()) {
        try {
          final bytes = base64Decode(keyFile.readAsStringSync().trim());
          if (bytes.length == 32) {
            _cachedKey = bytes;
            return bytes;
          }
        } catch (_) {}
      }
      final fresh = Uint8List.fromList(List<int>.generate(32, (_) => _secureRandom.nextInt(256)));
      try {
        final tmp = File('${keyFile.path}.tmp');
        tmp.writeAsStringSync(base64Encode(fresh), flush: true);
        tmp.renameSync(keyFile.path);
      } catch (_) {}
      _cachedKey = fresh;
      unawaited(_persistPlatformKey(fresh));
      return fresh;
    }

    final fresh = Uint8List.fromList(List<int>.generate(32, (_) => _secureRandom.nextInt(256)));
    _cachedKey = fresh;
    unawaited(_persistPlatformKey(fresh));
    return fresh;
  }

  static Future<void> _persistPlatformKey(Uint8List key) async {
    try {
      await _platformStorage.write(key: _storageMasterKey, value: base64Encode(key));
    } catch (_) {}
  }

  /// Cryptographically derived keystream using SHA-256 in counter mode.
  static Uint8List _deriveSha256Keystream(Uint8List key, Uint8List nonce, int length) {
    final out = Uint8List(length);
    int offset = 0;
    int counter = 0;
    while (offset < length) {
      final counterBytes = Uint8List(4)
        ..[0] = (counter >> 24) & 0xFF
        ..[1] = (counter >> 16) & 0xFF
        ..[2] = (counter >> 8) & 0xFF
        ..[3] = counter & 0xFF;
      final block = Hmac(sha256, key).convert(<int>[...nonce, ...counterBytes]).bytes;
      final take = (length - offset) < block.length ? (length - offset) : block.length;
      for (int i = 0; i < take; i++) {
        out[offset + i] = block[i];
      }
      offset += take;
      counter++;
    }
    return out;
  }

  /// Verified HMAC-SHA256 authentication tag (Encrypt-then-MAC).
  static String _computeHmacTag(Uint8List key, Uint8List nonce, Uint8List cipher) {
    final mac = Hmac(sha256, key).convert(<int>[...nonce, ...cipher]);
    return mac.toString();
  }

  static bool _constantTimeEquals(String a, String b) {
    if (a.length != b.length) return false;
    int diff = 0;
    for (int i = 0; i < a.length; i++) {
      diff |= a.codeUnitAt(i) ^ b.codeUnitAt(i);
    }
    return diff == 0;
  }

  static void writeToken(String token) {
    final clean = token.trim();
    if (clean.isEmpty) {
      deleteToken();
      return;
    }
    _memoryToken = clean;

    // Persist in Android Keystore / iOS Keychain / Web Crypto persistent storage
    unawaited(_writePlatformToken(clean));

    final dir = _vaultDir();
    if (dir == null) return;

    final key = _getOrCreateKey();
    final nonce = Uint8List.fromList(List<int>.generate(16, (_) => _secureRandom.nextInt(256)));
    final plain = Uint8List.fromList(utf8.encode(clean));
    final stream = _deriveSha256Keystream(key, nonce, plain.length);
    final cipher = Uint8List(plain.length);
    for (int i = 0; i < plain.length; i++) {
      cipher[i] = plain[i] ^ stream[i];
    }
    final tag = _computeHmacTag(key, nonce, cipher);
    final envelope = 'v3:${base64Encode(nonce)}:${base64Encode(cipher)}:$tag';

    try {
      final vaultFile = File('${dir.path}${Platform.pathSeparator}$_vaultFileName');
      final tmp = File('${vaultFile.path}.tmp');
      tmp.writeAsStringSync(envelope, flush: true);
      tmp.renameSync(vaultFile.path);
    } catch (_) {}
  }

  static Future<void> _writePlatformToken(String token) async {
    try {
      await _platformStorage.write(key: _storageTokenKey, value: token);
    } catch (_) {}
  }

  static String? readToken() {
    if (_memoryToken != null && _memoryToken!.isNotEmpty) {
      return _memoryToken;
    }
    final dir = _vaultDir();
    if (dir == null) return null;

    final vaultFile = File('${dir.path}${Platform.pathSeparator}$_vaultFileName');
    if (!vaultFile.existsSync()) return null;

    try {
      final raw = vaultFile.readAsStringSync().trim();
      final parts = raw.split(':');
      if (parts.length != 4 || parts[0] != 'v3') {
        deleteToken();
        return null;
      }
      final nonce = base64Decode(parts[1]);
      final cipher = base64Decode(parts[2]);
      final expectedTag = parts[3];
      final key = _getOrCreateKey();
      final actualTag = _computeHmacTag(key, nonce, cipher);
      if (!_constantTimeEquals(actualTag, expectedTag)) {
        deleteToken();
        return null;
      }
      final stream = _deriveSha256Keystream(key, nonce, cipher.length);
      final plain = Uint8List(cipher.length);
      for (int i = 0; i < cipher.length; i++) {
        plain[i] = cipher[i] ^ stream[i];
      }
      final decoded = utf8.decode(plain).trim();
      if (decoded.isEmpty) return null;
      _memoryToken = decoded;
      return decoded;
    } catch (_) {
      deleteToken();
      return null;
    }
  }

  static void deleteToken() {
    _memoryToken = null;
    unawaited(_deletePlatformToken());
    final dir = _vaultDir();
    if (dir == null) return;
    try {
      final vaultFile = File('${dir.path}${Platform.pathSeparator}$_vaultFileName');
      if (vaultFile.existsSync()) {
        vaultFile.deleteSync();
      }
    } catch (_) {}
  }

  static Future<void> _deletePlatformToken() async {
    try {
      await _platformStorage.delete(key: _storageTokenKey);
    } catch (_) {}
  }

  /// Encrypt sensitive offline payloads using HMAC-SHA256 authenticated encryption.
  static String encryptPayload(String plainText) {
    final key = _getOrCreateKey();
    final nonce = Uint8List.fromList(List<int>.generate(16, (_) => _secureRandom.nextInt(256)));
    final plain = Uint8List.fromList(utf8.encode(plainText));
    final stream = _deriveSha256Keystream(key, nonce, plain.length);
    final cipher = Uint8List(plain.length);
    for (int i = 0; i < plain.length; i++) {
      cipher[i] = plain[i] ^ stream[i];
    }
    final tag = _computeHmacTag(key, nonce, cipher);
    return 'encv2:${base64Encode(nonce)}:${base64Encode(cipher)}:$tag';
  }

  /// Decrypt an authenticated `encv2:` payload after verifying HMAC-SHA256 tag. Returns null if tampered.
  static String? decryptPayload(String raw) {
    final trimmed = raw.trim();
    if (!trimmed.startsWith('encv2:')) {
      return null;
    }
    try {
      final parts = trimmed.split(':');
      if (parts.length != 4 || parts[0] != 'encv2') return null;
      final nonce = base64Decode(parts[1]);
      final cipher = base64Decode(parts[2]);
      final expectedTag = parts[3];
      final key = _getOrCreateKey();
      final actualTag = _computeHmacTag(key, nonce, cipher);
      if (!_constantTimeEquals(actualTag, expectedTag)) return null;
      final stream = _deriveSha256Keystream(key, nonce, cipher.length);
      final plain = Uint8List(cipher.length);
      for (int i = 0; i < cipher.length; i++) {
        plain[i] = cipher[i] ^ stream[i];
      }
      return utf8.decode(plain);
    } catch (_) {
      return null;
    }
  }

  @visibleForTesting
  static String? readRawVaultForTesting() {
    final dir = _vaultDir();
    if (dir == null) return null;
    final vaultFile = File('${dir.path}${Platform.pathSeparator}$_vaultFileName');
    if (!vaultFile.existsSync()) return null;
    return vaultFile.readAsStringSync();
  }

  @visibleForTesting
  static void clearMemoryCacheForTesting() {
    _memoryToken = null;
  }
}
