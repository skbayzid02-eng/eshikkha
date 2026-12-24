import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../models/activity_models.dart';
import '../services/teacher_api_service.dart';

class TeacherAcademicTab extends StatefulWidget {
  final List<AcademicClassModel> classes;
  final Future<void> Function() onDataChanged;
  final String initialSection;

  const TeacherAcademicTab({
    super.key,
    required this.classes,
    required this.onDataChanged,
    this.initialSection = 'reports',
  });

  @override
  State<TeacherAcademicTab> createState() => _TeacherAcademicTabState();
}

class _TeacherAcademicTabState extends State<TeacherAcademicTab> {
  late String _section; // 'reports', 'homework', 'routine'
  bool _loading = true;
  String? _error;

  int _selectedYear = DateTime.now().year;
  int? _selectedMonth; // null = full year
  int? _selectedClassId; // null = all classes
  int? _selectedSectionId; // null = all sections
  String _selectedSubjectFilter = 'সব';
  String _homeworkStatusFilter = 'all'; // 'all', 'today', 'pending_check', 'checked'
  String _reportPlanFilter = 'all'; // 'all', 'today', 'has_next_plan'

  static const _quickSubjects = [
    'বাংলা',
    'ইংরেজি',
    'গণিত',
    'উচ্চতর গণিত',
    'পদার্থবিজ্ঞান',
    'রসায়ন',
    'জীববিজ্ঞান',
    'বিজ্ঞান',
    'ICT',
  ];

  static const _feedbackTemplates = [
    'চমৎকার কাজ!',
    'খুব ভালো হয়েছে',
    'হাতের লেখা সুন্দর',
    'আরও অনুশীলন প্রয়োজন',
    'পুনরায় জমা দিন',
  ];

  List<ClassReportModel> _reports = [];
  List<HomeworkModel> _homeworks = [];
  List<ClassRoutineModel> _routines = [];
  String _selectedDay = 'All';

  static const _months = [
    'জানুয়ারি',
    'ফেব্রুয়ারি',
    'মার্চ',
    'এপ্রিল',
    'মে',
    'জুন',
    'জুলাই',
    'আগস্ট',
    'সেপ্টেম্বর',
    'অক্টোবর',
    'নভেম্বর',
    'ডিসেম্বর',
  ];

  static const _days = [
    ('All', 'সকল দিন'),
    ('Saturday', 'শনি'),
    ('Sunday', 'রবি'),
    ('Monday', 'সোম'),
    ('Tuesday', 'মঙ্গল'),
    ('Wednesday', 'বুধ'),
    ('Thursday', 'বৃহস্পতি'),
  ];

  @override
  void initState() {
    super.initState();
    _section = widget.initialSection;
    _loadCurrentSection();
  }

