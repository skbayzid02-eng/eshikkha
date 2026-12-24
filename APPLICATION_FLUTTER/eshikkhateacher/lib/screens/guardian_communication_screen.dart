import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../services/offline_sync_manager.dart';
import '../services/teacher_api_service.dart';

class GuardianCommunicationScreen extends StatefulWidget {
  final List<AcademicClassModel> classes;
  final StudentModel? preselectedStudent;
  final String? prefilledMessage;

  const GuardianCommunicationScreen({
    super.key,
    required this.classes,
    this.preselectedStudent,
    this.prefilledMessage,
  });

  @override
  State<GuardianCommunicationScreen> createState() => _GuardianCommunicationScreenState();
}

class _GuardianCommunicationScreenState extends State<GuardianCommunicationScreen> {
  static const _storageKey = 'guardian_sent_messages_v1';

  int? _selectedClassId;
  int? _selectedSectionId;
  List<StudentModel> _students = [];
  bool _loadingStudents = false;
  List<Map<String, dynamic>> _sentMessages = [];

  static const _templates = [
    ('অনুপস্থিতি সংক্রান্ত', 'আপনার সন্তান আজ ক্লাসে অনুপস্থিত রয়েছে। অনুগ্রহ করে অনুপস্থিতির কারণ জানান।'),
    ('হোমওয়ার্ক অসম্পূর্ণ', 'আপনার সন্তানের আজকের নির্ধারিত হোমওয়ার্ক অসম্পূর্ণ ছিল। বাসায় নিয়মিত পড়াশোনায় উৎসাহিত করুন।'),
    ('পরীক্ষার প্রস্তুতি', 'আসন্ন পরীক্ষার জন্য সিলেবাস অনুযায়ী প্রস্তুতি নেওয়ার অনুরোধ করা হলো।'),
    ('চমৎকার অগ্রগতি', 'আপনার সন্তান ক্লাসে ও পড়াশোনায় অত্যন্ত ভালো অগ্রগতি করছে। অভিনন্দন!'),
    ('অভিভাবক সাক্ষাৎ', 'শিক্ষার্থীর পড়াশোনার বিষয়ে আলোচনার জন্য আগামী কার্যদিবসে বিদ্যালয়ে যোগাযোগ করার অনুরোধ রইলো।'),
  ];

