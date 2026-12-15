import 'package:flutter/material.dart';

import '../services/teacher_api_service.dart';

class MyAttendanceScreen extends StatefulWidget {
  const MyAttendanceScreen({super.key});

  @override
  State<MyAttendanceScreen> createState() => _MyAttendanceScreenState();
}

class _MyAttendanceScreenState extends State<MyAttendanceScreen> {
  int _selectedYear = DateTime.now().year;
  int _selectedMonth = DateTime.now().month;

  bool _loading = true;
  bool _checkingIn = false;
  String? _error;

  Map<String, dynamic> _today = const {};
  Map<String, dynamic> _monthStats = const {};
  List<Map<String, dynamic>> _months = const [];
  List<Map<String, dynamic>> _records = const [];

  static const _banglaMonths = [
    'জানুয়ারি',
    'ফেব্রুয়ারি',
    'মার্চ',
    'এপ্রিল',
    'মে',
    'জুন',
    'জুলাই',
    'আগস্ট',
    'সেপ্টেম্বর',
    'অক্টোবর',
    'নভেম্বর',
    'ডিসেম্বর',
  ];

  @override
  void initState() {
    super.initState();
    _loadData();
  }

  Future<void> _loadData() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    final res = await TeacherApiService.getMyAttendance(
      year: _selectedYear,
      month: _selectedMonth,
    );

