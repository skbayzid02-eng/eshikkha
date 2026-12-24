import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/teaching_materials_screen.dart';
import 'package:eshikkhateacher/services/material_file_picker.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'test-teacher-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  test('Item 107: MaterialFilePicker validates PDF/Image types and 10 MB size limit', () {
    final validPdf = Uint8List.fromList(utf8.encode('%PDF-1.4 sample content'));
    expect(
      MaterialFilePicker.validate(
        materialType: 'pdf',
        fileName: 'notes.pdf',
        bytes: validPdf,
        mimeType: 'application/pdf',
      ).valid,
      isTrue,
    );

    // Reject fake PDF without %PDF header
    final fakePdf = Uint8List.fromList(utf8.encode('not-a-pdf'));
    expect(
      MaterialFilePicker.validate(
        materialType: 'pdf',
        fileName: 'fake.pdf',
        bytes: fakePdf,
      ).valid,
      isFalse,
    );

    // Reject disallowed extension for image
    expect(
      MaterialFilePicker.validate(
        materialType: 'image',
        fileName: 'script.exe',
        bytes: Uint8List.fromList([1, 2, 3, 4]),
      ).valid,
      isFalse,
    );

    // Reject > 10 MB file
    final huge = Uint8List(MaterialFilePicker.maxFileSizeBytes + 1);
    huge[0] = 0x25;
    huge[1] = 0x50;
    huge[2] = 0x44;
    huge[3] = 0x46;
    expect(
      MaterialFilePicker.validate(
        materialType: 'pdf',
        fileName: 'huge.pdf',
        bytes: huge,
      ).valid,
      isFalse,
    );
  });

  testWidgets('Items 99-108: Zero demo materials, real server list, and offline Pending Sync queueing', (tester) async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final server = (await tester.runAsync(() async {
      final s = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      s.listen((req) async {
        req.response.headers.contentType = ContentType.json;
        if (req.uri.path == '/api/teacher/materials' && req.method == 'GET') {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'materials': [],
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
          home: TeachingMaterialsScreen(
            classes: [
              AcademicClassModel(id: 1, name: 'Class 9', numericLevel: 9, sections: []),
            ],
          ),
        ),
      );
      await Future<void>.delayed(const Duration(milliseconds: 250));
    });
    await tester.pumpAndSettle();

    // Zero hardcoded demo materials!
    expect(find.textContaining('সরলরেখার সূত্র'), findsNothing);
    expect(find.textContaining('ফ্রি বডি ডায়াগ্রাম'), findsNothing);
    expect(find.text('এখনও কোনো শিক্ষা উপকরণ আপলোড করা হয়নি।'), findsOneWidget);

    // Item 108: Offline upload queues as teaching_material with isOfflinePending=true
    await tester.runAsync(() async {
      TeacherApiService.setServerOrigin('http://127.0.0.1:1', enforceProductionHttps: false);
      final res = await TeacherApiService.createTeachingMaterial(
        title: 'অফলাইন পদার্থবিজ্ঞান নোট',
        subject: 'পদার্থবিজ্ঞান',
        type: 'pdf',
        classId: 1,
        fileName: 'physics.pdf',
        mimeType: 'application/pdf',
        fileBase64: base64Encode(utf8.encode('%PDF-1.4 offline')),
      );
      expect(res.isOfflinePending, isTrue);
      final outbox = OfflineSyncManager.getOutbox();
      expect(outbox.any((m) => m['entity_type'] == 'teaching_material'), isTrue);
    });

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 16));
  });
}
