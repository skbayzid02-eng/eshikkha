import 'package:flutter/material.dart';

import '../models/academic_models.dart';
import '../models/activity_models.dart';
import '../models/ai_insight_model.dart';
import '../services/teacher_api_service.dart';
import 'teacher_academic_tab.dart';
import 'teacher_attendance_tab.dart';
import 'teacher_dashboard_tab.dart';
import 'teacher_login_screen.dart';
import 'teacher_marks_tab.dart';
import 'teacher_more_tab.dart';

class TeacherShellScreen extends StatefulWidget {
  const TeacherShellScreen({super.key});

  @override
  State<TeacherShellScreen> createState() => _TeacherShellScreenState();
}

class _TeacherShellScreenState extends State<TeacherShellScreen> {
  int _currentIndex = 0;
  DashboardData? _dashboard;
  TeacherAiInsights? _aiInsights;
  bool _loadingDashboard = true;
  String? _dashboardError;

  @override
  void initState() {
    super.initState();
    _loadDashboard();
  }

  Future<void> _loadDashboard() async {
    setState(() {
      _loadingDashboard = true;
      _dashboardError = null;
    });

    final results = await Future.wait([
      TeacherApiService.getDashboard(),
      TeacherApiService.getAiInsights(),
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
        title: const Text('লগআউট নিশ্চিত করুন'),
        content: const Text('আপনি কি শিক্ষক প্যানেল থেকে লগআউট করতে চান?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(false),
            child: const Text('বাতিল'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: const Color(0xFFE11D48),
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.of(ctx).pop(true),
            child: const Text('লগআউট'),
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

  void _switchTab(int index) {
    setState(() => _currentIndex = index);
  }

  @override
  Widget build(BuildContext context) {
    final List<AcademicClassModel> classes = _dashboard?.classes ?? const [];
    final int unreadBadge =
        (_dashboard?.stats.unreadMessagesCount ?? 0) + (_dashboard?.stats.pendingLeavesCount ?? 0);

    return Scaffold(
      body: IndexedStack(
        index: _currentIndex,
        children: [
          TeacherDashboardTab(
            dashboard: _dashboard,
            aiInsights: _aiInsights,
            isLoading: _loadingDashboard,
            errorMessage: _dashboardError,
            onRefresh: _loadDashboard,
            onNavigateTab: _switchTab,
            onLogout: _handleLogout,
          ),
          TeacherAttendanceTab(
            classes: classes,
            onAttendanceSaved: _loadDashboard,
          ),
          TeacherAcademicTab(
            classes: classes,
            onDataChanged: _loadDashboard,
          ),
          TeacherMarksTab(
            classes: classes,
          ),
          TeacherMoreTab(
            onLogout: _handleLogout,
            onDataChanged: _loadDashboard,
          ),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _currentIndex,
        onDestinationSelected: _switchTab,
        indicatorColor: const Color(0xFFD1FAE5),
        destinations: [
          const NavigationDestination(
            icon: Icon(Icons.dashboard_outlined),
            selectedIcon: Icon(Icons.dashboard, color: Color(0xFF059669)),
            label: 'ড্যাশবোর্ড',
          ),
          const NavigationDestination(
            icon: Icon(Icons.how_to_reg_outlined),
            selectedIcon: Icon(Icons.how_to_reg, color: Color(0xFF059669)),
            label: 'হাজিরা',
          ),
          const NavigationDestination(
            icon: Icon(Icons.menu_book_outlined),
            selectedIcon: Icon(Icons.menu_book, color: Color(0xFF059669)),
            label: 'পাঠ ও কাজ',
          ),
          const NavigationDestination(
            icon: Icon(Icons.grade_outlined),
            selectedIcon: Icon(Icons.grade, color: Color(0xFF059669)),
            label: 'নম্বর এন্ট্রি',
          ),
          NavigationDestination(
            icon: Badge(
              isLabelVisible: unreadBadge > 0,
              label: Text('$unreadBadge'),
              child: const Icon(Icons.apps_outlined),
            ),
            selectedIcon: Badge(
              isLabelVisible: unreadBadge > 0,
              label: Text('$unreadBadge'),
              child: const Icon(Icons.apps, color: Color(0xFF059669)),
            ),
            label: 'আরও',
          ),
        ],
      ),
    );
  }
}