    if (!mounted) return;
    setState(() {
      _loading = false;
      if (res.success && res.data != null) {
        final d = res.data!;
        _today = (d['today'] as Map<String, dynamic>?) ?? const {};
        _monthStats = (d['month_stats'] as Map<String, dynamic>?) ?? const {};
        _months = (d['months'] is List ? d['months'] as List : const [])
            .whereType<Map<String, dynamic>>()
            .toList();
        _records = (d['records'] is List ? d['records'] as List : const [])
            .whereType<Map<String, dynamic>>()
            .toList();
      } else {
        _error = res.message;
      }
    });
  }

  Future<void> _checkIn({String status = 'auto', String? remarks}) async {
    setState(() => _checkingIn = true);
    final res = await TeacherApiService.myAttendanceCheckIn(
      status: status,
      remarks: remarks,
    );
    if (!mounted) return;
    setState(() => _checkingIn = false);

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(res.message),
        backgroundColor: res.success ? const Color(0xFF059669) : Colors.red,
      ),
    );
    if (res.success) {
      _loadData();
    }
  }

  void _openLeaveDialog() {
    final reasonCtrl = TextEditingController();
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
        title: const Text('আজকের ছুটি চিহ্নিত করুন'),
        content: TextField(
          controller: reasonCtrl,
          maxLines: 2,
          decoration: InputDecoration(
            labelText: 'ছুটির কারণ (ঐচ্ছিক)',
            border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(),
            child: const Text('বাতিল'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: const Color(0xFF059669),
              foregroundColor: Colors.white,
            ),
            onPressed: () {
              Navigator.of(ctx).pop();
              _checkIn(status: 'leave', remarks: reasonCtrl.text);
            },
            child: const Text('নিশ্চিত করুন'),
          ),
        ],
      ),
    );
  }

  int _intVal(Map<String, dynamic> map, String key) {
    final v = map[key];
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse(v?.toString() ?? '') ?? 0;
  }

  String _statusLabel(String? status) {
    switch (status) {
      case 'present':
        return 'সময়মতো উপস্থিত';
      case 'late':
        return 'দেরিতে উপস্থিত';
      case 'leave':
      case 'excused':
        return 'ছুটি';
      case 'absent':
        return 'অনুপস্থিত';
      default:
        return 'এখনো হাজিরা দেওয়া হয়নি';
    }
  }

  Color _statusColor(String? status) {
    switch (status) {
      case 'present':
        return const Color(0xFF059669);
      case 'late':
        return Colors.orange.shade800;
      case 'leave':
      case 'excused':
        return const Color(0xFF2563EB);
      case 'absent':
        return const Color(0xFFDC2626);
      default:
        return const Color(0xFF64748B);
    }
  }

  @override
  Widget build(BuildContext context) {
    final checkedIn = _today['checked_in'] == true;
    final todayStatus = _today['status']?.toString();
    final arrivalTime = _today['check_in_time']?.toString();
    final todayDate = _today['date']?.toString() ?? '';

    final presentDays = _intVal(_monthStats, 'present_days');
    final absentDays = _intVal(_monthStats, 'absent_days');
    final leaveDays = _intVal(_monthStats, 'leave_days');
    final lateDays = _intVal(_monthStats, 'late_days');

    return Scaffold(
      appBar: AppBar(
        title: const Text(
          'আমার হাজিরা',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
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
                  _loadData();
                }
              },
            ),
          ),
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _loadData,
          ),
        ],
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 920),
          child: _loading
              ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
              : _error != null
                  ? Center(child: Text(_error!))
                  : RefreshIndicator(
                      onRefresh: _loadData,
                      color: const Color(0xFF059669),
                      child: ListView(
                        padding: const EdgeInsets.all(16),
                        children: [
                          // Today's Arrival Card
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
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  children: [
                                    const Row(
                                      children: [
                                        Icon(Icons.access_time_filled,
                                            color: Colors.white, size: 22),
                                        SizedBox(width: 8),
                                        Text(
                                          'আজকের হাজিরা',
                                          style: TextStyle(
                                            color: Colors.white,
                                            fontWeight: FontWeight.bold,
                                            fontSize: 16,
                                          ),
                                        ),
                                      ],
                                    ),
                                    Text(
                                      todayDate,
                                      style: const TextStyle(
                                        color: Color(0xFFD1FAE5),
                                        fontSize: 12,
                                      ),
                                    ),
                                  ],
                                ),
                                const SizedBox(height: 12),
                                if (checkedIn) ...[
                                  Text(
                                    todayStatus == 'leave'
                                        ? 'আজ ছুটিতে আছেন'
                                        : 'আজ এসেছেন: ${arrivalTime ?? '-'}',
                                    style: const TextStyle(
                                      color: Colors.white,
                                      fontSize: 22,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                  const SizedBox(height: 6),
                                  Container(
                                    padding: const EdgeInsets.symmetric(
                                      horizontal: 10,
                                      vertical: 4,
                                    ),
                                    decoration: BoxDecoration(
                                      color: Colors.white.withValues(alpha: 0.2),
                                      borderRadius: BorderRadius.circular(8),
                                    ),
                                    child: Text(
                                      _statusLabel(todayStatus),
                                      style: const TextStyle(
                                        color: Colors.white,
                                        fontSize: 12,
                                        fontWeight: FontWeight.bold,
                                      ),
                                    ),
                                  ),
                                ] else ...[
                                  const Text(
                                    'আজকের হাজিরা এখনো দেওয়া হয়নি',
                                    style: TextStyle(
                                      color: Colors.white,
                                      fontSize: 16,
                                      fontWeight: FontWeight.bold,
                                    ),
                                  ),
                                  const SizedBox(height: 12),
                                  Row(
                                    children: [
                                      Expanded(
                                        child: ElevatedButton.icon(
                                          onPressed: _checkingIn ? null : () => _checkIn(),
                                          style: ElevatedButton.styleFrom(
                                            backgroundColor: Colors.white,
                                            foregroundColor: const Color(0xFF065F46),
                                            shape: RoundedRectangleBorder(
                                              borderRadius: BorderRadius.circular(12),
                                            ),
                                          ),
                                          icon: _checkingIn
                                              ? const SizedBox(
                                                  width: 16,
                                                  height: 16,
                                                  child: CircularProgressIndicator(strokeWidth: 2),
                                                )
                                              : const Icon(Icons.fingerprint),
                                          label: const Text(
                                            'আজকের হাজিরা দিন',
                                            style: TextStyle(fontWeight: FontWeight.bold),
                                          ),
                                        ),
                                      ),
                                      const SizedBox(width: 8),
                                      OutlinedButton(
                                        onPressed: _checkingIn ? null : _openLeaveDialog,
                                        style: OutlinedButton.styleFrom(
                                          foregroundColor: Colors.white,
                                          side: const BorderSide(color: Colors.white70),
                                          shape: RoundedRectangleBorder(
                                            borderRadius: BorderRadius.circular(12),
                                          ),
                                        ),
                                        child: const Text('ছুটি'),
                                      ),
                                    ],
                                  ),
                                ],
                              ],
                            ),
                          ),
                          const SizedBox(height: 16),

                          // 12-Month Selector
                          SizedBox(
                            height: 36,
                            child: ListView(
                              scrollDirection: Axis.horizontal,
                              children: [
                                for (int m = 1; m <= 12; m++)
                                  Padding(
                                    padding: const EdgeInsets.only(right: 6),
                                    child: ChoiceChip(
                                      label: Text(
                                        _banglaMonths[m - 1],
                                        style: const TextStyle(fontSize: 12),
                                      ),
                                      selected: _selectedMonth == m,
                                      onSelected: (_) {
                                        setState(() => _selectedMonth = m);
                                        _loadData();
                                      },
                                    ),
                                  ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 14),

                          // Monthly 4-Metric Grid (Present, Absent, Leave, Late)
                          Text(
                            '${_banglaMonths[_selectedMonth - 1]} $_selectedYear — মাসিক সারসংক্ষেপ',
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                          const SizedBox(height: 10),
                          GridView.count(
                            crossAxisCount: 2,
                            shrinkWrap: true,
                            physics: const NeverScrollableScrollPhysics(),
                            mainAxisSpacing: 10,
                            crossAxisSpacing: 10,
                            childAspectRatio: 2.1,
                            children: [
                              _StatTile(
                                title: 'উপস্থিত (মোট)',
                                value: '$presentDays দিন',
                                icon: Icons.check_circle_outline,
                                color: const Color(0xFF059669),
                              ),
                              _StatTile(
                                title: 'অনুপস্থিত',
                                value: '$absentDays দিন',
                                icon: Icons.cancel_outlined,
                                color: const Color(0xFFDC2626),
                              ),
                              _StatTile(
                                title: 'ছুটি',
                                value: '$leaveDays দিন',
                                icon: Icons.beach_access_outlined,
                                color: const Color(0xFF2563EB),
                              ),
                              _StatTile(
                                title: 'দেরি (Late)',
                                value: '$lateDays দিন',
                                icon: Icons.schedule,
                                color: Colors.orange.shade800,
                              ),
                            ],
                          ),
                          const SizedBox(height: 18),

                          // 12-Month Mini Overview
                          const Text(
                            '১২ মাসের সারসংক্ষেপ (জানুয়ারি – ডিসেম্বর)',
                            style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                          const SizedBox(height: 8),
                          SizedBox(
                            height: 80,
                            child: ListView.builder(
                              scrollDirection: Axis.horizontal,
                              itemCount: _months.length,
                              itemBuilder: (_, idx) {
                                final m = _months[idx];
                                final mNum = _intVal(m, 'month');
                                final isSelected = mNum == _selectedMonth;
                                return InkWell(
                                  onTap: () {
                                    setState(() => _selectedMonth = mNum);
                                    _loadData();
                                  },
                                  borderRadius: BorderRadius.circular(12),
                                  child: Container(
                                    width: 96,
                                    margin: const EdgeInsets.only(right: 8),
                                    padding: const EdgeInsets.all(8),
                                    decoration: BoxDecoration(
                                      color: isSelected ? const Color(0xFFECFDF5) : Colors.white,
                                      borderRadius: BorderRadius.circular(12),
                                      border: Border.all(
                                        color: isSelected
                                            ? const Color(0xFF059669)
                                            : const Color(0xFFE2E8F0),
                                        width: isSelected ? 1.5 : 1,
                                      ),
                                    ),
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                      children: [
                                        Text(
                                          (m['month_name_bn'] ?? '').toString(),
                                          style: const TextStyle(
                                            fontWeight: FontWeight.bold,
                                            fontSize: 11,
                                          ),
                                        ),
                                        Text(
                                          'P:${_intVal(m, 'present_days')}  L:${_intVal(m, 'late_days')}',
                                          style: const TextStyle(
                                            fontSize: 11,
                                            fontWeight: FontWeight.w700,
                                            color: Color(0xFF059669),
                                          ),
                                        ),
                                        Text(
                                          'A:${_intVal(m, 'absent_days')}  ছুটি:${_intVal(m, 'leave_days')}',
                                          style: const TextStyle(
                                            fontSize: 10,
                                            color: Color(0xFF64748B),
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                );
                              },
                            ),
                          ),
                          const SizedBox(height: 18),

                          // Daily Log for Selected Month
                          Text(
                            '${_banglaMonths[_selectedMonth - 1]} মাসের দৈনিক হাজিরার তালিকা',
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                          const SizedBox(height: 8),
                          if (_records.isEmpty)
                            const Card(
                              child: Padding(
                                padding: EdgeInsets.all(18),
                                child: Text(
                                  'এই মাসে আপনার কোনো হাজিরার রেকর্ড পাওয়া যায়নি।',
                                  style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
                                ),
                              ),
                            )
                          else
                            ..._records.map((rec) {
                              final st = rec['status']?.toString();
                              final color = _statusColor(st);
                              return Card(
                                margin: const EdgeInsets.only(bottom: 8),
                                child: ListTile(
                                  leading: CircleAvatar(
                                    backgroundColor: color.withValues(alpha: 0.12),
                                    child: Icon(
                                      st == 'absent'
                                          ? Icons.cancel
                                          : st == 'leave' || st == 'excused'
                                              ? Icons.beach_access
                                              : Icons.check_circle,
                                      color: color,
                                      size: 20,
                                    ),
                                  ),
                                  title: Text(
                                    (rec['date'] ?? '').toString(),
                                    style: const TextStyle(
                                      fontWeight: FontWeight.bold,
                                      fontSize: 14,
                                    ),
                                  ),
                                  subtitle: Text(
                                    'সময়: ${rec['check_in_time'] ?? '-'}${rec['remarks'] != null && rec['remarks'].toString().isNotEmpty ? ' • ${rec['remarks']}' : ''}',
                                    style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                                  ),
                                  trailing: Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                                    decoration: BoxDecoration(
                                      color: color.withValues(alpha: 0.12),
                                      borderRadius: BorderRadius.circular(8),
                                    ),
                                    child: Text(
                                      _statusLabel(st),
                                      style: TextStyle(
                                        fontSize: 11,
                                        fontWeight: FontWeight.bold,
                                        color: color,
                                      ),
                                    ),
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

class _StatTile extends StatelessWidget {
  final String title;
  final String value;
  final IconData icon;
  final Color color;

  const _StatTile({
    required this.title,
    required this.value,
    required this.icon,
    required this.color,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Row(
        children: [
          Container(
            padding: const EdgeInsets.all(8),
            decoration: BoxDecoration(
              color: color.withValues(alpha: 0.1),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(icon, color: color, size: 20),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Text(
                  value,
                  style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: color),
                ),
                Text(
                  title,
                  style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
