import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../models/yearly_attendance_model.dart';
import '../services/teacher_api_service.dart';

class AttendanceCalendarScreen extends StatefulWidget {
  final List<AcademicClassModel> classes;
  final int? initialClassId;
  final int? initialSectionId;
  final void Function(DateTime date, int? classId, int? sectionId)? onOpenDateForTaking;

  const AttendanceCalendarScreen({
    super.key,
    required this.classes,
    this.initialClassId,
    this.initialSectionId,
    this.onOpenDateForTaking,
  });

  @override
  State<AttendanceCalendarScreen> createState() => _AttendanceCalendarScreenState();
}

class _AttendanceCalendarScreenState extends State<AttendanceCalendarScreen> {
  int _year = DateTime.now().year;
  int _month = DateTime.now().month;
  int? _selectedClassId;
  int? _selectedSectionId;
  DateTime _selectedDay = DateTime.now();

  bool _loading = true;
  String? _error;
  YearlyAttendanceReport? _report;

  /// Map of 'YYYY-MM-DD' -> _DayAttendanceStats
  Map<String, _DayAttendanceStats> _dayStatsMap = {};

  @override
  void initState() {
    super.initState();
    _selectedClassId = widget.initialClassId ??
        (widget.classes.isNotEmpty ? widget.classes.first.id : null);
    _selectedSectionId = widget.initialSectionId;
    _loadMonthData();
  }

  AcademicClassModel? get _currentClass {
    for (final c in widget.classes) {
      if (c.id == _selectedClassId) return c;
    }
    return null;
  }

  String _fmtDate(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Future<void> _loadMonthData() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    final res = await TeacherApiService.getYearlyAttendance(
      year: _year,
      month: _month,
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
    );

    if (!mounted) return;

    if (res.success && res.data != null) {
      final map = <String, _DayAttendanceStats>{};
      for (final student in res.data!.studentsSummary) {
        for (final rec in student.dailyRecords) {
          final key = rec.date.length >= 10 ? rec.date.substring(0, 10) : rec.date;
          final entry = map.putIfAbsent(key, () => _DayAttendanceStats(date: key));
          if (rec.isLate) {
            entry.present++;
            entry.late++;
            entry.studentEntries.add(_StudentDayEntry(student.name, student.rollNumber, 'late'));
          } else if (rec.isPresent) {
            entry.present++;
            entry.studentEntries.add(_StudentDayEntry(student.name, student.rollNumber, 'present'));
          } else {
            entry.absent++;
            entry.studentEntries.add(_StudentDayEntry(student.name, student.rollNumber, 'absent'));
          }
        }
      }

      setState(() {
        _report = res.data;
        _dayStatsMap = map;
        _loading = false;
      });
    } else {
      setState(() {
        _loading = false;
        _error = res.message;
        _dayStatsMap = {};
      });
    }
  }

  void _changeMonth(int delta) {
    var nextMonth = _month + delta;
    var nextYear = _year;
    if (nextMonth > 12) {
      nextMonth = 1;
      nextYear++;
    } else if (nextMonth < 1) {
      nextMonth = 12;
      nextYear--;
    }
    setState(() {
      _year = nextYear;
      _month = nextMonth;
      _selectedDay = DateTime(_year, _month, 1);
    });
    _loadMonthData();
  }

  /// Convert DateTime.weekday (Mon=1..Sun=7) to Sat-first index (Sat=0, Sun=1, ..., Fri=6)
  int _satFirstIndex(int weekday) {
    return (weekday + 1) % 7;
  }

