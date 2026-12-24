import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../services/offline_sync_manager.dart';

class TeachingMaterialsScreen extends StatefulWidget {
  final List<AcademicClassModel> classes;

  const TeachingMaterialsScreen({
    super.key,
    required this.classes,
  });

  @override
  State<TeachingMaterialsScreen> createState() => _TeachingMaterialsScreenState();
}

class _TeachingMaterialsScreenState extends State<TeachingMaterialsScreen> {
  static const _storageKey = 'teacher_materials_v1';
  late List<Map<String, dynamic>> _materials;
  String _selectedType = 'all'; // 'all', 'pdf', 'image', 'note'

  @override
  void initState() {
    super.initState();
    _loadMaterials();
  }

  void _loadMaterials() {
    final saved = OfflineSyncManager.readLocalJsonList(_storageKey);
    if (saved != null && saved.isNotEmpty) {
      _materials = saved;
    } else {
      final cls = widget.classes.isNotEmpty ? widget.classes.first.name : 'দশম শ্রেণি';
      _materials = [
        {
          'id': 'mat_1',
          'class_name': cls,
          'subject': 'উচ্চতর গণিত',
          'type': 'pdf',
          'title': 'অধ্যায় ৩: সরলরেখার সূত্র ও অনুশীলন শিট',
          'file_name': 'straight_line_formulas.pdf',
          'notes': 'সৃজনশীল ও বহুনির্বাচনি পরীক্ষার জন্য গুরুত্বপূর্ণ সূত্রের তালিকা।',
          'uploaded_at': 'আজ, ১০:১৫ AM',
          'status': 'synced',
        },
        {
          'id': 'mat_2',
          'class_name': cls,
          'subject': 'পদার্থবিজ্ঞান',
          'type': 'image',
          'title': 'নিউটনীয় বলবিদ্যা — ফ্রি বডি ডায়াগ্রাম বোর্ড ছবি',
          'file_name': 'free_body_diagram.jpg',
          'notes': 'আজকের ক্লাসে বোর্ডে আঁকা চিত্রগুলো শিক্ষার্থীদের রিভিশনের জন্য।',
          'uploaded_at': 'গতকাল, ০১:৪০ PM',
          'status': 'synced',
        },
      ];
    }
  }

