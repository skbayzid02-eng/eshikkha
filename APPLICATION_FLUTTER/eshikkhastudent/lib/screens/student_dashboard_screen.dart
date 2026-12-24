import 'dart:async';
import 'package:flutter/material.dart';
import '../localization/app_localizations.dart';
import '../models/student_model.dart';
import '../models/textbook_model.dart';
import '../services/api_service.dart';
import '../services/student_offline_sync_manager.dart';
import '../widgets/offline_sync_banner.dart';
import 'guardian_home_screen.dart';
import 'student_complaint_screen.dart';
import 'academic_details_screen.dart';
import 'class_discussion_screen.dart';
import 'class_notice_screen.dart';
import 'student_fees_screen.dart';
import 'download_center_screen.dart';
import 'exam_hub_screen.dart';
import 'guardian_notification_screen.dart';
import 'settings_screen.dart';
import 'student_notification_chat_screen.dart';
import 'student_qr_code_screen.dart';
import 'study_progress_screen.dart';
import 'sync_status_screen.dart';
import 'teacher_info_screen.dart';
import 'student_home_tab.dart';
import 'student_study_tab.dart';
import 'student_attendance_tab.dart';
import 'student_results_tab.dart';
import 'student_profile_tab.dart';

class StudentDashboardScreen extends StatefulWidget {
  final int studentId;

  const StudentDashboardScreen({super.key, this.studentId = 2});

  @override
  State<StudentDashboardScreen> createState() => _StudentDashboardScreenState();
}

class _StudentDashboardScreenState extends State<StudentDashboardScreen> {
  int _currentIndex = 0;
  bool _isLoading = true;
  StudentProfile? _profile;
  List<TextbookModel> _textbooks = [];
  List<HomeworkItem> _homeworks = [];
  List<ClassReportItem> _classReports = [];
  List<RoutineItem> _routines = [];
  List<ExamScheduleItem> _examSchedules = [];
  List<ExamTerm> _examTerms = [];
  List<Map<String, dynamic>> _messages = [];
  List<Map<String, dynamic>> _notices = [];
  List<StudySubjectItem> _studySubjects = [];
  List<PracticalLabItem> _practicals = [];
  Map<String, dynamic>? _profileHub;
  double _dueFeesAmount = 3500.0;
  List<Map<String, dynamic>> _profileRecentFees = [];
  String _todayAttendanceStatus = 'present';
  String _todayAttendanceRemarks = 'RFID Gate Entry: 07:54 AM';
  double _attendancePercentage = 96.4;
  double _overallPercentage = 58.0;
  Timer? _pushPollTimer;
  int _lastPushId = 0;

  @override
  void initState() {
    super.initState();
    StudentOfflineSyncManager.init(
      tokenProvider: () => ApiService.currentAuthToken,
      baseUrlProvider: () => ApiService.studentBaseUrl,
    );
    _loadData();
    _initRealtimePush();
  }

  @override
  void dispose() {
    _pushPollTimer?.cancel();
    StudentOfflineSyncManager.stopAutoSync();
    super.dispose();
  }

  Future<void> _initRealtimePush() async {
    await _pollStudentPush(initial: true);
    _pushPollTimer = Timer.periodic(
      const Duration(seconds: 8),
      (_) => _pollStudentPush(initial: false),
    );
  }

