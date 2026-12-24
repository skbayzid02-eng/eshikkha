import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhateacher/models/activity_models.dart';
import 'package:eshikkhateacher/models/teacher_profile.dart';
import 'package:eshikkhateacher/screens/teacher_dashboard_tab.dart';
import 'package:eshikkhateacher/services/offline_sync_manager.dart';
import 'package:eshikkhateacher/services/teacher_api_service.dart';

void main() {
  setUp(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  tearDown(() {
    OfflineSyncManager.stopAutoSync();
    TeacherApiService.clearSession();
  });

  test('Items 10 & 15: Expired dashboard cache is evicted; fresh offline cache is marked offline_cached', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = prevOverrides);

    final uri = Uri.parse('http://127.0.0.1:9999/api/teacher/dashboard');
    final sampleBody = jsonEncode({
      'success': true,
      'teacher': {'id': 1, 'name': 'ড. আনিসুর রহমান', 'employee_id': 'TCH-101'},
      'institution': {'id': 2, 'name': 'ঢাকা সিটি কলেজ', 'logo': 'https://eshikkha.edu.bd/storage/logo.png'},
      'stats': {'total_classes': 4, 'total_students': 120, 'attendance_today_count': 95, 'homework_count': 6},
    });

    // 1. Stale cache (48h old) is automatically evicted
    OfflineSyncManager.cacheGetResponse(
      uri,
      sampleBody,
      cachedAtOverride: DateTime.now().subtract(const Duration(hours: 48)),
    );
    expect(OfflineSyncManager.readCachedGetResponse(uri), isNull);

    // 2. Fresh cache (1h old) returns body tagged with offline_cached: true
    OfflineSyncManager.cacheGetResponse(
      uri,
      sampleBody,
      cachedAtOverride: DateTime.now().subtract(const Duration(hours: 1)),
    );
    final cachedRaw = OfflineSyncManager.readCachedGetResponse(uri);
    expect(cachedRaw, isNotNull);
    final parsed = DashboardData.fromJson(jsonDecode(cachedRaw!) as Map<String, dynamic>);
    expect(parsed.isOfflineCached, isTrue);
    expect(parsed.cachedAt, isNotNull);
    expect(parsed.teacher.employeeId, 'TCH-101');
    expect(parsed.institution?.logo, 'https://eshikkha.edu.bd/storage/logo.png');
  });

  testWidgets('Items 8, 9, 11, 12, 13 & 15: Dashboard renders real teacher ID/designation, institution, stats, refresh, and offline badge', (tester) async {
    int refreshCalls = 0;
    final data = DashboardData(
      teacher: const TeacherProfile(
        id: 11,
        name: 'প্রফেসর মিজানুর রহমান',
        employeeId: 'EMP-2026-11',
        designation: 'সহযোগী অধ্যাপক',
        department: 'গণিত',
      ),
      institution: const InstitutionInfo(
        id: 5,
        name: 'রাজশাহী কলেজিয়েট স্কুল',
        code: 'RCS-05',
      ),
      todayDate: '2026-12-24',
      todayDay: 'Thursday',
      stats: const DashboardStats(
        totalClasses: 6,
        totalStudents: 245,
        attendanceTodayCount: 210,
        todayRoutinesCount: 4,
        todayReportsCount: 2,
        homeworkCount: 9,
        unreadMessagesCount: 3,
        pendingLeavesCount: 1,
      ),
      todayRoutines: const [],
      classes: const [],
      recentNotices: const [],
      isOfflineCached: true,
      cachedAt: '2026-12-24T08:00:00Z',
    );

    await tester.pumpWidget(
      MaterialApp(
        home: TeacherDashboardTab(
          dashboard: data,
          isLoading: false,
          errorMessage: null,
          onRefresh: () async {
            refreshCalls++;
          },
          onNavigateTab: (_) {},
          onLogout: () {},
        ),
      ),
    );

    // Offline cache banner shown clearly (Item 15)
    expect(find.textContaining('অফলাইন মোড'), findsOneWidget);

    // Teacher name, designation, department, Employee ID (Item 11)
    expect(find.text('প্রফেসর মিজানুর রহমান'), findsOneWidget);
    expect(find.textContaining('সহযোগী অধ্যাপক'), findsOneWidget);
    expect(find.text('ID: EMP-2026-11'), findsOneWidget);

    // Institution name (Item 12)
    expect(find.text('রাজশাহী কলেজিয়েট স্কুল'), findsOneWidget);

    // Real stats rendered (Items 8 & 9)
    expect(find.text('245'), findsOneWidget);
    expect(find.text('210'), findsOneWidget);

    // Refresh button triggers full reload callback (Item 13)
    await tester.tap(find.byIcon(Icons.refresh));
    await tester.pump();
    expect(refreshCalls, 1);
  });
}
