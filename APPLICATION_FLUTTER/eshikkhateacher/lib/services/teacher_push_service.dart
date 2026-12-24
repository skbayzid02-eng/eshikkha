import 'dart:async';
import 'dart:io';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import '../screens/notification_messaging_screen.dart';
import '../screens/teacher_leave_screen.dart';
import 'teacher_api_service.dart';

/// Top-level background & terminated FCM message handler (Item 164).
@pragma('vm:entry-point')
Future<void> teacherFirebaseBackgroundHandler(RemoteMessage message) async {
  try {
    if (Firebase.apps.isEmpty) {
      await Firebase.initializeApp();
    }
  } catch (_) {
    // Firebase options may not be bundled in local test environments.
  }
}

class TeacherPushService {
  static bool _firebaseReady = false;
  static StreamSubscription<String>? _tokenRefreshSub;
  static StreamSubscription<RemoteMessage>? _foregroundSub;
  static StreamSubscription<RemoteMessage>? _openedAppSub;

  static bool get isFirebaseReady => _firebaseReady;

  /// Initialize Firebase Core & register background handler early in main().
  static Future<void> initializeFirebase() async {
    if (_firebaseReady) return;
    try {
      if (Firebase.apps.isEmpty) {
        await Firebase.initializeApp();
      }
      FirebaseMessaging.onBackgroundMessage(teacherFirebaseBackgroundHandler);
      _firebaseReady = true;
    } catch (_) {
      _firebaseReady = false;
    }
  }

  /// Request permission, obtain real FCM token, register on backend, and listen for foreground/background taps.
  static Future<String?> syncRealFcmTokenAndListeners({
    required void Function(RemoteMessage message) onForegroundMessage,
    required void Function(Map<String, dynamic> data, String? type) onNotificationTap,
  }) async {
    if (!_firebaseReady) {
      await initializeFirebase();
    }
    if (!_firebaseReady) return null;

    try {
      final messaging = FirebaseMessaging.instance;
      await messaging.requestPermission(
        alert: true,
        badge: true,
        sound: true,
      );

      final platform = kIsWeb
          ? 'web'
          : (Platform.isIOS ? 'ios' : 'android');

      final token = await messaging.getToken();
      if (token != null && token.trim().length >= 20) {
        await TeacherApiService.registerDeviceToken(
          deviceToken: token.trim(),
          platform: platform,
        );
      }

      await _tokenRefreshSub?.cancel();
      _tokenRefreshSub = messaging.onTokenRefresh.listen((newToken) {
        if (newToken.trim().length >= 20) {
          TeacherApiService.registerDeviceToken(
            deviceToken: newToken.trim(),
            platform: platform,
          );
        }
      });

      await _foregroundSub?.cancel();
      _foregroundSub = FirebaseMessaging.onMessage.listen(onForegroundMessage);

      await _openedAppSub?.cancel();
      _openedAppSub = FirebaseMessaging.onMessageOpenedApp.listen((msg) {
        final type = (msg.data['type'] ?? '').toString();
        onNotificationTap(msg.data, type.isEmpty ? null : type);
      });

      // Handle notification tap that launched the app from terminated state
      final initialMsg = await messaging.getInitialMessage();
      if (initialMsg != null) {
        final type = (initialMsg.data['type'] ?? '').toString();
        onNotificationTap(initialMsg.data, type.isEmpty ? null : type);
      }

      return token;
    } catch (_) {
      return null;
    }
  }

  static Future<void> disposeListeners() async {
    await _tokenRefreshSub?.cancel();
    await _foregroundSub?.cancel();
    await _openedAppSub?.cancel();
    _tokenRefreshSub = null;
    _foregroundSub = null;
    _openedAppSub = null;
  }

  /// Route a notification click to the exact target screen (Item 165).
  static void routeNotificationTap(
    NavigatorState navigator, {
    required String? type,
    required Map<String, dynamic> data,
    VoidCallback? onCountsChanged,
  }) {
    final normalizedType = (type ?? data['type'] ?? '').toString().toLowerCase();

    if (normalizedType == 'chat_message') {
      final senderId = int.tryParse('${data['sender_user_id'] ?? ''}');
      if (senderId != null && senderId > 0) {
        final senderName = (data['sender_name'] ?? 'ব্যবহারকারী').toString();
        final senderRole = (data['sender_role'] ?? '').toString();
        final roleBn = switch (senderRole) {
          'teacher' => 'শিক্ষক',
          'institution_admin' => 'প্রতিষ্ঠান অ্যাডমিন',
          'student' => 'শিক্ষার্থী',
          _ => 'ব্যবহারকারী',
        };
        navigator.push(
          MaterialPageRoute(
            builder: (_) => InAppChatRoomScreen(
              peerUserId: senderId,
              peerName: senderName,
              peerRoleBn: roleBn,
            ),
          ),
        );
        return;
      }
      navigator.push(
        MaterialPageRoute(
          builder: (_) => NotificationMessagingScreen(
            initialTab: 1,
            onCountsChanged: onCountsChanged,
          ),
        ),
      );
      return;
    }

    if (normalizedType == 'teacher_leave_status') {
      navigator.push(
        MaterialPageRoute(builder: (_) => const TeacherLeaveScreen()),
      );
      return;
    }

    navigator.push(
      MaterialPageRoute(
        builder: (_) => NotificationMessagingScreen(
          initialTab: 0,
          onCountsChanged: onCountsChanged,
        ),
      ),
    );
  }
}
