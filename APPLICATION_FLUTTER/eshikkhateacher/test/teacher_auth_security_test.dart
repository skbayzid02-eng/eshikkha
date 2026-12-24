import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhateacher/main.dart';
import 'package:eshikkhateacher/screens/teacher_login_screen.dart';
import 'package:eshikkhateacher/services/http_transport.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';
import 'package:eshikkhateacher/services/teacher_secure_token_storage.dart';

void main() {
  setUp(() {
    TeacherApiService.clearSession();
    TeacherApiService.setServerOrigin(TeacherApiService.productionServerOrigin);
  });

  tearDown(() {
    TeacherApiService.clearSession();
    TeacherApiService.setServerOrigin(TeacherApiService.productionServerOrigin);
  });

  test('Items 1, 2 & 3: Production HTTPS default, no LAN auto-discovery, and mandatory health check before saving URL', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    // 1. Default origin is production HTTPS domain (no 192.168.0.7 / eshikkha.test)
    expect(TeacherApiService.productionServerOrigin.startsWith('https://'), isTrue);
    expect(TeacherApiService.productionServerOrigin.contains('192.168.'), isFalse);
    expect(TeacherApiService.productionServerOrigin.contains('eshikkha.test'), isFalse);

    // Rejects LAN IPs and plain HTTP in strict production mode
    expect(
      TeacherApiService.isAllowedServerOrigin('http://192.168.0.7/eshikkha/public', enforceProductionHttps: true),
      isFalse,
    );
    expect(
      TeacherApiService.isAllowedServerOrigin('http://eshikkha.test', enforceProductionHttps: true),
      isFalse,
    );
    expect(
      TeacherApiService.isAllowedServerOrigin('https://eshikkha.edu.bd', enforceProductionHttps: true),
      isTrue,
    );

    // 2. Mandatory health check before saving server URL
    final badServer = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => badServer.close(force: true));
    badServer.listen((req) async {
      req.response.statusCode = 500;
      req.response.write(jsonEncode({'status': 'error'}));
      await req.response.close();
    });

    final prevOrigin = TeacherApiService.serverOrigin;
    final failSave = await TeacherApiService.verifyAndSetServerOrigin(
      'http://127.0.0.1:${badServer.port}',
      enforceProductionHttps: false,
    );
    expect(failSave.success, isFalse);
    expect(TeacherApiService.serverOrigin, prevOrigin);

    // Healthy server succeeds and saves origin
    final goodServer = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => goodServer.close(force: true));
    goodServer.listen((req) async {
      req.response.headers.contentType = ContentType.json;
      if (req.uri.path == '/api/health') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({'status': 'online'}));
      } else {
        req.response.statusCode = 404;
      }
      await req.response.close();
    });

    final okSave = await TeacherApiService.verifyAndSetServerOrigin(
      'http://127.0.0.1:${goodServer.port}',
      enforceProductionHttps: false,
    );
    expect(okSave.success, isTrue);
    expect(TeacherApiService.serverOrigin, 'http://127.0.0.1:${goodServer.port}');
  });

  test('Items 4, 6 & 7: Secure token storage, real profile/institution verification, and distinct error types', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    int mode = 0; // 0=ok, 1=wrongPass, 2=inactive, 3=notActivated, 4=server500
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));

    server.listen((req) async {
      req.response.headers.contentType = ContentType.json;
      if (req.uri.path == '/api/teacher/login') {
        if (mode == 0) {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'token': '99|TeacherSecretTokenXYZ',
            'teacher': {
              'id': 12,
              'user_id': 55,
              'name': 'ড. কামরুল হাসান',
              'employee_id': 'TCH-012',
              'designation': 'সহযোগী অধ্যাপক',
              'department': 'পদার্থবিজ্ঞান',
            },
            'institution': {
              'id': 3,
              'name': 'ঢাকা মডেল কলেজ',
              'code': 'DMC-03',
            },
          }));
        } else if (mode == 1) {
          req.response.statusCode = 401;
          req.response.write(jsonEncode({
            'success': false,
            'error_code': 'invalid_credentials',
            'message': 'ইমেইল/আইডি অথবা পাসওয়ার্ড সঠিক নয়।',
          }));
        } else if (mode == 2) {
          req.response.statusCode = 403;
          req.response.write(jsonEncode({
            'success': false,
            'error_code': 'account_inactive',
            'message': 'আপনার শিক্ষক অ্যাকাউন্টটি নিষ্ক্রিয় রয়েছে।',
          }));
        } else if (mode == 3) {
          req.response.statusCode = 403;
          req.response.write(jsonEncode({
            'success': false,
            'error_code': 'account_not_activated',
            'message': 'আপনার শিক্ষক অ্যাকাউন্টটি এখনো সক্রিয় করা হয়নি।',
          }));
        } else {
          req.response.statusCode = 500;
          req.response.write(jsonEncode({'success': false, 'message': 'Internal Server Error'}));
        }
      } else if (req.uri.path == '/api/teacher/profile') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({
          'success': true,
          'teacher': {
            'id': 12,
            'user_id': 55,
            'name': 'ড. কামরুল হাসান (সার্ভার যাচাইকৃত)',
            'employee_id': 'TCH-012',
          },
          'institution': {
            'id': 3,
            'name': 'ঢাকা মডেল কলেজ',
            'code': 'DMC-03',
          },
        }));
      } else {
        req.response.statusCode = 404;
      }
      await req.response.close();
    });

    TeacherApiService.setServerOrigin('http://127.0.0.1:${server.port}', enforceProductionHttps: false);

    // 1. Successful login stores token in encrypted vault (never plaintext in store.json)
    final ok = await TeacherApiService.login('TCH-012', 'secret123');
    expect(ok.success, isTrue);
    expect(TeacherApiService.currentTeacher?.name, 'ড. কামরুল হাসান');
    expect(TeacherApiService.currentInstitution?.name, 'ঢাকা মডেল কলেজ');
    expect(readLocalValue('eshikkha_teacher_token'), isNull);
    final rawVault = TeacherSecureTokenStorage.readRawVaultForTesting();
    expect(rawVault, isNotNull);
    expect(rawVault!.contains('TeacherSecretTokenXYZ'), isFalse);

    // 2. fetchProfile verifies live Teacher Profile & Institution from server
    final prof = await TeacherApiService.fetchProfile();
    expect(prof.success, isTrue);
    expect(TeacherApiService.currentTeacher?.name, 'ড. কামরুল হাসান (সার্ভার যাচাইকৃত)');

    // 3. Distinct error types for wrong password, inactive account, unactivated account, and server 500
    mode = 1;
    expect((await TeacherApiService.login('TCH-012', 'wrong123')).errorType, TeacherAuthErrorType.invalidCredentials);

    mode = 2;
    expect((await TeacherApiService.login('TCH-012', 'secret123')).errorType, TeacherAuthErrorType.accountInactive);

    mode = 3;
    expect((await TeacherApiService.login('TCH-012', 'secret123')).errorType, TeacherAuthErrorType.accountNotActivated);

    mode = 4;
    expect((await TeacherApiService.login('TCH-012', 'secret123')).errorType, TeacherAuthErrorType.server);
  });

  testWidgets('Item 5: Centralized 401 session expiry logs out and redirects to TeacherLoginScreen', (tester) async {
    TeacherApiService.authToken = 'expired-token';
    TeacherApiService.initSession();
    TeacherApiService.authToken = 'expired-token';

    await tester.pumpWidget(const EShikkhaTeacherApp());
    await tester.pump();

    // Trigger centralized 401 unauthorized handler
    TeacherApiService.handleUnauthorizedResponse();
    await tester.pumpAndSettle();

    expect(TeacherApiService.authToken, isNull);
    expect(find.byType(TeacherLoginScreen), findsOneWidget);
    expect(find.textContaining('সেশনের মেয়াদ শেষ হয়ে গেছে'), findsOneWidget);
  });
}
