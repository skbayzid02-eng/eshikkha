import 'http_transport_types.dart';

Future<HttpResponseData> sendHttpRequest({
  required String method,
  required Uri uri,
  Map<String, String>? headers,
  String? body,
  Duration timeout = const Duration(seconds: 12),
}) {
  throw UnsupportedError('HTTP transport is not available on this platform.');
}

String defaultServerOrigin() => 'http://eshikkha.test';

String? readLocalValue(String key) => null;

void writeLocalValue(String key, String value) {}

void removeLocalValue(String key) {}
