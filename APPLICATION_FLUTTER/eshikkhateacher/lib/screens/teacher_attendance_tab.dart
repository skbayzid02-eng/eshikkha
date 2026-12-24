import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../models/yearly_attendance_model.dart';
import '../services/teacher_api_service.dart';
import 'attendance_calendar_screen.dart';
import 'qr_attendance_screen.dart';

class TeacherAttendanceTab extends StatefulWidget {
  final List<AcademicClassModel> classes;
  final Future<void> Function() onAttendanceSaved;

  const TeacherAttendanceTab({
    super.key,
    required this.classes,
    required this.onAttendanceSaved,
  });

  @override
  State<TeacherAttendanceTab> createState() => _TeacherAttendanceTabState();
}

class _TeacherAttendanceTabState extends State<TeacherAttendanceTab> {
  String _view = 'daily'; // 'daily' or 'yearly'
  String _mode = 'class'; // 'class' or 'gate'
  int? _selectedClassId;
  int? _selectedSectionId;
  int _periodNumber = 1;
  String _gateNumber = 'Gate 1';
  DateTime _selectedDate = DateTime.now();
  final _subjectCtrl = TextEditingController(text: 'সাধারণ ক্লাস');
  final _searchCtrl = TextEditingController();

  // Daily attendance state
  List<StudentModel> _students = [];
  bool _loading = false;
  bool _saving = false;
  String? _error;

  // 12-Month yearly attendance state
  int _selectedYear = DateTime.now().year;
  int? _selectedMonth; // null = all 12 months
  YearlyAttendanceReport? _yearlyReport;
  bool _loadingYearly = false;
  String? _yearlyError;

  static const _banglaMonths = [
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

  @override
  void initState() {
    super.initState();
    _syncDefaultClass();
  }

  @override
  void didUpdateWidget(covariant TeacherAttendanceTab oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (_selectedClassId == null && widget.classes.isNotEmpty) {
      _syncDefaultClass();
    }
  }

  @override
  void dispose() {
    _subjectCtrl.dispose();
    _searchCtrl.dispose();
    super.dispose();
  }

  void _syncDefaultClass() {
    if (widget.classes.isNotEmpty) {
      _selectedClassId = widget.classes.first.id;
      _selectedSectionId = null;
      _loadStudents();
    }
  }

  AcademicClassModel? get _currentClass {
    for (final c in widget.classes) {
      if (c.id == _selectedClassId) return c;
    }
    return null;
  }

  String get _dateString {
    final y = _selectedDate.year.toString().padLeft(4, '0');
    final m = _selectedDate.month.toString().padLeft(2, '0');
    final d = _selectedDate.day.toString().padLeft(2, '0');
    return '$y-$m-$d';
  }

  Future<void> _loadStudents() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    final res = await TeacherApiService.getStudents(
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
      search: _searchCtrl.text.trim(),
      date: _dateString,
      mode: _mode,
      periodNumber: _periodNumber,
    );

    if (!mounted) return;
    setState(() {
      _loading = false;
      if (res.success && res.data != null) {
        _students = res.data!;
      } else {
        _error = res.message;
      }
    });
  }

