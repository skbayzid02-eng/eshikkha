import 'package:flutter/material.dart';

import '../localization/app_localizations.dart';
import '../models/student_model.dart';
import '../services/api_service.dart';
import '../widgets/offline_sync_banner.dart';

class StudyProgressScreen extends StatefulWidget {
  final int studentId;
  final String className;
  final List<StudySubjectItem> subjects;

  const StudyProgressScreen({
    super.key,
    required this.studentId,
    required this.className,
    required this.subjects,
  });

  @override
  State<StudyProgressScreen> createState() => _StudyProgressScreenState();
}

class _StudyProgressScreenState extends State<StudyProgressScreen> {
  late Map<String, List<int>> _completedBySubject;

  @override
  void initState() {
    super.initState();
    _completedBySubject = ApiService.getStudyProgressCompletedChapters(studentId: widget.studentId);
    for (final s in widget.subjects) {
      final key = s.code.isNotEmpty ? s.code : s.name;
      if (!_completedBySubject.containsKey(key)) {
        final total = _totalChapters(s);
        final initialDone = s.completedChapters.clamp(0, total);
        _completedBySubject[key] = List.generate(initialDone, (i) => i);
      }
    }
  }

  int _totalChapters(StudySubjectItem s) {
    if (s.topics.isNotEmpty) return s.topics.length;
    return s.chaptersCount > 0 ? s.chaptersCount : 0;
  }

  String _subjectKey(StudySubjectItem s) => s.code.isNotEmpty ? s.code : s.name;

  int _completedCount(StudySubjectItem s) {
    return _completedBySubject[_subjectKey(s)]?.length ?? 0;
  }

  int _subjectPercent(StudySubjectItem s) {
    final total = _totalChapters(s);
    if (total == 0) return 0;
    return ((_completedCount(s) / total) * 100).round().clamp(0, 100);
  }

  Color _accentColor(String theme) {
    switch (theme) {
      case 'orange':
        return const Color(0xFFF97316);
      case 'emerald':
      case 'teal':
        return const Color(0xFF10B981);
      case 'purple':
        return const Color(0xFF7C3AED);
      default:
        return const Color(0xFF2563EB);
    }
  }

  void _toggleChapter(StudySubjectItem subject, int chapterIndex) {
    final key = _subjectKey(subject);
    final list = List<int>.from(_completedBySubject[key] ?? const []);
    if (list.contains(chapterIndex)) {
      list.remove(chapterIndex);
    } else {
      list.add(chapterIndex);
    }
    list.sort();
    setState(() {
      _completedBySubject[key] = list;
    });
    ApiService.saveStudyProgressCompletedChapters(
      widget.studentId,
      _completedBySubject,
      subjectName: subject.banglaName.isNotEmpty ? subject.banglaName : subject.name,
      progressPercent: _subjectPercent(subject),
    );
  }

