import 'dart:convert';
import 'dart:io';

import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/syllabus_progress_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-syllabus-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 109-115: Zero 8 demo chapters, real server progress percentage, and offline Pending Sync queue', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/syllabus-chapters' && req.method == 'GET') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'chapters': [],
            'summary': {
              'total': 0,
              'completed': 0,
              'in_progress': 0,
              'pending': 0,
              'completion_percentage': 0,
              'by_class_subject': [],
            },
          }));
        } else {
          req.response.statusCode = 404;
        }
        await req.response.close();
      });
      return s;
    }))!;
    addTearDown(() => server.close(force: true));

    TeacherApiService.setServerOrigin(
      'http://127.0.0.1:${server.port}',
      enforceProductionHttps: false,
    );

    await tester.runAsync(() async {
      await tester.pumpWidget(
        const MaterialApp(
          home: SyllabusProgressScreen(
            classes: [
              AcademicClassModel(id: 1, name: 'Class 9', numericLevel: 9, sections: []),
            ],
          ),
        ),
      );
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    // Zero 8 hardcoded demo chapters!
    expect(find.textContaining('সেট ও ফাংশন'), findsNothing);
    expect(find.textContaining('জ্যামিতি ও সরলরেখা'), findsNothing);
    expect(find.text('0%'), findsOneWidget);
    expect(find.text('এখনও কোনো সিলেবাস অধ্যায় যুক্ত করা হয়নি।'), findsOneWidget);

    // Offline create queues syllabus_progress with isOfflinePending=true
    await tester.runAsync(() async {
      TeacherApiService.setServerOrigin('http://127.0.0.1:1', enforceProductionHttps: false);
      final res = await TeacherApiService.createSyllabusChapter(
        subject: 'পদার্থবিজ্ঞান',
        chapter: 'অধ্যায় ১: ভৌত রাশি',
        classId: 1,
        status: 'in_progress',
      );
      expect(res.isOfflinePending, isTrue);
      final outbox = OfflineSyncManager.getOutbox();
      expect(outbox.any((m) => m['entity_type'] == 'syllabus_progress'), isTrue);
    });

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
