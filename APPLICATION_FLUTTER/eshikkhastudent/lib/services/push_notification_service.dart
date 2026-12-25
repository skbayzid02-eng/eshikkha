import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import 'api_service.dart';

/// Top-level background message handler required by Firebase Messaging.
@pragma('vm:entry-point')
Future<void> firebaseMessagingBackgroundHandler(RemoteMessage message) async {
  try {
    if (Firebase.apps.isEmpty) {
      await Firebase.initializeApp();
    }
  } catch (e) {
    debugPrint('FCM background init skipped: $e');
  }
}

/// Manages Firebase Core, Firebase Messaging permission, FCM token registration,
/// token refresh, and foreground/background notification handlers for the Student App.
class PushNotificationService {
  static bool _initialized = false;
  static bool _firebaseReady = false;
  static StreamSubscription<String>? _tokenRefreshSub;
  static StreamSubscription<RemoteMessage>? _foregroundSub;
  static StreamSubscription<RemoteMessage>? _openedAppSub;

  static void Function(RemoteMessage message)? onForegroundMessage;
  static void Function(RemoteMessage message)? onNotificationTap;

  static String get _platformName {
    if (kIsWeb) return 'web';
    switch (defaultTargetPlatform) {
      case TargetPlatform.iOS:
        return 'ios';
      case TargetPlatform.android:
        return 'android';
      default:
        return 'other';
    }
  }

  /// Initialize Firebase Core + Messaging safely on app startup.
  static Future<void> initialize() async {
    if (_initialized) return;
    _initialized = true;

    try {
      if (Firebase.apps.isEmpty) {
        await Firebase.initializeApp();
      }
      _firebaseReady = true;
    } catch (e) {
      // Allows local dev/test runs without google-services.json to continue gracefully.
      debugPrint('Firebase initialization skipped (configure google-services.json / GoogleService-Info.plist): $e');
      _firebaseReady = false;
      return;
    }

    FirebaseMessaging.onBackgroundMessage(firebaseMessagingBackgroundHandler);

    final messaging = FirebaseMessaging.instance;

    try {
      final settings = await messaging.requestPermission(
        alert: true,
        badge: true,
        sound: true,
        provisional: false,
      );

      final authorized = settings.authorizationStatus == AuthorizationStatus.authorized ||
          settings.authorizationStatus == AuthorizationStatus.provisional;

      if (!authorized) {
        debugPrint('Push notification permission not granted: ${settings.authorizationStatus}');
        return;
      }

      await messaging.setForegroundNotificationPresentationOptions(
        alert: true,
        badge: true,
        sound: true,
      );
    } catch (e) {
      debugPrint('Push permission request error: $e');
    }

    _tokenRefreshSub?.cancel();
    _tokenRefreshSub = messaging.onTokenRefresh.listen((newToken) {
      if (newToken.trim().isNotEmpty && ApiService.hasSavedSession) {
        unawaited(ApiService.registerPushDeviceToken(
          newToken,
          platform: _platformName,
        ));
      }
    });

    _foregroundSub?.cancel();
    _foregroundSub = FirebaseMessaging.onMessage.listen((message) {
      onForegroundMessage?.call(message);
    });

    _openedAppSub?.cancel();
    _openedAppSub = FirebaseMessaging.onMessageOpenedApp.listen((message) {
      onNotificationTap?.call(message);
    });

    if (ApiService.hasSavedSession) {
      await syncDeviceToken();
    }
  }

  /// Fetch current FCM token and register it with the eShikkha backend.
  static Future<bool> syncDeviceToken({bool isGuardian = false}) async {
    if (!_firebaseReady) {
      await initialize();
      if (!_firebaseReady) return false;
    }

    try {
      final token = await FirebaseMessaging.instance.getToken();
      if (token == null || token.trim().isEmpty) {
        return false;
      }

      final res = await ApiService.registerPushDeviceToken(
        token,
        platform: _platformName,
        isGuardian: isGuardian,
      );
      return res['success'] == true;
    } catch (e) {
      debugPrint('Failed to sync FCM device token: $e');
      return false;
    }
  }
}
