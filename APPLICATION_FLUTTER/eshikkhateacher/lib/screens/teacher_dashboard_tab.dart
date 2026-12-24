import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/activity_models.dart';
import '../models/ai_insight_model.dart';
import '../services/teacher_api_service.dart';
import 'absent_student_report_screen.dart';
import 'student_fee_collection_screen.dart';
import 'attendance_calendar_screen.dart';
import 'class_notice_composer_screen.dart';
import 'guardian_communication_screen.dart';
import 'my_attendance_screen.dart';
import 'my_class_attendance_screen.dart';
import 'qr_attendance_screen.dart';
import 'student_performance_screen.dart';
import 'syllabus_progress_screen.dart';
import 'teacher_complaint_screen.dart';
import 'teacher_leave_screen.dart';
import 'teacher_marks_tab.dart';
import 'teacher_offline_sync_screen.dart';
import 'teacher_settings_screen.dart';
import 'teaching_materials_screen.dart';

class TeacherDashboardTab extends StatelessWidget {
  final DashboardData? dashboard;
  final TeacherAiInsights? aiInsights;
  final int unreadPushCount;
  final VoidCallback? onOpenNotifications;
  final VoidCallback? onOpenChat;
  final bool isLoading;
  final String? errorMessage;
  final Future<void> Function() onRefresh;
  final void Function(int tabIndex) onNavigateTab;
  final void Function(String section)? onOpenAcademicSection;
  final VoidCallback onLogout;

  const TeacherDashboardTab({
    super.key,
    required this.dashboard,
    this.aiInsights,
    this.unreadPushCount = 0,
    this.onOpenNotifications,
    this.onOpenChat,
    required this.isLoading,
    required this.errorMessage,
    required this.onRefresh,
    required this.onNavigateTab,
    this.onOpenAcademicSection,
    required this.onLogout,
  });

  String _banglaDay(String englishDay) {
    const map = {
      'Saturday': 'শনিবার',
      'Sunday': 'রবিবার',
      'Monday': 'সোমবার',
      'Tuesday': 'মঙ্গলবার',
      'Wednesday': 'বুধবার',
      'Thursday': 'বৃহস্পতিবার',
      'Friday': 'শুক্রবার',
    };
    return map[englishDay] ?? englishDay;
  }

