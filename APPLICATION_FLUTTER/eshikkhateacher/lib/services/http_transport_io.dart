import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'http_transport_types.dart';

final Map<String, String> _memoryStorage = {};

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
  if (Platform.isAndroid) {
    return 'http://192.168.0.7/eshikkha/public';
  }
  return 'http://eshikkha.test';
}

String? readLocalValue(String key) => _memoryStorage[key];

void writeLocalValue(String key, String value) {
  _memoryStorage[key] = value;
}

void removeLocalValue(String key) {
  _memoryStorage.remove(key);
}
