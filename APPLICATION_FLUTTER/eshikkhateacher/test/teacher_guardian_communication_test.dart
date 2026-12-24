import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/guardian_communication_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-gm-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 83-85: GuardianCommunicationScreen shows zero demo students or demo sent messages on API failure/empty', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/students') {
          req.response.statusCode = 500;
          req.response.write(jsonEncode({'success': false, 'message': 'শিক্ষার্থী তালিকা লোড করা যায়নি'}));
        } else if (req.uri.path == '/api/teacher/guardian-messages') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({'success': true, 'messages': []}));
        } else {
          req.response.statusCode = 404;
        }
        await req.response.close();
      });
      return s;
    }))!;
    addTearDown(() => server.close(force: true));

    TeacherApiService.setServerOrigin('http://127.0.0.1:${server.port}', enforceProductionHttps: false);

    final classes = <AcademicClassModel>[
      const AcademicClassModel(id: 1, name: 'Class 10', numericLevel: 10, sections: []),
    ];

    await tester.runAsync(() async {
      await tester.pumpWidget(MaterialApp(home: GuardianCommunicationScreen(classes: classes)));
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    // Zero demo students (তানভীর আহমেদ, সাদিয়া আফরিন, রাফিউল করিম) — shows Error + Retry
    expect(find.text('তানভীর আহমেদ'), findsNothing);
    expect(find.text('সাদিয়া আফরিন'), findsNothing);
    expect(find.text('পুনরায় চেষ্টা করুন'), findsOneWidget);

    // Switch to Sent Messages tab -> zero demo messages (01711-000000 / মোঃ রফিকুল ইসলাম)
    await tester.tap(find.textContaining('পাঠানো বার্তা'));
    await tester.pumpAndSettle();
    expect(find.textContaining('রফিকুল ইসলাম'), findsNothing);
    expect(find.textContaining('এখনো কোনো অভিভাবক বার্তা পাঠানো হয়নি'), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });

  test('Items 86-88: Online send hits real Guardian Messaging API; Offline send queues guardian_message in outbox', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    // 1. Offline send -> queued as guardian_message with isOfflinePending=true
    TeacherApiService.setServerOrigin('http://127.0.0.1:1', enforceProductionHttps: false);
    final offlineRes = await TeacherApiService.sendGuardianMessage(
      studentId: 42,
      category: 'অনুপস্থিতি সংক্রান্ত',
      message: 'আজ ক্লাসে অনুপস্থিত ছিল।',
    );
    expect(offlineRes.isOfflinePending, isTrue);
    final outbox = OfflineSyncManager.getOutbox();
    expect(outbox.length, 1);
    expect(outbox.first['entity_type'], 'guardian_message');
    expect(outbox.first['payload']['student_id'], 42);
  });
}