  @override
  Widget build(BuildContext context) {
    final teacher = dashboard?.teacher ?? TeacherApiService.currentTeacher;
    final institution = dashboard?.institution ?? TeacherApiService.currentInstitution;
    final stats = dashboard?.stats;

    return Scaffold(
      appBar: AppBar(
        title: Row(
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(8),
              child: Image.asset(
                'assets/images/teacher_app_logo.png',
                width: 32,
                height: 32,
                fit: BoxFit.contain,
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                TeacherLanguage.t('Teacher Dashboard', 'শিক্ষক ড্যাশবোর্ড'),
                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
                overflow: TextOverflow.ellipsis,
              ),
            ),
          ],
        ),
        actions: [
          IconButton(
            tooltip: TeacherLanguage.t('Complaint & Support Box', 'অভিযোগ ও সাপোর্ট বক্স'),
            icon: const Icon(Icons.support_agent_rounded, size: 22, color: Color(0xFFE11D48)),
            onPressed: () {
              Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const TeacherComplaintScreen()),
              );
            },
          ),
          IconButton(
            tooltip: TeacherLanguage.t('App Settings & Language', 'অ্যাপ সেটিংস ও ভাষা'),
            icon: const Icon(Icons.settings_outlined, size: 21, color: Color(0xFF0F172A)),
            onPressed: () {
              Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const TeacherSettingsScreen()),
              );
            },
          ),
          IconButton(
            tooltip: TeacherLanguage.t('In-App Messaging', 'ইন-অ্যাপ মেসেজিং'),
            icon: const Icon(Icons.chat_bubble_outline, size: 20, color: Color(0xFF059669)),
            onPressed: onOpenChat,
          ),
          IconButton(
            tooltip: TeacherLanguage.t('Push Notifications', 'পুশ নোটিফিকেশন'),
            icon: Badge(
              isLabelVisible: unreadPushCount > 0,
              label: Text('$unreadPushCount'),
              child: const Icon(Icons.notifications_outlined, size: 22),
            ),
            onPressed: onOpenNotifications,
          ),
          IconButton(
            tooltip: TeacherLanguage.t('Refresh', 'রিফ্রেশ করুন'),
            icon: const Icon(Icons.refresh, size: 21),
            onPressed: onRefresh,
          ),
          IconButton(
            tooltip: TeacherLanguage.t('Logout', 'লগআউট'),
            icon: const Icon(Icons.logout, size: 20, color: Color(0xFFE11D48)),
            onPressed: onLogout,
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: onRefresh,
        color: const Color(0xFF059669),
        child: isLoading && dashboard == null
            ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
            : errorMessage != null && dashboard == null
                ? ListView(
                    padding: const EdgeInsets.all(24),
                    children: [
                      const SizedBox(height: 60),
                      const Icon(Icons.cloud_off, size: 52, color: Color(0xFF94A3B8)),
                      const SizedBox(height: 12),
                      Text(
                        errorMessage!,
                        textAlign: TextAlign.center,
                        style: const TextStyle(color: Color(0xFF475569), fontSize: 14),
                      ),
                      const SizedBox(height: 16),
                      Center(
                        child: ElevatedButton.icon(
                          onPressed: onRefresh,
                          icon: const Icon(Icons.refresh),
                          label: const Text('পুনরায় চেষ্টা করুন'),
                          style: ElevatedButton.styleFrom(
                            backgroundColor: const Color(0xFF059669),
                            foregroundColor: Colors.white,
                          ),
                        ),
                      ),
                    ],
                  )
                : Align(
                    alignment: Alignment.topCenter,
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(maxWidth: 960),
                      child: ListView(
                        padding: const EdgeInsets.all(16),
                        children: [
                          if (dashboard?.isOfflineCached == true) ...[
                            Container(
                              margin: const EdgeInsets.only(bottom: 12),
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                              decoration: BoxDecoration(
                                color: const Color(0xFFFFFBEB),
                                borderRadius: BorderRadius.circular(14),
                                border: Border.all(color: const Color(0xFFFCD34D)),
                              ),
                              child: Row(
                                children: [
                                  const Icon(Icons.cloud_off_rounded, size: 18, color: Color(0xFFD97706)),
                                  const SizedBox(width: 10),
                                  Expanded(
                                    child: Text(
                                      TeacherLanguage.t(
                                        'Offline Mode • Showing cached dashboard data',
                                        'অফলাইন মোড • ইন্টারনেট না থাকায় সংরক্ষিত পুরোনো ড্যাশবোর্ড তথ্য দেখানো হচ্ছে',
                                      ),
                                      style: const TextStyle(
                                        fontSize: 12,
                                        fontWeight: FontWeight.w600,
                                        color: Color(0xFF92400E),
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                          // Teacher Hero Card
                          Container(
                            padding: const EdgeInsets.all(20),
                            decoration: BoxDecoration(
                              gradient: const LinearGradient(
                                colors: [Color(0xFF0F172A), Color(0xFF1E293B)],
                                begin: Alignment.topLeft,
                                end: Alignment.bottomRight,
                              ),
                              borderRadius: BorderRadius.circular(20),
                              boxShadow: [
                                BoxShadow(
                                  color: Colors.black.withValues(alpha: 0.12),
                                  blurRadius: 12,
                                  offset: const Offset(0, 4),
                                ),
                              ],
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    CircleAvatar(
                                      radius: 28,
                                      backgroundColor: const Color(0xFF059669),
                                      child: (teacher?.photo != null && teacher!.photo!.isNotEmpty)
                                          ? ClipOval(
                                              child: Image.network(
                                                teacher.photo!,
                                                width: 56,
                                                height: 56,
                                                fit: BoxFit.cover,
                                                errorBuilder: (_, _, _) => Text(
                                                  teacher.initials,
                                                  style: const TextStyle(
                                                    color: Colors.white,
                                                    fontWeight: FontWeight.bold,
                                                    fontSize: 18,
                                                  ),
                                                ),
                                              ),
                                            )
                                          : Text(
                                              teacher?.initials ?? 'T',
                                              style: const TextStyle(
                                                color: Colors.white,
                                                fontWeight: FontWeight.bold,
                                                fontSize: 18,
                                              ),
                                            ),
                                    ),
                                    const SizedBox(width: 14),
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          Text(
                                            teacher?.name ?? 'শিক্ষক',
                                            style: const TextStyle(
                                              color: Colors.white,
                                              fontWeight: FontWeight.bold,
                                              fontSize: 17,
                                            ),
                                          ),
                                          const SizedBox(height: 2),
                                          Text(
                                            '${teacher?.designation ?? ''} • ${teacher?.department ?? ''}',
                                            style: const TextStyle(
                                              color: Color(0xFF94A3B8),
                                              fontSize: 12,
                                            ),
                                          ),
                                          if (teacher != null && teacher.employeeId.isNotEmpty) ...[
                                            const SizedBox(height: 2),
                                            Text(
                                              'ID: ${teacher.employeeId}',
                                              style: const TextStyle(
                                                color: Color(0xFFCBD5E1),
                                                fontSize: 11,
                                                fontWeight: FontWeight.w600,
                                              ),
                                            ),
                                          ],
                                          if (institution != null) ...[
                                            const SizedBox(height: 6),
                                            Container(
                                              padding: const EdgeInsets.symmetric(
                                                horizontal: 8,
                                                vertical: 3,
                                              ),
                                              decoration: BoxDecoration(
                                                color: const Color(0xFF059669).withValues(alpha: 0.25),
                                                borderRadius: BorderRadius.circular(6),
                                                border: Border.all(
                                                  color: const Color(0xFF059669).withValues(alpha: 0.5),
                                                ),
                                              ),
                                              child: Row(
                                                mainAxisSize: MainAxisSize.min,
                                                children: [
                                                  if (institution.logo != null && institution.logo!.isNotEmpty) ...[
                                                    ClipRRect(
                                                      borderRadius: BorderRadius.circular(4),
                                                      child: Image.network(
                                                        institution.logo!,
                                                        width: 16,
                                                        height: 16,
                                                        fit: BoxFit.cover,
                                                        errorBuilder: (_, _, _) => const Icon(
                                                          Icons.school_rounded,
                                                          size: 14,
                                                          color: Color(0xFF34D399),
                                                        ),
                                                      ),
                                                    ),
                                                    const SizedBox(width: 5),
                                                  ],
                                                  Flexible(
                                                    child: Text(
                                                      institution.name,
                                                      overflow: TextOverflow.ellipsis,
                                                      style: const TextStyle(
                                                        color: Color(0xFF34D399),
                                                        fontSize: 11,
                                                        fontWeight: FontWeight.w600,
                                                      ),
                                                    ),
                                                  ),
                                                ],
                                              ),
                                            ),
                                          ],
                                        ],
                                      ),
                                    ),
                                  ],
                                ),
                                const Divider(color: Color(0xFF334155), height: 26),
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  children: [
                                    Text(
                                      'আইডি: ${teacher?.employeeId ?? '-'}',
                                      style: const TextStyle(color: Color(0xFF94A3B8), fontSize: 12),
                                    ),
                                    Text(
                                      '${_banglaDay(dashboard?.todayDay ?? '')} • ${dashboard?.todayDate ?? ''}',
                                      style: const TextStyle(color: Color(0xFFCBD5E1), fontSize: 12),
                                    ),
                                  ],
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 18),

                          // Live Metrics Grid
                          LayoutBuilder(
                            builder: (context, constraints) {
                              final crossAxisCount = constraints.maxWidth > 620 ? 4 : 2;
                              return GridView.count(
                                crossAxisCount: crossAxisCount,
                                shrinkWrap: true,
                                physics: const NeverScrollableScrollPhysics(),
                                mainAxisSpacing: 10,
                                crossAxisSpacing: 10,
                                childAspectRatio: 1.55,
                                children: [
                                  _MetricCard(
                                    title: TeacherLanguage.t('Total Classes', 'মোট শ্রেণি'),
                                    value: '${stats?.totalClasses ?? 0}',
                                    icon: Icons.class_outlined,
                                    color: const Color(0xFF0284C7),
                                  ),
                                  _MetricCard(
                                    title: TeacherLanguage.t('Total Students', 'মোট শিক্ষার্থী'),
                                    value: '${stats?.totalStudents ?? 0}',
                                    icon: Icons.groups_outlined,
                                    color: const Color(0xFF059669),
                                  ),
                                  _MetricCard(
                                    title: TeacherLanguage.t("Today's Attendance", 'আজকের হাজিরা'),
                                    value: '${stats?.attendanceTodayCount ?? 0}',
                                    icon: Icons.check_circle_outline,
                                    color: const Color(0xFFD97706),
                                  ),
                                  _MetricCard(
                                    title: TeacherLanguage.t('Pending Leaves', 'অনিষ্পন্ন ছুটি'),
                                    value: '${stats?.pendingLeavesCount ?? 0}',
                                    icon: Icons.event_busy_outlined,
                                    color: const Color(0xFF7C3AED),
                                  ),
                                ],
                              );
                            },
                          ),
                          const SizedBox(height: 20),

                          // QR Scan Attendance Banner (Matches Institution Portal Style)
                          _QrAttendanceBannerCard(
                            onTap: () {
                              Navigator.of(context).push(
                                MaterialPageRoute(
                                  builder: (_) => QrAttendanceScreen(
                                    classes: dashboard?.classes ?? const [],
                                    onAttendanceRecorded: onRefresh,
                                  ),
                                ),
                              );
                            },
                          ),
                          const SizedBox(height: 10),

                          // My Class Attendance Summary Banner
                          _MyClassAttendanceBannerCard(
                            onTap: () {
                              Navigator.of(context).push(
                                MaterialPageRoute(
                                  builder: (_) => MyClassAttendanceScreen(
                                    classes: dashboard?.classes ?? const [],
                                  ),
                                ),
                              );
                            },
                          ),
                          const SizedBox(height: 10),

                          // My Own Attendance Banner
                          _MyAttendanceBannerCard(
                            onTap: () {
                              Navigator.of(context).push(
                                MaterialPageRoute(
                                  builder: (_) => const MyAttendanceScreen(),
                                ),
                              );
                            },
                          ),
                          const SizedBox(height: 10),

                          // Teacher Leave Application Banner
                          _TeacherLeaveBannerCard(
                            onTap: () {
                              Navigator.of(context).push(
                                MaterialPageRoute(
                                  builder: (_) => const TeacherLeaveScreen(),
                                ),
                              );
                            },
                          ),
                          const SizedBox(height: 18),

                          // Quick Actions
                          Text(
                            TeacherLanguage.t('Quick Actions', 'দ্রুত কার্যক্রম (Quick Actions)'),
                            style: const TextStyle(
                              fontSize: 15,
                              fontWeight: FontWeight.bold,
                              color: Color(0xFF0F172A),
                            ),
                          ),
                          const SizedBox(height: 10),
                          Wrap(
                            spacing: 10,
                            runSpacing: 10,
                            children: [
                              _QuickActionChip(
                                icon: Icons.assignment_add,
                                label: TeacherLanguage.t('Daily Homework', 'দৈনিক হোমওয়ার্ক'),
                                color: const Color(0xFF059669),
                                onTap: () => onOpenAcademicSection != null
                                    ? onOpenAcademicSection!('homework')
                                    : onNavigateTab(3),
                              ),
                              _QuickActionChip(
                                icon: Icons.payments_outlined,
                                label: TeacherLanguage.t('Student Fees', 'শিক্ষার্থী ফি ও লেনদেন'),
                                color: const Color(0xFF059669),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => const StudentFeeCollectionScreen(),
                                    ),
                                  );
                                },
                              ),
                              _QuickActionChip(
                                icon: Icons.edit_note_rounded,
                                label: TeacherLanguage.t('Class Report & Plan', 'ক্লাস রিপোর্ট ও প্ল্যান'),
                                color: const Color(0xFF4F46E5),
                                onTap: () => onOpenAcademicSection != null
                                    ? onOpenAcademicSection!('reports')
                                    : onNavigateTab(3),
                              ),
                              _QuickActionChip(
                                icon: Icons.calendar_month_rounded,
                                label: TeacherLanguage.t('Attendance Calendar', 'হাজিরা ক্যালেন্ডার'),
                                color: const Color(0xFF0D9488),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => AttendanceCalendarScreen(
                                        classes: dashboard?.classes ?? const [],
                                      ),
                                    ),
                                  );
                                },
                              ),
                              _QuickActionChip(
                                icon: Icons.people_outline,
                                label: TeacherLanguage.t('Student List', 'শিক্ষার্থী তালিকা'),
                                color: const Color(0xFF0284C7),
                                onTap: () => onNavigateTab(1),
                              ),
                              _QuickActionChip(
                                icon: Icons.how_to_reg,
                                label: TeacherLanguage.t('Attendance & 12-Month', 'হাজিরা ও ১২ মাস'),
                                color: const Color(0xFF059669),
                                onTap: () => onNavigateTab(2),
                              ),
                              _QuickActionChip(
                                icon: Icons.grade_outlined,
                                label: TeacherLanguage.t('Marks Entry', 'নম্বর এন্ট্রি'),
                                color: const Color(0xFFD97706),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => TeacherMarksTab(
                                        classes: dashboard?.classes ?? const [],
                                      ),
                                    ),
                                  );
                                },
                              ),
                              _QuickActionChip(
                                icon: Icons.person_outline,
                                label: TeacherLanguage.t('Profile & Notices', 'প্রোফাইল ও নোটিশ'),
                                color: const Color(0xFF7C3AED),
                                onTap: () => onNavigateTab(4),
                              ),
                              _QuickActionChip(
                                icon: Icons.person_off_outlined,
                                label: TeacherLanguage.t('Absent Report', 'অনুপস্থিত রিপোর্ট'),
                                color: const Color(0xFFDC2626),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => AbsentStudentReportScreen(
                                        classes: dashboard?.classes ?? const [],
                                      ),
                                    ),
                                  );
                                },
                              ),
                              _QuickActionChip(
                                icon: Icons.pie_chart_outline_rounded,
                                label: TeacherLanguage.t('Syllabus & Progress', 'সিলেবাস ও অগ্রগতি'),
                                color: const Color(0xFF059669),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => SyllabusProgressScreen(
                                        classes: dashboard?.classes ?? const [],
                                      ),
                                    ),
                                  );
                                },
                              ),
                              _QuickActionChip(
                                icon: Icons.campaign_outlined,
                                label: TeacherLanguage.t('Class Notice', 'ক্লাস নোটিশ'),
                                color: const Color(0xFF4F46E5),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => ClassNoticeComposerScreen(
                                        classes: dashboard?.classes ?? const [],
                                      ),
                                    ),
                                  );
                                },
                              ),
                              _QuickActionChip(
                                icon: Icons.family_restroom_outlined,
                                label: TeacherLanguage.t('Guardian Message', 'অভিভাবক বার্তা'),
                                color: const Color(0xFF0284C7),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => GuardianCommunicationScreen(
                                        classes: dashboard?.classes ?? const [],
                                      ),
                                    ),
                                  );
                                },
                              ),
                              _QuickActionChip(
                                icon: Icons.insights_rounded,
                                label: TeacherLanguage.t('Performance & Weak ID', 'অগ্রগতি ও দুর্বল ছাত্র'),
                                color: const Color(0xFFE11D48),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => StudentPerformanceScreen(
                                        classes: dashboard?.classes ?? const [],
                                      ),
                                    ),
                                  );
                                },
                              ),
                              _QuickActionChip(
                                icon: Icons.folder_copy_outlined,
                                label: TeacherLanguage.t('Teaching Materials', 'শিক্ষা উপকরণ'),
                                color: const Color(0xFF7C3AED),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => TeachingMaterialsScreen(
                                        classes: dashboard?.classes ?? const [],
                                      ),
                                    ),
                                  );
                                },
                              ),
                              _QuickActionChip(
                                icon: Icons.sync_rounded,
                                label: TeacherLanguage.t('Offline & Auto Sync', 'অফলাইন ও অটো সিঙ্ক'),
                                color: const Color(0xFF0F766E),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => const TeacherOfflineSyncScreen(),
                                    ),
                                  );
                                },
                              ),
                              _QuickActionChip(
                                icon: Icons.settings_outlined,
                                label: TeacherLanguage.t('Settings & Language', 'সেটিংস ও ভাষা'),
                                color: const Color(0xFF334155),
                                onTap: () {
                                  Navigator.of(context).push(
                                    MaterialPageRoute(
                                      builder: (_) => const TeacherSettingsScreen(),
                                    ),
                                  );
                                },
                              ),
                            ],
                          ),

                          if (aiInsights != null) ...[
                            const SizedBox(height: 22),
                            _AiInsightsCard(
                              insights: aiInsights!,
                              onOpenAttendance: () => onNavigateTab(2),
                              onOpenPlanning: () => onNavigateTab(3),
                            ),
                          ],
                          const SizedBox(height: 22),

                          // Today's Routine
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Text(
                                TeacherLanguage.t("Today's Class Routine", 'আজকের ক্লাস রুটিন'),
                                style: const TextStyle(
                                  fontSize: 15,
                                  fontWeight: FontWeight.bold,
                                  color: Color(0xFF0F172A),
                                ),
                              ),
                              TextButton(
                                onPressed: () => onNavigateTab(3),
                                child: Text(TeacherLanguage.t('Full Routine', 'সম্পূর্ণ রুটিন')),
                              ),
                            ],
                          ),
                          const SizedBox(height: 6),
                          if ((dashboard?.todayRoutines ?? const []).isEmpty)
                            Card(
                              child: Padding(
                                padding: const EdgeInsets.all(18),
                                child: Row(
                                  children: const [
                                    Icon(Icons.event_available, color: Color(0xFF94A3B8)),
                                    SizedBox(width: 12),
                                    Expanded(
                                      child: Text(
                                        'আজকের জন্য কোনো ক্লাস রুটিন নির্ধারিত নেই।',
                                        style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            )
                          else
                            ...dashboard!.todayRoutines.map(
                              (rt) => Card(
                                margin: const EdgeInsets.only(bottom: 8),
                                child: ListTile(
                                  leading: Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                    decoration: BoxDecoration(
                                      color: const Color(0xFFECFDF5),
                                      borderRadius: BorderRadius.circular(10),
                                    ),
                                    child: Text(
                                      'পিরিয়ড ${rt.periodNumber}',
                                      style: const TextStyle(
                                        color: Color(0xFF059669),
                                        fontWeight: FontWeight.bold,
                                        fontSize: 11,
                                      ),
                                    ),
                                  ),
                                  title: Text(
                                    rt.subject,
                                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                  ),
                                  subtitle: Text(
                                    '${rt.className}${rt.sectionName.isNotEmpty ? ' • ${rt.sectionName}' : ''}${rt.room != null && rt.room!.isNotEmpty ? ' • ${rt.room}' : ''}',
                                    style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                                  ),
                                  trailing: Text(
                                    '${rt.startTime}\n${rt.endTime}',
                                    textAlign: TextAlign.right,
                                    style: const TextStyle(
                                      fontSize: 11,
                                      fontWeight: FontWeight.w600,
                                      color: Color(0xFF334155),
                                    ),
                                  ),
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                  ),
      ),
    );
  }
}

class _QrAttendanceBannerCard extends StatelessWidget {
  final VoidCallback onTap;

  const _QrAttendanceBannerCard({required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0xFFF3F0FF),
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFDDD6FE)),
          ),
          child: const Row(
            children: [
              Icon(Icons.photo_camera_rounded, color: Color(0xFF312E81), size: 28),
              SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'QR স্ক্যান হাজিরা',
                      style: TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w800,
                        color: Color(0xFF312E81),
                      ),
                    ),
                    SizedBox(height: 2),
                    Text(
                      'শিক্ষার্থীর কার্ডের QR ক্যামেরায় স্ক্যান করে হাজিরা নিন',
                      style: TextStyle(
                        fontSize: 12,
                        color: Color(0xFF6D28D9),
                      ),
                    ),
                  ],
                ),
              ),
              Icon(Icons.arrow_forward, color: Color(0xFF6D28D9), size: 20),
            ],
          ),
        ),
      ),
    );
  }
}

