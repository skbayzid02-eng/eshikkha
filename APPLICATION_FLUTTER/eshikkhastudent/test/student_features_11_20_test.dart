import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/models/student_model.dart';
import 'package:eshikkhastudent/screens/class_discussion_screen.dart';
import 'package:eshikkhastudent/screens/class_notice_screen.dart';
import 'package:eshikkhastudent/screens/download_center_screen.dart';
import 'package:eshikkhastudent/screens/exam_hub_screen.dart';
import 'package:eshikkhastudent/screens/guardian_notification_screen.dart';
import 'package:eshikkhastudent/screens/settings_screen.dart';
import 'package:eshikkhastudent/screens/study_progress_screen.dart';
import 'package:eshikkhastudent/screens/sync_status_screen.dart';
import 'package:eshikkhastudent/screens/teacher_info_screen.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';
import 'package:eshikkhastudent/widgets/offline_sync_banner.dart';

void main() {
  test('StudentOfflineSyncManager tracks pending, synced, and cached modules', () {
    StudentOfflineSyncManager.cacheJson('test_module_key', {'hello': 'world'}, label: 'টেস্ট মডিউল');
    expect(StudentOfflineSyncManager.readCachedJson('test_module_key')?['hello'], 'world');

    final queued = StudentOfflineSyncManager.enqueueMutation(
      entityType: 'class_discussion_post',
      title: 'টেস্ট প্রশ্ন',
      detail: 'উচ্চতর গণিত',
      payload: {'title': 'Test'},
      forceOffline: false,
    );
    expect(
      StudentOfflineSyncManager.getOutbox().any((e) => e['client_mutation_id'] == queued['client_mutation_id']),
      isTrue,
    );

    StudentOfflineSyncManager.recordSyncedMutation(
      entityType: 'homework_submission',
      title: 'হোমওয়ার্ক জমা সম্পন্ন',
      detail: 'গণিত অনুশীলনী ৩',
    );
    expect(
      StudentOfflineSyncManager.getSyncedHistory().any((e) => e['title'] == 'হোমওয়ার্ক জমা সম্পন্ন'),
      isTrue,
    );

    StudentOfflineSyncManager.removeOutboxItem(queued['client_mutation_id'].toString());
  });

  testWidgets('StudentOfflineSyncBanner stays hidden when phone is online and shows when offline', (tester) async {
    AppLanguage.changeLanguage('en');
    addTearDown(() {
      StudentOfflineSyncManager.connectivityCheckerOverride = null;
      StudentOfflineSyncManager.markOnline();
    });

    // When phone has internet, markOffline() keeps app online and hides banner
    StudentOfflineSyncManager.connectivityCheckerOverride = () async => true;
    StudentOfflineSyncManager.markOnline();
    StudentOfflineSyncManager.markOffline();
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(body: StudentOfflineSyncBanner()),
      ),
    );
    await tester.pumpAndSettle();

    expect(StudentOfflineSyncManager.status.value.isOnline, isTrue);
    expect(find.textContaining('Offline Mode'), findsNothing);

    // When phone loses internet, refreshConnectivity() switches to offline and shows banner
    StudentOfflineSyncManager.connectivityCheckerOverride = () async => false;
    await StudentOfflineSyncManager.refreshConnectivity();
    await tester.pumpAndSettle();

    expect(StudentOfflineSyncManager.status.value.isOnline, isFalse);
    expect(find.textContaining('Offline Mode'), findsOneWidget);

    // When internet returns, app goes back online and hides banner
    StudentOfflineSyncManager.connectivityCheckerOverride = () async => true;
    await StudentOfflineSyncManager.refreshConnectivity();
    await tester.pumpAndSettle();

    expect(StudentOfflineSyncManager.status.value.isOnline, isTrue);
    expect(find.textContaining('Offline Mode'), findsNothing);
  });

  testWidgets('Class Notice, Exam Hub, and Study Progress screens render cleanly', (tester) async {
    AppLanguage.changeLanguage('bn');
    await tester.pumpWidget(
      const MaterialApp(
        home: ClassNoticeScreen(
          studentId: 2,
          className: 'একাদশ শ্রেণি',
          sectionName: 'বিজ্ঞান-১',
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('শ্রেণির নোটিশ'), findsOneWidget);

    await tester.pumpWidget(
      const MaterialApp(
        home: ExamHubScreen(
          studentId: 2,
          className: 'একাদশ শ্রেণি',
          examSchedules: [],
        ),
      ),
    );
    await tester.pump();
    expect(find.text('পরীক্ষা ও প্রস্তুতি'), findsOneWidget);
    expect(find.text('পরীক্ষার কাউন্টডাউন'), findsOneWidget);
    expect(find.text('পরীক্ষার প্রস্তুতি'), findsOneWidget);

    await tester.pumpWidget(
      MaterialApp(
        home: StudyProgressScreen(
          studentId: 2,
          className: 'একাদশ শ্রেণি',
          subjects: [
            StudySubjectItem(
              id: 1,
              name: 'Higher Mathematics',
              banglaName: 'উচ্চতর গণিত',
              code: 'HM-265',
              chaptersCount: 4,
              completedChapters: 2,
              progress: 50,
              teacherName: 'মুহাম্মদ রফিকুল ইসলাম',
              teacherDesignation: 'শিক্ষক',
              room: 'Room 301',
              colorTheme: 'blue',
              icon: 'calculate_rounded',
              materialsCount: 10,
              topics: const ['ম্যাট্রিক্স', 'ভেক্টর', 'সরলরেখা', 'বৃত্ত'],
            ),
          ],
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('পড়াশোনার অগ্রগতি'), findsOneWidget);
    expect(find.text('উচ্চতর গণিত'), findsOneWidget);
  });

  testWidgets('Teacher Info, Class Discussion, Download Center, Sync Status & Guardian Notification render cleanly',
      (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: TeacherInfoScreen(
          studentId: 2,
          className: 'একাদশ শ্রেণি',
          sectionName: 'বিজ্ঞান-১',
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('শিক্ষক পরিচিতি'), findsOneWidget);

    await tester.pumpWidget(
      const MaterialApp(
        home: ClassDiscussionScreen(
          studentId: 2,
          studentName: 'তানভীর আহমেদ',
          className: 'একাদশ শ্রেণি',
          sectionName: 'বিজ্ঞান-১',
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('ক্লাস আলোচনা'), findsOneWidget);

    await tester.pumpWidget(
      const MaterialApp(
        home: DownloadCenterScreen(
          studentId: 2,
          className: 'একাদশ শ্রেণি',
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('ডাউনলোড সেন্টার'), findsOneWidget);

    await tester.pumpWidget(
      const MaterialApp(
        home: SyncStatusScreen(),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('সিঙ্ক স্ট্যাটাস ও অফলাইন ডাটা'), findsOneWidget);

    await tester.pumpWidget(
      const MaterialApp(
        home: GuardianNotificationScreen(studentId: 2, studentName: 'তানভীর আহমেদ'),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.textContaining('অভিভাবক আপডেট'), findsOneWidget);
  });

  testWidgets('SettingsScreen switches entire app cleanly between English and Bangla', (tester) async {
    AppLanguage.changeLanguage('en');
    await tester.pumpWidget(const MaterialApp(home: SettingsScreen()));
    await tester.pumpAndSettle();
    expect(find.text('Settings'), findsOneWidget);
    expect(find.text('Active Language: English (Entire app in English)'), findsOneWidget);

    await tester.tap(find.text('বাংলা (Bengali)'));
    await tester.pumpAndSettle();
    expect(AppLanguage.isBangla, isTrue);
    expect(find.text('সেটিংস'), findsOneWidget);
    expect(find.text('বর্তমান ভাষা: বাংলা (সম্পূর্ণ অ্যাপ বাংলায় সক্রিয়)'), findsOneWidget);

    await tester.tap(find.text('English (International)'));
    await tester.pumpAndSettle();
    expect(AppLanguage.isEnglish, isTrue);
    expect(find.text('Settings'), findsOneWidget);
  });
}
