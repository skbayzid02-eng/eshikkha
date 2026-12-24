import 'package:flutter/foundation.dart';

import '../services/offline_sync_manager.dart';

class TeacherLanguage {
  static const String _prefKey = 'teacher_app_language_v1';

  /// Default to Bangla ('bn') or switchable to English ('en') from Settings.
  static final ValueNotifier<String> current = ValueNotifier<String>('bn');

  static bool get isBangla => current.value == 'bn';
  static bool get isEnglish => current.value == 'en';

  /// Shorthand bilingual helper: returns [bn] when Bangla is active, else [en].
  static String t(String en, String bn) => isBangla ? bn : en;

  static void loadSavedLanguage() {
    final saved = OfflineSyncManager.readLocalJsonList(_prefKey);
    if (saved != null && saved.isNotEmpty) {
      final lang = saved.first['lang']?.toString();
      if (lang == 'en' || lang == 'bn') {
        current.value = lang!;
      }
    }
  }

  static void changeLanguage(String langCode) {
    if (langCode != 'en' && langCode != 'bn') return;
    if (current.value != langCode) {
      current.value = langCode;
    }
    OfflineSyncManager.saveLocalJsonList(_prefKey, [
      {'lang': langCode},
    ]);
  }

  static void toggleLanguage() {
    changeLanguage(isBangla ? 'en' : 'bn');
  }
}
