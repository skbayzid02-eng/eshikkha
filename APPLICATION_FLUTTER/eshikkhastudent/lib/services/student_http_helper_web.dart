import 'dart:async';
import 'dart:js_interop';
import 'dart:js_interop_unsafe';

import 'student_http_helper.dart';

@JS('fetch')
external JSPromise<JSObject> _jsFetch(JSString input, JSObject init);

Future<StudentHttpResult> studentHttpGet(
  Uri uri, {
  Map<String, String>? headers,
  Duration timeout = const Duration(seconds: 6),
}) async {
  final init = JSObject();
  init['method'] = 'GET'.toJS;
  init['mode'] = 'cors'.toJS;

  if (headers != null && headers.isNotEmpty) {
    final jsHeaders = JSObject();
    headers.forEach((key, value) {
      jsHeaders[key] = value.toJS;
    });
    init['headers'] = jsHeaders;
  }

  final response = await _jsFetch(uri.toString().toJS, init).toDart.timeout(timeout);
  final statusProp = response['status'];
  final statusCode = (statusProp != null && statusProp.isA<JSNumber>())
      ? (statusProp as JSNumber).toDartInt
      : 0;
  final textPromise = response.callMethod<JSPromise<JSString>>('text'.toJS);
  final responseText = (await textPromise.toDart.timeout(timeout)).toDart;

  if (statusCode == 401 && hasAuthorizationHeader(headers)) {
    onUnauthorizedHttpResponse?.call();
  }

  return StudentHttpResult(statusCode: statusCode, body: responseText);
}

Future<StudentHttpResult> studentHttpPost(
  Uri uri, {
  Map<String, String>? headers,
  String? body,
  Duration timeout = const Duration(seconds: 25),
}) async {
  final init = JSObject();
  init['method'] = 'POST'.toJS;
  init['mode'] = 'cors'.toJS;

  if (headers != null && headers.isNotEmpty) {
    final jsHeaders = JSObject();
    headers.forEach((key, value) {
      jsHeaders[key] = value.toJS;
    });
    init['headers'] = jsHeaders;
  }

  if (body != null && body.isNotEmpty) {
    init['body'] = body.toJS;
  }

  final response = await _jsFetch(uri.toString().toJS, init).toDart.timeout(timeout);
  final statusProp = response['status'];
  final statusCode = (statusProp != null && statusProp.isA<JSNumber>())
      ? (statusProp as JSNumber).toDartInt
      : 0;
  final textPromise = response.callMethod<JSPromise<JSString>>('text'.toJS);
  final responseText = (await textPromise.toDart.timeout(timeout)).toDart;

  if (statusCode == 401 && hasAuthorizationHeader(headers)) {
    onUnauthorizedHttpResponse?.call();
  }

  return StudentHttpResult(statusCode: statusCode, body: responseText);
}
