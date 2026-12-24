import 'package:flutter/material.dart';

import '../models/academic_models.dart';
import '../services/teacher_api_service.dart';
import 'teacher_marks_tab.dart';

class TeacherStudentsTab extends StatefulWidget {
  final List<AcademicClassModel> classes;

  const TeacherStudentsTab({
    super.key,
    required this.classes,
  });

  @override
  State<TeacherStudentsTab> createState() => _TeacherStudentsTabState();
}

class _TeacherStudentsTabState extends State<TeacherStudentsTab> {
  int? _selectedClassId;
  int? _selectedSectionId;
  final _searchCtrl = TextEditingController();

  bool _loading = true;
  String? _error;
  List<StudentModel> _students = [];

  @override
  void initState() {
    super.initState();
    _loadStudents();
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

  Future<void> _loadStudents() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    final now = DateTime.now();
    final today =
        '${now.year.toString().padLeft(4, '0')}-${now.month.toString().padLeft(2, '0')}-${now.day.toString().padLeft(2, '0')}';

    final res = await TeacherApiService.getStudents(
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
      search: _searchCtrl.text.trim().isEmpty ? null : _searchCtrl.text.trim(),
      date: today,
    );

    if (!mounted) return;
    setState(() {
      _loading = false;
      if (res.success && res.data != null) {
        _students = res.data!;
      } else {
        _students = [];
        _error = res.message;
      }
    });
  }

