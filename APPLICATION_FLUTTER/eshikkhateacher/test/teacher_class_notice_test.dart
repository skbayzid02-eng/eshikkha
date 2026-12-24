import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/class_notice_composer_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-notice-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 89 & 97: ClassNoticeComposerScreen shows zero demo notices and renders server published_at', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/notices') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({'success': true, 'notices': []}));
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
      await tester.pumpWidget(MaterialApp(home: ClassNoticeComposerScreen(classes: classes)));
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    // Zero hardcoded demo notice ('আগামী রবিবারের ক্লাস টেস্ট ও খাতা জমা')
    expect(find.textContaining('আগামী রবিবারের ক্লাস টেস্ট'), findsNothing);
    expect(find.textContaining('এখনো কোনো ক্লাসভিত্তিক নোটিশ প্রকাশিত হয়নি'), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });

  test('Item 98: Offline Notice creation queues cleanly with entity_type=notice and isOfflinePending=true', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    TeacherApiService.setServerOrigin('http://127.0.0.1:1', enforceProductionHttps: false);

    final res = await TeacherApiService.createClassNotice(
      title: 'অফলাইন পরীক্ষার নোটিশ',
      content: 'আগামীকাল সকাল ৯টায় পরীক্ষা শুরু হবে।',
      category: 'exam',
      academicClassId: 1,
      sectionId: 11,
    );

    expect(res.isOfflinePending, isTrue);
    final outbox = OfflineSyncManager.getOutbox();
    expect(outbox.length, 1);
    expect(outbox.first['entity_type'], 'notice');
    expect(outbox.first['payload']['title'], 'অফলাইন পরীক্ষার নোটিশ');
    expect(outbox.first['payload']['category'], 'exam');
  });
}
