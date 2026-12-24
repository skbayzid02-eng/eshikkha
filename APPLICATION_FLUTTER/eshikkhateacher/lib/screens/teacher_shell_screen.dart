import 'dart:async';

import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../models/activity_models.dart';
import '../models/ai_insight_model.dart';
import '../services/offline_sync_manager.dart';
import '../services/teacher_api_service.dart';
import '../services/teacher_push_service.dart';
import '../widgets/offline_sync_banner.dart';
import 'notification_messaging_screen.dart';
import 'teacher_academic_tab.dart';
import 'teacher_attendance_tab.dart';
import 'teacher_dashboard_tab.dart';
import 'teacher_login_screen.dart';
import 'teacher_more_tab.dart';
import 'teacher_offline_sync_screen.dart';
import 'teacher_students_tab.dart';

class TeacherShellScreen extends StatefulWidget {
  const TeacherShellScreen({super.key});

  @override
  State<TeacherShellScreen> createState() => _TeacherShellScreenState();
}

class _TeacherShellScreenState extends State<TeacherShellScreen> {
  int _currentIndex = 0;
  String _academicSection = 'reports';
  DashboardData? _dashboard;
  TeacherAiInsights? _aiInsights;
  bool _loadingDashboard = true;
  String? _dashboardError;

  Timer? _pushPollTimer;
  int _lastPushId = 0;
  int _unreadPushCount = 0;
  int _unreadChatCount = 0;

  @override
  void initState() {
    super.initState();
    OfflineSyncManager.init();
    _loadDashboard();
    _initRealtimePush();
  }

  @override
  void dispose() {
    _pushPollTimer?.cancel();
    TeacherPushService.disposeListeners();
    OfflineSyncManager.stopAutoSync();
    super.dispose();
  }

  Future<void> _initRealtimePush() async {
    // 163, 164, 165: Use real Firebase FCM token & listeners (never fake 'web-local-teacher-$uid')
    await TeacherPushService.syncRealFcmTokenAndListeners(
      onForegroundMessage: (_) => _pollPushNotifications(initial: false),
      onNotificationTap: (data, type) {
        if (!mounted) return;
        TeacherPushService.routeNotificationTap(
          Navigator.of(context),
          type: type,
          data: data,
          onCountsChanged: () => _pollPushNotifications(initial: true),
        );
      },
    );
    await _pollPushNotifications(initial: true);
    _pushPollTimer = Timer.periodic(
      const Duration(seconds: 8),
      (_) => _pollPushNotifications(initial: false),
    );
  }

