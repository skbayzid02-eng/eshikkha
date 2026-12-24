import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:eshikkhateacher/localization/teacher_language.dart';
import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/absent_student_report_screen.dart';
import 'package:eshikkhateacher/screens/class_notice_composer_screen.dart';
import 'package:eshikkhateacher/screens/guardian_communication_screen.dart';
import 'package:eshikkhateacher/screens/student_performance_screen.dart';
import 'package:eshikkhateacher/screens/syllabus_progress_screen.dart';
import 'package:eshikkhateacher/screens/teacher_offline_sync_screen.dart';
import 'package:eshikkhateacher/screens/teacher_settings_screen.dart';
import 'package:eshikkhateacher/screens/teaching_materials_screen.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';

void main() {
  final sampleClasses = [
    const AcademicClassModel(
      id: 1,
      name: 'দশম শ্রেণি',
      numericLevel: 10,
      sections: [SectionModel(id: 11, name: 'বিজ্ঞান - ক')],
    ),
  ];

  test('OfflineSyncManager queues offline attendance, homework, and tracks synced history', () {
    final att = OfflineSyncManager.enqueueMutation(
      entityType: 'attendance_bulk',
      title: 'অফলাইন হাজিরা',
      detail: 'দশম শ্রেণি',
      payload: {'date': '2026-12-22', 'records': []},
    );
    final hw = OfflineSyncManager.enqueueMutation(
      entityType: 'homework',
      title: 'অফলাইন হোমওয়ার্ক',
      detail: 'গণিত অধ্যায় ৩',
      payload: {'title': 'অধ্যায় ৩'},
    );
    expect(OfflineSyncManager.getOutbox().length, greaterThanOrEqualTo(2));

    OfflineSyncManager.recordSyncedItem(
      entityType: 'class_notice',
      title: 'ক্লাস নোটিশ',
      detail: 'দশম শ্রেণি',
    );
    expect(OfflineSyncManager.getSyncedHistory().isNotEmpty, isTrue);

    OfflineSyncManager.removeOutboxItem(att['client_mutation_id'].toString());
    OfflineSyncManager.removeOutboxItem(hw['client_mutation_id'].toString());
  });

  testWidgets('Features 11-21 teacher screens render cleanly', (tester) async {
    TeacherLanguage.changeLanguage('bn');
    await tester.pumpWidget(MaterialApp(home: AbsentStudentReportScreen(classes: sampleClasses)));
    await tester.pump();
    expect(find.text('অনুপস্থিত শিক্ষার্থী রিপোর্ট'), findsOneWidget);

    await tester.pumpWidget(MaterialApp(home: SyllabusProgressScreen(classes: sampleClasses)));
    await tester.pumpAndSettle();
    expect(find.text('ক্লাস অগ্রগতি ও সিলেবাস'), findsOneWidget);

    await tester.pumpWidget(MaterialApp(home: ClassNoticeComposerScreen(classes: sampleClasses)));
    await tester.pumpAndSettle();
    expect(find.text('ক্লাসভিত্তিক নোটিশ'), findsOneWidget);

    await tester.pumpWidget(MaterialApp(home: GuardianCommunicationScreen(classes: sampleClasses)));
    await tester.pump();
    expect(find.text('অভিভাবক যোগাযোগ'), findsOneWidget);

    await tester.pumpWidget(MaterialApp(home: StudentPerformanceScreen(classes: sampleClasses)));
    await tester.pump();
    expect(find.text('শিক্ষার্থীর অগ্রগতি ও দুর্বল শনাক্তকরণ'), findsOneWidget);

    await tester.pumpWidget(MaterialApp(home: TeachingMaterialsScreen(classes: sampleClasses)));
    await tester.pumpAndSettle();
    expect(find.text('শিক্ষা উপকরণ (PDF, ছবি ও নোট)'), findsOneWidget);

    await tester.pumpWidget(const MaterialApp(home: TeacherOfflineSyncScreen()));
    await tester.pumpAndSettle();
    expect(find.text('অফলাইন ও অটো সিঙ্ক সেন্টার'), findsOneWidget);
  });

  testWidgets('TeacherSettingsScreen switches between English and Bangla', (tester) async {
    TeacherLanguage.changeLanguage('bn');
    await tester.pumpWidget(const MaterialApp(home: TeacherSettingsScreen()));
    await tester.pumpAndSettle();
    expect(find.text('অ্যাপ সেটিংস'), findsOneWidget);

    await tester.tap(find.text('English (International)'));
    await tester.pumpAndSettle();
    expect(TeacherLanguage.isEnglish, isTrue);
    expect(find.text('App Settings'), findsOneWidget);

    await tester.tap(find.text('বাংলা (Bengali)'));
    await tester.pumpAndSettle();
    expect(TeacherLanguage.isBangla, isTrue);
    expect(find.text('অ্যাপ সেটিংস'), findsOneWidget);
  });
}
