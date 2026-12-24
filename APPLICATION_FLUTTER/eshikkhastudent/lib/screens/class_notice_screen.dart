import 'package:flutter/material.dart';

import '../localization/app_localizations.dart';
import '../models/student_hub_models.dart';
import '../services/api_service.dart';
import '../services/student_offline_sync_manager.dart';
import '../widgets/offline_sync_banner.dart';

class ClassNoticeScreen extends StatefulWidget {
  final int studentId;
  final String className;
  final String sectionName;
  final List<Map<String, dynamic>> initialFallbackNotices;

  const ClassNoticeScreen({
    super.key,
    required this.studentId,
    required this.className,
    required this.sectionName,
    this.initialFallbackNotices = const [],
  });

  @override
  State<ClassNoticeScreen> createState() => _ClassNoticeScreenState();
}

class _ClassNoticeScreenState extends State<ClassNoticeScreen> {
  List<ClassNoticeItem> _notices = [];
  bool _loading = true;
  String _selectedCategory = 'all';
  String _searchQuery = '';

  @override
  void initState() {
    super.initState();
    _loadNotices();
  }

  Future<void> _loadNotices() async {
    setState(() => _loading = true);
    final list = await ApiService.getClassNotices(
      studentId: widget.studentId,
      className: widget.className,
      sectionName: widget.sectionName,
      fallbackNotices: widget.initialFallbackNotices,
    );
    if (!mounted) return;
    setState(() {
      _notices = list;
      _loading = false;
    });
  }

  void _markAsRead(ClassNoticeItem item) {
    if (item.isRead) return;
    setState(() => item.isRead = true);
    ApiService.saveClassNoticesCache(widget.studentId, _notices);
    if (StudentOfflineSyncManager.status.value.isOnline && ApiService.currentAuthToken != null) {
      StudentOfflineSyncManager.recordSyncedMutation(
        entityType: 'notice_read',
        title: 'নোটিশ পঠিত: ${item.title}',
        detail: item.className,
        payload: {'notice_id': item.id, 'student_id': widget.studentId},
      );
    } else {
      StudentOfflineSyncManager.enqueueMutation(
        entityType: 'notice_read',
        title: 'নোটিশ পঠিত: ${item.title}',
        detail: item.className,
        payload: {'notice_id': item.id, 'student_id': widget.studentId},
        forceOffline: false,
      );
    }
  }

