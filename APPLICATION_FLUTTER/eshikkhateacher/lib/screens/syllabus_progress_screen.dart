import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../services/offline_sync_manager.dart';
import '../services/teacher_api_service.dart';

class SyllabusProgressScreen extends StatefulWidget {
  final List<AcademicClassModel> classes;
  final int initialTab; // 0 = Class Progress Report, 1 = Syllabus Management

  const SyllabusProgressScreen({
    super.key,
    required this.classes,
    this.initialTab = 0,
  });

  @override
  State<SyllabusProgressScreen> createState() => _SyllabusProgressScreenState();
}

class _SyllabusProgressScreenState extends State<SyllabusProgressScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tabController;
  List<Map<String, dynamic>> _chapters = [];
  bool _loading = true;
  String? _errorMessage;

  int? _selectedClassId;
  String _selectedSubjectFilter = 'সব';

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this, initialIndex: widget.initialTab);
    _loadChapters();
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  Future<void> _loadChapters() async {
    setState(() {
      _loading = true;
      _errorMessage = null;
    });

    final pending = _pendingOfflineChapters();
    final res = await TeacherApiService.getSyllabusChapters(
      classId: _selectedClassId,
    );

    if (!mounted) return;

    if (res.success && res.data != null) {
      final raw = (res.data!['chapters'] as List? ?? const []);
      final serverList = raw
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      setState(() {
        _chapters = [...pending, ...serverList];
        _loading = false;
      });
    } else {
      setState(() {
        _chapters = pending;
        _errorMessage = res.message;
        _loading = false;
      });
    }
  }

  List<Map<String, dynamic>> _pendingOfflineChapters() {
    final pendingMutations = OfflineSyncManager.getOutbox()
        .where((m) => (m['entity_type'] ?? '').toString() == 'syllabus_progress');

    final items = <Map<String, dynamic>>[];
    for (final m in pendingMutations) {
      final op = (m['operation'] ?? 'create').toString();
      if (op != 'create' && op != 'upsert') continue;
      final payload = m['payload'] is Map
          ? Map<String, dynamic>.from(m['payload'] as Map)
          : <String, dynamic>{};
      final classId = payload['academic_class_id'] is int
          ? payload['academic_class_id'] as int
          : int.tryParse('${payload['academic_class_id']}');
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
        'chapter': (payload['chapter'] ?? payload['chapter_title'] ?? '').toString(),
        'status': (payload['status'] ?? 'pending').toString(),
        'sync_status': 'pending',
      });
    }
    return items;
  }

  Future<void> _cycleChapterStatus(Map<String, dynamic> ch) async {
    final id = ch['id'] is int ? ch['id'] as int : int.tryParse('${ch['id']}');
    if (id == null) return;

    final curr = (ch['status'] ?? 'pending').toString();
    final next = curr == 'pending'
        ? 'in_progress'
        : (curr == 'in_progress' ? 'completed' : 'pending');

    setState(() => ch['status'] = next);

    final res = await TeacherApiService.updateSyllabusChapter(
      chapterId: id,
      status: next,
    );

    if (!mounted) return;
    if (!res.success) {
      setState(() => ch['status'] = curr);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          behavior: SnackBarBehavior.floating,
          backgroundColor: const Color(0xFFDC2626),
          content: Text(res.message),
        ),
      );
      return;
    }

    if (res.isOfflinePending) {
      setState(() => ch['sync_status'] = 'pending');
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          behavior: SnackBarBehavior.floating,
          backgroundColor: const Color(0xFFD97706),
          content: Text(res.message),
        ),
      );
    } else {
      await _loadChapters();
    }
  }

  Future<void> _openAddChapterModal() async {
    int? selectedClassId = _selectedClassId ?? (widget.classes.isNotEmpty ? widget.classes.first.id : null);
    String status = 'pending';
    final subCtrl = TextEditingController();
    final chCtrl = TextEditingController();
    final descCtrl = TextEditingController();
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
                const Text('নতুন সিলেবাস অধ্যায় যুক্ত করুন', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                const SizedBox(height: 12),
                if (widget.classes.isNotEmpty) ...[
                  DropdownButtonFormField<int?>(
                    value: selectedClassId,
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
                  controller: subCtrl,
                  decoration: InputDecoration(
                    labelText: 'বিষয় *',
                    hintText: 'যেমন: উচ্চতর গণিত, পদার্থবিজ্ঞান',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: chCtrl,
                  decoration: InputDecoration(
                    labelText: 'অধ্যায়ের নাম *',
                    hintText: 'যেমন: অধ্যায় ৬ — ত্রিকোণমিতি',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                SegmentedButton<String>(
                  segments: const [
                    ButtonSegment(value: 'pending', label: Text('বাকি', style: TextStyle(fontSize: 12))),
                    ButtonSegment(value: 'in_progress', label: Text('চলমান', style: TextStyle(fontSize: 12))),
                    ButtonSegment(value: 'completed', label: Text('সম্পন্ন', style: TextStyle(fontSize: 12))),
                  ],
                  selected: {status},
                  onSelectionChanged: (s) => setSheetState(() => status = s.first),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: descCtrl,
                  maxLines: 2,
                  decoration: InputDecoration(
                    labelText: 'বিবরণ (ঐচ্ছিক)',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 14),
                ElevatedButton(
                  onPressed: saving
                      ? null
                      : () async {
                          if (subCtrl.text.trim().isEmpty || chCtrl.text.trim().isEmpty) return;
                          setSheetState(() => saving = true);
                          final res = await TeacherApiService.createSyllabusChapter(
                            subject: subCtrl.text.trim(),
                            chapter: chCtrl.text.trim(),
                            classId: selectedClassId,
                            status: status,
                            description: descCtrl.text.trim(),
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
                          await _loadChapters();
                        },
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF059669),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                  child: Text(
                    saving ? 'সংরক্ষণ হচ্ছে...' : 'ডেটাবেজে সংরক্ষণ করুন',
                    style: const TextStyle(fontWeight: FontWeight.bold),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _openEditChapterModal(Map<String, dynamic> ch) async {
    final chapterId = ch['id'] is int ? ch['id'] as int : int.tryParse('${ch['id']}');
    if (chapterId == null) return;

    int? selectedClassId = ch['academic_class_id'] is int
        ? ch['academic_class_id'] as int
        : int.tryParse('${ch['academic_class_id']}');
    String status = (ch['status'] ?? 'pending').toString();
    if (!['pending', 'in_progress', 'completed'].contains(status)) {
      status = 'pending';
    }
    final subCtrl = TextEditingController(text: (ch['subject'] ?? '').toString());
    final chCtrl = TextEditingController(text: (ch['chapter'] ?? ch['chapter_title'] ?? '').toString());
    final descCtrl = TextEditingController(text: (ch['description'] ?? '').toString());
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
                const Text('সিলেবাস অধ্যায় সম্পাদনা করুন', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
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
                  controller: subCtrl,
                  decoration: InputDecoration(
                    labelText: 'বিষয় *',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: chCtrl,
                  decoration: InputDecoration(
                    labelText: 'অধ্যায়ের নাম *',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                SegmentedButton<String>(
                  segments: const [
                    ButtonSegment(value: 'pending', label: Text('বাকি', style: TextStyle(fontSize: 12))),
                    ButtonSegment(value: 'in_progress', label: Text('চলমান', style: TextStyle(fontSize: 12))),
                    ButtonSegment(value: 'completed', label: Text('সম্পন্ন', style: TextStyle(fontSize: 12))),
                  ],
                  selected: {status},
                  onSelectionChanged: (s) => setSheetState(() => status = s.first),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: descCtrl,
                  maxLines: 2,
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
                          if (subCtrl.text.trim().isEmpty || chCtrl.text.trim().isEmpty) return;
                          setSheetState(() => saving = true);
                          final res = await TeacherApiService.updateSyllabusChapter(
                            chapterId: chapterId,
                            subject: subCtrl.text.trim(),
                            chapter: chCtrl.text.trim(),
                            status: status,
                            classId: selectedClassId,
                            description: descCtrl.text.trim(),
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
                          await _loadChapters();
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

  Future<void> _confirmDeleteChapter(Map<String, dynamic> ch) async {
    final chapterId = ch['id'] is int ? ch['id'] as int : int.tryParse('${ch['id']}');
    if (chapterId == null) return;

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('অধ্যায় মুছে ফেলুন?'),
        content: Text('“${ch['chapter'] ?? ch['chapter_title']}” স্থায়ীভাবে মুছে ফেলা হবে।'),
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

    final res = await TeacherApiService.deleteSyllabusChapter(chapterId);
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
    await _loadChapters();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Class Progress & Syllabus', 'ক্লাস অগ্রগতি ও সিলেবাস'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
        ),
        actions: [
          IconButton(
            onPressed: _loadChapters,
            icon: const Icon(Icons.refresh_rounded),
            tooltip: 'রিফ্রেশ করুন',
          ),
        ],
        bottom: TabBar(
          controller: _tabController,
          labelColor: const Color(0xFF059669),
          unselectedLabelColor: const Color(0xFF64748B),
          indicatorColor: const Color(0xFF059669),
          tabs: [
            Tab(text: TeacherLanguage.t('Class Progress Report', 'ক্লাস অগ্রগতি রিপোর্ট')),
            Tab(text: TeacherLanguage.t('Syllabus Management', 'সিলেবাস ব্যবস্থাপনা')),
          ],
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : TabBarView(
              controller: _tabController,
              children: [
                _buildProgressReportTab(),
                _buildSyllabusManagementTab(),
              ],
            ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _openAddChapterModal,
        backgroundColor: const Color(0xFF059669),
        foregroundColor: Colors.white,
        icon: const Icon(Icons.add),
        label: Text(TeacherLanguage.t('Add Chapter', 'অধ্যায় যুক্ত করুন')),
      ),
    );
  }

  Widget _buildProgressReportTab() {
    final grouped = <String, List<Map<String, dynamic>>>{};
    for (final ch in _chapters) {
      final key = '${ch['class_name'] ?? 'সকল শ্রেণি'} • ${ch['subject'] ?? ''}';
      grouped.putIfAbsent(key, () => []).add(ch);
    }

    final totalAll = _chapters.length;
    final doneAll = _chapters.where((c) => c['status'] == 'completed').length;
    final overallPct = totalAll == 0 ? 0 : ((doneAll / totalAll) * 100).round();

    return RefreshIndicator(
      onRefresh: _loadChapters,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 90),
        children: [
          if (_errorMessage != null)
            Container(
              margin: const EdgeInsets.only(bottom: 12),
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
                    child: Text(_errorMessage!, style: const TextStyle(fontSize: 12, color: Color(0xFF991B1B))),
                  ),
                  TextButton(onPressed: _loadChapters, child: const Text('আবার চেষ্টা')),
                ],
              ),
            ),
          Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                colors: [Color(0xFF065F46), Color(0xFF10B981)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.circular(20),
            ),
            child: Row(
              children: [
                SizedBox(
                  width: 68,
                  height: 68,
                  child: Stack(
                    fit: StackFit.expand,
                    children: [
                      CircularProgressIndicator(
                        value: overallPct / 100,
                        strokeWidth: 7,
                        backgroundColor: Colors.white.withValues(alpha: 0.25),
                        valueColor: const AlwaysStoppedAnimation<Color>(Colors.white),
                      ),
                      Center(
                        child: Text(
                          '$overallPct%',
                          style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 17),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 16),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'সামগ্রিক সিলেবাস অগ্রগতি',
                        style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 16),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'মোট $totalAllটি অধ্যায়ের মধ্যে $doneAllটি সম্পন্ন হয়েছে',
                        style: const TextStyle(color: Color(0xFFD1FAE5), fontSize: 12),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 18),
          const Text(
            'ক্লাস ও বিষয়ভিত্তিক সিলেবাস অগ্রগতি',
            style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Color(0xFF0F172A)),
          ),
          const SizedBox(height: 10),
          if (grouped.isEmpty)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 28),
              child: Center(
                child: Text(
                  'এখনও কোনো সিলেবাস অধ্যায় যুক্ত করা হয়নি।',
                  style: TextStyle(color: Color(0xFF64748B), fontSize: 13.5),
                ),
              ),
            )
          else
            ...grouped.entries.map((entry) {
              final list = entry.value;
              final done = list.where((c) => c['status'] == 'completed').length;
              final inProg = list.where((c) => c['status'] == 'in_progress').length;
              final pct = list.isEmpty ? 0 : ((done / list.length) * 100).round();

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
                              entry.key,
                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                            ),
                          ),
                          Text(
                            '$pct%',
                            style: const TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: 15,
                              color: Color(0xFF059669),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      ClipRRect(
                        borderRadius: BorderRadius.circular(6),
                        child: LinearProgressIndicator(
                          value: pct / 100,
                          minHeight: 8,
                          backgroundColor: const Color(0xFFF1F5F9),
                          valueColor: const AlwaysStoppedAnimation<Color>(Color(0xFF059669)),
                        ),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        'সম্পন্ন: $done • চলমান: $inProg • বাকি: ${list.length - done - inProg}',
                        style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                      ),
                    ],
                  ),
                ),
              );
            }),
        ],
      ),
    );
  }

  Widget _buildSyllabusManagementTab() {
    final subjects = [
      'সব',
      ...{
        for (final c in _chapters)
          if ((c['subject'] ?? '').toString().trim().isNotEmpty) (c['subject'] ?? '').toString().trim(),
      },
    ];
    final filtered = _chapters.where((c) {
      if (_selectedClassId != null && c['academic_class_id'] != _selectedClassId) return false;
      if (_selectedSubjectFilter != 'সব' && (c['subject'] ?? '').toString().trim() != _selectedSubjectFilter) {
        return false;
      }
      return true;
    }).toList();

    return Column(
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
                  _selectedSubjectFilter = 'সব';
                });
                _loadChapters();
              },
            ),
          ),
        SizedBox(
          height: 46,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
            children: subjects.map((subj) {
              final sel = _selectedSubjectFilter == subj;
              return Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ChoiceChip(
                  label: Text(subj, style: const TextStyle(fontSize: 12)),
                  selected: sel,
                  onSelected: (_) => setState(() => _selectedSubjectFilter = subj),
                ),
              );
            }).toList(),
          ),
        ),
        const Padding(
          padding: EdgeInsets.symmetric(horizontal: 16, vertical: 4),
          child: Align(
            alignment: Alignment.centerLeft,
            child: Text(
              'অধ্যায়ে ট্যাপ করে অগ্রগতি পরিবর্তন করুন (বাকি → চলমান → সম্পন্ন)',
              style: TextStyle(fontSize: 11.5, color: Color(0xFF64748B)),
            ),
          ),
        ),
        Expanded(
          child: filtered.isEmpty
              ? const Center(
                  child: Text(
                    'এখনও কোনো সিলেবাস অধ্যায় যুক্ত করা হয়নি।',
                    style: TextStyle(color: Color(0xFF64748B), fontSize: 13.5),
                  ),
                )
              : RefreshIndicator(
                  onRefresh: _loadChapters,
                  child: ListView.builder(
                    padding: const EdgeInsets.fromLTRB(14, 4, 14, 90),
                    itemCount: filtered.length,
                    itemBuilder: (_, idx) {
                      final ch = filtered[idx];
                      final st = (ch['status'] ?? 'pending').toString();
                      final isPendingSync = (ch['sync_status'] ?? '').toString() == 'pending';
                      final isDone = st == 'completed';
                      final isInProg = st == 'in_progress';
                      final color = isDone
                          ? const Color(0xFF059669)
                          : (isInProg ? const Color(0xFFD97706) : const Color(0xFF64748B));
                      final label = isDone ? 'সম্পন্ন' : (isInProg ? 'চলমান' : 'বাকি');

                      return Card(
                        margin: const EdgeInsets.only(bottom: 8),
                        child: ListTile(
                          onTap: isPendingSync ? null : () => _cycleChapterStatus(ch),
                          leading: Icon(
                            isDone
                                ? Icons.check_circle_rounded
                                : (isInProg ? Icons.autorenew_rounded : Icons.radio_button_unchecked_rounded),
                            color: color,
                          ),
                          title: Text(
                            (ch['chapter'] ?? ch['chapter_title'] ?? '').toString(),
                            style: TextStyle(
                              fontWeight: FontWeight.bold,
                              fontSize: 14,
                              decoration: isDone ? TextDecoration.lineThrough : null,
                            ),
                          ),
                          subtitle: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                '${ch['class_name'] ?? 'সকল শ্রেণি'} • ${ch['subject'] ?? ''}',
                                style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                              ),
                              if (isPendingSync)
                                const Text(
                                  'Pending Sync',
                                  style: TextStyle(
                                    fontSize: 10.5,
                                    fontWeight: FontWeight.bold,
                                    color: Color(0xFFB45309),
                                  ),
                                ),
                            ],
                          ),
                          trailing: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Container(
                                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                decoration: BoxDecoration(
                                  color: color.withValues(alpha: 0.12),
                                  borderRadius: BorderRadius.circular(8),
                                ),
                                child: Text(
                                  label,
                                  style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: color),
                                ),
                              ),
                              if (!isPendingSync) ...[
                                IconButton(
                                  icon: const Icon(Icons.edit_outlined, size: 18),
                                  visualDensity: VisualDensity.compact,
                                  tooltip: 'সম্পাদনা',
                                  onPressed: () => _openEditChapterModal(ch),
                                ),
                                IconButton(
                                  icon: const Icon(Icons.delete_outline_rounded, size: 18, color: Color(0xFFDC2626)),
                                  visualDensity: VisualDensity.compact,
                                  tooltip: 'মুছে ফেলুন',
                                  onPressed: () => _confirmDeleteChapter(ch),
                                ),
                              ],
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                ),
        ),
      ],
    );
  }
}
