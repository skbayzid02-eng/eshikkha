import 'package:flutter/material.dart';

import '../models/academic_models.dart';
import '../services/teacher_api_service.dart';

class TeacherMarksTab extends StatefulWidget {
  final List<AcademicClassModel> classes;

  const TeacherMarksTab({
    super.key,
    required this.classes,
  });

  @override
  State<TeacherMarksTab> createState() => _TeacherMarksTabState();
}

class _TeacherMarksTabState extends State<TeacherMarksTab> {
  List<ExamModel> _exams = [];
  List<SubjectModel> _subjects = [];
  List<MarkEntryModel> _entries = [];
  final Map<int, TextEditingController> _markControllers = {};

  int? _selectedExamId;
  int? _selectedSubjectId;
  final _customSubjectCtrl = TextEditingController();
  final _totalMarksCtrl = TextEditingController(text: '100');

  bool _loadingMeta = true;
  bool _loadingMarks = false;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadExamsAndSubjects();
  }

  @override
  void dispose() {
    _customSubjectCtrl.dispose();
    _totalMarksCtrl.dispose();
    for (final c in _markControllers.values) {
      c.dispose();
    }
    super.dispose();
  }

  ExamModel? get _selectedExam {
    for (final e in _exams) {
      if (e.id == _selectedExamId) return e;
    }
    return null;
  }

  SubjectModel? get _selectedSubject {
    for (final s in _subjects) {
      if (s.id == _selectedSubjectId) return s;
    }
    return null;
  }

  String get _effectiveSubjectName {
    if (_selectedSubject != null) return _selectedSubject!.name;
    return _customSubjectCtrl.text.trim();
  }

  double get _effectiveTotalMarks => double.tryParse(_totalMarksCtrl.text.trim()) ?? 100.0;

  Future<void> _loadExamsAndSubjects() async {
    setState(() {
      _loadingMeta = true;
      _error = null;
    });

    final res = await TeacherApiService.getExamsAndSubjects();
    if (!mounted) return;

    if (res.success && res.data != null) {
      final exams = res.data!.exams;
      final subjects = res.data!.subjects;
      setState(() {
        _exams = exams;
        _subjects = subjects;
        _loadingMeta = false;
        if (exams.isNotEmpty) {
          _selectedExamId = exams.first.id;
        }
        if (subjects.isNotEmpty) {
          _selectedSubjectId = subjects.first.id;
          _totalMarksCtrl.text = subjects.first.fullMarks.toStringAsFixed(0);
        }
      });
      if (_selectedExamId != null && _effectiveSubjectName.isNotEmpty) {
        _loadMarks();
      }
    } else {
      setState(() {
        _loadingMeta = false;
        _error = res.message;
      });
    }
  }

  Future<void> _loadMarks() async {
    if (_selectedExamId == null || _effectiveSubjectName.isEmpty) return;

    setState(() {
      _loadingMarks = true;
      _error = null;
    });

    final res = await TeacherApiService.getMarks(
      examId: _selectedExamId!,
      subjectName: _effectiveSubjectName,
      classId: _selectedExam?.academicClassId,
      defaultTotal: _effectiveTotalMarks,
    );

    if (!mounted) return;

    if (res.success && res.data != null) {
      for (final c in _markControllers.values) {
        c.dispose();
      }
      _markControllers.clear();

      for (final entry in res.data!) {
        entry.totalMarks = _effectiveTotalMarks;
        _markControllers[entry.studentId] = TextEditingController(
          text: entry.obtainedMarks != null
              ? (entry.obtainedMarks! % 1 == 0
                  ? entry.obtainedMarks!.toStringAsFixed(0)
                  : entry.obtainedMarks!.toStringAsFixed(1))
              : '',
        );
      }

      setState(() {
        _entries = res.data!;
        _loadingMarks = false;
      });
    } else {
      setState(() {
        _loadingMarks = false;
        _error = res.message;
      });
    }
  }

  Future<void> _submitMarks() async {
    if (_selectedExamId == null || _effectiveSubjectName.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('পরীক্ষা ও বিষয় নির্বাচন করুন।'),
          backgroundColor: Colors.red,
        ),
      );
      return;
    }

    final totalMarks = _effectiveTotalMarks;
    if (totalMarks <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('পূর্ণমান ০ এর বেশি হতে হবে।'),
          backgroundColor: Colors.red,
        ),
      );
      return;
    }

    final payload = <Map<String, dynamic>>[];
    for (final entry in _entries) {
      final raw = _markControllers[entry.studentId]?.text.trim() ?? '';
      if (raw.isEmpty) continue;
      final val = double.tryParse(raw);
      if (val == null || val < 0 || val > totalMarks) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              '${entry.name} এর নম্বর ০ থেকে ${totalMarks.toStringAsFixed(0)} এর মধ্যে হতে হবে।',
            ),
            backgroundColor: Colors.red,
          ),
        );
        return;
      }
      payload.add({
        'student_id': entry.studentId,
        'obtained_marks': val,
        'total_marks': totalMarks,
      });
    }

    if (payload.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('অন্তত একজন শিক্ষার্থীর নম্বর লিখুন।'),
          backgroundColor: Colors.orange,
        ),
      );
      return;
    }

    setState(() => _saving = true);

    final res = await TeacherApiService.submitMarks(
      examId: _selectedExamId!,
      subjectId: _selectedSubjectId,
      subjectName: _effectiveSubjectName,
      marks: payload,
    );

    if (!mounted) return;
    setState(() => _saving = false);

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(res.message),
        backgroundColor: res.success ? const Color(0xFF059669) : Colors.red,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text(
          'পরীক্ষার নম্বর এন্ট্রি',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
        ),
        actions: [
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _loadExamsAndSubjects,
          ),
        ],
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 960),
          child: _loadingMeta
              ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
              : _exams.isEmpty
                  ? const Center(
                      child: Padding(
                        padding: EdgeInsets.all(24),
                        child: Text(
                          'আপনার প্রতিষ্ঠানের জন্য এখনো কোনো পরীক্ষা তৈরি করা হয়নি।',
                          textAlign: TextAlign.center,
                          style: TextStyle(color: Color(0xFF64748B)),
                        ),
                      ),
                    )
                  : Column(
                      children: [
                        // Exam & Subject Selection Panel
                        Container(
                          color: Colors.white,
                          padding: const EdgeInsets.all(14),
                          child: Column(
                            children: [
                              DropdownButtonFormField<int>(
                                value: _exams.any((e) => e.id == _selectedExamId)
                                    ? _selectedExamId
                                    : null,
                                isExpanded: true,
                                decoration: InputDecoration(
                                  labelText: 'পরীক্ষা নির্বাচন করুন',
                                  border: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(12),
                                  ),
                                  contentPadding:
                                      const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                                ),
                                items: _exams
                                    .map(
                                      (e) => DropdownMenuItem(
                                        value: e.id,
                                        child: Text(
                                          '${e.title}${e.className != null ? ' (${e.className})' : ''}',
                                          overflow: TextOverflow.ellipsis,
                                        ),
                                      ),
                                    )
                                    .toList(),
                                onChanged: (val) {
                                  setState(() => _selectedExamId = val);
                                  _loadMarks();
                                },
                              ),
                              const SizedBox(height: 10),
                              Row(
                                children: [
                                  Expanded(
                                    flex: 2,
                                    child: _subjects.isNotEmpty
                                        ? DropdownButtonFormField<int>(
                                            value: _subjects.any((s) => s.id == _selectedSubjectId)
                                                ? _selectedSubjectId
                                                : null,
                                            isExpanded: true,
                                            decoration: InputDecoration(
                                              labelText: 'বিষয়',
                                              border: OutlineInputBorder(
                                                borderRadius: BorderRadius.circular(12),
                                              ),
                                              contentPadding: const EdgeInsets.symmetric(
                                                horizontal: 12,
                                                vertical: 10,
                                              ),
                                            ),
                                            items: _subjects
                                                .map(
                                                  (s) => DropdownMenuItem(
                                                    value: s.id,
                                                    child: Text(
                                                      s.name,
                                                      overflow: TextOverflow.ellipsis,
                                                    ),
                                                  ),
                                                )
                                                .toList(),
                                            onChanged: (val) {
                                              setState(() {
                                                _selectedSubjectId = val;
                                                final sub = _selectedSubject;
                                                if (sub != null) {
                                                  _totalMarksCtrl.text =
                                                      sub.fullMarks.toStringAsFixed(0);
                                                }
                                              });
                                              _loadMarks();
                                            },
                                          )
                                        : TextField(
                                            controller: _customSubjectCtrl,
                                            onSubmitted: (_) => _loadMarks(),
                                            decoration: InputDecoration(
                                              labelText: 'বিষয়ের নাম লিখুন',
                                              border: OutlineInputBorder(
                                                borderRadius: BorderRadius.circular(12),
                                              ),
                                              contentPadding: const EdgeInsets.symmetric(
                                                horizontal: 12,
                                                vertical: 10,
                                              ),
                                            ),
                                          ),
                                  ),
                                  const SizedBox(width: 10),
                                  SizedBox(
                                    width: 90,
                                    child: TextField(
                                      controller: _totalMarksCtrl,
                                      keyboardType: TextInputType.number,
                                      onChanged: (_) {
                                        final tot = _effectiveTotalMarks;
                                        setState(() {
                                          for (final e in _entries) {
                                            e.totalMarks = tot;
                                          }
                                        });
                                      },
                                      decoration: InputDecoration(
                                        labelText: 'পূর্ণমান',
                                        border: OutlineInputBorder(
                                          borderRadius: BorderRadius.circular(12),
                                        ),
                                        contentPadding: const EdgeInsets.symmetric(
                                          horizontal: 10,
                                          vertical: 10,
                                        ),
                                      ),
                                    ),
                                  ),
                                  if (_subjects.isEmpty) ...[
                                    const SizedBox(width: 8),
                                    ElevatedButton(
                                      onPressed: _loadMarks,
                                      style: ElevatedButton.styleFrom(
                                        backgroundColor: const Color(0xFF059669),
                                        foregroundColor: Colors.white,
                                      ),
                                      child: const Text('লোড'),
                                    ),
                                  ],
                                ],
                              ),
                            ],
                          ),
                        ),
                        const Divider(height: 1),

                        // Student Marks List
                        Expanded(
                          child: _loadingMarks
                              ? const Center(
                                  child: CircularProgressIndicator(color: Color(0xFF059669)),
                                )
                              : _error != null
                                  ? Center(child: Text(_error!))
                                  : _entries.isEmpty
                                      ? const Center(
                                          child: Text(
                                            'এই পরীক্ষার শ্রেণিতে কোনো শিক্ষার্থী পাওয়া যায়নি।',
                                            style: TextStyle(color: Color(0xFF64748B)),
                                          ),
                                        )
                                      : ListView.builder(
                                          padding: const EdgeInsets.all(14),
                                          itemCount: _entries.length,
                                          itemBuilder: (context, index) {
                                            final item = _entries[index];
                                            final ctrl = _markControllers[item.studentId];
                                            final grade = item.grade;
                                            final gpa = item.gpa;
                                            final isFail = grade == 'F';

                                            return Card(
                                              margin: const EdgeInsets.only(bottom: 8),
                                              child: Padding(
                                                padding: const EdgeInsets.symmetric(
                                                  horizontal: 14,
                                                  vertical: 10,
                                                ),
                                                child: Row(
                                                  children: [
                                                    CircleAvatar(
                                                      radius: 17,
                                                      backgroundColor: const Color(0xFFF1F5F9),
                                                      child: Text(
                                                        '#${item.rollNumber}',
                                                        style: const TextStyle(
                                                          fontSize: 12,
                                                          fontWeight: FontWeight.bold,
                                                          color: Color(0xFF334155),
                                                        ),
                                                      ),
                                                    ),
                                                    const SizedBox(width: 12),
                                                    Expanded(
                                                      child: Column(
                                                        crossAxisAlignment:
                                                            CrossAxisAlignment.start,
                                                        children: [
                                                          Text(
                                                            item.name,
                                                            style: const TextStyle(
                                                              fontWeight: FontWeight.bold,
                                                              fontSize: 14,
                                                            ),
                                                          ),
                                                          Text(
                                                            gpa != null
                                                                ? 'GPA: ${gpa.toStringAsFixed(2)}'
                                                                : 'নম্বর এন্ট্রি হয়নি',
                                                            style: const TextStyle(
                                                              color: Color(0xFF64748B),
                                                              fontSize: 12,
                                                            ),
                                                          ),
                                                        ],
                                                      ),
                                                    ),
                                                    SizedBox(
                                                      width: 72,
                                                      child: TextField(
                                                        controller: ctrl,
                                                        keyboardType:
                                                            const TextInputType.numberWithOptions(
                                                          decimal: true,
                                                        ),
                                                        textAlign: TextAlign.center,
                                                        onChanged: (v) {
                                                          setState(() {
                                                            item.obtainedMarks =
                                                                double.tryParse(v.trim());
                                                            item.totalMarks = _effectiveTotalMarks;
                                                          });
                                                        },
                                                        decoration: InputDecoration(
                                                          hintText: '0-${_effectiveTotalMarks.toStringAsFixed(0)}',
                                                          contentPadding:
                                                              const EdgeInsets.symmetric(
                                                            vertical: 8,
                                                            horizontal: 6,
                                                          ),
                                                          border: OutlineInputBorder(
                                                            borderRadius: BorderRadius.circular(8),
                                                          ),
                                                        ),
                                                      ),
                                                    ),
                                                    const SizedBox(width: 10),
                                                    Container(
                                                      width: 42,
                                                      alignment: Alignment.center,
                                                      padding: const EdgeInsets.symmetric(
                                                        vertical: 6,
                                                      ),
                                                      decoration: BoxDecoration(
                                                        color: grade == '-'
                                                            ? const Color(0xFFF1F5F9)
                                                            : isFail
                                                                ? const Color(0xFFFEE2E2)
                                                                : const Color(0xFFD1FAE5),
                                                        borderRadius: BorderRadius.circular(8),
                                                      ),
                                                      child: Text(
                                                        grade,
                                                        style: TextStyle(
                                                          color: grade == '-'
                                                              ? const Color(0xFF64748B)
                                                              : isFail
                                                                  ? const Color(0xFFB91C1C)
                                                                  : const Color(0xFF065F46),
                                                          fontWeight: FontWeight.bold,
                                                          fontSize: 12,
                                                        ),
                                                      ),
                                                    ),
                                                  ],
                                                ),
                                              ),
                                            );
                                          },
                                        ),
                        ),

                        // Submit Footer
                        Container(
                          padding: const EdgeInsets.all(14),
                          color: Colors.white,
                          child: SizedBox(
                            width: double.infinity,
                            height: 48,
                            child: ElevatedButton.icon(
                              onPressed: (_saving || _entries.isEmpty) ? null : _submitMarks,
                              icon: _saving
                                  ? const SizedBox(
                                      width: 18,
                                      height: 18,
                                      child: CircularProgressIndicator(
                                        color: Colors.white,
                                        strokeWidth: 2,
                                      ),
                                    )
                                  : const Icon(Icons.save_outlined),
                              label: const Text(
                                'নম্বর ও জিপিএ সংরক্ষণ করুন',
                                style: TextStyle(fontWeight: FontWeight.bold),
                              ),
                              style: ElevatedButton.styleFrom(
                                backgroundColor: const Color(0xFF059669),
                                foregroundColor: Colors.white,
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(14),
                                ),
                              ),
                            ),
                          ),
                        ),
                      ],
                    ),
        ),
      ),
    );
  }
}