  @override
  void didUpdateWidget(covariant TeacherAcademicTab oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.initialSection != widget.initialSection &&
        widget.initialSection != _section) {
      setState(() => _section = widget.initialSection);
      _loadCurrentSection();
    }
  }

  AcademicClassModel? get _selectedFilterClass {
    for (final c in widget.classes) {
      if (c.id == _selectedClassId) return c;
    }
    return null;
  }

  Future<void> _loadCurrentSection() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    if (_section == 'reports') {
      final res = await TeacherApiService.getClassReports(
        year: _selectedYear,
        month: _selectedMonth,
        classId: _selectedClassId,
      );
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res.success && res.data != null) {
          _reports = res.data!;
        } else {
          _error = res.message;
        }
      });
    } else if (_section == 'homework') {
      final res = await TeacherApiService.getHomeworks(
        year: _selectedYear,
        month: _selectedMonth,
        classId: _selectedClassId,
      );
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res.success && res.data != null) {
          _homeworks = res.data!;
        } else {
          _error = res.message;
        }
      });
    } else {
      final res = await TeacherApiService.getRoutine(
        day: _selectedDay == 'All' ? null : _selectedDay,
      );
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res.success && res.data != null) {
          _routines = res.data!;
        } else {
          _error = res.message;
        }
      });
    }
  }

  String _fmtDate(DateTime dt) =>
      '${dt.year.toString().padLeft(4, '0')}-${dt.month.toString().padLeft(2, '0')}-${dt.day.toString().padLeft(2, '0')}';

  DateTime _parseDate(String? raw, DateTime fallback) {
    if (raw == null || raw.isEmpty) return fallback;
    return DateTime.tryParse(raw) ?? fallback;
  }

  void _openClassReportModal({ClassReportModel? existing}) {
    if (existing == null && widget.classes.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('কোনো শ্রেণি পাওয়া যায়নি।')),
      );
      return;
    }

    int selectedClassId = existing?.academicClassId ?? widget.classes.first.id;
    int? selectedSectionId = existing?.sectionId;
    int periodNumber = existing?.periodNumber ?? 1;
    String planType = existing?.planType == 'cancelled' || (existing != null && !existing.classConducted)
        ? 'cancelled'
        : existing?.planType == 'planned'
            ? 'planned'
            : 'completed'; // completed, planned, cancelled
    DateTime reportDate = _parseDate(existing?.date, DateTime.now());
    DateTime? nextClassDate = existing?.nextClassDate != null
        ? DateTime.tryParse(existing!.nextClassDate!)
        : null;
    bool submitting = false;

    final subjectCtrl = TextEditingController(text: existing?.subjectName ?? '');
    final bookCtrl = TextEditingController(text: existing?.bookName ?? '');
    final chapterCtrl = TextEditingController(text: existing?.chapterName ?? '');
    final pageCtrl = TextEditingController(text: existing?.pageNumber ?? '');
    final topicsCtrl = TextEditingController(text: existing?.topicsCovered ?? '');
    final homeworkCtrl = TextEditingController(text: existing?.homeworkAssigned ?? '');
    final nextPlanCtrl = TextEditingController(text: existing?.nextClassPlan ?? '');
    final cancelReasonCtrl = TextEditingController(text: existing?.cancellationReason ?? '');
    final remarksCtrl = TextEditingController(text: existing?.remarks ?? '');

    const cancelReasonTemplates = [
      'শিক্ষকের অসুস্থতা / জরুরি ছুটি',
      'প্রাতিষ্ঠানিক / সরকারি ছুটি',
      'প্রাকৃতিক দুর্যোগ',
      'পরীক্ষা চলাকালীন বিরতি',
      'বিশেষ অনুষ্ঠান / সভা',
    ];

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) {
          final currentClass = widget.classes.isNotEmpty
              ? widget.classes.firstWhere(
                  (c) => c.id == selectedClassId,
                  orElse: () => widget.classes.first,
                )
              : null;

          return Padding(
            padding: EdgeInsets.only(
              bottom: MediaQuery.of(ctx).viewInsets.bottom + 20,
              left: 20,
              right: 20,
              top: 20,
            ),
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    existing != null
                        ? 'ক্লাস রিপোর্ট সম্পাদনা (দায়িত্বপ্রাপ্ত শিক্ষক)'
                        : 'নতুন ক্লাস রিপোর্ট ও ভবিষ্যৎ পরিকল্পনা',
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                  ),
                  const SizedBox(height: 6),
                  const Text(
                    'সংরক্ষিত রিপোর্ট স্টুডেন্ট অ্যাপে দৃশ্যমান হবে এবং স্থায়ীভাবে সংরক্ষিত থাকবে (মুছা যাবে না)।',
                    style: TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                  ),
                  const SizedBox(height: 12),
                  SegmentedButton<String>(
                    segments: const [
                      ButtonSegment(value: 'completed', label: Text('সম্পন্ন', style: TextStyle(fontSize: 12))),
                      ButtonSegment(value: 'planned', label: Text('পরিকল্পনা', style: TextStyle(fontSize: 12))),
                      ButtonSegment(value: 'cancelled', label: Text('ক্লাস বাতিল', style: TextStyle(fontSize: 12))),
                    ],
                    selected: {planType},
                    onSelectionChanged: (s) => setSheetState(() => planType = s.first),
                  ),
                  const SizedBox(height: 12),
                  if (existing == null && widget.classes.isNotEmpty) ...[
                    DropdownButtonFormField<int>(
                      value: selectedClassId,
                      decoration: InputDecoration(
                        labelText: 'শ্রেণি',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                      items: widget.classes
                          .map((c) => DropdownMenuItem(value: c.id, child: Text(c.name)))
                          .toList(),
                      onChanged: (v) {
                        if (v != null) {
                          setSheetState(() {
                            selectedClassId = v;
                            selectedSectionId = null;
                          });
                        }
                      },
                    ),
                    if (currentClass != null && currentClass.sections.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      DropdownButtonFormField<int?>(
                        value: selectedSectionId,
                        decoration: InputDecoration(
                          labelText: 'শাখা (ঐচ্ছিক)',
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                        ),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('সকল শাখা')),
                          ...currentClass.sections
                              .map((s) => DropdownMenuItem<int?>(value: s.id, child: Text(s.name))),
                        ],
                        onChanged: (v) => setSheetState(() => selectedSectionId = v),
                      ),
                    ],
                    const SizedBox(height: 10),
                  ],
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: () async {
                            final picked = await showDatePicker(
                              context: ctx,
                              initialDate: reportDate,
                              firstDate: DateTime(2024),
                              lastDate: DateTime(2030),
                            );
                            if (picked != null) {
                              setSheetState(() {
                                reportDate = picked;
                                if (picked.isAfter(DateTime.now()) && planType == 'completed') {
                                  planType = 'planned';
                                }
                              });
                            }
                          },
                          icon: const Icon(Icons.calendar_today, size: 16),
                          label: Text('তারিখ: ${_fmtDate(reportDate)}'),
                        ),
                      ),
                      const SizedBox(width: 10),
                      SizedBox(
                        width: 105,
                        child: DropdownButtonFormField<int>(
                          value: periodNumber,
                          decoration: InputDecoration(
                            labelText: 'পিরিয়ড',
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                          ),
                          items: List.generate(
                            8,
                            (i) => DropdownMenuItem(value: i + 1, child: Text('${i + 1}')),
                          ),
                          onChanged: (v) {
                            if (v != null) setSheetState(() => periodNumber = v);
                          },
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: subjectCtrl,
                    decoration: InputDecoration(
                      labelText: 'বিষয়ের নাম *',
                      hintText: 'যেমন: উচ্চতর গণিত',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: bookCtrl,
                    decoration: InputDecoration(
                      labelText: 'বইয়ের নাম (ঐচ্ছিক)',
                      hintText: 'যেমন: উচ্চতর গণিত ১ম পত্র',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        flex: 3,
                        child: TextField(
                          controller: chapterCtrl,
                          decoration: InputDecoration(
                            labelText: 'অধ্যায় (Chapter)',
                            hintText: 'যেমন: অধ্যায় ৩',
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        flex: 2,
                        child: TextField(
                          controller: pageCtrl,
                          decoration: InputDecoration(
                            labelText: 'পৃষ্ঠা নম্বর (Page)',
                            hintText: 'যেমন: ৪৫-৫০',
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  if (planType == 'cancelled') ...[
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFEF2F2),
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: const Color(0xFFFECACA)),
                      ),
                      child: const Row(
                        children: [
                          Icon(Icons.event_busy_rounded, color: Color(0xFFDC2626), size: 18),
                          SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'ক্লাস বাতিলের কারণ উল্লেখ করুন — শিক্ষার্থী ও কর্তৃপক্ষ রিপোর্টটি দেখতে পারবে।',
                              style: TextStyle(fontSize: 11.5, color: Color(0xFF991B1B)),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 10),
                    TextField(
                      controller: cancelReasonCtrl,
                      maxLines: 2,
                      decoration: InputDecoration(
                        labelText: 'ক্লাস না হওয়ার / বাতিলের কারণ *',
                        hintText: 'যেমন: জরুরি সভার কারণে আজকের ক্লাস বাতিল হয়েছে',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                    ),
                    const SizedBox(height: 8),
                    Wrap(
                      spacing: 6,
                      runSpacing: 6,
                      children: cancelReasonTemplates.map((tpl) {
                        return ActionChip(
                          label: Text(tpl, style: const TextStyle(fontSize: 11)),
                          visualDensity: VisualDensity.compact,
                          backgroundColor: const Color(0xFFFEF2F2),
                          onPressed: () {
                            setSheetState(() => cancelReasonCtrl.text = tpl);
                          },
                        );
                      }).toList(),
                    ),
                    const SizedBox(height: 10),
                  ] else ...[
                    TextField(
                      controller: topicsCtrl,
                      maxLines: 2,
                      decoration: InputDecoration(
                        labelText: planType == 'planned'
                            ? 'আসন্ন ক্লাসে যা পড়ানো হবে (পরিকল্পনা)'
                            : 'পাঠদানকৃত বিষয়সমূহ (অতীত/বর্তমান)',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                    ),
                    const SizedBox(height: 10),
                    TextField(
                      controller: homeworkCtrl,
                      decoration: InputDecoration(
                        labelText: 'দেওয়া / নির্ধারিত হোমওয়ার্ক',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                    ),
                    const SizedBox(height: 10),
                  ],
                  TextField(
                    controller: nextPlanCtrl,
                    maxLines: 2,
                    decoration: InputDecoration(
                      labelText: 'পরবর্তী ক্লাসের পরিকল্পনা (Next Class Plan)',
                      hintText: 'আগামী ক্লাসে কোন অধ্যায় বা অনুশীলনী করানো হবে...',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 8),
                  OutlinedButton.icon(
                    onPressed: () async {
                      final picked = await showDatePicker(
                        context: ctx,
                        initialDate: nextClassDate ?? reportDate.add(const Duration(days: 2)),
                        firstDate: DateTime(2024),
                        lastDate: DateTime(2030),
                      );
                      if (picked != null) {
                        setSheetState(() => nextClassDate = picked);
                      }
                    },
                    icon: const Icon(Icons.event_repeat, size: 16),
                    label: Text(
                      nextClassDate != null
                          ? 'পরবর্তী ক্লাসের তারিখ: ${_fmtDate(nextClassDate!)}'
                          : 'পরবর্তী ক্লাসের তারিখ নির্বাচন (ঐচ্ছিক)',
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: remarksCtrl,
                    decoration: InputDecoration(
                      labelText: 'মন্তব্য (ঐচ্ছিক)',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 16),
                  SizedBox(
                    height: 46,
                    child: ElevatedButton(
                      style: ElevatedButton.styleFrom(
                        backgroundColor: const Color(0xFF059669),
                        foregroundColor: Colors.white,
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                      onPressed: submitting
                          ? null
                          : () async {
                              if (subjectCtrl.text.trim().isEmpty) {
                                ScaffoldMessenger.of(context).showSnackBar(
                                  const SnackBar(
                                    content: Text('বিষয়ের নাম প্রদান করুন।'),
                                    backgroundColor: Colors.red,
                                  ),
                                );
                                return;
                              }
                              if (planType == 'cancelled' && cancelReasonCtrl.text.trim().isEmpty) {
                                ScaffoldMessenger.of(context).showSnackBar(
                                  const SnackBar(
                                    content: Text('ক্লাস বাতিলের কারণ লিখুন।'),
                                    backgroundColor: Colors.red,
                                  ),
                                );
                                return;
                              }
                              setSheetState(() => submitting = true);
                              final isConducted = planType != 'cancelled';
                              final ApiResult<ClassReportModel> res;
                              if (existing != null) {
                                res = await TeacherApiService.updateClassReport(
                                  reportId: existing.id,
                                  subjectName: subjectCtrl.text.trim(),
                                  bookName: bookCtrl.text.trim(),
                                  chapterName: chapterCtrl.text.trim(),
                                  pageNumber: pageCtrl.text.trim(),
                                  date: _fmtDate(reportDate),
                                  periodNumber: periodNumber,
                                  classConducted: isConducted,
                                  planType: planType,
                                  topicsCovered: isConducted ? topicsCtrl.text.trim() : '',
                                  homeworkAssigned: isConducted ? homeworkCtrl.text.trim() : '',
                                  nextClassPlan: nextPlanCtrl.text.trim(),
                                  nextClassDate:
                                      nextClassDate != null ? _fmtDate(nextClassDate!) : null,
                                  cancellationReason:
                                      !isConducted ? cancelReasonCtrl.text.trim() : null,
                                  remarks: remarksCtrl.text.trim(),
                                );
                              } else {
                                res = await TeacherApiService.submitClassReport(
                                  academicClassId: selectedClassId,
                                  sectionId: selectedSectionId,
                                  subjectName: subjectCtrl.text.trim(),
                                  bookName: bookCtrl.text.trim(),
                                  chapterName: chapterCtrl.text.trim(),
                                  pageNumber: pageCtrl.text.trim(),
                                  date: _fmtDate(reportDate),
                                  periodNumber: periodNumber,
                                  classConducted: isConducted,
                                  planType: planType,
                                  topicsCovered: isConducted ? topicsCtrl.text.trim() : '',
                                  homeworkAssigned: isConducted ? homeworkCtrl.text.trim() : '',
                                  nextClassPlan: nextPlanCtrl.text.trim(),
                                  nextClassDate:
                                      nextClassDate != null ? _fmtDate(nextClassDate!) : null,
                                  cancellationReason:
                                      !isConducted ? cancelReasonCtrl.text.trim() : null,
                                  remarks: remarksCtrl.text.trim(),
                                );
                              }

                              if (!ctx.mounted) return;
                              setSheetState(() => submitting = false);

                              if (res.success) {
                                Navigator.of(ctx).pop();
                                _loadCurrentSection();
                                widget.onDataChanged();
                              }

                              if (!mounted) return;
                              ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(
                                  content: Text(res.message),
                                  backgroundColor:
                                      res.success ? const Color(0xFF059669) : Colors.red,
                                ),
                              );
                            },
                      child: submitting
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                            )
                          : Text(
                              existing != null ? 'পরিবর্তন সংরক্ষণ করুন' : 'রিপোর্ট ও পরিকল্পনা সংরক্ষণ',
                              style: const TextStyle(fontWeight: FontWeight.bold),
                            ),
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  void _openHomeworkModal({HomeworkModel? existing}) {
    if (existing == null && widget.classes.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('কোনো শ্রেণি পাওয়া যায়নি।')),
      );
      return;
    }

    int selectedClassId = existing?.academicClassId ?? widget.classes.first.id;
    int? selectedSectionId = existing?.sectionId;
    DateTime assignedDate = _parseDate(existing?.assignedDate, DateTime.now());
    DateTime dueDate = _parseDate(
      existing?.dueDate,
      DateTime.now().add(const Duration(days: 2)),
    );
    bool submitting = false;

    final subjectCtrl = TextEditingController(text: existing?.subject ?? '');
    final bookCtrl = TextEditingController(text: existing?.bookName ?? '');
    final chapterCtrl = TextEditingController(text: existing?.chapterName ?? '');
    final pageCtrl = TextEditingController(text: existing?.pageNumber ?? '');
    final titleCtrl = TextEditingController(text: existing?.title ?? '');
    final descCtrl = TextEditingController(text: existing?.description ?? '');
    final marksCtrl = TextEditingController(text: '${existing?.totalMarks ?? 20}');

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) {
          final currentClass = widget.classes.isNotEmpty
              ? widget.classes.firstWhere(
                  (c) => c.id == selectedClassId,
                  orElse: () => widget.classes.first,
                )
              : null;

          return Padding(
            padding: EdgeInsets.only(
              bottom: MediaQuery.of(ctx).viewInsets.bottom + 20,
              left: 20,
              right: 20,
              top: 20,
            ),
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    existing != null
                        ? 'হোমওয়ার্ক সম্পাদনা (দায়িত্বপ্রাপ্ত শিক্ষক)'
                        : 'নতুন হোমওয়ার্ক ও আসন্ন পড়ার সূচি',
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                  ),
                  const SizedBox(height: 6),
                  const Text(
                    'আজকের অথবা সামনের যেকোনো তারিখের পড়া এখানে শিডিউল করা যাবে—স্টুডেন্ট অ্যাপে সাথে সাথে দেখা যাবে।',
                    style: TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                  ),
                  const SizedBox(height: 12),
                  if (existing == null && widget.classes.isNotEmpty) ...[
                    DropdownButtonFormField<int>(
                      value: selectedClassId,
                      decoration: InputDecoration(
                        labelText: 'শ্রেণি',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                      items: widget.classes
                          .map((c) => DropdownMenuItem(value: c.id, child: Text(c.name)))
                          .toList(),
                      onChanged: (v) {
                        if (v != null) {
                          setSheetState(() {
                            selectedClassId = v;
                            selectedSectionId = null;
                          });
                        }
                      },
                    ),
                    if (currentClass != null && currentClass.sections.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      DropdownButtonFormField<int?>(
                        value: selectedSectionId,
                        decoration: InputDecoration(
                          labelText: 'শাখা (ঐচ্ছিক)',
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                        ),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('সকল শাখা')),
                          ...currentClass.sections
                              .map((s) => DropdownMenuItem<int?>(value: s.id, child: Text(s.name))),
                        ],
                        onChanged: (v) => setSheetState(() => selectedSectionId = v),
                      ),
                    ],
                    const SizedBox(height: 10),
                  ],
                  TextField(
                    controller: subjectCtrl,
                    decoration: InputDecoration(
                      labelText: 'বিষয় *',
                      hintText: 'যেমন: বাংলা ১ম পত্র',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 8),
                  Wrap(
                    spacing: 6,
                    runSpacing: 6,
                    children: _quickSubjects.map((sub) {
                      final isSel = subjectCtrl.text.trim() == sub;
                      return ActionChip(
                        label: Text(
                          sub,
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w600,
                            color: isSel ? Colors.white : const Color(0xFF059669),
                          ),
                        ),
                        backgroundColor: isSel ? const Color(0xFF059669) : const Color(0xFFECFDF5),
                        visualDensity: VisualDensity.compact,
                        onPressed: () {
                          setSheetState(() {
                            subjectCtrl.text = sub;
                          });
                        },
                      );
                    }).toList(),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: bookCtrl,
                    decoration: InputDecoration(
                      labelText: 'বইয়ের নাম (ঐচ্ছিক)',
                      hintText: 'যেমন: সাহিত্যপাঠ',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        flex: 3,
                        child: TextField(
                          controller: chapterCtrl,
                          decoration: InputDecoration(
                            labelText: 'অধ্যায় (Chapter)',
                            hintText: 'যেমন: অধ্যায় ৪ (বিলাসী)',
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        flex: 2,
                        child: TextField(
                          controller: pageCtrl,
                          decoration: InputDecoration(
                            labelText: 'পৃষ্ঠা নম্বর (Page)',
                            hintText: 'যেমন: ১২-১৬',
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: titleCtrl,
                    decoration: InputDecoration(
                      labelText: 'হোমওয়ার্ক / পড়ার শিরোনাম *',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: descCtrl,
                    maxLines: 3,
                    decoration: InputDecoration(
                      labelText: 'বিস্তারিত পড়া ও নির্দেশনা *',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: () async {
                            final picked = await showDatePicker(
                              context: ctx,
                              initialDate: assignedDate,
                              firstDate: DateTime(2024),
                              lastDate: DateTime(2030),
                            );
                            if (picked != null) {
                              setSheetState(() {
                                assignedDate = picked;
                                if (dueDate.isBefore(picked)) {
                                  dueDate = picked.add(const Duration(days: 1));
                                }
                              });
                            }
                          },
                          icon: const Icon(Icons.event_note, size: 16),
                          label: Text(
                            'পড়ার তারিখ:\n${_fmtDate(assignedDate)}',
                            style: const TextStyle(fontSize: 11),
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: () async {
                            final picked = await showDatePicker(
                              context: ctx,
                              initialDate: dueDate,
                              firstDate: DateTime(2024),
                              lastDate: DateTime(2030),
                            );
                            if (picked != null) {
                              setSheetState(() => dueDate = picked);
                            }
                          },
                          icon: const Icon(Icons.calendar_today, size: 16),
                          label: Text(
                            'জমার শেষ:\n${_fmtDate(dueDate)}',
                            style: const TextStyle(fontSize: 11),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: marksCtrl,
                    keyboardType: TextInputType.number,
                    decoration: InputDecoration(
                      labelText: 'মোট নম্বর',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 16),
                  SizedBox(
                    height: 46,
                    child: ElevatedButton(
                      style: ElevatedButton.styleFrom(
                        backgroundColor: const Color(0xFF059669),
                        foregroundColor: Colors.white,
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                      onPressed: submitting
                          ? null
                          : () async {
                              if (subjectCtrl.text.trim().isEmpty ||
                                  titleCtrl.text.trim().isEmpty ||
                                  descCtrl.text.trim().isEmpty) {
                                ScaffoldMessenger.of(context).showSnackBar(
                                  const SnackBar(
                                    content: Text('বিষয়, শিরোনাম এবং বিস্তারিত পূরণ করুন।'),
                                    backgroundColor: Colors.red,
                                  ),
                                );
                                return;
                              }

                              setSheetState(() => submitting = true);
                              final ApiResult<HomeworkModel> res;
                              if (existing != null) {
                                res = await TeacherApiService.updateHomework(
                                  homeworkId: existing.id,
                                  subject: subjectCtrl.text.trim(),
                                  bookName: bookCtrl.text.trim(),
                                  chapterName: chapterCtrl.text.trim(),
                                  pageNumber: pageCtrl.text.trim(),
                                  title: titleCtrl.text.trim(),
                                  description: descCtrl.text.trim(),
                                  assignedDate: _fmtDate(assignedDate),
                                  dueDate: _fmtDate(dueDate),
                                  totalMarks: int.tryParse(marksCtrl.text.trim()) ?? 100,
                                );
                              } else {
                                res = await TeacherApiService.submitHomework(
                                  academicClassId: selectedClassId,
                                  sectionId: selectedSectionId,
                                  subject: subjectCtrl.text.trim(),
                                  bookName: bookCtrl.text.trim(),
                                  chapterName: chapterCtrl.text.trim(),
                                  pageNumber: pageCtrl.text.trim(),
                                  title: titleCtrl.text.trim(),
                                  description: descCtrl.text.trim(),
                                  assignedDate: _fmtDate(assignedDate),
                                  dueDate: _fmtDate(dueDate),
                                  totalMarks: int.tryParse(marksCtrl.text.trim()) ?? 100,
                                );
                              }

                              if (!ctx.mounted) return;
                              setSheetState(() => submitting = false);

                              if (res.success) {
                                Navigator.of(ctx).pop();
                                _loadCurrentSection();
                                widget.onDataChanged();
                              }

                              if (!mounted) return;
                              ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(
                                  content: Text(res.message),
                                  backgroundColor:
                                      res.success ? const Color(0xFF059669) : Colors.red,
                                ),
                              );
                            },
                      child: submitting
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                            )
                          : Text(
                              existing != null ? 'পরিবর্তন সংরক্ষণ করুন' : 'হোমওয়ার্ক প্রকাশ করুন',
                              style: const TextStyle(fontWeight: FontWeight.bold),
                            ),
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Class Reports, Homework & Routine', 'ক্লাস রিপোর্ট, হোমওয়ার্ক ও রুটিন'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
        ),
        actions: [
          if (_section != 'routine')
            DropdownButtonHideUnderline(
              child: DropdownButton<int>(
                value: _selectedYear,
                items: [
                  for (int y = DateTime.now().year - 2; y <= DateTime.now().year + 1; y++)
                    DropdownMenuItem(value: y, child: Text('$y')),
                ],
                onChanged: (y) {
                  if (y != null) {
                    setState(() => _selectedYear = y);
                    _loadCurrentSection();
                  }
                },
              ),
            ),
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _loadCurrentSection,
          ),
        ],
      ),
      floatingActionButton: _section == 'routine'
          ? null
          : FloatingActionButton.extended(
              backgroundColor: const Color(0xFF059669),
              foregroundColor: Colors.white,
              onPressed: _section == 'reports'
                  ? () => _openClassReportModal()
                  : () => _openHomeworkModal(),
              icon: const Icon(Icons.add),
              label: Text(_section == 'reports'
                  ? TeacherLanguage.t('Report / Plan', 'রিপোর্ট / পরিকল্পনা')
                  : TeacherLanguage.t('New Homework', 'নতুন হোমওয়ার্ক')),
            ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 960),
          child: Column(
            children: [
              Container(
                color: Colors.white,
                padding: const EdgeInsets.all(12),
                child: Column(
                  children: [
                    SegmentedButton<String>(
                      segments: [
                        ButtonSegment(value: 'reports', label: Text(TeacherLanguage.t('Class Report', 'ক্লাস রিপোর্ট'))),
                        ButtonSegment(value: 'homework', label: Text(TeacherLanguage.t('Homework', 'হোমওয়ার্ক'))),
                        ButtonSegment(value: 'routine', label: Text(TeacherLanguage.t('Routine', 'রুটিন'))),
                      ],
                      selected: {_section},
                      onSelectionChanged: (set) {
                        setState(() => _section = set.first);
                        _loadCurrentSection();
                      },
                    ),
                    if (_section != 'routine') ...[
                      const SizedBox(height: 10),
                      // Class + Section + Month Filters
                      Row(
                        children: [
                          Expanded(
                            child: DropdownButtonFormField<int?>(
                              value: _selectedClassId,
                              isExpanded: true,
                              decoration: InputDecoration(
                                labelText: 'শ্রেণি ফিল্টার',
                                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                contentPadding:
                                    const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                              ),
                              items: [
                                const DropdownMenuItem<int?>(value: null, child: Text('সকল শ্রেণি')),
                                ...widget.classes.map(
                                  (c) => DropdownMenuItem<int?>(value: c.id, child: Text(c.name)),
                                ),
                              ],
                              onChanged: (v) {
                                setState(() {
                                  _selectedClassId = v;
                                  _selectedSectionId = null;
                                });
                                _loadCurrentSection();
                              },
                            ),
                          ),
                          if ((_selectedFilterClass?.sections ?? const []).isNotEmpty) ...[
                            const SizedBox(width: 8),
                            Expanded(
                              child: DropdownButtonFormField<int?>(
                                value: _selectedSectionId,
                                isExpanded: true,
                                decoration: InputDecoration(
                                  labelText: 'শাখা ফিল্টার',
                                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                  contentPadding:
                                      const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                ),
                                items: [
                                  const DropdownMenuItem<int?>(value: null, child: Text('সকল শাখা')),
                                  ...(_selectedFilterClass?.sections ?? const <SectionModel>[]).map(
                                    (s) => DropdownMenuItem<int?>(value: s.id, child: Text(s.name)),
                                  ),
                                ],
                                onChanged: (v) {
                                  setState(() => _selectedSectionId = v);
                                },
                              ),
                            ),
                          ],
                          const SizedBox(width: 8),
                          Expanded(
                            child: DropdownButtonFormField<int?>(
                              value: _selectedMonth,
                              isExpanded: true,
                              decoration: InputDecoration(
                                labelText: 'মাস ফিল্টার',
                                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                contentPadding:
                                    const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                              ),
                              items: [
                                const DropdownMenuItem<int?>(
                                    value: null, child: Text('সকল মাস (১২ মাস)')),
                                for (int m = 1; m <= 12; m++)
                                  DropdownMenuItem<int?>(
                                    value: m,
                                    child: Text(_months[m - 1]),
                                  ),
                              ],
                              onChanged: (v) {
                                setState(() => _selectedMonth = v);
                                _loadCurrentSection();
                              },
                            ),
                          ),
                        ],
                      ),
                    ] else ...[
                      const SizedBox(height: 10),
                      SizedBox(
                        height: 36,
                        child: ListView(
                          scrollDirection: Axis.horizontal,
                          children: _days.map((d) {
                            final selected = _selectedDay == d.$1;
                            return Padding(
                              padding: const EdgeInsets.only(right: 6),
                              child: ChoiceChip(
                                label: Text(d.$2, style: const TextStyle(fontSize: 12)),
                                selected: selected,
                                onSelected: (_) {
                                  setState(() => _selectedDay = d.$1);
                                  _loadCurrentSection();
                                },
                              ),
                            );
                          }).toList(),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              const Divider(height: 1),
              Expanded(
                child: _loading
                    ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
                    : _error != null
                        ? Center(child: Text(_error!))
                        : _buildBodyList(),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildBodyList() {
    if (_section == 'reports') {
      final filteredReports = _reports.where((r) {
        if (_selectedSectionId != null && r.sectionId != _selectedSectionId) {
          return false;
        }
        if (_reportPlanFilter == 'today' && r.timelineStatus != 'today') {
          return false;
        }
        if (_reportPlanFilter == 'has_next_plan' &&
            (r.nextClassPlan == null || r.nextClassPlan!.trim().isEmpty)) {
          return false;
        }
        if (_reportPlanFilter == 'cancelled' && r.planType != 'cancelled' && r.classConducted) {
          return false;
        }
        return true;
      }).toList();

      return Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 4),
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  ChoiceChip(
                    label: Text('সব (${_reports.length})', style: const TextStyle(fontSize: 12)),
                    selected: _reportPlanFilter == 'all',
                    onSelected: (_) => setState(() => _reportPlanFilter = 'all'),
                  ),
                  const SizedBox(width: 6),
                  ChoiceChip(
                    label: const Text('আজকের ক্লাস রিপোর্ট', style: TextStyle(fontSize: 12)),
                    selected: _reportPlanFilter == 'today',
                    onSelected: (_) => setState(() => _reportPlanFilter = 'today'),
                  ),
                  const SizedBox(width: 6),
                  ChoiceChip(
                    label: const Text('পরবর্তী ক্লাসের পরিকল্পনা', style: TextStyle(fontSize: 12)),
                    selected: _reportPlanFilter == 'has_next_plan',
                    onSelected: (_) => setState(() => _reportPlanFilter = 'has_next_plan'),
                  ),
                  const SizedBox(width: 6),
                  ChoiceChip(
                    label: const Text('ক্লাস বাতিল', style: TextStyle(fontSize: 12)),
                    selected: _reportPlanFilter == 'cancelled',
                    onSelected: (_) => setState(() => _reportPlanFilter = 'cancelled'),
                  ),
                ],
              ),
            ),
          ),
          Expanded(
            child: filteredReports.isEmpty
                ? const Center(
                    child: Text(
                      'নির্বাচিত ফিল্টারে কোনো ক্লাস রিপোর্ট বা পরিকল্পনা পাওয়া যায়নি।',
                      style: TextStyle(color: Color(0xFF64748B)),
                    ),
                  )
                : ListView.builder(
                    padding: const EdgeInsets.fromLTRB(16, 10, 16, 84),
                    itemCount: filteredReports.length,
                    itemBuilder: (context, index) {
                      final r = filteredReports[index];
          final isPlanned = r.planType == 'planned' || r.timelineStatus == 'upcoming';
          final isCancelled = r.planType == 'cancelled' || !r.classConducted;
          final badgeColor = isCancelled
              ? const Color(0xFFDC2626)
              : isPlanned
                  ? const Color(0xFF2563EB)
                  : const Color(0xFF059669);
          final badgeText = isCancelled
              ? 'ক্লাস বাতিল'
              : isPlanned
                  ? 'ভবিষ্যৎ পরিকল্পনা'
                  : 'ক্লাস সম্পন্ন';

          return Card(
            margin: const EdgeInsets.only(bottom: 10),
            child: Padding(
              padding: const EdgeInsets.all(14),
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
                          badgeText,
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.bold,
                            color: badgeColor,
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Text(
                        '${r.date} • পিরিয়ড ${r.periodNumber}',
                        style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                      ),
                      const Spacer(),
                      if (r.canEdit)
                        TextButton.icon(
                          style: TextButton.styleFrom(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                            minimumSize: Size.zero,
                            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                          ),
                          onPressed: () => _openClassReportModal(existing: r),
                          icon: const Icon(Icons.edit_outlined, size: 15, color: Color(0xFF059669)),
                          label: const Text(
                            'সম্পাদনা',
                            style: TextStyle(fontSize: 11, color: Color(0xFF059669)),
                          ),
                        )
                      else
                        const Icon(Icons.lock_outline, size: 15, color: Color(0xFF94A3B8)),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Text(
                    '${r.subjectName} — ${r.className}${r.sectionName != null ? ' (${r.sectionName})' : ''}',
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                  ),
                  const SizedBox(height: 3),
                  Text(
                    'দায়িত্বপ্রাপ্ত শিক্ষক: ${r.teacherName}',
                    style: const TextStyle(fontSize: 11, color: Color(0xFF475569)),
                  ),
                  if (!isCancelled && r.topicsCovered != null && r.topicsCovered!.isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Text('পাঠ: ${r.topicsCovered}', style: const TextStyle(fontSize: 13)),
                  ],
                  if ((r.bookName != null && r.bookName!.isNotEmpty) ||
                      (r.chapterName != null && r.chapterName!.isNotEmpty) ||
                      (r.pageNumber != null && r.pageNumber!.isNotEmpty)) ...[
                    const SizedBox(height: 6),
                    Wrap(
                      spacing: 6,
                      runSpacing: 4,
                      children: [
                        if (r.bookName != null && r.bookName!.isNotEmpty)
                          Chip(
                            label: Text('বই: ${r.bookName}', style: const TextStyle(fontSize: 11)),
                            visualDensity: VisualDensity.compact,
                            backgroundColor: const Color(0xFFF1F5F9),
                          ),
                        if (r.chapterName != null && r.chapterName!.isNotEmpty)
                          Chip(
                            label: Text('অধ্যায়: ${r.chapterName}', style: const TextStyle(fontSize: 11)),
                            visualDensity: VisualDensity.compact,
                            backgroundColor: const Color(0xFFEEF2FF),
                          ),
                        if (r.pageNumber != null && r.pageNumber!.isNotEmpty)
                          Chip(
                            label: Text('পৃষ্ঠা: ${r.pageNumber}', style: const TextStyle(fontSize: 11)),
                            visualDensity: VisualDensity.compact,
                            backgroundColor: const Color(0xFFFEF3C7),
                          ),
                      ],
                    ),
                  ],
                  if (!isCancelled &&
                      r.homeworkAssigned != null &&
                      r.homeworkAssigned!.isNotEmpty) ...[
                    const SizedBox(height: 4),
                    Text(
                      'হোমওয়ার্ক: ${r.homeworkAssigned}',
                      style: const TextStyle(fontSize: 12, color: Color(0xFF059669)),
                    ),
                  ],
                  if (r.nextClassPlan != null && r.nextClassPlan!.isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Container(
                      padding: const EdgeInsets.all(8),
                      decoration: BoxDecoration(
                        color: const Color(0xFFEFF6FF),
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Icon(Icons.next_plan_outlined, size: 16, color: Color(0xFF2563EB)),
                          const SizedBox(width: 6),
                          Expanded(
                            child: Text(
                              'পরবর্তী পরিকল্পনা${r.nextClassDate != null ? ' (${r.nextClassDate})' : ''}: ${r.nextClassPlan}',
                              style: const TextStyle(fontSize: 12, color: Color(0xFF1E40AF)),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                  if (isCancelled &&
                      r.cancellationReason != null &&
                      r.cancellationReason!.isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Text(
                      'বাতিলের কারণ: ${r.cancellationReason}',
                      style: const TextStyle(fontSize: 13, color: Color(0xFF991B1B)),
                    ),
                  ],
                ],
              ),
            ),
          );
        },
      ),
          ),
        ],
      );
    }

    if (_section == 'homework') {
      final subjects = ['সব', ..._homeworks.map((h) => h.subject).where((s) => s.isNotEmpty).toSet()];
      final totalSubmissions = _homeworks.fold<int>(0, (s, h) => s + h.submissionsCount);
      final totalGraded = _homeworks.fold<int>(0, (s, h) => s + h.gradedCount);
      final totalPendingCheck = (totalSubmissions - totalGraded).clamp(0, 999999);

      final filteredHomeworks = _homeworks.where((hw) {
        if (_selectedSectionId != null && hw.sectionId != _selectedSectionId) {
          return false;
        }
        if (_selectedSubjectFilter != 'সব' && hw.subject != _selectedSubjectFilter) {
          return false;
        }
        if (_homeworkStatusFilter == 'today' && hw.timelineStatus != 'today') {
          return false;
        }
        if (_homeworkStatusFilter == 'pending_check' &&
            hw.submissionsCount <= hw.gradedCount) {
          return false;
        }
        if (_homeworkStatusFilter == 'checked' &&
            (hw.submissionsCount == 0 || hw.gradedCount < hw.submissionsCount)) {
          return false;
        }
        return true;
      }).toList();

      return Column(
        children: [
          // Assignment Manager Summary Banner
          Container(
            margin: const EdgeInsets.fromLTRB(16, 10, 16, 6),
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            decoration: BoxDecoration(
              color: const Color(0xFFECFDF5),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: const Color(0xFFA7F3D0)),
            ),
            child: Row(
              children: [
                _MiniMetric('মোট পড়া', '${_homeworks.length}', const Color(0xFF065F46)),
                _MiniMetric('জমা', '$totalSubmissions', const Color(0xFF2563EB)),
                _MiniMetric('যাচাইকৃত', '$totalGraded', const Color(0xFF059669)),
                _MiniMetric('যাচাই বাকি', '$totalPendingCheck', const Color(0xFFD97706)),
              ],
            ),
          ),
          // Status & Subject-wise filters
          SizedBox(
            height: 36,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              children: [
                for (final st in const [
                  ('all', 'সব'),
                  ('today', 'আজকের পড়া'),
                  ('pending_check', 'যাচাই বাকি'),
                  ('checked', 'যাচাই সম্পন্ন'),
                ])
                  Padding(
                    padding: const EdgeInsets.only(right: 6),
                    child: ChoiceChip(
                      label: Text(st.$2, style: const TextStyle(fontSize: 11)),
                      selected: _homeworkStatusFilter == st.$1,
                      onSelected: (_) => setState(() => _homeworkStatusFilter = st.$1),
                    ),
                  ),
              ],
            ),
          ),
          if (subjects.length > 1) ...[
            const SizedBox(height: 6),
            SizedBox(
              height: 34,
              child: ListView(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 16),
                children: subjects.map((sub) {
                  final sel = _selectedSubjectFilter == sub;
                  return Padding(
                    padding: const EdgeInsets.only(right: 6),
                    child: FilterChip(
                      label: Text(sub, style: const TextStyle(fontSize: 11)),
                      selected: sel,
                      selectedColor: const Color(0xFFDBEAFE),
                      onSelected: (_) => setState(() => _selectedSubjectFilter = sub),
                    ),
                  );
                }).toList(),
              ),
            ),
          ],
          Expanded(
            child: filteredHomeworks.isEmpty
                ? const Center(
                    child: Text(
                      'নির্বাচিত ফিল্টারে কোনো হোমওয়ার্ক বা অ্যাসাইনমেন্ট পাওয়া যায়নি।',
                      style: TextStyle(color: Color(0xFF64748B)),
                    ),
                  )
                : ListView.builder(
                    padding: const EdgeInsets.fromLTRB(16, 10, 16, 84),
                    itemCount: filteredHomeworks.length,
                    itemBuilder: (context, index) {
                      final hw = filteredHomeworks[index];
          final timelineLabel = hw.timelineStatus == 'upcoming'
              ? 'ভবিষ্যৎ পড়া'
              : hw.timelineStatus == 'past'
                  ? 'অতীত পড়া'
                  : 'আজকের পড়া';
          final timelineColor = hw.timelineStatus == 'upcoming'
              ? const Color(0xFF2563EB)
              : hw.timelineStatus == 'past'
                  ? const Color(0xFF64748B)
                  : const Color(0xFF059669);

          return Card(
            margin: const EdgeInsets.only(bottom: 10),
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: const Color(0xFFECFDF5),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          hw.subject,
                          style: const TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.bold,
                            color: Color(0xFF059669),
                          ),
                        ),
                      ),
                      const SizedBox(width: 6),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
                        decoration: BoxDecoration(
                          color: timelineColor.withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          timelineLabel,
                          style: TextStyle(
                            fontSize: 10,
                            fontWeight: FontWeight.bold,
                            color: timelineColor,
                          ),
                        ),
                      ),
                      const Spacer(),
                      if (hw.canEdit)
                        TextButton.icon(
                          style: TextButton.styleFrom(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                            minimumSize: Size.zero,
                            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                          ),
                          onPressed: () => _openHomeworkModal(existing: hw),
                          icon: const Icon(Icons.edit_outlined, size: 15, color: Color(0xFF059669)),
                          label: const Text(
                            'সম্পাদনা',
                            style: TextStyle(fontSize: 11, color: Color(0xFF059669)),
                          ),
                        )
                      else
                        const Icon(Icons.lock_outline, size: 15, color: Color(0xFF94A3B8)),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Text(
                    hw.title,
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    'শিক্ষক: ${hw.teacherName} • ${hw.className}${hw.sectionName != null ? ' (${hw.sectionName})' : ''} • নম্বর: ${hw.totalMarks}',
                    style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                  ),
                  const SizedBox(height: 6),
                  Row(
                    children: [
                      const Icon(Icons.event_note, size: 14, color: Color(0xFF059669)),
                      const SizedBox(width: 4),
                      Text(
                        'পড়ার তারিখ: ${hw.assignedDate}',
                        style: const TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: Color(0xFF059669),
                        ),
                      ),
                      const SizedBox(width: 14),
                      const Icon(Icons.schedule, size: 14, color: Color(0xFFD97706)),
                      const SizedBox(width: 4),
                      Text(
                        'জমা: ${hw.dueDate}',
                        style: const TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: Color(0xFFD97706),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  if ((hw.bookName != null && hw.bookName!.isNotEmpty) ||
                      (hw.chapterName != null && hw.chapterName!.isNotEmpty) ||
                      (hw.pageNumber != null && hw.pageNumber!.isNotEmpty)) ...[
                    Wrap(
                      spacing: 6,
                      runSpacing: 4,
                      children: [
                        if (hw.bookName != null && hw.bookName!.isNotEmpty)
                          Chip(
                            label: Text('বই: ${hw.bookName}', style: const TextStyle(fontSize: 11)),
                            visualDensity: VisualDensity.compact,
                            backgroundColor: const Color(0xFFF1F5F9),
                          ),
                        if (hw.chapterName != null && hw.chapterName!.isNotEmpty)
                          Chip(
                            label: Text('অধ্যায়: ${hw.chapterName}', style: const TextStyle(fontSize: 11)),
                            visualDensity: VisualDensity.compact,
                            backgroundColor: const Color(0xFFEEF2FF),
                          ),
                        if (hw.pageNumber != null && hw.pageNumber!.isNotEmpty)
                          Chip(
                            label: Text('পৃষ্ঠা: ${hw.pageNumber}', style: const TextStyle(fontSize: 11)),
                            visualDensity: VisualDensity.compact,
                            backgroundColor: const Color(0xFFFEF3C7),
                          ),
                      ],
                    ),
                    const SizedBox(height: 6),
                  ],
                  Text(
                    hw.description,
                    style: const TextStyle(fontSize: 13, color: Color(0xFF334155)),
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                        decoration: BoxDecoration(
                          color: const Color(0xFFF1F5F9),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          'জমা: ${hw.submissionsCount} • যাচাই: ${hw.gradedCount}',
                          style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: Color(0xFF475569)),
                        ),
                      ),
                      const Spacer(),
                      OutlinedButton.icon(
                        onPressed: () => _openSubmissionsModal(hw),
                        style: OutlinedButton.styleFrom(
                          foregroundColor: const Color(0xFF2563EB),
                          side: const BorderSide(color: Color(0xFFBFDBFE)),
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                          minimumSize: Size.zero,
                          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                        ),
                        icon: const Icon(Icons.fact_check_outlined, size: 15),
                        label: const Text(
                          'জমা দেখুন ও যাচাই',
                          style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          );
        },
      ),
          ),
        ],
      );
    }

    if (_routines.isEmpty) {
      return const Center(
        child: Text(
          'নির্বাচিত দিনের জন্য কোনো রুটিন পাওয়া যায়নি।',
          style: TextStyle(color: Color(0xFF64748B)),
        ),
      );
    }

    return ListView.builder(
      padding: const EdgeInsets.all(16),
      itemCount: _routines.length,
      itemBuilder: (context, index) {
        final rt = _routines[index];
        return Card(
          margin: const EdgeInsets.only(bottom: 8),
          child: ListTile(
            leading: Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
              decoration: BoxDecoration(
                color: rt.isBreak ? const Color(0xFFFEF3C7) : const Color(0xFFECFDF5),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Text(
                'P${rt.periodNumber}',
                style: TextStyle(
                  fontWeight: FontWeight.bold,
                  color: rt.isBreak ? const Color(0xFFB45309) : const Color(0xFF059669),
                ),
              ),
            ),
            title: Text(
              rt.subject,
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
            ),
            subtitle: Text(
              '${rt.day} • ${rt.className}${rt.sectionName.isNotEmpty ? ' (${rt.sectionName})' : ''}${rt.room != null && rt.room!.isNotEmpty ? ' • ${rt.room}' : ''}',
              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
            ),
            trailing: Text(
              '${rt.startTime}\n${rt.endTime}',
              textAlign: TextAlign.right,
              style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600),
            ),
          ),
        );
      },
    );
  }

  void _openSubmissionsModal(HomeworkModel hw) {
    List<HomeworkSubmissionModel> submissions = [];
    bool loading = true;
    String? error;
    bool initialized = false;

    Future<void> loadSubmissions(StateSetter setSheetState) async {
      setSheetState(() {
        loading = true;
        error = null;
      });
      final res = await TeacherApiService.getHomeworkSubmissions(hw.id);
      if (!mounted) return;
      setSheetState(() {
        loading = false;
        if (res.success && res.data != null) {
          submissions = res.data!;
        } else {
          error = res.message;
        }
      });
    }

    void openGradeDialog(HomeworkSubmissionModel sub, StateSetter refreshSheet) {
      final marksCtrl = TextEditingController(
        text: sub.marksObtained != null ? '${sub.marksObtained}' : '',
      );
      final feedbackCtrl = TextEditingController(text: sub.teacherFeedback ?? '');
      bool saving = false;

      showDialog<void>(
        context: context,
        builder: (dCtx) => StatefulBuilder(
          builder: (dCtx, setDialogState) => AlertDialog(
            title: Text(
              'মূল্যায়ন: ${sub.studentName}',
              style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
            ),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (sub.answerText != null && sub.answerText!.isNotEmpty) ...[
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFF8FAFC),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: Text(
                        sub.answerText!,
                        style: const TextStyle(fontSize: 12, color: Color(0xFF334155)),
                      ),
                    ),
                    const SizedBox(height: 10),
                  ],
                  TextField(
                    controller: marksCtrl,
                    keyboardType: TextInputType.number,
                    decoration: InputDecoration(
                      labelText: 'প্রাপ্ত নম্বর (সর্বোচ্চ ${hw.totalMarks})',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: feedbackCtrl,
                    maxLines: 3,
                    decoration: InputDecoration(
                      labelText: 'শিক্ষকের মন্তব্য (Feedback)',
                      hintText: 'চমৎকার হয়েছে / আরও অনুশীলন প্রয়োজন...',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                    ),
                  ),
                  const SizedBox(height: 8),
                  Wrap(
                    spacing: 6,
                    runSpacing: 6,
                    children: _feedbackTemplates.map((tpl) {
                      return ActionChip(
                        label: Text(tpl, style: const TextStyle(fontSize: 11)),
                        visualDensity: VisualDensity.compact,
                        backgroundColor: const Color(0xFFECFDF5),
                        onPressed: () {
                          setDialogState(() {
                            feedbackCtrl.text = tpl;
                          });
                        },
                      );
                    }).toList(),
                  ),
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: saving ? null : () => Navigator.of(dCtx).pop(),
                child: const Text('বাতিল'),
              ),
              ElevatedButton(
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFF059669),
                  foregroundColor: Colors.white,
                ),
                onPressed: saving
                    ? null
                    : () async {
                        setDialogState(() => saving = true);
                        final marks = int.tryParse(marksCtrl.text.trim());
                        final res = await TeacherApiService.gradeHomeworkSubmission(
                          submissionId: sub.id,
                          marksObtained: marks,
                          teacherFeedback: feedbackCtrl.text.trim(),
                          status: marks != null ? 'graded' : 'checked',
                        );
                        if (!dCtx.mounted) return;
                        setDialogState(() => saving = false);
                        if (res.success) {
                          Navigator.of(dCtx).pop();
                          await loadSubmissions(refreshSheet);
                          _loadCurrentSection();
                        }
                        if (!mounted) return;
                        ScaffoldMessenger.of(context).showSnackBar(
                          SnackBar(
                            content: Text(res.message),
                            backgroundColor: res.success ? const Color(0xFF059669) : Colors.red,
                          ),
                        );
                      },
                child: saving
                    ? const SizedBox(
                        width: 16,
                        height: 16,
                        child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                      )
                    : const Text('সংরক্ষণ করুন'),
              ),
            ],
          ),
        ),
      );
    }

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) {
        String subFilter = 'all'; // 'all', 'pending', 'checked'
        return StatefulBuilder(
        builder: (ctx, setSheetState) {
          if (!initialized) {
            initialized = true;
            loadSubmissions(setSheetState);
          }
          final visibleSubmissions = submissions.where((sub) {
            final isGraded = sub.status == 'graded' || sub.status == 'checked';
            if (subFilter == 'pending') return !isGraded;
            if (subFilter == 'checked') return isGraded;
            return true;
          }).toList();

          return DraggableScrollableSheet(
            expand: false,
            initialChildSize: 0.78,
            maxChildSize: 0.92,
            builder: (_, scrollCtrl) => Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'জমাকৃত অ্যাসাইনমেন্ট (${submissions.length})',
                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                            ),
                            Text(
                              '${hw.subject} • ${hw.title}',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                            ),
                          ],
                        ),
                      ),
                      IconButton(
                        icon: const Icon(Icons.close),
                        onPressed: () => Navigator.of(ctx).pop(),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  Row(
                    children: [
                      for (final opt in const [
                        ('all', 'সব'),
                        ('pending', 'অপেক্ষমাণ'),
                        ('checked', 'যাচাইকৃত'),
                      ])
                        Padding(
                          padding: const EdgeInsets.only(right: 6),
                          child: ChoiceChip(
                            label: Text(opt.$2, style: const TextStyle(fontSize: 11)),
                            selected: subFilter == opt.$1,
                            onSelected: (_) => setSheetState(() => subFilter = opt.$1),
                          ),
                        ),
                    ],
                  ),
                  const Divider(),
                  Expanded(
                    child: loading
                        ? const Center(child: CircularProgressIndicator())
                        : error != null
                            ? Center(child: Text(error!, style: const TextStyle(color: Colors.red)))
                            : visibleSubmissions.isEmpty
                                ? const Center(
                                    child: Text(
                                      'নির্বাচিত অবস্থায় কোনো জমাকৃত অ্যাসাইনমেন্ট নেই।',
                                      style: TextStyle(color: Color(0xFF64748B)),
                                    ),
                                  )
                                : ListView.builder(
                                    controller: scrollCtrl,
                                    itemCount: visibleSubmissions.length,
                                    itemBuilder: (_, i) {
                                      final sub = visibleSubmissions[i];
                                      final isGraded = sub.status == 'graded' || sub.status == 'checked';
                                      return Card(
                                        margin: const EdgeInsets.only(bottom: 10),
                                        child: Padding(
                                          padding: const EdgeInsets.all(12),
                                          child: Column(
                                            crossAxisAlignment: CrossAxisAlignment.start,
                                            children: [
                                              Row(
                                                children: [
                                                  Expanded(
                                                    child: Text(
                                                      '${sub.studentName}${sub.rollNumber != null ? ' (রোল: ${sub.rollNumber})' : ''}',
                                                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                                    ),
                                                  ),
                                                  Container(
                                                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                                    decoration: BoxDecoration(
                                                      color: isGraded
                                                          ? const Color(0xFFECFDF5)
                                                          : const Color(0xFFFEF3C7),
                                                      borderRadius: BorderRadius.circular(8),
                                                    ),
                                                    child: Text(
                                                      sub.marksObtained != null
                                                          ? '${sub.marksObtained}/${sub.totalMarks}'
                                                          : (isGraded ? 'যাচাইকৃত' : 'অপেক্ষমাণ'),
                                                      style: TextStyle(
                                                        fontSize: 11,
                                                        fontWeight: FontWeight.bold,
                                                        color: isGraded
                                                            ? const Color(0xFF059669)
                                                            : const Color(0xFFB45309),
                                                      ),
                                                    ),
                                                  ),
                                                ],
                                              ),
                                              if (sub.answerText != null && sub.answerText!.isNotEmpty) ...[
                                                const SizedBox(height: 6),
                                                Text(
                                                  sub.answerText!,
                                                  style: const TextStyle(fontSize: 12, color: Color(0xFF334155)),
                                                ),
                                              ],
                                              if (sub.attachmentName != null && sub.attachmentName!.isNotEmpty) ...[
                                                const SizedBox(height: 6),
                                                Row(
                                                  children: [
                                                    Icon(
                                                      sub.attachmentType == 'pdf'
                                                          ? Icons.picture_as_pdf_outlined
                                                          : Icons.image_outlined,
                                                      size: 15,
                                                      color: const Color(0xFF2563EB),
                                                    ),
                                                    const SizedBox(width: 4),
                                                    Expanded(
                                                      child: Text(
                                                        sub.attachmentName!,
                                                        maxLines: 1,
                                                        overflow: TextOverflow.ellipsis,
                                                        style: const TextStyle(
                                                          fontSize: 11,
                                                          color: Color(0xFF2563EB),
                                                          fontWeight: FontWeight.w600,
                                                        ),
                                                      ),
                                                    ),
                                                  ],
                                                ),
                                              ],
                                              if (sub.teacherFeedback != null && sub.teacherFeedback!.isNotEmpty) ...[
                                                const SizedBox(height: 6),
                                                Text(
                                                  'মন্তব্য: ${sub.teacherFeedback!}',
                                                  style: const TextStyle(
                                                    fontSize: 12,
                                                    color: Color(0xFF059669),
                                                    fontWeight: FontWeight.w600,
                                                  ),
                                                ),
                                              ],
                                              const SizedBox(height: 8),
                                              Row(
                                                mainAxisAlignment: MainAxisAlignment.end,
                                                children: [
                                                  if (!isGraded)
                                                    TextButton.icon(
                                                      onPressed: () async {
                                                        final res = await TeacherApiService.gradeHomeworkSubmission(
                                                          submissionId: sub.id,
                                                          teacherFeedback: 'যাচাই সম্পন্ন হয়েছে',
                                                          status: 'checked',
                                                        );
                                                        if (res.success) {
                                                          await loadSubmissions(setSheetState);
                                                          _loadCurrentSection();
                                                        }
                                                      },
                                                      icon: const Icon(Icons.check_circle_outline, size: 16, color: Color(0xFF059669)),
                                                      label: const Text('যাচাইকৃত', style: TextStyle(color: Color(0xFF059669))),
                                                    ),
                                                  TextButton.icon(
                                                    onPressed: () => openGradeDialog(sub, setSheetState),
                                                    icon: const Icon(Icons.rate_review_outlined, size: 16),
                                                    label: Text(isGraded ? 'মূল্যায়ন সম্পাদনা' : 'মন্তব্য ও নম্বর দিন'),
                                                  ),
                                                ],
                                              ),
                                            ],
                                          ),
                                        ),
                                      );
                                    },
                                  ),
                  ),
                ],
              ),
            ),
          );
        },
      );
      },
    );
  }
}

class _MiniMetric extends StatelessWidget {
  final String label;
  final String value;
  final Color color;

  const _MiniMetric(this.label, this.value, this.color);

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Column(
        children: [
          Text(
            value,
            style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: color),
          ),
          Text(
            label,
            style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w600, color: Color(0xFF475569)),
          ),
        ],
      ),
    );
  }
}
