import 'package:flutter/material.dart';

import '../models/academic_models.dart';
import '../models/yearly_attendance_model.dart';
import '../services/teacher_api_service.dart';

class MyClassAttendanceScreen extends StatefulWidget {
  final List<AcademicClassModel> classes;

  const MyClassAttendanceScreen({
    super.key,
    required this.classes,
  });

  @override
  State<MyClassAttendanceScreen> createState() => _MyClassAttendanceScreenState();
}

class _MyClassAttendanceScreenState extends State<MyClassAttendanceScreen> {
  int? _selectedClassId;
  int? _selectedSectionId;
  int _selectedYear = DateTime.now().year;
  int? _selectedMonth; // null = all 12 months
  String _filter = 'all'; // all, late, absent, low, regular
  final _searchCtrl = TextEditingController();

  YearlyAttendanceReport? _report;
  bool _loading = true;
  String? _error;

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

  @override
  void initState() {
    super.initState();
    if (widget.classes.isNotEmpty) {
      _selectedClassId = widget.classes.first.id;
    }
    _loadReport();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  AcademicClassModel? get _currentClass {
    for (final c in widget.classes) {
      if (c.id == _selectedClassId) return c;
    }
    return null;
  }

  Future<void> _loadReport() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    final res = await TeacherApiService.getYearlyAttendance(
      year: _selectedYear,
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
      month: _selectedMonth,
    );

    if (!mounted) return;
    setState(() {
      _loading = false;
      if (res.success && res.data != null) {
        _report = res.data;
      } else {
        _error = res.message;
      }
    });
  }

  List<StudentYearlyAttendance> get _filteredStudents {
    final all = _report?.studentsSummary ?? const <StudentYearlyAttendance>[];
    final q = _searchCtrl.text.trim().toLowerCase();

    var list = all.where((st) {
      if (q.isNotEmpty) {
        final matchName = st.name.toLowerCase().contains(q);
        final matchRoll = st.rollNumber.toString().contains(q);
        final matchAdm = (st.admissionNumber ?? '').toLowerCase().contains(q);
        if (!matchName && !matchRoll && !matchAdm) return false;
      }

      switch (_filter) {
        case 'late':
          return st.lateDays > 0;
        case 'absent':
          return st.absentDays > 0;
        case 'low':
          return st.totalDays > 0 && st.percentage < 75.0;
        case 'regular':
          return st.totalDays > 0 && st.percentage >= 75.0;
        default:
          return true;
      }
    }).toList();

    if (_filter == 'late') {
      list.sort((a, b) => b.lateDays.compareTo(a.lateDays));
    } else if (_filter == 'absent') {
      list.sort((a, b) => b.absentDays.compareTo(a.absentDays));
    } else if (_filter == 'low') {
      list.sort((a, b) => a.percentage.compareTo(b.percentage));
    }

    return list;
  }