  void _openAddMaterialModal() {
    String className = widget.classes.isNotEmpty ? widget.classes.first.name : 'দশম শ্রেণি';
    String type = 'pdf';
    final subjectCtrl = TextEditingController(text: 'উচ্চতর গণিত');
    final titleCtrl = TextEditingController();
    final fileNameCtrl = TextEditingController();
    final urlCtrl = TextEditingController();
    final notesCtrl = TextEditingController();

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
                const Text('নতুন শিক্ষা উপকরণ শেয়ার করুন', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                const SizedBox(height: 12),
                SegmentedButton<String>(
                  segments: const [
                    ButtonSegment(value: 'pdf', label: Text('PDF', style: TextStyle(fontSize: 12))),
                    ButtonSegment(value: 'image', label: Text('ছবি', style: TextStyle(fontSize: 12))),
                    ButtonSegment(value: 'note', label: Text('পড়ার নোট', style: TextStyle(fontSize: 12))),
                  ],
                  selected: {type},
                  onSelectionChanged: (s) => setSheetState(() => type = s.first),
                ),
                const SizedBox(height: 10),
                if (widget.classes.isNotEmpty) ...[
                  DropdownButtonFormField<String>(
                    value: className,
                    decoration: InputDecoration(
                      labelText: 'শ্রেণি',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    items: widget.classes
                        .map((c) => DropdownMenuItem(value: c.name, child: Text(c.name)))
                        .toList(),
                    onChanged: (v) {
                      if (v != null) setSheetState(() => className = v);
                    },
                  ),
                  const SizedBox(height: 10),
                ],
                TextField(
                  controller: subjectCtrl,
                  decoration: InputDecoration(
                    labelText: 'বিষয় *',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: titleCtrl,
                  decoration: InputDecoration(
                    labelText: 'উপকরণের শিরোনাম *',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                if (type != 'note') ...[
                  TextField(
                    controller: fileNameCtrl,
                    decoration: InputDecoration(
                      labelText: type == 'pdf' ? 'PDF ফাইলের নাম' : 'ছবির ফাইলের নাম',
                      hintText: type == 'pdf' ? 'chapter4_notes.pdf' : 'board_diagram.jpg',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: urlCtrl,
                    decoration: InputDecoration(
                      labelText: 'ফাইল / ড্রাইভ লিংক (ঐচ্ছিক)',
                      hintText: 'https://...',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 10),
                ],
                TextField(
                  controller: notesCtrl,
                  maxLines: 3,
                  decoration: InputDecoration(
                    labelText: 'বিবরণ / পড়ার নির্দেশনা',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 14),
                ElevatedButton.icon(
                  onPressed: () {
                    if (subjectCtrl.text.trim().isEmpty || titleCtrl.text.trim().isEmpty) return;
                    final isOnline = OfflineSyncManager.status.value.isOnline;
                    final item = {
                      'id': 'mat_${DateTime.now().millisecondsSinceEpoch}',
                      'class_name': className,
                      'subject': subjectCtrl.text.trim(),
                      'type': type,
                      'title': titleCtrl.text.trim(),
                      'file_name': fileNameCtrl.text.trim(),
                      'url': urlCtrl.text.trim(),
                      'notes': notesCtrl.text.trim(),
                      'uploaded_at': 'এইমাত্র',
                      'status': isOnline ? 'synced' : 'pending',
                    };
                    setState(() => _materials.insert(0, item));
                    OfflineSyncManager.saveLocalJsonList(_storageKey, _materials);
                    if (isOnline) {
                      OfflineSyncManager.recordSyncedItem(
                        entityType: 'teaching_material',
                        title: 'শিক্ষা উপকরণ: ${item['title']}',
                        detail: '${item['class_name']} • ${item['subject']}',
                      );
                    } else {
                      OfflineSyncManager.enqueueMutation(
                        entityType: 'teaching_material',
                        title: 'শিক্ষা উপকরণ: ${item['title']}',
                        detail: '${item['class_name']} • ${item['subject']}',
                        payload: item,
                      );
                    }
                    Navigator.of(ctx).pop();
                    ScaffoldMessenger.of(context).showSnackBar(
                      const SnackBar(
                        behavior: SnackBarBehavior.floating,
                        backgroundColor: Color(0xFF059669),
                        content: Text('শিক্ষা উপকরণ শিক্ষার্থীদের জন্য যুক্ত করা হয়েছে!'),
                      ),
                    );
                  },
                  icon: const Icon(Icons.upload_file_rounded, size: 18),
                  label: const Text('প্রকাশ করুন', style: TextStyle(fontWeight: FontWeight.bold)),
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

  (IconData, Color, String) _typeMeta(String t) {
    switch (t) {
      case 'pdf':
        return (Icons.picture_as_pdf_rounded, const Color(0xFFDC2626), 'PDF');
      case 'image':
        return (Icons.image_rounded, const Color(0xFF2563EB), 'ছবি');
      default:
        return (Icons.edit_note_rounded, const Color(0xFF059669), 'নোট');
    }
  }

  @override
  Widget build(BuildContext context) {
    final filtered = _selectedType == 'all'
        ? _materials
        : _materials.where((m) => m['type'] == _selectedType).toList();

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Teaching Materials (PDF, Images & Notes)', 'শিক্ষা উপকরণ (PDF, ছবি ও নোট)'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
        ),
      ),
      body: Column(
        children: [
          SizedBox(
            height: 48,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
              children: const [
                ('all', 'সব'),
                ('pdf', 'PDF'),
                ('image', 'ছবি'),
                ('note', 'নোট'),
              ].map((t) {
                return Padding(
                  padding: const EdgeInsets.only(right: 6),
                  child: ChoiceChip(
                    label: Text(t.$2, style: const TextStyle(fontSize: 12)),
                    selected: _selectedType == t.$1,
                    onSelected: (_) => setState(() => _selectedType = t.$1),
                  ),
                );
              }).toList(),
            ),
          ),
          Expanded(
            child: ListView.builder(
              padding: const EdgeInsets.fromLTRB(14, 4, 14, 90),
              itemCount: filtered.length,
              itemBuilder: (_, idx) {
                final m = filtered[idx];
                final meta = _typeMeta((m['type'] ?? 'note').toString());
                return Card(
                  margin: const EdgeInsets.only(bottom: 10),
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Container(
                          width: 44,
                          height: 44,
                          decoration: BoxDecoration(
                            color: meta.$2.withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: Icon(meta.$1, color: meta.$2),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                    decoration: BoxDecoration(
                                      color: meta.$2.withValues(alpha: 0.12),
                                      borderRadius: BorderRadius.circular(6),
                                    ),
                                    child: Text(
                                      meta.$3,
                                      style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: meta.$2),
                                    ),
                                  ),
                                  const SizedBox(width: 6),
                                  Expanded(
                                    child: Text(
                                      '${m['class_name']} • ${m['subject']}',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 5),
                              Text(
                                (m['title'] ?? '').toString(),
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                              ),
                              if ((m['file_name'] ?? '').toString().isNotEmpty) ...[
                                const SizedBox(height: 2),
                                Text(
                                  (m['file_name'] ?? '').toString(),
                                  style: const TextStyle(fontSize: 11.5, color: Color(0xFF2563EB)),
                                ),
                              ],
                              if ((m['notes'] ?? '').toString().isNotEmpty) ...[
                                const SizedBox(height: 4),
                                Text(
                                  (m['notes'] ?? '').toString(),
                                  style: const TextStyle(fontSize: 12.5, color: Color(0xFF334155)),
                                ),
                              ],
                            ],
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
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _openAddMaterialModal,
        backgroundColor: const Color(0xFF059669),
        foregroundColor: Colors.white,
        icon: const Icon(Icons.upload_file_rounded),
        label: Text(TeacherLanguage.t('Share Material', 'উপকরণ দিন')),
      ),
    );
  }
}