  void _showStudentDetail(StudentModel student) {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (ctx) => SafeArea(
        top: false,
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
            Center(
              child: Container(
                width: 40,
                height: 4,
                decoration: BoxDecoration(
                  color: const Color(0xFFCBD5E1),
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                CircleAvatar(
                  radius: 26,
                  backgroundColor: const Color(0xFFECFDF5),
                  child: Text(
                    '#${student.rollNumber}',
                    style: const TextStyle(
                      fontWeight: FontWeight.w800,
                      color: Color(0xFF059669),
                    ),
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        student.name,
                        style: const TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.bold,
                          color: Color(0xFF0F172A),
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        '${student.className ?? 'শ্রেণি'}${student.sectionName != null ? ' • ${student.sectionName}' : ''}',
                        style: const TextStyle(fontSize: 13, color: Color(0xFF64748B)),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            const Divider(),
            const SizedBox(height: 8),
            const Text(
              'একাডেমিক তথ্য',
              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: Color(0xFF059669)),
            ),
            const SizedBox(height: 4),
            _DetailRow(label: 'শ্রেণি', value: student.className ?? 'নির্ধারিত নয়'),
            if (student.sectionName != null && student.sectionName!.isNotEmpty)
              _DetailRow(label: 'শাখা', value: student.sectionName!),
            _DetailRow(label: 'রোল নম্বর', value: '#${student.rollNumber}'),
            _DetailRow(
              label: 'ভর্তি আইডি',
              value: (student.admissionNumber != null && student.admissionNumber!.isNotEmpty)
                  ? student.admissionNumber!
                  : 'দেওয়া নেই',
            ),
            _DetailRow(
              label: 'আজকের হাজিরা',
              value: _attendanceLabel(student.attendanceStatus),
            ),
            const SizedBox(height: 10),
            const Text(
              'অভিভাবক ও যোগাযোগের তথ্য',
              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: Color(0xFF059669)),
            ),
            const SizedBox(height: 4),
            _DetailRow(
              label: 'অভিভাবকের নাম',
              value: (student.guardianName != null && student.guardianName!.isNotEmpty)
                  ? student.guardianName!
                  : 'দেওয়া নেই',
            ),
            _DetailRow(
              label: 'অভিভাবকের ফোন',
              value: (student.guardianPhone != null && student.guardianPhone!.isNotEmpty)
                  ? student.guardianPhone!
                  : 'দেওয়া নেই',
            ),
            if (student.phone != null && student.phone!.isNotEmpty)
              _DetailRow(label: 'শিক্ষার্থীর ফোন', value: student.phone!),
            if (student.bloodGroup != null && student.bloodGroup!.isNotEmpty)
              _DetailRow(label: 'রক্তের গ্রুপ', value: student.bloodGroup!),
          ],
        ),
        ),
      ),
    );
  }

  String _attendanceLabel(String status) {
    switch (status.toLowerCase()) {
      case 'present':
        return 'উপস্থিত';
      case 'late':
        return 'দেরিতে উপস্থিত';
      case 'absent':
        return 'অনুপস্থিত';
      case 'leave':
        return 'ছুটিতে';
      case 'not_marked':
        return 'নেওয়া হয়নি';
      default:
        return status;
    }
  }

  Color _attendanceColor(String status) {
    switch (status.toLowerCase()) {
      case 'present':
        return const Color(0xFF059669);
      case 'late':
        return const Color(0xFFD97706);
      case 'absent':
        return const Color(0xFFDC2626);
      case 'leave':
        return const Color(0xFF4F46E5);
      default:
        return const Color(0xFF64748B);
    }
  }

  @override
  Widget build(BuildContext context) {
    final sections = _currentClass?.sections ?? const <SectionModel>[];

    return Scaffold(
      appBar: AppBar(
        title: const Text(
          'Student',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
        ),
        actions: [
          TextButton.icon(
            onPressed: () {
              Navigator.of(context).push(
                MaterialPageRoute(
                  builder: (_) => TeacherMarksTab(classes: widget.classes),
                ),
              );
            },
            icon: const Icon(Icons.grade_outlined, size: 18, color: Color(0xFF059669)),
            label: const Text(
              'নম্বর এন্ট্রি',
              style: TextStyle(
                color: Color(0xFF059669),
                fontWeight: FontWeight.bold,
              ),
            ),
          ),
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _loadStudents,
          ),
        ],
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 960),
          child: Column(
            children: [
              Container(
                color: Colors.white,
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                child: Column(
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: TextField(
                            controller: _searchCtrl,
                            onChanged: (_) => setState(() {}),
                            onSubmitted: (_) => _loadStudents(),
                            decoration: InputDecoration(
                              hintText: 'নাম, রোল বা ভর্তি আইডি দিয়ে খুঁজুন...',
                              prefixIcon: const Icon(Icons.search, color: Color(0xFF059669)),
                              suffixIcon: _searchCtrl.text.isNotEmpty
                                  ? IconButton(
                                      icon: const Icon(Icons.clear, size: 18),
                                      onPressed: () {
                                        _searchCtrl.clear();
                                        _loadStudents();
                                      },
                                    )
                                  : null,
                              filled: true,
                              fillColor: const Color(0xFFF8FAFC),
                              contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                              border: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(12),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        SizedBox(
                          height: 48,
                          child: ElevatedButton(
                            onPressed: _loadStudents,
                            style: ElevatedButton.styleFrom(
                              backgroundColor: const Color(0xFF059669),
                              foregroundColor: Colors.white,
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(12),
                              ),
                            ),
                            child: const Text('খুঁজুন'),
                          ),
                        ),
                      ],
                    ),
                    if (widget.classes.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          Expanded(
                            child: DropdownButtonFormField<int?>(
                              value: _selectedClassId,
                              isExpanded: true,
                              decoration: InputDecoration(
                                labelText: 'শ্রেণি',
                                border: OutlineInputBorder(
                                  borderRadius: BorderRadius.circular(10),
                                ),
                                contentPadding: const EdgeInsets.symmetric(
                                  horizontal: 10,
                                  vertical: 6,
                                ),
                              ),
                              items: [
                                const DropdownMenuItem<int?>(
                                  value: null,
                                  child: Text('সকল শ্রেণি'),
                                ),
                                ...widget.classes.map(
                                  (c) => DropdownMenuItem<int?>(
                                    value: c.id,
                                    child: Text(c.name),
                                  ),
                                ),
                              ],
                              onChanged: (v) {
                                setState(() {
                                  _selectedClassId = v;
                                  _selectedSectionId = null;
                                });
                                _loadStudents();
                              },
                            ),
                          ),
                          if (sections.isNotEmpty) ...[
                            const SizedBox(width: 8),
                            Expanded(
                              child: DropdownButtonFormField<int?>(
                                value: _selectedSectionId,
                                isExpanded: true,
                                decoration: InputDecoration(
                                  labelText: 'শাখা',
                                  border: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(10),
                                  ),
                                  contentPadding: const EdgeInsets.symmetric(
                                    horizontal: 10,
                                    vertical: 6,
                                  ),
                                ),
                                items: [
                                  const DropdownMenuItem<int?>(
                                    value: null,
                                    child: Text('সকল শাখা'),
                                  ),
                                  ...sections.map(
                                    (s) => DropdownMenuItem<int?>(
                                      value: s.id,
                                      child: Text(s.name),
                                    ),
                                  ),
                                ],
                                onChanged: (v) {
                                  setState(() => _selectedSectionId = v);
                                  _loadStudents();
                                },
                              ),
                            ),
                          ],
                        ],
                      ),
                    ],
                  ],
                ),
              ),
              const Divider(height: 1),
              Expanded(
                child: _loading
                    ? const Center(
                        child: CircularProgressIndicator(color: Color(0xFF059669)),
                      )
                    : _error != null
                        ? Center(
                            child: Padding(
                              padding: const EdgeInsets.all(20),
                              child: Column(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  const Icon(Icons.cloud_off_rounded, size: 44, color: Color(0xFF94A3B8)),
                                  const SizedBox(height: 10),
                                  Text(_error!, textAlign: TextAlign.center),
                                  const SizedBox(height: 12),
                                  ElevatedButton.icon(
                                    onPressed: _loadStudents,
                                    icon: const Icon(Icons.refresh, size: 16),
                                    label: const Text('পুনরায় চেষ্টা করুন'),
                                    style: ElevatedButton.styleFrom(
                                      backgroundColor: const Color(0xFF059669),
                                      foregroundColor: Colors.white,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          )
                        : _students.isEmpty
                            ? const Center(
                                child: Text(
                                  'কোনো শিক্ষার্থী পাওয়া যায়নি।',
                                  style: TextStyle(color: Color(0xFF64748B)),
                                ),
                              )
                            : RefreshIndicator(
                                onRefresh: _loadStudents,
                                child: ListView.builder(
                                  padding: const EdgeInsets.all(14),
                                  itemCount: _students.length + 1,
                                  itemBuilder: (context, index) {
                                    if (index == 0) {
                                      return Padding(
                                        padding: const EdgeInsets.only(bottom: 10, left: 2),
                                        child: Text(
                                          'মোট শিক্ষার্থী: ${_students.length} জন',
                                          style: const TextStyle(
                                            fontWeight: FontWeight.bold,
                                            fontSize: 13,
                                            color: Color(0xFF475569),
                                          ),
                                        ),
                                      );
                                    }
                                    final st = _students[index - 1];
                                    final badgeColor = _attendanceColor(st.attendanceStatus);
                                    return Card(
                                      margin: const EdgeInsets.only(bottom: 8),
                                      child: ListTile(
                                        onTap: () => _showStudentDetail(st),
                                        leading: CircleAvatar(
                                          backgroundColor: const Color(0xFFECFDF5),
                                          child: Text(
                                            '#${st.rollNumber}',
                                            style: const TextStyle(
                                              fontSize: 12,
                                              fontWeight: FontWeight.w800,
                                              color: Color(0xFF059669),
                                            ),
                                          ),
                                        ),
                                        title: Text(
                                          st.name,
                                          style: const TextStyle(
                                            fontWeight: FontWeight.bold,
                                            fontSize: 14,
                                          ),
                                        ),
                                        subtitle: Text(
                                          '${st.className ?? ''}${st.sectionName != null ? ' • ${st.sectionName}' : ''}${st.admissionNumber != null ? ' • ${st.admissionNumber}' : ''}',
                                          style: const TextStyle(
                                            fontSize: 11,
                                            color: Color(0xFF64748B),
                                          ),
                                        ),
                                        trailing: Container(
                                          padding: const EdgeInsets.symmetric(
                                            horizontal: 8,
                                            vertical: 4,
                                          ),
                                          decoration: BoxDecoration(
                                            color: badgeColor.withValues(alpha: 0.12),
                                            borderRadius: BorderRadius.circular(8),
                                          ),
                                          child: Text(
                                            _attendanceLabel(st.attendanceStatus),
                                            style: TextStyle(
                                              fontSize: 11,
                                              fontWeight: FontWeight.bold,
                                              color: badgeColor,
                                            ),
                                          ),
                                        ),
                                      ),
                                    );
                                  },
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

class _DetailRow extends StatelessWidget {
  final String label;
  final String value;

  const _DetailRow({required this.label, required this.value});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            label,
            style: const TextStyle(fontSize: 13, color: Color(0xFF64748B)),
          ),
          Text(
            value,
            style: const TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w700,
              color: Color(0xFF0F172A),
            ),
          ),
        ],
      ),
    );
  }
}
