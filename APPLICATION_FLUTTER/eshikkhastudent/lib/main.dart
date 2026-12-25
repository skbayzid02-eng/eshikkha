import 'dart:ui';

import 'package:flutter/material.dart';
import 'localization/app_localizations.dart';
import 'screens/student_dashboard_screen.dart';
import 'screens/student_login_screen.dart';
import 'services/api_service.dart';
import 'services/error_reporting_service.dart';
import 'services/push_notification_service.dart';
import 'services/secure_token_storage.dart';
import 'services/student_offline_sync_manager.dart';

final GlobalKey<NavigatorState> appNavigatorKey = GlobalKey<NavigatorState>();

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  // Memory cap for low-end mobile devices (prevents OOM crashes on 2GB/3GB RAM phones)
  PaintingBinding.instance.imageCache.maximumSize = 80;
  PaintingBinding.instance.imageCache.maximumSizeBytes = 40 << 20; // 40 MB

  // Safe global error boundaries: log & persist sanitized crash diagnostics instead of silent swallow
  FlutterError.onError = (FlutterErrorDetails details) {
    ErrorReportingService.recordFlutterError(details);
  };
  PlatformDispatcher.instance.onError = (Object error, StackTrace stack) {
    ErrorReportingService.recordError(error, stack, source: 'platform_dispatcher');
    return true;
  };

  await SecureTokenStorage.hydrateFromPlatformVault();
  ApiService.initSession();
  AppLanguage.loadSavedLanguage();
  StudentOfflineSyncManager.init(
    tokenProvider: () => ApiService.currentAuthToken,
    baseUrlProvider: () => ApiService.studentBaseUrl,
    studentIdProvider: () => ApiService.currentStudentId,
  );
  PushNotificationService.initialize();
  runApp(const EShikkhaStudentApp());
}

class EShikkhaStudentApp extends StatefulWidget {
  const EShikkhaStudentApp({super.key});

  @override
  State<EShikkhaStudentApp> createState() => _EShikkhaStudentAppState();
}

class _EShikkhaStudentAppState extends State<EShikkhaStudentApp> {
  @override
  void initState() {
    super.initState();
    ApiService.onSessionExpired = _handleSessionExpired;
  }

  @override
  void dispose() {
    if (ApiService.onSessionExpired == _handleSessionExpired) {
      ApiService.onSessionExpired = null;
    }
    super.dispose();
  }

  void _handleSessionExpired() {
    final nav = appNavigatorKey.currentState;
    if (nav == null) return;
    nav.pushAndRemoveUntil(
      MaterialPageRoute(
        builder: (_) => const StudentLoginScreen(sessionExpired: true),
      ),
      (route) => false,
    );
  }

  @override
  Widget build(BuildContext context) {
    final hasSavedSession = ApiService.hasSavedSession;

    return ValueListenableBuilder<String>(
      valueListenable: AppLanguage.current,
      builder: (context, lang, _) {
        return MaterialApp(
          navigatorKey: appNavigatorKey,
          title: 'eShikkha Student & Guardian',
          debugShowCheckedModeBanner: false,
          theme: ThemeData(
            useMaterial3: true,
            colorScheme: ColorScheme.fromSeed(
              seedColor: const Color(0xFF5B4DF6),
              primary: const Color(0xFF5B4DF6),
              secondary: const Color(0xFF0284C7),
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
          home: hasSavedSession
              ? StudentDashboardScreen(studentId: ApiService.currentStudentId)
              : const StudentLoginScreen(),
        );
      },
    );
  }
}
