import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../services/offline_sync_manager.dart';

class ClassNoticeComposerScreen extends StatefulWidget {
  final List<AcademicClassModel> classes;

  const ClassNoticeComposerScreen({
    super.key,
    required this.classes,
  });

  @override
  State<ClassNoticeComposerScreen> createState() => _ClassNoticeComposerScreenState();
}

class _ClassNoticeComposerScreenState extends State<ClassNoticeComposerScreen> {
  static const _storageKey = 'teacher_class_notices_v1';
  late List<Map<String, dynamic>> _notices;

  @override
  void initState() {
    super.initState();
    _loadNotices();
  }

  void _loadNotices() {
    final saved = OfflineSyncManager.readLocalJsonList(_storageKey);
    if (saved != null && saved.isNotEmpty) {
      _notices = saved;
    } else {
      final cls = widget.classes.isNotEmpty ? widget.classes.first.name : 'দশম শ্রেণি';
      _notices = [
        {
          'id': 'tn_1',
          'class_name': cls,
          'section_name': 'সকল শাখা',
          'category': 'urgent',
          'title': 'আগামী রবিবারের ক্লাস টেস্ট ও খাতা জমা',
          'body': 'সকল শিক্ষার্থীকে অধ্যায় ৩ এর প্রস্তুতি নিয়ে নির্ধারিত সময়ে উপস্থিত থাকার নির্দেশ দেওয়া হলো।',
          'published_at': 'আজ, ০৯:০০ AM',
          'status': 'synced',
        },
      ];
    }
  }

