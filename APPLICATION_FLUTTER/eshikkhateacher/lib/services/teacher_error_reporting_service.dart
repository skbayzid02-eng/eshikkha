import 'dart:convert';

import 'package:flutter/foundation.dart';

import 'http_transport.dart' as http_transport;

/// Captures, sanitizes, and persists unhandled Teacher App errors for diagnostics & crash monitoring.
class TeacherErrorReportingService {
  static const String _errorLogKey = 'teacher_app_error_logs_v1';
  static const int _maxStoredErrors = 30;

  static void Function(Object error, StackTrace stack, String source)? externalReporter;

  static void recordFlutterError(FlutterErrorDetails details) {
    FlutterError.presentError(details);
    recordError(
      details.exception,
      details.stack ?? StackTrace.current,
      source: 'flutter_framework',
    );
  }

  static void recordError(
    Object error,
    StackTrace stack, {
    String source = 'platform_dispatcher',
  }) {
    final sanitizedMessage = _sanitize(error.toString());
    final sanitizedStack = _sanitize(stack.toString());
    final stackPreview = sanitizedStack.length > 1200
        ? sanitizedStack.substring(0, 1200)
        : sanitizedStack;

    debugPrint('[eShikkha Teacher Error][$source] $sanitizedMessage');

    try {
      externalReporter?.call(error, stack, source);
    } catch (_) {}

    try {
      final logs = getRecentErrors();
      logs.insert(0, {
        'timestamp': DateTime.now().toIso8601String(),
        'source': source,
        'platform': kIsWeb ? 'web' : defaultTargetPlatform.name,
        'error': sanitizedMessage,
        'stack': stackPreview,
      });

      if (logs.length > _maxStoredErrors) {
        logs.removeRange(_maxStoredErrors, logs.length);
      }

      http_transport.writeLocalValue(_errorLogKey, jsonEncode(logs));
    } catch (_) {}
  }

  static List<Map<String, dynamic>> getRecentErrors() {
    try {
      final raw = http_transport.readLocalValue(_errorLogKey);
      if (raw == null || raw.trim().isEmpty) return [];
      final decoded = jsonDecode(raw);
      if (decoded is List) {
        return decoded
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
      }
    } catch (_) {}
    return [];
  }

  static String _sanitize(String input) {
    return input
        .replaceAll(RegExp(r'Bearer\s+[A-Za-z0-9\-._~+/]+=*', caseSensitive: false), 'Bearer [REDACTED]')
        .replaceAll(RegExp(r'"password"\s*:\s*"[^"]*"', caseSensitive: false), '"password":"[REDACTED]"')
        .replaceAll(RegExp(r'"token"\s*:\s*"[^"]*"', caseSensitive: false), '"token":"[REDACTED]"');
  }
}
