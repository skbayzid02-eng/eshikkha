import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-hw-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  test('Offline PUT Homework Edit queues reliably in OfflineSyncManager with operation=update and homework id', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    // Offline server (closed port)
    TeacherApiService.setServerOrigin('http://127.0.0.1:1', enforceProductionHttps: false);

    final res = await TeacherApiService.updateHomework(
      homeworkId: 77,
      subject: 'Physics',
      bookName: 'Physics 1st Paper',
      chapterName: 'Chapter 4',
      pageNumber: '112-115',
      title: 'Updated Lab Homework',
      description: 'Updated exercises',
      assignedDate: '2026-12-24',
      dueDate: '2026-12-28',
      totalMarks: 25,
    );

    expect(res.isOfflinePending, isTrue);

    final outbox = OfflineSyncManager.getOutbox();
    expect(outbox.length, 1);
    expect(outbox.first['entity_type'], 'homework');
    expect(outbox.first['operation'], 'update');
    expect(outbox.first['payload']['id'], 77);
    expect(outbox.first['payload']['title'], 'Updated Lab Homework');
    expect(outbox.first['payload']['book_name'], 'Physics 1st Paper');
    expect(outbox.first['payload']['total_marks'], 25);
  });
}
