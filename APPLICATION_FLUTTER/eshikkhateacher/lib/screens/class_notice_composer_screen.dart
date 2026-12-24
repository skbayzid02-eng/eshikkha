import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../services/offline_sync_manager.dart';
import '../services/teacher_api_service.dart';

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
  List<Map<String, dynamic>> _notices = [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadNotices();
  }

  Future<void> _loadNotices() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    final res = await TeacherApiService.getRawNotices();
    if (!mounted) return;

    final pendingOutbox = OfflineSyncManager.getOutbox()
        .where((i) => i['entity_type'] == 'notice' || i['entity_type'] == 'class_notice')
        .map((i) {
          final p = i['payload'] is Map<String, dynamic>
              ? i['payload'] as Map<String, dynamic>
              : const <String, dynamic>{};
          return <String, dynamic>{
            'id': i['client_mutation_id'] ?? 'pending',
            'title': p['title'] ?? '',
            'content': p['content'] ?? p['body'] ?? '',
            'category': p['category'] ?? 'class',
            'recipient_name': p['class_name'] ?? 'অপেক্ষায়',
            'published_at': 'অপেক্ষায় (Pending)',
            'status': 'pending',
          };
        })
        .toList();

    setState(() {
      _loading = false;
      if (res.success && res.data != null) {
        final mapped = res.data!.map((n) {
          final cat = (n['scope_type'] ?? n['category'] ?? (n['is_pinned'] == true ? 'urgent' : 'class')).toString();
          return <String, dynamic>{
            ...n,
            'category': (cat == 'urgent' || cat == 'exam' || cat == 'class') ? cat : 'class',
            'content': (n['content'] ?? n['body'] ?? '').toString(),
            'recipient_name': (n['recipient_name'] ?? 'সকল শ্রেণি').toString(),
            'published_at': (n['published_at'] ?? n['created_at'] ?? '').toString(),
            'status': 'synced',
          };
        }).toList();
        _notices = [...pendingOutbox, ...mapped];
      } else {
        _notices = pendingOutbox;
        _error = res.message;
      }
    });
  }

  void _openNoticeModal({Map<String, dynamic>? existing}) {
    final isEdit = existing != null && existing['id'] is int;
    int? selectedClassId = widget.classes.isNotEmpty ? widget.classes.first.id : null;
    int? selectedSectionId;
    String category = (existing?['category'] ?? 'class').toString();
    if (category != 'class' && category != 'exam' && category != 'urgent') {
      category = 'class';
    }
    final titleCtrl = TextEditingController(text: (existing?['title'] ?? '').toString());
    final bodyCtrl = TextEditingController(text: (existing?['content'] ?? '').toString());
    bool submitting = false;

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
                  Text(
                    isEdit ? 'নোটিশ সম্পাদনা করুন' : 'ক্লাসভিত্তিক নোটিশ পাঠান',
                    style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                  ),
                  const SizedBox(height: 12),
                  if (!isEdit && widget.classes.isNotEmpty) ...[
                    DropdownButtonFormField<int>(
                      value: selectedClassId,
                      isExpanded: true,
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
                        isExpanded: true,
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
                    onPressed: submitting
                        ? null
                        : () async {
                            if (titleCtrl.text.trim().isEmpty || bodyCtrl.text.trim().isEmpty) return;
                            setSheetState(() => submitting = true);

                            final res = isEdit
                                ? await TeacherApiService.updateClassNotice(
                                    noticeId: existing['id'] as int,
                                    title: titleCtrl.text.trim(),
                                    content: bodyCtrl.text.trim(),
                                    category: category,
                                  )
                                : await TeacherApiService.createClassNotice(
                                    title: titleCtrl.text.trim(),
                                    content: bodyCtrl.text.trim(),
                                    category: category,
                                    academicClassId: selectedClassId,
                                    sectionId: selectedSectionId,
                                  );

                            if (!ctx.mounted) return;
                            setSheetState(() => submitting = false);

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
                                await _loadNotices();
                              }
                            } else {
                              if (mounted) {
                                ScaffoldMessenger.of(context).showSnackBar(
                                  SnackBar(
                                    behavior: SnackBarBehavior.floating,
                                    backgroundColor: const Color(0xFFDC2626),
                                    content: Text(res.message),
                                  ),
                                );
                              }
                            }
                          },
                    icon: submitting
                        ? const SizedBox(
                            width: 16,
                            height: 16,
                            child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                          )
                        : const Icon(Icons.campaign_rounded, size: 18),
                    label: Text(
                      isEdit ? 'পরিবর্তন সংরক্ষণ করুন' : 'নোটিশ প্রকাশ করুন',
                      style: const TextStyle(fontWeight: FontWeight.bold),
                    ),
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

  Future<void> _confirmDelete(int noticeId) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('নোটিশ মুছে ফেলবেন?'),
        content: const Text('এই নোটিশটি সার্ভার থেকে স্থায়ীভাবে মুছে ফেলা হবে।'),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('বাতিল')),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFFDC2626), foregroundColor: Colors.white),
            onPressed: () => Navigator.of(ctx).pop(true),
            child: const Text('মুছে ফেলুন'),
          ),
        ],
      ),
    );
    if (ok != true || !mounted) return;

    final res = await TeacherApiService.deleteClassNotice(noticeId);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        behavior: SnackBarBehavior.floating,
        backgroundColor: res.success ? const Color(0xFF059669) : const Color(0xFFDC2626),
        content: Text(res.message),
      ),
    );
    if (res.success) {
      await _loadNotices();
    }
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
        actions: [
          IconButton(icon: const Icon(Icons.refresh), onPressed: _loadNotices),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator(color: Color(0xFF4F46E5)))
          : _error != null && _notices.isEmpty
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(Icons.cloud_off_rounded, size: 46, color: Color(0xFF94A3B8)),
                        const SizedBox(height: 10),
                        Text(_error!, textAlign: TextAlign.center),
                        const SizedBox(height: 12),
                        ElevatedButton.icon(
                          onPressed: _loadNotices,
                          icon: const Icon(Icons.refresh, size: 16),
                          label: const Text('পুনরায় চেষ্টা করুন'),
                        ),
                      ],
                    ),
                  ),
                )
              : _notices.isEmpty
                  ? const Center(
                      child: Text(
                        'এখনো কোনো ক্লাসভিত্তিক নোটিশ প্রকাশিত হয়নি।',
                        style: TextStyle(color: Color(0xFF64748B)),
                      ),
                    )
                  : ListView.builder(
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
                        final int? numericId = n['id'] is int ? n['id'] as int : null;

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
                                        (n['recipient_name'] ?? 'সকল শ্রেণি').toString(),
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                                      ),
                                    ),
                                    Container(
                                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                      decoration: BoxDecoration(
                                        color: isPending ? const Color(0xFFFEF3C7) : const Color(0xFFECFDF5),
                                        borderRadius: BorderRadius.circular(8),
                                      ),
                                      child: Text(
                                        isPending ? 'অপেক্ষায় (Pending)' : 'প্রকাশিত',
                                        style: TextStyle(
                                          fontSize: 10,
                                          fontWeight: FontWeight.bold,
                                          color: isPending ? const Color(0xFF92400E) : const Color(0xFF065F46),
                                        ),
                                      ),
                                    ),
                                    if (!isPending && numericId != null) ...[
                                      IconButton(
                                        icon: const Icon(Icons.edit_outlined, size: 18, color: Color(0xFF4F46E5)),
                                        onPressed: () => _openNoticeModal(existing: n),
                                        padding: EdgeInsets.zero,
                                        constraints: const BoxConstraints(),
                                      ),
                                      const SizedBox(width: 6),
                                      IconButton(
                                        icon: const Icon(Icons.delete_outline, size: 18, color: Color(0xFFDC2626)),
                                        onPressed: () => _confirmDelete(numericId),
                                        padding: EdgeInsets.zero,
                                        constraints: const BoxConstraints(),
                                      ),
                                    ],
                                  ],
                                ),
                                const SizedBox(height: 8),
                                Text(
                                  (n['title'] ?? '').toString(),
                                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                ),
                                const SizedBox(height: 4),
                                Text(
                                  (n['content'] ?? '').toString(),
                                  style: const TextStyle(fontSize: 13, color: Color(0xFF334155)),
                                ),
                                const SizedBox(height: 6),
                                Text(
                                  'প্রকাশের তারিখ: ${n['published_at'] ?? '-'}',
                                  style: const TextStyle(fontSize: 11, color: Color(0xFF94A3B8)),
                                ),
                              ],
                            ),
                          ),
                        );
                      },
                    ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _openNoticeModal(),
        backgroundColor: const Color(0xFF4F46E5),
        foregroundColor: Colors.white,
        icon: const Icon(Icons.add_alert_rounded),
        label: const Text('নতুন নোটিশ', style: TextStyle(fontWeight: FontWeight.bold)),
      ),
    );
  }
}