  void _markAllRead() {
    setState(() {
      for (final n in _notices) {
        n.isRead = true;
      }
    });
    ApiService.saveClassNoticesCache(widget.studentId, _notices);
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          AppLanguage.t(
            'All class notices marked as read',
            'সকল শ্রেণির নোটিশ পঠিত হিসেবে চিহ্নিত হয়েছে',
          ),
        ),
        behavior: SnackBarBehavior.floating,
      ),
    );
  }

  (Color, Color, String, IconData) _categoryStyle(String category) {
    switch (category) {
      case 'urgent':
        return (const Color(0xFFFEE2E2), const Color(0xFFDC2626), AppLanguage.t('Urgent', 'জরুরি'), Icons.campaign_rounded);
      case 'exam':
        return (const Color(0xFFFEF3C7), const Color(0xFFD97706), AppLanguage.t('Exam', 'পরীক্ষা'), Icons.event_note_rounded);
      case 'class':
        return (const Color(0xFFEEF2FF), const Color(0xFF4F46E5), AppLanguage.t('Class', 'শ্রেণি'), Icons.class_rounded);
      default:
        return (const Color(0xFFECFDF5), const Color(0xFF059669), AppLanguage.t('General', 'সাধারণ'), Icons.notifications_active_rounded);
    }
  }

  void _openNoticeDetail(ClassNoticeItem item) {
    _markAsRead(item);
    final style = _categoryStyle(item.category);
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
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Center(
                  child: Container(
                    width: 44,
                    height: 4,
                    decoration: BoxDecoration(
                      color: Colors.grey.shade300,
                      borderRadius: BorderRadius.circular(2),
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                Row(
                  children: [
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                      decoration: BoxDecoration(color: style.$1, borderRadius: BorderRadius.circular(12)),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(style.$4, size: 14, color: style.$2),
                          const SizedBox(width: 4),
                          Text(style.$3, style: TextStyle(color: style.$2, fontWeight: FontWeight.bold, fontSize: 12)),
                        ],
                      ),
                    ),
                    const Spacer(),
                    Text(
                      item.publishedAt,
                      style: TextStyle(color: Colors.grey.shade600, fontSize: 12),
                    ),
                  ],
                ),
                const SizedBox(height: 14),
                Text(
                  item.title,
                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                ),
                const SizedBox(height: 8),
                Text(
                  '${item.className} • ${item.sectionName}',
                  style: const TextStyle(fontSize: 12, color: Color(0xFF4F46E5), fontWeight: FontWeight.w600),
                ),
                const SizedBox(height: 14),
                Text(
                  item.body,
                  style: const TextStyle(fontSize: 14, color: Color(0xFF334155), height: 1.6),
                ),
                if (item.attachmentName != null && item.attachmentName!.isNotEmpty) ...[
                  const SizedBox(height: 16),
                  Container(
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: const Color(0xFFF8FAFC),
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(color: const Color(0xFFE2E8F0)),
                    ),
                    child: Row(
                      children: [
                        const Icon(Icons.picture_as_pdf_rounded, color: Color(0xFFEF4444)),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Text(
                            item.attachmentName!,
                            style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                          ),
                        ),
                        const Icon(Icons.offline_pin_rounded, color: Color(0xFF10B981), size: 20),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 16),
                Row(
                  children: [
                    Icon(Icons.person_outline_rounded, size: 16, color: Colors.grey.shade600),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        'প্রকাশক: ${item.publishedBy}',
                        style: TextStyle(fontSize: 12, color: Colors.grey.shade700),
                      ),
                    ),
                  ],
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
    final unreadCount = _notices.where((n) => !n.isRead).length;
    final filtered = _notices.where((n) {
      final matchesCat = _selectedCategory == 'all' || n.category == _selectedCategory;
      final q = _searchQuery.trim().toLowerCase();
      final matchesSearch = q.isEmpty ||
          n.title.toLowerCase().contains(q) ||
          n.body.toLowerCase().contains(q) ||
          n.publishedBy.toLowerCase().contains(q);
      return matchesCat && matchesSearch;
    }).toList();

    final filters = [
      ('all', AppLanguage.t('All', 'সব')),
      ('urgent', AppLanguage.t('Urgent', 'জরুরি')),
      ('exam', AppLanguage.t('Exam', 'পরীক্ষা')),
      ('class', AppLanguage.t('Class', 'শ্রেণি')),
      ('general', AppLanguage.t('General', 'সাধারণ')),
    ];

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(AppLanguage.t('Class Notice', 'শ্রেণির নোটিশ'), style: const TextStyle(fontWeight: FontWeight.bold)),
        actions: [
          if (unreadCount > 0)
            TextButton(
              onPressed: _markAllRead,
              child: Text(AppLanguage.t('Mark All Read', 'সব পঠিত'), style: const TextStyle(fontWeight: FontWeight.bold)),
            ),
        ],
      ),
      body: Column(
        children: [
          const StudentOfflineSyncBanner(),
          Container(
            width: double.infinity,
            margin: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                colors: [Color(0xFF4F46E5), Color(0xFF6366F1)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.circular(18),
            ),
            child: Row(
              children: [
                Container(
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.18),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: const Icon(Icons.campaign_rounded, color: Colors.white, size: 24),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '${widget.className} • ${widget.sectionName}',
                        style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        unreadCount > 0
                            ? AppLanguage.t(
                                'Total ${_notices.length} notices • $unreadCount unread',
                                'মোট ${_notices.length}টি নোটিশ • $unreadCountটি অপঠিত',
                              )
                            : AppLanguage.t(
                                'All notices read (Available offline)',
                                'সকল নোটিশ পড়া হয়েছে (অফলাইনেও দেখা যাবে)',
                              ),
                        style: const TextStyle(color: Color(0xFFE0E7FF), fontSize: 12),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
            child: TextField(
              onChanged: (v) => setState(() => _searchQuery = v),
              decoration: InputDecoration(
                hintText: AppLanguage.t('Search notices...', 'নোটিশ খুঁজুন...'),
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
          SizedBox(
            height: 44,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              children: filters.map((f) {
                final selected = _selectedCategory == f.$1;
                return Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(
                      f.$2,
                      style: TextStyle(
                        color: selected ? Colors.white : const Color(0xFF475569),
                        fontWeight: FontWeight.w600,
                        fontSize: 12,
                      ),
                    ),
                    selected: selected,
                    selectedColor: const Color(0xFF4F46E5),
                    backgroundColor: Colors.white,
                    onSelected: (_) => setState(() => _selectedCategory = f.$1),
                  ),
                );
              }).toList(),
            ),
          ),
          const SizedBox(height: 6),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : filtered.isEmpty
                    ? const Center(
                        child: Text(
                          'এই ক্যাটাগরিতে কোনো নোটিশ পাওয়া যায়নি।',
                          style: TextStyle(color: Color(0xFF64748B)),
                        ),
                      )
                    : RefreshIndicator(
                        onRefresh: _loadNotices,
                        child: ListView.builder(
                          padding: const EdgeInsets.fromLTRB(16, 4, 16, 20),
                          itemCount: filtered.length,
                          itemBuilder: (context, index) {
                            final item = filtered[index];
                            final style = _categoryStyle(item.category);
                            return Container(
                              margin: const EdgeInsets.only(bottom: 12),
                              decoration: BoxDecoration(
                                color: item.isRead ? Colors.white : const Color(0xFFF5F7FF),
                                borderRadius: BorderRadius.circular(18),
                                border: Border.all(
                                  color: item.isRead ? const Color(0xFFE2E8F0) : const Color(0xFFC7D2FE),
                                ),
                              ),
                              child: InkWell(
                                borderRadius: BorderRadius.circular(18),
                                onTap: () => _openNoticeDetail(item),
                                child: Padding(
                                  padding: const EdgeInsets.all(14),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        children: [
                                          Container(
                                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                            decoration: BoxDecoration(
                                              color: style.$1,
                                              borderRadius: BorderRadius.circular(8),
                                            ),
                                            child: Text(
                                              style.$3,
                                              style: TextStyle(
                                                color: style.$2,
                                                fontSize: 11,
                                                fontWeight: FontWeight.bold,
                                              ),
                                            ),
                                          ),
                                          if (item.isPinned) ...[
                                            const SizedBox(width: 6),
                                            const Icon(Icons.push_pin_rounded, size: 14, color: Color(0xFF4F46E5)),
                                          ],
                                          const Spacer(),
                                          if (!item.isRead)
                                            Container(
                                              width: 8,
                                              height: 8,
                                              margin: const EdgeInsets.only(right: 6),
                                              decoration: const BoxDecoration(
                                                color: Color(0xFF4F46E5),
                                                shape: BoxShape.circle,
                                              ),
                                            ),
                                          Text(
                                            item.publishedAt,
                                            style: TextStyle(fontSize: 11, color: Colors.grey.shade600),
                                          ),
                                        ],
                                      ),
                                      const SizedBox(height: 8),
                                      Text(
                                        item.title,
                                        style: const TextStyle(
                                          fontWeight: FontWeight.bold,
                                          fontSize: 15,
                                          color: Color(0xFF0F172A),
                                        ),
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        item.body,
                                        maxLines: 2,
                                        overflow: TextOverflow.ellipsis,
                                        style: TextStyle(fontSize: 13, color: Colors.grey.shade700, height: 1.4),
                                      ),
                                      const SizedBox(height: 8),
                                      Row(
                                        children: [
                                          Icon(Icons.person_outline_rounded, size: 14, color: Colors.grey.shade500),
                                          const SizedBox(width: 4),
                                          Expanded(
                                            child: Text(
                                              item.publishedBy,
                                              maxLines: 1,
                                              overflow: TextOverflow.ellipsis,
                                              style: TextStyle(fontSize: 11, color: Colors.grey.shade600),
                                            ),
                                          ),
                                          if (item.attachmentName != null)
                                            const Icon(Icons.attach_file_rounded, size: 15, color: Color(0xFF4F46E5)),
                                        ],
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                            );
                          },
                        ),
                      ),
          ),
        ],
      ),
    );
  }
}
