import 'package:flutter/material.dart';

import '../localization/app_localizations.dart';
import '../models/student_hub_models.dart';
import '../services/api_service.dart';
import '../widgets/offline_sync_banner.dart';
import 'student_notification_chat_screen.dart';

class TeacherInfoScreen extends StatefulWidget {
  final int studentId;
  final String className;
  final String sectionName;

  const TeacherInfoScreen({
    super.key,
    required this.studentId,
    required this.className,
    required this.sectionName,
  });

  @override
  State<TeacherInfoScreen> createState() => _TeacherInfoScreenState();
}

class _TeacherInfoScreenState extends State<TeacherInfoScreen> {
  List<TeacherInfoItem> _teachers = [];
  bool _loading = true;
  String _search = '';

  @override
  void initState() {
    super.initState();
    _loadTeachers();
  }

  Future<void> _loadTeachers() async {
    setState(() => _loading = true);
    final list = await ApiService.getClassTeachers(studentId: widget.studentId);
    if (!mounted) return;
    setState(() {
      _teachers = list;
      _loading = false;
    });
  }

  Color _accent(String theme) {
    switch (theme) {
      case 'orange':
        return const Color(0xFFF97316);
      case 'emerald':
      case 'teal':
        return const Color(0xFF10B981);
      case 'purple':
        return const Color(0xFF7C3AED);
      default:
        return const Color(0xFF2563EB);
    }
  }

