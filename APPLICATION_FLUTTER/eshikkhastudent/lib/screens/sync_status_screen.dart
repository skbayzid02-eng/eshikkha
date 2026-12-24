import 'package:flutter/material.dart';

import '../localization/app_localizations.dart';
import '../services/student_offline_sync_manager.dart';

class SyncStatusScreen extends StatefulWidget {
  const SyncStatusScreen({super.key});

  @override
  State<SyncStatusScreen> createState() => _SyncStatusScreenState();
}

class _SyncStatusScreenState extends State<SyncStatusScreen> with SingleTickerProviderStateMixin {
  late final TabController _tabController;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 3, vsync: this);
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  String _formatTs(String? raw) {
    if (raw == null || raw.trim().isEmpty) return 'এখনও সিঙ্ক হয়নি';
    final dt = DateTime.tryParse(raw);
    if (dt == null) return raw;
    final local = dt.toLocal();
    final h = local.hour.toString().padLeft(2, '0');
    final m = local.minute.toString().padLeft(2, '0');
    return '${local.day.toString().padLeft(2, '0')}/${local.month.toString().padLeft(2, '0')}/${local.year} • $h:$m';
  }

  Future<void> _triggerSync() async {
    final ok = await StudentOfflineSyncManager.syncNow();
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        behavior: SnackBarBehavior.floating,
        backgroundColor: ok ? const Color(0xFF059669) : const Color(0xFFD97706),
        content: Text(
          ok
              ? 'সকল অপেক্ষমান তথ্য সার্ভারে সিঙ্ক হয়েছে!'
              : 'সার্ভারের সাথে সংযোগ নেই — অফলাইন মোডে সকল তথ্য নিরাপদ আছে।',
        ),
      ),
    );
    setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<StudentOfflineStatus>(
      valueListenable: StudentOfflineSyncManager.status,
      builder: (context, syncStatus, _) {
        final pendingItems = StudentOfflineSyncManager.getOutbox();
        final syncedItems = StudentOfflineSyncManager.getSyncedHistory();
        final cacheMeta = StudentOfflineSyncManager.getCacheMetadata().values
            .whereType<Map<String, dynamic>>()
            .toList();

        return Scaffold(
          backgroundColor: const Color(0xFFF8FAFC),
          appBar: AppBar(
            title: Text(
              AppLanguage.t('Sync Status & Offline Data', 'সিঙ্ক স্ট্যাটাস ও অফলাইন ডাটা'),
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
            ),
            bottom: TabBar(
              controller: _tabController,
              labelColor: const Color(0xFF4F46E5),
              unselectedLabelColor: const Color(0xFF64748B),
              indicatorColor: const Color(0xFF4F46E5),
              tabs: [
                Tab(text: '${AppLanguage.t('Pending', 'অপেক্ষায়')} (${pendingItems.length})'),
                Tab(text: '${AppLanguage.t('Sent', 'পাঠানো হয়েছে')} (${syncedItems.length})'),
                Tab(text: '${AppLanguage.t('Offline Cache', 'অফলাইন ক্যাশ')} (${cacheMeta.length})'),
              ],
            ),
          ),
          body: Column(
            children: [
              // Connection & Offline-First Status Card
              Container(
                margin: const EdgeInsets.all(16),
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    colors: syncStatus.isOnline
                        ? const [Color(0xFF065F46), Color(0xFF10B981)]
                        : const [Color(0xFF92400E), Color(0xFFD97706)],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Icon(
                          syncStatus.isOnline ? Icons.cloud_done_rounded : Icons.cloud_off_rounded,
                          color: Colors.white,
                          size: 26,
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                syncStatus.isOnline
                                    ? AppLanguage.t('Online Mode Active', 'অনলাইন মোড সক্রিয়')
                                    : AppLanguage.t('Offline-First Mode Active', 'অফলাইন ফার্স্ট মোড সক্রিয়'),
                                style: const TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.bold),
                              ),
                              Text(
                                '${AppLanguage.t('Last Synced', 'সর্বশেষ সিঙ্ক')}: ${_formatTs(syncStatus.lastSyncedAt)}',
                                style: const TextStyle(color: Colors.white70, fontSize: 12),
                              ),
                            ],
                          ),
                        ),
                        ElevatedButton.icon(
                          onPressed: syncStatus.isSyncing ? null : _triggerSync,
                          icon: syncStatus.isSyncing
                              ? const SizedBox(
                                  width: 14,
                                  height: 14,
                                  child: CircularProgressIndicator(strokeWidth: 2),
                                )
                              : const Icon(Icons.sync_rounded, size: 16),
                          label: Text(AppLanguage.t('Sync', 'সিঙ্ক'), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                          style: ElevatedButton.styleFrom(
                            backgroundColor: Colors.white,
                            foregroundColor: syncStatus.isOnline
                                ? const Color(0xFF065F46)
                                : const Color(0xFF92400E),
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        _summaryChip(AppLanguage.t('Pending', 'অপেক্ষায়'), '${pendingItems.length}'),
                        const SizedBox(width: 8),
                        _summaryChip(AppLanguage.t('Sent', 'পাঠানো হয়েছে'), '${syncedItems.length}'),
                        const SizedBox(width: 8),
                        _summaryChip(AppLanguage.t('Offline Data', 'অফলাইন ডাটা'), '${cacheMeta.length}'),
                      ],
                    ),
                  ],
                ),
              ),
              Expanded(
                child: TabBarView(
                  controller: _tabController,
                  children: [
                    _buildPendingTab(pendingItems),
                    _buildSyncedTab(syncedItems),
                    _buildCacheTab(cacheMeta),
                  ],
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  Widget _summaryChip(String label, String value) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 8),
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.16),
          borderRadius: BorderRadius.circular(12),
        ),
        child: Column(
          children: [
            Text(value, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 16)),
            Text(label, style: const TextStyle(color: Colors.white70, fontSize: 11)),
          ],
        ),
      ),
    );
  }

  Widget _buildPendingTab(List<Map<String, dynamic>> items) {
    if (items.isEmpty) {
      return Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.check_circle_outline_rounded, size: 54, color: Colors.green.shade400),
            const SizedBox(height: 10),
            const Text(
              'কোনো তথ্য সিঙ্কের অপেক্ষায় নেই',
              style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Color(0xFF0F172A)),
            ),
            const SizedBox(height: 4),
            Text(
              'অফলাইনে করা যেকোনো কাজ এখানে তালিকাভুক্ত হবে',
              style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
            ),
          ],
        ),
      );
    }

    return ListView.builder(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 20),
      itemCount: items.length,
      itemBuilder: (_, idx) {
        final item = items[idx];
        final entityType = (item['entity_type'] ?? '').toString();
        final title = (item['title'] ?? StudentOfflineSyncManager.labelForEntityType(entityType)).toString();
        final detail = (item['detail'] ?? '').toString();
        final cid = (item['client_mutation_id'] ?? '').toString();

        return Container(
          margin: const EdgeInsets.only(bottom: 10),
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFFDE68A)),
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                padding: const EdgeInsets.all(9),
                decoration: BoxDecoration(
                  color: const Color(0xFFFEF3C7),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(Icons.schedule_send_rounded, color: Color(0xFFD97706), size: 20),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            title,
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                        ),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                          decoration: BoxDecoration(
                            color: const Color(0xFFFEF3C7),
                            borderRadius: BorderRadius.circular(6),
                          ),
                          child: const Text(
                            'অপেক্ষায় আছে',
                            style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: Color(0xFF92400E)),
                          ),
                        ),
                      ],
                    ),
                    if (detail.isNotEmpty) ...[
                      const SizedBox(height: 4),
                      Text(detail, style: TextStyle(fontSize: 12, color: Colors.grey.shade700)),
                    ],
                    const SizedBox(height: 6),
                    Text(
                      'তৈরির সময়: ${_formatTs(item['client_updated_at']?.toString())}',
                      style: TextStyle(fontSize: 11, color: Colors.grey.shade500),
                    ),
                  ],
                ),
              ),
              IconButton(
                tooltip: 'তালিকা থেকে সরান',
                icon: const Icon(Icons.close_rounded, size: 18, color: Color(0xFF94A3B8)),
                onPressed: () {
                  StudentOfflineSyncManager.removeOutboxItem(cid);
                  setState(() {});
                },
              ),
            ],
          ),
        );
      },
    );
  }

  Widget _buildSyncedTab(List<Map<String, dynamic>> items) {
    if (items.isEmpty) {
      return Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.cloud_done_outlined, size: 54, color: Colors.grey.shade400),
            const SizedBox(height: 10),
            const Text(
              'এখনও কোনো পাঠানো তথ্যের ইতিহাস নেই',
              style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Color(0xFF0F172A)),
            ),
            const SizedBox(height: 4),
            Text(
              'হোমওয়ার্ক, ছুটির আবেদন বা আলোচনা পাঠানো হলে এখানে দেখাবে',
              style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
            ),
          ],
        ),
      );
    }

    return ListView.builder(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 20),
      itemCount: items.length,
      itemBuilder: (_, idx) {
        final item = items[idx];
        final entityType = (item['entity_type'] ?? '').toString();
        final title = (item['title'] ?? StudentOfflineSyncManager.labelForEntityType(entityType)).toString();
        final detail = (item['detail'] ?? '').toString();

        return Container(
          margin: const EdgeInsets.only(bottom: 10),
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFA7F3D0)),
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                padding: const EdgeInsets.all(9),
                decoration: BoxDecoration(
                  color: const Color(0xFFECFDF5),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(Icons.cloud_done_rounded, color: Color(0xFF059669), size: 20),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            title,
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                        ),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                          decoration: BoxDecoration(
                            color: const Color(0xFFECFDF5),
                            borderRadius: BorderRadius.circular(6),
                          ),
                          child: const Text(
                            'পাঠানো হয়েছে',
                            style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: Color(0xFF065F46)),
                          ),
                        ),
                      ],
                    ),
                    if (detail.isNotEmpty) ...[
                      const SizedBox(height: 4),
                      Text(detail, style: TextStyle(fontSize: 12, color: Colors.grey.shade700)),
                    ],
                    const SizedBox(height: 6),
                    Text(
                      'সিঙ্ক সময়: ${_formatTs(item['synced_at']?.toString())}',
                      style: TextStyle(fontSize: 11, color: Colors.grey.shade500),
                    ),
                  ],
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  Widget _buildCacheTab(List<Map<String, dynamic>> cacheMeta) {
    if (cacheMeta.isEmpty) {
      return const Center(
        child: Text(
          'অফলাইন ক্যাশ তৈরি হচ্ছে...',
          style: TextStyle(color: Color(0xFF64748B)),
        ),
      );
    }

    return ListView.builder(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 20),
      itemCount: cacheMeta.length,
      itemBuilder: (_, idx) {
        final item = cacheMeta[idx];
        return Container(
          margin: const EdgeInsets.only(bottom: 10),
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFE2E8F0)),
          ),
          child: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(9),
                decoration: BoxDecoration(
                  color: const Color(0xFFEEF2FF),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(Icons.offline_pin_rounded, color: Color(0xFF4F46E5), size: 20),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      (item['label'] ?? item['key'] ?? 'ডাটা').toString(),
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      'হালনাগাদ: ${_formatTs(item['updated_at']?.toString())}',
                      style: TextStyle(fontSize: 11, color: Colors.grey.shade600),
                    ),
                  ],
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: const Color(0xFFECFDF5),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: const Text(
                  'অফলাইনে প্রস্তুত',
                  style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: Color(0xFF059669)),
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}
