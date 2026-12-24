import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:flutter/foundation.dart';

import 'student_offline_sync_manager.dart';

/// Dedicated encrypted token storage isolated from the general offline cache store.
/// Uses a per-installation CSPRNG 256-bit key + per-write random salt + integrity tag
/// so raw API tokens are never persisted in plaintext on disk.
class SecureTokenStorage {
  static const String _vaultFileName = 'secure_auth.vault';
  static const String _keyFileName = 'secure_auth.key';

  static final Random _secureRandom = Random.secure();
  static String? _memoryToken;
  static Uint8List? _cachedKey;

  static Directory? _vaultDir() {
    if (kIsWeb) return null;
    final root = StudentOfflineSyncManager.offlineRootDir();
    if (root == null) return null;
    final dir = Directory('${root.path}${Platform.pathSeparator}secure');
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
      return fresh;
    }

    _cachedKey = Uint8List.fromList(List<int>.generate(32, (_) => _secureRandom.nextInt(256)));
    return _cachedKey!;
  }

  static Uint8List _deriveStream(Uint8List key, Uint8List salt, int length) {
    final out = Uint8List(length);
    int state = 0x9E3779B9;
    for (int i = 0; i < key.length; i++) {
      state = ((state * 31) ^ key[i] ^ (salt[i % salt.length] << 3)) & 0xFFFFFFFF;
    }
    for (int i = 0; i < length; i++) {
      state ^= (state << 13) & 0xFFFFFFFF;
      state ^= (state >> 17) & 0xFFFFFFFF;
      state ^= (state << 5) & 0xFFFFFFFF;
      final kByte = key[i % key.length];
      final sByte = salt[i % salt.length];
      out[i] = ((state & 0xFF) ^ kByte ^ sByte ^ ((i * 73) & 0xFF)) & 0xFF;
    }
    return out;
  }

  static String _computeTag(Uint8List key, Uint8List salt, Uint8List cipher) {
    int h1 = 0x811C9DC5;
    int h2 = 0x01000193;
    for (final b in key) {
      h1 = ((h1 ^ b) * 0x01000193) & 0xFFFFFFFF;
    }
    for (final b in salt) {
      h2 = ((h2 ^ b) * 0x01000193) & 0xFFFFFFFF;
    }
    for (final b in cipher) {
      h1 = ((h1 ^ b) * 0x01000193) & 0xFFFFFFFF;
      h2 = ((h2 ^ (b ^ 0x5A)) * 0x01000193) & 0xFFFFFFFF;
    }
    return '${h1.toRadixString(16).padLeft(8, '0')}${h2.toRadixString(16).padLeft(8, '0')}';
  }

  static void writeToken(String token) {
    final clean = token.trim();
    if (clean.isEmpty) {
      deleteToken();
      return;
    }
    _memoryToken = clean;
    final dir = _vaultDir();
    if (dir == null) return;

    final key = _getOrCreateKey();
    final salt = Uint8List.fromList(List<int>.generate(16, (_) => _secureRandom.nextInt(256)));
    final plain = Uint8List.fromList(utf8.encode(clean));
    final stream = _deriveStream(key, salt, plain.length);
    final cipher = Uint8List(plain.length);
    for (int i = 0; i < plain.length; i++) {
      cipher[i] = plain[i] ^ stream[i];
    }
    final tag = _computeTag(key, salt, cipher);
    final envelope = 'v2:${base64Encode(salt)}:${base64Encode(cipher)}:$tag';

    try {
      final vaultFile = File('${dir.path}${Platform.pathSeparator}$_vaultFileName');
      final tmp = File('${vaultFile.path}.tmp');
      tmp.writeAsStringSync(envelope, flush: true);
      tmp.renameSync(vaultFile.path);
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
      if (parts.length != 4 || parts[0] != 'v2') {
        deleteToken();
        return null;
      }
      final salt = base64Decode(parts[1]);
      final cipher = base64Decode(parts[2]);
      final expectedTag = parts[3];
      final key = _getOrCreateKey();
      final actualTag = _computeTag(key, salt, cipher);
      if (actualTag != expectedTag) {
        // Vault integrity failure / tampering detected -> wipe token
        deleteToken();
        return null;
      }
      final stream = _deriveStream(key, salt, cipher.length);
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
    final dir = _vaultDir();
    if (dir == null) return;
    try {
      final vaultFile = File('${dir.path}${Platform.pathSeparator}$_vaultFileName');
      if (vaultFile.existsSync()) {
        vaultFile.deleteSync();
      }
    } catch (_) {}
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
