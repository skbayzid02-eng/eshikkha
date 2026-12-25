import 'dart:ui';

import 'package:flutter/material.dart';

import 'localization/teacher_language.dart';
import 'screens/teacher_login_screen.dart';
import 'screens/teacher_shell_screen.dart';
import 'services/teacher_api_service.dart';
import 'services/teacher_error_reporting_service.dart';
import 'services/teacher_push_service.dart';
import 'services/teacher_secure_token_storage.dart';

final GlobalKey<NavigatorState> teacherNavigatorKey = GlobalKey<NavigatorState>();

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  FlutterError.onError = (FlutterErrorDetails details) {
    TeacherErrorReportingService.recordFlutterError(details);
  };
  PlatformDispatcher.instance.onError = (Object error, StackTrace stack) {
    TeacherErrorReportingService.recordError(error, stack, source: 'platform_dispatcher');
    return true;
  };
  // Item 238: Cap decoded image cache memory for low-RAM Android devices
  PaintingBinding.instance.imageCache.maximumSize = 80;
  PaintingBinding.instance.imageCache.maximumSizeBytes = 40 * 1024 * 1024;
  await TeacherSecureTokenStorage.hydrateFromPlatformVault();
  await TeacherPushService.initializeFirebase();
  TeacherApiService.initSession();
  TeacherLanguage.loadSavedLanguage();
  runApp(const EShikkhaTeacherApp());
}

class EShikkhaTeacherApp extends StatefulWidget {
  const EShikkhaTeacherApp({super.key});

  @override
  State<EShikkhaTeacherApp> createState() => _EShikkhaTeacherAppState();
}

class _EShikkhaTeacherAppState extends State<EShikkhaTeacherApp> {
  @override
  void initState() {
    super.initState();
    TeacherApiService.onSessionExpired = _handleSessionExpired;
  }

  @override
  void dispose() {
    if (TeacherApiService.onSessionExpired == _handleSessionExpired) {
      TeacherApiService.onSessionExpired = null;
    }
    super.dispose();
  }

  void _handleSessionExpired() {
    final nav = teacherNavigatorKey.currentState;
    if (nav == null) return;
    nav.pushAndRemoveUntil(
      MaterialPageRoute(
        builder: (_) => const TeacherLoginScreen(sessionExpired: true),
      ),
      (route) => false,
    );
  }

  @override
  Widget build(BuildContext context) {
    final hasSavedSession =
        TeacherApiService.authToken != null && TeacherApiService.authToken!.isNotEmpty;

    return ValueListenableBuilder<String>(
      valueListenable: TeacherLanguage.current,
      builder: (context, _, _) {
        return MaterialApp(
          navigatorKey: teacherNavigatorKey,
          title: TeacherLanguage.t('eShikkha Teacher', 'ই-শিক্ষা শিক্ষক'),
          debugShowCheckedModeBanner: false,
          theme: ThemeData(
            useMaterial3: true,
            colorScheme: ColorScheme.fromSeed(
              seedColor: const Color(0xFF059669),
              primary: const Color(0xFF059669),
              secondary: const Color(0xFF0D9488),
              surface: Colors.white,
            ),
            scaffoldBackgroundColor: const Color(0xFFF8FAFC),
            appBarTheme: const AppBarTheme(
              backgroundColor: Colors.white,
              foregroundColor: Color(0xFF0F172A),
              elevation: 0,
              centerTitle: false,
            ),
            cardTheme: CardThemeData(
              elevation: 0,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(16),
                side: const BorderSide(color: Color(0xFFE2E8F0)),
              ),
              color: Colors.white,
            ),
          ),
          home: hasSavedSession ? const TeacherShellScreen() : const TeacherLoginScreen(),
        );
      },
    );
  }
}
