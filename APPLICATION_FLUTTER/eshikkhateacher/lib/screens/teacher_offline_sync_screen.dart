import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../services/offline_sync_manager.dart';

class TeacherOfflineSyncScreen extends StatefulWidget {
  const TeacherOfflineSyncScreen({super.key});

  @override
  State<TeacherOfflineSyncScreen> createState() => _TeacherOfflineSyncScreenState();
}

class _TeacherOfflineSyncScreenState extends State<TeacherOfflineSyncScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tabController;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this);
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  String _formatTs(String? raw) {
    if (raw == null || raw.isEmpty) return 'এখনও সিঙ্ক হয়নি';
    final dt = DateTime.tryParse(raw);
    if (dt == null) return raw;
    final l = dt.toLocal();
    return '${l.day.toString().padLeft(2, '0')}/${l.month.toString().padLeft(2, '0')}/${l.year} • ${l.hour.toString().padLeft(2, '0')}:${l.minute.toString().padLeft(2, '0')}';
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<TeacherOfflineStatus>(
      valueListenable: OfflineSyncManager.status,
      builder: (context, syncStatus, _) {
        final pending = OfflineSyncManager.getOutbox();
        final synced = OfflineSyncManager.getSyncedHistory();

        return Scaffold(
          backgroundColor: const Color(0xFFF8FAFC),
          appBar: AppBar(
            title: Text(
              TeacherLanguage.t('Offline & Auto Sync Center', 'অফলাইন ও অটো সিঙ্ক সেন্টার'),
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
            ),
            bottom: TabBar(
              controller: _tabController,
              labelColor: const Color(0xFF059669),
              unselectedLabelColor: const Color(0xFF64748B),
              indicatorColor: const Color(0xFF059669),
              tabs: [
                Tab(text: '${TeacherLanguage.t('Pending', 'অপেক্ষমাণ')} (${pending.length})'),
                Tab(text: '${TeacherLanguage.t('Sent', 'পাঠানো হয়েছে')} (${synced.length})'),
              ],
            ),
          ),
          body: Column(
            children: [
              Container(
                margin: const EdgeInsets.all(14),
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    colors: syncStatus.isOnline
                        ? const [Color(0xFF065F46), Color(0xFF059669)]
                        : const [Color(0xFF92400E), Color(0xFFD97706)],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                  borderRadius: BorderRadius.circular(18),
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
                                    ? TeacherLanguage.t('Online • Auto-Sync Active', 'অনলাইন • অটো-সিঙ্ক সক্রিয়')
                                    : TeacherLanguage.t('Offline Mode • Auto-Sync When Online', 'অফলাইন মোড • নেট ফিরলে অটো-সিঙ্ক হবে'),
                                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14.5),
                              ),
                              Text(
                                '${TeacherLanguage.t('Last Synced', 'সর্বশেষ সিঙ্ক')}: ${_formatTs(syncStatus.lastSyncedAt)}',
                                style: const TextStyle(color: Colors.white70, fontSize: 11.5),
                              ),
                            ],
                          ),
                        ),
                        ElevatedButton.icon(
                          onPressed: syncStatus.isSyncing ? null : () => OfflineSyncManager.syncNow(),
                          icon: syncStatus.isSyncing
                              ? const SizedBox(
                                  width: 14,
                                  height: 14,
                                  child: CircularProgressIndicator(strokeWidth: 2),
                                )
                              : const Icon(Icons.sync_rounded, size: 16),
                          label: Text(
                            TeacherLanguage.t('Sync', 'সিঙ্ক'),
                            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                          ),
                          style: ElevatedButton.styleFrom(
                            backgroundColor: Colors.white,
                            foregroundColor: const Color(0xFF065F46),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    const Text(
                      'অফলাইন হাজিরা, অফলাইন হোমওয়ার্ক ও ক্লাস রিপোর্ট নেট ছাড়াই সেভ থাকে এবং নেট ফিরলেই সার্ভারে অটো-সিঙ্ক হয়।',
                      style: TextStyle(color: Colors.white70, fontSize: 11.5),
                    ),
                  ],
                ),
              ),
              Expanded(
                child: TabBarView(
                  controller: _tabController,
                  children: [
                    pending.isEmpty
                        ? const Center(
                            child: Text(
                              'কোনো Pending তথ্য অপেক্ষায় নেই — সব সিঙ্ক সম্পন্ন!',
                              style: TextStyle(color: Color(0xFF64748B)),
                            ),
                          )
                        : ListView.builder(
                            padding: const EdgeInsets.symmetric(horizontal: 14),
                            itemCount: pending.length,
                            itemBuilder: (_, idx) {
                              final item = pending[idx];
                              final type = (item['entity_type'] ?? '').toString();
                              final title = (item['title'] ?? OfflineSyncManager.labelForEntityType(type)).toString();
                              final detail = (item['detail'] ?? '').toString();
                              final isFailed = (item['sync_status'] ?? '') == 'failed';
                              final lastError = (item['last_error'] ?? '').toString();
                              return Card(
                                margin: const EdgeInsets.only(bottom: 8),
                                child: ListTile(
                                  leading: Icon(
                                    isFailed ? Icons.error_outline_rounded : Icons.schedule_send_rounded,
                                    color: isFailed ? const Color(0xFFDC2626) : const Color(0xFFD97706),
                                  ),
                                  title: Row(
                                    children: [
                                      Expanded(
                                        child: Text(title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13.5)),
                                      ),
                                      Container(
                                        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                        decoration: BoxDecoration(
                                          color: isFailed ? const Color(0xFFFEE2E2) : const Color(0xFFFEF3C7),
                                          borderRadius: BorderRadius.circular(6),
                                        ),
                                        child: Text(
                                          isFailed ? 'Failed' : 'Pending',
                                          style: TextStyle(
                                            fontSize: 10,
                                            fontWeight: FontWeight.bold,
                                            color: isFailed ? const Color(0xFFDC2626) : const Color(0xFFB45309),
                                          ),
                                        ),
                                      ),
                                    ],
                                  ),
                                  subtitle: Text(
                                    [
                                      if (detail.isNotEmpty) detail,
                                      if (isFailed && lastError.isNotEmpty) 'ত্রুটি: $lastError',
                                      _formatTs(item['client_updated_at']?.toString()),
                                    ].join('\n'),
                                    style: TextStyle(
                                      fontSize: 11.5,
                                      color: isFailed ? const Color(0xFF991B1B) : null,
                                    ),
                                  ),
                                  trailing: IconButton(
                                    icon: const Icon(Icons.close, size: 18),
                                    onPressed: () {
                                      OfflineSyncManager.removeOutboxItem(item['client_mutation_id'].toString());
                                      setState(() {});
                                    },
                                  ),
                                ),
                              );
                            },
                          ),
                    synced.isEmpty
                        ? const Center(
                            child: Text(
                              'এখনও কোনো সিঙ্ক ইতিহাস নেই।',
                              style: TextStyle(color: Color(0xFF64748B)),
                            ),
                          )
                        : ListView.builder(
                            padding: const EdgeInsets.symmetric(horizontal: 14),
                            itemCount: synced.length,
                            itemBuilder: (_, idx) {
                              final item = synced[idx];
                              final type = (item['entity_type'] ?? '').toString();
                              final title = (item['title'] ?? OfflineSyncManager.labelForEntityType(type)).toString();
                              return Card(
                                margin: const EdgeInsets.only(bottom: 8),
                                child: ListTile(
                                  leading: const Icon(Icons.cloud_done_rounded, color: Color(0xFF059669)),
                                  title: Text(title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13.5)),
                                  subtitle: Text(
                                    'সিঙ্ক সময়: ${_formatTs(item['synced_at']?.toString())}',
                                    style: const TextStyle(fontSize: 11.5),
                                  ),
                                ),
                              );
                            },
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
}