class _MyClassAttendanceBannerCard extends StatelessWidget {
  final VoidCallback onTap;

  const _MyClassAttendanceBannerCard({required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0xFFEFF4FF),
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFBFDBFE)),
          ),
          child: const Row(
            children: [
              Icon(Icons.calendar_month_rounded, color: Color(0xFF1E3A8A), size: 28),
              SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'আমার শ্রেণির হাজিরা',
                      style: TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w800,
                        color: Color(0xFF1E3A8A),
                      ),
                    ),
                    SizedBox(height: 2),
                    Text(
                      'কোন শিক্ষার্থী কত দিন এসেছে, কত দিন আসেনি, কে দেরিতে এসেছে',
                      style: TextStyle(
                        fontSize: 12,
                        color: Color(0xFF3B5BDB),
                      ),
                    ),
                  ],
                ),
              ),
              SizedBox(width: 8),
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    'দেখুন',
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.bold,
                      color: Color(0xFF1D4ED8),
                    ),
                  ),
                  SizedBox(width: 4),
                  Icon(Icons.arrow_forward, color: Color(0xFF1D4ED8), size: 18),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _MyAttendanceBannerCard extends StatelessWidget {
  final VoidCallback onTap;

  const _MyAttendanceBannerCard({required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0xFFE6FDF0),
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFA7F3D0)),
          ),
          child: const Row(
            children: [
              Icon(Icons.access_time_rounded, color: Color(0xFF064E3B), size: 28),
              SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'আমার হাজিরা',
                      style: TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w800,
                        color: Color(0xFF064E3B),
                      ),
                    ),
                    SizedBox(height: 2),
                    Text(
                      'আজ কখন এসেছেন, এই মাসে উপস্থিত, অনুপস্থিত, ছুটি ও দেরি কত দিন, সব দেখুন',
                      style: TextStyle(
                        fontSize: 12,
                        color: Color(0xFF047857),
                      ),
                    ),
                  ],
                ),
              ),
              SizedBox(width: 8),
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    'দেখুন',
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.bold,
                      color: Color(0xFF065F46),
                    ),
                  ),
                  SizedBox(width: 4),
                  Icon(Icons.arrow_forward, color: Color(0xFF065F46), size: 18),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _TeacherLeaveBannerCard extends StatelessWidget {
  final VoidCallback onTap;

  const _TeacherLeaveBannerCard({required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0xFFFFFBEB),
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFFDE68A)),
          ),
          child: const Row(
            children: [
              Icon(Icons.event_note_rounded, color: Color(0xFF78350F), size: 28),
              SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'ছুটির আবেদন',
                      style: TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w800,
                        color: Color(0xFF78350F),
                      ),
                    ),
                    SizedBox(height: 2),
                    Text(
                      'ছুটির জন্য আবেদন করুন, বছরের ছুটির হিসাব ও আবেদনের অবস্থা দেখুন',
                      style: TextStyle(
                        fontSize: 12,
                        color: Color(0xFFB45309),
                      ),
                    ),
                  ],
                ),
              ),
              SizedBox(width: 8),
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    'দেখুন',
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.bold,
                      color: Color(0xFF92400E),
                    ),
                  ),
                  SizedBox(width: 4),
                  Icon(Icons.arrow_forward, color: Color(0xFF92400E), size: 18),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _MetricCard extends StatelessWidget {
  final String title;
  final String value;
  final IconData icon;
  final Color color;

  const _MetricCard({
    required this.title,
    required this.value,
    required this.icon,
    required this.color,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Icon(icon, color: color, size: 22),
              Text(
                value,
                style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: color),
              ),
            ],
          ),
          Text(
            title,
            style: const TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w600,
              color: Color(0xFF475569),
            ),
          ),
        ],
      ),
    );
  }
}