  Future<void> _pollStudentPush({required bool initial}) async {
    final data = await ApiService.getStudentPushNotifications(
      afterId: initial ? null : (_lastPushId > 0 ? _lastPushId : null),
    );
    if (!mounted || data['success'] != true) return;

    final latestId = (data['latest_id'] as num?)?.toInt() ?? _lastPushId;
    final incoming = data['notifications'] is List
        ? (data['notifications'] as List).whereType<Map<String, dynamic>>().toList()
        : const <Map<String, dynamic>>[];

    _lastPushId = latestId;

    if (!initial && incoming.isNotEmpty) {
      final latest = incoming.last;
      if (latest['type']?.toString() == 'qr_attendance') {
        final payload = latest['data'] is Map ? latest['data'] as Map : const {};
        final liveStatus = payload['status']?.toString() ?? 'present';
        final liveDate = payload['date']?.toString() ?? '';
        final liveTime = payload['time']?.toString() ?? '';
        setState(() {
          _todayAttendanceStatus = liveStatus;
          _todayAttendanceRemarks = liveTime.isNotEmpty
              ? 'QR হাজিরা: $liveDate • $liveTime'
              : (latest['body']?.toString() ?? _todayAttendanceRemarks);
        });
        _loadData();
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          behavior: SnackBarBehavior.floating,
          backgroundColor: latest['type']?.toString() == 'qr_attendance'
              ? const Color(0xFF059669)
              : const Color(0xFF1E1B4B),
          duration: const Duration(seconds: 5),
          content: Text(
            '${latest['title'] ?? 'নতুন নোটিফিকেশন'}: ${latest['body'] ?? ''}',
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
          ),
          action: SnackBarAction(
            label: 'দেখুন',
            textColor: const Color(0xFFA5B4FC),
            onPressed: _openNotificationAndChat,
          ),
        ),
      );
    }
  }

  Future<void> _openQrCodeScreen() async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => const StudentQrCodeScreen()),
    );
    if (mounted) {
      _loadData();
    }
  }

  void _openNotificationAndChat() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => StudentNotificationChatScreen(
          initialTab: 0,
          onCountsChanged: () => _pollStudentPush(initial: true),
        ),
      ),
    );
  }

  void _openFeesLedger() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => StudentFeesScreen(
          studentId: _profile?.id ?? widget.studentId,
          studentName: _profile?.name,
        ),
      ),
    );
  }

  void _openClassNotice() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ClassNoticeScreen(
          studentId: _profile?.id ?? widget.studentId,
          className: _profile?.className ?? 'একাদশ শ্রেণি',
          sectionName: _profile?.sectionName ?? 'বিজ্ঞান-১',
          initialFallbackNotices: _notices,
        ),
      ),
    );
  }

  void _openExamHub({int initialTab = 0}) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ExamHubScreen(
          studentId: _profile?.id ?? widget.studentId,
          className: _profile?.className ?? 'একাদশ শ্রেণি',
          examSchedules: _examSchedules,
          initialTab: initialTab,
        ),
      ),
    );
  }

  void _openStudyProgress() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => StudyProgressScreen(
          studentId: _profile?.id ?? widget.studentId,
          className: _profile?.className ?? 'একাদশ শ্রেণি',
          subjects: _studySubjects,
        ),
      ),
    );
  }

  void _openTeacherInfo() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => TeacherInfoScreen(
          studentId: _profile?.id ?? widget.studentId,
          className: _profile?.className ?? 'একাদশ শ্রেণি',
          sectionName: _profile?.sectionName ?? 'বিজ্ঞান-১',
        ),
      ),
    );
  }

  void _openClassDiscussion() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ClassDiscussionScreen(
          studentId: _profile?.id ?? widget.studentId,
          studentName: _profile?.name ?? 'তানভীর আহমেদ',
          className: _profile?.className ?? 'একাদশ শ্রেণি',
          sectionName: _profile?.sectionName ?? 'বিজ্ঞান-১',
        ),
      ),
    );
  }

  void _openDownloadCenter() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => DownloadCenterScreen(
          studentId: _profile?.id ?? widget.studentId,
          className: _profile?.className ?? 'একাদশ শ্রেণি',
        ),
      ),
    );
  }

  void _openSyncStatus() {
    Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => const SyncStatusScreen()),
    );
  }

  void _openGuardianNotifications() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => GuardianNotificationScreen(
          studentId: _profile?.id ?? widget.studentId,
          studentName: _profile?.name,
        ),
      ),
    );
  }

  void _openSettings() {
    Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => const SettingsScreen()),
    );
  }

  void _openHomeworkSubmissionModal(HomeworkItem hw) {
    final answerCtrl = TextEditingController(text: hw.answerText ?? '');
    final attachmentNameCtrl = TextEditingController(text: hw.attachmentName ?? '');
    final attachmentUrlCtrl = TextEditingController(text: hw.attachmentUrl ?? '');
    String attachmentType = hw.attachmentType ?? 'text';
    bool submitting = false;

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (ctx, setModalState) {
            final isDone = hw.status == 'submitted' || hw.status == 'checked' || hw.status == 'graded';
            final hasFeedback = hw.marksObtained != null ||
                (hw.teacherFeedback != null && hw.teacherFeedback!.isNotEmpty);

            return SafeArea(
              child: Container(
                decoration: const BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
                ),
                padding: EdgeInsets.fromLTRB(
                  20,
                  16,
                  20,
                  MediaQuery.of(ctx).viewInsets.bottom + 24,
                ),
                child: SingleChildScrollView(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Center(
                        child: Container(
                          width: 44,
                          height: 4,
                          decoration: BoxDecoration(
                            color: Colors.grey.shade300,
                            borderRadius: BorderRadius.circular(2),
                          ),
                        ),
                      ),
                      const SizedBox(height: 16),
                      Row(
                        children: [
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                            decoration: BoxDecoration(
                              color: const Color(0xFFEEF2FF),
                              borderRadius: BorderRadius.circular(14),
                            ),
                            child: Text(
                              hw.subject,
                              style: const TextStyle(
                                fontWeight: FontWeight.bold,
                                color: Color(0xFF4F46E5),
                                fontSize: 12,
                              ),
                            ),
                          ),
                          const Spacer(),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                            decoration: BoxDecoration(
                              color: isDone
                                  ? const Color(0xFFECFDF5)
                                  : hw.status == 'overdue'
                                      ? const Color(0xFFFEE2E2)
                                      : const Color(0xFFFEF3C7),
                              borderRadius: BorderRadius.circular(12),
                            ),
                            child: Text(
                              isDone
                                  ? AppLanguage.t('Submitted', 'জমা দেওয়া হয়েছে')
                                  : hw.status == 'overdue'
                                      ? AppLanguage.t('Overdue', 'মেয়াদোত্তীর্ণ')
                                      : AppLanguage.t('Due', 'বাকি আছে'),
                              style: TextStyle(
                                fontWeight: FontWeight.bold,
                                fontSize: 11,
                                color: isDone
                                    ? const Color(0xFF059669)
                                    : hw.status == 'overdue'
                                        ? const Color(0xFFDC2626)
                                        : const Color(0xFFB45309),
                              ),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 12),
                      Text(
                        hw.title,
                        style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        '${AppLanguage.t('Teacher', 'শিক্ষক')}: ${hw.teacherName} • ${AppLanguage.t('Due Date', 'জমার শেষ তারিখ')}: ${hw.dueDate} • ${AppLanguage.t('Marks', 'নম্বর')}: ${hw.totalMarks}',
                        style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                      ),
                      if (hw.description.isNotEmpty) ...[
                        const SizedBox(height: 10),
                        Text(
                          hw.description,
                          style: TextStyle(fontSize: 13.5, color: Colors.grey.shade800, height: 1.45),
                        ),
                      ],
                      if (hasFeedback) ...[
                        const SizedBox(height: 14),
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            color: const Color(0xFFEEF2FF),
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: Text(
                            'শিক্ষকের মূল্যায়ন: ${hw.marksObtained != null ? '${hw.marksObtained}/${hw.totalMarks} • ' : ''}${hw.teacherFeedback ?? ''}',
                            style: const TextStyle(fontSize: 13, color: Color(0xFF3730A3), fontWeight: FontWeight.w600),
                          ),
                        ),
                      ],
                      const SizedBox(height: 16),
                      if (!isDone) ...[
                        Text(
                          AppLanguage.t(
                            'Submit Assignment (Written / Image / PDF)',
                            'অ্যাসাইনমেন্ট জমা দিন (লিখিত উত্তর / ছবি / PDF)',
                          ),
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: Color(0xFF0F172A)),
                        ),
                        const SizedBox(height: 10),
                        SegmentedButton<String>(
                          segments: [
                            ButtonSegment(value: 'text', label: Text(AppLanguage.t('Written', 'লিখিত'), style: const TextStyle(fontSize: 12))),
                            ButtonSegment(value: 'image', label: Text(AppLanguage.t('Image', 'ছবি'), style: const TextStyle(fontSize: 12))),
                            const ButtonSegment(value: 'pdf', label: Text('PDF', style: TextStyle(fontSize: 12))),
                          ],
                          selected: {attachmentType},
                          onSelectionChanged: (s) => setModalState(() => attachmentType = s.first),
                        ),
                        const SizedBox(height: 10),
                        TextField(
                          controller: answerCtrl,
                          maxLines: 3,
                          decoration: InputDecoration(
                            labelText: AppLanguage.t('Your Written Answer / Note', 'আপনার লিখিত উত্তর / নোট'),
                            hintText: AppLanguage.t('Write your answer or details here...', 'এখানে অ্যাসাইনমেন্টের উত্তর বা বিবরণ লিখুন...'),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                          ),
                        ),
                        if (attachmentType != 'text') ...[
                          const SizedBox(height: 10),
                          TextField(
                            controller: attachmentNameCtrl,
                            decoration: InputDecoration(
                              labelText: attachmentType == 'pdf'
                                  ? AppLanguage.t('PDF File Name', 'PDF ফাইলের নাম')
                                  : AppLanguage.t('Image File Name', 'ছবির নাম'),
                              hintText: attachmentType == 'pdf' ? 'assignment.pdf' : 'homework.jpg',
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                            ),
                          ),
                          const SizedBox(height: 8),
                          TextField(
                            controller: attachmentUrlCtrl,
                            decoration: InputDecoration(
                              labelText: AppLanguage.t('File / Drive Link (Optional)', 'ফাইল / ড্রাইভ লিংক (ঐচ্ছিক)'),
                              hintText: 'https://...',
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                            ),
                          ),
                        ],
                        const SizedBox(height: 14),
                        SizedBox(
                          width: double.infinity,
                          height: 48,
                          child: ElevatedButton.icon(
                            onPressed: submitting
                                ? null
                                : () async {
                                    setModalState(() => submitting = true);
                                    final ok = await ApiService.submitHomework(
                                      hw.id,
                                      answerText: answerCtrl.text,
                                      attachmentName: attachmentNameCtrl.text,
                                      attachmentUrl: attachmentUrlCtrl.text,
                                      attachmentType: attachmentType,
                                    );
                                    if (!ctx.mounted) return;
                                    setModalState(() => submitting = false);
                                    if (ok) {
                                      setState(() {
                                        hw.status = 'submitted';
                                        hw.answerText = answerCtrl.text.trim();
                                        hw.attachmentName = attachmentNameCtrl.text.trim();
                                        hw.attachmentUrl = attachmentUrlCtrl.text.trim();
                                        hw.attachmentType = attachmentType;
                                      });
                                      Navigator.of(ctx).pop();
                                      if (!mounted) return;
                                      ScaffoldMessenger.of(context).showSnackBar(
                                        SnackBar(
                                          behavior: SnackBarBehavior.floating,
                                          backgroundColor: const Color(0xFF059669),
                                          content: Text(
                                            AppLanguage.t(
                                              '${hw.subject} assignment submitted successfully!',
                                              '${hw.subject} অ্যাসাইনমেন্ট সফলভাবে জমা দেওয়া হয়েছে!',
                                            ),
                                          ),
                                        ),
                                      );
                                    }
                                  },
                            icon: submitting
                                ? const SizedBox(
                                    width: 16,
                                    height: 16,
                                    child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                                  )
                                : const Icon(Icons.upload_rounded, size: 18),
                            label: Text(
                              AppLanguage.t('Submit Assignment', 'অ্যাসাইনমেন্ট জমা দিন'),
                              style: const TextStyle(fontWeight: FontWeight.bold),
                            ),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: const Color(0xFF5B4DF6),
                              foregroundColor: Colors.white,
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                            ),
                          ),
                        ),
                      ] else ...[
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(14),
                          decoration: BoxDecoration(
                            color: const Color(0xFFECFDF5),
                            borderRadius: BorderRadius.circular(14),
                            border: Border.all(color: const Color(0xFFA7F3D0)),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  const Icon(Icons.check_circle_rounded, color: Color(0xFF059669), size: 20),
                                  const SizedBox(width: 8),
                                  Text(
                                    AppLanguage.t(
                                      'This assignment has been submitted',
                                      'এই অ্যাসাইনমেন্টটি জমা দেওয়া হয়েছে',
                                    ),
                                    style: const TextStyle(fontWeight: FontWeight.bold, color: Color(0xFF065F46)),
                                  ),
                                ],
                              ),
                              if (hw.answerText != null && hw.answerText!.isNotEmpty) ...[
                                const SizedBox(height: 6),
                                Text(
                                  '${AppLanguage.t('Your Answer', 'আপনার উত্তর')}: ${hw.answerText!}',
                                  style: const TextStyle(fontSize: 12.5, color: Color(0xFF065F46)),
                                ),
                              ],
                            ],
                          ),
                        ),
                      ],
                      const SizedBox(height: 10),
                      Align(
                        alignment: Alignment.centerRight,
                        child: TextButton.icon(
                          onPressed: () {
                            Navigator.of(ctx).pop();
                            setState(() => _currentIndex = 1);
                          },
                          icon: const Icon(Icons.auto_stories_rounded, size: 16),
                          label: Text(AppLanguage.t('View All Homework & Study', 'সকল হোমওয়ার্ক ও পড়া দেখুন')),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            );
          },
        );
      },
    );
  }

  Future<void> _loadData() async {
    final data = await ApiService.getStudentPortalData(studentId: widget.studentId);
    final profileHubData = await ApiService.getStudentProfileHub(studentId: widget.studentId);
    final classReportsData = await ApiService.getStudentClassReports(studentId: widget.studentId);

    if (mounted) {
      final profJson = (data['profile'] ?? data['student']) as Map<String, dynamic>? ?? {};
      final attJson = (data['dashboard']?['attendance'] ?? data['attendance']) as Map<String, dynamic>? ?? {};
      final hwData = data['homework'];
      final hwList = (hwData is Map ? (hwData['homeworks'] ?? hwData['items']) : hwData) as List? ?? [];
      final rtData = data['routine'];
      final rtList = (rtData is Map ? (rtData['all_routines'] ?? rtData['items']) : rtData) as List? ?? [];
      final exData = data['exam_routine'] ?? data['exam_schedule'];
      final exList = (exData is Map ? (exData['exam_schedules'] ?? exData['items']) : exData) as List? ?? [];
      final resJson = (data['results'] ?? data['dashboard']?['results_summary']) as Map<String, dynamic>? ?? {};
      final termList = (resJson['terms'] ?? data['terms']) as List? ?? [];
      final msgData = data['messages'];
      final msgList = (msgData is Map ? (msgData['messages'] ?? msgData['items']) : msgData) as List? ?? [];
      final notData = data['notices'];
      final notList = (notData is Map ? (notData['notices'] ?? notData['items']) : notData) as List? ?? [];
      final studyJson = data['study'] as Map<String, dynamic>? ?? {};
      final subList = studyJson['subjects'] as List? ?? [];
      final pracList = studyJson['practicals'] as List? ?? [];

      final profileObj = StudentProfile.fromJson(profJson);
      final initialLevel = ApiService.resolveClassLevel(profileObj.className);
      final textbooks = await ApiService.getTextbooks(
        className: profileObj.className,
        classLevel: initialLevel,
        group: profileObj.group,
        studentId: widget.studentId,
      );

      setState(() {
        _profileHub = profileHubData;
        final feesMap = profileHubData['fees_and_payments'] as Map<String, dynamic>? ?? {};
        _dueFeesAmount = (feesMap['due_amount'] as num?)?.toDouble() ?? 3500.0;
        final historyList = feesMap['recent_history'] as List? ?? [];
        _profileRecentFees = historyList.map((e) => Map<String, dynamic>.from(e)).toList();

        _profile = profileObj;
        _textbooks = textbooks;
        _todayAttendanceStatus = attJson['today_status'] ?? 'present';
        _todayAttendanceRemarks = attJson['today_remarks'] ?? 'RFID Gate Entry: 07:54 AM';
        _attendancePercentage = (attJson['percentage'] as num?)?.toDouble() ?? 96.4;
        _overallPercentage = (resJson['overall_percentage'] as num?)?.toDouble() ?? 58.0;

        _homeworks = hwList.map((e) => HomeworkItem.fromJson(e)).toList();
        final crList = (classReportsData['reports'] as List?)?.whereType<Map<String, dynamic>>().toList() ?? [];
        _classReports = crList.map((e) => ClassReportItem.fromJson(e)).toList();
        _routines = rtList.map((e) => RoutineItem.fromJson(e)).toList();
        _examSchedules = exList.map((e) => ExamScheduleItem.fromJson(e)).toList();
        _examTerms = termList.map((e) => ExamTerm.fromJson(e)).toList();
        _messages = msgList.map((e) => Map<String, dynamic>.from(e)).toList();
        _notices = notList.map((e) => Map<String, dynamic>.from(e)).toList();
        _studySubjects = subList.isNotEmpty
            ? subList.map((e) => StudySubjectItem.fromJson(e)).toList()
            : _buildDefaultStudySubjects();
        _practicals = pracList.isNotEmpty
            ? pracList.map((e) => PracticalLabItem.fromJson(e)).toList()
            : _buildDefaultPracticals();
        _isLoading = false;
      });
    }
  }

  bool get _isClass1 {
    final name = (_profile?.className ?? '').trim().toLowerCase();
    if (name.isEmpty) return false;
    if (name.contains('class 10') || name.contains('class 11') || name.contains('class 12')) return false;
    if (name.contains('দশম') || name.contains('একাদশ') || name.contains('দ্বাদশ')) return false;
    if (name.contains('১০') || name.contains('১১') || name.contains('১২')) return false;
    return name == 'class 1' ||
        name.startsWith('class 1 ') ||
        name.startsWith('class 1(') ||
        name.contains('(class 1)') ||
        name.contains('class 1 (') ||
        name.contains('প্রথম') ||
        name.contains('১ম');
  }

  List<StudySubjectItem> _buildDefaultStudySubjects() {
    return [
      StudySubjectItem(
        id: 1,
        name: 'Higher Mathematics',
        banglaName: 'উচ্চতর গণিত',
        code: 'HM-265',
        chaptersCount: 10,
        completedChapters: 7,
        progress: 70,
        teacherName: 'মুহাম্মদ রফিকুল ইসলাম',
        teacherDesignation: 'সিনিয়র সহকারী শিক্ষক',
        room: 'Room 301',
        colorTheme: 'blue',
        icon: 'calculate_rounded',
        materialsCount: 14,
        topics: ['Matrix & Determinants', 'Vectors', 'Differentiation', 'Integration', 'Coordinate Geometry'],
      ),
      StudySubjectItem(
        id: 2,
        name: 'Physics',
        banglaName: 'পদার্থবিজ্ঞান',
        code: 'PHY-174',
        chaptersCount: 10,
        completedChapters: 6,
        progress: 60,
        teacherName: 'ড. আহসান হাবীব',
        teacherDesignation: 'সহযোগী অধ্যাপক',
        room: 'Lab 2',
        colorTheme: 'orange',
        icon: 'bolt_rounded',
        materialsCount: 12,
        topics: ['Vector Mechanics', 'Work, Power & Energy', 'Gravitation & Gravity'],
      ),
      StudySubjectItem(
        id: 3,
        name: 'Chemistry',
        banglaName: 'রসায়ন',
        code: 'CHEM-176',
        chaptersCount: 8,
        completedChapters: 5,
        progress: 62,
        teacherName: 'মোঃ মোখলেসুর রহমান',
        teacherDesignation: 'সহকারী অধ্যাপক',
        room: 'Lab 1',
        colorTheme: 'emerald',
        icon: 'science_rounded',
        materialsCount: 10,
        topics: ['Qualitative Chemistry', 'Periodic Table', 'Chemical Changes'],
      ),
      StudySubjectItem(
        id: 4,
        name: 'English',
        banglaName: 'ইংরেজি',
        code: 'ENG-107',
        chaptersCount: 12,
        completedChapters: 9,
        progress: 75,
        teacherName: 'মিসেস ফারহানা আক্তার',
        teacherDesignation: 'প্রভাষক',
        room: 'Room 301',
        colorTheme: 'purple',
        icon: 'menu_book_rounded',
        materialsCount: 16,
        topics: ['Reading Skills', 'Grammar in Context', 'Writing Formal Letters & Essays'],
      ),
      StudySubjectItem(
        id: 5,
        name: 'ICT',
        banglaName: 'তথ্য ও যোগাযোগ প্রযুক্তি (ICT)',
        code: 'ICT-275',
        chaptersCount: 6,
        completedChapters: 5,
        progress: 83,
        teacherName: 'প্রকৌশলী তানভীর আহমেদ',
        teacherDesignation: 'আইসিটি ইনস্ট্রাক্টর',
        room: 'Computer Lab',
        colorTheme: 'teal',
        icon: 'computer_rounded',
        materialsCount: 18,
        topics: ['Database Management', 'Web Design & HTML', 'C Programming', 'Digital Bangladesh & AI'],
      ),
      StudySubjectItem(
        id: 6,
        name: 'Biology',
        banglaName: 'জীববিজ্ঞান',
        code: 'BIO-178',
        chaptersCount: 12,
        completedChapters: 7,
        progress: 58,
        teacherName: 'ড. নাসরিন জাহান',
        teacherDesignation: 'সহযোগী অধ্যাপক',
        room: 'Biology Lab',
        colorTheme: 'blue',
        icon: 'biotech_rounded',
        materialsCount: 11,
        topics: ['Cell Structure', 'Plant Physiology', 'Genetics & Evolution'],
      ),
    ];
  }

  List<PracticalLabItem> _buildDefaultPracticals() {
    return [
      PracticalLabItem(
        id: 1,
        title: 'Organic Compounds Synthesis',
        banglaTitle: 'জৈব যৌগ সংশ্লেষণ',
        subject: 'Chemistry',
        experimentsCount: 6,
        labRoom: 'Lab 1',
        icon: 'science_rounded',
        colorTheme: 'teal',
      ),
      PracticalLabItem(
        id: 2,
        title: 'Youngs Modulus Experiment',
        banglaTitle: 'ইয়ং-এর গুণাঙ্ক নির্ণয়',
        subject: 'Physics',
        experimentsCount: 8,
        labRoom: 'Lab 2',
        icon: 'bolt_rounded',
        colorTheme: 'orange',
      ),
      PracticalLabItem(
        id: 3,
        title: 'Plant Tissue Cell Division',
        banglaTitle: 'কোষ বিভাজন পরীক্ষণ',
        subject: 'Biology',
        experimentsCount: 5,
        labRoom: 'Bio Lab',
        icon: 'biotech_rounded',
        colorTheme: 'blue',
      ),
      PracticalLabItem(
        id: 4,
        title: 'SQL Database Connectivity',
        banglaTitle: 'এসকিউএল ডাটাবেজ প্র্যাক্টিক্যাল',
        subject: 'ICT',
        experimentsCount: 10,
        labRoom: 'PC Lab 3',
        icon: 'computer_rounded',
        colorTheme: 'purple',
      ),
    ];
  }

  void _openDrawerMenu() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        return Container(
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
          ),
          child: SafeArea(
            top: false,
            child: SingleChildScrollView(
              padding: EdgeInsets.fromLTRB(20, 14, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(width: 44, height: 4, decoration: BoxDecoration(color: Colors.grey.shade300, borderRadius: BorderRadius.circular(2))),
                  const SizedBox(height: 18),
                  ListTile(
                    leading: ClipRRect(
                      borderRadius: BorderRadius.circular(10),
                      child: Image.asset(
                        'assets/images/student_app_logo.png',
                        width: 40,
                        height: 40,
                        fit: BoxFit.contain,
                      ),
                    ),
                    title: Text(AppStrings.tr('student_view'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(_profile?.name ?? 'Tanvir Ahmed'),
                    trailing: const Icon(Icons.check_circle, color: Color(0xFF2563EB)),
                  ),
                  const Divider(),
                  ListTile(
                    leading: const Icon(Icons.qr_code_2_rounded, color: Color(0xFF4F46E5)),
                    title: Text(AppLanguage.t('My Attendance QR Code', 'আমার হাজিরা QR কোড'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(AppLanguage.t('Secure unique QR code & live attendance time', 'সুরক্ষিত ইউনিক QR কোড ও লাইভ উপস্থিতির সময়')),
                    trailing: const Icon(Icons.arrow_forward_ios_rounded, size: 16),
                    onTap: () {
                      Navigator.pop(ctx);
                      _openQrCodeScreen();
                    },
                  ),
                  const Divider(),
                  ListTile(
                    leading: const Icon(Icons.analytics_outlined, color: Color(0xFFF59E0B)),
                    title: Text(AppStrings.tr('academic_details_title'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(AppLanguage.t('Internal Marks, Grade Sheet & Official Marksheet', 'অভ্যন্তরীণ নম্বর, গ্রেডশিট ও অফিসিয়াল মার্কশিট')),
                    trailing: const Icon(Icons.arrow_forward_ios_rounded, size: 16),
                    onTap: () {
                      Navigator.pop(ctx);
                      Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (_) => AcademicDetailsScreen(
                            studentId: _profile?.id ?? widget.studentId,
                            studentName: _profile?.name ?? 'Tanvir Ahmed',
                          ),
                        ),
                      );
                    },
                  ),
                  const Divider(),
                  ListTile(
                    leading: const Icon(Icons.campaign_rounded, color: Color(0xFF4F46E5)),
                    title: Text(AppLanguage.t('Class Notice', 'শ্রেণির নোটিশ'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(AppLanguage.t('View your class notices (Offline-First)', 'নিজের শ্রেণির সকল নোটিশ (অফলাইন-ফার্স্ট)')),
                    trailing: const Icon(Icons.arrow_forward_ios_rounded, size: 16),
                    onTap: () {
                      Navigator.pop(ctx);
                      _openClassNotice();
                    },
                  ),
                  ListTile(
                    leading: const Icon(Icons.timer_outlined, color: Color(0xFFD97706)),
                    title: Text(AppLanguage.t('Exam Countdown & Preparation', 'পরীক্ষার কাউন্টডাউন ও প্রস্তুতি'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(AppLanguage.t('Days left, syllabus & preparation checklist', 'বাকি দিন, সিলেবাস ও প্রস্তুতি তালিকা')),
                    trailing: const Icon(Icons.arrow_forward_ios_rounded, size: 16),
                    onTap: () {
                      Navigator.pop(ctx);
                      _openExamHub(initialTab: 0);
                    },
                  ),
                  ListTile(
                    leading: const Icon(Icons.auto_graph_rounded, color: Color(0xFF059669)),
                    title: Text(AppLanguage.t('Study Progress', 'পড়াশোনার অগ্রগতি'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(AppLanguage.t('Subject-wise chapter completion tracker', 'বিষয়ভিত্তিক অধ্যায় ও পড়া সম্পন্ন ট্র্যাকার')),
                    trailing: const Icon(Icons.arrow_forward_ios_rounded, size: 16),
                    onTap: () {
                      Navigator.pop(ctx);
                      _openStudyProgress();
                    },
                  ),
                  ListTile(
                    leading: const Icon(Icons.people_alt_rounded, color: Color(0xFF2563EB)),
                    title: Text(AppLanguage.t('Teacher Info & Class Discussion', 'শিক্ষক পরিচিতি ও ক্লাস আলোচনা'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(AppLanguage.t('Subject teachers directory & class forum', 'বিষয়ভিত্তিক শিক্ষক তথ্য ও ক্লাস ফোরাম')),
                    trailing: const Icon(Icons.arrow_forward_ios_rounded, size: 16),
                    onTap: () {
                      Navigator.pop(ctx);
                      _openTeacherInfo();
                    },
                  ),
                  ListTile(
                    leading: const Icon(Icons.download_for_offline_rounded, color: Color(0xFF7C3AED)),
                    title: Text(AppLanguage.t('Download Center', 'ডাউনলোড সেন্টার'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(AppLanguage.t('Books, notes, PDFs & study materials', 'বই, নোট, PDF ও পড়ার উপকরণ')),
                    trailing: const Icon(Icons.arrow_forward_ios_rounded, size: 16),
                    onTap: () {
                      Navigator.pop(ctx);
                      _openDownloadCenter();
                    },
                  ),
                  ListTile(
                    leading: const Icon(Icons.sync_rounded, color: Color(0xFF0F766E)),
                    title: Text(AppLanguage.t('Sync Status & Offline Data', 'সিঙ্ক স্ট্যাটাস ও অফলাইন ডাটা'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(AppLanguage.t('Sent items & pending sync queue', 'পাঠানো তথ্য ও অপেক্ষমান কাজের তালিকা')),
                    trailing: const Icon(Icons.arrow_forward_ios_rounded, size: 16),
                    onTap: () {
                      Navigator.pop(ctx);
                      _openSyncStatus();
                    },
                  ),
                  const Divider(),
                  ListTile(
                    leading: const Icon(Icons.support_agent_rounded, color: Color(0xFFE11D48)),
                    title: Text(
                      AppLanguage.t('Complaint & Support Box', 'অভিযোগ ও সাপোর্ট বক্স'),
                      style: const TextStyle(fontWeight: FontWeight.bold, color: Color(0xFFE11D48)),
                    ),
                    subtitle: const Text('01405242920 • skbayzid02@gmail.com'),
                    trailing: const Icon(Icons.arrow_forward_ios_rounded, size: 16, color: Color(0xFFE11D48)),
                    onTap: () {
                      Navigator.pop(ctx);
                      Navigator.push(
                        context,
                        MaterialPageRoute(builder: (_) => const StudentComplaintScreen()),
                      );
                    },
                  ),
                  const Divider(),
                  ListTile(
                    leading: const Icon(Icons.settings_outlined, color: Color(0xFF4F46E5)),
                    title: Text(AppStrings.tr('settings'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text(AppLanguage.t('Language (English / বাংলা) & App Settings', 'ভাষা (English / বাংলা) ও অ্যাপ সেটিংস')),
                    trailing: const Icon(Icons.arrow_forward_ios_rounded, size: 16),
                    onTap: () {
                      Navigator.pop(ctx);
                      _openSettings();
                    },
                  ),
                  const Divider(),
                  ListTile(
                    leading: const Icon(Icons.family_restroom, color: Color(0xFF10B981)),
                    title: Text(AppStrings.tr('guardian_view'), style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: const Text('Md. Rafiqul Islam Chowdhury (4 Children)'),
                    onTap: () {
                      Navigator.pop(ctx);
                      Navigator.pushReplacement(
                        context,
                        MaterialPageRoute(builder: (_) => const GuardianHomeScreen()),
                      );
                    },
                  ),
                  const Divider(),
                  ListTile(
                    leading: const Icon(Icons.language, color: Color(0xFF6366F1)),
                    title: Text(AppStrings.tr('language')),
                    subtitle: Text(AppLanguage.isEnglish ? 'English (International)' : 'বাংলা (Bengali)'),
                    trailing: Switch(
                      value: AppLanguage.isBangla,
                      onChanged: (val) {
                        AppLanguage.changeLanguage(val ? 'bn' : 'en');
                        setState(() {});
                        Navigator.pop(ctx);
                      },
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }

  Widget _buildBottomNav() {
    return Container(
      decoration: BoxDecoration(
        color: Colors.white,
        border: Border(top: BorderSide(color: Colors.grey.shade200)),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(0.04),
            blurRadius: 10,
            offset: const Offset(0, -4),
          ),
        ],
      ),
      child: BottomNavigationBar(
        currentIndex: _currentIndex,
        onTap: (index) => setState(() => _currentIndex = index),
        type: BottomNavigationBarType.fixed,
        backgroundColor: Colors.white,
        selectedItemColor: const Color(0xFF5B4DF6),
        unselectedItemColor: const Color(0xFF94A3B8),
        selectedFontSize: 12,
        unselectedFontSize: 12,
        elevation: 0,
        items: [
          BottomNavigationBarItem(
            icon: const Icon(Icons.home_filled),
            label: AppStrings.tr('home_tab'),
          ),
          BottomNavigationBarItem(
            icon: const Icon(Icons.auto_stories_rounded),
            label: AppStrings.tr('study_tab'),
          ),
          BottomNavigationBarItem(
            icon: const Icon(Icons.how_to_reg_rounded),
            label: AppStrings.tr('attendance_tab'),
          ),
          BottomNavigationBarItem(
            icon: const Icon(Icons.assessment_outlined),
            label: AppStrings.tr('results_tab'),
          ),
          BottomNavigationBarItem(
            icon: const Icon(Icons.person_outline_rounded),
            label: AppStrings.tr('profile_tab'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: AppLanguage.current,
      builder: (context, lang, _) {
        return Scaffold(
          backgroundColor: const Color(0xFFF8FAFC),
          body: _isLoading
              ? const Center(child: CircularProgressIndicator())
              : SafeArea(
                  child: Column(
                    children: [
                      StudentOfflineSyncBanner(onTapDetails: _openSyncStatus),
                      Expanded(
                        child: IndexedStack(
                          index: _currentIndex,
                          children: [
                            StudentHomeTab(
                              profile: _profile,
                              isClass1: _isClass1,
                              textbooks: _textbooks,
                              homeworks: _homeworks,
                              messages: _messages,
                              todayAttendanceStatus: _todayAttendanceStatus,
                              todayAttendanceRemarks: _todayAttendanceRemarks,
                              attendancePercentage: _attendancePercentage,
                              onRefresh: _loadData,
                              onOpenDrawer: _openDrawerMenu,
                              onOpenMessages: _openNotificationAndChat,
                              onOpenSettings: _openSettings,
                              onOpenQrCode: _openQrCodeScreen,
                              onOpenClassNotice: _openClassNotice,
                              onOpenFeesLedger: _openFeesLedger,
                              onOpenExamCountdown: () => _openExamHub(initialTab: 0),
                              onOpenExamPrep: () => _openExamHub(initialTab: 1),
                              onOpenStudyProgress: _openStudyProgress,
                              onOpenTeacherInfo: _openTeacherInfo,
                              onOpenClassDiscussion: _openClassDiscussion,
                              onOpenDownloadCenter: _openDownloadCenter,
                              onOpenSyncStatus: _openSyncStatus,
                              onOpenGuardianNotifications: _openGuardianNotifications,
                              onHomeworkTap: _openHomeworkSubmissionModal,
                              onNavigateToTab: (idx) => setState(() => _currentIndex = idx),
                            ),
                            StudentStudyTab(
                              profile: _profile,
                              studySubjects: _studySubjects,
                              homeworks: _homeworks,
                              classReports: _classReports,
                              practicals: _practicals,
                              routines: _routines,
                              examSchedules: _examSchedules,
                              textbooks: _textbooks,
                            ),
                            StudentAttendanceTab(
                              studentId: _profile?.id ?? widget.studentId,
                              studentName: _profile?.name ?? 'Tanvir Ahmed',
                            ),
                            StudentResultsTab(
                              profile: _profile,
                              studentId: _profile?.id ?? widget.studentId,
                              overallPercentage: _overallPercentage,
                              examTerms: _examTerms,
                              examSchedules: _examSchedules,
                            ),
                            StudentProfileTab(
                              profile: _profile,
                              profileHub: _profileHub,
                              studentId: _profile?.id ?? widget.studentId,
                              isClass1: _isClass1,
                              notices: _notices,
                              messages: _messages,
                              dueFeesAmount: _dueFeesAmount,
                              recentFees: _profileRecentFees,
                              onFeePaid: (due, history) {
                                setState(() {
                                  _dueFeesAmount = due;
                                  _profileRecentFees.insert(0, history);
                                });
                              },
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
          bottomNavigationBar: _buildBottomNav(),
        );
      },
    );
  }
}
