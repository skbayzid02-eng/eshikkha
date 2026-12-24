import 'student_http_helper.dart';

Future<StudentHttpResult> studentHttpGet(
  Uri uri, {
  Map<String, String>? headers,
  Duration timeout = const Duration(seconds: 6),
}) async {
  throw UnsupportedError('HTTP transport is not supported on this platform.');
}

Future<StudentHttpResult> studentHttpPost(
  Uri uri, {
  Map<String, String>? headers,
  String? body,
  Duration timeout = const Duration(seconds: 25),
}) async {
  throw UnsupportedError('HTTP transport is not supported on this platform.');
}
