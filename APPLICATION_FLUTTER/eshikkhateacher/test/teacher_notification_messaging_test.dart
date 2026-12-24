import 'dart:io';

import 'package:eshikkhateacher/screens/notification_messaging_screen.dart';
import 'package:eshikkhateacher/screens/teacher_leave_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:eshikkhateacher/services/teacher_push_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-msg-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Item 165: Notification click routes to Chat Room or Leave Screen', (tester) async {
    final navKey = GlobalKey<NavigatorState>();
    await tester.pumpWidget(
      MaterialApp(
        navigatorKey: navKey,
        home: const Scaffold(body: Text('Home')),
      ),
    );

    TeacherPushService.routeNotificationTap(
      navKey.currentState!,
      type: 'chat_message',
      data: {'sender_user_id': 42, 'sender_name': 'সহকর্মী শিক্ষক', 'sender_role': 'teacher'},
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.byType(InAppChatRoomScreen), findsOneWidget);
    expect(find.text('সহকর্মী শিক্ষক'), findsOneWidget);

    navKey.currentState!.pop();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    TeacherPushService.routeNotificationTap(
      navKey.currentState!,
      type: 'teacher_leave_status',
      data: const {},
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.byType(TeacherLeaveScreen), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });

  test('Item 175: Offline chat message queues as chat_message with isOfflinePending=true', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    TeacherApiService.setServerOrigin('http://127.0.0.1:1', enforceProductionHttps: false);
    final res = await TeacherApiService.sendChatMessage(
      receiverUserId: 99,
      body: 'অফলাইন বার্তা পরীক্ষা',
    );
    expect(res.isOfflinePending, isTrue);
    final outbox = OfflineSyncManager.getOutbox();
    expect(outbox.any((m) => m['entity_type'] == 'chat_message'), isTrue);
  });
}