  Future<void> _pollPushNotifications({required bool initial}) async {
    final res = await TeacherApiService.getPushNotifications(
      afterId: initial ? null : (_lastPushId > 0 ? _lastPushId : null),
    );
    if (!mounted || !res.success || res.data == null) return;

    final data = res.data!;
    final latestId = (data['latest_id'] as num?)?.toInt() ?? _lastPushId;
    final unread = (data['unread_count'] as num?)?.toInt() ?? 0;
    final unreadChat = (data['unread_chat_count'] as num?)?.toInt() ?? 0;
    final incoming = data['notifications'] is List
        ? (data['notifications'] as List).whereType<Map<String, dynamic>>().toList()
        : const <Map<String, dynamic>>[];

    setState(() {
      _lastPushId = latestId;
      _unreadPushCount = unread;
      _unreadChatCount = unreadChat;
    });

    if (!initial && incoming.isNotEmpty) {
      final latest = incoming.last;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          behavior: SnackBarBehavior.floating,
          backgroundColor: const Color(0xFF0F172A),
          duration: const Duration(seconds: 5),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                (latest['title'] ?? 'নতুন নোটিফিকেশন').toString(),
                style: const TextStyle(fontWeight: FontWeight.bold, color: Colors.white),
              ),
              Text(
                (latest['body'] ?? '').toString(),
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 12, color: Color(0xFFCBD5E1)),
              ),
            ],
          ),
          action: SnackBarAction(
            label: 'দেখুন',
            textColor: const Color(0xFF34D399),
            onPressed: () {
              final rawData = latest['data'] is Map
                  ? Map<String, dynamic>.from(latest['data'] as Map)
                  : <String, dynamic>{};
              TeacherPushService.routeNotificationTap(
                Navigator.of(context),
                type: latest['type']?.toString(),
                data: rawData,
                onCountsChanged: () => _pollPushNotifications(initial: true),
              );
            },
          ),
        ),
      );
    }
  }

  void _openNotificationHub({int initialTab = 0}) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => NotificationMessagingScreen(
          initialTab: initialTab,
          onCountsChanged: () => _pollPushNotifications(initial: true),
        ),
      ),
    );
  }

  Future<void> _loadDashboard() async {
    setState(() {
      _loadingDashboard = true;
      _dashboardError = null;
    });

    final results = await Future.wait([
      TeacherApiService.getDashboard(),
      TeacherApiService.getAiInsights(),
      _pollPushNotifications(initial: true),
    ]);
    final res = results[0] as ApiResult<DashboardData>;
    final aiRes = results[1] as ApiResult<TeacherAiInsights>;
    if (!mounted) return;

    if (res.statusCode == 401) {
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(builder: (_) => const TeacherLoginScreen()),
      );
      return;
    }

    setState(() {
      _loadingDashboard = false;
      if (res.success && res.data != null) {
        _dashboard = res.data;
      } else {
        _dashboardError = res.message;
      }
      if (aiRes.success && aiRes.data != null) {
        _aiInsights = aiRes.data;
      }
    });
  }

  Future<void> _handleLogout() async {
    final confirm = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
        title: Text(TeacherLanguage.t('Confirm Logout', 'লগআউট নিশ্চিত করুন')),
        content: Text(
          TeacherLanguage.t(
            'Are you sure you want to logout from the teacher panel?',
            'আপনি কি শিক্ষক প্যানেল থেকে লগআউট করতে চান?',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(false),
            child: Text(TeacherLanguage.t('Cancel', 'বাতিল')),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: const Color(0xFFE11D48),
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.of(ctx).pop(true),
            child: Text(TeacherLanguage.t('Logout', 'লগআউট')),
          ),
        ],
      ),
    );

    if (confirm != true) return;
    await TeacherApiService.logout();
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => const TeacherLoginScreen()),
      (_) => false,
    );
  }

  void _switchTab(int index, {String? academicSection}) {
    setState(() {
      _currentIndex = index;
      if (academicSection != null) {
        _academicSection = academicSection;
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final List<AcademicClassModel> classes = _dashboard?.classes ?? const [];
    final int unreadBadge =
        (_dashboard?.stats.unreadMessagesCount ?? 0) + (_dashboard?.stats.pendingLeavesCount ?? 0);

    return Scaffold(
      body: Column(
        children: [
          OfflineSyncBanner(
            onTapDetails: () {
              Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const TeacherOfflineSyncScreen()),
              );
            },
          ),
          Expanded(
            child: IndexedStack(
              index: _currentIndex,
              children: [
                TeacherDashboardTab(
                  dashboard: _dashboard,
                  aiInsights: _aiInsights,
                  unreadPushCount: _unreadPushCount + _unreadChatCount,
                  onOpenNotifications: () => _openNotificationHub(initialTab: 0),
                  onOpenChat: () => _openNotificationHub(initialTab: 1),
                  isLoading: _loadingDashboard,
                  errorMessage: _dashboardError,
                  onRefresh: _loadDashboard,
                  onNavigateTab: (idx) => _switchTab(idx),
                  onOpenAcademicSection: (section) => _switchTab(3, academicSection: section),
                  onLogout: _handleLogout,
                ),
                TeacherStudentsTab(
                  classes: classes,
                ),
                TeacherAttendanceTab(
                  classes: classes,
                  onAttendanceSaved: _loadDashboard,
                ),
                TeacherAcademicTab(
                  classes: classes,
                  initialSection: _academicSection,
                  onDataChanged: _loadDashboard,
                ),
                TeacherMoreTab(
                  onLogout: _handleLogout,
                  onDataChanged: _loadDashboard,
                ),
              ],
            ),
          ),
        ],
      ),
      bottomNavigationBar: ValueListenableBuilder<String>(
        valueListenable: TeacherLanguage.current,
        builder: (context, _, _) => NavigationBar(
          selectedIndex: _currentIndex,
          onDestinationSelected: _switchTab,
          indicatorColor: const Color(0xFFD1FAE5),
          destinations: [
            NavigationDestination(
              icon: const Icon(Icons.home_outlined),
              selectedIcon: const Icon(Icons.home, color: Color(0xFF059669)),
              label: TeacherLanguage.t('Home', 'হোম'),
            ),
            NavigationDestination(
              icon: const Icon(Icons.people_outline),
              selectedIcon: const Icon(Icons.people, color: Color(0xFF059669)),
              label: TeacherLanguage.t('Students', 'শিক্ষার্থী'),
            ),
            NavigationDestination(
              icon: const Icon(Icons.how_to_reg_outlined),
              selectedIcon: const Icon(Icons.how_to_reg, color: Color(0xFF059669)),
              label: TeacherLanguage.t('Attendance', 'হাজিরা'),
            ),
            NavigationDestination(
              icon: const Icon(Icons.class_outlined),
              selectedIcon: const Icon(Icons.class_, color: Color(0xFF059669)),
              label: TeacherLanguage.t('Classes', 'ক্লাস'),
            ),
            NavigationDestination(
              icon: Badge(
                isLabelVisible: unreadBadge > 0,
                label: Text('$unreadBadge'),
                child: const Icon(Icons.person_outline),
              ),
              selectedIcon: Badge(
                isLabelVisible: unreadBadge > 0,
                label: Text('$unreadBadge'),
                child: const Icon(Icons.person, color: Color(0xFF059669)),
              ),
              label: TeacherLanguage.t('Profile', 'প্রোফাইল'),
            ),
          ],
        ),
      ),
    );
  }
}