  void _openStudentDetailSheet(StudentYearlyAttendance st) {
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
        studentId: st.studentId,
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
                        CircleAvatar(
                          radius: 22,
                          backgroundColor: const Color(0xFFE0E7FF),
                          child: Text(
                            '#${st.rollNumber}',
                            style: const TextStyle(
                              fontWeight: FontWeight.bold,
                              color: Color(0xFF1E3A8A),
                            ),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                st.name,
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                              ),
                              Text(
                                '${st.className ?? ''}${st.sectionName != null ? ' • ${st.sectionName}' : ''} • $_selectedYear সাল',
                                style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 14),
                    Row(
                      children: [
                        Expanded(
                          child: _MiniStatCard(
                            label: 'এসেছে (P+L)',
                            value: '${st.presentDays} দিন',
                            color: const Color(0xFF059669),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: _MiniStatCard(
                            label: 'আসেনি (A)',
                            value: '${st.absentDays} দিন',
                            color: const Color(0xFFDC2626),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: _MiniStatCard(
                            label: 'দেরিতে (L)',
                            value: '${st.lateDays} দিন',
                            color: Colors.orange,
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 16),
                    const Text(
                      'মাসভিত্তিক উপস্থিতি (মাসে ক্লিক করে তারিখ দেখুন)',
                      style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                    ),
                    const SizedBox(height: 8),
                    GridView.builder(
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                        crossAxisCount: 3,
                        mainAxisSpacing: 8,
                        crossAxisSpacing: 8,
                        childAspectRatio: 1.45,
                      ),
                      itemCount: st.months.length,
                      itemBuilder: (_, i) {
                        final m = st.months[i];
                        final selected = activeMonth == m.month;
                        return InkWell(
                          onTap: () => fetchDaily(setSheetState, selected ? null : m.month),
                          borderRadius: BorderRadius.circular(12),
                          child: Container(
                            padding: const EdgeInsets.all(8),
                            decoration: BoxDecoration(
                              color: selected ? const Color(0xFFEFF6FF) : Colors.white,
                              borderRadius: BorderRadius.circular(12),
                              border: Border.all(
                                color:
                                    selected ? const Color(0xFF2563EB) : const Color(0xFFE2E8F0),
                                width: selected ? 1.6 : 1,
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
                                Text(
                                  m.totalDays == 0
                                      ? 'তথ্য নেই'
                                      : 'P:${m.presentDays} • A:${m.absentDays} • L:${m.lateDays}',
                                  style: TextStyle(
                                    fontSize: 10,
                                    color: m.totalDays == 0
                                        ? const Color(0xFF94A3B8)
                                        : const Color(0xFF334155),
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
                          ? '${_months[activeMonth! - 1]} মাসের দৈনিক তারিখ'
                          : '$_selectedYear সালের দৈনিক তারিখসমূহ',
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                    ),
                    const SizedBox(height: 8),
                    if (loadingDaily)
                      const Padding(
                        padding: EdgeInsets.all(20),
                        child: Center(child: CircularProgressIndicator(color: Color(0xFF2563EB))),
                      )
                    else if (dailyRecords.isEmpty)
                      const Padding(
                        padding: EdgeInsets.all(14),
                        child: Text(
                          'নির্বাচিত সময়ে কোনো হাজিরার তারিখ পাওয়া যায়নি।',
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
                        final text = rec.isLate
                            ? 'দেরিতে এসেছে (উপস্থিত)'
                            : rec.isPresent
                                ? 'এসেছে (উপস্থিত)'
                                : 'আসেনি (অনুপস্থিত)';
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
                                text,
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

  @override
  Widget build(BuildContext context) {
    final sections = _currentClass?.sections ?? const <SectionModel>[];
    final allStudents = _report?.studentsSummary ?? const <StudentYearlyAttendance>[];
    final filtered = _filteredStudents;

    final totalPresent = allStudents.fold<int>(0, (sum, s) => sum + s.presentDays);
    final totalAbsent = allStudents.fold<int>(0, (sum, s) => sum + s.absentDays);
    final totalLate = allStudents.fold<int>(0, (sum, s) => sum + s.lateDays);

    return Scaffold(
      appBar: AppBar(
        title: const Text(
          'আমার শ্রেণির হাজিরা',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
        ),
        actions: [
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
                  _loadReport();
                }
              },
            ),
          ),
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _loadReport,
          ),
        ],
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 960),
          child: Column(
            children: [
              // Filter Header
              Container(
                color: Colors.white,
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                child: Column(
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: DropdownButtonFormField<int?>(
                            value: _selectedClassId,
                            isExpanded: true,
                            decoration: InputDecoration(
                              labelText: 'শ্রেণি',
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                              contentPadding:
                                  const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                            ),
                            items: [
                              const DropdownMenuItem<int?>(value: null, child: Text('সকল শ্রেণি')),
                              ...widget.classes.map(
                                (c) => DropdownMenuItem<int?>(value: c.id, child: Text(c.name)),
                              ),
                            ],
                            onChanged: (val) {
                              setState(() {
                                _selectedClassId = val;
                                _selectedSectionId = null;
                              });
                              _loadReport();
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
                                border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                                contentPadding:
                                    const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                              ),
                              items: [
                                const DropdownMenuItem<int?>(value: null, child: Text('সকল শাখা')),
                                ...sections.map(
                                  (s) => DropdownMenuItem<int?>(value: s.id, child: Text(s.name)),
                                ),
                              ],
                              onChanged: (val) {
                                setState(() => _selectedSectionId = val);
                                _loadReport();
                              },
                            ),
                          ),
                        ],
                      ],
                    ),
                    const SizedBox(height: 10),
                    // 12-Month Selector
                    SizedBox(
                      height: 36,
                      child: ListView(
                        scrollDirection: Axis.horizontal,
                        children: [
                          Padding(
                            padding: const EdgeInsets.only(right: 6),
                            child: ChoiceChip(
                              label: const Text('সারা বছর (১২ মাস)', style: TextStyle(fontSize: 12)),
                              selected: _selectedMonth == null,
                              onSelected: (_) {
                                setState(() => _selectedMonth = null);
                                _loadReport();
                              },
                            ),
                          ),
                          for (int m = 1; m <= 12; m++)
                            Padding(
                              padding: const EdgeInsets.only(right: 6),
                              child: ChoiceChip(
                                label: Text(_months[m - 1], style: const TextStyle(fontSize: 12)),
                                selected: _selectedMonth == m,
                                onSelected: (_) {
                                  setState(() => _selectedMonth = m);
                                  _loadReport();
                                },
                              ),
                            ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 10),
                    // Search + Quick Category Filters
                    TextField(
                      controller: _searchCtrl,
                      onChanged: (_) => setState(() {}),
                      decoration: InputDecoration(
                        hintText: 'শিক্ষার্থীর নাম বা রোল দিয়ে খুঁজুন...',
                        prefixIcon: const Icon(Icons.search, size: 18),
                        suffixIcon: _searchCtrl.text.isNotEmpty
                            ? IconButton(
                                icon: const Icon(Icons.clear, size: 18),
                                onPressed: () {
                                  _searchCtrl.clear();
                                  setState(() {});
                                },
                              )
                            : null,
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                        contentPadding: const EdgeInsets.symmetric(vertical: 8),
                      ),
                    ),
                    const SizedBox(height: 8),
                    SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      child: Row(
                        children: [
                          for (final f in const [
                            ('all', 'সব শিক্ষার্থী'),
                            ('late', 'কে দেরিতে এসেছে'),
                            ('absent', 'যারা আসেনি'),
                            ('low', 'কম উপস্থিতি (<৭৫%)'),
                            ('regular', 'নিয়মিত (৭৫%+)'),
                          ])
                            Padding(
                              padding: const EdgeInsets.only(right: 6),
                              child: FilterChip(
                                label: Text(f.$2, style: const TextStyle(fontSize: 12)),
                                selected: _filter == f.$1,
                                onSelected: (_) => setState(() => _filter = f.$1),
                              ),
                            ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const Divider(height: 1),

              // Class Totals Bar
              Container(
                color: const Color(0xFFF8FAFC),
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                child: Row(
                  children: [
                    Expanded(
                      child: _MiniStatCard(
                        label: 'শিক্ষার্থী',
                        value: '${allStudents.length} জন',
                        color: const Color(0xFF1E3A8A),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: _MiniStatCard(
                        label: 'মোট এসেছে',
                        value: '$totalPresent দিন',
                        color: const Color(0xFF059669),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: _MiniStatCard(
                        label: 'মোট আসেনি',
                        value: '$totalAbsent দিন',
                        color: const Color(0xFFDC2626),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: _MiniStatCard(
                        label: 'দেরিতে এসেছে',
                        value: '$totalLate দিন',
                        color: Colors.orange,
                      ),
                    ),
                  ],
                ),
              ),

              // Student List
              Expanded(
                child: _loading
                    ? const Center(child: CircularProgressIndicator(color: Color(0xFF2563EB)))
                    : _error != null
                        ? Center(child: Text(_error!))
                        : filtered.isEmpty
                            ? const Center(
                                child: Text(
                                  'নির্বাচিত ফিল্টারে কোনো শিক্ষার্থী পাওয়া যায়নি।',
                                  style: TextStyle(color: Color(0xFF64748B)),
                                ),
                              )
                            : ListView.builder(
                                padding: const EdgeInsets.all(14),
                                itemCount: filtered.length,
                                itemBuilder: (context, index) {
                                  final st = filtered[index];
                                  final pctColor = st.totalDays == 0
                                      ? const Color(0xFF94A3B8)
                                      : st.percentage >= 75
                                          ? const Color(0xFF059669)
                                          : const Color(0xFFDC2626);

                                  return Card(
                                    margin: const EdgeInsets.only(bottom: 10),
                                    child: InkWell(
                                      borderRadius: BorderRadius.circular(16),
                                      onTap: () => _openStudentDetailSheet(st),
                                      child: Padding(
                                        padding: const EdgeInsets.all(14),
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Row(
                                              children: [
                                                CircleAvatar(
                                                  radius: 18,
                                                  backgroundColor: const Color(0xFFE0E7FF),
                                                  child: Text(
                                                    '#${st.rollNumber}',
                                                    style: const TextStyle(
                                                      fontWeight: FontWeight.bold,
                                                      fontSize: 12,
                                                      color: Color(0xFF1E3A8A),
                                                    ),
                                                  ),
                                                ),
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
                                                      if (st.className != null)
                                                        Text(
                                                          '${st.className}${st.sectionName != null ? ' • ${st.sectionName}' : ''}',
                                                          style: const TextStyle(
                                                            fontSize: 11,
                                                            color: Color(0xFF64748B),
                                                          ),
                                                        ),
                                                    ],
                                                  ),
                                                ),
                                                Column(
                                                  crossAxisAlignment: CrossAxisAlignment.end,
                                                  children: [
                                                    Text(
                                                      st.totalDays > 0
                                                          ? '${st.percentage.toStringAsFixed(0)}%'
                                                          : '-',
                                                      style: TextStyle(
                                                        fontWeight: FontWeight.w800,
                                                        fontSize: 16,
                                                        color: pctColor,
                                                      ),
                                                    ),
                                                    const Text(
                                                      'বিস্তারিত ›',
                                                      style: TextStyle(
                                                        fontSize: 10,
                                                        color: Color(0xFF2563EB),
                                                      ),
                                                    ),
                                                  ],
                                                ),
                                              ],
                                            ),
                                            const SizedBox(height: 10),
                                            Wrap(
                                              spacing: 8,
                                              runSpacing: 6,
                                              children: [
                                                _CountBadge(
                                                  icon: Icons.check_circle_outline,
                                                  label: 'এসেছে: ${st.presentDays} দিন',
                                                  color: const Color(0xFF059669),
                                                ),
                                                _CountBadge(
                                                  icon: Icons.cancel_outlined,
                                                  label: 'আসেনি: ${st.absentDays} দিন',
                                                  color: const Color(0xFFDC2626),
                                                ),
                                                _CountBadge(
                                                  icon: Icons.schedule,
                                                  label: 'দেরিতে: ${st.lateDays} দিন',
                                                  color: Colors.orange.shade800,
                                                ),
                                              ],
                                            ),
                                            if (st.totalDays > 0) ...[
                                              const SizedBox(height: 10),
                                              ClipRRect(
                                                borderRadius: BorderRadius.circular(6),
                                                child: LinearProgressIndicator(
                                                  value: (st.percentage / 100.0).clamp(0.0, 1.0),
                                                  minHeight: 6,
                                                  backgroundColor: const Color(0xFFE2E8F0),
                                                  valueColor: AlwaysStoppedAnimation(pctColor),
                                                ),
                                              ),
                                            ],
                                          ],
                                        ),
                                      ),
                                    ),
                                  );
                                },
                              ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _MiniStatCard extends StatelessWidget {
  final String label;
  final String value;
  final Color color;

  const _MiniStatCard({
    required this.label,
    required this.value,
    required this.color,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            value,
            style: TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: color),
          ),
          const SizedBox(height: 2),
          Text(
            label,
            style: const TextStyle(fontSize: 10, color: Color(0xFF64748B)),
            overflow: TextOverflow.ellipsis,
          ),
        ],
      ),
    );
  }
}

class _CountBadge extends StatelessWidget {
  final IconData icon;
  final String label;
  final Color color;

  const _CountBadge({
    required this.icon,
    required this.label,
    required this.color,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 13, color: color),
          const SizedBox(width: 4),
          Text(
            label,
            style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: color),
          ),
        ],
      ),
    );
  }
}
