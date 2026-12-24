import 'package:flutter/material.dart';

import '../localization/app_localizations.dart';
import '../models/student_hub_models.dart';
import '../services/api_service.dart';
import '../services/student_offline_sync_manager.dart';
import '../widgets/offline_sync_banner.dart';

class GuardianNotificationScreen extends StatefulWidget {
  final int? studentId;
  final String? studentName;

  const GuardianNotificationScreen({
    super.key,
    this.studentId,
    this.studentName,
  });

  @override
  State<GuardianNotificationScreen> createState() => _GuardianNotificationScreenState();
}

class _GuardianNotificationScreenState extends State<GuardianNotificationScreen> {
  List<GuardianNotificationItem> _notifications = [];
  bool _loading = true;
  String _selectedCategory = 'all'; // 'all', 'attendance', 'study', 'exam'

  @override
  void initState() {
    super.initState();
    _loadNotifications();
  }

  Future<void> _loadNotifications() async {
    setState(() => _loading = true);
    final list = await ApiService.getGuardianNotifications(studentId: widget.studentId);
    if (!mounted) return;
    setState(() {
      _notifications = list;
      _loading = false;
    });
  }

  Future<void> _markRead(GuardianNotificationItem item) async {
    if (item.isRead) return;
    setState(() => item.isRead = true);
    await ApiService.markGuardianNotificationRead(item.id);
    StudentOfflineSyncManager.cacheList(
      'guardian_notifications_${widget.studentId ?? 0}',
      _notifications.map((e) => e.toJson()).toList(),
      label: 'অভিভাবক নোটিফিকেশন',
    );
    if (mounted && ApiService.lastNotificationReadPendingSync) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          behavior: SnackBarBehavior.floating,
          backgroundColor: const Color(0xFFD97706),
          content: Text(
            AppLanguage.isBangla
                ? 'অফলাইনে পঠিত চিহ্নিত হয়েছে (Pending Sync)। ইন্টারনেট এলে সিঙ্ক হবে।'
                : 'Marked read offline (Pending Sync). Will sync when online.',
          ),
        ),
      );
    }
  }

  Future<void> _markAllRead() async {
    setState(() {
      for (final n in _notifications) {
        n.isRead = true;
      }
    });
    StudentOfflineSyncManager.cacheList(
      'guardian_notifications_${widget.studentId ?? 0}',
      _notifications.map((e) => e.toJson()).toList(),
      label: 'অভিভাবক নোটিফিকেশন',
    );
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        behavior: SnackBarBehavior.floating,
        content: Text('সকল অভিভাবক আপডেট পঠিত হিসেবে চিহ্নিত হয়েছে'),
      ),
    );
  }

  (IconData, Color, Color, String) _categoryStyle(String cat) {
    switch (cat) {
      case 'attendance':
        return (Icons.how_to_reg_rounded, const Color(0xFF059669), const Color(0xFFECFDF5), AppLanguage.t('Attendance', 'হাজিরা'));
      case 'study':
        return (Icons.auto_stories_rounded, const Color(0xFF2563EB), const Color(0xFFEFF6FF), AppLanguage.t('Study & Homework', 'পড়া ও হোমওয়ার্ক'));
      case 'exam':
        return (Icons.assignment_turned_in_rounded, const Color(0xFFD97706), const Color(0xFFFEF3C7), AppLanguage.t('Exam', 'পরীক্ষা'));
      default:
        return (Icons.notifications_active_rounded, const Color(0xFF4F46E5), const Color(0xFFEEF2FF), AppLanguage.t('General', 'সাধারণ'));
    }
  }

  @override
  Widget build(BuildContext context) {
    final unread = _notifications.where((n) => !n.isRead).length;
    final filtered = _selectedCategory == 'all'
        ? _notifications
        : _notifications.where((n) => n.category == _selectedCategory).toList();

    final filters = [
      ('all', AppLanguage.t('All Updates', 'সব আপডেট')),
      ('attendance', AppLanguage.t('Attendance', 'হাজিরা')),
      ('study', AppLanguage.t('Study & Homework', 'পড়া ও হোমওয়ার্ক')),
      ('exam', AppLanguage.t('Exam', 'পরীক্ষা')),
    ];

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(
          widget.studentName != null
              ? '${AppLanguage.t('Guardian Alerts', 'অভিভাবক আপডেট')} • ${widget.studentName}'
              : AppLanguage.t('Guardian Notifications', 'অভিভাবক নোটিফিকেশন'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
        ),
        actions: [
          if (unread > 0)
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
            margin: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                colors: [Color(0xFF0F172A), Color(0xFF1E3A8A)],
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
                    color: Colors.white.withValues(alpha: 0.16),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: const Icon(Icons.family_restroom_rounded, color: Colors.white, size: 24),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        AppLanguage.t(
                          'Instant updates on attendance, study & exams',
                          'সন্তানের হাজিরা, পড়া ও পরীক্ষার তাৎক্ষণিক আপডেট',
                        ),
                        style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 13.5),
                      ),
                      const SizedBox(height: 3),
                      Text(
                        unread > 0
                            ? AppLanguage.t(
                                '$unread new unread update(s)',
                                '$unreadটি নতুন অপঠিত আপডেট রয়েছে',
                              )
                            : AppLanguage.t(
                                'All updates viewed',
                                'সকল আপডেট দেখা সম্পন্ন হয়েছে',
                              ),
                        style: const TextStyle(color: Color(0xFFBFDBFE), fontSize: 12),
                      ),
                    ],
                  ),
                ),
              ],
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
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: selected ? Colors.white : const Color(0xFF475569),
                      ),
                    ),
                    selected: selected,
                    selectedColor: const Color(0xFF2563EB),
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
                          'এই ক্যাটাগরিতে কোনো অভিভাবক নোটিফিকেশন নেই।',
                          style: TextStyle(color: Color(0xFF64748B)),
                        ),
                      )
                    : RefreshIndicator(
                        onRefresh: _loadNotifications,
                        child: ListView.builder(
                          padding: const EdgeInsets.fromLTRB(16, 4, 16, 20),
                          itemCount: filtered.length,
                          itemBuilder: (_, idx) {
                            final item = filtered[idx];
                            final style = _categoryStyle(item.category);
                            return Container(
                              margin: const EdgeInsets.only(bottom: 10),
                              decoration: BoxDecoration(
                                color: item.isRead ? Colors.white : const Color(0xFFEFF6FF),
                                borderRadius: BorderRadius.circular(16),
                                border: Border.all(
                                  color: item.isRead ? const Color(0xFFE2E8F0) : const Color(0xFFBFDBFE),
                                ),
                              ),
                              child: InkWell(
                                borderRadius: BorderRadius.circular(16),
                                onTap: () => _markRead(item),
                                child: Padding(
                                  padding: const EdgeInsets.all(14),
                                  child: Row(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Container(
                                        padding: const EdgeInsets.all(10),
                                        decoration: BoxDecoration(
                                          color: style.$3,
                                          borderRadius: BorderRadius.circular(12),
                                        ),
                                        child: Icon(style.$1, color: style.$2, size: 20),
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
                                                    color: style.$3,
                                                    borderRadius: BorderRadius.circular(6),
                                                  ),
                                                  child: Text(
                                                    style.$4,
                                                    style: TextStyle(
                                                      fontSize: 10,
                                                      fontWeight: FontWeight.bold,
                                                      color: style.$2,
                                                    ),
                                                  ),
                                                ),
                                                const SizedBox(width: 6),
                                                Expanded(
                                                  child: Text(
                                                    item.studentName,
                                                    maxLines: 1,
                                                    overflow: TextOverflow.ellipsis,
                                                    style: const TextStyle(
                                                      fontSize: 11,
                                                      fontWeight: FontWeight.w600,
                                                      color: Color(0xFF475569),
                                                    ),
                                                  ),
                                                ),
                                                if (!item.isRead)
                                                  Container(
                                                    width: 8,
                                                    height: 8,
                                                    decoration: const BoxDecoration(
                                                      color: Color(0xFF2563EB),
                                                      shape: BoxShape.circle,
                                                    ),
                                                  ),
                                              ],
                                            ),
                                            const SizedBox(height: 6),
                                            Text(
                                              item.title,
                                              style: const TextStyle(
                                                fontWeight: FontWeight.bold,
                                                fontSize: 14,
                                                color: Color(0xFF0F172A),
                                              ),
                                            ),
                                            const SizedBox(height: 3),
                                            Text(
                                              item.body,
                                              style: TextStyle(
                                                fontSize: 12.5,
                                                color: Colors.grey.shade700,
                                                height: 1.4,
                                              ),
                                            ),
                                            const SizedBox(height: 6),
                                            Text(
                                              item.createdAt,
                                              style: TextStyle(fontSize: 11, color: Colors.grey.shade500),
                                            ),
                                          ],
                                        ),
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
