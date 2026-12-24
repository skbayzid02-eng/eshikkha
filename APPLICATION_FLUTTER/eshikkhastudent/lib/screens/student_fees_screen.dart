import 'package:flutter/material.dart';

import '../localization/app_localizations.dart';
import '../services/api_service.dart';

class StudentFeesScreen extends StatefulWidget {
  final int? studentId;
  final String? studentName;
  final bool isGuardianMode;

  const StudentFeesScreen({
    super.key,
    this.studentId,
    this.studentName,
    this.isGuardianMode = false,
  });

  @override
  State<StudentFeesScreen> createState() => _StudentFeesScreenState();
}

class _StudentFeesScreenState extends State<StudentFeesScreen> {
  bool _loading = true;
  String? _error;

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

    final res = widget.isGuardianMode && widget.studentId != null
        ? await ApiService.getGuardianChildFeeLedger(widget.studentId!)
        : await ApiService.getStudentFeeLedger(studentId: widget.studentId);

    if (!mounted) return;
    if (res['success'] == true) {
      setState(() {
        _loading = false;
        _summary = (res['summary'] as Map<String, dynamic>?) ?? {};
        _fees = ((res['fees'] as List?) ?? [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _payments = ((res['payments'] as List?) ?? [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
      });
    } else {
      setState(() {
        _loading = false;
        _error = res['message']?.toString() ?? 'ফি ও লেনদেনের তথ্য লোড করা যায়নি।';
      });
    }
  }

  double _num(dynamic v) => double.tryParse(v?.toString() ?? '0') ?? 0;

  @override
  Widget build(BuildContext context) {
    final title = widget.studentName != null && widget.studentName!.isNotEmpty
        ? '${widget.studentName} — ফি ও লেনদেন'
        : AppLanguage.t('Fees & Transactions', 'ফি ও লেনদেনের হিসাব');

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        backgroundColor: const Color(0xFFF8FAFC),
        appBar: AppBar(
          backgroundColor: const Color(0xFF059669),
          foregroundColor: Colors.white,
          title: Text(title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
          actions: [
            IconButton(
              icon: const Icon(Icons.refresh_rounded),
              onPressed: _loadLedger,
            ),
          ],
          bottom: TabBar(
            indicatorColor: Colors.white,
            labelColor: Colors.white,
            unselectedLabelColor: Colors.white70,
            tabs: [
              Tab(text: AppLanguage.t('Fee Breakdown', 'ফি-এর তালিকা (${_fees.length})')),
              Tab(text: AppLanguage.t('Payment Receipts', 'জমার ইতিহাস (${_payments.length})')),
            ],
          ),
        ),
        body: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(Icons.error_outline_rounded, size: 42, color: Color(0xFFDC2626)),
                          const SizedBox(height: 10),
                          Text(_error!, textAlign: TextAlign.center, style: const TextStyle(color: Color(0xFF475569))),
                          const SizedBox(height: 14),
                          ElevatedButton(
                            onPressed: _loadLedger,
                            style: ElevatedButton.styleFrom(
                              backgroundColor: const Color(0xFF059669),
                              foregroundColor: Colors.white,
                            ),
                            child: const Text('আবার চেষ্টা করুন'),
                          ),
                        ],
                      ),
                    ),
                  )
                : Column(
                    children: [
                      // 4 Automatic Balance Summary Cards (Responsive for Mobile & Web)
                      Padding(
                        padding: const EdgeInsets.fromLTRB(14, 12, 14, 8),
                        child: Column(
                          children: [
                            LayoutBuilder(
                              builder: (context, constraints) {
                                final isWide = constraints.maxWidth >= 600;
                                final cards = [
                                  _kpiCard('মোট নির্ধারিত ফি', _num(_summary['total_billed']), const Color(0xFF334155)),
                                  _kpiCard('মোট জমা দিয়েছেন', _num(_summary['total_paid']), const Color(0xFF059669)),
                                  _kpiCard('বকেয়া (দিতে হবে)', _num(_summary['total_due']), const Color(0xFFDC2626)),
                                  _kpiCard('অগ্রিম / অতিরিক্ত জমা', _num(_summary['advance_balance']), const Color(0xFF0284C7)),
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
                                    Row(
                                      children: [
                                        Expanded(child: cards[0]),
                                        const SizedBox(width: 8),
                                        Expanded(child: cards[1]),
                                      ],
                                    ),
                                    const SizedBox(height: 8),
                                    Row(
                                      children: [
                                        Expanded(child: cards[2]),
                                        const SizedBox(width: 8),
                                        Expanded(child: cards[3]),
                                      ],
                                    ),
                                  ],
                                );
                              },
                            ),
                            const SizedBox(height: 8),
                            Container(
                              width: double.infinity,
                              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                              decoration: BoxDecoration(
                                color: _num(_summary['total_due']) > 0
                                    ? const Color(0xFFFEF2F2)
                                    : (_num(_summary['advance_balance']) > 0
                                        ? const Color(0xFFF0F9FF)
                                        : const Color(0xFFECFDF5)),
                                borderRadius: BorderRadius.circular(10),
                              ),
                              child: Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  const Text('বর্তমান হিসাবের অবস্থা:', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                                  Text(
                                    _summary['balance_label']?.toString() ?? 'পরিশোধিত',
                                    style: TextStyle(
                                      fontSize: 12,
                                      fontWeight: FontWeight.bold,
                                      color: _num(_summary['total_due']) > 0
                                          ? const Color(0xFFDC2626)
                                          : (_num(_summary['advance_balance']) > 0
                                              ? const Color(0xFF0284C7)
                                              : const Color(0xFF059669)),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),

                      Expanded(
                        child: TabBarView(
                          children: [
                            // Tab 1: Itemized Fees
                            RefreshIndicator(
                              onRefresh: _loadLedger,
                              child: _fees.isEmpty
                                  ? ListView(
                                      children: const [
                                        SizedBox(height: 80),
                                        Center(
                                          child: Text(
                                            'এখনো কোনো ফি নির্ধারিত হয়নি।',
                                            style: TextStyle(color: Color(0xFF64748B)),
                                          ),
                                        ),
                                      ],
                                    )
                                  : ListView.builder(
                                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
                                      itemCount: _fees.length,
                                      itemBuilder: (_, i) => _buildFeeTile(_fees[i]),
                                    ),
                            ),

                            // Tab 2: Payment Receipts History
                            RefreshIndicator(
                              onRefresh: _loadLedger,
                              child: _payments.isEmpty
                                  ? ListView(
                                      children: const [
                                        SizedBox(height: 80),
                                        Center(
                                          child: Text(
                                            'এখনো কোনো টাকা জমার রেকর্ড নেই।',
                                            style: TextStyle(color: Color(0xFF64748B)),
                                          ),
                                        ),
                                      ],
                                    )
                                  : ListView.builder(
                                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
                                      itemCount: _payments.length,
                                      itemBuilder: (_, i) => _buildPaymentTile(_payments[i]),
                                    ),
                            ),
                          ],
                        ),
                      ),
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

  Widget _buildFeeTile(Map<String, dynamic> f) {
    final amount = _num(f['amount']);
    final paid = _num(f['paid_amount']);
    final due = _num(f['due_amount']);
    final overpaid = _num(f['overpaid_amount']);
    final status = f['status']?.toString() ?? 'unpaid';

    Color statusColor = const Color(0xFFDC2626);
    String statusText = 'বকেয়া';
    if (status == 'paid') {
      statusColor = const Color(0xFF059669);
      statusText = 'পরিশোধিত';
    } else if (status == 'overpaid') {
      statusColor = const Color(0xFF0284C7);
      statusText = 'অতিরিক্ত জমা';
    } else if (status == 'partial') {
      statusColor = const Color(0xFFD97706);
      statusText = 'আংশিক জমা';
    }

    return Card(
      elevation: 0,
      margin: const EdgeInsets.only(bottom: 10),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: const BorderSide(color: Color(0xFFE2E8F0)),
      ),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                  decoration: BoxDecoration(
                    color: const Color(0xFFEEF2FF),
                    borderRadius: BorderRadius.circular(6),
                  ),
                  child: Text(
                    f['category']?.toString() ?? 'ফি',
                    style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: Color(0xFF4F46E5)),
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                  decoration: BoxDecoration(
                    color: statusColor.withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text(
                    statusText,
                    style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: statusColor),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 6),
            Text(
              f['title']?.toString() ?? '',
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: Color(0xFF0F172A)),
            ),
            const SizedBox(height: 4),
            Text(
              'ইনভয়েস: ${f['invoice_no'] ?? '-'} • শেষ তারিখ: ${f['due_date'] ?? '-'}',
              style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
            ),
            const Divider(height: 16),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text('নির্ধারিত: ৳${amount.toStringAsFixed(0)}', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                Text('জমা: ৳${paid.toStringAsFixed(0)}', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFF059669))),
                if (due > 0)
                  Text('বকেয়া: ৳${due.toStringAsFixed(0)}', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFFDC2626)))
                else if (overpaid > 0)
                  Text('বেশি: ৳${overpaid.toStringAsFixed(0)}', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFF0284C7))),
              ],
            ),
            if (due > 0) ...[
              const SizedBox(height: 10),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton.icon(
                  onPressed: () => _openPayFeeModal(f, due),
                  icon: const Icon(Icons.payment_rounded, size: 16),
                  label: Text(
                    AppLanguage.isBangla
                        ? 'অনলাইনে পেমেন্ট করুন (৳${due.toStringAsFixed(0)})'
                        : 'Pay Online (৳${due.toStringAsFixed(0)})',
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12.5),
                  ),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF059669),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 10),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  void _openPayFeeModal(Map<String, dynamic> fee, double dueAmount) {
    final phoneCtrl = TextEditingController();
    final amountCtrl = TextEditingController(text: dueAmount.toStringAsFixed(0));
    String selectedMethod = 'bKash';
    bool isSubmitting = false;
    String? modalError;
    final idempotencyKey = 'PAY-${widget.studentId ?? ApiService.currentStudentId}-${fee['id']}-${DateTime.now().millisecondsSinceEpoch}';

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => SafeArea(
          child: Container(
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
            ),
            padding: EdgeInsets.fromLTRB(20, 16, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    fee['title']?.toString() ?? 'ফি পেমেন্ট',
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    'বকেয়া পরিমাণ: ৳${dueAmount.toStringAsFixed(0)}',
                    style: const TextStyle(color: Color(0xFFDC2626), fontWeight: FontWeight.w700, fontSize: 13),
                  ),
                  const SizedBox(height: 14),
                  if (modalError != null) ...[
                    Container(
                      padding: const EdgeInsets.all(10),
                      margin: const EdgeInsets.only(bottom: 12),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFEE2E2),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: Text(modalError!, style: const TextStyle(color: Color(0xFF991B1B), fontSize: 12)),
                    ),
                  ],
                  DropdownButtonFormField<String>(
                    value: selectedMethod,
                    decoration: InputDecoration(
                      labelText: AppLanguage.isBangla ? 'পেমেন্ট মাধ্যম' : 'Payment Method',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    items: const [
                      DropdownMenuItem(value: 'bKash', child: Text('bKash')),
                      DropdownMenuItem(value: 'Nagad', child: Text('Nagad')),
                      DropdownMenuItem(value: 'Rocket', child: Text('Rocket')),
                    ],
                    onChanged: isSubmitting ? null : (v) => setModalState(() => selectedMethod = v ?? 'bKash'),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: phoneCtrl,
                    keyboardType: TextInputType.phone,
                    decoration: InputDecoration(
                      labelText: AppLanguage.isBangla ? 'মোবাইল অ্যাকাউন্ট নম্বর' : 'Mobile Account Number',
                      hintText: '017XXXXXXXX',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: amountCtrl,
                    keyboardType: TextInputType.number,
                    decoration: InputDecoration(
                      labelText: AppLanguage.isBangla ? 'টাকার পরিমাণ (৳)' : 'Amount (BDT)',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                  ),
                  const SizedBox(height: 18),
                  ElevatedButton(
                    onPressed: isSubmitting
                        ? null
                        : () async {
                            final parsedAmount = double.tryParse(amountCtrl.text.trim()) ?? 0;
                            if (parsedAmount <= 0 || parsedAmount > dueAmount) {
                              setModalState(() {
                                modalError = AppLanguage.isBangla
                                    ? '১ থেকে ৳${dueAmount.toStringAsFixed(0)}-এর মধ্যে সঠিক পরিমাণ দিন।'
                                    : 'Enter an amount between 1 and ${dueAmount.toStringAsFixed(0)}.';
                              });
                              return;
                            }
                            setModalState(() {
                              isSubmitting = true;
                              modalError = null;
                            });
                            final res = await ApiService.payStudentFee(
                              feeId: int.tryParse(fee['id'].toString()) ?? 0,
                              method: selectedMethod,
                              accountNumber: phoneCtrl.text.trim(),
                              amount: parsedAmount,
                              idempotencyKey: idempotencyKey,
                              studentId: widget.studentId,
                              isGuardian: widget.isGuardianMode,
                            );
                            if (!ctx.mounted) return;
                            if (res['success'] == true) {
                              Navigator.pop(ctx);
                              await _loadLedger();
                              if (!mounted) return;
                              ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(
                                  behavior: SnackBarBehavior.floating,
                                  backgroundColor: const Color(0xFF059669),
                                  content: Text(res['message']?.toString() ?? 'পেমেন্ট সফলভাবে নিশ্চিত হয়েছে!'),
                                ),
                              );
                            } else {
                              setModalState(() {
                                isSubmitting = false;
                                modalError = res['message']?.toString() ?? 'পেমেন্ট নিশ্চিত হয়নি।';
                              });
                            }
                          },
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFF059669),
                      foregroundColor: Colors.white,
                      padding: const EdgeInsets.symmetric(vertical: 14),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    child: isSubmitting
                        ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                        : Text(AppLanguage.isBangla ? 'পেমেন্ট নিশ্চিত করুন' : 'Confirm Payment', style: const TextStyle(fontWeight: FontWeight.bold)),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildPaymentTile(Map<String, dynamic> p) {
    final amount = _num(p['amount']);
    return Card(
      elevation: 0,
      margin: const EdgeInsets.only(bottom: 10),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: const BorderSide(color: Color(0xFFE2E8F0)),
      ),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              width: 40,
              height: 40,
              decoration: BoxDecoration(
                color: const Color(0xFFECFDF5),
                borderRadius: BorderRadius.circular(10),
              ),
              child: const Icon(Icons.receipt_long_rounded, color: Color(0xFF059669), size: 22),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    p['title']?.toString() ?? '',
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF0F172A)),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    '${p['category'] ?? ''} • রসিদ: ${p['receipt_no'] ?? '-'}',
                    style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    'গ্রহণকারী: ${p['collected_by_name'] ?? 'প্রতিষ্ঠান'} (${p['source_label'] ?? ''})',
                    style: const TextStyle(fontSize: 11, color: Color(0xFF4F46E5), fontWeight: FontWeight.w600),
                  ),
                  if (p['paid_date'] != null)
                    Text(
                      'তারিখ: ${p['paid_date']}',
                      style: const TextStyle(fontSize: 10, color: Color(0xFF94A3B8)),
                    ),
                ],
              ),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Text(
                  '+৳ ${amount.toStringAsFixed(0)}',
                  style: const TextStyle(fontWeight: FontWeight.w900, fontSize: 15, color: Color(0xFF059669)),
                ),
                const SizedBox(height: 2),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                  decoration: BoxDecoration(
                    color: const Color(0xFFF1F5F9),
                    borderRadius: BorderRadius.circular(6),
                  ),
                  child: Text(
                    p['payment_method']?.toString() ?? 'Cash',
                    style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w600, color: Color(0xFF475569)),
                  ),
                ),
                const SizedBox(height: 6),
                if (p['receipt_url'] != null && p['receipt_url'].toString().isNotEmpty)
                  InkWell(
                    onTap: () async {
                      final res = await ApiService.downloadPaymentReceipt(
                        p['receipt_url'].toString(),
                        receiptNo: p['receipt_no']?.toString() ?? 'receipt',
                      );
                      if (!mounted) return;
                      ScaffoldMessenger.of(context).showSnackBar(
                        SnackBar(
                          behavior: SnackBarBehavior.floating,
                          backgroundColor: res['success'] == true ? const Color(0xFF059669) : const Color(0xFFDC2626),
                          content: Text(res['message']?.toString() ?? ''),
                        ),
                      );
                    },
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                      decoration: BoxDecoration(
                        color: const Color(0xFFEFF6FF),
                        borderRadius: BorderRadius.circular(8),
                        border: Border.all(color: const Color(0xFFBFDBFE)),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(Icons.picture_as_pdf_rounded, size: 12, color: Color(0xFF2563EB)),
                          const SizedBox(width: 4),
                          Text(
                            AppLanguage.isBangla ? 'রসিদ' : 'Receipt',
                            style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: Color(0xFF2563EB)),
                          ),
                        ],
                      ),
                    ),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