  void _openTeacherDetail(TeacherInfoItem t) {
    final color = _accent(t.colorTheme);
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
        ),
        padding: EdgeInsets.fromLTRB(20, 14, 20, MediaQuery.of(ctx).viewInsets.bottom + 24),
        child: SafeArea(
          top: false,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 44,
                  height: 4,
                  decoration: BoxDecoration(color: Colors.grey.shade300, borderRadius: BorderRadius.circular(2)),
                ),
              ),
              const SizedBox(height: 16),
              Row(
                children: [
                  CircleAvatar(
                    radius: 28,
                    backgroundColor: color.withValues(alpha: 0.14),
                    child: Text(
                      t.banglaName.isNotEmpty ? t.banglaName[0] : 'T',
                      style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold, color: color),
                    ),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          t.banglaName,
                          style: const TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                        ),
                        Text(
                          t.designation,
                          style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 16),
              _infoLine(Icons.menu_book_rounded, 'বিষয়', t.subject),
              _infoLine(Icons.school_outlined, 'শিক্ষাগত যোগ্যতা', t.qualification),
              _infoLine(Icons.meeting_room_outlined, 'কক্ষ নম্বর', t.room),
              _infoLine(Icons.schedule_rounded, 'সাক্ষাতের সময়', t.officeHours),
              _infoLine(Icons.phone_outlined, 'মোবাইল', t.phone),
              _infoLine(Icons.email_outlined, 'ইমেইল', t.email),
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton.icon(
                  onPressed: () {
                    Navigator.pop(ctx);
                    Navigator.push(
                      context,
                      MaterialPageRoute(
                        builder: (_) => const StudentNotificationChatScreen(initialTab: 1),
                      ),
                    );
                  },
                  icon: const Icon(Icons.chat_bubble_outline_rounded, size: 18),
                  label: const Text('শিক্ষককে বার্তা পাঠান', style: TextStyle(fontWeight: FontWeight.bold)),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF4F46E5),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 13),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _infoLine(IconData icon, String label, String value) {
    if (value.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 18, color: const Color(0xFF4F46E5)),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: TextStyle(fontSize: 11, color: Colors.grey.shade600)),
                Text(value, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: Color(0xFF0F172A))),
              ],
            ),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final q = _search.trim().toLowerCase();
    final filtered = _teachers.where((t) {
      if (q.isEmpty) return true;
      return t.banglaName.toLowerCase().contains(q) ||
          t.name.toLowerCase().contains(q) ||
          t.subject.toLowerCase().contains(q);
    }).toList();

    final classTeacher = _teachers.where((t) => t.isClassTeacher).firstOrNull;

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(AppLanguage.t('Teacher Information', 'শিক্ষক পরিচিতি'), style: const TextStyle(fontWeight: FontWeight.bold)),
      ),
      body: Column(
        children: [
          const StudentOfflineSyncBanner(),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            child: TextField(
              onChanged: (v) => setState(() => _search = v),
              decoration: InputDecoration(
                hintText: AppLanguage.t('Search by subject or teacher name...', 'বিষয় বা শিক্ষকের নাম দিয়ে খুঁজুন...'),
                prefixIcon: const Icon(Icons.search_rounded, size: 20),
                filled: true,
                fillColor: Colors.white,
                contentPadding: const EdgeInsets.symmetric(vertical: 10),
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(14),
                  borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                ),
                enabledBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(14),
                  borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                ),
              ),
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : ListView(
                    padding: const EdgeInsets.fromLTRB(16, 4, 16, 20),
                    children: [
                      if (classTeacher != null && q.isEmpty) ...[
                        Container(
                          margin: const EdgeInsets.only(bottom: 16),
                          padding: const EdgeInsets.all(16),
                          decoration: BoxDecoration(
                            gradient: const LinearGradient(
                              colors: [Color(0xFF1E3A8A), Color(0xFF2563EB)],
                              begin: Alignment.topLeft,
                              end: Alignment.bottomRight,
                            ),
                            borderRadius: BorderRadius.circular(20),
                          ),
                          child: InkWell(
                            onTap: () => _openTeacherDetail(classTeacher),
                            child: Row(
                              children: [
                                CircleAvatar(
                                  radius: 26,
                                  backgroundColor: Colors.white.withValues(alpha: 0.2),
                                  child: const Icon(Icons.star_rounded, color: Color(0xFFFDE68A), size: 28),
                                ),
                                const SizedBox(width: 14),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        '${AppLanguage.t('Class Teacher', 'শ্রেণি শিক্ষক')} • ${widget.className} (${widget.sectionName})',
                                        style: const TextStyle(
                                          color: Color(0xFFBFDBFE),
                                          fontSize: 11,
                                          fontWeight: FontWeight.w600,
                                        ),
                                      ),
                                      const SizedBox(height: 2),
                                      Text(
                                        AppLanguage.isBangla ? classTeacher.banglaName : classTeacher.name,
                                        style: const TextStyle(
                                          color: Colors.white,
                                          fontSize: 16,
                                          fontWeight: FontWeight.bold,
                                        ),
                                      ),
                                      Text(
                                        '${classTeacher.subject} • ${classTeacher.room}',
                                        style: const TextStyle(color: Color(0xFFDBEAFE), fontSize: 12),
                                      ),
                                    ],
                                  ),
                                ),
                                const Icon(Icons.chevron_right_rounded, color: Colors.white),
                              ],
                            ),
                          ),
                        ),
                      ],
                      Text(
                        AppLanguage.t(
                          'Subject-wise Teachers (${filtered.length})',
                          'বিষয়ভিত্তিক শিক্ষক তালিকা (${filtered.length} জন)',
                        ),
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Color(0xFF0F172A)),
                      ),
                      const SizedBox(height: 10),
                      ...filtered.map((t) {
                        final color = _accent(t.colorTheme);
                        return Container(
                          margin: const EdgeInsets.only(bottom: 10),
                          decoration: BoxDecoration(
                            color: Colors.white,
                            borderRadius: BorderRadius.circular(16),
                            border: Border.all(color: const Color(0xFFE2E8F0)),
                          ),
                          child: InkWell(
                            borderRadius: BorderRadius.circular(16),
                            onTap: () => _openTeacherDetail(t),
                            child: Padding(
                              padding: const EdgeInsets.all(14),
                              child: Row(
                                children: [
                                  CircleAvatar(
                                    radius: 24,
                                    backgroundColor: color.withValues(alpha: 0.12),
                                    child: Text(
                                      t.banglaName.isNotEmpty ? t.banglaName[0] : 'T',
                                      style: TextStyle(color: color, fontWeight: FontWeight.bold, fontSize: 18),
                                    ),
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Container(
                                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                          decoration: BoxDecoration(
                                            color: color.withValues(alpha: 0.1),
                                            borderRadius: BorderRadius.circular(6),
                                          ),
                                          child: Text(
                                            t.subject,
                                            style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: color),
                                          ),
                                        ),
                                        const SizedBox(height: 5),
                                        Text(
                                          AppLanguage.isBangla ? t.banglaName : t.name,
                                          style: const TextStyle(
                                            fontWeight: FontWeight.bold,
                                            fontSize: 15,
                                            color: Color(0xFF0F172A),
                                          ),
                                        ),
                                        Text(
                                          '${t.designation} • ${t.room}',
                                          style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                                        ),
                                      ],
                                    ),
                                  ),
                                  const Icon(Icons.info_outline_rounded, color: Color(0xFF64748B), size: 20),
                                ],
                              ),
                            ),
                          ),
                        );
                      }),
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}
