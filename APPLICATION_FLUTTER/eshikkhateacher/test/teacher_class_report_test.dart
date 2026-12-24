import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-report-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  test('Items 71-79: submitClassReport sends subject, chapter, present/absent counts, homework & next plan; offline PUT queues cleanly', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    Map<String, dynamic>? receivedPost;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));

    server.listen((req) async {
      req.response.headers.contentType = ContentType.json;
      if (req.uri.path == '/api/teacher/class-reports' && req.method == 'POST') {
        final raw = await utf8.decoder.bind(req).join();
        receivedPost = jsonDecode(raw) as Map<String, dynamic>;
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'message': 'দৈনিক ক্লাস রিপোর্ট সফলভাবে জমা দেওয়া হয়েছে!',
          'report': {
            'id': 33,
            'academic_class_id': 1,
            'subject_name': receivedPost!['subject_name'],
            'chapter_name': receivedPost!['chapter_name'],
            'period_number': 2,
            'date': '2026-12-24',
            'class_conducted': true,
            'present_count': 28,
            'absent_count': 4,
          },
        }));
      } else {
        req.response.statusCode = 404;
      }
      await req.response.close();
    });

    TeacherApiService.setServerOrigin('http://127.0.0.1:${server.port}', enforceProductionHttps: false);

    final created = await TeacherApiService.submitClassReport(
      academicClassId: 1,
      sectionId: 11,
      subjectName: 'Physics',
      bookName: 'Physics 1st Paper',
      chapterName: 'Chapter 5',
      date: '2026-12-24',
      periodNumber: 2,
      classConducted: true,
      topicsCovered: 'Work, Energy & Power',
      homeworkAssigned: 'Exercise 5.1 to 5.5',
      nextClassPlan: 'Conservation of Energy',
      presentCount: 28,
      absentCount: 4,
    );

    expect(created.success, isTrue);
    expect(receivedPost?['subject_name'], 'Physics');
    expect(receivedPost?['chapter_name'], 'Chapter 5');
    expect(receivedPost?['present_count'], 28);
    expect(receivedPost?['absent_count'], 4);
    expect(receivedPost?['homework_assigned'], 'Exercise 5.1 to 5.5');
    expect(receivedPost?['next_class_plan'], 'Conservation of Energy');

    // Offline PUT edit queues cleanly with operation=update & report id
    await server.close(force: true);
    final offlineEdit = await TeacherApiService.updateClassReport(
      reportId: 33,
      subjectName: 'Physics',
      date: '2026-12-24',
      periodNumber: 2,
      classConducted: true,
      presentCount: 29,
      absentCount: 3,
    );
    expect(offlineEdit.isOfflinePending, isTrue);
    final outbox = OfflineSyncManager.getOutbox();
    expect(outbox.length, 1);
    expect(outbox.first['entity_type'], 'class_report');
    expect(outbox.first['operation'], 'update');
    expect(outbox.first['payload']['id'], 33);
  });
}
