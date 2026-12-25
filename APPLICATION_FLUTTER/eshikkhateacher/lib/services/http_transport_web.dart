import 'dart:async';
import 'dart:js_interop';
import 'dart:js_interop_unsafe';

import 'http_transport_types.dart';

@JS('fetch')
external JSPromise<JSObject> _jsFetch(JSString input, JSObject init);

Future<HttpResponseData> sendHttpRequest({
  required String method,
  required Uri uri,
  Map<String, String>? headers,
  String? body,
  Duration timeout = const Duration(seconds: 12),
}) async {
  final init = JSObject();
  init['method'] = method.toJS;
  init['mode'] = 'cors'.toJS;

  if (headers != null && headers.isNotEmpty) {
    final jsHeaders = JSObject();
    headers.forEach((key, value) {
      jsHeaders[key] = value.toJS;
    });
    init['headers'] = jsHeaders;
  }

  if (body != null && body.isNotEmpty && method.toUpperCase() != 'GET') {
    init['body'] = body.toJS;
  }

  final response = await _jsFetch(uri.toString().toJS, init).toDart.timeout(timeout);
  final statusProp = response['status'];
  final statusCode = (statusProp != null && statusProp.isA<JSNumber>())
      ? (statusProp as JSNumber).toDartInt
      : 0;
  final textPromise = response.callMethod<JSPromise<JSString>>('text'.toJS);
  final responseText = (await textPromise.toDart.timeout(timeout)).toDart;

  return HttpResponseData(
    statusCode: statusCode,
    body: responseText,
  );
}

String defaultServerOrigin() {
  return const String.fromEnvironment(
    'ESHIKKHA_API_ORIGIN',
    defaultValue: 'https://eshikkha.edu.bd',
  );
}

JSObject? _getLocalStorage() {
  try {
    final storage = globalContext['localStorage'];
    if (storage != null && storage.isA<JSObject>()) {
      return storage as JSObject;
    }
  } catch (_) {}
  return null;
}

String? readLocalValue(String key) {
  try {
    final storage = _getLocalStorage();
    if (storage == null) return null;
    final value = storage.callMethod<JSAny?>('getItem'.toJS, key.toJS);
    if (value != null && value.isA<JSString>()) {
      return (value as JSString).toDart;
    }
  } catch (_) {}
  return null;
}

void writeLocalValue(String key, String value) {
  try {
    final storage = _getLocalStorage();
    storage?.callMethod<JSAny?>('setItem'.toJS, key.toJS, value.toJS);
  } catch (_) {}
}

void removeLocalValue(String key) {
  try {
    final storage = _getLocalStorage();
    storage?.callMethod<JSAny?>('removeItem'.toJS, key.toJS);
  } catch (_) {}
}
