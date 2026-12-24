import 'package:flutter/material.dart';

import 'localization/teacher_language.dart';
import 'screens/teacher_login_screen.dart';
import 'screens/teacher_shell_screen.dart';
import 'services/teacher_api_service.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  TeacherApiService.initSession();
  TeacherLanguage.loadSavedLanguage();
  runApp(const EShikkhaTeacherApp());
}

class EShikkhaTeacherApp extends StatelessWidget {
  const EShikkhaTeacherApp({super.key});

  @override
  Widget build(BuildContext context) {
    final hasSavedSession =
        TeacherApiService.authToken != null && TeacherApiService.authToken!.isNotEmpty;

    return ValueListenableBuilder<String>(
      valueListenable: TeacherLanguage.current,
      builder: (context, _, _) {
        return MaterialApp(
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
