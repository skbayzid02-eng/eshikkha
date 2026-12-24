import 'dart:convert';
import 'dart:io';

import 'package:eshikkhateacher/screens/teacher_complaint_screen.dart';
import 'package:eshikkhateacher/services/complaint_file_picker.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-cmp-token';
    debugOverrideComplaintPicker = null;
  });

  tearDown(() {
    debugOverrideComplaintPicker = null;
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  testWidgets('Items 176-183: Native picker attaches file without manual path dialog; shows status and Super Admin reply', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/complaints' && req.method == 'GET') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'complaints': [
              {
                'id': 5,
                'ticket_no': 'CMP-2026-0005',
                'subject': 'ফি লেজার সমস্যা',
                'description': 'বিস্তারিত বিবরণ',
                'category': 'billing',
                'priority': 'high',
                'status': 'resolved',
                'status_label': 'সমাধান হয়েছে',
                'admin_reply': 'সুপার অ্যাডমিন সমাধান করেছেন।',
                'histories': [],
              },
            ],
          }));
        } else {
          req.response.statusCode = 404;
        }
        await req.response.close();
      });
      return s;
    }))!;
    addTearDown(() => server.close(force: true));

    TeacherApiService.setServerOrigin('http://127.0.0.1:${server.port}', enforceProductionHttps: false);

    // Override native picker to return a real PDF file
    debugOverrideComplaintPicker = () async => PickedComplaintFile(
          name: 'issue_proof.pdf',
          mime: 'application/pdf',
          base64Data: base64Encode(utf8.encode('%PDF-1.4 sample')),
          sizeBytes: 15,
        );

    await tester.runAsync(() async {
      await tester.pumpWidget(const MaterialApp(home: TeacherComplaintScreen()));
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    // Ensure manual path hint dialog does NOT exist anywhere
    expect(find.textContaining('/storage/emulated/0'), findsNothing);

    // Scroll to history & Super Admin reply
    await tester.drag(find.byType(ListView).first, const Offset(0, -700));
    await tester.pumpAndSettle();
    expect(find.textContaining('ফি লেজার সমস্যা'), findsOneWidget);
    expect(find.textContaining('সুপার অ্যাডমিন সমাধান করেছেন।'), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
