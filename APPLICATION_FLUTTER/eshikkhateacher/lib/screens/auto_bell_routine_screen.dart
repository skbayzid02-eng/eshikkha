import 'dart:async';

import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../services/teacher_api_service.dart';

class ResolvedNextBell {
  final Map<String, dynamic> bell;
  final Duration remaining;

  const ResolvedNextBell({required this.bell, required this.remaining});
}

/// Pure local-clock bell schedule resolver — runs 100% offline without internet (Item 229).
class AutoBellScheduleResolver {
  static DateTime? parseTimeOnDate(String? rawTime, DateTime baseDate) {
    if (rawTime == null || rawTime.trim().isEmpty) return null;
    final parts = rawTime.trim().split(':');
    if (parts.length < 2) return null;
    final h = int.tryParse(parts[0]);
    final m = int.tryParse(parts[1]);
    final s = parts.length >= 3 ? (int.tryParse(parts[2]) ?? 0) : 0;
    if (h == null || m == null || h < 0 || h > 23 || m < 0 || m > 59) return null;
    return DateTime(baseDate.year, baseDate.month, baseDate.day, h, m, s);
  }

  static ResolvedNextBell? findNextBell(List<Map<String, dynamic>> bells, DateTime now) {
    ResolvedNextBell? nearest;
    for (final bell in bells) {
      if (bell['is_active'] == false) continue;
      final dt = parseTimeOnDate((bell['start_time'] ?? bell['bell_time'])?.toString(), now);
      if (dt == null) continue;
      final diff = dt.difference(now);
      if (diff.isNegative) continue;
      if (nearest == null || diff < nearest.remaining) {
        nearest = ResolvedNextBell(bell: bell, remaining: diff);
      }
    }
    return nearest;
  }

  static String formatCountdown(Duration d) {
    final totalSecs = d.inSeconds.clamp(0, 86400);
    final h = totalSecs ~/ 3600;
    final m = (totalSecs % 3600) ~/ 60;
    final s = totalSecs % 60;
    if (h > 0) {
      return '${h.toString().padLeft(2, '0')}:${m.toString().padLeft(2, '0')}:${s.toString().padLeft(2, '0')}';
    }
    return '${m.toString().padLeft(2, '0')}:${s.toString().padLeft(2, '0')}';
  }
}

class AutoBellRoutineScreen extends StatefulWidget {
  const AutoBellRoutineScreen({super.key});

  @override
  State<AutoBellRoutineScreen> createState() => _AutoBellRoutineScreenState();
}