  Future<void> _loadYearlyReport() async {
    setState(() {
      _loadingYearly = true;
      _yearlyError = null;
    });

    final res = await TeacherApiService.getYearlyAttendance(
      year: _selectedYear,
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
      month: _selectedMonth,
    );

    if (!mounted) return;
    setState(() {
      _loadingYearly = false;
      if (res.success && res.data != null) {
        _yearlyReport = res.data;
      } else {
        _yearlyError = res.message;
      }
    });
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _selectedDate,
      firstDate: DateTime(2024),
      lastDate: DateTime(2030),
    );
    if (picked != null && picked != _selectedDate) {
      setState(() => _selectedDate = picked);
      _loadStudents();
    }
  }

  Future<void> _markAllPresent() async {
    if (_students.isEmpty) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
        title: const Text('সবাইকে উপস্থিত চিহ্নিত করবেন?'),
        content: Text(
          'মোট ${_students.length} জন শিক্ষার্থীকে একসাথে উপস্থিত (Present) হিসেবে চিহ্নিত করা হবে।',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(false),
            child: const Text('বাতিল'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: const Color(0xFF059669),
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.of(ctx).pop(true),
            child: const Text('নিশ্চিত করুন'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    setState(() {
      for (final s in _students) {
        s.attendanceStatus = 'present';
      }
    });
  }

  /// Present & Late dual-press logic:
  /// - Tapping P sets 'present' (on time).
  /// - Tapping L toggles 'late' (which is Present + Late: BOTH P and L highlight,
  ///   and counts ONCE as present!). Tapping L again returns to pure 'present'.
  /// - Tapping A sets 'absent' (clears both P and L).
  void _togglePresent(StudentModel st) {
    setState(() {
      st.attendanceStatus = 'present';
    });
  }

  void _toggleLate(StudentModel st) {
    setState(() {
      if (st.attendanceStatus == 'late') {
        st.attendanceStatus = 'present';
      } else {
        st.attendanceStatus = 'late';
      }
    });
  }

  void _toggleAbsent(StudentModel st) {
    setState(() {
      st.attendanceStatus = 'absent';
    });
  }

  Future<void> _submitAttendance({bool allowEdit = false}) async {
    if (_students.isEmpty || _saving) return;

    if (_mode == 'class') {
      final selectedClass = _currentClass;
      if (_selectedClassId == null || selectedClass == null) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('দয়া করে একটি সঠিক শ্রেণি নির্বাচন করুন।'),
            backgroundColor: Colors.red,
          ),
        );
        return;
      }
      if (_selectedSectionId != null &&
          !selectedClass.sections.any((s) => s.id == _selectedSectionId)) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('নির্বাচিত শাখাটি এই শ্রেণির অন্তর্ভুক্ত নয়।'),
            backgroundColor: Colors.red,
          ),
        );
        return;
      }
      if (_subjectCtrl.text.trim().isEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('ক্লাসের বিষয়ের নাম লিখুন।'),
            backgroundColor: Colors.red,
          ),
        );
        return;
      }
    }

    setState(() => _saving = true);

    String normalizedStatus(String raw) =>
        (raw == 'present' || raw == 'absent' || raw == 'late' || raw == 'excused') ? raw : 'present';

    final ApiResult<int> res;
    if (_mode == 'gate') {
      final now = TimeOfDay.now();
      final timeStr =
          '${now.hour.toString().padLeft(2, '0')}:${now.minute.toString().padLeft(2, '0')}:00';
      final payload = _students
          .map((s) {
            final st = normalizedStatus(s.attendanceStatus);
            return {
              'student_id': s.id,
              'status': st == 'late' ? 'present' : st,
              'is_late': st == 'late',
              'entry_time': timeStr,
              'gate_number': _gateNumber,
            };
          })
          .toList();
      res = await TeacherApiService.submitGateAttendance(
        date: _dateString,
        allowEdit: allowEdit,
        attendances: payload,
      );
    } else {
      final payload = _students
          .map((s) {
            final st = normalizedStatus(s.attendanceStatus);
            return {
              'student_id': s.id,
              'status': st == 'late' ? 'present' : st,
              'is_late': st == 'late',
            };
          })
          .toList();
      res = await TeacherApiService.submitClassAttendance(
        academicClassId: _selectedClassId!,
        sectionId: _selectedSectionId,
        subjectName: _subjectCtrl.text.trim(),
        periodNumber: _periodNumber,
        date: _dateString,
        allowEdit: allowEdit,
        attendances: payload,
      );
    }

    if (!mounted) return;
    setState(() => _saving = false);

    // Duplicate attendance (409) -> ask explicit Edit confirmation instead of silent duplicate overwrite
    if (!res.success && res.statusCode == 409 && !allowEdit) {
      final confirmEdit = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
          title: const Text('হাজিরা ইতিমধ্যে জমা দেওয়া হয়েছে'),
          content: Text(res.message),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(ctx).pop(false),
              child: const Text('বাতিল'),
            ),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFFD97706),
                foregroundColor: Colors.white,
              ),
              onPressed: () => Navigator.of(ctx).pop(true),
              child: const Text('সংশোধন করে জমা দিন'),
            ),
          ],
        ),
      );
      if (confirmEdit == true && mounted) {
        await _submitAttendance(allowEdit: true);
      }
      return;
    }

    // Offline Pending Sync -> amber Pending notice (NEVER green Final Success)
    if (res.isOfflinePending) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(res.message),
          backgroundColor: const Color(0xFFD97706),
        ),
      );
      return;
    }

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(res.message),
        backgroundColor: res.success ? const Color(0xFF059669) : const Color(0xFFDC2626),
      ),
    );

    if (res.success) {
      widget.onAttendanceSaved();
    }
  }

  void _openStudentYearlySheet(StudentYearlyAttendance studentSummary) {
    int? activeMonth = _selectedMonth;
    List<DailyAttendanceRecord> dailyRecords = [];
    bool loadingDaily = false;

    Future<void> fetchDaily(StateSetter setSheetState, int? month) async {
      setSheetState(() {
        activeMonth = month;
        loadingDaily = true;
      });
      final res = await TeacherApiService.getYearlyAttendance(
        year: _selectedYear,
        studentId: studentSummary.studentId,
        month: month,
      );
      if (!mounted) return;
      setSheetState(() {
        loadingDaily = false;
        if (res.success && res.data != null && res.data!.studentsSummary.isNotEmpty) {
          dailyRecords = res.data!.studentsSummary.first.dailyRecords;
        }
      });
    }

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) {
        bool initialized = false;
        return StatefulBuilder(
          builder: (ctx, setSheetState) {
            if (!initialized) {
              initialized = true;
              fetchDaily(setSheetState, activeMonth);
            }
            return DraggableScrollableSheet(
              expand: false,
              initialChildSize: 0.85,
              maxChildSize: 0.95,
              minChildSize: 0.5,
              builder: (_, scrollCtrl) => Padding(
                padding: const EdgeInsets.fromLTRB(18, 16, 18, 16),
                child: ListView(
                  controller: scrollCtrl,
                  children: [
                    Center(
                      child: Container(
                        width: 40,
                        height: 4,
                        decoration: BoxDecoration(
                          color: const Color(0xFFCBD5E1),
                          borderRadius: BorderRadius.circular(4),
                        ),
                      ),
                    ),
                    const SizedBox(height: 14),
                    Row(
                      children: [
                        _StudentAvatar(name: studentSummary.name, roll: studentSummary.rollNumber),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                studentSummary.name,
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                              ),
                              Text(
                                'রোল #${studentSummary.rollNumber} • $_selectedYear সালের ১২ মাসের উপস্থিতি',
                                style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 14),
                    const Text(
                      'জানুয়ারি – ডিসেম্বর (প্রতিটি মাসে ক্লিক করে তারিখ দেখুন)',
                      style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                    ),
                    const SizedBox(height: 10),
                    GridView.builder(
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                        crossAxisCount: 3,
                        mainAxisSpacing: 8,
                        crossAxisSpacing: 8,
                        childAspectRatio: 1.45,
                      ),
                      itemCount: studentSummary.months.length,
                      itemBuilder: (context, idx) {
                        final m = studentSummary.months[idx];
                        final isSelected = activeMonth == m.month;
                        return InkWell(
                          onTap: () => fetchDaily(setSheetState, isSelected ? null : m.month),
                          borderRadius: BorderRadius.circular(12),
                          child: Container(
                            padding: const EdgeInsets.all(8),
                            decoration: BoxDecoration(
                              color: isSelected
                                  ? const Color(0xFFECFDF5)
                                  : m.totalDays > 0
                                      ? Colors.white
                                      : const Color(0xFFF8FAFC),
                              borderRadius: BorderRadius.circular(12),
                              border: Border.all(
                                color: isSelected
                                    ? const Color(0xFF059669)
                                    : const Color(0xFFE2E8F0),
                                width: isSelected ? 1.6 : 1,
                              ),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  children: [
                                    Text(
                                      m.monthNameBn,
                                      style: const TextStyle(
                                        fontWeight: FontWeight.bold,
                                        fontSize: 11,
                                      ),
                                    ),
                                    if (m.totalDays > 0)
                                      Text(
                                        '${m.percentage.toStringAsFixed(0)}%',
                                        style: TextStyle(
                                          fontSize: 10,
                                          fontWeight: FontWeight.bold,
                                          color: m.percentage >= 75
                                              ? const Color(0xFF059669)
                                              : const Color(0xFFDC2626),
                                        ),
                                      ),
                                  ],
                                ),
                                if (m.totalDays == 0)
                                  const Text(
                                    'তথ্য নেই',
                                    style: TextStyle(fontSize: 10, color: Color(0xFF94A3B8)),
                                  )
                                else
                                  Text(
                                    'P:${m.presentDays} (L:${m.lateDays}) • A:${m.absentDays}',
                                    style: const TextStyle(
                                      fontSize: 10,
                                      color: Color(0xFF334155),
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        );
                      },
                    ),
                    const SizedBox(height: 16),
                    Text(
                      activeMonth != null
                          ? '${_banglaMonths[activeMonth! - 1]} মাসের দৈনিক তালিকা'
                          : '$_selectedYear সালের সকল উপস্থিতির তারিখ',
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                    ),
                    const SizedBox(height: 8),
                    if (loadingDaily)
                      const Padding(
                        padding: EdgeInsets.all(20),
                        child: Center(child: CircularProgressIndicator(color: Color(0xFF059669))),
                      )
                    else if (dailyRecords.isEmpty)
                      const Padding(
                        padding: EdgeInsets.all(16),
                        child: Text(
                          'নির্বাচিত সময়ে কোনো উপস্থিতির রেকর্ড পাওয়া যায়নি।',
                          style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
                        ),
                      )
                    else
                      ...dailyRecords.reversed.map((rec) {
                        final color = rec.isLate
                            ? Colors.orange
                            : rec.isPresent
                                ? const Color(0xFF059669)
                                : const Color(0xFFDC2626);
                        final label = rec.isLate
                            ? 'উপস্থিত (দেরিতে - P+L)'
                            : rec.isPresent
                                ? 'উপস্থিত (P)'
                                : 'অনুপস্থিত (A)';
                        return Card(
                          margin: const EdgeInsets.only(bottom: 6),
                          child: ListTile(
                            dense: true,
                            leading: Icon(
                              rec.isPresent ? Icons.check_circle : Icons.cancel,
                              color: color,
                              size: 20,
                            ),
                            title: Text(
                              rec.date,
                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                            ),
                            trailing: Container(
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                              decoration: BoxDecoration(
                                color: color.withValues(alpha: 0.12),
                                borderRadius: BorderRadius.circular(8),
                              ),
                              child: Text(
                                label,
                                style: TextStyle(
                                  color: color,
                                  fontWeight: FontWeight.bold,
                                  fontSize: 11,
                                ),
                              ),
                            ),
                          ),
                        );
                      }),
                  ],
                ),
              ),
            );
          },
        );
      },
    );
  }

  void _openAttendanceCalendar() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => AttendanceCalendarScreen(
          classes: widget.classes,
          initialClassId: _selectedClassId,
          initialSectionId: _selectedSectionId,
          onOpenDateForTaking: (date, classId, sectionId) {
            Navigator.of(context).pop();
            setState(() {
              _view = 'daily';
              _selectedDate = date;
              if (classId != null) _selectedClassId = classId;
              _selectedSectionId = sectionId;
            });
            _loadStudents();
          },
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final sections = _currentClass?.sections ?? const <SectionModel>[];

    // Present + Late counts ONCE as present!
    final totalPresentCount = _students
        .where((s) => s.attendanceStatus == 'present' || s.attendanceStatus == 'late')
        .length;
    final lateCount = _students.where((s) => s.attendanceStatus == 'late').length;
    final absentCount = _students.where((s) => s.attendanceStatus == 'absent').length;

    return Scaffold(
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Attendance & 12-Month Report', 'হাজিরা ও ১২ মাসের রিপোর্ট'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
        ),
        actions: [
          IconButton(
            tooltip: TeacherLanguage.t('Monthly Calendar', 'মাসভিত্তিক ক্যালেন্ডার'),
            icon: const Icon(Icons.calendar_month_rounded, color: Color(0xFF059669)),
            onPressed: _openAttendanceCalendar,
          ),
          IconButton(
            tooltip: TeacherLanguage.t('QR Scan Attendance', 'QR স্ক্যান হাজিরা'),
            icon: const Icon(Icons.qr_code_scanner, color: Color(0xFF4F46E5)),
            onPressed: () {
              Navigator.of(context).push(
                MaterialPageRoute(
                  builder: (_) => QrAttendanceScreen(
                    classes: widget.classes,
                    onAttendanceRecorded: () {
                      _loadStudents();
                      widget.onAttendanceSaved();
                    },
                  ),
                ),
              );
            },
          ),
          if (_view == 'daily')
            TextButton.icon(
              onPressed: _pickDate,
              icon: const Icon(Icons.calendar_today_outlined, size: 16, color: Color(0xFF059669)),
              label: Text(
                _dateString,
                style: const TextStyle(color: Color(0xFF059669), fontWeight: FontWeight.bold),
              ),
            )
          else
            DropdownButtonHideUnderline(
              child: DropdownButton<int>(
                value: _selectedYear,
                items: [
                  for (int y = DateTime.now().year - 2; y <= DateTime.now().year + 1; y++)
                    DropdownMenuItem(value: y, child: Text('$y সাল')),
                ],
                onChanged: (y) {
                  if (y != null) {
                    setState(() => _selectedYear = y);
                    _loadYearlyReport();
                  }
                },
              ),
            ),
          const SizedBox(width: 8),
        ],
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 960),
          child: Column(
            children: [
              // Primary View Switcher: Daily Attendance vs 12-Month Report
              Container(
                color: Colors.white,
                padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    SegmentedButton<String>(
                      segments: [
                        ButtonSegment(
                          value: 'daily',
                          icon: const Icon(Icons.how_to_reg_outlined, size: 18),
                          label: Text(TeacherLanguage.t('Daily Attendance', 'দৈনিক হাজিরা')),
                        ),
                        ButtonSegment(
                          value: 'yearly',
                          icon: const Icon(Icons.calendar_month_outlined, size: 18),
                          label: Text(TeacherLanguage.t('12-Month Report', '১২ মাসের রিপোর্ট (জানু–ডিসে)')),
                        ),
                      ],
                      selected: {_view},
                      onSelectionChanged: (set) {
                        setState(() => _view = set.first);
                        if (_view == 'yearly') {
                          _loadYearlyReport();
                        } else {
                          _loadStudents();
                        }
                      },
                    ),
                    const SizedBox(height: 10),
                    // Shared Class & Section Dropdowns
                    Row(
                      children: [
                        Expanded(
                          child: DropdownButtonFormField<int>(
                            value: widget.classes.any((c) => c.id == _selectedClassId)
                                ? _selectedClassId
                                : null,
                            isExpanded: true,
                            decoration: InputDecoration(
                              labelText: 'শ্রেণি',
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                              contentPadding:
                                  const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                            ),
                            items: widget.classes
                                .map((c) => DropdownMenuItem(value: c.id, child: Text(c.name)))
                                .toList(),
                            onChanged: (val) {
                              setState(() {
                                _selectedClassId = val;
                                _selectedSectionId = null;
                              });
                              if (_view == 'yearly') {
                                _loadYearlyReport();
                              } else {
                                _loadStudents();
                              }
                            },
                          ),
                        ),
                        if (sections.isNotEmpty) ...[
                          const SizedBox(width: 10),
                          Expanded(
                            child: DropdownButtonFormField<int?>(
                              value: sections.any((s) => s.id == _selectedSectionId)
                                  ? _selectedSectionId
                                  : null,
                              isExpanded: true,
                              decoration: InputDecoration(
                                labelText: 'শাখা',
                                border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                                contentPadding:
                                    const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                              ),
                              items: [
                                const DropdownMenuItem<int?>(value: null, child: Text('সকল শাখা')),
                                ...sections.map(
                                  (s) => DropdownMenuItem<int?>(value: s.id, child: Text(s.name)),
                                ),
                              ],
                              onChanged: (val) {
                                setState(() => _selectedSectionId = val);
                                if (_view == 'yearly') {
                                  _loadYearlyReport();
                                } else {
                                  _loadStudents();
                                }
                              },
                            ),
                          ),
                        ],
                      ],
                    ),
                    if (_view == 'daily') ...[
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          ChoiceChip(
                            label: const Text('ক্লাস হাজিরা'),
                            selected: _mode == 'class',
                            onSelected: (_) {
                              setState(() => _mode = 'class');
                              _loadStudents();
                            },
                          ),
                          const SizedBox(width: 8),
                          ChoiceChip(
                            label: const Text('গেট হাজিরা'),
                            selected: _mode == 'gate',
                            onSelected: (_) {
                              setState(() => _mode = 'gate');
                              _loadStudents();
                            },
                          ),
                          const Spacer(),
                          OutlinedButton(
                            onPressed: _students.isEmpty ? null : _markAllPresent,
                            child: const Text('সবাই P'),
                          ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      if (_mode == 'class')
                        Row(
                          children: [
                            SizedBox(
                              width: 112,
                              child: DropdownButtonFormField<int>(
                                value: _periodNumber,
                                isExpanded: true,
                                decoration: InputDecoration(
                                  labelText: 'পিরিয়ড',
                                  border:
                                      OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                                  contentPadding:
                                      const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                                ),
                                items: List.generate(
                                  8,
                                  (i) => DropdownMenuItem(
                                    value: i + 1,
                                    child: Text('পিরিয়ড ${i + 1}'),
                                  ),
                                ),
                                onChanged: (val) {
                                  if (val != null) {
                                    setState(() => _periodNumber = val);
                                    _loadStudents();
                                  }
                                },
                              ),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: TextField(
                                controller: _subjectCtrl,
                                decoration: InputDecoration(
                                  labelText: 'বিষয়ের নাম',
                                  border:
                                      OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                                  contentPadding:
                                      const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                ),
                              ),
                            ),
                          ],
                        )
                      else
                        DropdownButtonFormField<String>(
                          value: _gateNumber,
                          isExpanded: true,
                          decoration: InputDecoration(
                            labelText: 'গেট নম্বর',
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                            contentPadding:
                                const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                          ),
                          items: const [
                            DropdownMenuItem(value: 'Gate 1', child: Text('Gate 1 (প্রধান গেট)')),
                            DropdownMenuItem(value: 'Gate 2', child: Text('Gate 2')),
                            DropdownMenuItem(value: 'Gate 3', child: Text('Gate 3')),
                          ],
                          onChanged: (val) {
                            if (val != null) setState(() => _gateNumber = val);
                          },
                        ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _searchCtrl,
                        onSubmitted: (_) => _loadStudents(),
                        decoration: InputDecoration(
                          hintText: 'শিক্ষার্থীর নাম বা রোল দিয়ে খুঁজুন...',
                          prefixIcon: const Icon(Icons.search, size: 18),
                          suffixIcon: _searchCtrl.text.isNotEmpty
                              ? IconButton(
                                  icon: const Icon(Icons.clear, size: 18),
                                  onPressed: () {
                                    _searchCtrl.clear();
                                    _loadStudents();
                                  },
                                )
                              : null,
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                          contentPadding: const EdgeInsets.symmetric(vertical: 8),
                        ),
                      ),
                    ] else ...[
                      const SizedBox(height: 10),
                      // 12-Month Filter Bar (Jan - Dec)
                      SizedBox(
                        height: 36,
                        child: ListView(
                          scrollDirection: Axis.horizontal,
                          children: [
                            Padding(
                              padding: const EdgeInsets.only(right: 6),
                              child: ChoiceChip(
                                label: const Text('১২ মাস (সব)', style: TextStyle(fontSize: 12)),
                                selected: _selectedMonth == null,
                                onSelected: (_) {
                                  setState(() => _selectedMonth = null);
                                  _loadYearlyReport();
                                },
                              ),
                            ),
                            for (int m = 1; m <= 12; m++)
                              Padding(
                                padding: const EdgeInsets.only(right: 6),
                                child: ChoiceChip(
                                  label: Text(
                                    _banglaMonths[m - 1],
                                    style: const TextStyle(fontSize: 12),
                                  ),
                                  selected: _selectedMonth == m,
                                  onSelected: (_) {
                                    setState(() => _selectedMonth = m);
                                    _loadYearlyReport();
                                  },
                                ),
                              ),
                          ],
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              const Divider(height: 1),

              if (_view == 'daily') ...[
                // Helper hint + Accurate Present(P+L) Summary
                if (_students.isNotEmpty)
                  Container(
                    color: const Color(0xFFF8FAFC),
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Text(
                              'মোট: ${_students.length}',
                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12),
                            ),
                            Wrap(
                              spacing: 6,
                              children: [
                                _SummaryPill(
                                  label: 'মোট উপস্থিত (P+L): $totalPresentCount',
                                  color: const Color(0xFF059669),
                                ),
                                _SummaryPill(label: 'দেরি (L): $lateCount', color: Colors.orange),
                                _SummaryPill(label: 'অনুপস্থিত: $absentCount', color: Colors.red),
                              ],
                            ),
                          ],
                        ),
                        const SizedBox(height: 4),
                        const Text(
                          'টিপস: P এবং L একসাথে চাপলে "উপস্থিত (দেরিতে)" হিসেবে ১ বার উপস্থিতি গণনা হবে।',
                          style: TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                        ),
                      ],
                    ),
                  ),

                Expanded(
                  child: _loading
                      ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
                      : _error != null
                          ? Center(
                              child: Column(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Text(_error!, style: const TextStyle(color: Color(0xFF64748B))),
                                  const SizedBox(height: 10),
                                  ElevatedButton(
                                    onPressed: _loadStudents,
                                    child: const Text('আবার চেষ্টা করুন'),
                                  ),
                                ],
                              ),
                            )
                          : _students.isEmpty
                              ? const Center(
                                  child: Text(
                                    'এই শ্রেণি/শাখায় কোনো শিক্ষার্থী পাওয়া যায়নি।',
                                    style: TextStyle(color: Color(0xFF64748B)),
                                  ),
                                )
                              : ListView.builder(
                                  padding: const EdgeInsets.all(14),
                                  itemCount: _students.length,
                                  itemBuilder: (context, index) {
                                    final st = _students[index];
                                    final isPresentActive = st.attendanceStatus == 'present' ||
                                        st.attendanceStatus == 'late';
                                    final isLateActive = st.attendanceStatus == 'late';
                                    final isAbsentActive = st.attendanceStatus == 'absent';

                                    return Card(
                                      margin: const EdgeInsets.only(bottom: 8),
                                      child: Padding(
                                        padding: const EdgeInsets.symmetric(
                                          horizontal: 12,
                                          vertical: 10,
                                        ),
                                        child: Row(
                                          children: [
                                            _StudentAvatar(name: st.name, roll: st.rollNumber),
                                            const SizedBox(width: 12),
                                            Expanded(
                                              child: Column(
                                                crossAxisAlignment: CrossAxisAlignment.start,
                                                children: [
                                                  Text(
                                                    st.name,
                                                    style: const TextStyle(
                                                      fontWeight: FontWeight.bold,
                                                      fontSize: 14,
                                                    ),
                                                  ),
                                                  const SizedBox(height: 2),
                                                  Text(
                                                    isLateActive
                                                        ? 'উপস্থিত (দেরিতে • P+L = ১ উপস্থিতি)'
                                                        : isPresentActive
                                                            ? 'সময়মতো উপস্থিত'
                                                            : 'অনুপস্থিত',
                                                    style: TextStyle(
                                                      fontSize: 11,
                                                      fontWeight: FontWeight.w600,
                                                      color: isLateActive
                                                          ? Colors.orange.shade800
                                                          : isPresentActive
                                                              ? const Color(0xFF059669)
                                                              : const Color(0xFFDC2626),
                                                    ),
                                                  ),
                                                ],
                                              ),
                                            ),
                                            _StatusButton(
                                              label: 'P',
                                              color: const Color(0xFF059669),
                                              selected: isPresentActive,
                                              onTap: () => _togglePresent(st),
                                            ),
                                            const SizedBox(width: 6),
                                            _StatusButton(
                                              label: 'L',
                                              color: Colors.orange,
                                              selected: isLateActive,
                                              onTap: () => _toggleLate(st),
                                            ),
                                            const SizedBox(width: 6),
                                            _StatusButton(
                                              label: 'A',
                                              color: Colors.red,
                                              selected: isAbsentActive,
                                              onTap: () => _toggleAbsent(st),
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
                      onPressed: (_saving || _students.isEmpty) ? null : _submitAttendance,
                      icon: _saving
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                            )
                          : const Icon(Icons.cloud_upload_outlined),
                      label: Text(
                        _mode == 'gate'
                            ? 'গেট হাজিরা সংরক্ষণ করুন'
                            : 'ক্লাস হাজিরা সংরক্ষণ করুন (স্টুডেন্ট অ্যাপে সিঙ্ক)',
                        style: const TextStyle(fontWeight: FontWeight.bold),
                      ),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: const Color(0xFF059669),
                        foregroundColor: Colors.white,
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                      ),
                    ),
                  ),
                ),
              ] else ...[
                // 12-Month Yearly Attendance Report View
                Expanded(
                  child: _loadingYearly
                      ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
                      : _yearlyError != null
                          ? Center(child: Text(_yearlyError!))
                          : _buildYearlyReportView(),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildYearlyReportView() {
    final report = _yearlyReport;
    if (report == null) {
      return const Center(child: Text('১২ মাসের তথ্য লোড হচ্ছে...'));
    }

    return ListView(
      padding: const EdgeInsets.all(14),
      children: [
        // 12-Month Overview Strip
        const Text(
          '১২ মাসের উপস্থিতির চিত্র (জানুয়ারি – ডিসেম্বর)',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
        ),
        const SizedBox(height: 8),
        SizedBox(
          height: 86,
          child: ListView.builder(
            scrollDirection: Axis.horizontal,
            itemCount: report.months.length,
            itemBuilder: (context, idx) {
              final m = report.months[idx];
              final isSelected = _selectedMonth == m.month;
              return InkWell(
                onTap: () {
                  setState(() => _selectedMonth = isSelected ? null : m.month);
                  _loadYearlyReport();
                },
                borderRadius: BorderRadius.circular(14),
                child: Container(
                  width: 96,
                  margin: const EdgeInsets.only(right: 8),
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: isSelected ? const Color(0xFFECFDF5) : Colors.white,
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(
                      color: isSelected ? const Color(0xFF059669) : const Color(0xFFE2E8F0),
                      width: isSelected ? 1.5 : 1,
                    ),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        m.monthNameBn,
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12),
                      ),
                      Text(
                        m.totalDays > 0 ? '${m.percentage.toStringAsFixed(0)}%' : '-',
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: m.totalDays == 0
                              ? const Color(0xFF94A3B8)
                              : m.percentage >= 75
                                  ? const Color(0xFF059669)
                                  : const Color(0xFFDC2626),
                        ),
                      ),
                      Text(
                        'P:${m.presentDays} A:${m.absentDays}',
                        style: const TextStyle(fontSize: 10, color: Color(0xFF64748B)),
                      ),
                    ],
                  ),
                ),
              );
            },
          ),
        ),
        const SizedBox(height: 16),
        Text(
          _selectedMonth != null
              ? '${_banglaMonths[_selectedMonth! - 1]} $_selectedYear — শিক্ষার্থীভিত্তিক তালিকা (বিস্তারিত দেখতে ক্লিক করুন)'
              : '$_selectedYear সালের শিক্ষার্থীভিত্তিক তালিকা (১২ মাস দেখতে ক্লিক করুন)',
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
        ),
        const SizedBox(height: 8),
        if (report.studentsSummary.isEmpty)
          const Card(
            child: Padding(
              padding: EdgeInsets.all(18),
              child: Text(
                'এই শ্রেণিতে কোনো শিক্ষার্থী পাওয়া যায়নি।',
                style: TextStyle(color: Color(0xFF64748B)),
              ),
            ),
          )
        else
          ...report.studentsSummary.map(
            (st) => Card(
              margin: const EdgeInsets.only(bottom: 8),
              child: ListTile(
                onTap: () => _openStudentYearlySheet(st),
                leading: _StudentAvatar(name: st.name, roll: st.rollNumber),
                title: Text(
                  st.name,
                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                ),
                subtitle: Text(
                  'উপস্থিত: ${st.presentDays} দিন (দেরি: ${st.lateDays}) • অনুপস্থিত: ${st.absentDays} দিন',
                  style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                ),
                trailing: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text(
                      st.totalDays > 0 ? '${st.percentage.toStringAsFixed(0)}%' : '-',
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 15,
                        color: st.totalDays == 0
                            ? const Color(0xFF94A3B8)
                            : st.percentage >= 75
                                ? const Color(0xFF059669)
                                : const Color(0xFFDC2626),
                      ),
                    ),
                    const Text(
                      '১২ মাস ›',
                      style: TextStyle(fontSize: 10, color: Color(0xFF059669)),
                    ),
                  ],
                ),
              ),
            ),
          ),
      ],
    );
  }
}

