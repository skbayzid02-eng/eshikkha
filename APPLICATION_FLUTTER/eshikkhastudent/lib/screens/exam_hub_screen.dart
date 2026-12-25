import 'dart:async';

import 'package:flutter/material.dart';

import '../localization/app_localizations.dart';
import '../models/student_hub_models.dart';
import '../models/student_model.dart';
import '../services/api_service.dart';
import '../widgets/offline_sync_banner.dart';
import '../widgets/qr_code_widget.dart';

class ExamHubScreen extends StatefulWidget {
  final int studentId;
  final String className;
  final List<ExamScheduleItem> examSchedules;
  final int initialTab; // 0 = Exam Countdown, 1 = Exam Preparation

  const ExamHubScreen({
    super.key,
    required this.studentId,
    required this.className,
    required this.examSchedules,
    this.initialTab = 0,
  });

  @override
  State<ExamHubScreen> createState() => _ExamHubScreenState();
}

class _ExamHubScreenState extends State<ExamHubScreen> with SingleTickerProviderStateMixin {
  late final TabController _tabController;
  late List<ExamPrepTopic> _prepTopics;
  String _selectedSubject = 'সব';
  Timer? _tickTimer;
  DateTime _now = DateTime.now();

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 3, vsync: this, initialIndex: widget.initialTab.clamp(0, 2));
    _prepTopics = ApiService.getExamPrepTopics(studentId: widget.studentId);
    _tickTimer = Timer.periodic(const Duration(seconds: 30), (_) {
      if (mounted) {
        setState(() => _now = DateTime.now());
      }
    });
  }

  @override
  void dispose() {
    _tickTimer?.cancel();
    _tabController.dispose();
    super.dispose();
  }

  List<_ResolvedExamEntry> _buildUpcomingExams() {
    final baseNow = _now;
    final entries = <_ResolvedExamEntry>[];

    for (final ex in widget.examSchedules) {
      final parsed = _parseFlexibleDate(ex.examDate);
      if (parsed != null && parsed.isAfter(baseNow.subtract(const Duration(days: 1)))) {
        entries.add(_ResolvedExamEntry(
          subject: ex.subject,
          date: parsed,
          timeRange: '${ex.startTime} - ${ex.endTime}',
          room: ex.room,
          marks: ex.marks,
        ));
      }
    }

    entries.sort((a, b) => a.date.compareTo(b.date));
    return entries;
  }

  DateTime? _parseFlexibleDate(String raw) {
    final trimmed = raw.trim();
    if (trimmed.isEmpty) return null;
    final iso = DateTime.tryParse(trimmed);
    if (iso != null) return iso;
    final slash = trimmed.split('/');
    if (slash.length == 3) {
      final d = int.tryParse(slash[0]);
      final m = int.tryParse(slash[1]);
      final y = int.tryParse(slash[2]);
      if (d != null && m != null && y != null) {
        return DateTime(y, m, d, 10, 0);
      }
    }
    return null;
  }

  void _cycleTopicStatus(ExamPrepTopic topic) {
    setState(() {
      if (topic.status == 'pending') {
        topic.status = 'revising';
      } else if (topic.status == 'revising') {
        topic.status = 'completed';
      } else {
        topic.status = 'pending';
      }
    });
    ApiService.saveExamPrepTopics(widget.studentId, _prepTopics, changedTopic: topic);
  }

  void _addCustomPrepTopic() {
    final subjectCtrl = TextEditingController(text: _selectedSubject == 'সব' ? 'উচ্চতর গণিত' : _selectedSubject);
    final chapterCtrl = TextEditingController();
    final detailsCtrl = TextEditingController();

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
        ),
        padding: EdgeInsets.fromLTRB(20, 16, 20, MediaQuery.of(ctx).viewInsets.bottom + 24),
        child: SafeArea(
          top: false,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text(
                'নতুন প্রস্তুতি টপিক যোগ করুন',
                style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: subjectCtrl,
                decoration: InputDecoration(
                  labelText: 'বিষয়ের নাম',
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                ),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: chapterCtrl,
                decoration: InputDecoration(
                  labelText: 'অধ্যায় / টপিক',
                  hintText: 'যেমন: অধ্যায় ৫ — বিন্যাস ও সমাবেশ',
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                ),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: detailsCtrl,
                maxLines: 2,
                decoration: InputDecoration(
                  labelText: 'সিলেবাসের বিবরণ',
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                ),
              ),
              const SizedBox(height: 14),
              ElevatedButton(
                onPressed: () {
                  if (chapterCtrl.text.trim().isEmpty) return;
                  final newTopic = ExamPrepTopic(
                    id: 'prep_${DateTime.now().millisecondsSinceEpoch}',
                    subject: subjectCtrl.text.trim().isEmpty ? 'সাধারণ' : subjectCtrl.text.trim(),
                    chapter: chapterCtrl.text.trim(),
                    syllabusDetails: detailsCtrl.text.trim().isEmpty
                        ? 'গুরুত্বপূর্ণ প্রশ্ন ও সৃজনশীল অনুশীলন'
                        : detailsCtrl.text.trim(),
                    priority: 'high',
                    status: 'pending',
                  );
                  setState(() => _prepTopics.insert(0, newTopic));
                  ApiService.saveExamPrepTopics(widget.studentId, _prepTopics, changedTopic: newTopic);
                  Navigator.pop(ctx);
                },
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFF4F46E5),
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                ),
                child: const Text('তালিকায় সংরক্ষণ করুন', style: TextStyle(fontWeight: FontWeight.bold)),
              ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final upcoming = _buildUpcomingExams();
    final _ResolvedExamEntry? nextExam = upcoming.isNotEmpty ? upcoming.first : null;
    final diff = nextExam != null ? nextExam.date.difference(_now) : Duration.zero;
    final daysLeft = diff.inDays < 0 ? 0 : diff.inDays;
    final hoursLeft = diff.inHours < 0 ? 0 : diff.inHours % 24;
    final minsLeft = diff.inMinutes < 0 ? 0 : diff.inMinutes % 60;

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(AppLanguage.t('Exams & Preparation', 'পরীক্ষা ও প্রস্তুতি'), style: const TextStyle(fontWeight: FontWeight.bold)),
        bottom: TabBar(
          controller: _tabController,
          labelColor: const Color(0xFF4F46E5),
          unselectedLabelColor: const Color(0xFF64748B),
          indicatorColor: const Color(0xFF4F46E5),
          tabs: [
            Tab(icon: const Icon(Icons.timer_outlined, size: 18), text: AppLanguage.t('Exam Countdown', 'পরীক্ষার কাউন্টডাউন')),
            Tab(icon: const Icon(Icons.checklist_rtl_rounded, size: 18), text: AppLanguage.t('Exam Preparation', 'পরীক্ষার প্রস্তুতি')),
            Tab(icon: const Icon(Icons.badge_outlined, size: 18), text: AppLanguage.t('Admit Card', 'প্রবেশপত্র')),
          ],
        ),
      ),
      body: Column(
        children: [
          const StudentOfflineSyncBanner(),
          Expanded(
            child: TabBarView(
              controller: _tabController,
              children: [
                _buildCountdownTab(upcoming, nextExam, daysLeft, hoursLeft, minsLeft),
                _buildPreparationTab(),
                _buildAdmitCardTab(upcoming),
              ],
            ),
          ),
        ],
      ),
      floatingActionButton: AnimatedBuilder(
        animation: _tabController,
        builder: (context, _) {
          if (_tabController.index != 1) return const SizedBox.shrink();
          return FloatingActionButton.extended(
            onPressed: _addCustomPrepTopic,
            backgroundColor: const Color(0xFF4F46E5),
            foregroundColor: Colors.white,
            icon: const Icon(Icons.add_rounded),
            label: Text(AppLanguage.t('Add Topic', 'টপিক যোগ করুন')),
          );
        },
      ),
    );
  }

  Widget _buildCountdownTab(
    List<_ResolvedExamEntry> upcoming,
    _ResolvedExamEntry? nextExam,
    int daysLeft,
    int hoursLeft,
    int minsLeft,
  ) {
    if (nextExam == null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.event_busy_rounded, size: 52, color: Color(0xFF94A3B8)),
              const SizedBox(height: 12),
              Text(
                AppLanguage.t('No Upcoming Exam Schedule', 'আসন্ন পরীক্ষার কোনো সময়সূচি পাওয়া যায়নি'),
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF1E293B)),
              ),
              const SizedBox(height: 6),
              Text(
                AppLanguage.t(
                  'Your institution has not published any upcoming exam routine yet.',
                  'আপনার প্রতিষ্ঠান এখনো কোনো আসন্ন পরীক্ষার রুটিন প্রকাশ করেনি।',
                ),
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 13, color: Color(0xFF64748B)),
              ),
            ],
          ),
        ),
      );
    }

    final completedCount = _prepTopics.where((t) => t.status == 'completed').length;
    final readinessPct = _prepTopics.isEmpty ? 0 : ((completedCount / _prepTopics.length) * 100).round();

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        // Hero Countdown Card
        Container(
          padding: const EdgeInsets.all(20),
          decoration: BoxDecoration(
            gradient: const LinearGradient(
              colors: [Color(0xFF312E81), Color(0xFF4F46E5)],
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
            ),
            borderRadius: BorderRadius.circular(24),
            boxShadow: [
              BoxShadow(
                color: const Color(0xFF4F46E5).withValues(alpha: 0.28),
                blurRadius: 16,
                offset: const Offset(0, 8),
              ),
            ],
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                    decoration: BoxDecoration(
                      color: Colors.white.withValues(alpha: 0.16),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: const Text(
                      'আসন্ন পরীক্ষা • অর্ধ-বার্ষিক ২০২৬',
                      style: TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.bold),
                    ),
                  ),
                  const Spacer(),
                  const Icon(Icons.hourglass_bottom_rounded, color: Color(0xFFFDE68A)),
                ],
              ),
              const SizedBox(height: 14),
              Text(
                nextExam.subject,
                style: const TextStyle(color: Colors.white, fontSize: 19, fontWeight: FontWeight.bold),
              ),
              const SizedBox(height: 4),
              Text(
                '${_formatBanglaDate(nextExam.date)} • ${nextExam.timeRange} • ${nextExam.room}',
                style: const TextStyle(color: Color(0xFFC7D2FE), fontSize: 12),
              ),
              const SizedBox(height: 18),
              Row(
                children: [
                  _buildCountdownBox('$daysLeft', AppLanguage.t('Days Left', 'দিন বাকি')),
                  const SizedBox(width: 10),
                  _buildCountdownBox('$hoursLeft', AppLanguage.t('Hours', 'ঘণ্টা')),
                  const SizedBox(width: 10),
                  _buildCountdownBox('$minsLeft', AppLanguage.t('Minutes', 'মিনিট')),
                ],
              ),
              const SizedBox(height: 16),
              Row(
                children: [
                  Expanded(
                    child: Text(
                      AppLanguage.t(
                        'Your readiness: $readinessPct% ($completedCount/${_prepTopics.length} topics)',
                        'আপনার প্রস্তুতি সম্পন্ন: $readinessPct% ($completedCount/${_prepTopics.length} টপিক)',
                      ),
                      style: const TextStyle(color: Color(0xFFE0E7FF), fontSize: 12, fontWeight: FontWeight.w600),
                    ),
                  ),
                  TextButton(
                    onPressed: () => _tabController.animateTo(1),
                    style: TextButton.styleFrom(
                      backgroundColor: Colors.white,
                      foregroundColor: const Color(0xFF4F46E5),
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    child: Text(AppLanguage.t('View Prep', 'প্রস্তুতি দেখুন'), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                  ),
                ],
              ),
            ],
          ),
        ),
        const SizedBox(height: 20),
        Text(
          AppLanguage.t('All Upcoming Exams & Days Left', 'সকল আসন্ন পরীক্ষার সময়সূচি ও বাকি দিন'),
          style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
        ),
        const SizedBox(height: 12),
        ...upcoming.map((item) {
          final dLeft = item.date.difference(_now).inDays;
          final urgent = dLeft <= 7;
          return Container(
            margin: const EdgeInsets.only(bottom: 10),
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Row(
              children: [
                Container(
                  width: 56,
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  decoration: BoxDecoration(
                    color: urgent ? const Color(0xFFFEE2E2) : const Color(0xFFEEF2FF),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Column(
                    children: [
                      Text(
                        '${dLeft < 0 ? 0 : dLeft}',
                        style: TextStyle(
                          fontSize: 18,
                          fontWeight: FontWeight.w800,
                          color: urgent ? const Color(0xFFDC2626) : const Color(0xFF4F46E5),
                        ),
                      ),
                      Text(
                        'দিন',
                        style: TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: urgent ? const Color(0xFFDC2626) : const Color(0xFF4F46E5),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        item.subject,
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: Color(0xFF0F172A)),
                      ),
                      const SizedBox(height: 3),
                      Text(
                        '${_formatBanglaDate(item.date)} • ${item.timeRange}',
                        style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                      ),
                      Text(
                        '${item.room} • পূর্ণমান: ${item.marks}',
                        style: TextStyle(fontSize: 11, color: Colors.grey.shade500),
                      ),
                    ],
                  ),
                ),
                IconButton(
                  tooltip: 'সিলেবাস ও প্রস্তুতি',
                  icon: const Icon(Icons.checklist_rounded, color: Color(0xFF4F46E5)),
                  onPressed: () => _tabController.animateTo(1),
                ),
              ],
            ),
          );
        }),
      ],
    );
  }

  Widget _buildCountdownBox(String value, String label) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 12),
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.14),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: Colors.white.withValues(alpha: 0.2)),
        ),
        child: Column(
          children: [
            Text(
              value,
              style: const TextStyle(color: Colors.white, fontSize: 24, fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 2),
            Text(
              label,
              style: const TextStyle(color: Color(0xFFE0E7FF), fontSize: 11, fontWeight: FontWeight.w600),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildPreparationTab() {
    final subjects = ['সব', ..._prepTopics.map((e) => e.subject).toSet()];
    final filtered = _selectedSubject == 'সব'
        ? _prepTopics
        : _prepTopics.where((e) => e.subject == _selectedSubject).toList();

    final completed = _prepTopics.where((e) => e.status == 'completed').length;
    final revising = _prepTopics.where((e) => e.status == 'revising').length;
    final pending = _prepTopics.where((e) => e.status == 'pending').length;
    final pct = _prepTopics.isEmpty ? 0.0 : completed / _prepTopics.length;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 90),
      children: [
        // Readiness summary card
        Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(18),
            border: Border.all(color: const Color(0xFFE2E8F0)),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    AppLanguage.t('Exam Syllabus & Prep Progress', 'পরীক্ষার সিলেবাস ও প্রস্তুতি অগ্রগতি'),
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Color(0xFF0F172A)),
                  ),
                  Text(
                    '${(pct * 100).round()}%',
                    style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 18, color: Color(0xFF059669)),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              ClipRRect(
                borderRadius: BorderRadius.circular(8),
                child: LinearProgressIndicator(
                  value: pct,
                  minHeight: 8,
                  backgroundColor: const Color(0xFFF1F5F9),
                  valueColor: const AlwaysStoppedAnimation<Color>(Color(0xFF10B981)),
                ),
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  _buildMiniStat(AppLanguage.t('Ready', 'প্রস্তুত'), '$completed', const Color(0xFF059669), const Color(0xFFECFDF5)),
                  const SizedBox(width: 8),
                  _buildMiniStat(AppLanguage.t('Revising', 'রিভিশন'), '$revising', const Color(0xFFD97706), const Color(0xFFFEF3C7)),
                  const SizedBox(width: 8),
                  _buildMiniStat(AppLanguage.t('Pending', 'বাকি আছে'), '$pending', const Color(0xFFDC2626), const Color(0xFFFEE2E2)),
                ],
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: subjects.map((sub) {
              final selected = _selectedSubject == sub;
              return Padding(
                padding: const EdgeInsets.only(right: 8),
                child: ChoiceChip(
                  label: Text(
                    sub,
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                      color: selected ? Colors.white : const Color(0xFF475569),
                    ),
                  ),
                  selected: selected,
                  selectedColor: const Color(0xFF4F46E5),
                  backgroundColor: Colors.white,
                  onSelected: (_) => setState(() => _selectedSubject = sub),
                ),
              );
            }).toList(),
          ),
        ),
        const SizedBox(height: 12),
        Text(
          'টপিকে ট্যাপ করে অবস্থা পরিবর্তন করুন (বাকি → রিভিশন → প্রস্তুত)',
          style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
        ),
        const SizedBox(height: 10),
        ...filtered.map((topic) {
          final isDone = topic.status == 'completed';
          final isRev = topic.status == 'revising';
          final badgeColor = isDone
              ? const Color(0xFF059669)
              : (isRev ? const Color(0xFFD97706) : const Color(0xFFDC2626));
          final badgeBg = isDone
              ? const Color(0xFFECFDF5)
              : (isRev ? const Color(0xFFFEF3C7) : const Color(0xFFFEE2E2));
          final badgeText = isDone ? 'প্রস্তুত' : (isRev ? 'রিভিশন চলছে' : 'পড়া বাকি');

          return Container(
            margin: const EdgeInsets.only(bottom: 10),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: InkWell(
              borderRadius: BorderRadius.circular(16),
              onTap: () => _cycleTopicStatus(topic),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Icon(
                      isDone
                          ? Icons.check_circle_rounded
                          : (isRev ? Icons.autorenew_rounded : Icons.radio_button_unchecked_rounded),
                      color: badgeColor,
                      size: 24,
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Container(
                                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                decoration: BoxDecoration(
                                  color: const Color(0xFFEEF2FF),
                                  borderRadius: BorderRadius.circular(6),
                                ),
                                child: Text(
                                  topic.subject,
                                  style: const TextStyle(
                                    fontSize: 11,
                                    fontWeight: FontWeight.bold,
                                    color: Color(0xFF4F46E5),
                                  ),
                                ),
                              ),
                              const Spacer(),
                              Container(
                                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                decoration: BoxDecoration(color: badgeBg, borderRadius: BorderRadius.circular(8)),
                                child: Text(
                                  badgeText,
                                  style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: badgeColor),
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 6),
                          Text(
                            topic.chapter,
                            style: TextStyle(
                              fontWeight: FontWeight.bold,
                              fontSize: 14,
                              color: const Color(0xFF0F172A),
                              decoration: isDone ? TextDecoration.lineThrough : null,
                            ),
                          ),
                          const SizedBox(height: 3),
                          Text(
                            topic.syllabusDetails,
                            style: TextStyle(fontSize: 12, color: Colors.grey.shade600, height: 1.35),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          );
        }),
      ],
    );
  }

  Widget _buildMiniStat(String label, String value, Color fg, Color bg) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 8),
        decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(12)),
        child: Column(
          children: [
            Text(value, style: TextStyle(color: fg, fontWeight: FontWeight.w800, fontSize: 16)),
            Text(label, style: TextStyle(color: fg, fontSize: 11, fontWeight: FontWeight.w600)),
          ],
        ),
      ),
    );
  }

  Widget _buildAdmitCardTab(List<_ResolvedExamEntry> upcoming) {
    final sData = ApiService.currentStudentData ?? ApiService.registeredStudentData;
    final studentName = sData?['name']?.toString().trim() ?? '';
    final rollNumber = sData?['roll_number']?.toString().trim() ?? '';
    final admissionNo = sData?['admission_number']?.toString().trim() ?? '';
    final institutionName = (sData?['institution'] is Map
            ? sData!['institution']['name']
            : sData?['institution_name'])
        ?.toString()
        .trim() ??
        '';

    if (studentName.isEmpty || institutionName.isEmpty || admissionNo.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Container(
            padding: const EdgeInsets.all(24),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.badge_outlined, size: 52, color: Color(0xFF94A3B8)),
                const SizedBox(height: 12),
                Text(
                  AppLanguage.t('Admit Card Unavailable', 'প্রবেশপত্র পাওয়া যায়নি'),
                  textAlign: TextAlign.center,
                  style: const TextStyle(
                    fontSize: 16,
                    fontWeight: FontWeight.bold,
                    color: Color(0xFF0F172A),
                  ),
                ),
                const SizedBox(height: 8),
                Text(
                  AppLanguage.t(
                    'Official student profile and institution details from the server are required to generate an Admit Card.',
                    'প্রবেশপত্র তৈরির জন্য সার্ভার থেকে শিক্ষার্থীর নাম, প্রতিষ্ঠানের নাম ও ভর্তি নম্বর পাওয়া আবশ্যক।',
                  ),
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontSize: 13, color: Color(0xFF64748B), height: 1.4),
                ),
              ],
            ),
          ),
        ),
      );
    }

    final qrPayload = 'ESHIKKHA:ADMIT:${widget.studentId}:$admissionNo';

    return SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: const Color(0xFFBFDBFE), width: 1.5),
              boxShadow: [
                BoxShadow(
                  color: const Color(0xFF1E3A8A).withValues(alpha: 0.08),
                  blurRadius: 16,
                  offset: const Offset(0, 6),
                ),
              ],
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // Official Header
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    gradient: const LinearGradient(
                      colors: [Color(0xFF1E3A8A), Color(0xFF3B82F6)],
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                    ),
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Column(
                    children: [
                      Text(
                        institutionName,
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                          color: Colors.white,
                          fontWeight: FontWeight.w800,
                          fontSize: 15,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 3),
                        decoration: BoxDecoration(
                          color: Colors.white.withValues(alpha: 0.2),
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: Text(
                          AppLanguage.t('EXAMINATION ADMIT CARD', 'পরীক্ষার প্রবেশপত্র (ADMIT CARD)'),
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 11,
                            fontWeight: FontWeight.bold,
                            letterSpacing: 0.5,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),

                // Student Details + Scannable QR Code
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            studentName,
                            style: const TextStyle(
                              fontSize: 16,
                              fontWeight: FontWeight.w800,
                              color: Color(0xFF0F172A),
                            ),
                          ),
                          const SizedBox(height: 6),
                          Text(
                            '${AppLanguage.t('Class', 'শ্রেণি')}: ${widget.className}',
                            style: const TextStyle(fontSize: 12.5, color: Color(0xFF334155)),
                          ),
                          const SizedBox(height: 3),
                          Text(
                            '${AppLanguage.t('Roll No', 'রোল নম্বর')}: $rollNumber',
                            style: const TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.bold,
                              color: Color(0xFF1E40AF),
                            ),
                          ),
                          const SizedBox(height: 3),
                          Text(
                            '${AppLanguage.t('Student ID', 'শিক্ষার্থী আইডি')}: $admissionNo',
                            style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 10),
                    Column(
                      children: [
                        QrCodeWidget(data: qrPayload, size: 112),
                        const SizedBox(height: 4),
                        Text(
                          AppLanguage.t('Scan to Verify', 'যাচাই করতে স্ক্যান করুন'),
                          style: const TextStyle(
                            fontSize: 9.5,
                            fontWeight: FontWeight.w600,
                            color: Color(0xFF4F46E5),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
                const Divider(height: 24, color: Color(0xFFE2E8F0)),

                // Exam Schedule Table
                Text(
                  AppLanguage.t('Examination Schedule', 'পরীক্ষার সময়সূচি'),
                  style: const TextStyle(
                    fontWeight: FontWeight.bold,
                    fontSize: 13.5,
                    color: Color(0xFF0F172A),
                  ),
                ),
                const SizedBox(height: 8),
                ...upcoming.take(5).map(
                  (ex) => Padding(
                    padding: const EdgeInsets.only(bottom: 6),
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                      decoration: BoxDecoration(
                        color: const Color(0xFFF8FAFC),
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: const Color(0xFFE2E8F0)),
                      ),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  ex.subject,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w700,
                                    fontSize: 12.5,
                                    color: Color(0xFF1E293B),
                                  ),
                                ),
                                Text(
                                  '${ex.timeRange} • ${ex.room}',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(width: 8),
                          Text(
                            _formatBanglaDate(ex.date),
                            style: const TextStyle(
                              fontWeight: FontWeight.bold,
                              fontSize: 11.5,
                              color: Color(0xFF4F46E5),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  String _formatBanglaDate(DateTime d) {
    return '${d.day.toString().padLeft(2, '0')}/${d.month.toString().padLeft(2, '0')}/${d.year}';
  }
}

class _ResolvedExamEntry {
  final String subject;
  final DateTime date;
  final String timeRange;
  final String room;
  final int marks;

  _ResolvedExamEntry({
    required this.subject,
    required this.date,
    required this.timeRange,
    required this.room,
    required this.marks,
  });
}
