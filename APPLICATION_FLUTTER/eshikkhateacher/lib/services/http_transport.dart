export 'http_transport_types.dart';

import 'http_transport_stub.dart'
    if (dart.library.io) 'http_transport_io.dart'
    if (dart.library.js_interop) 'http_transport_web.dart' as impl;
import 'http_transport_types.dart';
import 'offline_sync_manager.dart';

Future<HttpResponseData> sendHttpRequest({
  required String method,
  required Uri uri,
  Map<String, String>? headers,
  String? body,
  Duration timeout = const Duration(seconds: 12),
}) {
  return OfflineSyncManager.handleOfflineAwareRequest(
    method: method,
    uri: uri,
    headers: headers,
    body: body,
    timeout: timeout,
  );
}

String defaultServerOrigin() => impl.defaultServerOrigin();

String? readLocalValue(String key) => impl.readLocalValue(key);

void writeLocalValue(String key, String value) => impl.writeLocalValue(key, value);

void removeLocalValue(String key) => impl.removeLocalValue(key);
