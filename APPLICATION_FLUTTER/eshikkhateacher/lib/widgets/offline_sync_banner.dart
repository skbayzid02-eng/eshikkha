import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../services/offline_sync_manager.dart';

class OfflineSyncBanner extends StatelessWidget {
  final VoidCallback? onTapDetails;

  const OfflineSyncBanner({super.key, this.onTapDetails});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: TeacherLanguage.current,
      builder: (context, _, _) {
        return ValueListenableBuilder<TeacherOfflineStatus>(
          valueListenable: OfflineSyncManager.status,
          builder: (context, syncStatus, _) {
            if (syncStatus.isOnline &&
                syncStatus.pendingCount == 0 &&
                syncStatus.conflictCount == 0 &&
                !syncStatus.isSyncing) {
              return const SizedBox.shrink();
            }

            final Color bgColor = !syncStatus.isOnline
                ? const Color(0xFFFEF3C7)
                : (syncStatus.conflictCount > 0 ? const Color(0xFFFFE4E6) : const Color(0xFFECFDF5));
            final Color fgColor = !syncStatus.isOnline
                ? const Color(0xFF92400E)
                : (syncStatus.conflictCount > 0 ? const Color(0xFF9F1239) : const Color(0xFF065F46));

            String text;
            if (syncStatus.isSyncing) {
              text = TeacherLanguage.t(
                'Syncing offline data to server...',
                'অফলাইন ডাটা সার্ভারে সিঙ্ক হচ্ছে...',
              );
            } else if (!syncStatus.isOnline) {
              text = syncStatus.pendingCount > 0
                  ? TeacherLanguage.t(
                      'Offline Mode • ${syncStatus.pendingCount} pending item(s) will auto-sync online',
                      'অফলাইন মোড • ${syncStatus.pendingCount}টি কাজ সেভ আছে (নেট ফিরলে অটো-সিঙ্ক হবে)',
                    )
                  : TeacherLanguage.t(
                      'Offline Mode • You can take attendance & create homework offline',
                      'অফলাইন মোড • নেট ছাড়াই হাজিরা ও হোমওয়ার্ক নিতে পারবেন',
                    );
            } else if (syncStatus.conflictCount > 0) {
              text = TeacherLanguage.t(
                '${syncStatus.conflictCount} sync conflict(s) safely preserved',
                '${syncStatus.conflictCount}টি সিঙ্ক কনফ্লিক্ট নিরাপদে সংরক্ষিত আছে',
              );
            } else {
              text = TeacherLanguage.t(
                '${syncStatus.pendingCount} pending change(s) waiting to sync',
                '${syncStatus.pendingCount}টি পরিবর্তন সিঙ্কের অপেক্ষায় আছে',
              );
            }

            return Material(
              color: bgColor,
              child: SafeArea(
                bottom: false,
                child: InkWell(
                  onTap: onTapDetails,
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                    child: Row(
                      children: [
                        Icon(
                          !syncStatus.isOnline
                              ? Icons.cloud_off_rounded
                              : (syncStatus.isSyncing ? Icons.sync_rounded : Icons.cloud_done_rounded),
                          size: 18,
                          color: fgColor,
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            text,
                            style: TextStyle(
                              color: fgColor,
                              fontSize: 12,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                        if (onTapDetails != null)
                          TextButton(
                            onPressed: onTapDetails,
                            style: TextButton.styleFrom(
                              foregroundColor: fgColor,
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                              minimumSize: Size.zero,
                              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                            ),
                            child: Text(
                              TeacherLanguage.t('Status', 'স্ট্যাটাস'),
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                            ),
                          ),
                        if (syncStatus.isOnline && !syncStatus.isSyncing)
                          TextButton(
                            onPressed: () => OfflineSyncManager.syncNow(),
                            style: TextButton.styleFrom(
                              foregroundColor: fgColor,
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                              minimumSize: Size.zero,
                              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                            ),
                            child: Text(
                              TeacherLanguage.t('Sync Now', 'সিঙ্ক করুন'),
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                            ),
                          ),
                      ],
                    ),
                  ),
                ),
              ),
            );
          },
        );
      },
    );
  }
}