class _AutoBellRoutineScreenState extends State<AutoBellRoutineScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tabController;
  Timer? _clockTimer;
  DateTime _now = DateTime.now();

  bool _loading = true;
  bool _isOfflineCached = false;
  String? _error;
  List<Map<String, dynamic>> _bells = [];
  List<Map<String, dynamic>> _routines = [];

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this);
    _loadSchedule();
    _clockTimer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) {
        setState(() => _now = DateTime.now());
      }
    });
  }

  @override
  void dispose() {
    _clockTimer?.cancel();
    _tabController.dispose();
    super.dispose();
  }

  Future<void> _loadSchedule() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    final res = await TeacherApiService.getBellSchedule();
    if (!mounted) return;
    if (res.success && res.data != null) {
      final d = res.data!;
      setState(() {
        _loading = false;
        _isOfflineCached = d['offline_cached'] == true;
        _bells = (d['bell_schedules'] as List? ?? const [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _routines = (d['routines'] as List? ?? const [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
      });
    } else {
      setState(() {
        _loading = false;
        _error = res.message;
      });
    }
  }

  (IconData, Color, String) _bellMeta(Map<String, dynamic> b) {
    final type = (b['bell_type'] ?? 'period').toString().toLowerCase();
    final periodNum = b['period_number'];
    if (type == 'tiffin' || type == 'break' || type == 'recess') {
      return (Icons.free_breakfast_rounded, const Color(0xFFD97706), TeacherLanguage.t('Tiffin Break', 'টিফিন বিরতি'));
    }
    if (type == 'closing' || type == 'dismissal' || type == 'school_end') {
      return (Icons.notifications_off_rounded, const Color(0xFFDC2626), TeacherLanguage.t('Closing Bell', 'ছুটির ঘণ্টা'));
    }
    if (type == 'assembly') {
      return (Icons.campaign_rounded, const Color(0xFF7C3AED), TeacherLanguage.t('Assembly', 'সমাবেশ'));
    }
    final label = periodNum != null
        ? TeacherLanguage.t('Period $periodNum', 'পিরিয়ড $periodNum')
        : TeacherLanguage.t('Class Period', 'ক্লাস পিরিয়ড');
    return (Icons.alarm_rounded, const Color(0xFF059669), label);
  }

  @override
  Widget build(BuildContext context) {
    final nextBell = AutoBellScheduleResolver.findNextBell(_bells, _now);

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Auto Bell & Class Routine', 'অটো বেল ও ক্লাস রুটিন'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
        ),
        actions: [
          IconButton(onPressed: _loadSchedule, icon: const Icon(Icons.refresh_rounded)),
        ],
        bottom: TabBar(
          controller: _tabController,
          labelColor: const Color(0xFF059669),
          unselectedLabelColor: const Color(0xFF64748B),
          indicatorColor: const Color(0xFF059669),
          tabs: [
            Tab(text: TeacherLanguage.t('Auto Bell Schedule', 'অটো বেল সিডিউল')),
            Tab(text: TeacherLanguage.t('Class Routine', 'ক্লাস রুটিন')),
          ],
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
          : TabBarView(
              controller: _tabController,
              children: [
                _buildBellTab(nextBell),
                _buildRoutineTab(),
              ],
            ),
    );
  }

  Widget _buildBellTab(ResolvedNextBell? nextBell) {
    return RefreshIndicator(
      onRefresh: _loadSchedule,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_isOfflineCached)
            Container(
              margin: const EdgeInsets.only(bottom: 12),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              decoration: BoxDecoration(
                color: const Color(0xFFFEF3C7),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: const Color(0xFFFDE68A)),
              ),
              child: Row(
                children: [
                  const Icon(Icons.offline_bolt_rounded, size: 18, color: Color(0xFFB45309)),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      TeacherLanguage.t(
                        'Offline Schedule Active — Bell timings are running from encrypted local cache.',
                        'অফলাইন সিডিউল সক্রিয় — ইন্টারনেট ছাড়াই সংরক্ষিত বেল সিডিউল কাজ করছে।',
                      ),
                      style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: Color(0xFF92400E)),
                    ),
                  ),
                ],
              ),
            ),
          if (_error != null)
            Container(
              margin: const EdgeInsets.only(bottom: 12),
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: const Color(0xFFFEF2F2),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: const Color(0xFFFECACA)),
              ),
              child: Text(_error!, style: const TextStyle(color: Color(0xFF991B1B), fontSize: 12.5)),
            ),
          Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                colors: [Color(0xFF065F46), Color(0xFF059669)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.circular(20),
            ),
            child: Row(
              children: [
                const Icon(Icons.notifications_active_rounded, color: Colors.white, size: 34),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        nextBell != null
                            ? '${TeacherLanguage.t('Next Bell', 'পরবর্তী ঘণ্টা')}: ${nextBell.bell['title']}'
                            : TeacherLanguage.t('All bells for today completed', 'আজকের সব ঘণ্টা সম্পন্ন হয়েছে'),
                        style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 15),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        nextBell != null
                            ? '${nextBell.bell['start_time']} • ${TeacherLanguage.t('In', 'বাকি')}: ${AutoBellScheduleResolver.formatCountdown(nextBell.remaining)}'
                            : TeacherLanguage.formatTime(_now),
                        style: const TextStyle(color: Color(0xFFD1FAE5), fontSize: 12.5, fontWeight: FontWeight.w600),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 14),
          if (_bells.isEmpty)
            Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Text(
                  TeacherLanguage.t(
                    'No Auto Bell schedule configured by institution yet.',
                    'প্রতিষ্ঠান কর্তৃক এখনও কোনো অটো বেল সিডিউল যুক্ত করা হয়নি।',
                  ),
                  style: const TextStyle(color: Color(0xFF64748B)),
                ),
              ),
            )
          else
            ..._bells.map((b) {
              final meta = _bellMeta(b);
              final start = (b['start_time'] ?? b['bell_time'] ?? '').toString();
              final end = (b['end_time'] ?? '').toString();
              final timeText = end.isNotEmpty ? '$start – $end' : start;
              return Card(
                margin: const EdgeInsets.only(bottom: 10),
                child: ListTile(
                  leading: CircleAvatar(
                    backgroundColor: meta.$2.withValues(alpha: 0.12),
                    child: Icon(meta.$1, color: meta.$2, size: 20),
                  ),
                  title: Text(
                    (b['title'] ?? meta.$3).toString(),
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                  ),
                  subtitle: Text(
                    '${meta.$3} • $timeText',
                    style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                  ),
                  trailing: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                    decoration: BoxDecoration(
                      color: meta.$2.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Text(
                      start,
                      style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.bold, color: meta.$2),
                    ),
                  ),
                ),
              );
            }),
        ],
      ),
    );
  }

  Widget _buildRoutineTab() {
    if (_routines.isEmpty) {
      return Center(
        child: Text(
          TeacherLanguage.t('No class routine assigned yet.', 'এখনও কোনো ক্লাস রুটিন যুক্ত করা হয়নি।'),
          style: const TextStyle(color: Color(0xFF64748B)),
        ),
      );
    }
    return RefreshIndicator(
      onRefresh: _loadSchedule,
      child: ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _routines.length,
        itemBuilder: (_, idx) {
          final r = _routines[idx];
          return Card(
            margin: const EdgeInsets.only(bottom: 10),
            child: ListTile(
              leading: const CircleAvatar(
                backgroundColor: Color(0xFFECFDF5),
                child: Icon(Icons.class_outlined, color: Color(0xFF059669), size: 20),
              ),
              title: Text(
                '${r['subject'] ?? ''} (${r['class_name'] ?? ''}${r['section_name'] != null && r['section_name'].toString().isNotEmpty ? ' • ${r['section_name']}' : ''})',
                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13.5),
              ),
              subtitle: Text(
                '${r['day'] ?? ''} • ${r['start_time'] ?? ''} – ${r['end_time'] ?? ''}',
                style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
              ),
            ),
          );
        },
      ),
    );
  }
}
