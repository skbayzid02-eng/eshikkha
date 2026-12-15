import 'package:flutter/material.dart';

import '../models/academic_models.dart';
import '../models/activity_models.dart';
import '../services/teacher_api_service.dart';

class TeacherAcademicTab extends StatefulWidget {
  final List<AcademicClassModel> classes;
  final Future<void> Function() onDataChanged;

  const TeacherAcademicTab({
    super.key,
    required this.classes,
    required this.onDataChanged,
  });

  @override
  State<TeacherAcademicTab> createState() => _TeacherAcademicTabState();
}

class _TeacherAcademicTabState extends State<TeacherAcademicTab> {
  String _section = 'reports'; // 'reports', 'homework', 'routine'
  bool _loading = true;
  String? _error;

  int _selectedYear = DateTime.now().year;
  int? _selectedMonth; // null = full year
  int? _selectedClassId; // null = all classes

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
    _loadCurrentSection();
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
    String planType = existing?.planType ?? 'completed'; // completed, planned, cancelled
    DateTime reportDate = _parseDate(existing?.date, DateTime.now());
    DateTime? nextClassDate = existing?.nextClassDate != null
        ? DateTime.tryParse(existing!.nextClassDate!)
        : null;
    bool submitting = false;

    final subjectCtrl = TextEditingController(text: existing?.subjectName ?? '');
    final topicsCtrl = TextEditingController(text: existing?.topicsCovered ?? '');
    final homeworkCtrl = TextEditingController(text: existing?.homeworkAssigned ?? '');
    final nextPlanCtrl = TextEditingController(text: existing?.nextClassPlan ?? '');
    final reasonCtrl = TextEditingController(text: existing?.cancellationReason ?? '');
    final remarksCtrl = TextEditingController(text: existing?.remarks ?? '');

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
                      ButtonSegment(value: 'completed', label: Text('সম্পন্ন')),
                      ButtonSegment(value: 'planned', label: Text('ভবিষ্যৎ পরিকল্পনা')),
                      ButtonSegment(value: 'cancelled', label: Text('বাতিল')),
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
                  if (planType != 'cancelled') ...[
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
                  ] else ...[
                    TextField(
                      controller: reasonCtrl,
                      maxLines: 2,
                      decoration: InputDecoration(
                        labelText: 'ক্লাস বাতিলের সুনির্দিষ্ট কারণ *',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                    ),
                  ],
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
                              if (planType == 'cancelled' && reasonCtrl.text.trim().isEmpty) {
                                ScaffoldMessenger.of(context).showSnackBar(
                                  const SnackBar(
                                    content: Text('ক্লাস বাতিলের কারণ লিখুন।'),
                                    backgroundColor: Colors.red,
                                  ),
                                );
                                return;
                              }

                              setSheetState(() => submitting = true);
                              final ApiResult<ClassReportModel> res;
                              if (existing != null) {
                                res = await TeacherApiService.updateClassReport(
                                  reportId: existing.id,
                                  subjectName: subjectCtrl.text.trim(),
                                  date: _fmtDate(reportDate),
                                  periodNumber: periodNumber,
                                  classConducted: planType != 'cancelled',
                                  planType: planType,
                                  topicsCovered: topicsCtrl.text.trim(),
                                  homeworkAssigned: homeworkCtrl.text.trim(),
                                  nextClassPlan: nextPlanCtrl.text.trim(),
                                  nextClassDate:
                                      nextClassDate != null ? _fmtDate(nextClassDate!) : null,
                                  cancellationReason: reasonCtrl.text.trim(),
                                  remarks: remarksCtrl.text.trim(),
                                );
                              } else {
                                res = await TeacherApiService.submitClassReport(
                                  academicClassId: selectedClassId,
                                  sectionId: selectedSectionId,
                                  subjectName: subjectCtrl.text.trim(),
                                  date: _fmtDate(reportDate),
                                  periodNumber: periodNumber,
                                  classConducted: planType != 'cancelled',
                                  planType: planType,
                                  topicsCovered: topicsCtrl.text.trim(),
                                  homeworkAssigned: homeworkCtrl.text.trim(),
                                  nextClassPlan: nextPlanCtrl.text.trim(),
                                  nextClassDate:
                                      nextClassDate != null ? _fmtDate(nextClassDate!) : null,
                                  cancellationReason: reasonCtrl.text.trim(),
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
        title: const Text(
          'ক্লাস রিপোর্ট, হোমওয়ার্ক ও রুটিন',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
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
              label: Text(_section == 'reports' ? 'রিপোর্ট / পরিকল্পনা' : 'নতুন হোমওয়ার্ক'),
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
                      segments: const [
                        ButtonSegment(value: 'reports', label: Text('ক্লাস রিপোর্ট')),
                        ButtonSegment(value: 'homework', label: Text('হোমওয়ার্ক')),
                        ButtonSegment(value: 'routine', label: Text('রুটিন')),
                      ],
                      selected: {_section},
                      onSelectionChanged: (set) {
                        setState(() => _section = set.first);
                        _loadCurrentSection();
                      },
                    ),
                    if (_section != 'routine') ...[
                      const SizedBox(height: 10),
                      // Class + Month Filters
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
                                setState(() => _selectedClassId = v);
                                _loadCurrentSection();
                              },
                            ),
                          ),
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
      if (_reports.isEmpty) {
        return const Center(
          child: Text(
            'নির্বাচিত ফিল্টারে কোনো ক্লাস রিপোর্ট বা পরিকল্পনা পাওয়া যায়নি।',
            style: TextStyle(color: Color(0xFF64748B)),
          ),
        );
      }
      return ListView.builder(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 84),
        itemCount: _reports.length,
        itemBuilder: (context, index) {
          final r = _reports[index];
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
      );
    }

    if (_section == 'homework') {
      if (_homeworks.isEmpty) {
        return const Center(
          child: Text(
            'নির্বাচিত ফিল্টারে কোনো হোমওয়ার্ক পাওয়া যায়নি।',
            style: TextStyle(color: Color(0xFF64748B)),
          ),
        );
      }
      return ListView.builder(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 84),
        itemCount: _homeworks.length,
        itemBuilder: (context, index) {
          final hw = _homeworks[index];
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
                  Text(
                    hw.description,
                    style: const TextStyle(fontSize: 13, color: Color(0xFF334155)),
                  ),
                ],
              ),
            ),
          );
        },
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
}