class _QuickActionChip extends StatelessWidget {
  final IconData icon;
  final String label;
  final Color color;
  final VoidCallback onTap;

  const _QuickActionChip({
    required this.icon,
    required this.label,
    required this.color,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(14),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: color.withValues(alpha: 0.25)),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 18, color: color),
            const SizedBox(width: 8),
            Text(
              label,
              style: TextStyle(color: color, fontWeight: FontWeight.w700, fontSize: 13),
            ),
          ],
        ),
      ),
    );
  }
}

class _AiInsightsCard extends StatelessWidget {
  final TeacherAiInsights insights;
  final VoidCallback onOpenAttendance;
  final VoidCallback onOpenPlanning;

  const _AiInsightsCard({
    required this.insights,
    required this.onOpenAttendance,
    required this.onOpenPlanning,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [Color(0xFFECFDF5), Color(0xFFF0F9FF)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFA7F3D0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(
                  color: const Color(0xFF059669),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: const Icon(Icons.auto_awesome, color: Colors.white, size: 18),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'AI একাডেমিক বিশ্লেষণ (${insights.year})',
                      style: const TextStyle(
                        fontWeight: FontWeight.bold,
                        fontSize: 15,
                        color: Color(0xFF0F172A),
                      ),
                    ),
                    const Text(
                      'বার্ষিক হাজিরা, লেট প্যাটার্ন ও ভবিষ্যৎ পাঠ পরিকল্পনা',
                      style: TextStyle(fontSize: 11, color: Color(0xFF475569)),
                    ),
                  ],
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: const Color(0xFF10B981)),
                ),
                child: Text(
                  'স্কোর ${insights.healthScore.toStringAsFixed(0)}%',
                  style: const TextStyle(
                    fontWeight: FontWeight.w800,
                    fontSize: 12,
                    color: Color(0xFF059669),
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              _AiStatChip(
                label: 'উপস্থিতি: ${insights.attendanceRate.toStringAsFixed(1)}%',
                color: const Color(0xFF059669),
              ),
              _AiStatChip(
                label: 'দেরি হার: ${insights.lateRate.toStringAsFixed(1)}%',
                color: Colors.orange.shade800,
              ),
              _AiStatChip(
                label: 'ভবিষ্যৎ ক্লাস প্ল্যান: ${insights.plannedReportsCount}',
                color: const Color(0xFF2563EB),
              ),
              _AiStatChip(
                label: 'আসন্ন হোমওয়ার্ক: ${insights.upcomingHomeworksCount}',
                color: const Color(0xFF7C3AED),
              ),
            ],
          ),
          if (insights.recommendations.isNotEmpty) ...[
            const SizedBox(height: 12),
            ...insights.recommendations.map(
              (rec) => Container(
                margin: const EdgeInsets.only(bottom: 8),
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: const Color(0xFFE2E8F0)),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      rec.title,
                      style: const TextStyle(
                        fontWeight: FontWeight.bold,
                        fontSize: 13,
                        color: Color(0xFF0F172A),
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      rec.detail,
                      style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                    ),
                  ],
                ),
              ),
            ),
          ],
          if (insights.atRiskStudents.isNotEmpty) ...[
            const SizedBox(height: 6),
            const Text(
              'বিশেষ নজরদারি প্রয়োজন (কম উপস্থিতি / নিয়মিত দেরি):',
              style: TextStyle(
                fontWeight: FontWeight.bold,
                fontSize: 12,
                color: Color(0xFFB91C1C),
              ),
            ),
            const SizedBox(height: 6),
            ...insights.atRiskStudents.take(3).map(
                  (st) => ListTile(
                    dense: true,
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.warning_amber_rounded, color: Colors.orange, size: 20),
                    title: Text(
                      '${st.name} (রোল #${st.rollNumber})',
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12),
                    ),
                    subtitle: Text(
                      st.riskReason,
                      style: const TextStyle(fontSize: 11, color: Color(0xFF991B1B)),
                    ),
                    trailing: TextButton(
                      onPressed: onOpenAttendance,
                      child: const Text('দেখুন', style: TextStyle(fontSize: 11)),
                    ),
                  ),
                ),
          ],
          const SizedBox(height: 6),
          Row(
            children: [
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: onOpenAttendance,
                  icon: const Icon(Icons.calendar_month, size: 16),
                  label: const Text('১২ মাসের হাজিরা', style: TextStyle(fontSize: 12)),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: ElevatedButton.icon(
                  onPressed: onOpenPlanning,
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF059669),
                    foregroundColor: Colors.white,
                  ),
                  icon: const Icon(Icons.event_note, size: 16),
                  label: const Text('পাঠ পরিকল্পনা', style: TextStyle(fontSize: 12)),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _AiStatChip extends StatelessWidget {
  final String label;
  final Color color;

  const _AiStatChip({required this.label, required this.color});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(8),
        border: Border.all(color: color.withValues(alpha: 0.3)),
      ),
      child: Text(
        label,
        style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: color),
      ),
    );
  }
}
