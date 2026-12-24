import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../services/teacher_api_service.dart';
import 'guardian_communication_screen.dart';

class AbsentStudentReportScreen extends StatefulWidget {
  final List<AcademicClassModel> classes;

  const AbsentStudentReportScreen({
    super.key,
    required this.classes,
  });

  @override
  State<AbsentStudentReportScreen> createState() => _AbsentStudentReportScreenState();
}

class _AbsentStudentReportScreenState extends State<AbsentStudentReportScreen> {
  int? _selectedClassId;
  int? _selectedSectionId;
  DateTime _selectedDate = DateTime.now();
  bool _loading = true;
  bool _notifyingAll = false;
  List<StudentModel> _allStudents = [];

  @override
  void initState() {
    super.initState();
    _selectedClassId = widget.classes.isNotEmpty ? widget.classes.first.id : null;
    _loadStudents();
  }

  AcademicClassModel? get _currentClass {
    for (final c in widget.classes) {
      if (c.id == _selectedClassId) return c;
    }
    return null;
  }

  String get _dateString =>
      '${_selectedDate.year.toString().padLeft(4, '0')}-${_selectedDate.month.toString().padLeft(2, '0')}-${_selectedDate.day.toString().padLeft(2, '0')}';

  Future<void> _loadStudents() async {
    setState(() => _loading = true);
    final res = await TeacherApiService.getStudents(
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
      date: _dateString,
      mode: 'class',
    );
    if (!mounted) return;
    setState(() {
      _loading = false;
      if (res.success && res.data != null) {
        _allStudents = res.data!;
      } else {
        _allStudents = [];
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

  Future<void> _notifyAllAbsentGuardians(List<StudentModel> absentStudents) async {
    if (absentStudents.isEmpty || _notifyingAll) return;
    setState(() => _notifyingAll = true);
    final res = await TeacherApiService.notifyAbsentGuardians(
      date: _dateString,
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
      studentIds: absentStudents.map((s) => s.id).toList(),
    );
    if (!mounted) return;
    setState(() => _notifyingAll = false);
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        behavior: SnackBarBehavior.floating,
        backgroundColor: res.success ? const Color(0xFF059669) : const Color(0xFFDC2626),
        content: Text(res.message),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final sections = _currentClass?.sections ?? const <SectionModel>[];
    final absentStudents = _allStudents.where((s) => s.attendanceStatus == 'absent').toList();
    final presentCount = _allStudents
        .where((s) => s.attendanceStatus == 'present' || s.attendanceStatus == 'late')
        .length;

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Absent Student Report', 'অনুপস্থিত শিক্ষার্থী রিপোর্ট'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
        ),
        actions: [
          TextButton.icon(
            onPressed: _pickDate,
            icon: const Icon(Icons.calendar_today_outlined, size: 16, color: Color(0xFFDC2626)),
            label: Text(
              _dateString,
              style: const TextStyle(color: Color(0xFFDC2626), fontWeight: FontWeight.bold),
            ),
          ),
        ],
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
                    child: DropdownButtonFormField<int>(
                      value: widget.classes.any((c) => c.id == _selectedClassId)
                          ? _selectedClassId
                          : null,
                      isExpanded: true,
                      decoration: InputDecoration(
                        labelText: 'শ্রেণি',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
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
                        _loadStudents();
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
                          _loadStudents();
                        },
                      ),
                    ),
                  ],
                ],
              ),
            ),
          // Summary Strip
          Container(
            margin: const EdgeInsets.all(14),
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                colors: [Color(0xFF991B1B), Color(0xFFDC2626)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.circular(18),
            ),
            child: Row(
              children: [
                const Icon(Icons.person_off_rounded, color: Colors.white, size: 32),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        TeacherLanguage.t(
                          'Absent Students: ${absentStudents.length}',
                          'অনুপস্থিত শিক্ষার্থী: ${absentStudents.length} জন',
                        ),
                        style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 16),
                      ),
                      Text(
                        TeacherLanguage.t(
                          'Date: $_dateString • Present: $presentCount / Total: ${_allStudents.length}',
                          'তারিখ: $_dateString • উপস্থিত: $presentCount / মোট: ${_allStudents.length}',
                        ),
                        style: const TextStyle(color: Color(0xFFFECACA), fontSize: 12),
                      ),
                      if (absentStudents.isNotEmpty) ...[
                        const SizedBox(height: 10),
                        ElevatedButton.icon(
                          onPressed: _notifyingAll ? null : () => _notifyAllAbsentGuardians(absentStudents),
                          icon: _notifyingAll
                              ? const SizedBox(
                                  width: 14,
                                  height: 14,
                                  child: CircularProgressIndicator(strokeWidth: 2, color: Color(0xFF991B1B)),
                                )
                              : const Icon(Icons.notifications_active_rounded, size: 16),
                          label: Text(
                            _notifyingAll
                                ? 'নোটিফিকেশন পাঠানো হচ্ছে...'
                                : 'সকল অনুপস্থিত অভিভাবককে নোটিফিকেশন পাঠান',
                            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                          ),
                          style: ElevatedButton.styleFrom(
                            backgroundColor: Colors.white,
                            foregroundColor: const Color(0xFF991B1B),
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              ],
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator(color: Color(0xFFDC2626)))
                : absentStudents.isEmpty
                    ? Center(
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(Icons.check_circle_outline_rounded, size: 54, color: Colors.green.shade400),
                            const SizedBox(height: 10),
                            const Text(
                              'নির্বাচিত তারিখে কোনো অনুপস্থিত শিক্ষার্থী নেই!',
                              style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                            ),
                          ],
                        ),
                      )
                    : ListView.builder(
                        padding: const EdgeInsets.fromLTRB(14, 0, 14, 20),
                        itemCount: absentStudents.length,
                        itemBuilder: (_, idx) {
                          final st = absentStudents[idx];
                          return Card(
                            margin: const EdgeInsets.only(bottom: 10),
                            child: Padding(
                              padding: const EdgeInsets.all(14),
                              child: Row(
                                children: [
                                  CircleAvatar(
                                    backgroundColor: const Color(0xFFFEE2E2),
                                    child: Text(
                                      '#${st.rollNumber}',
                                      style: const TextStyle(
                                        color: Color(0xFFDC2626),
                                        fontWeight: FontWeight.bold,
                                        fontSize: 12,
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
                                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                        ),
                                        Text(
                                          'অভিভাবক: ${st.guardianName ?? 'তথ্য নেই'} (${st.guardianPhone ?? '-'})',
                                          style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                                        ),
                                      ],
                                    ),
                                  ),
                                  OutlinedButton.icon(
                                    onPressed: () {
                                      Navigator.of(context).push(
                                        MaterialPageRoute(
                                          builder: (_) => GuardianCommunicationScreen(
                                            classes: widget.classes,
                                            preselectedStudent: st,
                                            prefilledMessage:
                                                'আপনার সন্তান ${st.name} ($_dateString) তারিখে ক্লাসে অনুপস্থিত রয়েছে। অনুগ্রহ করে কারণ জানান।',
                                          ),
                                        ),
                                      );
                                    },
                                    icon: const Icon(Icons.notifications_active_outlined, size: 15),
                                    label: const Text('অভিভাবক', style: TextStyle(fontSize: 11)),
                                    style: OutlinedButton.styleFrom(
                                      foregroundColor: const Color(0xFFDC2626),
                                      side: const BorderSide(color: Color(0xFFFECACA)),
                                    ),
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
    );
  }
}