class _StudentAvatar extends StatelessWidget {
  final String name;
  final int roll;

  const _StudentAvatar({required this.name, required this.roll});

  String get _initials {
    final parts = name.trim().split(RegExp(r'\s+'));
    if (parts.isEmpty || parts.first.isEmpty) return 'S';
    return parts.first.substring(0, 1).toUpperCase();
  }

  @override
  Widget build(BuildContext context) {
    return Stack(
      clipBehavior: Clip.none,
      children: [
        CircleAvatar(
          radius: 20,
          backgroundColor: const Color(0xFFECFDF5),
          child: Text(
            _initials,
            style: const TextStyle(
              fontWeight: FontWeight.bold,
              fontSize: 15,
              color: Color(0xFF059669),
            ),
          ),
        ),
        Positioned(
          right: -4,
          bottom: -4,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
            decoration: BoxDecoration(
              color: const Color(0xFF0F172A),
              borderRadius: BorderRadius.circular(8),
            ),
            child: Text(
              '#$roll',
              style: const TextStyle(
                color: Colors.white,
                fontSize: 9,
                fontWeight: FontWeight.bold,
              ),
            ),
          ),
        ),
      ],
    );
  }
}

class _SummaryPill extends StatelessWidget {
  final String label;
  final Color color;

  const _SummaryPill({required this.label, required this.color});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        label,
        style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: color),
      ),
    );
  }
}

class _StatusButton extends StatelessWidget {
  final String label;
  final Color color;
  final bool selected;
  final VoidCallback onTap;

  const _StatusButton({
    required this.label,
    required this.color,
    required this.selected,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(8),
      child: Container(
        width: 34,
        height: 34,
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: selected ? color : color.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(8),
          border: Border.all(color: color, width: selected ? 1.8 : 1),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontWeight: FontWeight.bold,
            fontSize: 12,
            color: selected ? Colors.white : color,
          ),
        ),
      ),
    );
  }
}
