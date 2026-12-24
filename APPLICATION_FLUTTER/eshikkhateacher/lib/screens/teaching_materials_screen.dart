import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../services/material_file_picker.dart';
import '../services/offline_sync_manager.dart';
import '../services/teacher_api_service.dart';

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
  List<Map<String, dynamic>> _materials = [];
  bool _loading = true;
  String? _errorMessage;

  String _selectedType = 'all'; // 'all', 'pdf', 'image', 'note'
  int? _selectedClassId;
  String _selectedSubject = 'all';

  @override
  void initState() {
    super.initState();
    _loadMaterials();
  }

  Future<void> _loadMaterials() async {
    setState(() {
      _loading = true;
      _errorMessage = null;
    });

    final pending = _pendingOfflineMaterials();
    final res = await TeacherApiService.getTeachingMaterials(
      classId: _selectedClassId,
      type: _selectedType == 'all' ? null : _selectedType,
    );

    if (!mounted) return;

    if (res.success) {
      setState(() {
        _materials = [...pending, ...(res.data ?? [])];
        _loading = false;
      });
    } else {
      setState(() {
        _materials = pending;
        _errorMessage = res.message;
        _loading = false;
      });
    }
  }

  List<Map<String, dynamic>> _pendingOfflineMaterials() {
    final pendingMutations = OfflineSyncManager.getOutbox()
        .where((m) => (m['entity_type'] ?? '').toString() == 'teaching_material');

    final items = <Map<String, dynamic>>[];
    for (final m in pendingMutations) {
      final op = (m['operation'] ?? 'create').toString();
      if (op == 'delete') continue;
      final payload = m['payload'] is Map
          ? Map<String, dynamic>.from(m['payload'] as Map)
          : <String, dynamic>{};
      final classId = payload['academic_class_id'] is int
          ? payload['academic_class_id'] as int
          : int.tryParse((payload['academic_class_id'] ?? '').toString());
      String className = 'সকল শ্রেণি';
      if (classId != null) {
        for (final c in widget.classes) {
          if (c.id == classId) {
            className = c.name;
            break;
          }
        }
      }
      items.add({
        'id': m['client_mutation_id'] ?? 'pending_${items.length}',
        'academic_class_id': classId,
        'class_name': className,
        'subject': (payload['subject'] ?? payload['subject_name'] ?? '').toString(),
        'title': (payload['title'] ?? m['title'] ?? '').toString(),
        'description': (payload['description'] ?? payload['notes'] ?? '').toString(),
        'type': (payload['type'] ?? 'note').toString(),
        'file_name': (payload['file_name'] ?? '').toString(),
        'file_size': 0,
        'file_verified': false,
        'status': 'pending',
        'uploaded_at': (m['created_at'] ?? '').toString(),
      });
    }
    return items;
  }

  String _formatBytes(dynamic rawSize) {
    final bytes = rawSize is int ? rawSize : int.tryParse('$rawSize') ?? 0;
    if (bytes <= 0) return '';
    if (bytes < 1024) return '$bytes B';
    if (bytes < 1024 * 1024) return '${(bytes / 1024).toStringAsFixed(1)} KB';
    return '${(bytes / (1024 * 1024)).toStringAsFixed(2)} MB';
  }

  Future<void> _openAddMaterialModal() async {
    int? selectedClassId = _selectedClassId ?? (widget.classes.isNotEmpty ? widget.classes.first.id : null);
    String type = 'pdf';
    final subjectCtrl = TextEditingController();
    final titleCtrl = TextEditingController();
    final notesCtrl = TextEditingController();
    PickedMaterialFile? pickedFile;
    String? fileError;
    bool submitting = false;

    await showModalBottomSheet<void>(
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
                  TeacherLanguage.t('Upload Teaching Material', 'নতুন শিক্ষা উপকরণ আপলোড করুন'),
                  style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                ),
                const SizedBox(height: 12),
                SegmentedButton<String>(
                  segments: const [
                    ButtonSegment(value: 'pdf', label: Text('PDF', style: TextStyle(fontSize: 12))),
                    ButtonSegment(value: 'image', label: Text('ছবি', style: TextStyle(fontSize: 12))),
                    ButtonSegment(value: 'note', label: Text('পড়ার নোট', style: TextStyle(fontSize: 12))),
                  ],
                  selected: {type},
                  onSelectionChanged: (s) {
                    setSheetState(() {
                      type = s.first;
                      pickedFile = null;
                      fileError = null;
                    });
                  },
                ),
                const SizedBox(height: 10),
                if (widget.classes.isNotEmpty) ...[
                  DropdownButtonFormField<int?>(
                    value: selectedClassId,
                    decoration: InputDecoration(
                      labelText: 'শ্রেণি',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    items: [
                      const DropdownMenuItem<int?>(value: null, child: Text('সকল শ্রেণি')),
                      ...widget.classes.map(
                        (c) => DropdownMenuItem<int?>(value: c.id, child: Text(c.name)),
                      ),
                    ],
                    onChanged: (v) => setSheetState(() => selectedClassId = v),
                  ),
                  const SizedBox(height: 10),
                ],
                TextField(
                  controller: subjectCtrl,
                  decoration: InputDecoration(
                    labelText: 'বিষয় *',
                    hintText: 'যেমন: পদার্থবিজ্ঞান, উচ্চতর গণিত',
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
                  OutlinedButton.icon(
                    onPressed: submitting
                        ? null
                        : () async {
                            try {
                              final picked = await MaterialFilePicker.pickFromDevice(type);
                              if (picked == null) return;
                              final bytes = base64Decode(picked.base64Data);
                              final validation = MaterialFilePicker.validate(
                                materialType: type,
                                fileName: picked.name,
                                bytes: bytes,
                                mimeType: picked.mimeType,
                              );
                              setSheetState(() {
                                if (validation.valid) {
                                  pickedFile = picked;
                                  fileError = null;
                                } else {
                                  pickedFile = null;
                                  fileError = validation.errorMessage;
                                }
                              });
                            } on PlatformException catch (e) {
                              setSheetState(() {
                                pickedFile = null;
                                fileError = e.message ?? 'ফাইল নির্বাচন করা যায়নি।';
                              });
                            } catch (_) {
                              setSheetState(() {
                                pickedFile = null;
                                fileError = 'ফাইল নির্বাচন করতে সমস্যা হয়েছে।';
                              });
                            }
                          },
                    icon: Icon(
                      type == 'pdf' ? Icons.picture_as_pdf_rounded : Icons.image_rounded,
                      size: 18,
                    ),
                    label: Text(
                      pickedFile == null
                          ? (type == 'pdf' ? 'PDF ফাইল নির্বাচন করুন (সর্বোচ্চ 10 MB)' : 'ছবি নির্বাচন করুন (JPG/PNG/WebP)')
                          : '${pickedFile!.name} (${pickedFile!.humanSize})',
                    ),
                    style: OutlinedButton.styleFrom(
                      padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 14),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  if (fileError != null) ...[
                    const SizedBox(height: 6),
                    Text(
                      fileError!,
                      style: const TextStyle(color: Color(0xFFDC2626), fontSize: 12),
                    ),
                  ],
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
                  onPressed: submitting
                      ? null
                      : () async {
                          final subject = subjectCtrl.text.trim();
                          final title = titleCtrl.text.trim();
                          if (subject.isEmpty || title.isEmpty) {
                            setSheetState(() => fileError = 'বিষয় এবং শিরোনাম পূরণ করা বাধ্যতামূলক।');
                            return;
                          }
                          if (type != 'note' && pickedFile == null) {
                            setSheetState(() {
                              fileError = type == 'pdf'
                                  ? 'অনুগ্রহ করে একটি প্রকৃত PDF ফাইল নির্বাচন করুন।'
                                  : 'অনুগ্রহ করে একটি প্রকৃত ছবি নির্বাচন করুন।';
                            });
                            return;
                          }

                          setSheetState(() {
                            submitting = true;
                            fileError = null;
                          });

                          final res = await TeacherApiService.createTeachingMaterial(
                            title: title,
                            subject: subject,
                            type: type,
                            classId: selectedClassId,
                            description: notesCtrl.text.trim(),
                            fileName: pickedFile?.name,
                            mimeType: pickedFile?.mimeType,
                            fileBase64: pickedFile?.base64Data,
                          );

                          if (!ctx.mounted) return;
                          if (res.success) {
                            Navigator.of(ctx).pop();
                            if (!mounted) return;
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(
                                behavior: SnackBarBehavior.floating,
                                backgroundColor: res.isOfflinePending
                                    ? const Color(0xFFD97706)
                                    : const Color(0xFF059669),
                                content: Text(res.message),
                              ),
                            );
                            await _loadMaterials();
                          } else {
                            setSheetState(() {
                              submitting = false;
                              fileError = res.message;
                            });
                          }
                        },
                  icon: submitting
                      ? const SizedBox(
                          width: 16,
                          height: 16,
                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                        )
                      : const Icon(Icons.upload_file_rounded, size: 18),
                  label: Text(
                    submitting ? 'আপলোড হচ্ছে...' : 'সার্ভারে আপলোড করুন',
                    style: const TextStyle(fontWeight: FontWeight.bold),
                  ),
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

  Future<void> _openEditMaterialModal(Map<String, dynamic> material) async {
    final materialId = material['id'] is int ? material['id'] as int : int.tryParse('${material['id']}');
    if (materialId == null) return;

    int? selectedClassId = material['academic_class_id'] is int
        ? material['academic_class_id'] as int
        : int.tryParse('${material['academic_class_id']}');
    final subjectCtrl = TextEditingController(text: (material['subject'] ?? '').toString());
    final titleCtrl = TextEditingController(text: (material['title'] ?? '').toString());
    final descCtrl = TextEditingController(text: (material['description'] ?? material['notes'] ?? '').toString());
    bool saving = false;

    await showModalBottomSheet<void>(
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
                const Text('শিক্ষা উপকরণ সম্পাদনা করুন', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                const SizedBox(height: 12),
                if (widget.classes.isNotEmpty) ...[
                  DropdownButtonFormField<int?>(
                    value: widget.classes.any((c) => c.id == selectedClassId) ? selectedClassId : null,
                    decoration: InputDecoration(
                      labelText: 'শ্রেণি',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    items: [
                      const DropdownMenuItem<int?>(value: null, child: Text('সকল শ্রেণি')),
                      ...widget.classes.map((c) => DropdownMenuItem<int?>(value: c.id, child: Text(c.name))),
                    ],
                    onChanged: (v) => setSheetState(() => selectedClassId = v),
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
                    labelText: 'শিরোনাম *',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: descCtrl,
                  maxLines: 3,
                  decoration: InputDecoration(
                    labelText: 'বিবরণ',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 14),
                ElevatedButton(
                  onPressed: saving
                      ? null
                      : () async {
                          if (titleCtrl.text.trim().isEmpty || subjectCtrl.text.trim().isEmpty) return;
                          setSheetState(() => saving = true);
                          final res = await TeacherApiService.updateTeachingMaterial(
                            materialId: materialId,
                            title: titleCtrl.text.trim(),
                            subject: subjectCtrl.text.trim(),
                            description: descCtrl.text.trim(),
                            classId: selectedClassId,
                          );
                          if (!ctx.mounted) return;
                          Navigator.of(ctx).pop();
                          if (!mounted) return;
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(
                              behavior: SnackBarBehavior.floating,
                              backgroundColor: !res.success
                                  ? const Color(0xFFDC2626)
                                  : (res.isOfflinePending ? const Color(0xFFD97706) : const Color(0xFF059669)),
                              content: Text(res.message),
                            ),
                          );
                          await _loadMaterials();
                        },
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF2563EB),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                  child: Text(saving ? 'সংরক্ষণ হচ্ছে...' : 'পরিবর্তন সংরক্ষণ করুন'),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _confirmDeleteMaterial(Map<String, dynamic> material) async {
    final materialId = material['id'] is int ? material['id'] as int : int.tryParse('${material['id']}');
    if (materialId == null) return;

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('শিক্ষা উপকরণ মুছে ফেলুন?'),
        content: Text('“${material['title']}” এবং এর সংরক্ষিত ফাইল সার্ভার থেকে স্থায়ীভাবে মুছে ফেলা হবে।'),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('বাতিল')),
          ElevatedButton(
            onPressed: () => Navigator.of(ctx).pop(true),
            style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFFDC2626), foregroundColor: Colors.white),
            child: const Text('মুছে ফেলুন'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) return;

    final res = await TeacherApiService.deleteTeachingMaterial(materialId);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        behavior: SnackBarBehavior.floating,
        backgroundColor: !res.success
            ? const Color(0xFFDC2626)
            : (res.isOfflinePending ? const Color(0xFFD97706) : const Color(0xFF059669)),
        content: Text(res.message),
      ),
    );
    await _loadMaterials();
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
    final subjects = <String>{
      for (final m in _materials)
        if ((m['subject'] ?? '').toString().trim().isNotEmpty) (m['subject'] ?? '').toString().trim(),
    }.toList()
      ..sort();

    final filtered = _materials.where((m) {
      if (_selectedType != 'all' && (m['type'] ?? '').toString() != _selectedType) return false;
      if (_selectedClassId != null && m['academic_class_id'] != _selectedClassId) return false;
      if (_selectedSubject != 'all' && (m['subject'] ?? '').toString().trim() != _selectedSubject) return false;
      return true;
    }).toList();

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Teaching Materials (PDF, Images & Notes)', 'শিক্ষা উপকরণ (PDF, ছবি ও নোট)'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
        ),
        actions: [
          IconButton(
            onPressed: _loadMaterials,
            icon: const Icon(Icons.refresh_rounded),
            tooltip: 'রিফ্রেশ করুন',
          ),
        ],
      ),
      body: Column(
        children: [
          if (widget.classes.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 8, 14, 0),
              child: DropdownButtonFormField<int?>(
                value: _selectedClassId,
                isDense: true,
                decoration: InputDecoration(
                  labelText: 'শ্রেণি অনুযায়ী ফিল্টার',
                  filled: true,
                  fillColor: Colors.white,
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                ),
                items: [
                  const DropdownMenuItem<int?>(value: null, child: Text('সকল শ্রেণি')),
                  ...widget.classes.map((c) => DropdownMenuItem<int?>(value: c.id, child: Text(c.name))),
                ],
                onChanged: (v) {
                  setState(() {
                    _selectedClassId = v;
                    _selectedSubject = 'all';
                  });
                  _loadMaterials();
                },
              ),
            ),
          SizedBox(
            height: 48,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
              children: [
                ...const [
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
                }),
                if (subjects.isNotEmpty) ...[
                  const SizedBox(width: 6),
                  ChoiceChip(
                    label: const Text('সব বিষয়', style: TextStyle(fontSize: 12)),
                    selected: _selectedSubject == 'all',
                    onSelected: (_) => setState(() => _selectedSubject = 'all'),
                  ),
                  ...subjects.map(
                    (subj) => Padding(
                      padding: const EdgeInsets.only(left: 6),
                      child: ChoiceChip(
                        label: Text(subj, style: const TextStyle(fontSize: 12)),
                        selected: _selectedSubject == subj,
                        onSelected: (_) => setState(() => _selectedSubject = subj),
                      ),
                    ),
                  ),
                ],
              ],
            ),
          ),
          if (_errorMessage != null)
            Container(
              margin: const EdgeInsets.fromLTRB(14, 4, 14, 6),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              decoration: BoxDecoration(
                color: const Color(0xFFFEF2F2),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: const Color(0xFFFECACA)),
              ),
              child: Row(
                children: [
                  const Icon(Icons.error_outline_rounded, color: Color(0xFFDC2626), size: 18),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      _errorMessage!,
                      style: const TextStyle(fontSize: 12, color: Color(0xFF991B1B)),
                    ),
                  ),
                  TextButton(onPressed: _loadMaterials, child: const Text('আবার চেষ্টা')),
                ],
              ),
            ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : filtered.isEmpty
                    ? Center(
                        child: Padding(
                          padding: const EdgeInsets.all(24),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              const Icon(Icons.folder_open_rounded, size: 48, color: Color(0xFF94A3B8)),
                              const SizedBox(height: 10),
                              Text(
                                TeacherLanguage.t(
                                  'No teaching materials uploaded yet.',
                                  'এখনও কোনো শিক্ষা উপকরণ আপলোড করা হয়নি।',
                                ),
                                textAlign: TextAlign.center,
                                style: const TextStyle(fontSize: 14, color: Color(0xFF64748B)),
                              ),
                            ],
                          ),
                        ),
                      )
                    : RefreshIndicator(
                        onRefresh: _loadMaterials,
                        child: ListView.builder(
                          padding: const EdgeInsets.fromLTRB(14, 4, 14, 90),
                          itemCount: filtered.length,
                          itemBuilder: (_, idx) {
                            final m = filtered[idx];
                            final meta = _typeMeta((m['type'] ?? 'note').toString());
                            final isPending = (m['status'] ?? '').toString() == 'pending';
                            final downloadUrl = (m['download_url'] ?? '').toString().trim();
                            final fileVerified = m['file_verified'] == true;
                            final sizeText = _formatBytes(m['file_size']);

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
                                                  style: TextStyle(
                                                    fontSize: 10,
                                                    fontWeight: FontWeight.bold,
                                                    color: meta.$2,
                                                  ),
                                                ),
                                              ),
                                              const SizedBox(width: 6),
                                              if (isPending)
                                                Container(
                                                  padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                                  decoration: BoxDecoration(
                                                    color: const Color(0xFFFEF3C7),
                                                    borderRadius: BorderRadius.circular(6),
                                                  ),
                                                  child: const Text(
                                                    'Pending Sync',
                                                    style: TextStyle(
                                                      fontSize: 10,
                                                      fontWeight: FontWeight.bold,
                                                      color: Color(0xFFB45309),
                                                    ),
                                                  ),
                                                )
                                              else if (fileVerified)
                                                Container(
                                                  padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                                  decoration: BoxDecoration(
                                                    color: const Color(0xFFDCFCE7),
                                                    borderRadius: BorderRadius.circular(6),
                                                  ),
                                                  child: Text(
                                                    sizeText.isNotEmpty ? 'সার্ভারে সংরক্ষিত • $sizeText' : 'সার্ভারে সংরক্ষিত',
                                                    style: const TextStyle(
                                                      fontSize: 10,
                                                      fontWeight: FontWeight.bold,
                                                      color: Color(0xFF15803D),
                                                    ),
                                                  ),
                                                ),
                                              const Spacer(),
                                              if (!isPending) ...[
                                                IconButton(
                                                  icon: const Icon(Icons.edit_outlined, size: 18),
                                                  visualDensity: VisualDensity.compact,
                                                  tooltip: 'সম্পাদনা',
                                                  onPressed: () => _openEditMaterialModal(m),
                                                ),
                                                IconButton(
                                                  icon: const Icon(Icons.delete_outline_rounded, size: 18, color: Color(0xFFDC2626)),
                                                  visualDensity: VisualDensity.compact,
                                                  tooltip: 'মুছে ফেলুন',
                                                  onPressed: () => _confirmDeleteMaterial(m),
                                                ),
                                              ],
                                            ],
                                          ),
                                          Text(
                                            '${m['class_name'] ?? 'সকল শ্রেণি'} • ${m['subject'] ?? ''}',
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                                          ),
                                          const SizedBox(height: 4),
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
                                          if ((m['description'] ?? m['notes'] ?? '').toString().isNotEmpty) ...[
                                            const SizedBox(height: 4),
                                            Text(
                                              (m['description'] ?? m['notes'] ?? '').toString(),
                                              style: const TextStyle(fontSize: 12.5, color: Color(0xFF334155)),
                                            ),
                                          ],
                                          if (downloadUrl.isNotEmpty) ...[
                                            const SizedBox(height: 6),
                                            InkWell(
                                              onTap: () {
                                                Clipboard.setData(ClipboardData(text: downloadUrl));
                                                ScaffoldMessenger.of(context).showSnackBar(
                                                  const SnackBar(
                                                    behavior: SnackBarBehavior.floating,
                                                    content: Text('শিক্ষার্থীদের ডাউনলোড লিংক কপি করা হয়েছে!'),
                                                  ),
                                                );
                                              },
                                              child: const Row(
                                                mainAxisSize: MainAxisSize.min,
                                                children: [
                                                  Icon(Icons.link_rounded, size: 15, color: Color(0xFF059669)),
                                                  SizedBox(width: 4),
                                                  Text(
                                                    'ডাউনলোড লিংক কপি করুন',
                                                    style: TextStyle(
                                                      fontSize: 11.5,
                                                      fontWeight: FontWeight.w600,
                                                      color: Color(0xFF059669),
                                                    ),
                                                  ),
                                                ],
                                              ),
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
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _openAddMaterialModal,
        backgroundColor: const Color(0xFF059669),
        foregroundColor: Colors.white,
        icon: const Icon(Icons.upload_file_rounded),
        label: Text(TeacherLanguage.t('Upload Material', 'উপকরণ আপলোড')),
      ),
    );
  }
}
