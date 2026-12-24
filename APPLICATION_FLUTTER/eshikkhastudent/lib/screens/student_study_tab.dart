import 'package:flutter/material.dart';
import '../localization/app_localizations.dart';
import '../models/student_model.dart';
import '../models/textbook_model.dart';
import '../services/api_service.dart';
import 'student_textbooks_section.dart';

class StudentStudyTab extends StatefulWidget {
  final StudentProfile? profile;
  final List<StudySubjectItem> studySubjects;
  final List<HomeworkItem> homeworks;
  final List<ClassReportItem> classReports;
  final List<PracticalLabItem> practicals;
  final List<RoutineItem> routines;
  final List<ExamScheduleItem> examSchedules;
  final List<TextbookModel> textbooks;
  final void Function(HomeworkItem hw)? onHomeworkSubmit;

  const StudentStudyTab({
    super.key,
    required this.profile,
    required this.studySubjects,
    required this.homeworks,
    this.classReports = const [],
    required this.practicals,
    required this.routines,
    this.examSchedules = const [],
    this.textbooks = const [],
    this.onHomeworkSubmit,
  });

  @override
  State<StudentStudyTab> createState() => _StudentStudyTabState();
}

class _StudentStudyTabState extends State<StudentStudyTab> {
  int _studyCategoryTab = 0;
  String _homeworkTimelineFilter = 'all'; // 'all', 'today', 'upcoming', 'past'
  String? _selectedHomeworkSubject;
  String _reportTimelineFilter = 'all'; // 'all', 'today', 'upcoming', 'past'

  Color _getThemeColor(String theme) {
    switch (theme) {
      case 'orange':
        return const Color(0xFFF97316);
      case 'blue':
        return const Color(0xFF3B82F6);
      case 'amber':
        return const Color(0xFFF59E0B);
      case 'teal':
        return const Color(0xFF10B981);
      default:
        return const Color(0xFF6366F1);
    }
  }

