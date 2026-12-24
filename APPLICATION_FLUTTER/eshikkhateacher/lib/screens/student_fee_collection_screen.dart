import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../services/teacher_api_service.dart';

class StudentFeeCollectionScreen extends StatefulWidget {
  const StudentFeeCollectionScreen({super.key});

  @override
  State<StudentFeeCollectionScreen> createState() => _StudentFeeCollectionScreenState();
}

class _StudentFeeCollectionScreenState extends State<StudentFeeCollectionScreen> {
  bool _loading = true;
  String? _error;

  int? _selectedClassId;
  String _balanceFilter = '';
  final TextEditingController _searchCtrl = TextEditingController();

  List<Map<String, dynamic>> _classes = [];
  List<Map<String, dynamic>> _students = [];
  List<String> _categories = [
    'মাসিক বেতন',
    'পরীক্ষার ফি',
    if (TeacherApiService.currentInstitution?.hasHostel == true) 'আবাসিক ফি',
    'ভর্তি ফি',
    'সেশন ফি',
    'পরিবহন ফি',
    'অন্যান্য ফি',
  ];
  Map<String, dynamic> _totals = {};

  @override
  void initState() {
    super.initState();
    _loadData();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadData() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    final res = await TeacherApiService.getStudentFees(
      classId: _selectedClassId,
      search: _searchCtrl.text,
      balanceStatus: _balanceFilter,
    );

    if (!mounted) return;
    if (res.success && res.data != null) {
      final d = res.data!;
      setState(() {
        _loading = false;
        _totals = (d['totals'] as Map<String, dynamic>?) ?? {};
        _classes = ((d['classes'] as List?) ?? [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _students = ((d['students'] as List?) ?? [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        final cats = ((d['categories'] as List?) ?? []).map((e) => e.toString()).toList();
        if (cats.isNotEmpty) {
          _categories = cats;
        }
      });
    } else {
      setState(() {
        _loading = false;
        _error = res.message;
      });
    }
  }

  double _num(dynamic v) => double.tryParse(v?.toString() ?? '0') ?? 0;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        backgroundColor: const Color(0xFF059669),
        foregroundColor: Colors.white,
        title: Text(
          TeacherLanguage.t('Student Fees & Ledger', 'শিক্ষার্থী ফি ও লেনদেন'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
        ),
        actions: [
          IconButton(
            icon: const Icon(Icons.refresh_rounded),
            onPressed: _loadData,
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _loadData,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            // 4 Summary KPIs (Responsive for Mobile & Web)
            LayoutBuilder(
              builder: (context, constraints) {
                final isWide = constraints.maxWidth >= 600;
                final cards = [
                  _kpiCard('মোট নির্ধারিত', _num(_totals['total_billed']), const Color(0xFF334155)),
                  _kpiCard('মোট জমা', _num(_totals['total_paid']), const Color(0xFF059669)),
                  _kpiCard('মোট বকেয়া (পাবে)', _num(_totals['total_due']), const Color(0xFFDC2626)),
                  _kpiCard('অগ্রিম / বেশি জমা', _num(_totals['total_advance']), const Color(0xFF0284C7)),
                ];
                if (isWide) {
                  return Row(
                    children: [
                      Expanded(child: cards[0]),
                      const SizedBox(width: 10),
                      Expanded(child: cards[1]),
                      const SizedBox(width: 10),
                      Expanded(child: cards[2]),
                      const SizedBox(width: 10),
                      Expanded(child: cards[3]),
                    ],
                  );
                }
                return Column(
                  children: [
                    Row(children: [Expanded(child: cards[0]), const SizedBox(width: 8), Expanded(child: cards[1])]),
                    const SizedBox(height: 8),
                    Row(children: [Expanded(child: cards[2]), const SizedBox(width: 8), Expanded(child: cards[3])]),
                  ],
                );
              },
            ),
            const SizedBox(height: 14),

            // Search + Class filter
            Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _searchCtrl,
                    onSubmitted: (_) => _loadData(),
                    decoration: InputDecoration(
                      hintText: 'নাম, রোল বা আইডি খুঁজুন...',
                      prefixIcon: const Icon(Icons.search_rounded, size: 20),
                      filled: true,
                      fillColor: Colors.white,
                      isDense: true,
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: const BorderSide(color: Color(0xFFCBD5E1)),
                      ),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                ElevatedButton(
                  onPressed: _loadData,
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF059669),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                  child: const Text('খুঁজুন', style: TextStyle(fontWeight: FontWeight.bold)),
                ),
              ],
            ),
            const SizedBox(height: 10),

            // Class dropdown & Status chips
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  if (_classes.isNotEmpty)
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10),
                      margin: const EdgeInsets.only(right: 8),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: const Color(0xFFCBD5E1)),
                      ),
                      child: DropdownButtonHideUnderline(
                        child: DropdownButton<int?>(
                          value: _selectedClassId,
                          hint: const Text('সকল শ্রেণি', style: TextStyle(fontSize: 12)),
                          items: [
                            const DropdownMenuItem<int?>(
                              value: null,
                              child: Text('সকল শ্রেণি', style: TextStyle(fontSize: 12)),
                            ),
                            ..._classes.map(
                              (c) => DropdownMenuItem<int?>(
                                value: int.tryParse(c['id'].toString()),
                                child: Text(c['name']?.toString() ?? '', style: const TextStyle(fontSize: 12)),
                              ),
                            ),
                          ],
                          onChanged: (v) {
                            setState(() => _selectedClassId = v);
                            _loadData();
                          },
                        ),
                      ),
                    ),
                  _statusChip('সকল', ''),
                  _statusChip('বকেয়া', 'due'),
                  _statusChip('অগ্রিম', 'advance'),
                  _statusChip('পরিশোধিত', 'settled'),
                ],
              ),
            ),
            const SizedBox(height: 14),

            if (_loading)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 40),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (_error != null)
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: const Color(0xFFFEF2F2),
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: const Color(0xFFFECACA)),
                ),
                child: Text(_error!, style: const TextStyle(color: Color(0xFF991B1B))),
              )
            else if (_students.isEmpty)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 40),
                child: Center(
                  child: Text('কোনো শিক্ষার্থী পাওয়া যায়নি।', style: TextStyle(color: Color(0xFF64748B))),
                ),
              )
            else
              ..._students.map(_buildStudentCard),
          ],
        ),
      ),
    );
  }

  Widget _kpiCard(String label, double amount, Color color) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: color.withValues(alpha: 0.25)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(label, style: TextStyle(fontSize: 11, color: color, fontWeight: FontWeight.w600)),
          const SizedBox(height: 4),
          Text(
            '৳ ${amount.toStringAsFixed(0)}',
            style: TextStyle(fontSize: 17, fontWeight: FontWeight.w900, color: color),
          ),
        ],
      ),
    );
  }

  Widget _statusChip(String label, String value) {
    final active = _balanceFilter == value;
    return Padding(
      padding: const EdgeInsets.only(right: 6),
      child: ChoiceChip(
        label: Text(label, style: TextStyle(fontSize: 12, color: active ? Colors.white : const Color(0xFF334155))),
        selected: active,
        selectedColor: const Color(0xFF059669),
        backgroundColor: Colors.white,
        onSelected: (_) {
          setState(() => _balanceFilter = value);
          _loadData();
        },
      ),
    );
  }

  Widget _buildStudentCard(Map<String, dynamic> st) {
    final studentId = int.tryParse(st['student_id'].toString()) ?? 0;
    final billed = _num(st['total_billed']);
    final paid = _num(st['total_paid']);
    final due = _num(st['total_due']);
    final advance = _num(st['advance_balance']);
    final status = st['balance_status']?.toString() ?? 'settled';

    Color badgeColor = const Color(0xFF059669);
    String badgeText = 'পরিশোধিত';
    if (status == 'due') {
      badgeColor = const Color(0xFFDC2626);
      badgeText = 'বকেয়া ৳${due.toStringAsFixed(0)}';
    } else if (status == 'advance') {
      badgeColor = const Color(0xFF0284C7);
      badgeText = 'অগ্রিম ৳${advance.toStringAsFixed(0)}';
    }

    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      elevation: 0,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: const BorderSide(color: Color(0xFFE2E8F0)),
      ),
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: () async {
          await Navigator.of(context).push(
            MaterialPageRoute(
              builder: (_) => StudentFeeLedgerDetailScreen(
                studentId: studentId,
                studentName: st['name']?.toString() ?? 'শিক্ষার্থী',
                categories: _categories,
              ),
            ),
          );
          _loadData();
        },
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  CircleAvatar(
                    radius: 20,
                    backgroundColor: const Color(0xFF059669).withValues(alpha: 0.12),
                    child: Text(
                      (st['name']?.toString() ?? 'S').isNotEmpty ? st['name'].toString().substring(0, 1) : 'S',
                      style: const TextStyle(color: Color(0xFF059669), fontWeight: FontWeight.bold),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          st['name']?.toString() ?? '',
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: Color(0xFF0F172A)),
                        ),
                        Text(
                          '${st['class_name'] ?? ''} • রোল #${st['roll_number'] ?? '-'}',
                          style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                        ),
                      ],
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                    decoration: BoxDecoration(
                      color: badgeColor.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Text(
                      badgeText,
                      style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: badgeColor),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text('নির্ধারিত: ৳${billed.toStringAsFixed(0)}', style: const TextStyle(fontSize: 11, color: Color(0xFF475569))),
                  Text('জমা: ৳${paid.toStringAsFixed(0)}', style: const TextStyle(fontSize: 11, color: Color(0xFF059669), fontWeight: FontWeight.bold)),
                  const Text('বিস্তারিত ও জমা নিন →', style: TextStyle(fontSize: 11, color: Color(0xFF4F46E5), fontWeight: FontWeight.bold)),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class StudentFeeLedgerDetailScreen extends StatefulWidget {
  final int studentId;
  final String studentName;
  final List<String> categories;

  const StudentFeeLedgerDetailScreen({
    super.key,
    required this.studentId,
    required this.studentName,
    required this.categories,
  });

  @override
  State<StudentFeeLedgerDetailScreen> createState() => _StudentFeeLedgerDetailScreenState();
}

class _StudentFeeLedgerDetailScreenState extends State<StudentFeeLedgerDetailScreen> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _student = {};
  Map<String, dynamic> _summary = {};
  List<Map<String, dynamic>> _fees = [];
  List<Map<String, dynamic>> _payments = [];

  @override
  void initState() {
    super.initState();
    _loadLedger();
  }

  Future<void> _loadLedger() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    final res = await TeacherApiService.getStudentFeeLedger(widget.studentId);
    if (!mounted) return;
    if (res.success && res.data != null) {
      final d = res.data!;
      setState(() {
        _loading = false;
        _student = (d['student'] as Map<String, dynamic>?) ?? {};
        _summary = (d['summary'] as Map<String, dynamic>?) ?? {};
        _fees = ((d['fees'] as List?) ?? []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
        _payments = ((d['payments'] as List?) ?? []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
      });
    } else {
      setState(() {
        _loading = false;
        _error = res.message;
      });
    }
  }

  double _num(dynamic v) => double.tryParse(v?.toString() ?? '0') ?? 0;

  void _openCollectSheet({Map<String, dynamic>? existingFee}) {
    String category = existingFee?['category']?.toString() ?? widget.categories.first;
    if (!widget.categories.contains(category)) {
      category = widget.categories.first;
    }
    final titleCtrl = TextEditingController(text: existingFee?['title']?.toString() ?? '');
    final billCtrl = TextEditingController();
    final defaultAmt = existingFee != null
        ? (_num(existingFee['due_amount']) > 0 ? _num(existingFee['due_amount']) : _num(existingFee['amount']))
        : 0.0;
    final receivedCtrl = TextEditingController(text: defaultAmt > 0 ? defaultAmt.toStringAsFixed(0) : '');
    final notesCtrl = TextEditingController();
    String method = 'Cash';
    bool submitting = false;

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(22))),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => Padding(
          padding: EdgeInsets.only(
            left: 20,
            right: 20,
            top: 20,
            bottom: MediaQuery.of(ctx).viewInsets.bottom + 20,
          ),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  existingFee != null ? 'ফি জমা নিন (${existingFee['title']})' : 'শিক্ষার্থীর ফি জমা নিন',
                  style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                ),
                const SizedBox(height: 4),
                const Text(
                  'জমা দিলেই স্টুডেন্ট অ্যাপ, প্রতিষ্ঠান প্যানেল ও সুপার অ্যাডমিনে স্বয়ংক্রিয়ভাবে আপডেট হবে।',
                  style: TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                ),
                const SizedBox(height: 14),
                if (existingFee == null) ...[
                  DropdownButtonFormField<String>(
                    value: category,
                    decoration: const InputDecoration(labelText: 'ফি-এর খাত', border: OutlineInputBorder()),
                    items: widget.categories.map((c) => DropdownMenuItem(value: c, child: Text(c))).toList(),
                    onChanged: (v) => setModalState(() => category = v ?? category),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: titleCtrl,
                    decoration: const InputDecoration(
                      labelText: 'বিবরণ (যেমন: ডিসেম্বর বেতন / বার্ষিক পরীক্ষার ফি)',
                      border: OutlineInputBorder(),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: billCtrl,
                    keyboardType: TextInputType.number,
                    decoration: const InputDecoration(
                      labelText: 'নির্ধারিত ফি (৳) — খালি রাখলে অগ্রিম/সাধারণ জমা',
                      border: OutlineInputBorder(),
                    ),
                  ),
                  const SizedBox(height: 10),
                ],
                TextField(
                  controller: receivedCtrl,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(
                    labelText: 'জমার পরিমাণ (৳) *',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 10),
                DropdownButtonFormField<String>(
                  value: method,
                  decoration: const InputDecoration(labelText: 'পেমেন্ট মাধ্যম', border: OutlineInputBorder()),
                  items: const [
                    DropdownMenuItem(value: 'Cash', child: Text('নগদ (Cash)')),
                    DropdownMenuItem(value: 'bKash', child: Text('বিকাশ (bKash)')),
                    DropdownMenuItem(value: 'Nagad', child: Text('নগদ (Nagad)')),
                    DropdownMenuItem(value: 'Rocket', child: Text('রকেট (Rocket)')),
                    DropdownMenuItem(value: 'Bank', child: Text('ব্যাংক (Bank)')),
                  ],
                  onChanged: (v) => setModalState(() => method = v ?? 'Cash'),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: notesCtrl,
                  decoration: const InputDecoration(labelText: 'নোট (ঐচ্ছিক)', border: OutlineInputBorder()),
                ),
                const SizedBox(height: 16),
                ElevatedButton(
                  onPressed: submitting
                      ? null
                      : () async {
                          final amt = double.tryParse(receivedCtrl.text.trim()) ?? 0;
                          if (amt <= 0) {
                            ScaffoldMessenger.of(context).showSnackBar(
                              const SnackBar(content: Text('সঠিক টাকার পরিমাণ লিখুন।'), backgroundColor: Colors.red),
                            );
                            return;
                          }
                          setModalState(() => submitting = true);
                          final res = await TeacherApiService.collectStudentFee(
                            studentId: widget.studentId,
                            feeId: existingFee != null ? int.tryParse(existingFee['id'].toString()) : null,
                            category: category,
                            title: titleCtrl.text.trim().isNotEmpty ? titleCtrl.text.trim() : category,
                            billAmount: double.tryParse(billCtrl.text.trim()),
                            receivedAmount: amt,
                            paymentMethod: method,
                            notes: notesCtrl.text.trim(),
                          );
                          if (!ctx.mounted) return;
                          Navigator.pop(ctx);
                          if (!mounted) return;
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(
                              content: Text(res.message),
                              backgroundColor: res.success ? const Color(0xFF059669) : Colors.red,
                            ),
                          );
                          if (res.success) {
                            _loadLedger();
                          }
                        },
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF059669),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                  child: Text(submitting ? 'সংরক্ষণ হচ্ছে...' : 'টাকা জমা নিশ্চিত করুন', style: const TextStyle(fontWeight: FontWeight.bold)),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  void _openAddChargeSheet() {
    String category = widget.categories.first;
    final titleCtrl = TextEditingController();
    final amountCtrl = TextEditingController();
    final notesCtrl = TextEditingController();
    bool submitting = false;

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(22))),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => Padding(
          padding: EdgeInsets.only(
            left: 20,
            right: 20,
            top: 20,
            bottom: MediaQuery.of(ctx).viewInsets.bottom + 20,
          ),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text('নতুন ফি নির্ধারণ করুন', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  value: category,
                  decoration: const InputDecoration(labelText: 'ফি-এর খাত', border: OutlineInputBorder()),
                  items: widget.categories.map((c) => DropdownMenuItem(value: c, child: Text(c))).toList(),
                  onChanged: (v) => setModalState(() => category = v ?? category),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: titleCtrl,
                  decoration: const InputDecoration(labelText: 'ফি-এর বিবরণ *', border: OutlineInputBorder()),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: amountCtrl,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(labelText: 'টাকার পরিমাণ (৳) *', border: OutlineInputBorder()),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: notesCtrl,
                  decoration: const InputDecoration(labelText: 'নোট (ঐচ্ছিক)', border: OutlineInputBorder()),
                ),
                const SizedBox(height: 16),
                ElevatedButton(
                  onPressed: submitting
                      ? null
                      : () async {
                          final amt = double.tryParse(amountCtrl.text.trim()) ?? 0;
                          if (titleCtrl.text.trim().isEmpty || amt <= 0) {
                            ScaffoldMessenger.of(context).showSnackBar(
                              const SnackBar(content: Text('বিবরণ ও সঠিক পরিমাণ লিখুন।'), backgroundColor: Colors.red),
                            );
                            return;
                          }
                          setModalState(() => submitting = true);
                          final res = await TeacherApiService.createStudentFeeCharge(
                            studentId: widget.studentId,
                            category: category,
                            title: titleCtrl.text.trim(),
                            amount: amt,
                            notes: notesCtrl.text.trim(),
                          );
                          if (!ctx.mounted) return;
                          Navigator.pop(ctx);
                          if (!mounted) return;
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(
                              content: Text(res.message),
                              backgroundColor: res.success ? const Color(0xFF4F46E5) : Colors.red,
                            ),
                          );
                          if (res.success) {
                            _loadLedger();
                          }
                        },
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF4F46E5),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                  child: Text(submitting ? 'সংরক্ষণ হচ্ছে...' : 'ফি যোগ করুন', style: const TextStyle(fontWeight: FontWeight.bold)),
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
    return DefaultTabController(
      length: 2,
      child: Scaffold(
        backgroundColor: const Color(0xFFF8FAFC),
        appBar: AppBar(
          backgroundColor: const Color(0xFF059669),
          foregroundColor: Colors.white,
          title: Text(widget.studentName, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
          actions: [
            IconButton(icon: const Icon(Icons.refresh_rounded), onPressed: _loadLedger),
          ],
          bottom: const TabBar(
            indicatorColor: Colors.white,
            labelColor: Colors.white,
            unselectedLabelColor: Colors.white70,
            tabs: [
              Tab(text: 'নির্ধারিত ফি'),
              Tab(text: 'জমার রসিদ / ইতিহাস'),
            ],
          ),
        ),
        body: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? Center(child: Text(_error!, style: const TextStyle(color: Colors.red)))
                : Column(
                    children: [
                      Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          children: [
                            if (_student.isNotEmpty)
                              Padding(
                                padding: const EdgeInsets.only(bottom: 10),
                                child: Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  children: [
                                    Text(
                                      '${_student['class_name'] ?? ''} • রোল #${_student['roll_number'] ?? '-'}',
                                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFF475569)),
                                    ),
                                    Text(
                                      _summary['balance_label']?.toString() ?? '',
                                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFF059669)),
                                    ),
                                  ],
                                ),
                              ),
                            LayoutBuilder(
                              builder: (context, constraints) {
                                final isWide = constraints.maxWidth >= 600;
                                final cards = [
                                  _miniKpi('মোট নির্ধারিত', _num(_summary['total_billed']), const Color(0xFF334155)),
                                  _miniKpi('মোট জমা', _num(_summary['total_paid']), const Color(0xFF059669)),
                                  _miniKpi('বকেয়া (পাবে)', _num(_summary['total_due']), const Color(0xFFDC2626)),
                                  _miniKpi('অগ্রিম / বেশি জমা', _num(_summary['advance_balance']), const Color(0xFF0284C7)),
                                ];
                                if (isWide) {
                                  return Row(
                                    children: [
                                      Expanded(child: cards[0]),
                                      const SizedBox(width: 8),
                                      Expanded(child: cards[1]),
                                      const SizedBox(width: 8),
                                      Expanded(child: cards[2]),
                                      const SizedBox(width: 8),
                                      Expanded(child: cards[3]),
                                    ],
                                  );
                                }
                                return Column(
                                  children: [
                                    Row(children: [Expanded(child: cards[0]), const SizedBox(width: 8), Expanded(child: cards[1])]),
                                    const SizedBox(height: 8),
                                    Row(children: [Expanded(child: cards[2]), const SizedBox(width: 8), Expanded(child: cards[3])]),
                                  ],
                                );
                              },
                            ),
                            const SizedBox(height: 10),
                            Row(
                              children: [
                                Expanded(
                                  child: ElevatedButton.icon(
                                    onPressed: () => _openCollectSheet(),
                                    icon: const Icon(Icons.payments_outlined, size: 18),
                                    label: const Text('টাকা জমা নিন', style: TextStyle(fontWeight: FontWeight.bold)),
                                    style: ElevatedButton.styleFrom(
                                      backgroundColor: const Color(0xFF059669),
                                      foregroundColor: Colors.white,
                                      padding: const EdgeInsets.symmetric(vertical: 11),
                                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                                    ),
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: OutlinedButton.icon(
                                    onPressed: _openAddChargeSheet,
                                    icon: const Icon(Icons.add_circle_outline, size: 18),
                                    label: const Text('+ নতুন ফি', style: TextStyle(fontWeight: FontWeight.bold)),
                                    style: OutlinedButton.styleFrom(
                                      foregroundColor: const Color(0xFF4F46E5),
                                      side: const BorderSide(color: Color(0xFF4F46E5)),
                                      padding: const EdgeInsets.symmetric(vertical: 11),
                                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                      Expanded(
                        child: TabBarView(
                          children: [
                            // Tab 1: Fees
                            _fees.isEmpty
                                ? const Center(child: Text('কোনো ফি নির্ধারিত নেই।', style: TextStyle(color: Color(0xFF64748B))))
                                : ListView.builder(
                                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
                                    itemCount: _fees.length,
                                    itemBuilder: (_, i) {
                                      final f = _fees[i];
                                      final due = _num(f['due_amount']);
                                      final over = _num(f['overpaid_amount']);
                                      return Card(
                                        elevation: 0,
                                        margin: const EdgeInsets.only(bottom: 8),
                                        shape: RoundedRectangleBorder(
                                          borderRadius: BorderRadius.circular(12),
                                          side: const BorderSide(color: Color(0xFFE2E8F0)),
                                        ),
                                        child: ListTile(
                                          title: Text(f['title']?.toString() ?? '', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                                          subtitle: Text(
                                            '${f['category'] ?? ''} • নির্ধারিত: ৳${_num(f['amount']).toStringAsFixed(0)} • জমা: ৳${_num(f['paid_amount']).toStringAsFixed(0)}'
                                            '${due > 0 ? ' • বকেয়া: ৳${due.toStringAsFixed(0)}' : (over > 0 ? ' • বেশি: ৳${over.toStringAsFixed(0)}' : '')}',
                                            style: const TextStyle(fontSize: 11),
                                          ),
                                          trailing: TextButton(
                                            onPressed: () => _openCollectSheet(existingFee: f),
                                            child: const Text('জমা নিন', style: TextStyle(fontWeight: FontWeight.bold, color: Color(0xFF059669))),
                                          ),
                                        ),
                                      );
                                    },
                                  ),
                            // Tab 2: Payments
                            _payments.isEmpty
                                ? const Center(child: Text('এখনো কোনো টাকা জমা হয়নি।', style: TextStyle(color: Color(0xFF64748B))))
                                : ListView.builder(
                                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
                                    itemCount: _payments.length,
                                    itemBuilder: (_, i) {
                                      final p = _payments[i];
                                      return Card(
                                        elevation: 0,
                                        margin: const EdgeInsets.only(bottom: 8),
                                        shape: RoundedRectangleBorder(
                                          borderRadius: BorderRadius.circular(12),
                                          side: const BorderSide(color: Color(0xFFE2E8F0)),
                                        ),
                                        child: ListTile(
                                          title: Text(p['title']?.toString() ?? '', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                                          subtitle: Text(
                                            '${p['receipt_no'] ?? ''} • ${p['paid_date'] ?? ''}\nগ্রহণকারী: ${p['collected_by_name'] ?? ''} (${p['source_label'] ?? ''})',
                                            style: const TextStyle(fontSize: 11),
                                          ),
                                          isThreeLine: true,
                                          trailing: Column(
                                            mainAxisAlignment: MainAxisAlignment.center,
                                            crossAxisAlignment: CrossAxisAlignment.end,
                                            children: [
                                              Text(
                                                '+৳${_num(p['amount']).toStringAsFixed(0)}',
                                                style: const TextStyle(fontWeight: FontWeight.w900, color: Color(0xFF059669), fontSize: 14),
                                              ),
                                              Text(p['payment_method']?.toString() ?? '', style: const TextStyle(fontSize: 10, color: Color(0xFF64748B))),
                                            ],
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
      ),
    );
  }

  Widget _miniKpi(String label, double amount, Color color) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: color.withValues(alpha: 0.25)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(label, style: TextStyle(fontSize: 10, color: color, fontWeight: FontWeight.w600)),
          const SizedBox(height: 2),
          Text('৳ ${amount.toStringAsFixed(0)}', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w900, color: color)),
        ],
      ),
    );
  }
}