  @override
  Widget build(BuildContext context) {
    final sections = _currentClass?.sections ?? const <SectionModel>[];
    final daysInMonth = DateUtils.getDaysInMonth(_year, _month);
    final firstDay = DateTime(_year, _month, 1);
    final leadingBlanks = _satFirstIndex(firstDay.weekday);
    final totalCells = leadingBlanks + daysInMonth;

    final selectedKey = _fmtDate(_selectedDay);
    final selectedStats = _dayStatsMap[selectedKey];

    // Month summary from report
    MonthlyAttendanceSummary? currentMonthSummary;
    if (_report != null) {
      for (final m in _report!.months) {
        if (m.month == _month) {
          currentMonthSummary = m;
          break;
        }
      }
    }

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Monthly Attendance Calendar', 'মাসভিত্তিক হাজিরা ক্যালেন্ডার'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
        ),
        actions: [
          IconButton(
            tooltip: TeacherLanguage.t('Refresh', 'রিফ্রেশ করুন'),
            icon: const Icon(Icons.refresh),
            onPressed: _loadMonthData,
          ),
        ],
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 960),
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              // Class & Section selector card
              if (widget.classes.isNotEmpty)
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(16),
                    border: Border.all(color: const Color(0xFFE2E8F0)),
                  ),
                  child: Row(
                    children: [
                      Expanded(
                        child: DropdownButtonFormField<int>(
                          value: widget.classes.any((c) => c.id == _selectedClassId)
                              ? _selectedClassId
                              : null,
                          isExpanded: true,
                          decoration: InputDecoration(
                            labelText: 'শ্রেণি নির্বাচন',
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                          ),
                          items: widget.classes
                              .map((c) => DropdownMenuItem(value: c.id, child: Text(c.name)))
                              .toList(),
                          onChanged: (v) {
                            setState(() {
                              _selectedClassId = v;
                              _selectedSectionId = null;
                            });
                            _loadMonthData();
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
                              labelText: 'শাখা নির্বাচন',
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                              contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                            ),
                            items: [
                              const DropdownMenuItem<int?>(value: null, child: Text('সকল শাখা')),
                              ...sections.map(
                                (s) => DropdownMenuItem<int?>(value: s.id, child: Text(s.name)),
                              ),
                            ],
                            onChanged: (v) {
                              setState(() => _selectedSectionId = v);
                              _loadMonthData();
                            },
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              const SizedBox(height: 14),

              // Month Navigator & Summary Strip
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  gradient: const LinearGradient(
                    colors: [Color(0xFF065F46), Color(0xFF059669)],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Column(
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        IconButton(
                          onPressed: () => _changeMonth(-1),
                          icon: const Icon(Icons.chevron_left_rounded, color: Colors.white, size: 28),
                        ),
                        Column(
                          children: [
                            Text(
                              '${TeacherLanguage.monthName(_month)} $_year',
                              style: const TextStyle(
                                color: Colors.white,
                                fontSize: 18,
                                fontWeight: FontWeight.bold,
                              ),
                            ),
                            Text(
                              _report != null && _report!.yearlyTotalDays > 0
                                  ? '${_currentClass?.name ?? 'সকল শ্রেণি'} • বার্ষিক: ${_report!.yearlyPercentage.toStringAsFixed(1)}%'
                                  : (_currentClass?.name ?? 'সকল শ্রেণি'),
                              style: const TextStyle(color: Color(0xFFD1FAE5), fontSize: 12),
                            ),
                          ],
                        ),
                        IconButton(
                          onPressed: () => _changeMonth(1),
                          icon: const Icon(Icons.chevron_right_rounded, color: Colors.white, size: 28),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Row(
                      children: [
                        _MonthStatBox(
                          label: TeacherLanguage.t('Attendance Rate', 'উপস্থিতির হার'),
                          value: currentMonthSummary != null && currentMonthSummary.totalDays > 0
                              ? '${currentMonthSummary.percentage.toStringAsFixed(0)}%'
                              : '-',
                        ),
                        const SizedBox(width: 8),
                        _MonthStatBox(
                          label: TeacherLanguage.t('Present (P)', 'উপস্থিত (P)'),
                          value: '${currentMonthSummary?.presentDays ?? 0}',
                        ),
                        const SizedBox(width: 8),
                        _MonthStatBox(
                          label: TeacherLanguage.t('Late (L)', 'দেরি (L)'),
                          value: '${currentMonthSummary?.lateDays ?? 0}',
                        ),
                        const SizedBox(width: 8),
                        _MonthStatBox(
                          label: TeacherLanguage.t('Absent (A)', 'অনুপস্থিত (A)'),
                          value: '${currentMonthSummary?.absentDays ?? 0}',
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),

              // Monthly Calendar Grid Card
              Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(20),
                  border: Border.all(color: const Color(0xFFE2E8F0)),
                ),
                child: Column(
                  children: [
                    // Weekday header
                    Row(
                      children: TeacherLanguage.shortWeekdays().map((d) {
                        final isFriday = d == 'শুক্র' || d == 'Fri';
                        return Expanded(
                          child: Center(
                            child: Text(
                              d,
                              style: TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.bold,
                                color: isFriday ? const Color(0xFFDC2626) : const Color(0xFF475569),
                              ),
                            ),
                          ),
                        );
                      }).toList(),
                    ),
                    const SizedBox(height: 10),
                    if (_loading)
                      const Padding(
                        padding: EdgeInsets.symmetric(vertical: 40),
                        child: CircularProgressIndicator(color: Color(0xFF059669)),
                      )
                    else
                      GridView.builder(
                        shrinkWrap: true,
                        physics: const NeverScrollableScrollPhysics(),
                        itemCount: totalCells,
                        gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                          crossAxisCount: 7,
                          crossAxisSpacing: 6,
                          mainAxisSpacing: 6,
                          childAspectRatio: 0.92,
                        ),
                        itemBuilder: (_, idx) {
                          if (idx < leadingBlanks) {
                            return const SizedBox.shrink();
                          }
                          final dayNum = idx - leadingBlanks + 1;
                          final date = DateTime(_year, _month, dayNum);
                          final key = _fmtDate(date);
                          final stats = _dayStatsMap[key];
                          final isSelected = _selectedDay.year == _year &&
                              _selectedDay.month == _month &&
                              _selectedDay.day == dayNum;
                          final isToday = DateUtils.isSameDay(date, DateTime.now());
                          final weeklyHolidays = _report?.weeklyHolidays ?? const [DateTime.friday];
                          final calendarHolidayTitle = _report?.holidays[key];
                          final isHoliday = calendarHolidayTitle != null ||
                              weeklyHolidays.contains(date.weekday);

                          Color bg = isHoliday ? const Color(0xFFFFF1F2) : const Color(0xFFF8FAFC);
                          Color fg = isHoliday ? const Color(0xFFBE123C) : const Color(0xFF0F172A);
                          Color? dotColor;

                          if (stats != null && stats.total > 0) {
                            final pct = stats.percentage;
                            if (pct >= 80) {
                              bg = const Color(0xFFECFDF5);
                              fg = const Color(0xFF065F46);
                              dotColor = const Color(0xFF059669);
                            } else if (pct >= 50) {
                              bg = const Color(0xFFFEF3C7);
                              fg = const Color(0xFF92400E);
                              dotColor = const Color(0xFFD97706);
                            } else {
                              bg = const Color(0xFFFEE2E2);
                              fg = const Color(0xFF991B1B);
                              dotColor = const Color(0xFFDC2626);
                            }
                          }

                          return InkWell(
                            onTap: () => setState(() => _selectedDay = date),
                            borderRadius: BorderRadius.circular(12),
                            child: Container(
                              decoration: BoxDecoration(
                                color: isSelected ? const Color(0xFF059669) : bg,
                                borderRadius: BorderRadius.circular(12),
                                border: Border.all(
                                  color: isSelected
                                      ? const Color(0xFF047857)
                                      : isToday
                                          ? const Color(0xFF2563EB)
                                          : const Color(0xFFE2E8F0),
                                  width: isSelected || isToday ? 1.6 : 1,
                                ),
                              ),
                              child: Column(
                                mainAxisAlignment: MainAxisAlignment.center,
                                children: [
                                  Text(
                                    '$dayNum',
                                    style: TextStyle(
                                      fontSize: 13,
                                      fontWeight: FontWeight.bold,
                                      color: isSelected ? Colors.white : fg,
                                    ),
                                  ),
                                  const SizedBox(height: 2),
                                  if (stats != null && stats.total > 0)
                                    Text(
                                      '${stats.percentage.round()}%',
                                      style: TextStyle(
                                        fontSize: 9,
                                        fontWeight: FontWeight.w700,
                                        color: isSelected ? const Color(0xFFD1FAE5) : dotColor,
                                      ),
                                    )
                                  else if (isHoliday)
                                    Text(
                                      'ছুটি',
                                      style: TextStyle(
                                        fontSize: 8.5,
                                        color: isSelected ? Colors.white70 : const Color(0xFFBE123C),
                                      ),
                                    ),
                                ],
                              ),
                            ),
                          );
                        },
                      ),
                    const SizedBox(height: 12),
                    Wrap(
                      spacing: 12,
                      runSpacing: 6,
                      children: const [
                        _LegendDot(color: Color(0xFF059669), label: '৮০%+ উপস্থিতি'),
                        _LegendDot(color: Color(0xFFD97706), label: '৫০-৭৯% উপস্থিতি'),
                        _LegendDot(color: Color(0xFFDC2626), label: '<৫০% উপস্থিতি'),
                        _LegendDot(color: Color(0xFF2563EB), label: 'আজকের তারিখ'),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),

              // Selected Day Details Card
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
                      children: [
                        const Icon(Icons.event_available_rounded, color: Color(0xFF059669), size: 20),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            'নির্বাচিত তারিখ: $selectedKey',
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                          ),
                        ),
                        if (widget.onOpenDateForTaking != null)
                          TextButton.icon(
                            onPressed: () {
                              widget.onOpenDateForTaking!(
                                _selectedDay,
                                _selectedClassId,
                                _selectedSectionId,
                              );
                            },
                            icon: const Icon(Icons.edit_calendar_rounded, size: 16),
                            label: const Text('হাজিরা নিন', style: TextStyle(fontWeight: FontWeight.bold)),
                          ),
                      ],
                    ),
                    const Divider(),
                    if (_report?.holidays[selectedKey] != null)
                      Container(
                        margin: const EdgeInsets.only(bottom: 8),
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                        decoration: BoxDecoration(
                          color: const Color(0xFFFFF1F2),
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: const Color(0xFFFECDD3)),
                        ),
                        child: Row(
                          children: [
                            const Icon(Icons.celebration_rounded, size: 16, color: Color(0xFFBE123C)),
                            const SizedBox(width: 6),
                            Expanded(
                              child: Text(
                                'প্রতিষ্ঠানের ছুটি: ${_report!.holidays[selectedKey]}',
                                style: const TextStyle(
                                  fontSize: 12,
                                  fontWeight: FontWeight.w600,
                                  color: Color(0xFF9F1239),
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    if (_error != null)
                      Text(_error!, style: const TextStyle(color: Color(0xFFDC2626), fontSize: 13))
                    else if (selectedStats == null || selectedStats.total == 0)
                      const Padding(
                        padding: EdgeInsets.symmetric(vertical: 12),
                        child: Text(
                          'এই তারিখে এখনো কোনো হাজিরা রেকর্ড সংরক্ষিত হয়নি।',
                          style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
                        ),
                      )
                    else ...[
                      Row(
                        children: [
                          _DayStatPill('উপস্থিত: ${selectedStats.present}', const Color(0xFF059669)),
                          const SizedBox(width: 8),
                          _DayStatPill('দেরি: ${selectedStats.late}', const Color(0xFFD97706)),
                          const SizedBox(width: 8),
                          _DayStatPill('অনুপস্থিত: ${selectedStats.absent}', const Color(0xFFDC2626)),
                        ],
                      ),
                      const SizedBox(height: 10),
                      ...selectedStats.studentEntries.take(10).map((e) {
                        final color = e.status == 'late'
                            ? const Color(0xFFD97706)
                            : e.status == 'present'
                                ? const Color(0xFF059669)
                                : const Color(0xFFDC2626);
                        final text = e.status == 'late'
                            ? 'দেরি (P+L)'
                            : e.status == 'present'
                                ? 'উপস্থিত'
                                : 'অনুপস্থিত';
                        return Padding(
                          padding: const EdgeInsets.only(bottom: 6),
                          child: Row(
                            children: [
                              Text(
                                '#${e.roll} ${e.name}',
                                style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
                              ),
                              const Spacer(),
                              Container(
                                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                decoration: BoxDecoration(
                                  color: color.withValues(alpha: 0.12),
                                  borderRadius: BorderRadius.circular(8),
                                ),
                                child: Text(
                                  text,
                                  style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: color),
                                ),
                              ),
                            ],
                          ),
                        );
                      }),
                    ],
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _DayAttendanceStats {
  final String date;
  int present = 0;
  int late = 0;
  int absent = 0;
  final List<_StudentDayEntry> studentEntries = [];

  _DayAttendanceStats({required this.date});

  int get total => present + absent;
  double get percentage => total == 0 ? 0 : (present / total) * 100;
}

class _StudentDayEntry {
  final String name;
  final int roll;
  final String status;

  _StudentDayEntry(this.name, this.roll, this.status);
}

class _MonthStatBox extends StatelessWidget {
  final String label;
  final String value;

  const _MonthStatBox({required this.label, required this.value});

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 8),
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.16),
          borderRadius: BorderRadius.circular(12),
        ),
        child: Column(
          children: [
            Text(
              value,
              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 15),
            ),
            Text(
              label,
              style: const TextStyle(color: Color(0xFFD1FAE5), fontSize: 10),
            ),
          ],
        ),
      ),
    );
  }
}

class _LegendDot extends StatelessWidget {
  final Color color;
  final String label;

  const _LegendDot({required this.color, required this.label});

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 10,
          height: 10,
          decoration: BoxDecoration(color: color, shape: BoxShape.circle),
        ),
        const SizedBox(width: 4),
        Text(label, style: const TextStyle(fontSize: 11, color: Color(0xFF475569))),
      ],
    );
  }
}

class _DayStatPill extends StatelessWidget {
  final String text;
  final Color color;

  const _DayStatPill(this.text, this.color);

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(10),
      ),
      child: Text(
        text,
        style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: color),
      ),
    );
  }
}
