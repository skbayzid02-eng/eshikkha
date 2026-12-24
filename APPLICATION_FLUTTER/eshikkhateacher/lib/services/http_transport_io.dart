import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'http_transport_types.dart';
import 'teacher_secure_token_storage.dart';

final Map<String, String> _memoryStorage = {};
bool _diskLoaded = false;

File _storageFile() {
  if (Platform.isAndroid) {
    try {
      final filesDir = Directory(
        '${Directory.systemTemp.parent.path}${Platform.pathSeparator}files${Platform.pathSeparator}eshikkha_teacher_offline',
      );
      if (!filesDir.existsSync()) {
        filesDir.createSync(recursive: true);
      }
      final newFile = File('${filesDir.path}${Platform.pathSeparator}store.json');
      if (!newFile.existsSync()) {
        final oldFile = File(
          '${Directory.systemTemp.path}${Platform.pathSeparator}eshikkha_teacher_offline${Platform.pathSeparator}store.json',
        );
        if (oldFile.existsSync()) {
          oldFile.copySync(newFile.path);
        }
      }
      return newFile;
    } catch (_) {}
  }
  final dir = Directory('${Directory.systemTemp.path}${Platform.pathSeparator}eshikkha_teacher_offline');
  if (!dir.existsSync()) {
    dir.createSync(recursive: true);
  }
  return File('${dir.path}${Platform.pathSeparator}store.json');
}

void _ensureLoaded() {
  if (_diskLoaded) return;
  _diskLoaded = true;
  try {
    final file = _storageFile();
    if (file.existsSync()) {
      final raw = file.readAsStringSync().trim();
      if (raw.isEmpty) return;
      final plain = raw.startsWith('encv2:')
          ? TeacherSecureTokenStorage.decryptPayload(raw)
          : raw;
      if (plain == null || plain.isEmpty) return;
      final decoded = jsonDecode(plain);
      if (decoded is Map) {
        decoded.forEach((k, v) {
          if (k is String && v is String) {
            _memoryStorage[k] = v;
          }
        });
      }
      // Migrate legacy plaintext store.json to encrypted format immediately
      if (!raw.startsWith('encv2:')) {
        _persistDisk();
      }
    }
  } catch (_) {}
}

void _persistDisk() {
  try {
    final file = _storageFile();
    final tmp = File('${file.path}.tmp');
    final encrypted = TeacherSecureTokenStorage.encryptPayload(jsonEncode(_memoryStorage));
    tmp.writeAsStringSync(encrypted, flush: true);
    tmp.renameSync(file.path);
  } catch (_) {}
}

Future<HttpResponseData> sendHttpRequest({
  required String method,
  required Uri uri,
  Map<String, String>? headers,
  String? body,
  Duration timeout = const Duration(seconds: 12),
}) async {
  final client = HttpClient()..connectionTimeout = timeout;
  try {
    final request = await client.openUrl(method, uri).timeout(timeout);
    headers?.forEach((key, value) {
      request.headers.set(key, value);
    });
    if (body != null && body.isNotEmpty) {
      request.add(utf8.encode(body));
    }
    final response = await request.close().timeout(timeout);
    final responseBody = await response.transform(utf8.decoder).join().timeout(timeout);
    return HttpResponseData(
      statusCode: response.statusCode,
      body: responseBody,
    );
  } finally {
    client.close(force: true);
  }
}

String defaultServerOrigin() {
  return const String.fromEnvironment(
    'ESHIKKHA_API_ORIGIN',
    defaultValue: 'https://eshikkha.edu.bd',
  );
}

String? readLocalValue(String key) {
  _ensureLoaded();
  return _memoryStorage[key];
}

void writeLocalValue(String key, String value) {
  _ensureLoaded();
  _memoryStorage[key] = value;
  _persistDisk();
}

void removeLocalValue(String key) {
  _ensureLoaded();
  _memoryStorage.remove(key);
  _persistDisk();
}
