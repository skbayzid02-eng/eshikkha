import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/models/student_model.dart';
import 'package:eshikkhastudent/models/textbook_model.dart';
import 'package:eshikkhastudent/screens/student_study_tab.dart';
import 'package:eshikkhastudent/services/api_service.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';

void main() {
  setUp(() {
    AppLanguage.changeLanguage('en');
    ApiService.clearSession();
    ApiService.lastHomeworkQueuedOffline = false;
    ApiService.lastHomeworkSubmitError = null;
  });

  tearDown(() {
    ApiService.clearSession();
  });

  test('44, 46, 47: Homework submission handles server success, 409 duplicate rejection, and offline Pending Sync', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    final originalOrigin = ApiService.serverOrigin;

    server.listen((HttpRequest req) async {
      req.response.headers.contentType = ContentType.json;
      if (req.uri.path == '/api/student/homework/10/submit') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({'success': true, 'message': 'Submitted'}));
      } else if (req.uri.path == '/api/student/homework/11/submit') {
        req.response.statusCode = 409;
        req.response.write(jsonEncode({
          'success': false,
          'error_code': 'duplicate_submission',
          'message': 'Already submitted',
        }));
      } else {
        req.response.statusCode = 422;
        req.response.write(jsonEncode({'success': false, 'message': 'Invalid attachment'}));
      }
      await req.response.close();
    });

    addTearDown(() async {
      HttpOverrides.global = prevOverrides;
      ApiService.setServerOrigin(originalOrigin);
      await server.close(force: true);
    });

    ApiService.setServerOrigin('http://${server.address.address}:${server.port}');
    ApiService.currentAuthToken = 'token-hw';
    ApiService.currentStudentId = 601;

    // 44: Online submission succeeds without offline pending flag
    final ok = await ApiService.submitHomework(10, answerText: 'Solved all problems');
    expect(ok, isTrue);
    expect(ApiService.lastHomeworkQueuedOffline, isFalse);

    // 47: Duplicate 409 returns false and does NOT queue offline
    final dup = await ApiService.submitHomework(11, answerText: 'Duplicate attempt');
    expect(dup, isFalse);
    expect(ApiService.lastHomeworkQueuedOffline, isFalse);
    expect(ApiService.lastHomeworkSubmitError, contains('Already submitted'));

    // 46: Offline/unreachable server queues mutation and sets Pending Sync flag
    await server.close(force: true);
    final offlineOk = await ApiService.submitHomework(12, answerText: 'Offline answer');
    expect(offlineOk, isTrue);
    expect(ApiService.lastHomeworkQueuedOffline, isTrue);
  });

  test('45 & 51 & 52: Safe download URL validation, sanitized file IDs, and Old vs New book edition distinction', () async {
    // 51: Safe URL checks
    expect(ApiService.isSafeDownloadUrl('https://school.eshikkha.edu.bd/storage/book.pdf'), isTrue);
    expect(ApiService.isSafeDownloadUrl('/storage/homework/file.pdf'), isTrue);
    expect(ApiService.isSafeDownloadUrl('javascript:alert(1)'), isFalse);
    expect(ApiService.isSafeDownloadUrl('file:///etc/passwd'), isFalse);
    expect(ApiService.isSafeDownloadUrl('https://example.com/../../secret'), isFalse);

    // 51: Path traversal ID sanitized safely
    await StudentOfflineSyncManager.saveDownloadedFile('../../evil_note', 'safe content');
    expect(StudentOfflineSyncManager.readDownloadedFile('../../evil_note'), 'safe content');
    StudentOfflineSyncManager.deleteDownloadedFile('../../evil_note');

    // 52: Old vs New book edition distinction
    final newBook = TextbookModel.fromJson({
      'id': 1,
      'class_level': 8,
      'title': 'গণিত ২০২৬',
      'edition': '২০২৬ শিক্ষাবর্ষ',
    });
    final oldBook = TextbookModel.fromJson({
      'id': 2,
      'class_level': 8,
      'title': 'গণিত ২০২৪',
      'edition': '২০২৪ শিক্ষাবর্ষ',
    });
    expect(newBook.editionYear, 2026);
    expect(newBook.isNewEdition, isTrue);
    expect(oldBook.editionYear, 2024);
    expect(oldBook.isNewEdition, isFalse);
  });

  testWidgets('46 & 48: StudentStudyTab displays Pending Sync status and Teacher Feedback clearly', (WidgetTester tester) async {
    tester.view.physicalSize = const Size(800, 1400);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(() {
      tester.view.resetPhysicalSize();
      tester.view.resetDevicePixelRatio();
    });

    final pendingHw = HomeworkItem(
      id: 101,
      subject: 'Mathematics',
      title: 'Offline Algebra Sheet',
      description: 'Solve Q1-Q5',
      dueDate: '2026-12-26',
      totalMarks: 20,
      status: 'pending_sync',
      colorTheme: 'blue',
    );

    final gradedHw = HomeworkItem(
      id: 102,
      subject: 'Physics',
      title: 'Optics Lab Report',
      description: 'Write observations',
      dueDate: '2026-12-20',
      totalMarks: 20,
      status: 'graded',
      colorTheme: 'orange',
      marksObtained: 19,
      teacherFeedback: 'Excellent diagrams and clear derivation!',
    );

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: StudentStudyTab(
            profile: null,
            studySubjects: const [],
            homeworks: [pendingHw, gradedHw],
            practicals: const [],
            routines: const [],
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Switch to Homework & Tasks tab
    await tester.tap(find.text('Homework & Tasks'));
    await tester.pumpAndSettle();

    // 46: Pending Sync badge visible
    expect(find.text('Pending Sync'), findsOneWidget);

    // 48: Open graded homework to verify teacher feedback & marks
    await tester.tap(find.text('Optics Lab Report'));
    await tester.pumpAndSettle();
    expect(find.text('19/20'), findsOneWidget);
    expect(find.text('Excellent diagrams and clear derivation!'), findsOneWidget);
  });
}