  void _openSubjectChaptersSheet(StudySubjectItem subject) {
    final total = _totalChapters(subject);
    final key = _subjectKey(subject);
    final title = subject.banglaName.isNotEmpty ? subject.banglaName : subject.name;

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) {
          final doneSet = (_completedBySubject[key] ?? const []).toSet();
          final pct = total == 0 ? 0 : ((doneSet.length / total) * 100).round();

          return Container(
            height: MediaQuery.of(ctx).size.height * 0.72,
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
            ),
            padding: const EdgeInsets.fromLTRB(20, 14, 20, 20),
            child: Column(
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
                const SizedBox(height: 14),
                Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            title,
                            style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
                          ),
                          Text(
                            'শিক্ষক: ${subject.teacherName} • সম্পন্ন ${doneSet.length}/$total অধ্যায়',
                            style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                          ),
                        ],
                      ),
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                      decoration: BoxDecoration(
                        color: const Color(0xFFECFDF5),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Text(
                        '$pct%',
                        style: const TextStyle(fontWeight: FontWeight.w800, color: Color(0xFF059669)),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                const Divider(),
                Expanded(
                  child: ListView.builder(
                    itemCount: total,
                    itemBuilder: (_, idx) {
                      final chapterTitle = idx < subject.topics.length
                          ? 'অধ্যায় ${idx + 1}: ${subject.topics[idx]}'
                          : 'অধ্যায় ${idx + 1}: পাঠ্যসূচি অংশ ${idx + 1}';
                      final isDone = doneSet.contains(idx);
                      return CheckboxListTile(
                        value: isDone,
                        activeColor: const Color(0xFF10B981),
                        contentPadding: EdgeInsets.zero,
                        title: Text(
                          chapterTitle,
                          style: TextStyle(
                            fontSize: 14,
                            fontWeight: isDone ? FontWeight.w600 : FontWeight.normal,
                            decoration: isDone ? TextDecoration.lineThrough : null,
                          ),
                        ),
                        subtitle: Text(
                          isDone ? 'পড়া সম্পন্ন' : 'পড়া বাকি আছে',
                          style: TextStyle(
                            fontSize: 11,
                            color: isDone ? const Color(0xFF059669) : Colors.grey.shade500,
                          ),
                        ),
                        onChanged: (_) {
                          _toggleChapter(subject, idx);
                          setModalState(() {});
                        },
                      );
                    },
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final totalChaptersAll = widget.subjects.fold<int>(0, (sum, s) => sum + _totalChapters(s));
    final completedChaptersAll = widget.subjects.fold<int>(0, (sum, s) => sum + _completedCount(s));
    final overallPct = totalChaptersAll == 0 ? 0 : ((completedChaptersAll / totalChaptersAll) * 100).round();

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(AppLanguage.t('Study Progress', 'পড়াশোনার অগ্রগতি'), style: const TextStyle(fontWeight: FontWeight.bold)),
      ),
      body: Column(
        children: [
          const StudentOfflineSyncBanner(),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                // Overall Progress Hero Card
                Container(
                  padding: const EdgeInsets.all(20),
                  decoration: BoxDecoration(
                    gradient: const LinearGradient(
                      colors: [Color(0xFF0F766E), Color(0xFF10B981)],
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                    ),
                    borderRadius: BorderRadius.circular(22),
                  ),
                  child: Row(
                    children: [
                      SizedBox(
                        width: 74,
                        height: 74,
                        child: Stack(
                          fit: StackFit.expand,
                          children: [
                            CircularProgressIndicator(
                              value: overallPct / 100,
                              strokeWidth: 7,
                              backgroundColor: Colors.white.withValues(alpha: 0.25),
                              valueColor: const AlwaysStoppedAnimation<Color>(Colors.white),
                            ),
                            Center(
                              child: Text(
                                '$overallPct%',
                                style: const TextStyle(
                                  color: Colors.white,
                                  fontWeight: FontWeight.w800,
                                  fontSize: 18,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(width: 16),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              AppLanguage.t('Overall Study Progress', 'সামগ্রিক পড়াশোনার অগ্রগতি'),
                              style: const TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.bold),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              '${widget.className} • ${widget.subjects.length} ${AppLanguage.t('Subjects', 'টি বিষয়')}',
                              style: const TextStyle(color: Color(0xFFD1FAE5), fontSize: 12),
                            ),
                            const SizedBox(height: 6),
                            Text(
                              AppLanguage.t(
                                '$completedChaptersAll of $totalChaptersAll chapters completed',
                                'মোট $totalChaptersAllটি অধ্যায়ের মধ্যে $completedChaptersAllটি পড়া সম্পন্ন',
                              ),
                              style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 20),
                Text(
                  AppLanguage.t(
                    'Subject-wise Progress (Tap to update chapters)',
                    'বিষয়ভিত্তিক অগ্রগতি (অধ্যায় আপডেট করতে ট্যাপ করুন)',
                  ),
                  style: const TextStyle(fontSize: 15, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                ),
                const SizedBox(height: 12),
                ...widget.subjects.map((subject) {
                  final total = _totalChapters(subject);
                  final done = _completedCount(subject);
                  final pct = _subjectPercent(subject);
                  final color = _accentColor(subject.colorTheme);
                  final title = AppLanguage.isBangla && subject.banglaName.isNotEmpty
                      ? subject.banglaName
                      : subject.name;

                  return Container(
                    margin: const EdgeInsets.only(bottom: 12),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(18),
                      border: Border.all(color: const Color(0xFFE2E8F0)),
                    ),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(18),
                      onTap: () => _openSubjectChaptersSheet(subject),
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Container(
                                  width: 42,
                                  height: 42,
                                  decoration: BoxDecoration(
                                    color: color.withValues(alpha: 0.12),
                                    borderRadius: BorderRadius.circular(12),
                                  ),
                                  child: Icon(Icons.auto_graph_rounded, color: color, size: 22),
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        title,
                                        style: const TextStyle(
                                          fontWeight: FontWeight.bold,
                                          fontSize: 15,
                                          color: Color(0xFF0F172A),
                                        ),
                                      ),
                                      Text(
                                        AppLanguage.t(
                                          '$done/$total chapters done • ${total - done} remaining',
                                          '$done/$total অধ্যায় সম্পন্ন • বাকি ${total - done}টি',
                                        ),
                                        style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                                      ),
                                    ],
                                  ),
                                ),
                                Text(
                                  '$pct%',
                                  style: TextStyle(
                                    fontWeight: FontWeight.w800,
                                    fontSize: 16,
                                    color: color,
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 12),
                            ClipRRect(
                              borderRadius: BorderRadius.circular(6),
                              child: LinearProgressIndicator(
                                value: pct / 100,
                                minHeight: 8,
                                backgroundColor: const Color(0xFFF1F5F9),
                                valueColor: AlwaysStoppedAnimation<Color>(color),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  );
                }),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
