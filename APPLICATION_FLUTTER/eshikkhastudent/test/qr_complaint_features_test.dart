import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/models/textbook_model.dart';
import 'package:eshikkhastudent/screens/live_classroom_screen.dart';
import 'package:eshikkhastudent/screens/settings_screen.dart';
import 'package:eshikkhastudent/services/api_service.dart';

void main() {
  TextbookModel dummyBook() => TextbookModel(
        id: 1,
        classLevel: 11,
        className: 'Class 11',
        classNameBn: 'একাদশ শ্রেণি',
        title: 'পদার্থবিজ্ঞান ১ম পত্র',
        englishTitle: 'Physics 1st Paper',
        subject: 'Physics',
        coverColorStart: const Color(0xFF2563EB),
        coverColorEnd: const Color(0xFF1D4ED8),
        icon: Icons.science_rounded,
        author: 'NCTB',
        edition: '2026',
        totalPages: 320,
        hasPdf: true,
        chaptersCount: 0,
        chapters: const [],
      );

  setUp(() {
    ApiService.clearSession();
    ApiService.currentAuthToken = 'test-student-token';
    ApiService.currentStudentId = 101;
    ApiService.currentStudentData = {
      'id': 101,
      'name': 'নুসরাত জাহান',
      'phone': '01812345678',
      'email': 'nusrat@student.edu',
    };
    ApiService.currentGuardianProfile = null;
    AppLanguage.changeLanguage('bn');
  });

  test('Items 68 & 69: QR code requires server-verified EQ1 token and never uses offline demo fallback', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    // 1. Server returns valid signed EQ1 token
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));

    bool returnUnsigned = false;
    server.listen((req) async {
      if (req.uri.path == '/api/student/qr-code') {
        req.response.statusCode = 200;
        req.response.headers.contentType = ContentType.json;
        req.response.write(jsonEncode({
          'success': true,
          'qr_token': returnUnsigned
              ? 'ESHIKKHA:STUDENT:101:FAKE'
              : 'EQ1:101:5:1999999999:abcdef1234567890',
          'expires_in_seconds': 300,
          'student': {'id': 101, 'name': 'নুসরাত জাহান'},
        }));
      } else {
        req.response.statusCode = 404;
      }
      await req.response.close();
    });

    final originalOrigin = ApiService.serverOrigin;
    addTearDown(() => ApiService.setServerOrigin(originalOrigin));
    ApiService.setServerOrigin('http://127.0.0.1:${server.port}');

    final validQr = await ApiService.getStudentQrCode();
    expect(validQr['success'], isTrue);
    expect(validQr['qr_token'].toString().startsWith('EQ1:'), isTrue);

    // 2. Server returns forged/unsigned non-EQ1 token -> rejected
    returnUnsigned = true;
    final unsignedQr = await ApiService.getStudentQrCode();
    expect(unsignedQr['success'], isFalse);
    expect(unsignedQr['qr_token'], isNull);

    // 3. Server unreachable -> returns failure, never generates offline demo QR
    await server.close(force: true);
    final offlineQr = await ApiService.getStudentQrCode();
    expect(offlineQr['success'], isFalse);
    expect(offlineQr['qr_token'], isNull);
    expect(offlineQr['offline_fallback'], isNull);
  });

  test('Items 71, 72 & 73: Complaint validation/upload and real teachers directory with no demo fallback', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    Map<String, dynamic>? receivedComplaintBody;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));

    bool emptyTeachers = false;
    server.listen((req) async {
      if (req.uri.path == '/api/student/complaints' && req.method == 'POST') {
        final raw = await utf8.decoder.bind(req).join();
        receivedComplaintBody = jsonDecode(raw) as Map<String, dynamic>;
        req.response.statusCode = 201;
        req.response.headers.contentType = ContentType.json;
        req.response.write(jsonEncode({
          'success': true,
          'message': 'অভিযোগ জমা হয়েছে',
          'complaint': {'ticket_no': 'CMP-2026-0001'},
        }));
      } else if (req.uri.path == '/api/student/teachers') {
        req.response.statusCode = 200;
        req.response.headers.contentType = ContentType.json;
        req.response.write(jsonEncode({
          'success': true,
          'teachers': emptyTeachers
              ? []
              : [
                  {
                    'id': 44,
                    'name': 'মোঃ সাইফুল ইসলাম',
                    'bangla_name': 'মোঃ সাইফুল ইসলাম',
                    'subject': 'রসায়ন',
                    'designation': 'প্রভাষক',
                  },
                ],
        }));
      } else {
        req.response.statusCode = 404;
      }
      await req.response.close();
    });

    final originalOrigin = ApiService.serverOrigin;
    addTearDown(() => ApiService.setServerOrigin(originalOrigin));
    ApiService.setServerOrigin('http://127.0.0.1:${server.port}');

    // Client-side complaint validation
    final emptyErr = await ApiService.submitStudentComplaint(subject: '  ', description: '');
    expect(emptyErr['success'], isFalse);

    final tooManyErr = await ApiService.submitStudentComplaint(
      subject: 'Issue',
      description: 'Details',
      attachmentsBase64: List.generate(6, (i) => {'name': 'f$i.png', 'mime': 'image/png', 'data': 'AA=='}),
    );
    expect(tooManyErr['success'], isFalse);

    // Real complaint submission with attachment
    final okRes = await ApiService.submitStudentComplaint(
      subject: 'ফি রসিদ সমস্যা',
      description: 'রসিদ ডাউনলোড হচ্ছে না',
      attachmentsBase64: [
        {'name': 'receipt.png', 'mime': 'image/png', 'data': 'iVBORw0KGgo='},
      ],
    );
    expect(okRes['success'], isTrue);
    expect(receivedComplaintBody?['subject'], 'ফি রসিদ সমস্যা');
    expect((receivedComplaintBody?['attachments_base64'] as List).length, 1);

    // Real teachers fetched from API
    final teachers = await ApiService.getClassTeachers(studentId: 101);
    expect(teachers.length, 1);
    expect(teachers.first.name, 'মোঃ সাইফুল ইসলাম');

    // Empty teachers from server with fresh cache returns [] (no demo teachers)
    emptyTeachers = true;
    final emptyList = await ApiService.getClassTeachers(studentId: 999);
    expect(emptyList, isEmpty);
  });

  testWidgets('Item 70: LiveClassroomScreen validates active session and has no fake demo chat', (tester) async {
    // 1. No active session -> shows waiting/empty state
    await tester.pumpWidget(
      MaterialApp(
        home: LiveClassroomScreen(
          book: dummyBook(),
          teacherName: 'মোঃ সাইফুল ইসলাম',
        ),
      ),
    );
    expect(find.textContaining('কোনো সক্রিয় লাইভ ক্লাস সেশন'), findsOneWidget);
    expect(find.textContaining('৪২ জন যুক্ত'), findsNothing);
    expect(find.textContaining('তানভীর আহমেদ'), findsNothing);

    // 2. Valid active session -> shows LIVE badge and empty Q&A prompt
    await tester.pumpWidget(
      MaterialApp(
        home: LiveClassroomScreen(
          book: dummyBook(),
          teacherName: 'মোঃ সাইফুল ইসলাম',
          meetingId: '987 654 3210',
          passcode: 'phy2026',
        ),
      ),
    );
    expect(find.text('LIVE'), findsOneWidget);
    expect(find.textContaining('এখনো কোনো প্রশ্ন পাঠানো হয়নি'), findsOneWidget);
    expect(find.textContaining('৪২ জন যুক্ত'), findsNothing);
  });

  testWidgets('Item 74: SettingsScreen shows real logged-in profile and persists language switch', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: SettingsScreen()));

    expect(find.textContaining('নুসরাত জাহান'), findsOneWidget);
    expect(find.textContaining('01812345678'), findsOneWidget);
    expect(find.textContaining('রফিকুল ইসলাম চৌধুরী'), findsNothing);
    expect(find.textContaining('01711000000'), findsNothing);

    // Switch language to English and verify persistence
    await tester.tap(find.text('English (International)'));
    await tester.pumpAndSettle();
    expect(AppLanguage.isEnglish, isTrue);

    AppLanguage.current.value = 'bn';
    AppLanguage.loadSavedLanguage();
    expect(AppLanguage.isEnglish, isTrue);
  });
}
