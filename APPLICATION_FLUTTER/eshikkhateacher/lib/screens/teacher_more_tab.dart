import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../models/activity_models.dart';
import '../models/teacher_profile.dart';
import '../services/teacher_api_service.dart';
import 'auto_bell_routine_screen.dart';
import 'teacher_settings_screen.dart';

class TeacherMoreTab extends StatefulWidget {
  final VoidCallback onLogout;
  final Future<void> Function() onDataChanged;

  const TeacherMoreTab({
    super.key,
    required this.onLogout,
    required this.onDataChanged,
  });

  @override
  State<TeacherMoreTab> createState() => _TeacherMoreTabState();
}

class _TeacherMoreTabState extends State<TeacherMoreTab> {
  String _section = 'profile'; // profile, notices, messages, leaves
  bool _loading = true;
  String? _error;

  List<NoticeModel> _notices = [];
  List<TeacherMessageModel> _messages = [];
  List<StudentLeaveModel> _leaves = [];
  TeacherSalaryStructure? _salaryStructure;
  List<TeacherPayroll> _payrolls = [];

  @override
  void initState() {
    super.initState();
    _loadSection();
  }

  Future<void> _loadSection() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    if (_section == 'notices') {
      final res = await TeacherApiService.getNotices();
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res.success && res.data != null) {
          _notices = res.data!;
        } else {
          _error = res.message;
        }
      });
    } else if (_section == 'messages') {
      final res = await TeacherApiService.getMessages();
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res.success && res.data != null) {
          _messages = res.data!.messages;
        } else {
          _error = res.message;
        }
      });
    } else if (_section == 'leaves') {
      final res = await TeacherApiService.getLeaves();
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res.success && res.data != null) {
          _leaves = res.data!;
        } else {
          _error = res.message;
        }
      });
    } else {
      final res = await TeacherApiService.getPayrolls();
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (res.success && res.data != null) {
          _salaryStructure = res.data!.structure;
          _payrolls = res.data!.payrolls;
        } else {
          _error = res.message;
        }
      });
    }
  }

  Future<void> _updateLeaveStatus(int leaveId, String status) async {
    final res = await TeacherApiService.updateLeaveStatus(leaveId, status);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(res.message),
        backgroundColor: res.success ? const Color(0xFF059669) : Colors.red,
      ),
    );
    if (res.success) {
      _loadSection();
      widget.onDataChanged();
    }
  }

  Future<void> _markMessageRead(TeacherMessageModel msg) async {
    if (msg.isRead) return;
    final res = await TeacherApiService.markMessageRead(msg.id);
    if (!mounted) return;
    if (res.success) {
      _loadSection();
      widget.onDataChanged();
    }
  }

  void _openChangePasswordDialog() {
    final currentCtrl = TextEditingController();
    final newCtrl = TextEditingController();
    final confirmCtrl = TextEditingController();
    bool saving = false;

    showDialog<void>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) => AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
          title: const Text('পাসওয়ার্ড পরিবর্তন'),
          content: SizedBox(
            width: 360,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: currentCtrl,
                  obscureText: true,
                  decoration: InputDecoration(
                    labelText: 'বর্তমান পাসওয়ার্ড',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: newCtrl,
                  obscureText: true,
                  decoration: InputDecoration(
                    labelText: 'নতুন পাসওয়ার্ড (ন্যূনতম ৬ অক্ষর)',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: confirmCtrl,
                  obscureText: true,
                  decoration: InputDecoration(
                    labelText: 'নতুন পাসওয়ার্ড নিশ্চিত করুন',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: saving ? null : () => Navigator.of(ctx).pop(),
              child: const Text('বাতিল'),
            ),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFF059669),
                foregroundColor: Colors.white,
              ),
              onPressed: saving
                  ? null
                  : () async {
                      if (newCtrl.text.length < 6 || newCtrl.text != confirmCtrl.text) {
                        ScaffoldMessenger.of(context).showSnackBar(
                          const SnackBar(
                            content: Text('নতুন পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের এবং উভয় ঘরে একই হতে হবে।'),
                            backgroundColor: Colors.red,
                          ),
                        );
                        return;
                      }
                      setDialogState(() => saving = true);
                      final res = await TeacherApiService.changePassword(
                        currentPassword: currentCtrl.text,
                        newPassword: newCtrl.text,
                        confirmPassword: confirmCtrl.text,
                      );
                      if (!ctx.mounted) return;
                      setDialogState(() => saving = false);
                      if (res.success) {
                        Navigator.of(ctx).pop();
                      }
                      if (!mounted) return;
                      ScaffoldMessenger.of(context).showSnackBar(
                        SnackBar(
                          content: Text(res.message),
                          backgroundColor: res.success ? const Color(0xFF059669) : Colors.red,
                        ),
                      );
                    },
              child: saving
                  ? const SizedBox(
                      width: 16,
                      height: 16,
                      child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                    )
                  : const Text('আপডেট করুন'),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Profile & Settings', 'প্রোফাইল ও সেটিংস'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
        ),
        actions: [
          IconButton(
            tooltip: TeacherLanguage.t('Auto Bell & Class Routine', 'অটো বেল ও ক্লাস রুটিন'),
            icon: const Icon(Icons.alarm_rounded),
            onPressed: () {
              Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const AutoBellRoutineScreen()),
              );
            },
          ),
          IconButton(
            tooltip: TeacherLanguage.t('App Settings & Language', 'অ্যাপ সেটিংস ও ভাষা'),
            icon: const Icon(Icons.settings_outlined),
            onPressed: () {
              Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const TeacherSettingsScreen()),
              );
            },
          ),
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _loadSection,
          ),
        ],
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 960),
          child: Column(
            children: [
              Container(
                color: Colors.white,
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                child: SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: SegmentedButton<String>(
                    segments: [
                      ButtonSegment(value: 'profile', label: Text(TeacherLanguage.t('Profile & Salary', 'প্রোফাইল ও বেতন'))),
                      ButtonSegment(value: 'notices', label: Text(TeacherLanguage.t('Notices', 'নোটিশ'))),
                      ButtonSegment(value: 'messages', label: Text(TeacherLanguage.t('Messages', 'বার্তা'))),
                      ButtonSegment(value: 'leaves', label: Text(TeacherLanguage.t('Leave Requests', 'ছুটির আবেদন'))),
                    ],
                    selected: {_section},
                    onSelectionChanged: (set) {
                      setState(() => _section = set.first);
                      _loadSection();
                    },
                  ),
                ),
              ),
              const Divider(height: 1),
              Expanded(
                child: _loading
                    ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
                    : _error != null
                        ? Center(child: Text(_error!))
                        : _buildContent(),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildContent() {
    if (_section == 'notices') {
      if (_notices.isEmpty) {
        return const Center(
          child: Text('কোনো নোটিশ পাওয়া যায়নি।', style: TextStyle(color: Color(0xFF64748B))),
        );
      }
      return ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _notices.length,
        itemBuilder: (context, index) {
          final n = _notices[index];
          return Card(
            margin: const EdgeInsets.only(bottom: 10),
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: n.isGlobal ? const Color(0xFFFEF3C7) : const Color(0xFFECFDF5),
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: Text(
                          n.isGlobal ? 'জাতীয় নোটিশ' : 'প্রতিষ্ঠান নোটিশ',
                          style: TextStyle(
                            fontSize: 10,
                            fontWeight: FontWeight.bold,
                            color: n.isGlobal ? const Color(0xFF92400E) : const Color(0xFF065F46),
                          ),
                        ),
                      ),
                      Text(
                        n.publishedAt,
                        style: const TextStyle(fontSize: 11, color: Color(0xFF94A3B8)),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Text(
                    n.title,
                    style: const TextStyle(
                      fontWeight: FontWeight.bold,
                      fontSize: 15,
                      color: Color(0xFF0F172A),
                    ),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    n.content,
                    style: const TextStyle(fontSize: 13, color: Color(0xFF475569), height: 1.4),
                  ),
                ],
              ),
            ),
          );
        },
      );
    }

    if (_section == 'messages') {
      if (_messages.isEmpty) {
        return const Center(
          child: Text(
            'প্রশাসন থেকে এখনো কোনো অফিসিয়াল বার্তা আসেনি।',
            style: TextStyle(color: Color(0xFF64748B)),
          ),
        );
      }
      return ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _messages.length,
        itemBuilder: (context, index) {
          final m = _messages[index];
          return Card(
            margin: const EdgeInsets.only(bottom: 10),
            color: m.isRead ? Colors.white : const Color(0xFFF0FDF4),
            child: InkWell(
              borderRadius: BorderRadius.circular(16),
              onTap: () => _markMessageRead(m),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Row(
                          children: [
                            if (!m.isRead)
                              Container(
                                width: 8,
                                height: 8,
                                margin: const EdgeInsets.only(right: 6),
                                decoration: const BoxDecoration(
                                  color: Color(0xFF059669),
                                  shape: BoxShape.circle,
                                ),
                              ),
                            Text(
                              m.category,
                              style: const TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.bold,
                                color: Color(0xFF059669),
                              ),
                            ),
                          ],
                        ),
                        Text(
                          m.createdAt,
                          style: const TextStyle(fontSize: 11, color: Color(0xFF94A3B8)),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      m.title,
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      m.message,
                      style: const TextStyle(fontSize: 13, color: Color(0xFF475569)),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      'প্রেরক: ${m.senderName}',
                      style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                    ),
                  ],
                ),
              ),
            ),
          );
        },
      );
    }

    if (_section == 'leaves') {
      if (_leaves.isEmpty) {
        return const Center(
          child: Text(
            'কোনো শিক্ষার্থীর ছুটির আবেদন পাওয়া যায়নি।',
            style: TextStyle(color: Color(0xFF64748B)),
          ),
        );
      }
      return ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _leaves.length,
        itemBuilder: (context, index) {
          final l = _leaves[index];
          final isPending = l.status == 'pending';
          final isApproved = l.status == 'approved';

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
                      Expanded(
                        child: Text(
                          '${l.studentName} (রোল #${l.studentRoll})',
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: isPending
                              ? const Color(0xFFFEF3C7)
                              : isApproved
                                  ? const Color(0xFFD1FAE5)
                                  : const Color(0xFFFEE2E2),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          isPending
                              ? 'অপেক্ষমাণ'
                              : isApproved
                                  ? 'অনুমোদিত'
                                  : 'বাতিল',
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.bold,
                            color: isPending
                                ? const Color(0xFFB45309)
                                : isApproved
                                    ? const Color(0xFF065F46)
                                    : const Color(0xFFB91C1C),
                          ),
                        ),
                      ),
                    ],
                  ),
                  if (l.className != null) ...[
                    const SizedBox(height: 2),
                    Text(
                      '${l.className}${l.sectionName != null ? ' • ${l.sectionName}' : ''}',
                      style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                    ),
                  ],
                  const SizedBox(height: 8),
                  Text(
                    '${l.title} (${l.daysCount} দিন: ${l.startDate} → ${l.endDate})',
                    style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                  ),
                  const SizedBox(height: 4),
                  Text(l.reason, style: const TextStyle(fontSize: 13, color: Color(0xFF475569))),
                  if (isPending) ...[
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton.icon(
                            onPressed: () => _updateLeaveStatus(l.id, 'rejected'),
                            icon: const Icon(Icons.close, size: 16, color: Colors.red),
                            label: const Text('বাতিল', style: TextStyle(color: Colors.red)),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: ElevatedButton.icon(
                            onPressed: () => _updateLeaveStatus(l.id, 'approved'),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: const Color(0xFF059669),
                              foregroundColor: Colors.white,
                            ),
                            icon: const Icon(Icons.check, size: 16),
                            label: const Text('অনুমোদন'),
                          ),
                        ),
                      ],
                    ),
                  ] else if (l.approvedBy != null) ...[
                    const SizedBox(height: 6),
                    Text(
                      'সিদ্ধান্ত প্রদানকারী: ${l.approvedBy}',
                      style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                    ),
                  ],
                ],
              ),
            ),
          );
        },
      );
    }

    // Profile & Payroll Section
    final teacher = TeacherApiService.currentTeacher;
    final inst = TeacherApiService.currentInstitution;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    CircleAvatar(
                      radius: 26,
                      backgroundColor: const Color(0xFF059669),
                      child: Text(
                        teacher?.initials ?? 'T',
                        style: const TextStyle(
                          color: Colors.white,
                          fontWeight: FontWeight.bold,
                          fontSize: 18,
                        ),
                      ),
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            teacher?.name ?? 'শিক্ষক',
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                          ),
                          Text(
                            '${teacher?.designation ?? ''} • ${teacher?.department ?? ''}',
                            style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const Divider(height: 24),
                _InfoRow(label: 'এমপ্লয়ি আইডি', value: teacher?.employeeId ?? '-'),
                _InfoRow(label: 'ইমেইল', value: teacher?.email ?? '-'),
                _InfoRow(label: 'মোবাইল', value: teacher?.phone ?? '-'),
                if (inst != null) _InfoRow(label: 'প্রতিষ্ঠান', value: inst.name),
                if (inst?.code != null) _InfoRow(label: 'প্রতিষ্ঠান কোড', value: inst!.code!),
                _InfoRow(label: 'সার্ভার', value: TeacherApiService.serverOrigin),
              ],
            ),
          ),
        ),
        const SizedBox(height: 14),

        // Salary Structure & Payrolls
        if (_salaryStructure != null) ...[
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'বেতন কাঠামো (Salary Structure)',
                    style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                  ),
                  const SizedBox(height: 10),
                  _InfoRow(label: 'গ্রেড', value: _salaryStructure!.payGrade),
                  _InfoRow(
                    label: 'মূল বেতন (Basic)',
                    value: '৳ ${_salaryStructure!.basicSalary.toStringAsFixed(0)}',
                  ),
                  _InfoRow(
                    label: 'মোট বেতন (Gross)',
                    value: '৳ ${_salaryStructure!.grossSalary.toStringAsFixed(0)}',
                  ),
                  _InfoRow(
                    label: 'মোট কর্তন',
                    value: '৳ ${_salaryStructure!.totalDeduction.toStringAsFixed(0)}',
                  ),
                  _InfoRow(
                    label: 'নিট বেতন (Net)',
                    value: '৳ ${_salaryStructure!.netSalary.toStringAsFixed(0)}',
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 12),
        ],

        if (_payrolls.isNotEmpty) ...[
          const Text(
            'বেতন-ভাতার ইতিহাস (Payslips)',
            style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
          ),
          const SizedBox(height: 8),
          ..._payrolls.map(
            (p) => Card(
              margin: const EdgeInsets.only(bottom: 8),
              child: ListTile(
                title: Text(
                  p.monthLabel,
                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                ),
                subtitle: Text('রসিদ নং: ${p.payslipNo}'),
                trailing: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text(
                      '৳ ${p.netSalary.toStringAsFixed(0)}',
                      style: const TextStyle(
                        fontWeight: FontWeight.bold,
                        color: Color(0xFF059669),
                      ),
                    ),
                    Text(
                      p.paymentStatus == 'paid' ? 'পরিশোধিত' : p.paymentStatus,
                      style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                    ),
                  ],
                ),
              ),
            ),
          ),
          const SizedBox(height: 12),
        ],

        // Account Actions
        Card(
          child: Column(
            children: [
              ListTile(
                leading: const Icon(Icons.lock_reset, color: Color(0xFF059669)),
                title: const Text('পাসওয়ার্ড পরিবর্তন করুন'),
                trailing: const Icon(Icons.chevron_right),
                onTap: _openChangePasswordDialog,
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.logout, color: Color(0xFFE11D48)),
                title: const Text(
                  'লগআউট করুন',
                  style: TextStyle(color: Color(0xFFE11D48), fontWeight: FontWeight.w600),
                ),
                onTap: widget.onLogout,
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _InfoRow extends StatelessWidget {
  final String label;
  final String value;

  const _InfoRow({required this.label, required this.value});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: const TextStyle(fontSize: 13, color: Color(0xFF64748B))),
          const SizedBox(width: 12),
          Flexible(
            child: Text(
              value,
              textAlign: TextAlign.right,
              style: const TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w600,
                color: Color(0xFF0F172A),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
