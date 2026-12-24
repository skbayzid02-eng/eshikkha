import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/main.dart';
import 'package:eshikkhastudent/screens/student_dashboard_screen.dart';
import 'package:eshikkhastudent/screens/student_login_screen.dart';
import 'package:eshikkhastudent/screens/student_register_screen.dart';
import 'package:eshikkhastudent/services/api_service.dart';
import 'package:eshikkhastudent/services/student_http_helper.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';

void main() {
  setUp(() {
    AppLanguage.changeLanguage('en');
    ApiService.clearSession();
    ApiService.lastLoginError = null;
    ApiService.lastLoginErrorType = AuthErrorType.none;
    ApiService.onSessionExpired = null;
  });

  tearDown(() {
    ApiService.clearSession();
    ApiService.onSessionExpired = null;
  });

  test('1 & 3 & 9: No hardcoded default student ID 2; session save/restore persists actual ID without storing password', () {
    expect(ApiService.currentStudentId, 0);
    expect(ApiService.hasSavedSession, isFalse);

    const dashboard = StudentDashboardScreen();
    expect(dashboard.studentId, 0);

    // Simulate successful login for student ID 42
    ApiService.currentAuthToken = 'secure-sanctum-token-42';
    ApiService.currentStudentId = 42;
    ApiService.currentStudentData = {'id': 42, 'name': 'Nabila Akter'};
    ApiService.saveSession();

    expect(ApiService.hasSavedSession, isTrue);

    // Re-initialize session (simulates app restart)
    ApiService.initSession();
    expect(ApiService.hasSavedSession, isTrue);
    expect(ApiService.currentAuthToken, 'secure-sanctum-token-42');
    expect(ApiService.currentStudentId, 42);

    // Ensure no password key exists in local storage
    expect(StudentOfflineSyncManager.readString('password'), isNull);
    expect(StudentOfflineSyncManager.readString('student_session_password'), isNull);

    // Clear session resets everything
    ApiService.clearSession();
    expect(ApiService.hasSavedSession, isFalse);
    expect(ApiService.currentStudentId, 0);
    expect(ApiService.currentAuthToken, isNull);
  });

  test('2 & 4 & 7 & 8: Live HTTP auth tests for distinct errors, duplicate register, actual ID, and 401 expiry', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    final originalOrigin = ApiService.serverOrigin;

    server.listen((HttpRequest req) async {
      final path = req.uri.path;
      final bodyStr = await utf8.decoder.bind(req).join();
      final body = bodyStr.isNotEmpty ? jsonDecode(bodyStr) as Map<String, dynamic> : <String, dynamic>{};

      req.response.headers.contentType = ContentType.json;

      if (path == '/api/student/login') {
        if (body['identifier'] == 'wrong@school.edu') {
          req.response.statusCode = 401;
          req.response.write(jsonEncode({
            'success': false,
            'error_code': 'invalid_credentials',
            'message': 'Invalid credentials',
          }));
        } else if (body['identifier'] == 'server-crash@school.edu') {
          req.response.statusCode = 500;
          req.response.write(jsonEncode({'message': 'Internal Server Error'}));
        } else if (body['school_code'] == 'BAD-CODE') {
          req.response.statusCode = 422;
          req.response.write(jsonEncode({
            'success': false,
            'error_code': 'invalid_school_code',
            'message': 'Invalid school code',
          }));
        } else {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'token': 'live-token-77',
            'student': {'id': 77, 'name': 'Sadia Rahman', 'email': body['identifier']},
          }));
        }
      } else if (path == '/api/student/register') {
        if (body['email'] == 'duplicate@school.edu') {
          req.response.statusCode = 409;
          req.response.write(jsonEncode({
            'success': false,
            'error_code': 'already_registered',
            'message': 'Already registered',
          }));
        } else {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'token': 'reg-token-88',
            'student': {'id': 88, 'name': body['name'], 'email': body['email']},
          }));
        }
      } else if (path == '/api/student/profile') {
        req.response.statusCode = 401;
        req.response.write(jsonEncode({'message': 'Unauthenticated.'}));
      } else if (path == '/api/student/logout') {
        req.response.statusCode = 200;
        req.response.write(jsonEncode({'success': true}));
      }
      await req.response.close();
    });

    addTearDown(() async {
      HttpOverrides.global = prevOverrides;
      ApiService.setServerOrigin(originalOrigin);
      await server.close(force: true);
    });

    ApiService.setServerOrigin('http://${server.address.address}:${server.port}');
    ApiService.initSession();

    // Wrong credentials -> AuthErrorType.credentials
    final badCreds = await ApiService.studentLogin(
      identifier: 'wrong@school.edu',
      password: 'password123',
    );
    expect(badCreds, isFalse);
    expect(ApiService.lastLoginErrorType, AuthErrorType.credentials);

    // Server 500 -> AuthErrorType.server (distinct from credentials!)
    final serverErr = await ApiService.studentLogin(
      identifier: 'server-crash@school.edu',
      password: 'password123',
    );
    expect(serverErr, isFalse);
    expect(ApiService.lastLoginErrorType, AuthErrorType.server);

    // Invalid school code -> AuthErrorType.validation
    final badSchool = await ApiService.studentLogin(
      identifier: 'sadia@school.edu',
      password: 'password123',
      schoolCode: 'BAD-CODE',
    );
    expect(badSchool, isFalse);
    expect(ApiService.lastLoginErrorType, AuthErrorType.validation);

    // Valid login -> uses actual student ID 77 (never 2)
    final okLogin = await ApiService.studentLogin(
      identifier: 'sadia@school.edu',
      password: 'password123',
      schoolCode: 'DMHS-101',
    );
    expect(okLogin, isTrue);
    expect(ApiService.currentStudentId, 77);
    expect(ApiService.currentAuthToken, 'live-token-77');

    // HTTP 401 on authenticated request triggers session expiry & clears session
    var expiryTriggered = false;
    ApiService.onSessionExpired = () {
      expiryTriggered = true;
    };
    final profileRes = await studentHttpGet(
      Uri.parse('${ApiService.studentBaseUrl}/profile'),
      headers: {
        'Accept': 'application/json',
        'Authorization': 'Bearer ${ApiService.currentAuthToken}',
      },
    );
    expect(profileRes.statusCode, 401);
    expect(expiryTriggered, isTrue);
    expect(ApiService.hasSavedSession, isFalse);
    expect(ApiService.currentStudentId, 0);

    // Registration returns actual student ID 88
    final regOk = await ApiService.studentRegister(
      name: 'Tahmid Hasan',
      email: 'tahmid@school.edu',
      password: 'password123',
      confirmPassword: 'password123',
      rollNumber: '10',
      className: 'Class 10',
      institutionName: 'Dhaka Model High School',
    );
    expect(regOk['success'], isTrue);
    expect(ApiService.currentStudentId, 88);

    // Duplicate registration returns 409 / AuthErrorType.duplicate
    final regDup = await ApiService.studentRegister(
      name: 'Tahmid Hasan',
      email: 'duplicate@school.edu',
      password: 'password123',
      confirmPassword: 'password123',
      rollNumber: '10',
      className: 'Class 10',
      institutionName: 'Dhaka Model High School',
    );
    expect(regDup['success'], isFalse);
    expect(regDup['error_type'], AuthErrorType.duplicate);

    // Logout clears session cleanly
    await ApiService.studentLogout();
    expect(ApiService.hasSavedSession, isFalse);
    expect(ApiService.currentStudentId, 0);
  });

  testWidgets('5, 6 & 10: Login & Register screens validate min-6 password, confirm password, and school code / student ID', (WidgetTester tester) async {
    tester.view.physicalSize = const Size(800, 1400);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(() {
      tester.view.resetPhysicalSize();
      tester.view.resetDevicePixelRatio();
    });

    // Test Login Screen validation
    await tester.pumpWidget(const MaterialApp(home: StudentLoginScreen()));
    await tester.pumpAndSettle();

    // Short student ID (< 3 chars)
    await tester.enterText(find.byType(TextField).at(0), 'ab');
    await tester.enterText(find.byType(TextField).at(2), '123456');
    await tester.tap(find.text('Login to Portal'));
    await tester.pumpAndSettle();
    expect(find.textContaining('at least 3 characters'), findsOneWidget);

    // Invalid school code format
    await tester.enterText(find.byType(TextField).at(0), 'student@school.edu');
    await tester.enterText(find.byType(TextField).at(1), '@@');
    await tester.tap(find.text('Login to Portal'));
    await tester.pumpAndSettle();
    expect(find.textContaining('valid School Code'), findsOneWidget);

    // Password < 6 chars
    await tester.enterText(find.byType(TextField).at(1), 'DRMC-101');
    await tester.enterText(find.byType(TextField).at(2), '12345');
    await tester.tap(find.text('Login to Portal'));
    await tester.pumpAndSettle();
    expect(find.textContaining('at least 6 characters'), findsOneWidget);

    // Test Register Screen validation (password < 6 and confirm password mismatch)
    await tester.pumpWidget(const MaterialApp(home: StudentRegisterScreen()));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextField).at(0), 'Sadia Rahman');
    await tester.enterText(find.byType(TextField).at(1), 'sadia@school.edu');
    await tester.enterText(find.byType(TextField).at(2), 'Dhaka Model High School');
    await tester.enterText(find.byType(TextField).at(3), 'DMHS-101');

    // Select Class 1
    final classDropdown = find.byType(DropdownButtonFormField<String>).first;
    await tester.ensureVisible(classDropdown);
    await tester.tap(classDropdown);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Class 1 (প্রথম শ্রেণি)').last);
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextField).at(4), '12');
    await tester.enterText(find.byType(TextField).at(5), '12345');
    await tester.enterText(find.byType(TextField).at(6), '12345');

    final registerBtn = find.text('Complete Registration');
    await tester.ensureVisible(registerBtn);
    await tester.tap(registerBtn);
    await tester.pumpAndSettle();
    expect(find.textContaining('at least 6 characters'), findsOneWidget);

    // Confirm password mismatch
    await tester.enterText(find.byType(TextField).at(5), 'secret123');
    await tester.enterText(find.byType(TextField).at(6), 'other123');
    await tester.tap(registerBtn);
    await tester.pumpAndSettle();
    expect(find.textContaining('Passwords do not match'), findsOneWidget);
  });

  testWidgets('8: Expired token redirects active app straight to StudentLoginScreen with session expired notice', (WidgetTester tester) async {
    tester.view.physicalSize = const Size(800, 1200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(() {
      tester.view.resetPhysicalSize();
      tester.view.resetDevicePixelRatio();
    });

    ApiService.currentAuthToken = 'expired-token-99';
    ApiService.currentStudentId = 99;
    ApiService.saveSession();

    await tester.pumpWidget(const EShikkhaStudentApp());
    await tester.pumpAndSettle();

    // App restored session -> Dashboard is visible
    expect(find.byType(StudentDashboardScreen), findsOneWidget);

    // Trigger 401 unauthorized handler
    ApiService.handleUnauthorizedResponse();
    await tester.pumpAndSettle();

    // Redirected to Login Screen with session expired message
    expect(find.byType(StudentLoginScreen), findsOneWidget);
    expect(find.textContaining('session has expired'), findsOneWidget);
  });
}
