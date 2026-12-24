import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/academic_models.dart';
import '../services/offline_sync_manager.dart';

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
  static const _storageKey = 'teacher_syllabus_chapters_v1';
  late final TabController _tabController;
  late List<Map<String, dynamic>> _chapters;
  String _selectedClassFilter = 'সব';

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

  void _loadChapters() {
    final saved = OfflineSyncManager.readLocalJsonList(_storageKey);
    if (saved != null && saved.isNotEmpty) {
      _chapters = saved;
      return;
    }

    final cls1 = widget.classes.isNotEmpty ? widget.classes.first.name : 'দশম শ্রেণি';
    final cls2 = widget.classes.length > 1 ? widget.classes[1].name : 'নবম শ্রেণি';
    _chapters = [
      {
        'id': 'ch_1',
        'class_name': cls1,
        'subject': 'উচ্চতর গণিত',
        'chapter': 'অধ্যায় ১: সেট ও ফাংশন',
        'status': 'completed',
      },
      {
        'id': 'ch_2',
        'class_name': cls1,
        'subject': 'উচ্চতর গণিত',
        'chapter': 'অধ্যায় ৩: জ্যামিতি ও সরলরেখা',
        'status': 'completed',
      },
      {
        'id': 'ch_3',
        'class_name': cls1,
        'subject': 'উচ্চতর গণিত',
        'chapter': 'অধ্যায় ৫: সমীকরণ ও অসমতা',
        'status': 'in_progress',
      },
      {
        'id': 'ch_4',
        'class_name': cls1,
        'subject': 'পদার্থবিজ্ঞান',
        'chapter': 'অধ্যায় ২: গতি ও বল',
        'status': 'completed',
      },
      {
        'id': 'ch_5',
        'class_name': cls1,
        'subject': 'পদার্থবিজ্ঞান',
        'chapter': 'অধ্যায় ৪: কাজ, ক্ষমতা ও শক্তি',
        'status': 'pending',
      },
      {
        'id': 'ch_6',
        'class_name': cls2,
        'subject': 'সাধারণ গণিত',
        'chapter': 'অধ্যায় ২: বীজগাণিতিক রাশি',
        'status': 'completed',
      },
      {
        'id': 'ch_7',
        'class_name': cls2,
        'subject': 'সাধারণ গণিত',
        'chapter': 'অধ্যায় ৪: সূচক ও লগারিদম',
        'status': 'in_progress',
      },
      {
        'id': 'ch_8',
        'class_name': cls2,
        'subject': 'বিজ্ঞান',
        'chapter': 'অধ্যায় ১: উন্নততর জীবনধারা',
        'status': 'pending',
      },
    ];
    OfflineSyncManager.saveLocalJsonList(_storageKey, _chapters);
  }

  void _cycleChapterStatus(Map<String, dynamic> ch) {
    final curr = (ch['status'] ?? 'pending').toString();
    final next = curr == 'pending'
        ? 'in_progress'
        : (curr == 'in_progress' ? 'completed' : 'pending');
    setState(() => ch['status'] = next);
    OfflineSyncManager.saveLocalJsonList(_storageKey, _chapters);
    if (OfflineSyncManager.status.value.isOnline) {
      OfflineSyncManager.recordSyncedItem(
        entityType: 'syllabus_progress',
        title: 'সিলেবাস আপডেট: ${ch['subject']}',
        detail: '${ch['chapter']} → $next',
      );
    } else {
      OfflineSyncManager.enqueueMutation(
        entityType: 'syllabus_progress',
        title: 'সিলেবাস আপডেট: ${ch['subject']}',
        detail: '${ch['chapter']} → $next',
        payload: Map<String, dynamic>.from(ch),
      );
    }
  }

  void _openAddChapterModal() {
    String clsName = widget.classes.isNotEmpty ? widget.classes.first.name : 'দশম শ্রেণি';
    final subCtrl = TextEditingController(text: 'উচ্চতর গণিত');
    final chCtrl = TextEditingController();

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) => Padding(
          padding: EdgeInsets.fromLTRB(20, 16, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text('নতুন সিলেবাস অধ্যায় যুক্ত করুন', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
              const SizedBox(height: 12),
              if (widget.classes.isNotEmpty)
                DropdownButtonFormField<String>(
                  value: clsName,
                  decoration: InputDecoration(
                    labelText: 'শ্রেণি',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                  items: widget.classes
                      .map((c) => DropdownMenuItem(value: c.name, child: Text(c.name)))
                      .toList(),
                  onChanged: (v) {
                    if (v != null) setSheetState(() => clsName = v);
                  },
                ),
              const SizedBox(height: 10),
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
                  hintText: 'যেমন: অধ্যায় ৬ — ত্রিকোণমিতি',
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                ),
              ),
              const SizedBox(height: 14),
              ElevatedButton(
                onPressed: () {
                  if (subCtrl.text.trim().isEmpty || chCtrl.text.trim().isEmpty) return;
                  final item = {
                    'id': 'ch_${DateTime.now().millisecondsSinceEpoch}',
                    'class_name': clsName,
                    'subject': subCtrl.text.trim(),
                    'chapter': chCtrl.text.trim(),
                    'status': 'pending',
                  };
                  setState(() => _chapters.insert(0, item));
                  OfflineSyncManager.saveLocalJsonList(_storageKey, _chapters);
                  Navigator.of(ctx).pop();
                },
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFF059669),
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                ),
                child: const Text('সিলেবাসে সংরক্ষণ করুন', style: TextStyle(fontWeight: FontWeight.bold)),
              ),
            ],
          ),
        ),
      ),
    );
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
      body: TabBarView(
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
      final key = '${ch['class_name']} • ${ch['subject']}';
      grouped.putIfAbsent(key, () => []).add(ch);
    }

    final totalAll = _chapters.length;
    final doneAll = _chapters.where((c) => c['status'] == 'completed').length;
    final overallPct = totalAll == 0 ? 0 : ((doneAll / totalAll) * 100).round();

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 90),
      children: [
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
    );
  }

  Widget _buildSyllabusManagementTab() {
    final classNames = ['সব', ..._chapters.map((c) => (c['class_name'] ?? '').toString()).toSet()];
    final filtered = _selectedClassFilter == 'সব'
        ? _chapters
        : _chapters.where((c) => c['class_name'] == _selectedClassFilter).toList();

    return Column(
      children: [
        SizedBox(
          height: 46,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
            children: classNames.map((cn) {
              final sel = _selectedClassFilter == cn;
              return Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ChoiceChip(
                  label: Text(cn, style: const TextStyle(fontSize: 12)),
                  selected: sel,
                  onSelected: (_) => setState(() => _selectedClassFilter = cn),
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
          child: ListView.builder(
            padding: const EdgeInsets.fromLTRB(14, 4, 14, 90),
            itemCount: filtered.length,
            itemBuilder: (_, idx) {
              final ch = filtered[idx];
              final st = (ch['status'] ?? 'pending').toString();
              final isDone = st == 'completed';
              final isInProg = st == 'in_progress';
              final color = isDone
                  ? const Color(0xFF059669)
                  : (isInProg ? const Color(0xFFD97706) : const Color(0xFF64748B));
              final label = isDone ? 'সম্পন্ন' : (isInProg ? 'চলমান' : 'বাকি');

              return Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  onTap: () => _cycleChapterStatus(ch),
                  leading: Icon(
                    isDone
                        ? Icons.check_circle_rounded
                        : (isInProg ? Icons.autorenew_rounded : Icons.radio_button_unchecked_rounded),
                    color: color,
                  ),
                  title: Text(
                    (ch['chapter'] ?? '').toString(),
                    style: TextStyle(
                      fontWeight: FontWeight.bold,
                      fontSize: 14,
                      decoration: isDone ? TextDecoration.lineThrough : null,
                    ),
                  ),
                  subtitle: Text(
                    '${ch['class_name']} • ${ch['subject']}',
                    style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                  ),
                  trailing: Container(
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
                ),
              );
            },
          ),
        ),
      ],
    );
  }
}
