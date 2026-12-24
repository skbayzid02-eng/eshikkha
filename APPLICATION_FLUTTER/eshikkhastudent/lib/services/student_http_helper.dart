import 'student_http_helper_stub.dart'
    if (dart.library.io) 'student_http_helper_io.dart'
    if (dart.library.js_interop) 'student_http_helper_web.dart' as impl;

/// Optional global hook triggered whenever an authenticated request receives HTTP 401.
void Function()? onUnauthorizedHttpResponse;

bool hasAuthorizationHeader(Map<String, String>? headers) {
  if (headers == null || headers.isEmpty) return false;
  for (final entry in headers.entries) {
    if (entry.key.toLowerCase() == 'authorization' && entry.value.trim().isNotEmpty) {
      return true;
    }
  }
  return false;
}

class StudentHttpResult {
  final int statusCode;
  final String body;

  const StudentHttpResult({required this.statusCode, required this.body});
}

Future<StudentHttpResult> studentHttpGet(
  Uri uri, {
  Map<String, String>? headers,
  Duration timeout = const Duration(seconds: 6),
}) {
  return impl.studentHttpGet(uri, headers: headers, timeout: timeout);
}

Future<StudentHttpResult> studentHttpPost(
  Uri uri, {
  Map<String, String>? headers,
  String? body,
  Duration timeout = const Duration(seconds: 25),
}) {
  return impl.studentHttpPost(uri, headers: headers, body: body, timeout: timeout);
}
