export 'http_transport_types.dart';

import 'http_transport_stub.dart'
    if (dart.library.io) 'http_transport_io.dart'
    if (dart.library.js_interop) 'http_transport_web.dart' as impl;
import 'http_transport_types.dart';
import 'offline_sync_manager.dart';

/// Global hook triggered whenever an authenticated API request receives HTTP 401.
void Function()? onUnauthorizedHttpResponse;

bool _hasAuthorizationHeader(Map<String, String>? headers) {
  if (headers == null || headers.isEmpty) return false;
  for (final entry in headers.entries) {
    if (entry.key.toLowerCase() == 'authorization' && entry.value.trim().isNotEmpty) {
      return true;
    }
  }
  return false;
}

Future<HttpResponseData> sendHttpRequest({
  required String method,
  required Uri uri,
  Map<String, String>? headers,
  String? body,
  Duration timeout = const Duration(seconds: 12),
}) async {
  final res = await OfflineSyncManager.handleOfflineAwareRequest(
    method: method,
    uri: uri,
    headers: headers,
    body: body,
    timeout: timeout,
  );
  if (res.statusCode == 401 && _hasAuthorizationHeader(headers)) {
    onUnauthorizedHttpResponse?.call();
  }
  return res;
}

String defaultServerOrigin() => impl.defaultServerOrigin();

String? readLocalValue(String key) => impl.readLocalValue(key);

void writeLocalValue(String key, String value) => impl.writeLocalValue(key, value);

void removeLocalValue(String key) => impl.removeLocalValue(key);
