import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
    TeacherApiService.authToken = 'teacher-qr-token';
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  test('Item 37: AndroidManifest declares CAMERA permission for QR scanning', () {
    final manifest = File('android/app/src/main/AndroidManifest.xml').readAsStringSync();
    expect(manifest.contains('android.permission.CAMERA'), isTrue);
  });

  test('Items 38, 39, 45 & Offline vs Server Verified Status: Offline QR is strictly offline_queued (success=false, isOfflinePending=true); Server verified is server_verified', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    // 1. Offline QR scan -> MUST NOT return success=true; MUST return offline_queued + isOfflinePending=true
    TeacherApiService.setServerOrigin('http://127.0.0.1:1', enforceProductionHttps: false);
    final offlineRes = await TeacherApiService.scanQrAttendance(
      qrData: 'EQ1:10:1:1999999999:abcdef1234567890',
      date: '2026-12-24',
    );
    expect(offlineRes.success, isFalse);
    expect(offlineRes.isOfflinePending, isTrue);
    expect(offlineRes.data?['verification_status'], 'offline_queued');
    expect(offlineRes.data?['server_verified'], isFalse);

    // 2. Online server-verified QR scan -> success=true, isOfflinePending=false, server_verified
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));

    int mode = 0; // 0=verified, 1=wrong_institution, 2=forged
    server.listen((req) async {
      req.response.headers.contentType = ContentType.json;
      if (req.uri.path == '/api/teacher/qr-attendance/scan') {
        if (mode == 0) {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'duplicate': false,
            'server_verified': true,
            'verification_status': 'server_verified',
            'verified_by': 'signed_qr',
            'date': '2026-12-24',
            'time': '08:45:00 AM',
            'attendance_status': 'present',
            'student': {'id': 10, 'name': 'তানভীর', 'roll_number': 1},
          }));
        } else if (mode == 1) {
          req.response.statusCode = 403;
          req.response.write(jsonEncode({
            'success': false,
            'error_code': 'wrong_institution',
            'message': 'ভিন্ন প্রতিষ্ঠানের QR কোড।',
          }));
        } else {
          req.response.statusCode = 422;
          req.response.write(jsonEncode({
            'success': false,
            'error_code': 'forged',
            'message': 'অবৈধ বা জাল QR কোড।',
          }));
        }
      } else {
        req.response.statusCode = 404;
      }
      await req.response.close();
    });

    TeacherApiService.setServerOrigin('http://127.0.0.1:${server.port}', enforceProductionHttps: false);

    final verifiedRes = await TeacherApiService.scanQrAttendance(
      qrData: 'EQ1:10:1:1999999999:abcdef1234567890',
      date: '2026-12-24',
    );
    expect(verifiedRes.success, isTrue);
    expect(verifiedRes.isOfflinePending, isFalse);
    expect(verifiedRes.data?['verification_status'], 'server_verified');

    mode = 1;
    final wrongInst = await TeacherApiService.scanQrAttendance(qrData: 'EQ1:99:2:1999999999:0000');
    expect(wrongInst.success, isFalse);
    expect(wrongInst.errorCode, 'wrong_institution');

    mode = 2;
    final forged = await TeacherApiService.scanQrAttendance(qrData: 'INVALID-QR');
    expect(forged.success, isFalse);
    expect(forged.errorCode, 'forged');
  });
}
