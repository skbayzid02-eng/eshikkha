import 'dart:async';

import 'package:flutter/material.dart';

import '../services/api_service.dart';
import '../widgets/qr_code_widget.dart';

class StudentQrCodeScreen extends StatefulWidget {
  const StudentQrCodeScreen({super.key});

  @override
  State<StudentQrCodeScreen> createState() => _StudentQrCodeScreenState();
}

class _StudentQrCodeScreenState extends State<StudentQrCodeScreen> {
  bool _loading = true;
  bool _refreshingToken = false;
  String? _qrToken;
  String? _errorMessage;
  int _remainingSeconds = 300;
  Map<String, dynamic> _student = const {};
  Map<String, dynamic> _todayAttendance = const {};
  bool _wasMarked = false;

  Timer? _countdownTimer;
  Timer? _statusPollTimer;

  @override
  void initState() {
    super.initState();
    _loadQrCode();
    _countdownTimer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      if (_qrToken == null || _qrToken!.isEmpty) return;
      if (_remainingSeconds > 1) {
        setState(() => _remainingSeconds--);
      } else if (!_refreshingToken) {
        _loadQrCode(silent: true);
      }
    });
    // Poll lightweight attendance status endpoint without rotating QR token
    _statusPollTimer = Timer.periodic(
      const Duration(seconds: 4),
      (_) => _pollAttendanceStatus(),
    );
  }

  @override
  void dispose() {
    _countdownTimer?.cancel();
    _statusPollTimer?.cancel();
    super.dispose();
  }

  Future<void> _loadQrCode({bool silent = false}) async {
    if (_refreshingToken) return;
    _refreshingToken = true;
    if (!silent) {
      setState(() {
        _loading = true;
        _errorMessage = null;
      });
    }
    final data = await ApiService.getStudentQrCode();
    _refreshingToken = false;
    if (!mounted) return;
    setState(() {
      _loading = false;
      if (data['success'] == true &&
          (data['qr_token']?.toString().startsWith('EQ1:') ?? false)) {
        _errorMessage = null;
        _qrToken = data['qr_token']?.toString();
        _remainingSeconds = (data['expires_in_seconds'] as num?)?.toInt() ?? 300;
        _student = (data['student'] as Map<String, dynamic>?) ?? const {};
        final att = (data['today_attendance'] as Map<String, dynamic>?) ?? const {};
        _todayAttendance = att;
        _wasMarked = att['marked'] == true;
      } else {
        _qrToken = null;
        final msg = data['message']?.toString();
        _errorMessage = (msg != null && msg.trim().isNotEmpty)
            ? msg
            : 'সার্ভার যাচাইকৃত QR কোড লোড করা যায়নি। লগইন ও ইন্টারনেট সংযোগ যাচাই করুন।';
      }
    });
  }

  Future<void> _pollAttendanceStatus() async {
    final data = await ApiService.getStudentQrAttendanceStatus();
    if (!mounted || data['success'] != true) return;
    final att = (data['today_attendance'] as Map<String, dynamic>?) ?? const {};
    final nowMarked = att['marked'] == true;
    final justMarked = !_wasMarked && nowMarked;

    setState(() {
      _todayAttendance = att;
      _wasMarked = nowMarked;
    });

    if (justMarked) {
      final dateStr = att['date']?.toString() ?? '';
      final timeStr = att['time']?.toString() ?? '';
      final isLate = att['status']?.toString() == 'late';
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          behavior: SnackBarBehavior.floating,
          backgroundColor: isLate ? const Color(0xFFD97706) : const Color(0xFF059669),
          duration: const Duration(seconds: 5),
          content: Text(
            isLate
                ? 'আপনার উপস্থিতি (দেরিতে) নিশ্চিত হয়েছে! তারিখ: $dateStr • সময়: $timeStr'
                : 'আপনার উপস্থিতি নিশ্চিত হয়েছে! তারিখ: $dateStr • সময়: $timeStr',
          ),
        ),
      );
    }
  }

  String _formatCountdown(int sec) {
    final m = (sec ~/ 60).toString().padLeft(2, '0');
    final s = (sec % 60).toString().padLeft(2, '0');
    return '$m:$s';
  }

  @override
  Widget build(BuildContext context) {
    final marked = _todayAttendance['marked'] == true;
    final status = _todayAttendance['status']?.toString();
    final attDate = _todayAttendance['date']?.toString() ?? '';
    final attTime = _todayAttendance['time']?.toString() ?? '';
    final isLate = status == 'late';

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: const Text(
          'আমার হাজিরা QR কোড',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
        ),
        actions: [
          IconButton(
            tooltip: 'নতুন QR তৈরি করুন',
            icon: const Icon(Icons.refresh),
            onPressed: _loadQrCode,
          ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : SingleChildScrollView(
              padding: const EdgeInsets.all(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // Live Attendance Status Banner
                  Container(
                    padding: const EdgeInsets.all(16),
                    decoration: BoxDecoration(
                      color: marked
                          ? (isLate ? const Color(0xFFFFFBEB) : const Color(0xFFECFDF5))
                          : const Color(0xFFEEF2FF),
                      borderRadius: BorderRadius.circular(18),
                      border: Border.all(
                        color: marked
                            ? (isLate ? const Color(0xFFFDE68A) : const Color(0xFFA7F3D0))
                            : const Color(0xFFC7D2FE),
                      ),
                    ),
                    child: Row(
                      children: [
                        Icon(
                          marked ? Icons.verified_rounded : Icons.qr_code_2_rounded,
                          size: 32,
                          color: marked
                              ? (isLate ? const Color(0xFFD97706) : const Color(0xFF059669))
                              : const Color(0xFF4F46E5),
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                marked
                                    ? (isLate ? 'আজ উপস্থিত (দেরিতে)' : 'আজ উপস্থিত নিশ্চিত হয়েছে ✓')
                                    : 'আজকের হাজিরা এখনো স্ক্যান হয়নি',
                                style: TextStyle(
                                  fontWeight: FontWeight.w800,
                                  fontSize: 15,
                                  color: marked
                                      ? (isLate ? const Color(0xFF92400E) : const Color(0xFF065F46))
                                      : const Color(0xFF312E81),
                                ),
                              ),
                              const SizedBox(height: 3),
                              Text(
                                marked
                                    ? 'তারিখ: $attDate • সময়: $attTime'
                                    : 'শিক্ষকের ক্যামেরার সামনে নিচের QR কোডটি ধরুন',
                                style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 20),

                  // QR Code Card
                  Card(
                    elevation: 0,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(24),
                      side: const BorderSide(color: Color(0xFFE2E8F0)),
                    ),
                    child: Padding(
                      padding: const EdgeInsets.all(22),
                      child: Column(
                        children: [
                          Text(
                            (_student['name'] ?? 'শিক্ষার্থী').toString(),
                            style: const TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: 18,
                              color: Color(0xFF0F172A),
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            'রোল #${_student['roll_number'] ?? '-'} • ${_student['class_name'] ?? ''}${_student['section_name'] != null ? ' (${_student['section_name']})' : ''}',
                            style: const TextStyle(fontSize: 13, color: Color(0xFF64748B)),
                          ),
                          if (_student['admission_number'] != null) ...[
                            const SizedBox(height: 2),
                            Text(
                              'আইডি: ${_student['admission_number']}',
                              style: const TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                                color: Color(0xFF4F46E5),
                              ),
                            ),
                          ],
                          if (_student['institution_name'] != null) ...[
                            const SizedBox(height: 2),
                            Text(
                              _student['institution_name'].toString(),
                              textAlign: TextAlign.center,
                              style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                            ),
                          ],
                          const SizedBox(height: 20),
                          if (_qrToken != null && _qrToken!.isNotEmpty)
                            QrCodeWidget(data: _qrToken!, size: 248)
                          else
                            Padding(
                              padding: const EdgeInsets.all(20),
                              child: Column(
                                children: [
                                  const Icon(Icons.error_outline_rounded, size: 36, color: Color(0xFFDC2626)),
                                  const SizedBox(height: 8),
                                  Text(
                                    _errorMessage ?? 'QR কোড লোড করা যায়নি। লগইন ও সার্ভার সংযোগ যাচাই করুন।',
                                    textAlign: TextAlign.center,
                                    style: const TextStyle(fontSize: 13, color: Color(0xFF991B1B)),
                                  ),
                                  const SizedBox(height: 12),
                                  ElevatedButton.icon(
                                    onPressed: _loadQrCode,
                                    icon: const Icon(Icons.refresh, size: 16),
                                    label: const Text('আবার চেষ্টা করুন'),
                                  ),
                                ],
                              ),
                            ),
                          const SizedBox(height: 16),
                          if (_qrToken != null && _qrToken!.startsWith('EQ1:')) ...[
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                              decoration: BoxDecoration(
                                color: const Color(0xFFF0FDF4),
                                borderRadius: BorderRadius.circular(10),
                                border: Border.all(color: const Color(0xFFBBF7D0)),
                              ),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  const Icon(Icons.shield_outlined, size: 16, color: Color(0xFF059669)),
                                  const SizedBox(width: 6),
                                  Text(
                                    'সার্ভার যাচাইকৃত QR • মেয়াদ ${_formatCountdown(_remainingSeconds)}',
                                    style: const TextStyle(
                                      fontSize: 12,
                                      fontWeight: FontWeight.bold,
                                      color: Color(0xFF065F46),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            const SizedBox(height: 8),
                            const Text(
                              'জালিয়াতি প্রতিরোধে এই QR কোড প্রতি ৫ মিনিটে স্বয়ংক্রিয়ভাবে পরিবর্তিত হয়।',
                              textAlign: TextAlign.center,
                              style: TextStyle(fontSize: 11, color: Color(0xFF94A3B8)),
                            ),
                          ],
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}
