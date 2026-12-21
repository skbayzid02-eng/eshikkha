import 'package:flutter/material.dart';

import '../services/offline_sync_manager.dart';

class OfflineSyncBanner extends StatelessWidget {
  const OfflineSyncBanner({super.key});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<TeacherOfflineStatus>(
      valueListenable: OfflineSyncManager.status,
      builder: (context, syncStatus, _) {
        if (syncStatus.isOnline && syncStatus.pendingCount == 0 && syncStatus.conflictCount == 0 && !syncStatus.isSyncing) {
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
          text = 'অফলাইন ডাটা সার্ভারে সিঙ্ক হচ্ছে...';
        } else if (!syncStatus.isOnline) {
          text = syncStatus.pendingCount > 0
              ? 'অফলাইন মোড • ${syncStatus.pendingCount}টি কাজ লোকালভাবে সেভ আছে (নেট ফিরলে অটো-সিঙ্ক হবে)'
              : 'অফলাইন মোড • সেভ করা রুটিন, হাজিরা ও কন্টেন্ট দেখতে পারবেন';
        } else if (syncStatus.conflictCount > 0) {
          text = '${syncStatus.conflictCount}টি সিঙ্ক কনফ্লিক্ট নিরাপদে সংরক্ষিত আছে — অ্যাডমিন প্যানেলে পর্যালোচনা করুন';
        } else {
          text = '${syncStatus.pendingCount}টি পরিবর্তন সিঙ্কের অপেক্ষায় আছে';
        }

        return Material(
          color: bgColor,
          child: SafeArea(
            bottom: false,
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
                  if (syncStatus.isOnline && !syncStatus.isSyncing)
                    TextButton(
                      onPressed: () => OfflineSyncManager.syncNow(),
                      style: TextButton.styleFrom(
                        foregroundColor: fgColor,
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                        minimumSize: Size.zero,
                        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                      ),
                      child: const Text('সিঙ্ক করুন', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                    ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}
