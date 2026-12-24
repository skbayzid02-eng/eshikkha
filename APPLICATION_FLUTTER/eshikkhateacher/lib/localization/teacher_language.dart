import 'package:flutter/foundation.dart';

import '../services/http_transport_stub.dart'
    if (dart.library.io) '../services/http_transport_io.dart'
    if (dart.library.js_interop) '../services/http_transport_web.dart' as raw_transport;

class TeacherLanguage {
  static const String _prefKey = 'eshikkha_teacher_app_language_v2';
  static const String _reportPrefKey = 'eshikkha_teacher_report_language_v2';

  /// Default to Bangla ('bn') or switchable to English ('en') from Settings.
  static final ValueNotifier<String> current = ValueNotifier<String>('bn');

  /// Independent PDF & Report export language ('bn' or 'en') (Item 211).
  static final ValueNotifier<String> reportLanguage = ValueNotifier<String>('bn');

  static bool get isBangla => current.value == 'bn';
  static bool get isEnglish => current.value == 'en';

  /// Shorthand bilingual helper: returns [bn] when Bangla is active, else [en].
  static String t(String en, String bn) => isBangla ? bn : en;

  static const List<String> _monthsBn = [
    'জানুয়ারি',
    'ফেব্রুয়ারি',
    'মার্চ',
    'এপ্রিল',
    'মে',
    'জুন',
    'জুলাই',
    'আগস্ট',
    'সেপ্টেম্বর',
    'অক্টোবর',
    'নভেম্বর',
    'ডিসেম্বর',
  ];

  static const List<String> _monthsEn = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
  ];

  static const List<String> _weekDaysBn = ['শনি', 'রবি', 'সোম', 'মঙ্গল', 'বুধ', 'বৃহঃ', 'শুক্র'];
  static const List<String> _weekDaysEn = ['Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri'];

  /// Item 212: Localized month name (1..12).
  static String monthName(int month, {String? lang}) {
    final idx = (month - 1).clamp(0, 11);
    final useBn = (lang ?? current.value) == 'bn';
    return useBn ? _monthsBn[idx] : _monthsEn[idx];
  }

  static List<String> monthNames({String? lang}) {
    final useBn = (lang ?? current.value) == 'bn';
    return useBn ? _monthsBn : _monthsEn;
  }

  /// Item 212: Localized Saturday-first weekday labels.
  static List<String> shortWeekdays({String? lang}) {
    final useBn = (lang ?? current.value) == 'bn';
    return useBn ? _weekDaysBn : _weekDaysEn;
  }

  /// Item 212: Localized readable date format (e.g. '24 ডিসেম্বর 2026' or '24 December 2026').
  static String formatDate(DateTime dt, {String? lang}) {
    final day = dt.day.toString().padLeft(2, '0');
    final mName = monthName(dt.month, lang: lang);
    return '$day $mName ${dt.year}';
  }

  /// Item 212: Localized 12-hour time format (e.g. '06:30 PM').
  static String formatTime(DateTime dt) {
    final hour12 = dt.hour % 12 == 0 ? 12 : dt.hour % 12;
    final min = dt.minute.toString().padLeft(2, '0');
    final period = dt.hour >= 12 ? 'PM' : 'AM';
    return '${hour12.toString().padLeft(2, '0')}:$min $period';
  }

  /// Item 212: Localized date + time format.
  static String formatDateTime(DateTime dt, {String? lang}) {
    return '${formatDate(dt, lang: lang)}, ${formatTime(dt)}';
  }

  /// Item 210: Localized network/server error message.
  static String friendlyError(Object error) {
    final raw = error.toString();
    if (raw.contains('TimeoutException') || raw.contains('timed out')) {
      return t(
        'Server response timed out. Please check your internet connection.',
        'সার্ভার থেকে উত্তর আসতে দেরি হচ্ছে। ইন্টারনেট সংযোগ পরীক্ষা করুন।',
      );
    }
    if (raw.contains('SocketException') || raw.contains('Failed host lookup')) {
      return t(
        'Unable to reach server. Please check your internet connection.',
        'সার্ভারের সাথে সংযোগ স্থাপন করা যাচ্ছে না। ইন্টারনেট সংযোগ পরীক্ষা করুন।',
      );
    }
    return t(
      'Something went wrong. Please try again.',
      'কিছু একটা সমস্যা হয়েছে। অনুগ্রহ করে পুনরায় চেষ্টা করুন।',
    );
  }

  /// Item 210: Localized notification category label.
  static String notificationTypeLabel(String type) {
    return switch (type.toLowerCase()) {
      'chat_message' => t('New Message', 'নতুন বার্তা'),
      'teacher_leave_status' => t('Leave Update', 'ছুটির আপডেট'),
      'class_notice' || 'notice' => t('Class Notice', 'ক্লাস নোটিশ'),
      'absent_alert' => t('Absence Alert', 'অনুপস্থিতি সতর্কতা'),
      _ => t('Notification', 'নোটিফিকেশন'),
    };
  }

  static void loadSavedLanguage() {
    final saved = raw_transport.readLocalValue(_prefKey);
    if (saved == 'en' || saved == 'bn') {
      current.value = saved!;
    }
    final savedReport = raw_transport.readLocalValue(_reportPrefKey);
    if (savedReport == 'en' || savedReport == 'bn') {
      reportLanguage.value = savedReport!;
    } else {
      reportLanguage.value = current.value;
    }
  }

  static void changeLanguage(String langCode) {
    if (langCode != 'en' && langCode != 'bn') return;
    if (current.value != langCode) {
      current.value = langCode;
    }
    raw_transport.writeLocalValue(_prefKey, langCode);
  }

  static void changeReportLanguage(String langCode) {
    if (langCode != 'en' && langCode != 'bn') return;
    if (reportLanguage.value != langCode) {
      reportLanguage.value = langCode;
    }
    raw_transport.writeLocalValue(_reportPrefKey, langCode);
  }

  static void toggleLanguage() {
    changeLanguage(isBangla ? 'en' : 'bn');
  }
}