  @override
  void initState() {
    super.initState();
    _selectedClassId = widget.preselectedStudent?.academicClassId ??
        (widget.classes.isNotEmpty ? widget.classes.first.id : null);
    _selectedSectionId = widget.preselectedStudent?.sectionId;
    _loadSentMessages();
    _loadStudents();
    if (widget.preselectedStudent != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) {
          _openComposeModal(
            widget.preselectedStudent!,
            initialMessage: widget.prefilledMessage,
          );
        }
      });
    }
  }

  void _loadSentMessages() {
    final saved = OfflineSyncManager.readLocalJsonList(_storageKey);
    if (saved != null) {
      _sentMessages = saved;
    } else {
      _sentMessages = [
        {
          'id': 'gm_1',
          'student_name': 'তানভীর আহমেদ',
          'guardian_name': 'মোঃ রফিকুল ইসলাম',
          'guardian_phone': '01711-000000',
          'category': 'চমৎকার অগ্রগতি',
          'message': 'আজকের ক্লাস টেস্টে চমৎকার ফলাফল করেছে।',
          'sent_at': 'গতকাল, ০২:৩০ PM',
          'status': 'synced',
        },
      ];
    }
  }

  AcademicClassModel? get _currentClass {
    for (final c in widget.classes) {
      if (c.id == _selectedClassId) return c;
    }
    return null;
  }

  Future<void> _loadStudents() async {
    setState(() => _loadingStudents = true);
    final res = await TeacherApiService.getStudents(
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
    );
    if (!mounted) return;
    setState(() {
      _loadingStudents = false;
      if (res.success && res.data != null && res.data!.isNotEmpty) {
        _students = res.data!;
      } else {
        _students = [
          StudentModel(
            id: 101,
            name: 'তানভীর আহমেদ',
            rollNumber: 1,
            academicClassId: _selectedClassId,
            className: _currentClass?.name ?? 'দশম শ্রেণি',
            guardianName: 'মোঃ রফিকুল ইসলাম',
            guardianPhone: '01711-000001',
          ),
          StudentModel(
            id: 102,
            name: 'সাদিয়া আফরিন',
            rollNumber: 2,
            academicClassId: _selectedClassId,
            className: _currentClass?.name ?? 'দশম শ্রেণি',
            guardianName: 'মিসেস সালমা খাতুন',
            guardianPhone: '01711-000002',
          ),
          StudentModel(
            id: 103,
            name: 'রাফিউল করিম',
            rollNumber: 5,
            academicClassId: _selectedClassId,
            className: _currentClass?.name ?? 'দশম শ্রেণি',
            guardianName: 'মোঃ কামরুল ইসলাম',
            guardianPhone: '01711-000005',
          ),
        ];
      }
    });
  }

  void _openComposeModal(StudentModel student, {String? initialMessage}) {
    final msgCtrl = TextEditingController(text: initialMessage ?? '');
    String selectedCategory = 'অনুপস্থিতি সংক্রান্ত';

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) => Padding(
          padding: EdgeInsets.fromLTRB(20, 16, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  'অভিভাবককে বার্তা পাঠান',
                  style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                ),
                const SizedBox(height: 4),
                Text(
                  'শিক্ষার্থী: ${student.name} (রোল #${student.rollNumber}) • অভিভাবক: ${student.guardianName ?? 'অভিভাবক'} (${student.guardianPhone ?? 'নম্বর নেই'})',
                  style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                ),
                const SizedBox(height: 12),
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: _templates.map((t) {
                    final sel = selectedCategory == t.$1;
                    return ActionChip(
                      label: Text(
                        t.$1,
                        style: TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: sel ? Colors.white : const Color(0xFF059669),
                        ),
                      ),
                      backgroundColor: sel ? const Color(0xFF059669) : const Color(0xFFECFDF5),
                      visualDensity: VisualDensity.compact,
                      onPressed: () {
                        setSheetState(() {
                          selectedCategory = t.$1;
                          msgCtrl.text = t.$2;
                        });
                      },
                    );
                  }).toList(),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: msgCtrl,
                  maxLines: 4,
                  decoration: InputDecoration(
                    labelText: 'অভিভাবকের জন্য বার্তা *',
                    hintText: 'প্রয়োজনীয় বার্তা লিখুন...',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 14),
                ElevatedButton.icon(
                  onPressed: () {
                    final text = msgCtrl.text.trim();
                    if (text.isEmpty) return;
                    final isOnline = OfflineSyncManager.status.value.isOnline;
                    final record = {
                      'id': 'gm_${DateTime.now().millisecondsSinceEpoch}',
                      'student_id': student.id,
                      'student_name': student.name,
                      'guardian_name': student.guardianName ?? 'অভিভাবক',
                      'guardian_phone': student.guardianPhone ?? '-',
                      'category': selectedCategory,
                      'message': text,
                      'sent_at': 'এইমাত্র',
                      'status': isOnline ? 'synced' : 'pending',
                    };
                    setState(() => _sentMessages.insert(0, record));
                    OfflineSyncManager.saveLocalJsonList(_storageKey, _sentMessages);
                    if (isOnline) {
                      OfflineSyncManager.recordSyncedItem(
                        entityType: 'guardian_message',
                        title: 'অভিভাবক বার্তা: ${student.name}',
                        detail: text,
                      );
                    } else {
                      OfflineSyncManager.enqueueMutation(
                        entityType: 'guardian_message',
                        title: 'অভিভাবক বার্তা: ${student.name}',
                        detail: text,
                        payload: record,
                      );
                    }
                    Navigator.of(ctx).pop();
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(
                        behavior: SnackBarBehavior.floating,
                        backgroundColor: const Color(0xFF059669),
                        content: Text(
                          isOnline
                              ? '${student.name}-এর অভিভাবকের কাছে বার্তা পাঠানো হয়েছে!'
                              : 'অফলাইনে সংরক্ষিত — নেট ফিরলে অভিভাবকের কাছে সিঙ্ক হবে।',
                        ),
                      ),
                    );
                  },
                  icon: const Icon(Icons.send_rounded, size: 18),
                  label: const Text('অভিভাবককে পাঠান', style: TextStyle(fontWeight: FontWeight.bold)),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF059669),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final sections = _currentClass?.sections ?? const <SectionModel>[];

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        backgroundColor: const Color(0xFFF8FAFC),
        appBar: AppBar(
          title: Text(
            TeacherLanguage.t('Guardian Communication', 'অভিভাবক যোগাযোগ'),
            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
          ),
          bottom: TabBar(
            labelColor: const Color(0xFF059669),
            unselectedLabelColor: const Color(0xFF64748B),
            indicatorColor: const Color(0xFF059669),
            tabs: [
              Tab(text: TeacherLanguage.t('Students & Guardians', 'শিক্ষার্থী ও অভিভাবক')),
              Tab(text: '${TeacherLanguage.t('Sent Messages', 'পাঠানো বার্তা')} (${_sentMessages.length})'),
            ],
          ),
        ),
        body: TabBarView(
          children: [
            Column(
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
                Expanded(
                  child: _loadingStudents
                      ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
                      : ListView.builder(
                          padding: const EdgeInsets.all(14),
                          itemCount: _students.length,
                          itemBuilder: (_, idx) {
                            final st = _students[idx];
                            return Card(
                              margin: const EdgeInsets.only(bottom: 10),
                              child: ListTile(
                                leading: CircleAvatar(
                                  backgroundColor: const Color(0xFFECFDF5),
                                  child: Text(
                                    '#${st.rollNumber}',
                                    style: const TextStyle(
                                      color: Color(0xFF059669),
                                      fontWeight: FontWeight.bold,
                                      fontSize: 12,
                                    ),
                                  ),
                                ),
                                title: Text(st.name, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                                subtitle: Text(
                                  'অভিভাবক: ${st.guardianName ?? 'তথ্য নেই'} • ${st.guardianPhone ?? '-'}',
                                  style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                                ),
                                trailing: ElevatedButton.icon(
                                  onPressed: () => _openComposeModal(st),
                                  icon: const Icon(Icons.message_outlined, size: 15),
                                  label: const Text('বার্তা', style: TextStyle(fontSize: 12)),
                                  style: ElevatedButton.styleFrom(
                                    backgroundColor: const Color(0xFF059669),
                                    foregroundColor: Colors.white,
                                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                  ),
                                ),
                              ),
                            );
                          },
                        ),
                ),
              ],
            ),
            ListView.builder(
              padding: const EdgeInsets.all(14),
              itemCount: _sentMessages.length,
              itemBuilder: (_, idx) {
                final m = _sentMessages[idx];
                final isPending = m['status'] == 'pending';
                return Card(
                  margin: const EdgeInsets.only(bottom: 10),
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                '${m['student_name']} → ${m['guardian_name']}',
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                              ),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                              decoration: BoxDecoration(
                                color: isPending ? const Color(0xFFFEF3C7) : const Color(0xFFECFDF5),
                                borderRadius: BorderRadius.circular(8),
                              ),
                              child: Text(
                                isPending ? 'অপেক্ষায়' : 'পাঠানো হয়েছে',
                                style: TextStyle(
                                  fontSize: 10,
                                  fontWeight: FontWeight.bold,
                                  color: isPending ? const Color(0xFF92400E) : const Color(0xFF065F46),
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 4),
                        Text(
                          '${m['category']} • ${m['sent_at']}',
                          style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          (m['message'] ?? '').toString(),
                          style: const TextStyle(fontSize: 13, color: Color(0xFF334155)),
                        ),
                      ],
                    ),
                  ),
                );
              },
            ),
          ],
        ),
      ),
    );
  }
}
