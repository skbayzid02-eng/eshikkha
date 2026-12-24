import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../services/teacher_api_service.dart';

class TeacherLeaveScreen extends StatefulWidget {
  const TeacherLeaveScreen({super.key});

  @override
  State<TeacherLeaveScreen> createState() => _TeacherLeaveScreenState();
}

class _TeacherLeaveScreenState extends State<TeacherLeaveScreen> {
  int _selectedYear = DateTime.now().year;
  String _statusFilter = 'all'; // all, pending, approved, rejected

  bool _loading = true;
  String? _error;

  Map<String, dynamic> _summary = const {};
  Map<String, dynamic> _byType = const {};
  Map<String, dynamic> _policy = const {};
  List<Map<String, dynamic>> _leaves = const [];

  @override
  void initState() {
    super.initState();
    _loadLeaves();
  }

  Future<void> _loadLeaves() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    final res = await TeacherApiService.getMyLeaves(
      year: _selectedYear,
      status: _statusFilter == 'all' ? null : _statusFilter,
    );

    if (!mounted) return;
    setState(() {
      _loading = false;
      if (res.success && res.data != null) {
        final d = res.data!;
        _summary = (d['summary'] as Map<String, dynamic>?) ?? const {};
        _byType = (d['by_type'] as Map<String, dynamic>?) ?? const {};
        _policy = (d['policy'] as Map<String, dynamic>?) ?? const {};
        _leaves = (d['leaves'] is List ? d['leaves'] as List : const [])
            .whereType<Map<String, dynamic>>()
            .toList();
      } else {
        _error = res.message;
      }
    });
  }

  int _intVal(Map<String, dynamic> map, String key) {
    final v = map[key];
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse(v?.toString() ?? '') ?? 0;
  }

  String _fmtDate(DateTime dt) =>
      '${dt.year.toString().padLeft(4, '0')}-${dt.month.toString().padLeft(2, '0')}-${dt.day.toString().padLeft(2, '0')}';

  void _openApplyLeaveModal() {
    String leaveType = 'casual';
    DateTime startDate = DateTime.now().add(const Duration(days: 1));
    DateTime endDate = startDate;
    bool submitting = false;

    final titleCtrl = TextEditingController();
    final reasonCtrl = TextEditingController();

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) {
          final daysCount = endDate.difference(startDate).inDays + 1;
          return Padding(
            padding: EdgeInsets.only(
              bottom: MediaQuery.of(ctx).viewInsets.bottom + 20,
              left: 20,
              right: 20,
              top: 20,
            ),
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Text(
                    'নতুন ছুটির আবেদন',
                    style: TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
                  ),
                  const SizedBox(height: 14),
                  DropdownButtonFormField<String>(
                    value: leaveType,
                    decoration: InputDecoration(
                      labelText: 'ছুটির ধরন',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    items: const [
                      DropdownMenuItem(value: 'casual', child: Text('নৈমিত্তিক ছুটি (Casual)')),
                      DropdownMenuItem(value: 'sick', child: Text('অসুস্থতাজনিত ছুটি (Sick)')),
                      DropdownMenuItem(value: 'earned', child: Text('অর্জিত ছুটি (Earned)')),
                      DropdownMenuItem(value: 'emergency', child: Text('জরুরি ছুটি (Emergency)')),
                    ],
                    onChanged: (v) {
                      if (v != null) setSheetState(() => leaveType = v);
                    },
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: titleCtrl,
                    decoration: InputDecoration(
                      labelText: 'আবেদনের বিষয় *',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: () async {
                            final allowBackdated = _policy['allow_backdated_leave'] == true;
                            final maxBackDays = _intVal(_policy, 'max_backdated_days');
                            final today = DateUtils.dateOnly(DateTime.now());
                            final minStart = allowBackdated
                                ? (maxBackDays > 0
                                    ? today.subtract(Duration(days: maxBackDays))
                                    : DateTime(2024))
                                : today;
                            final picked = await showDatePicker(
                              context: ctx,
                              initialDate: startDate.isBefore(minStart) ? minStart : startDate,
                              firstDate: minStart,
                              lastDate: DateTime(2030),
                            );
                            if (picked != null) {
                              setSheetState(() {
                                startDate = picked;
                                if (endDate.isBefore(picked)) {
                                  endDate = picked;
                                }
                              });
                            }
                          },
                          icon: const Icon(Icons.calendar_today, size: 15),
                          label: Text(
                            'শুরু:\n${_fmtDate(startDate)}',
                            style: const TextStyle(fontSize: 11),
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: () async {
                            final picked = await showDatePicker(
                              context: ctx,
                              initialDate: endDate,
                              firstDate: startDate,
                              lastDate: DateTime(2030),
                            );
                            if (picked != null) {
                              setSheetState(() => endDate = picked);
                            }
                          },
                          icon: const Icon(Icons.event, size: 15),
                          label: Text(
                            'শেষ:\n${_fmtDate(endDate)}',
                            style: const TextStyle(fontSize: 11),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                    decoration: BoxDecoration(
                      color: const Color(0xFFFFFBEB),
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: const Color(0xFFFDE68A)),
                    ),
                    child: Text(
                      'মোট ছুটির দিন: $daysCount দিন',
                      textAlign: TextAlign.center,
                      style: const TextStyle(
                        fontWeight: FontWeight.bold,
                        fontSize: 13,
                        color: Color(0xFF92400E),
                      ),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: reasonCtrl,
                    maxLines: 3,
                    decoration: InputDecoration(
                      labelText: 'ছুটির বিস্তারিত কারণ *',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 16),
                  SizedBox(
                    height: 46,
                    child: ElevatedButton(
                      style: ElevatedButton.styleFrom(
                        backgroundColor: const Color(0xFFB45309),
                        foregroundColor: Colors.white,
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                      onPressed: submitting
                          ? null
                          : () async {
                              if (titleCtrl.text.trim().isEmpty || reasonCtrl.text.trim().isEmpty) {
                                ScaffoldMessenger.of(context).showSnackBar(
                                  const SnackBar(
                                    content: Text('আবেদনের বিষয় এবং বিস্তারিত কারণ লিখুন।'),
                                    backgroundColor: Colors.red,
                                  ),
                                );
                                return;
                              }

                              setSheetState(() => submitting = true);
                              final res = await TeacherApiService.applyMyLeave(
                                leaveType: leaveType,
                                title: titleCtrl.text,
                                startDate: _fmtDate(startDate),
                                endDate: _fmtDate(endDate),
                                reason: reasonCtrl.text,
                              );

                              if (!ctx.mounted) return;
                              setSheetState(() => submitting = false);

                              if (res.success) {
                                Navigator.of(ctx).pop();
                                _loadLeaves();
                              }

                              if (!mounted) return;
                              ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(
                                  content: Text(res.message),
                                  backgroundColor:
                                      res.success ? const Color(0xFF059669) : Colors.red,
                                ),
                              );
                            },
                      child: submitting
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                            )
                          : const Text(
                              'আবেদন জমা দিন',
                              style: TextStyle(fontWeight: FontWeight.bold),
                            ),
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final totalQuota = _intVal(_summary, 'total_quota');
    final usedDays = _intVal(_summary, 'used_days');
    final pendingDays = _intVal(_summary, 'pending_days');
    final remainingDays = _intVal(_summary, 'remaining_days');

    return Scaffold(
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Leave Application', 'ছুটির আবেদন'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
        ),
        actions: [
          DropdownButtonHideUnderline(
            child: DropdownButton<int>(
              value: _selectedYear,
              items: [
                for (int y = DateTime.now().year - 2; y <= DateTime.now().year + 1; y++)
                  DropdownMenuItem(value: y, child: Text('$y সাল')),
              ],
              onChanged: (y) {
                if (y != null) {
                  setState(() => _selectedYear = y);
                  _loadLeaves();
                }
              },
            ),
          ),
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _loadLeaves,
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        backgroundColor: const Color(0xFFB45309),
        foregroundColor: Colors.white,
        onPressed: _openApplyLeaveModal,
        icon: const Icon(Icons.add),
        label: Text(TeacherLanguage.t('Apply for Leave', 'ছুটির আবেদন করুন')),
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 920),
          child: _loading
              ? const Center(child: CircularProgressIndicator(color: Color(0xFFB45309)))
              : _error != null
                  ? Center(child: Text(_error!))
                  : RefreshIndicator(
                      onRefresh: _loadLeaves,
                      color: const Color(0xFFB45309),
                      child: ListView(
                        padding: const EdgeInsets.fromLTRB(16, 16, 16, 84),
                        children: [
                          // Yearly Leave Balance Hero Card
                          Container(
                            padding: const EdgeInsets.all(18),
                            decoration: BoxDecoration(
                              gradient: const LinearGradient(
                                colors: [Color(0xFF92400E), Color(0xFFD97706)],
                                begin: Alignment.topLeft,
                                end: Alignment.bottomRight,
                              ),
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '$_selectedYear সালের ছুটির হিসাব',
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontWeight: FontWeight.bold,
                                    fontSize: 16,
                                  ),
                                ),
                                const SizedBox(height: 14),
                                Row(
                                  children: [
                                    Expanded(
                                      child: _BalancePill(
                                        label: 'মোট বরাদ্দ',
                                        value: '$totalQuota দিন',
                                      ),
                                    ),
                                    const SizedBox(width: 8),
                                    Expanded(
                                      child: _BalancePill(
                                        label: 'ভোগকৃত',
                                        value: '$usedDays দিন',
                                      ),
                                    ),
                                    const SizedBox(width: 8),
                                    Expanded(
                                      child: _BalancePill(
                                        label: 'অপেক্ষমাণ',
                                        value: '$pendingDays দিন',
                                      ),
                                    ),
                                    const SizedBox(width: 8),
                                    Expanded(
                                      child: _BalancePill(
                                        label: 'অবশিষ্ট',
                                        value: '$remainingDays দিন',
                                      ),
                                    ),
                                  ],
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 14),

                          // Per-Type Quota Breakdown
                          if (_byType.isNotEmpty) ...[
                            GridView.count(
                              crossAxisCount: 2,
                              shrinkWrap: true,
                              physics: const NeverScrollableScrollPhysics(),
                              mainAxisSpacing: 8,
                              crossAxisSpacing: 8,
                              childAspectRatio: 2.35,
                              children: _byType.entries.map((entry) {
                                final m = entry.value is Map<String, dynamic>
                                    ? entry.value as Map<String, dynamic>
                                    : const <String, dynamic>{};
                                final label = (m['label_bn'] ?? entry.key).toString();
                                final quota = _intVal(m, 'quota');
                                final used = _intVal(m, 'used');
                                final pending = _intVal(m, 'pending');
                                return Container(
                                  padding: const EdgeInsets.all(10),
                                  decoration: BoxDecoration(
                                    color: Colors.white,
                                    borderRadius: BorderRadius.circular(12),
                                    border: Border.all(color: const Color(0xFFE2E8F0)),
                                  ),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    mainAxisAlignment: MainAxisAlignment.center,
                                    children: [
                                      Text(
                                        label,
                                        style: const TextStyle(
                                          fontWeight: FontWeight.bold,
                                          fontSize: 12,
                                        ),
                                      ),
                                      const SizedBox(height: 3),
                                      Text(
                                        'ব্যবহৃত: $used/$quota দিন${pending > 0 ? ' (অপেক্ষমাণ $pending)' : ''}',
                                        style: const TextStyle(
                                          fontSize: 11,
                                          color: Color(0xFF64748B),
                                        ),
                                      ),
                                    ],
                                  ),
                                );
                              }).toList(),
                            ),
                            const SizedBox(height: 16),
                          ],

                          // Status Filter Chips
                          SingleChildScrollView(
                            scrollDirection: Axis.horizontal,
                            child: Row(
                              children: [
                                for (final f in const [
                                  ('all', 'সব আবেদন'),
                                  ('pending', 'অপেক্ষমাণ'),
                                  ('approved', 'অনুমোদিত'),
                                  ('rejected', 'বাতিল'),
                                ])
                                  Padding(
                                    padding: const EdgeInsets.only(right: 6),
                                    child: ChoiceChip(
                                      label: Text(f.$2, style: const TextStyle(fontSize: 12)),
                                      selected: _statusFilter == f.$1,
                                      onSelected: (_) {
                                        setState(() => _statusFilter = f.$1);
                                        _loadLeaves();
                                      },
                                    ),
                                  ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 12),

                          // Leave Applications List
                          if (_leaves.isEmpty)
                            const Card(
                              child: Padding(
                                padding: EdgeInsets.all(20),
                                child: Text(
                                  'এখনো কোনো ছুটির আবেদন পাওয়া যায়নি। নিচের "ছুটির আবেদন করুন" বাটনে ক্লিক করে নতুন আবেদন জমা দিন।',
                                  textAlign: TextAlign.center,
                                  style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
                                ),
                              ),
                            )
                          else
                            ..._leaves.map((l) {
                              final status = (l['status'] ?? 'pending').toString();
                              final isPending = status == 'pending';
                              final isApproved = status == 'approved';
                              final statusColor = isPending
                                  ? const Color(0xFFD97706)
                                  : isApproved
                                      ? const Color(0xFF059669)
                                      : const Color(0xFFDC2626);
                              final statusText = isPending
                                  ? 'অপেক্ষমাণ'
                                  : isApproved
                                      ? 'অনুমোদিত'
                                      : 'বাতিল';

                              return Card(
                                margin: const EdgeInsets.only(bottom: 10),
                                child: Padding(
                                  padding: const EdgeInsets.all(14),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                        children: [
                                          Container(
                                            padding: const EdgeInsets.symmetric(
                                              horizontal: 8,
                                              vertical: 3,
                                            ),
                                            decoration: BoxDecoration(
                                              color: const Color(0xFFFFFBEB),
                                              borderRadius: BorderRadius.circular(8),
                                            ),
                                            child: Text(
                                              (l['leave_type_bn'] ?? l['leave_type'] ?? '')
                                                  .toString(),
                                              style: const TextStyle(
                                                fontSize: 11,
                                                fontWeight: FontWeight.bold,
                                                color: Color(0xFF92400E),
                                              ),
                                            ),
                                          ),
                                          Container(
                                            padding: const EdgeInsets.symmetric(
                                              horizontal: 8,
                                              vertical: 3,
                                            ),
                                            decoration: BoxDecoration(
                                              color: statusColor.withValues(alpha: 0.12),
                                              borderRadius: BorderRadius.circular(8),
                                            ),
                                            child: Text(
                                              statusText,
                                              style: TextStyle(
                                                fontSize: 11,
                                                fontWeight: FontWeight.bold,
                                                color: statusColor,
                                              ),
                                            ),
                                          ),
                                        ],
                                      ),
                                      const SizedBox(height: 8),
                                      Text(
                                        (l['title'] ?? '').toString(),
                                        style: const TextStyle(
                                          fontWeight: FontWeight.bold,
                                          fontSize: 15,
                                        ),
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        'তারিখ: ${l['start_date']} → ${l['end_date']} (${l['days_count']} দিন)',
                                        style: const TextStyle(
                                          fontSize: 12,
                                          fontWeight: FontWeight.w600,
                                          color: Color(0xFF475569),
                                        ),
                                      ),
                                      const SizedBox(height: 6),
                                      Text(
                                        (l['reason'] ?? '').toString(),
                                        style: const TextStyle(
                                          fontSize: 13,
                                          color: Color(0xFF334155),
                                        ),
                                      ),
                                      if (l['approved_by'] != null &&
                                          l['approved_by'].toString().isNotEmpty) ...[
                                        const SizedBox(height: 6),
                                        Text(
                                          'সিদ্ধান্ত প্রদানকারী: ${l['approved_by']}',
                                          style: const TextStyle(
                                            fontSize: 11,
                                            color: Color(0xFF64748B),
                                          ),
                                        ),
                                      ],
                                      if (l['admin_remarks'] != null &&
                                          l['admin_remarks'].toString().trim().isNotEmpty) ...[
                                        const SizedBox(height: 4),
                                        Text(
                                          'অ্যাডমিনের মন্তব্য: ${l['admin_remarks']}',
                                          style: TextStyle(
                                            fontSize: 11.5,
                                            fontWeight: FontWeight.w600,
                                            color: statusColor,
                                          ),
                                        ),
                                      ],
                                    ],
                                  ),
                                ),
                              );
                            }),
                        ],
                      ),
                    ),
        ),
      ),
    );
  }
}

class _BalancePill extends StatelessWidget {
  final String label;
  final String value;

  const _BalancePill({required this.label, required this.value});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 8),
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: 0.16),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        children: [
          Text(
            value,
            style: const TextStyle(
              color: Colors.white,
              fontWeight: FontWeight.w800,
              fontSize: 14,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            label,
            style: const TextStyle(color: Color(0xFFFEF3C7), fontSize: 10),
          ),
        ],
      ),
    );
  }
}
