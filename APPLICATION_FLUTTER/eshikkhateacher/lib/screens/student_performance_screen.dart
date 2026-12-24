import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../services/teacher_api_service.dart';
import 'guardian_communication_screen.dart';

class StudentPerformanceScreen extends StatefulWidget {
  final List<AcademicClassModel> classes;
  final int initialTab; // 0 = Student Performance, 1 = Weak Student Identification

  const StudentPerformanceScreen({
    super.key,
    required this.classes,
    this.initialTab = 0,
  });

  @override
  State<StudentPerformanceScreen> createState() => _StudentPerformanceScreenState();
}

class _StudentPerformanceScreenState extends State<StudentPerformanceScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tabController;
  int? _selectedClassId;
  int? _selectedSectionId;
  bool _loading = true;
  String? _errorMessage;
  List<_StudentPerfRow> _rows = [];
  Map<String, dynamic> _classReport = const {};

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this, initialIndex: widget.initialTab);
    _selectedClassId = widget.classes.isNotEmpty ? widget.classes.first.id : null;
    _loadPerformance();
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  AcademicClassModel? get _currentClass {
    for (final c in widget.classes) {
      if (c.id == _selectedClassId) return c;
    }
    return null;
  }

  static double? _asDouble(dynamic v) {
    if (v == null) return null;
    if (v is num) return v.toDouble();
    return double.tryParse('$v');
  }

  static String _formatPct(double? v) {
    if (v == null) return 'তথ্য নেই';
    return v == v.roundToDouble() ? '${v.round()}%' : '${v.toStringAsFixed(1)}%';
  }

  Future<void> _loadPerformance() async {
    setState(() {
      _loading = true;
      _errorMessage = null;
    });

    final res = await TeacherApiService.getStudentPerformance(
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
    );
    if (!mounted) return;

    if (!res.success || res.data == null) {
      setState(() {
        _rows = [];
        _classReport = const {};
        _errorMessage = res.message;
        _loading = false;
      });
      return;
    }

    final rawStudents = (res.data!['students'] as List? ?? const []);
    final parsed = <_StudentPerfRow>[];
    for (final raw in rawStudents) {
      if (raw is! Map) continue;
      final m = Map<String, dynamic>.from(raw);
      final student = StudentModel(
        id: m['student_id'] is int ? m['student_id'] as int : (int.tryParse('${m['id']}') ?? 0),
        name: (m['name'] ?? '').toString(),
        rollNumber: m['roll_number'] is int ? m['roll_number'] as int : (int.tryParse('${m['roll_number']}') ?? 0),
        admissionNumber: (m['admission_number'] ?? '').toString(),
        guardianName: (m['guardian_name'] ?? '').toString().trim().isEmpty
            ? null
            : (m['guardian_name'] ?? '').toString(),
        guardianPhone: (m['guardian_phone'] ?? '').toString().trim().isEmpty
            ? null
            : (m['guardian_phone'] ?? '').toString(),
      );
      final reasons = (m['weak_reasons'] as List? ?? const [])
          .map((e) => e.toString())
          .where((s) => s.isNotEmpty)
          .toList();

      parsed.add(_StudentPerfRow(
        student: student,
        className: (m['class_name'] ?? '').toString(),
        sectionName: (m['section_name'] ?? '').toString(),
        attendancePct: _asDouble(m['attendance_percentage']),
        examAvg: _asDouble(m['exam_average']),
        homeworkRate: _asDouble(m['homework_completion_rate']),
        overallScore: _asDouble(m['overall_score']),
        isWeak: m['is_weak'] == true || reasons.isNotEmpty,
        weakReasons: reasons,
      ));
    }

    final report = res.data!['class_report'] is Map
        ? Map<String, dynamic>.from(res.data!['class_report'] as Map)
        : <String, dynamic>{};

    setState(() {
      _rows = parsed;
      _classReport = report;
      _loading = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    final sections = _currentClass?.sections ?? const <SectionModel>[];
    final weakRows = _rows.where((r) => r.isWeak).toList();

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Student Performance & Weak ID', 'শিক্ষার্থীর অগ্রগতি ও দুর্বল শনাক্তকরণ'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
        ),
        actions: [
          IconButton(
            onPressed: _loadPerformance,
            icon: const Icon(Icons.refresh_rounded),
            tooltip: 'রিফ্রেশ করুন',
          ),
        ],
        bottom: TabBar(
          controller: _tabController,
          labelColor: const Color(0xFF059669),
          unselectedLabelColor: const Color(0xFF64748B),
          indicatorColor: const Color(0xFF059669),
          tabs: [
            Tab(text: '${TeacherLanguage.t('All Progress', 'সকল অগ্রগতি')} (${_rows.length})'),
            Tab(text: '${TeacherLanguage.t('Weak Students', 'দুর্বল শিক্ষার্থী')} (${weakRows.length})'),
          ],
        ),
      ),
      body: Column(
        children: [
          if (widget.classes.isNotEmpty)
            Container(
              color: Colors.white,
              padding: const EdgeInsets.all(12),
              child: Row(
                children: [
                  Expanded(
                    child: DropdownButtonFormField<int?>(
                      value: widget.classes.any((c) => c.id == _selectedClassId)
                          ? _selectedClassId
                          : null,
                      isExpanded: true,
                      decoration: InputDecoration(
                        labelText: 'শ্রেণি',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                      ),
                      items: [
                        const DropdownMenuItem<int?>(value: null, child: Text('সকল শ্রেণি')),
                        ...widget.classes.map((c) => DropdownMenuItem<int?>(value: c.id, child: Text(c.name))),
                      ],
                      onChanged: (v) {
                        setState(() {
                          _selectedClassId = v;
                          _selectedSectionId = null;
                        });
                        _loadPerformance();
                      },
                    ),
                  ),
                  if (sections.isNotEmpty) ...[
                    const SizedBox(width: 8),
                    Expanded(
                      child: DropdownButtonFormField<int?>(
                        value: sections.any((s) => s.id == _selectedSectionId)
                            ? _selectedSectionId
                            : null,
                        isExpanded: true,
                        decoration: InputDecoration(
                          labelText: 'শাখা',
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                          contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                        ),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('সকল শাখা')),
                          ...sections.map((s) => DropdownMenuItem<int?>(value: s.id, child: Text(s.name))),
                        ],
                        onChanged: (v) {
                          setState(() => _selectedSectionId = v);
                          _loadPerformance();
                        },
                      ),
                    ),
                  ],
                ],
              ),
            ),
          if (_errorMessage != null)
            Container(
              margin: const EdgeInsets.fromLTRB(14, 10, 14, 0),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              decoration: BoxDecoration(
                color: const Color(0xFFFEF2F2),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: const Color(0xFFFECACA)),
              ),
              child: Row(
                children: [
                  const Icon(Icons.error_outline_rounded, color: Color(0xFFDC2626), size: 18),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      _errorMessage!,
                      style: const TextStyle(fontSize: 12, color: Color(0xFF991B1B)),
                    ),
                  ),
                  TextButton(onPressed: _loadPerformance, child: const Text('আবার চেষ্টা')),
                ],
              ),
            ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
                : TabBarView(
                    controller: _tabController,
                    children: [
                      _buildAllPerformanceTab(),
                      _buildWeakStudentsTab(weakRows),
                    ],
                  ),
          ),
        ],
      ),
    );
  }

  Widget _buildClassReportCard() {
    if (_rows.isEmpty) return const SizedBox.shrink();
    final avgAtt = _asDouble(_classReport['average_attendance']);
    final avgExam = _asDouble(_classReport['average_exam_score']);
    final avgHw = _asDouble(_classReport['average_homework_rate']);
    final total = _classReport['total_students'] ?? _rows.length;
    final weakCount = _classReport['weak_students_count'] ?? _rows.where((r) => r.isWeak).length;

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [Color(0xFF0F766E), Color(0xFF059669)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.analytics_rounded, color: Colors.white, size: 18),
              const SizedBox(width: 6),
              const Expanded(
                child: Text(
                  'শ্রেণিভিত্তিক পারফরম্যান্স রিপোর্ট',
                  style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14),
                ),
              ),
              Text(
                'মোট: $total • দুর্বল: $weakCount',
                style: const TextStyle(color: Color(0xFFD1FAE5), fontSize: 11.5, fontWeight: FontWeight.w600),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              _ReportMiniStat('গড় উপস্থিতি', _formatPct(avgAtt)),
              const SizedBox(width: 8),
              _ReportMiniStat('গড় পরীক্ষা', _formatPct(avgExam)),
              const SizedBox(width: 8),
              _ReportMiniStat('গড় হোমওয়ার্ক', _formatPct(avgHw)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildAllPerformanceTab() {
    if (_rows.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Text(
            _errorMessage != null
                ? 'সার্ভার থেকে শিক্ষার্থীর তথ্য লোড করা যায়নি।'
                : 'এই শ্রেণিতে কোনো শিক্ষার্থীর একাডেমিক তথ্য পাওয়া যায়নি।',
            textAlign: TextAlign.center,
            style: const TextStyle(color: Color(0xFF64748B), fontSize: 13.5),
          ),
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _loadPerformance,
      child: ListView.builder(
        padding: const EdgeInsets.all(14),
        itemCount: _rows.length + 1,
        itemBuilder: (_, idx) {
          if (idx == 0) return _buildClassReportCard();
          final row = _rows[idx - 1];
          final overall = row.overallScore;
          final Color color;
          final String badge;
          if (overall == null) {
            color = const Color(0xFF64748B);
            badge = 'তথ্য নেই';
          } else if (row.isWeak || overall < 60) {
            color = const Color(0xFFDC2626);
            badge = 'বিশেষ যত্ন প্রয়োজন';
          } else if (overall >= 80) {
            color = const Color(0xFF059669);
            badge = 'অসাধারণ';
          } else {
            color = const Color(0xFF2563EB);
            badge = 'ভালো';
          }

          return Card(
            margin: const EdgeInsets.only(bottom: 10),
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      CircleAvatar(
                        backgroundColor: color.withValues(alpha: 0.12),
                        child: Text(
                          '#${row.student.rollNumber}',
                          style: TextStyle(color: color, fontWeight: FontWeight.bold, fontSize: 12),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              row.student.name,
                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                            ),
                            if (row.className.isNotEmpty)
                              Text(
                                row.sectionName.isNotEmpty
                                    ? '${row.className} • ${row.sectionName}'
                                    : row.className,
                                style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                              ),
                          ],
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: color.withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          badge,
                          style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: color),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      _PerfStat('উপস্থিতি', _formatPct(row.attendancePct), const Color(0xFF059669)),
                      const SizedBox(width: 8),
                      _PerfStat('পরীক্ষার গড়', _formatPct(row.examAvg), const Color(0xFF2563EB)),
                      const SizedBox(width: 8),
                      _PerfStat('হোমওয়ার্ক', _formatPct(row.homeworkRate), const Color(0xFF7C3AED)),
                    ],
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  Widget _buildWeakStudentsTab(List<_StudentPerfRow> weakRows) {
    if (weakRows.isEmpty) {
      return const Center(
        child: Text(
          'এই শ্রেণিতে কোনো দুর্বল বা ঝুঁকিপূর্ণ শিক্ষার্থী শনাক্ত হয়নি।',
          style: TextStyle(color: Color(0xFF64748B)),
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _loadPerformance,
      child: ListView(
        padding: const EdgeInsets.all(14),
        children: [
          Container(
            margin: const EdgeInsets.only(bottom: 12),
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: const Color(0xFFFEF2F2),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: const Color(0xFFFECACA)),
            ),
            child: Row(
              children: [
                const Icon(Icons.warning_amber_rounded, color: Color(0xFFDC2626)),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    'মোট ${weakRows.length} জন শিক্ষার্থী পড়াশোনা বা উপস্থিতিতে পিছিয়ে আছে — অতিরিক্ত যত্ন ও অভিভাবক যোগাযোগ প্রয়োজন।',
                    style: const TextStyle(fontSize: 12, color: Color(0xFF991B1B), fontWeight: FontWeight.w600),
                  ),
                ),
              ],
            ),
          ),
          ...weakRows.map((row) {
            final guardianLabel = row.student.guardianName ?? 'তথ্য নেই';
            final guardianPhone = row.student.guardianPhone ?? '';
            return Card(
              margin: const EdgeInsets.only(bottom: 10),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        CircleAvatar(
                          backgroundColor: const Color(0xFFFEE2E2),
                          child: Text(
                            '#${row.student.rollNumber}',
                            style: const TextStyle(color: Color(0xFFDC2626), fontWeight: FontWeight.bold, fontSize: 12),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(row.student.name, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                              Text(
                                guardianPhone.isNotEmpty
                                    ? 'অভিভাবক: $guardianLabel ($guardianPhone)'
                                    : 'অভিভাবক: $guardianLabel',
                                style: const TextStyle(fontSize: 11.5, color: Color(0xFF64748B)),
                              ),
                            ],
                          ),
                        ),
                        ElevatedButton.icon(
                          onPressed: () {
                            Navigator.of(context).push(
                              MaterialPageRoute(
                                builder: (_) => GuardianCommunicationScreen(
                                  classes: widget.classes,
                                  preselectedStudent: row.student,
                                  prefilledMessage:
                                      'আপনার সন্তান ${row.student.name} সম্প্রতি পড়াশোনায় কিছুটা পিছিয়ে আছে (${row.weakReasons.join(', ')})। বাসায় বিশেষ মনোযোগ দেওয়ার অনুরোধ করছি।',
                                ),
                              ),
                            );
                          },
                          icon: const Icon(Icons.send_rounded, size: 14),
                          label: const Text('অভিভাবক', style: TextStyle(fontSize: 11)),
                          style: ElevatedButton.styleFrom(
                            backgroundColor: const Color(0xFFDC2626),
                            foregroundColor: Colors.white,
                            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 6,
                      runSpacing: 6,
                      children: row.weakReasons.map((reason) {
                        return Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                          decoration: BoxDecoration(
                            color: const Color(0xFFFEF2F2),
                            borderRadius: BorderRadius.circular(8),
                            border: Border.all(color: const Color(0xFFFECACA)),
                          ),
                          child: Text(
                            reason,
                            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: Color(0xFF991B1B)),
                          ),
                        );
                      }).toList(),
                    ),
                  ],
                ),
              ),
            );
          }),
        ],
      ),
    );
  }
}

class _StudentPerfRow {
  final StudentModel student;
  final String className;
  final String sectionName;
  final double? attendancePct;
  final double? examAvg;
  final double? homeworkRate;
  final double? overallScore;
  final bool isWeak;
  final List<String> weakReasons;

  _StudentPerfRow({
    required this.student,
    required this.className,
    required this.sectionName,
    required this.attendancePct,
    required this.examAvg,
    required this.homeworkRate,
    required this.overallScore,
    required this.isWeak,
    required this.weakReasons,
  });
}

class _ReportMiniStat extends StatelessWidget {
  final String label;
  final String value;

  const _ReportMiniStat(this.label, this.value);

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 6),
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.16),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Column(
          children: [
            Text(value, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 13.5)),
            Text(label, style: const TextStyle(color: Color(0xFFD1FAE5), fontSize: 10.5)),
          ],
        ),
      ),
    );
  }
}

class _PerfStat extends StatelessWidget {
  final String label;
  final String value;
  final Color color;

  const _PerfStat(this.label, this.value, this.color);

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 8),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Column(
          children: [
            Text(value, style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13.5, color: color)),
            Text(label, style: const TextStyle(fontSize: 10.5, color: Color(0xFF475569))),
          ],
        ),
      ),
    );
  }
}
