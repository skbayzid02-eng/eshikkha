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
  int? _selectedClassId;
  int? _selectedSectionId;
  List<StudentModel> _students = [];
  bool _loadingStudents = false;
  String? _studentsError;

  List<Map<String, dynamic>> _sentMessages = [];
  bool _loadingMessages = false;
  String? _messagesError;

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

  AcademicClassModel? get _currentClass {
    for (final c in widget.classes) {
      if (c.id == _selectedClassId) return c;
    }
    return null;
  }

  Future<void> _loadSentMessages() async {
    setState(() {
      _loadingMessages = true;
      _messagesError = null;
    });
    final res = await TeacherApiService.getGuardianMessages();
    if (!mounted) return;

    // Also include any pending offline guardian_message items from outbox
    final pendingOutbox = OfflineSyncManager.getOutbox()
        .where((i) => i['entity_type'] == 'guardian_message')
        .map((i) {
          final p = i['payload'] is Map<String, dynamic>
              ? i['payload'] as Map<String, dynamic>
              : const <String, dynamic>{};
          return <String, dynamic>{
            'id': i['client_mutation_id'] ?? 'pending',
            'student_id': p['student_id'],
            'student_name': p['student_name'] ?? 'শিক্ষার্থী #${p['student_id'] ?? ''}',
            'guardian_name': p['guardian_name'] ?? 'অভিভাবক',
            'category': p['category'] ?? 'অভিভাবক যোগাযোগ',
            'message': p['message'] ?? '',
            'sent_at': i['client_updated_at'] ?? 'অপেক্ষায়',
            'status': 'pending',
          };
        })
        .toList();

    setState(() {
      _loadingMessages = false;
      if (res.success && res.data != null) {
        _sentMessages = [...pendingOutbox, ...res.data!];
      } else {
        _sentMessages = pendingOutbox;
        _messagesError = res.message;
      }
    });
  }

  Future<void> _loadStudents() async {
    setState(() {
      _loadingStudents = true;
      _studentsError = null;
    });
    final res = await TeacherApiService.getStudents(
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
    );
    if (!mounted) return;
    setState(() {
      _loadingStudents = false;
      if (res.success && res.data != null) {
        _students = res.data!;
      } else {
        _students = [];
        _studentsError = res.message;
      }
    });
  }

  void _openComposeModal(StudentModel student, {String? initialMessage}) {
    final msgCtrl = TextEditingController(text: initialMessage ?? '');
    String selectedCategory = 'অনুপস্থিতি সংক্রান্ত';
    bool sending = false;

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
                const Text(
                  'অভিভাবককে বার্তা পাঠান',
                  style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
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
                  onPressed: sending
                      ? null
                      : () async {
                          final text = msgCtrl.text.trim();
                          if (text.isEmpty) return;
                          setSheetState(() => sending = true);

                          final res = await TeacherApiService.sendGuardianMessage(
                            studentId: student.id,
                            category: selectedCategory,
                            message: text,
                          );

                          if (!ctx.mounted) return;
                          setSheetState(() => sending = false);

                          if (res.success || res.isOfflinePending) {
                            Navigator.of(ctx).pop();
                            if (mounted) {
                              ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(
                                  behavior: SnackBarBehavior.floating,
                                  backgroundColor: res.isOfflinePending
                                      ? const Color(0xFFD97706)
                                      : const Color(0xFF059669),
                                  content: Text(res.message),
                                ),
                              );
                              await _loadSentMessages();
                            }
                          } else {
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(
                                behavior: SnackBarBehavior.floating,
                                backgroundColor: const Color(0xFFDC2626),
                                content: Text(res.message),
                              ),
                            );
                          }
                        },
                  icon: sending
                      ? const SizedBox(
                          width: 16,
                          height: 16,
                          child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                        )
                      : const Icon(Icons.send_rounded, size: 18),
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

  Widget _buildStatusChip(String status) {
    final bool isPending = status == 'pending';
    final bool isRead = status == 'read';
    final Color bg = isPending
        ? const Color(0xFFFEF3C7)
        : (isRead ? const Color(0xFFDBEAFE) : const Color(0xFFECFDF5));
    final Color fg = isPending
        ? const Color(0xFF92400E)
        : (isRead ? const Color(0xFF1D4ED8) : const Color(0xFF065F46));
    final String label = isPending ? 'অপেক্ষায় (Pending)' : (isRead ? 'পঠিত ✓✓' : 'পৌঁছেছে ✓');

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(8)),
      child: Text(
        label,
        style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: fg),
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
          actions: [
            IconButton(
              icon: const Icon(Icons.refresh),
              onPressed: () {
                _loadStudents();
                _loadSentMessages();
              },
            ),
          ],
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
                      : _studentsError != null
                          ? Center(
                              child: Padding(
                                padding: const EdgeInsets.all(24),
                                child: Column(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    const Icon(Icons.cloud_off_rounded, size: 46, color: Color(0xFF94A3B8)),
                                    const SizedBox(height: 10),
                                    Text(_studentsError!, textAlign: TextAlign.center),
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
                                    'এই শ্রেণিতে কোনো শিক্ষার্থী পাওয়া যায়নি।',
                                    style: TextStyle(color: Color(0xFF64748B)),
                                  ),
                                )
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
            _loadingMessages
                ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
                : _sentMessages.isEmpty
                    ? Center(
                        child: Padding(
                          padding: const EdgeInsets.all(24),
                          child: Text(
                            _messagesError ?? 'এখনো কোনো অভিভাবক বার্তা পাঠানো হয়নি।',
                            textAlign: TextAlign.center,
                            style: const TextStyle(color: Color(0xFF64748B)),
                          ),
                        ),
                      )
                    : ListView.builder(
                        padding: const EdgeInsets.all(14),
                        itemCount: _sentMessages.length,
                        itemBuilder: (_, idx) {
                          final m = _sentMessages[idx];
                          final status = (m['status'] ?? 'delivered').toString();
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
                                      _buildStatusChip(status),
                                    ],
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    '${m['category']} • ${m['sent_at'] ?? ''}',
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
