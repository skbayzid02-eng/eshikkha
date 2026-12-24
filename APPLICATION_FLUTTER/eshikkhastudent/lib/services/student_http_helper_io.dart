import 'dart:convert';
import 'dart:io';

import 'student_http_helper.dart';

Future<StudentHttpResult> studentHttpGet(
  Uri uri, {
  Map<String, String>? headers,
  Duration timeout = const Duration(seconds: 6),
}) async {
  final client = HttpClient()..connectionTimeout = timeout;
  try {
    final request = await client.getUrl(uri).timeout(timeout);
    headers?.forEach((key, value) {
      request.headers.set(key, value);
    });
    final response = await request.close().timeout(timeout);
    final body = await response.transform(utf8.decoder).join().timeout(timeout);
    if (response.statusCode == 401 && hasAuthorizationHeader(headers)) {
      onUnauthorizedHttpResponse?.call();
    }
    return StudentHttpResult(statusCode: response.statusCode, body: body);
  } finally {
    client.close(force: true);
  }
}

Future<StudentHttpResult> studentHttpPost(
  Uri uri, {
  Map<String, String>? headers,
  String? body,
  Duration timeout = const Duration(seconds: 25),
}) async {
  final client = HttpClient()..connectionTimeout = timeout;
  try {
    final request = await client.postUrl(uri).timeout(timeout);
    headers?.forEach((key, value) {
      request.headers.set(key, value);
    });
    if (body != null && body.isNotEmpty) {
      request.add(utf8.encode(body));
    }
    final response = await request.close().timeout(timeout);
    final resBody = await response.transform(utf8.decoder).join().timeout(timeout);
    if (response.statusCode == 401 && hasAuthorizationHeader(headers)) {
      onUnauthorizedHttpResponse?.call();
    }
    return StudentHttpResult(statusCode: response.statusCode, body: resBody);
  } finally {
    client.close(force: true);
  }
}
