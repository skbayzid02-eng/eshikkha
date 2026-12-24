import 'dart:async';

import 'package:eshikkhateacher/localization/teacher_language.dart';
import 'package:eshikkhateacher/screens/teacher_settings_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  tearDown(() {
    TeacherLanguage.changeLanguage('bn');
    TeacherLanguage.changeReportLanguage('bn');
  });

  test('Items 207, 210, 211, 212: Bilingual switching, PDF/Report language, localized errors & date/month/time formatting', () {
    final dt = DateTime(2026, 12, 24, 18, 30);

    TeacherLanguage.changeLanguage('bn');
    expect(TeacherLanguage.monthName(12), 'ডিসেম্বর');
    expect(TeacherLanguage.shortWeekdays().last, 'শুক্র');
    expect(TeacherLanguage.formatDate(dt), '24 ডিসেম্বর 2026');
    expect(TeacherLanguage.formatTime(dt), '06:30 PM');
    expect(TeacherLanguage.formatDateTime(dt), '24 ডিসেম্বর 2026, 06:30 PM');
    expect(TeacherLanguage.friendlyError(TimeoutException('timed out')), contains('ইন্টারনেট'));
    expect(TeacherLanguage.notificationTypeLabel('chat_message'), 'নতুন বার্তা');

    TeacherLanguage.changeLanguage('en');
    expect(TeacherLanguage.monthName(12), 'December');
    expect(TeacherLanguage.shortWeekdays().last, 'Fri');
    expect(TeacherLanguage.formatDate(dt), '24 December 2026');
    expect(TeacherLanguage.formatDateTime(dt), '24 December 2026, 06:30 PM');
    expect(TeacherLanguage.friendlyError(TimeoutException('timed out')), contains('timed out'));
    expect(TeacherLanguage.notificationTypeLabel('chat_message'), 'New Message');

    // Item 211: Independent PDF & Report Language
    TeacherLanguage.changeReportLanguage('en');
    expect(TeacherLanguage.reportLanguage.value, 'en');
    TeacherLanguage.changeReportLanguage('bn');
    expect(TeacherLanguage.reportLanguage.value, 'bn');
  });

  testWidgets('Items 208, 209, 211: TeacherSettingsScreen switches App & PDF/Report Language cleanly', (tester) async {
    TeacherLanguage.changeLanguage('bn');
    await tester.pumpWidget(const MaterialApp(home: TeacherSettingsScreen()));
    await tester.pumpAndSettle();

    expect(find.text('অ্যাপ সেটিংস'), findsOneWidget);
    expect(find.text('PDF ও রিপোর্টের ভাষা'), findsOneWidget);

    await tester.tap(find.text('English (International)'));
    await tester.pumpAndSettle();

    expect(find.text('App Settings'), findsOneWidget);
    expect(find.text('PDF & Report Language'), findsOneWidget);
  });
}