  Widget _buildStatusPill(String status) {
    Color bg = const Color(0xFFFEF3C7);
    Color txt = const Color(0xFFB45309);
    String label = AppStrings.tr('due');

    if (status == 'overdue') {
      bg = const Color(0xFFFEE2E2);
      txt = const Color(0xFFDC2626);
      label = AppStrings.tr('overdue');
    } else if (status == 'pending_sync') {
      bg = const Color(0xFFFEF3C7);
      txt = const Color(0xFFB45309);
      label = AppLanguage.isBangla ? 'অফলাইনে সংরক্ষিত (Pending Sync)' : 'Pending Sync';
    } else if (status == 'submitted') {
      bg = const Color(0xFFECFDF5);
      txt = const Color(0xFF059669);
      label = AppStrings.tr('submitted');
    } else if (status == 'graded' || status == 'checked') {
      bg = const Color(0xFFEEF2FF);
      txt = const Color(0xFF4F46E5);
      label = 'মূল্যায়িত';
    }

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(12)),
      child: Text(
        label,
        style: TextStyle(color: txt, fontSize: 12, fontWeight: FontWeight.bold),
      ),
    );
  }

  void _showHomeworkDetail(HomeworkItem hw) {
    final answerCtrl = TextEditingController(text: hw.answerText ?? '');
    final attachmentNameCtrl = TextEditingController(text: hw.attachmentName ?? '');
    final attachmentUrlCtrl = TextEditingController(text: hw.attachmentUrl ?? '');
    String attachmentType = hw.attachmentType ?? 'text';
    bool submitting = false;

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (ctx, setModalState) {
            final isDone = hw.status == 'submitted' ||
                hw.status == 'pending_sync' ||
                hw.status == 'checked' ||
                hw.status == 'graded';
            final hasFeedback = hw.marksObtained != null ||
                (hw.teacherFeedback != null && hw.teacherFeedback!.isNotEmpty);

            return SafeArea(
              child: Container(
                decoration: const BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
                ),
                padding: EdgeInsets.only(
                  top: 24,
                  left: 24,
                  right: 24,
                  bottom: MediaQuery.of(ctx).viewInsets.bottom + 24,
                ),
                child: SingleChildScrollView(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Center(
                        child: Container(
                          width: 48,
                          height: 4,
                          decoration: BoxDecoration(
                            color: Colors.grey.shade300,
                            borderRadius: BorderRadius.circular(2),
                          ),
                        ),
                      ),
                      const SizedBox(height: 16),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                            decoration: BoxDecoration(
                              color: _getThemeColor(hw.colorTheme).withValues(alpha: 0.12),
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Text(
                              hw.subject,
                              style: TextStyle(
                                fontWeight: FontWeight.bold,
                                color: _getThemeColor(hw.colorTheme),
                              ),
                            ),
                          ),
                          _buildStatusPill(hw.status),
                        ],
                      ),
                      const SizedBox(height: 14),
                      Text(
                        hw.title,
                        style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        'শিক্ষক: ${hw.teacherName}${(hw.className ?? widget.profile?.className) != null ? ' • ${hw.className ?? widget.profile!.className}' : ''}${(hw.sectionName ?? widget.profile?.sectionName) != null ? ' (${hw.sectionName ?? widget.profile!.sectionName})' : ''}',
                        style: TextStyle(fontSize: 12, color: Colors.grey.shade600, fontWeight: FontWeight.w500),
                      ),
                      if ((hw.bookName != null && hw.bookName!.isNotEmpty) ||
                          (hw.chapterName != null && hw.chapterName!.isNotEmpty) ||
                          (hw.pageNumber != null && hw.pageNumber!.isNotEmpty)) ...[
                        const SizedBox(height: 10),
                        _buildChapterPageChips(
                          bookName: hw.bookName,
                          chapterName: hw.chapterName,
                          pageNumber: hw.pageNumber,
                        ),
                      ],
                      const SizedBox(height: 8),
                      Text(
                        hw.description,
                        style: TextStyle(fontSize: 14, color: Colors.grey.shade700, height: 1.4),
                      ),
                      const SizedBox(height: 16),
                      Row(
                        children: [
                          Icon(Icons.calendar_today_outlined, size: 16, color: Colors.grey.shade600),
                          const SizedBox(width: 6),
                          Expanded(
                            child: Text(
                              '${AppStrings.tr('submission_date')}: ${hw.dueDate}',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(color: Colors.grey.shade600, fontSize: 13),
                            ),
                          ),
                          const SizedBox(width: 8),
                          Icon(Icons.stars_rounded, size: 18, color: Colors.amber.shade700),
                          const SizedBox(width: 4),
                          Text(
                            '${hw.totalMarks} Marks',
                            style: TextStyle(fontWeight: FontWeight.bold, color: Colors.amber.shade800),
                          ),
                        ],
                      ),
                      if (hasFeedback) ...[
                        const SizedBox(height: 16),
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(14),
                          decoration: BoxDecoration(
                            color: const Color(0xFFEEF2FF),
                            borderRadius: BorderRadius.circular(14),
                            border: Border.all(color: const Color(0xFFC7D2FE)),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  const Icon(Icons.verified_rounded, color: Color(0xFF4F46E5), size: 18),
                                  const SizedBox(width: 6),
                                  const Text(
                                    'শিক্ষকের মূল্যায়ন ও মন্তব্য',
                                    style: TextStyle(
                                      fontWeight: FontWeight.bold,
                                      fontSize: 13,
                                      color: Color(0xFF3730A3),
                                    ),
                                  ),
                                  const Spacer(),
                                  if (hw.marksObtained != null)
                                    Container(
                                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                      decoration: BoxDecoration(
                                        color: const Color(0xFF4F46E5),
                                        borderRadius: BorderRadius.circular(10),
                                      ),
                                      child: Text(
                                        '${hw.marksObtained}/${hw.totalMarks}',
                                        style: const TextStyle(
                                          color: Colors.white,
                                          fontWeight: FontWeight.bold,
                                          fontSize: 12,
                                        ),
                                      ),
                                    ),
                                ],
                              ),
                              if (hw.teacherFeedback != null && hw.teacherFeedback!.isNotEmpty) ...[
                                const SizedBox(height: 6),
                                Text(
                                  hw.teacherFeedback!,
                                  style: const TextStyle(fontSize: 13, color: Color(0xFF1E1B4B)),
                                ),
                              ],
                            ],
                          ),
                        ),
                      ],
                      const SizedBox(height: 18),
                      if (!isDone) ...[
                        const Text(
                          'অ্যাসাইনমেন্ট জমা দিন (লিখিত উত্তর / ছবি / PDF)',
                          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: Color(0xFF0F172A)),
                        ),
                        const SizedBox(height: 10),
                        SegmentedButton<String>(
                          segments: const [
                            ButtonSegment(value: 'text', label: Text('লিখিত', style: TextStyle(fontSize: 12))),
                            ButtonSegment(value: 'image', label: Text('ছবি', style: TextStyle(fontSize: 12))),
                            ButtonSegment(value: 'pdf', label: Text('PDF', style: TextStyle(fontSize: 12))),
                          ],
                          selected: {attachmentType},
                          onSelectionChanged: (s) => setModalState(() => attachmentType = s.first),
                        ),
                        const SizedBox(height: 10),
                        TextField(
                          controller: answerCtrl,
                          maxLines: 3,
                          decoration: InputDecoration(
                            labelText: 'আপনার লিখিত উত্তর / নোট',
                            hintText: 'এখানে উত্তর বা কাজের বিবরণ লিখুন...',
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                          ),
                        ),
                        if (attachmentType != 'text') ...[
                          const SizedBox(height: 10),
                          TextField(
                            controller: attachmentNameCtrl,
                            decoration: InputDecoration(
                              labelText: attachmentType == 'pdf' ? 'PDF ফাইলের নাম' : 'ছবির নাম',
                              hintText: attachmentType == 'pdf' ? 'assignment_ch4.pdf' : 'homework_page1.jpg',
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                            ),
                          ),
                          const SizedBox(height: 8),
                          TextField(
                            controller: attachmentUrlCtrl,
                            decoration: InputDecoration(
                              labelText: 'ফাইল / ড্রাইভ লিংক (ঐচ্ছিক)',
                              hintText: 'https://...',
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                            ),
                          ),
                        ],
                        const SizedBox(height: 16),
                        SizedBox(
                          width: double.infinity,
                          height: 50,
                          child: ElevatedButton.icon(
                            onPressed: submitting
                                ? null
                                : () async {
                                    if (widget.onHomeworkSubmit != null) {
                                      widget.onHomeworkSubmit!(hw);
                                      return;
                                    }
                                    setModalState(() => submitting = true);
                                    final ok = await ApiService.submitHomework(
                                      hw.id,
                                      answerText: answerCtrl.text.trim(),
                                      attachmentType: attachmentType,
                                      attachmentName: attachmentNameCtrl.text.trim(),
                                      attachmentUrl: attachmentUrlCtrl.text.trim(),
                                    );
                                    if (!ctx.mounted) return;
                                    setModalState(() => submitting = false);
                                    if (ok) {
                                      final isOfflineQueued = ApiService.lastHomeworkQueuedOffline;
                                      setState(() {
                                        hw.status = isOfflineQueued ? 'pending_sync' : 'submitted';
                                        hw.answerText = answerCtrl.text.trim();
                                        hw.attachmentType = attachmentType;
                                        hw.attachmentName = attachmentNameCtrl.text.trim();
                                        hw.attachmentUrl = attachmentUrlCtrl.text.trim();
                                      });
                                      Navigator.pop(ctx);
                                      ScaffoldMessenger.of(context).showSnackBar(
                                        SnackBar(
                                          content: Text(
                                            isOfflineQueued
                                                ? (AppLanguage.isBangla
                                                    ? 'অফলাইনে সংরক্ষিত হয়েছে (Pending Sync)। ইন্টারনেট এলে স্বয়ংক্রিয়ভাবে জমা হবে।'
                                                    : 'Saved offline (Pending Sync). Will sync automatically when online.')
                                                : (AppLanguage.isBangla
                                                    ? 'অ্যাসাইনমেন্ট সফলভাবে জমা দেওয়া হয়েছে!'
                                                    : 'Homework submitted successfully!'),
                                          ),
                                          backgroundColor: isOfflineQueued
                                              ? const Color(0xFFD97706)
                                              : const Color(0xFF059669),
                                        ),
                                      );
                                    } else {
                                      ScaffoldMessenger.of(context).showSnackBar(
                                        SnackBar(
                                          content: Text(
                                            ApiService.lastHomeworkSubmitError ??
                                                (AppLanguage.isBangla
                                                    ? 'হোমওয়ার্ক জমা ব্যর্থ হয়েছে।'
                                                    : 'Homework submission failed.'),
                                          ),
                                          backgroundColor: const Color(0xFFDC2626),
                                        ),
                                      );
                                    }
                                  },
                            icon: submitting
                                ? const SizedBox(
                                    width: 18,
                                    height: 18,
                                    child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                                  )
                                : const Icon(Icons.check_circle_outline, color: Colors.white),
                            label: Text(
                              AppStrings.tr('submit_homework'),
                              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 16),
                            ),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: const Color(0xFF2563EB),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                            ),
                          ),
                        ),
                      ] else ...[
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(14),
                          decoration: BoxDecoration(
                            color: const Color(0xFFECFDF5),
                            borderRadius: BorderRadius.circular(16),
                            border: Border.all(color: const Color(0xFF10B981)),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  const Icon(Icons.check_circle, color: Color(0xFF10B981), size: 20),
                                  const SizedBox(width: 8),
                                  Text(
                                    hw.status == 'pending_sync'
                                        ? (AppLanguage.isBangla ? 'অফলাইনে সংরক্ষিত (Pending Sync)' : 'Pending Sync (Offline)')
                                        : (hw.status == 'graded' || hw.status == 'checked'
                                            ? 'জমা দেওয়া হয়েছে ও শিক্ষক যাচাই করেছেন'
                                            : AppStrings.tr('submitted')),
                                    style: const TextStyle(
                                      color: Color(0xFF065F46),
                                      fontWeight: FontWeight.bold,
                                    ),
                                  ),
                                ],
                              ),
                              if (hw.answerText != null && hw.answerText!.isNotEmpty) ...[
                                const SizedBox(height: 8),
                                Text(
                                  'আপনার উত্তর: ${hw.answerText!}',
                                  style: const TextStyle(fontSize: 12, color: Color(0xFF065F46)),
                                ),
                              ],
                              if (hw.attachmentName != null && hw.attachmentName!.isNotEmpty) ...[
                                const SizedBox(height: 4),
                                Text(
                                  'সংযুক্তি (${hw.attachmentType ?? 'file'}): ${hw.attachmentName!}',
                                  style: const TextStyle(fontSize: 12, color: Color(0xFF047857), fontWeight: FontWeight.w600),
                                ),
                              ],
                            ],
                          ),
                        ),
                      ],
                      const SizedBox(height: 8),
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

  void _showSyllabusModal(StudySubjectItem subject) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        final displayName = AppLanguage.isBangla && subject.banglaName.isNotEmpty ? subject.banglaName : subject.name;
        return Container(
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
          ),
          padding: const EdgeInsets.all(20),
          constraints: BoxConstraints(maxHeight: MediaQuery.of(context).size.height * 0.75),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(width: 40, height: 4, decoration: BoxDecoration(color: Colors.grey.shade300, borderRadius: BorderRadius.circular(2))),
              ),
              const SizedBox(height: 16),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          displayName,
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18, color: Color(0xFF0F172A)),
                        ),
                        Text(
                          '${subject.teacherName} • ${subject.room}',
                          style: TextStyle(color: Colors.grey.shade600, fontSize: 12),
                        ),
                      ],
                    ),
                  ),
                  IconButton(
                    icon: const Icon(Icons.close_rounded),
                    onPressed: () => Navigator.pop(ctx),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: const Color(0xFFF1F5F9),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceAround,
                  children: [
                    Column(
                      children: [
                        Text('${subject.completedChapters}/${subject.chaptersCount}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                        Text(AppStrings.tr('chapters'), style: TextStyle(fontSize: 11, color: Colors.grey.shade600)),
                      ],
                    ),
                    Column(
                      children: [
                        Text('${subject.progress}%', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16, color: Color(0xFF5B4DF6))),
                        const Text('Completed', style: TextStyle(fontSize: 11, color: Colors.grey)),
                      ],
                    ),
                    Column(
                      children: [
                        Text('${subject.materialsCount}', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16, color: Color(0xFF10B981))),
                        Text(AppStrings.tr('study_materials'), style: TextStyle(fontSize: 11, color: Colors.grey.shade600)),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 16),
              Text(
                AppStrings.tr('curriculum_syllabus'),
                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Color(0xFF0F172A)),
              ),
              const SizedBox(height: 10),
              Expanded(
                child: ListView.builder(
                  itemCount: subject.topics.length,
                  itemBuilder: (c, idx) {
                    final isDone = idx < subject.completedChapters;
                    return ListTile(
                      dense: true,
                      contentPadding: EdgeInsets.zero,
                      leading: Icon(
                        isDone ? Icons.check_circle_rounded : Icons.radio_button_unchecked_rounded,
                        color: isDone ? const Color(0xFF10B981) : Colors.grey.shade400,
                        size: 20,
                      ),
                      title: Text(
                        'Chapter ${idx + 1}: ${subject.topics[idx]}',
                        style: TextStyle(
                          fontSize: 13,
                          fontWeight: isDone ? FontWeight.w600 : FontWeight.normal,
                          color: isDone ? const Color(0xFF0F172A) : Colors.grey.shade700,
                        ),
                      ),
                    );
                  },
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final subTabs = [
      {'title': AppStrings.tr('all_subjects'), 'icon': Icons.menu_book_rounded},
      {'title': AppStrings.tr('homework_tasks'), 'icon': Icons.assignment_rounded},
      {'title': AppLanguage.isBangla ? 'ক্লাস রিপোর্ট' : 'Class Report', 'icon': Icons.fact_check_rounded},
      {'title': AppStrings.tr('practicals_labs'), 'icon': Icons.science_rounded},
      {'title': AppStrings.tr('class_timetable'), 'icon': Icons.schedule_rounded},
      {'title': AppStrings.tr('my_textbooks'), 'icon': Icons.auto_stories_rounded},
    ];

    return SingleChildScrollView(
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Expanded(
                child: Text(
                  AppStrings.tr('study_tab'),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontSize: 22, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                ),
              ),
              const SizedBox(width: 8),
              Flexible(
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                  decoration: BoxDecoration(
                    color: const Color(0xFFEFF6FF),
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text(
                    widget.profile?.className ?? 'Class 11',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(color: Color(0xFF2563EB), fontWeight: FontWeight.bold, fontSize: 12),
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),

          // Sub-Tab Switcher
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: List.generate(subTabs.length, (index) {
                final isSelected = _studyCategoryTab == index;
                final tab = subTabs[index];
                return Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: InkWell(
                    onTap: () => setState(() => _studyCategoryTab = index),
                    borderRadius: BorderRadius.circular(24),
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                      decoration: BoxDecoration(
                        color: isSelected ? const Color(0xFF5B4DF6) : const Color(0xFFF1F5F9),
                        borderRadius: BorderRadius.circular(24),
                        boxShadow: isSelected
                            ? [
                                BoxShadow(
                                  color: const Color(0xFF5B4DF6).withOpacity(0.3),
                                  blurRadius: 8,
                                  offset: const Offset(0, 3),
                                )
                              ]
                            : null,
                      ),
                      child: Row(
                        children: [
                          Icon(
                            tab['icon'] as IconData,
                            size: 16,
                            color: isSelected ? Colors.white : const Color(0xFF64748B),
                          ),
                          const SizedBox(width: 6),
                          Text(
                            tab['title'] as String,
                            style: TextStyle(
                              fontWeight: FontWeight.bold,
                              fontSize: 13,
                              color: isSelected ? Colors.white : const Color(0xFF475569),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                );
              }),
            ),
          ),
          const SizedBox(height: 20),

          // Content according to _studyCategoryTab
          if (_studyCategoryTab == 0) ...[
            _buildStudySubjectsGrid(),
          ] else if (_studyCategoryTab == 1) ...[
            _buildStudyHomeworkList(),
          ] else if (_studyCategoryTab == 2) ...[
            _buildDailyClassReportsList(),
          ] else if (_studyCategoryTab == 3) ...[
            _buildStudyPracticalsGrid(),
          ] else if (_studyCategoryTab == 4) ...[
            _buildStudyRoutineTimeline(),
          ] else ...[
            StudentTextbooksSection(
              textbooks: widget.textbooks,
              className: widget.profile?.className,
              group: widget.profile?.group,
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildStudySubjectsGrid() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(
              '${widget.studySubjects.length} ${AppStrings.tr('subjects')}',
              style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF1E293B)),
            ),
            const SizedBox(width: 8),
            Flexible(
              child: Text(
                '${widget.studySubjects.fold<int>(0, (a, b) => a + b.materialsCount)} ${AppStrings.tr('study_materials')}',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 12, color: Color(0xFF2563EB), fontWeight: FontWeight.w600),
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),
        if (widget.studySubjects.isEmpty)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(24),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Column(
              children: [
                const Icon(Icons.menu_book_outlined, size: 36, color: Color(0xFF94A3B8)),
                const SizedBox(height: 8),
                Text(
                  AppLanguage.isBangla
                      ? 'আপনার শ্রেণির জন্য এখনো কোনো বিষয় যুক্ত করা হয়নি।'
                      : 'No subjects have been assigned to your class yet.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Color(0xFF64748B), fontSize: 13),
                ),
              ],
            ),
          )
        else
          ListView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          itemCount: widget.studySubjects.length,
          itemBuilder: (context, index) {
            final s = widget.studySubjects[index];
            final displayName = AppLanguage.isBangla && s.banglaName.isNotEmpty ? s.banglaName : s.name;
            final accentColor = _getThemeColor(s.colorTheme);

            return Container(
              margin: const EdgeInsets.only(bottom: 12),
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(18),
                border: Border.all(color: const Color(0xFFE2E8F0)),
              ),
              child: InkWell(
                onTap: () => _showSyllabusModal(s),
                borderRadius: BorderRadius.circular(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Container(
                          width: 44,
                          height: 44,
                          decoration: BoxDecoration(
                            color: accentColor.withOpacity(0.12),
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: Icon(Icons.menu_book_rounded, color: accentColor, size: 22),
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                displayName,
                                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                '${s.teacherName} • ${s.room}',
                                style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                              ),
                            ],
                          ),
                        ),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                          decoration: BoxDecoration(
                            color: const Color(0xFFECFDF5),
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Text(
                            '${s.progress}%',
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12, color: Color(0xFF059669)),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    ClipRRect(
                      borderRadius: BorderRadius.circular(6),
                      child: LinearProgressIndicator(
                        value: (s.progress / 100).clamp(0.0, 1.0),
                        backgroundColor: const Color(0xFFF1F5F9),
                        valueColor: AlwaysStoppedAnimation<Color>(accentColor),
                        minHeight: 6,
                      ),
                    ),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            '${s.completedChapters}/${s.chaptersCount} ${AppStrings.tr('chapters')} • ${s.materialsCount} ${AppStrings.tr('study_materials')}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(color: Colors.grey.shade600, fontSize: 11),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              AppStrings.tr('curriculum_syllabus'),
                              style: TextStyle(color: accentColor, fontSize: 11, fontWeight: FontWeight.bold),
                            ),
                            Icon(Icons.chevron_right_rounded, size: 16, color: accentColor),
                          ],
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            );
          },
        ),
      ],
    );
  }

  Widget _buildChapterPageChips({
    String? bookName,
    String? chapterName,
    String? pageNumber,
  }) {
    return Wrap(
      spacing: 6,
      runSpacing: 6,
      children: [
        if (bookName != null && bookName.isNotEmpty)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
            decoration: BoxDecoration(
              color: const Color(0xFFF1F5F9),
              borderRadius: BorderRadius.circular(8),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.menu_book_outlined, size: 13, color: Color(0xFF475569)),
                const SizedBox(width: 4),
                Text(
                  'বই: $bookName',
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: Color(0xFF334155)),
                ),
              ],
            ),
          ),
        if (chapterName != null && chapterName.isNotEmpty)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
            decoration: BoxDecoration(
              color: const Color(0xFFEEF2FF),
              borderRadius: BorderRadius.circular(8),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.bookmark_outline_rounded, size: 13, color: Color(0xFF4F46E5)),
                const SizedBox(width: 4),
                Text(
                  'অধ্যায়: $chapterName',
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: Color(0xFF4338CA)),
                ),
              ],
            ),
          ),
        if (pageNumber != null && pageNumber.isNotEmpty)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
            decoration: BoxDecoration(
              color: const Color(0xFFFEF3C7),
              borderRadius: BorderRadius.circular(8),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.auto_stories_outlined, size: 13, color: Color(0xFFB45309)),
                const SizedBox(width: 4),
                Text(
                  'পৃষ্ঠা: $pageNumber',
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: Color(0xFF92400E)),
                ),
              ],
            ),
          ),
      ],
    );
  }

  Widget _buildStudyHomeworkList() {
    final subjects = widget.homeworks.map((h) => h.subject).toSet().toList();
    final filtered = widget.homeworks.where((hw) {
      final matchesTimeline = _homeworkTimelineFilter == 'all' || hw.timelineStatus == _homeworkTimelineFilter;
      final matchesSubject = _selectedHomeworkSubject == null || hw.subject == _selectedHomeworkSubject;
      return matchesTimeline && matchesSubject;
    }).toList();

    final timelineOptions = [
      ('all', 'সকল পড়া'),
      ('today', 'আজকের পড়া'),
      ('upcoming', 'আসন্ন পড়া'),
      ('past', 'পূর্ববর্তী'),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Expanded(
              child: Text(
                '${filtered.length} ${AppStrings.tr('homework_tasks')}',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF1E293B)),
              ),
            ),
            if (widget.profile != null)
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: const Color(0xFFEFF6FF),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Text(
                  '${widget.profile!.className}${widget.profile!.sectionName.isNotEmpty ? ' • ${widget.profile!.sectionName}' : ''}',
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Color(0xFF2563EB)),
                ),
              ),
          ],
        ),
        const SizedBox(height: 10),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: timelineOptions.map((opt) {
              final selected = _homeworkTimelineFilter == opt.$1;
              return Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ChoiceChip(
                  label: Text(opt.$2, style: TextStyle(fontSize: 12, color: selected ? Colors.white : const Color(0xFF475569))),
                  selected: selected,
                  selectedColor: const Color(0xFF5B4DF6),
                  backgroundColor: const Color(0xFFF1F5F9),
                  onSelected: (_) => setState(() => _homeworkTimelineFilter = opt.$1),
                ),
              );
            }).toList(),
          ),
        ),
        if (subjects.length > 1) ...[
          const SizedBox(height: 8),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                Padding(
                  padding: const EdgeInsets.only(right: 6),
                  child: FilterChip(
                    label: const Text('সকল বিষয়', style: TextStyle(fontSize: 11)),
                    selected: _selectedHomeworkSubject == null,
                    onSelected: (_) => setState(() => _selectedHomeworkSubject = null),
                  ),
                ),
                ...subjects.map((subj) {
                  final selected = _selectedHomeworkSubject == subj;
                  return Padding(
                    padding: const EdgeInsets.only(right: 6),
                    child: FilterChip(
                      label: Text(subj, style: const TextStyle(fontSize: 11)),
                      selected: selected,
                      onSelected: (_) => setState(() => _selectedHomeworkSubject = selected ? null : subj),
                    ),
                  );
                }),
              ],
            ),
          ),
        ],
        const SizedBox(height: 12),
        if (filtered.isEmpty)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(24),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: const Column(
              children: [
                Icon(Icons.assignment_turned_in_outlined, size: 36, color: Color(0xFF94A3B8)),
                SizedBox(height: 8),
                Text(
                  'নির্বাচিত ফিল্টারে কোনো হোমওয়ার্ক পাওয়া যায়নি।',
                  style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
                ),
              ],
            ),
          )
        else
          ListView.builder(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            itemCount: filtered.length,
            itemBuilder: (ctx, i) {
              final hw = filtered[i];
              final isOverdue = hw.status.toLowerCase() == 'overdue';
              final isSubmitted = hw.status.toLowerCase() == 'submitted';
              final isGraded = hw.status.toLowerCase() == 'graded';

              Color statusColor = const Color(0xFFF59E0B);
              if (isOverdue) statusColor = const Color(0xFFEF4444);
              if (isSubmitted) statusColor = const Color(0xFF10B981);
              if (isGraded) statusColor = const Color(0xFF6366F1);

              return InkWell(
                onTap: () => _showHomeworkDetail(hw),
                borderRadius: BorderRadius.circular(18),
                child: Container(
                  margin: const EdgeInsets.only(bottom: 12),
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
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                            decoration: BoxDecoration(
                              color: statusColor.withValues(alpha: 0.12),
                              borderRadius: BorderRadius.circular(10),
                            ),
                            child: Text(
                              hw.status == 'pending_sync'
                                  ? (AppLanguage.isBangla ? 'অফলাইনে সংরক্ষিত' : 'Pending Sync')
                                  : hw.status.toUpperCase(),
                              style: TextStyle(color: statusColor, fontWeight: FontWeight.bold, fontSize: 10),
                            ),
                          ),
                          Text(
                            '${AppStrings.tr('submission_date')}: ${hw.dueDate}',
                            style: TextStyle(color: Colors.grey.shade600, fontSize: 12),
                          ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      Text(
                        hw.subject,
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16, color: Color(0xFF0F172A)),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        hw.title,
                        style: TextStyle(color: Colors.grey.shade800, fontSize: 13, fontWeight: FontWeight.w600),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'শিক্ষক: ${hw.teacherName}${hw.sectionName != null && hw.sectionName!.isNotEmpty ? ' • শাখা: ${hw.sectionName}' : ''}${hw.assignedDate.isNotEmpty ? ' • তারিখ: ${hw.assignedDate}' : ''}',
                        style: TextStyle(color: Colors.grey.shade600, fontSize: 11),
                      ),
                      if ((hw.bookName != null && hw.bookName!.isNotEmpty) ||
                          (hw.chapterName != null && hw.chapterName!.isNotEmpty) ||
                          (hw.pageNumber != null && hw.pageNumber!.isNotEmpty)) ...[
                        const SizedBox(height: 8),
                        _buildChapterPageChips(
                          bookName: hw.bookName,
                          chapterName: hw.chapterName,
                          pageNumber: hw.pageNumber,
                        ),
                      ],
                      if (hw.description.isNotEmpty) ...[
                        const SizedBox(height: 8),
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(
                            color: const Color(0xFFF8FAFC),
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Text(
                            hw.description,
                            style: TextStyle(color: Colors.grey.shade700, fontSize: 12),
                          ),
                        ),
                      ],
                      if (hw.marksObtained != null ||
                          (hw.teacherFeedback != null && hw.teacherFeedback!.isNotEmpty)) ...[
                        const SizedBox(height: 8),
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                          decoration: BoxDecoration(
                            color: const Color(0xFFEEF2FF),
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Row(
                            children: [
                              const Icon(Icons.verified_outlined, size: 15, color: Color(0xFF4F46E5)),
                              const SizedBox(width: 6),
                              Expanded(
                                child: Text(
                                  '${hw.marksObtained != null ? 'নম্বর: ${hw.marksObtained}/${hw.totalMarks}' : 'মূল্যায়িত'}${hw.teacherFeedback != null && hw.teacherFeedback!.isNotEmpty ? ' • ${hw.teacherFeedback!}' : ''}',
                                  maxLines: 2,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    fontSize: 11,
                                    fontWeight: FontWeight.w600,
                                    color: Color(0xFF3730A3),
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
              );
            },
          ),
      ],
    );
  }

  Widget _buildDailyClassReportsList() {
    final filtered = widget.classReports.where((r) {
      if (_reportTimelineFilter == 'all') return true;
      return r.timelineStatus == _reportTimelineFilter;
    }).toList();

    final timelineOptions = [
      ('all', 'সকল রিপোর্ট'),
      ('today', 'আজকের ক্লাস'),
      ('upcoming', 'আসন্ন পরিকল্পনা'),
      ('past', 'পূর্ববর্তী'),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Expanded(
              child: Text(
                'দৈনিক ক্লাস রিপোর্ট (${filtered.length})',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF1E293B)),
              ),
            ),
            if (widget.profile != null)
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: const Color(0xFFECFDF5),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Text(
                  '${widget.profile!.className}${widget.profile!.sectionName.isNotEmpty ? ' • ${widget.profile!.sectionName}' : ''}',
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Color(0xFF059669)),
                ),
              ),
          ],
        ),
        const SizedBox(height: 10),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: timelineOptions.map((opt) {
              final selected = _reportTimelineFilter == opt.$1;
              return Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ChoiceChip(
                  label: Text(opt.$2, style: TextStyle(fontSize: 12, color: selected ? Colors.white : const Color(0xFF475569))),
                  selected: selected,
                  selectedColor: const Color(0xFF059669),
                  backgroundColor: const Color(0xFFF1F5F9),
                  onSelected: (_) => setState(() => _reportTimelineFilter = opt.$1),
                ),
              );
            }).toList(),
          ),
        ),
        const SizedBox(height: 12),
        if (filtered.isEmpty)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(24),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: const Column(
              children: [
                Icon(Icons.fact_check_outlined, size: 36, color: Color(0xFF94A3B8)),
                SizedBox(height: 8),
                Text(
                  'নির্বাচিত সময়ে কোনো ক্লাস রিপোর্ট পাওয়া যায়নি।',
                  style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
                ),
              ],
            ),
          )
        else
          ListView.builder(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            itemCount: filtered.length,
            itemBuilder: (ctx, i) {
              final r = filtered[i];
              final isCancelled = r.planType == 'cancelled' || !r.classConducted;
              final isPlanned = r.planType == 'planned';

              final badgeColor = isCancelled
                  ? const Color(0xFFDC2626)
                  : (isPlanned ? const Color(0xFF2563EB) : const Color(0xFF059669));
              final badgeLabel = isCancelled
                  ? 'বাতিল'
                  : (isPlanned ? 'পরিকল্পনা' : 'সম্পন্ন');

              return Container(
                margin: const EdgeInsets.only(bottom: 12),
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
                      children: [
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                          decoration: BoxDecoration(
                            color: badgeColor.withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(8),
                          ),
                          child: Text(
                            '$badgeLabel • পিরিয়ড ${r.periodNumber}',
                            style: TextStyle(color: badgeColor, fontWeight: FontWeight.bold, fontSize: 11),
                          ),
                        ),
                        const Spacer(),
                        Text(
                          r.date,
                          style: TextStyle(color: Colors.grey.shade600, fontSize: 12, fontWeight: FontWeight.w500),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Text(
                      r.subjectName,
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16, color: Color(0xFF0F172A)),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      'শিক্ষক: ${r.teacherName}${r.sectionName != null && r.sectionName!.isNotEmpty ? ' • ${r.sectionName}' : ''}',
                      style: TextStyle(color: Colors.grey.shade600, fontSize: 12),
                    ),
                    if ((r.bookName != null && r.bookName!.isNotEmpty) ||
                        (r.chapterName != null && r.chapterName!.isNotEmpty) ||
                        (r.pageNumber != null && r.pageNumber!.isNotEmpty)) ...[
                      const SizedBox(height: 8),
                      _buildChapterPageChips(
                        bookName: r.bookName,
                        chapterName: r.chapterName,
                        pageNumber: r.pageNumber,
                      ),
                    ],
                    if (!isCancelled && r.topicsCovered != null && r.topicsCovered!.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              isPlanned ? 'আসন্ন ক্লাসে যা পড়ানো হবে:' : 'আজ ক্লাসে যা পড়ানো হয়েছে:',
                              style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Color(0xFF475569)),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              r.topicsCovered!,
                              style: const TextStyle(fontSize: 13, color: Color(0xFF1E293B), height: 1.4),
                            ),
                          ],
                        ),
                      ),
                    ],
                    if (!isCancelled && r.homeworkAssigned != null && r.homeworkAssigned!.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Icon(Icons.assignment_outlined, size: 16, color: Color(0xFF059669)),
                          const SizedBox(width: 6),
                          Expanded(
                            child: Text(
                              'হোমওয়ার্ক: ${r.homeworkAssigned!}',
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Color(0xFF065F46)),
                            ),
                          ),
                        ],
                      ),
                    ],
                    if (r.nextClassPlan != null && r.nextClassPlan!.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: const Color(0xFFEFF6FF),
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const Icon(Icons.next_plan_outlined, size: 16, color: Color(0xFF2563EB)),
                            const SizedBox(width: 6),
                            Expanded(
                              child: Text(
                                'পরবর্তী ক্লাসের প্রস্তুতি${r.nextClassDate != null && r.nextClassDate!.isNotEmpty ? ' (${r.nextClassDate})' : ''}: ${r.nextClassPlan!}',
                                style: const TextStyle(fontSize: 12, color: Color(0xFF1E40AF)),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                    if (isCancelled && r.cancellationReason != null && r.cancellationReason!.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Text(
                        'ক্লাস বাতিলের কারণ: ${r.cancellationReason!}',
                        style: const TextStyle(fontSize: 12, color: Color(0xFF991B1B), fontWeight: FontWeight.w600),
                      ),
                    ],
                  ],
                ),
              );
            },
          ),
      ],
    );
  }

  Widget _buildStudyPracticalsGrid() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(
              '${widget.practicals.length} ${AppStrings.tr('practicals_labs')}',
              style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF1E293B)),
            ),
          ],
        ),
        const SizedBox(height: 12),
        if (widget.practicals.isEmpty)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(24),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Column(
              children: [
                const Icon(Icons.science_outlined, size: 36, color: Color(0xFF94A3B8)),
                const SizedBox(height: 8),
                Text(
                  AppLanguage.isBangla
                      ? 'আপনার শ্রেণির জন্য কোনো ব্যবহারিক বিষয় নির্ধারিত নেই।'
                      : 'No practical labs are assigned for your class.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Color(0xFF64748B), fontSize: 13),
                ),
              ],
            ),
          )
        else
          GridView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 2,
            crossAxisSpacing: 12,
            mainAxisSpacing: 12,
            childAspectRatio: 0.88,
          ),
          itemCount: widget.practicals.length,
          itemBuilder: (ctx, i) {
            final p = widget.practicals[i];
            final displayName = AppLanguage.isBangla && p.banglaTitle.isNotEmpty ? p.banglaTitle : p.title;
            return Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(18),
                border: Border.all(color: const Color(0xFFE2E8F0)),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      color: const Color(0xFF5B4DF6).withOpacity(0.1),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(Icons.science_rounded, color: Color(0xFF5B4DF6), size: 22),
                  ),
                  const Spacer(),
                  Text(
                    p.subject,
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: Color(0xFF0F172A)),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                  const SizedBox(height: 2),
                  Text(
                    displayName,
                    style: TextStyle(color: Colors.grey.shade600, fontSize: 11),
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                  const SizedBox(height: 6),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                    decoration: BoxDecoration(
                      color: const Color(0xFFF1F5F9),
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Text(
                      '${p.experimentsCount} Exp • ${p.labRoom}',
                      style: const TextStyle(fontSize: 10, color: Color(0xFF475569), fontWeight: FontWeight.w600),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ],
              ),
            );
          },
        ),
      ],
    );
  }

  Widget _buildStudyRoutineTimeline() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Expanded(
              child: Text(
                AppStrings.tr('routine_timetable'),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF1E293B)),
              ),
            ),
            const SizedBox(width: 8),
            Text(
              widget.profile?.className ?? 'Class 11',
              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFF2563EB)),
            ),
          ],
        ),
        const SizedBox(height: 14),
        ListView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          itemCount: widget.routines.length,
          itemBuilder: (context, index) {
            final r = widget.routines[index];
            final isLast = index == widget.routines.length - 1;
            return _buildTimelinePeriod(r, isLast);
          },
        ),
        const SizedBox(height: 16),
        Text(
          AppStrings.tr('exam_routine'),
          style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
        ),
        const SizedBox(height: 12),
        if (widget.examSchedules.isEmpty)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(24),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: const Color(0xFFE2E8F0)),
            ),
            child: Column(
              children: [
                const Icon(Icons.event_note_outlined, size: 36, color: Color(0xFF94A3B8)),
                const SizedBox(height: 8),
                Text(
                  AppLanguage.isBangla
                      ? 'এখনো কোনো পরীক্ষার রুটিন প্রকাশিত হয়নি।'
                      : 'No exam schedule has been published yet.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Color(0xFF64748B), fontSize: 13),
                ),
              ],
            ),
          )
        else
          ListView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          itemCount: widget.examSchedules.length,
          itemBuilder: (ctx, i) {
            final es = widget.examSchedules[i];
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
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                    decoration: BoxDecoration(
                      color: const Color(0xFFF1F5F9),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Column(
                      children: [
                        Text(
                          es.examDate.split('-').last,
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16, color: Color(0xFF0F172A)),
                        ),
                        const Text('DATE', style: TextStyle(fontSize: 9, color: Colors.grey)),
                      ],
                    ),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          es.subject,
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Color(0xFF0F172A)),
                        ),
                        Text(
                          '${es.startTime} - ${es.endTime} • ${es.room}',
                          style: TextStyle(color: Colors.grey.shade600, fontSize: 12),
                        ),
                      ],
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                    decoration: BoxDecoration(
                      color: const Color(0xFFFEF3C7),
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Text('${es.marks} M', style: const TextStyle(color: Color(0xFFB45309), fontSize: 11, fontWeight: FontWeight.bold)),
                  ),
                ],
              ),
            );
          },
        ),
      ],
    );
  }

  Widget _buildTimelinePeriod(RoutineItem r, bool isLast) {
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 75,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  r.startTime,
                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF0F172A)),
                ),
                Text(
                  r.endTime,
                  style: TextStyle(fontSize: 11, color: Colors.grey.shade500),
                ),
              ],
            ),
          ),
          Column(
            children: [
              Container(
                width: 10,
                height: 10,
                decoration: const BoxDecoration(
                  color: Color(0xFF2563EB),
                  shape: BoxShape.circle,
                ),
              ),
              if (!isLast)
                Expanded(
                  child: Container(
                    width: 2,
                    color: const Color(0xFFE2E8F0),
                  ),
                ),
            ],
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Container(
              margin: const EdgeInsets.only(bottom: 12),
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: const Color(0xFFE2E8F0)),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Expanded(
                        child: Text(
                          r.subject,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Color(0xFF0F172A)),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: const Color(0xFFEFF6FF),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          r.room,
                          style: const TextStyle(fontSize: 11, color: Color(0xFF2563EB), fontWeight: FontWeight.w600),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Text(
                    r.teacherName,
                    style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