  void _openCreateNoticeModal() {
    int? selectedClassId = widget.classes.isNotEmpty ? widget.classes.first.id : null;
    int? selectedSectionId;
    String category = 'class';
    final titleCtrl = TextEditingController();
    final bodyCtrl = TextEditingController();

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) {
          AcademicClassModel? currentClass;
          for (final c in widget.classes) {
            if (c.id == selectedClassId) {
              currentClass = c;
              break;
            }
          }
          final sections = currentClass?.sections ?? const <SectionModel>[];

          return Padding(
            padding: EdgeInsets.fromLTRB(20, 16, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Text('ক্লাসভিত্তিক নোটিশ পাঠান', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 12),
                  if (widget.classes.isNotEmpty) ...[
                    DropdownButtonFormField<int>(
                      value: selectedClassId,
                      decoration: InputDecoration(
                        labelText: 'শ্রেণি নির্বাচন *',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                      items: widget.classes
                          .map((c) => DropdownMenuItem(value: c.id, child: Text(c.name)))
                          .toList(),
                      onChanged: (v) {
                        setSheetState(() {
                          selectedClassId = v;
                          selectedSectionId = null;
                        });
                      },
                    ),
                    if (sections.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      DropdownButtonFormField<int?>(
                        value: selectedSectionId,
                        decoration: InputDecoration(
                          labelText: 'শাখা (ঐচ্ছিক)',
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                        ),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('সকল শাখা')),
                          ...sections.map((s) => DropdownMenuItem<int?>(value: s.id, child: Text(s.name))),
                        ],
                        onChanged: (v) => setSheetState(() => selectedSectionId = v),
                      ),
                    ],
                    const SizedBox(height: 10),
                  ],
                  SegmentedButton<String>(
                    segments: const [
                      ButtonSegment(value: 'class', label: Text('ক্লাস', style: TextStyle(fontSize: 11))),
                      ButtonSegment(value: 'exam', label: Text('পরীক্ষা', style: TextStyle(fontSize: 11))),
                      ButtonSegment(value: 'urgent', label: Text('জরুরি', style: TextStyle(fontSize: 11))),
                    ],
                    selected: {category},
                    onSelectionChanged: (s) => setSheetState(() => category = s.first),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: titleCtrl,
                    decoration: InputDecoration(
                      labelText: 'নোটিশের শিরোনাম *',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: bodyCtrl,
                    maxLines: 3,
                    decoration: InputDecoration(
                      labelText: 'বিস্তারিত নোটিশ *',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 14),
                  ElevatedButton.icon(
                    onPressed: () {
                      if (titleCtrl.text.trim().isEmpty || bodyCtrl.text.trim().isEmpty) return;
                      String secName = 'সকল শাখা';
                      for (final s in sections) {
                        if (s.id == selectedSectionId) {
                          secName = s.name;
                          break;
                        }
                      }
                      final isOnline = OfflineSyncManager.status.value.isOnline;
                      final item = {
                        'id': 'tn_${DateTime.now().millisecondsSinceEpoch}',
                        'academic_class_id': selectedClassId,
                        'section_id': selectedSectionId,
                        'class_name': currentClass?.name ?? 'নির্বাচিত শ্রেণি',
                        'section_name': secName,
                        'category': category,
                        'title': titleCtrl.text.trim(),
                        'body': bodyCtrl.text.trim(),
                        'published_at': 'এইমাত্র',
                        'status': isOnline ? 'synced' : 'pending',
                      };
                      setState(() => _notices.insert(0, item));
                      OfflineSyncManager.saveLocalJsonList(_storageKey, _notices);
                      if (isOnline) {
                        OfflineSyncManager.recordSyncedItem(
                          entityType: 'class_notice',
                          title: 'নোটিশ: ${item['title']}',
                          detail: '${item['class_name']} ($secName)',
                        );
                      } else {
                        OfflineSyncManager.enqueueMutation(
                          entityType: 'class_notice',
                          title: 'নোটিশ: ${item['title']}',
                          detail: '${item['class_name']} ($secName)',
                          payload: item,
                        );
                      }
                      Navigator.of(ctx).pop();
                      ScaffoldMessenger.of(context).showSnackBar(
                        SnackBar(
                          behavior: SnackBarBehavior.floating,
                          backgroundColor: const Color(0xFF059669),
                          content: Text(
                            isOnline
                                ? 'ক্লাসভিত্তিক নোটিশ প্রকাশিত হয়েছে!'
                                : 'অফলাইনে সংরক্ষিত — নেট ফিরলে সিঙ্ক হবে।',
                          ),
                        ),
                      );
                    },
                    icon: const Icon(Icons.campaign_rounded, size: 18),
                    label: const Text('নোটিশ প্রকাশ করুন', style: TextStyle(fontWeight: FontWeight.bold)),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFF4F46E5),
                      foregroundColor: Colors.white,
                      padding: const EdgeInsets.symmetric(vertical: 14),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Class-wise Notice', 'ক্লাসভিত্তিক নোটিশ'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
        ),
      ),
      body: ListView.builder(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 90),
        itemCount: _notices.length,
        itemBuilder: (_, idx) {
          final n = _notices[idx];
          final cat = (n['category'] ?? 'class').toString();
          final color = cat == 'urgent'
              ? const Color(0xFFDC2626)
              : (cat == 'exam' ? const Color(0xFFD97706) : const Color(0xFF4F46E5));
          final catLabel = cat == 'urgent' ? 'জরুরি' : (cat == 'exam' ? 'পরীক্ষা' : 'ক্লাস');
          final isPending = n['status'] == 'pending';

          return Card(
            margin: const EdgeInsets.only(bottom: 10),
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                        decoration: BoxDecoration(
                          color: color.withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          catLabel,
                          style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: color),
                        ),
                      ),
                      const SizedBox(width: 6),
                      Expanded(
                        child: Text(
                          '${n['class_name']} • ${n['section_name']}',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: Color(0xFF475569)),
                        ),
                      ),
                      if (isPending)
                        const Icon(Icons.schedule_send_rounded, size: 15, color: Color(0xFFD97706)),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Text(
                    (n['title'] ?? '').toString(),
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    (n['body'] ?? '').toString(),
                    style: const TextStyle(fontSize: 13, color: Color(0xFF334155), height: 1.4),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    'প্রকাশকাল: ${n['published_at']}',
                    style: const TextStyle(fontSize: 11, color: Color(0xFF94A3B8)),
                  ),
                ],
              ),
            ),
          );
        },
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _openCreateNoticeModal,
        backgroundColor: const Color(0xFF4F46E5),
        foregroundColor: Colors.white,
        icon: const Icon(Icons.campaign_rounded),
        label: Text(TeacherLanguage.t('New Notice', 'নতুন নোটিশ')),
      ),
    );
  }
}
