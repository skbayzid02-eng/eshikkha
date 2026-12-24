import 'package:flutter/material.dart';

import '../models/academic_models.dart';
import '../services/offline_sync_manager.dart';
import '../services/teacher_api_service.dart';
import '../widgets/qr_camera_view.dart';

class QrAttendanceScreen extends StatefulWidget {
  final List<AcademicClassModel> classes;
  final VoidCallback? onAttendanceRecorded;

  const QrAttendanceScreen({
    super.key,
    required this.classes,
    this.onAttendanceRecorded,
  });

  @override
  State<QrAttendanceScreen> createState() => _QrAttendanceScreenState();
}

class _QrAttendanceScreenState extends State<QrAttendanceScreen> {
  bool _cameraActive = false;
  bool _scanningNow = false;
  String? _cameraError;

  String _statusOverride = 'auto'; // auto, present, late
  int? _selectedClassId;
  int? _selectedSectionId;
  DateTime _selectedDate = DateTime.now();

  final _manualCtrl = TextEditingController();
  final _manualFocus = FocusNode();

  // Last scan result banner
  bool? _lastSuccess;
  bool _lastOfflineQueued = false;
  bool _lastDuplicate = false;
  String? _lastMessage;
  String? _lastDate;
  String? _lastTime;
  String? _lastVerifiedBy;
  String? _lastErrorCode;
  String? _lastAttendanceStatus;
  int _lastStatusCode = 0;
  Map<String, dynamic>? _lastStudent;

  // Today's log from server
  bool _loadingLog = true;
  int _presentCount = 0;
  int _lateCount = 0;
  int _totalCount = 0;
  List<Map<String, dynamic>> _records = [];

  @override
  void initState() {
    super.initState();
    _loadTodayLog();
  }

  @override
  void dispose() {
    _manualCtrl.dispose();
    _manualFocus.dispose();
    super.dispose();
  }

  String get _dateString =>
      '${_selectedDate.year.toString().padLeft(4, '0')}-${_selectedDate.month.toString().padLeft(2, '0')}-${_selectedDate.day.toString().padLeft(2, '0')}';

  AcademicClassModel? get _currentClass {
    for (final c in widget.classes) {
      if (c.id == _selectedClassId) return c;
    }
    return null;
  }

  Future<void> _loadTodayLog() async {
    setState(() => _loadingLog = true);
    final res = await TeacherApiService.getQrAttendanceToday(
      date: _dateString,
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
    );
    if (!mounted) return;
    setState(() {
      _loadingLog = false;
      if (res.success && res.data != null) {
        final stats = (res.data!['stats'] as Map<String, dynamic>?) ?? const {};
        _presentCount = (stats['present'] as num?)?.toInt() ?? 0;
        _lateCount = (stats['late'] as num?)?.toInt() ?? 0;
        _totalCount = (stats['total'] as num?)?.toInt() ?? 0;
        final rawList = res.data!['records'];
        _records = rawList is List
            ? rawList.whereType<Map<String, dynamic>>().toList()
            : <Map<String, dynamic>>[];
      }
    });
  }

  String _formatScanTimeWithSeconds(DateTime dt) {
    final hour12 = dt.hour % 12 == 0 ? 12 : dt.hour % 12;
    final hh = hour12.toString().padLeft(2, '0');
    final mm = dt.minute.toString().padLeft(2, '0');
    final ss = dt.second.toString().padLeft(2, '0');
    final ampm = dt.hour >= 12 ? 'PM' : 'AM';
    return '$hh:$mm:$ss $ampm';
  }

  Future<void> _processQrCode(String rawCode) async {
    final code = rawCode.trim();
    if (code.isEmpty || _scanningNow) return;
    final scannedAt = DateTime.now();
    final exactScanTime = _formatScanTimeWithSeconds(scannedAt);

    setState(() {
      _scanningNow = true;
      _cameraError = null;
    });

    final res = await TeacherApiService.scanQrAttendance(
      qrData: code,
      date: _dateString,
      scannedAt: scannedAt,
      scannedTime: exactScanTime,
      classId: _selectedClassId,
      sectionId: _selectedSectionId,
      statusOverride: _statusOverride,
    );

    if (!mounted) return;
    final serverTime = res.data?['time']?.toString() ?? '';
    setState(() {
      _scanningNow = false;
      _lastSuccess = res.success;
      _lastOfflineQueued = res.isOfflinePending;
      _lastDuplicate = res.data?['duplicate'] == true;
      _lastMessage = res.message;
      _lastDate = res.data?['date']?.toString() ?? _dateString;
      _lastTime = serverTime.contains(':') && serverTime.split(':').length >= 3
          ? serverTime
          : exactScanTime;
      _lastVerifiedBy = res.data?['verified_by']?.toString();
      _lastErrorCode = res.data?['error_code']?.toString();
      _lastAttendanceStatus = res.data?['attendance_status']?.toString();
      _lastStatusCode = res.statusCode;
      _lastStudent = res.data?['student'] is Map<String, dynamic>
          ? res.data!['student'] as Map<String, dynamic>
          : null;
    });

    if (res.success && !res.isOfflinePending) {
      _loadTodayLog();
      widget.onAttendanceRecorded?.call();
    }
  }

  Future<void> _submitManual() async {
    final code = _manualCtrl.text.trim();
    if (code.isEmpty) return;
    _manualCtrl.clear();
    await _processQrCode(code);
    if (mounted) {
      _manualFocus.requestFocus();
    }
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _selectedDate,
      firstDate: DateTime(2024),
      lastDate: DateTime(2030),
    );
    if (picked != null && picked != _selectedDate) {
      setState(() => _selectedDate = picked);
      _loadTodayLog();
    }
  }

  @override
  Widget build(BuildContext context) {
    final sections = _currentClass?.sections ?? const <SectionModel>[];

    return Scaffold(
      appBar: AppBar(
        title: const Text(
          'QR স্ক্যান হাজিরা',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
        ),
        actions: [
          TextButton.icon(
            onPressed: _pickDate,
            icon: const Icon(Icons.calendar_today_outlined, size: 16, color: Color(0xFF4F46E5)),
            label: Text(
              _dateString,
              style: const TextStyle(color: Color(0xFF4F46E5), fontWeight: FontWeight.bold),
            ),
          ),
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _loadTodayLog,
          ),
        ],
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 920),
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              // Stats Strip
              Row(
                children: [
                  Expanded(
                    child: _QrStatBox(
                      label: 'মোট উপস্থিত (P+L)',
                      value: '$_presentCount',
                      color: const Color(0xFF059669),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: _QrStatBox(
                      label: 'দেরিতে উপস্থিত (L)',
                      value: '$_lateCount',
                      color: Colors.orange,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: _QrStatBox(
                      label: 'মোট রেকর্ড',
                      value: '$_totalCount',
                      color: const Color(0xFF4F46E5),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 14),

              // Camera Scanner Card
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Row(
                        children: [
                          Container(
                            padding: const EdgeInsets.all(10),
                            decoration: BoxDecoration(
                              color: const Color(0xFFEEF2FF),
                              borderRadius: BorderRadius.circular(12),
                            ),
                            child: const Icon(
                              Icons.qr_code_scanner,
                              color: Color(0xFF4F46E5),
                              size: 24,
                            ),
                          ),
                          const SizedBox(width: 12),
                          const Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  'ক্যামেরা QR স্ক্যানার',
                                  style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                                ),
                                Text(
                                  'স্টুডেন্ট অ্যাপ QR, স্কুল আইডি কার্ড QR বা এডমিট কার্ড QR স্ক্যান করে রোল কল নিন',
                                  style: TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                                ),
                              ],
                            ),
                          ),
                          ElevatedButton.icon(
                            onPressed: () {
                              setState(() {
                                _cameraActive = !_cameraActive;
                                _cameraError = null;
                              });
                            },
                            style: ElevatedButton.styleFrom(
                              backgroundColor:
                                  _cameraActive ? const Color(0xFFE11D48) : const Color(0xFF4F46E5),
                              foregroundColor: Colors.white,
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(12),
                              ),
                            ),
                            icon: Icon(
                              _cameraActive ? Icons.videocam_off : Icons.camera_alt_outlined,
                              size: 18,
                            ),
                            label: Text(_cameraActive ? 'ক্যামেরা বন্ধ' : 'ক্যামেরা চালু'),
                          ),
                        ],
                      ),
                      const SizedBox(height: 12),

                      // Status Override Selector
                      SegmentedButton<String>(
                        segments: const [
                          ButtonSegment(value: 'auto', label: Text('স্বয়ংক্রিয়')),
                          ButtonSegment(value: 'present', label: Text('উপস্থিত (P)')),
                          ButtonSegment(value: 'late', label: Text('দেরি (P+L)')),
                        ],
                        selected: {_statusOverride},
                        onSelectionChanged: (set) => setState(() => _statusOverride = set.first),
                      ),
                      const SizedBox(height: 12),

                      if (_cameraActive) ...[
                        QrCameraView(
                          active: _cameraActive,
                          onCodeDetected: _processQrCode,
                          onCameraError: (msg) {
                            if (mounted) {
                              setState(() {
                                _cameraError = msg;
                                _cameraActive = false;
                              });
                            }
                          },
                        ),
                        const SizedBox(height: 12),
                      ],

                      if (_cameraError != null) ...[
                        Container(
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(
                            color: const Color(0xFFFEF2F2),
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: const Color(0xFFFECACA)),
                          ),
                          child: Text(
                            _cameraError!,
                            style: const TextStyle(fontSize: 12, color: Color(0xFF991B1B)),
                          ),
                        ),
                        const SizedBox(height: 12),
                      ],

                      // Manual / Hardware QR Scanner Input
                      Row(
                        children: [
                          Expanded(
                            child: TextField(
                              controller: _manualCtrl,
                              focusNode: _manualFocus,
                              onSubmitted: (_) => _submitManual(),
                              decoration: InputDecoration(
                                labelText: 'QR কোড / ভর্তি নম্বর / রোল নম্বর (ID বা Admit Card)',
                                prefixIcon: const Icon(Icons.qr_code_2, color: Color(0xFF4F46E5)),
                                filled: true,
                                fillColor: Colors.white,
                                border: OutlineInputBorder(
                                  borderRadius: BorderRadius.circular(12),
                                ),
                              ),
                            ),
                          ),
                          const SizedBox(width: 10),
                          SizedBox(
                            height: 52,
                            child: ElevatedButton(
                              onPressed: _scanningNow ? null : _submitManual,
                              style: ElevatedButton.styleFrom(
                                backgroundColor: const Color(0xFF059669),
                                foregroundColor: Colors.white,
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(12),
                                ),
                              ),
                              child: _scanningNow
                                  ? const SizedBox(
                                      width: 18,
                                      height: 18,
                                      child: CircularProgressIndicator(
                                        color: Colors.white,
                                        strokeWidth: 2,
                                      ),
                                    )
                                  : const Text(
                                      'হাজিরা নিন',
                                      style: TextStyle(fontWeight: FontWeight.bold),
                                    ),
                            ),
                          ),
                        ],
                      ),

                      if (widget.classes.isNotEmpty) ...[
                        const SizedBox(height: 10),
                        Row(
                          children: [
                            Expanded(
                              child: DropdownButtonFormField<int?>(
                                value: _selectedClassId,
                                isExpanded: true,
                                decoration: InputDecoration(
                                  labelText: 'শ্রেণি ফিল্টার (ঐচ্ছিক)',
                                  border:
                                      OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                  contentPadding:
                                      const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                ),
                                items: [
                                  const DropdownMenuItem<int?>(
                                      value: null, child: Text('সকল শ্রেণি')),
                                  ...widget.classes.map(
                                    (c) => DropdownMenuItem<int?>(value: c.id, child: Text(c.name)),
                                  ),
                                ],
                                onChanged: (v) {
                                  setState(() {
                                    _selectedClassId = v;
                                    _selectedSectionId = null;
                                  });
                                  _loadTodayLog();
                                },
                              ),
                            ),
                            if (sections.isNotEmpty) ...[
                              const SizedBox(width: 8),
                              Expanded(
                                child: DropdownButtonFormField<int?>(
                                  value: _selectedSectionId,
                                  isExpanded: true,
                                  decoration: InputDecoration(
                                    labelText: 'শাখা (ঐচ্ছিক)',
                                    border: OutlineInputBorder(
                                        borderRadius: BorderRadius.circular(10)),
                                    contentPadding:
                                        const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                  ),
                                  items: [
                                    const DropdownMenuItem<int?>(
                                        value: null, child: Text('সকল শাখা')),
                                    ...sections.map(
                                      (s) =>
                                          DropdownMenuItem<int?>(value: s.id, child: Text(s.name)),
                                    ),
                                  ],
                                  onChanged: (v) {
                                    setState(() => _selectedSectionId = v);
                                    _loadTodayLog();
                                  },
                                ),
                              ),
                            ],
                          ],
                        ),
                      ],
                    ],
                  ),
                ),
              ),

              // Instant Scan Feedback Banner
              if (_lastMessage != null) ...[
                const SizedBox(height: 12),
                _buildScanFeedbackBanner(),
              ],

              const SizedBox(height: 18),
              const Text(
                'আজকের স্ক্যানকৃত হাজিরা তালিকা',
                style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
              ),
              const SizedBox(height: 8),

              // Pending Offline QR Scans (will auto-sync & notify Student App when Wi-Fi/internet returns)
              ValueListenableBuilder<TeacherOfflineStatus>(
                valueListenable: OfflineSyncManager.status,
                builder: (context, _, _) {
                  final pendingQrScans = OfflineSyncManager.getOutbox()
                      .where((item) => item['entity_type'] == 'qr_attendance')
                      .toList();
                  if (pendingQrScans.isEmpty) return const SizedBox.shrink();
                  return Column(
                    children: pendingQrScans.map((item) {
                      final payload = item['payload'] is Map<String, dynamic>
                          ? item['payload'] as Map<String, dynamic>
                          : const <String, dynamic>{};
                      final qrText = (payload['qr_data'] ?? '').toString();
                      final scanTime = (payload['scanned_time'] ?? '').toString();
                      final scanDate = (payload['date'] ?? _dateString).toString();
                      return Card(
                        margin: const EdgeInsets.only(bottom: 8),
                        color: const Color(0xFFFFFBEB),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(14),
                          side: const BorderSide(color: Color(0xFFFDE68A)),
                        ),
                        child: ListTile(
                          leading: const CircleAvatar(
                            backgroundColor: Color(0xFFFEF3C7),
                            child: Icon(Icons.cloud_upload_outlined, color: Color(0xFFD97706), size: 20),
                          ),
                          title: Text(
                            qrText,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                          ),
                          subtitle: Text(
                            'তারিখ: $scanDate • সময়: $scanTime • নেট এলেই সিঙ্ক ও নোটিফিকেশন যাবে',
                            style: const TextStyle(fontSize: 11, color: Color(0xFF92400E)),
                          ),
                          trailing: Container(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                            decoration: BoxDecoration(
                              color: const Color(0xFFFEF3C7),
                              borderRadius: BorderRadius.circular(8),
                            ),
                            child: const Text(
                              'অফলাইন',
                              style: TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.bold,
                                color: Color(0xFFB45309),
                              ),
                            ),
                          ),
                        ),
                      );
                    }).toList(),
                  );
                },
              ),

              if (_loadingLog)
                const Padding(
                  padding: EdgeInsets.all(24),
                  child: Center(child: CircularProgressIndicator(color: Color(0xFF4F46E5))),
                )
              else if (_records.isEmpty)
                const Card(
                  child: Padding(
                    padding: EdgeInsets.all(18),
                    child: Text(
                      'এই তারিখে এখনো কোনো QR হাজিরা স্ক্যান করা হয়নি।',
                      style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
                    ),
                  ),
                )
              else
                ..._records.map((rec) {
                  final status = (rec['status'] ?? 'present').toString();
                  final isLate = status == 'late';
                  final isPresent = status == 'present' || isLate;
                  final badgeColor = isLate
                      ? Colors.orange
                      : isPresent
                          ? const Color(0xFF059669)
                          : Colors.red;

                  return Card(
                    margin: const EdgeInsets.only(bottom: 8),
                    child: ListTile(
                      leading: CircleAvatar(
                        backgroundColor: badgeColor.withValues(alpha: 0.12),
                        child: Text(
                          '#${rec['roll_number'] ?? ''}',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.bold,
                            color: badgeColor,
                          ),
                        ),
                      ),
                      title: Text(
                        (rec['name'] ?? '').toString(),
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                      ),
                      subtitle: Text(
                        '${rec['class_name'] ?? ''}${rec['section_name'] != null ? ' • ${rec['section_name']}' : ''}${rec['time'] != null && rec['time'].toString().isNotEmpty ? ' • ${rec['time']}' : ''}',
                        style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
                      ),
                      trailing: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                        decoration: BoxDecoration(
                          color: badgeColor.withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          isLate
                              ? 'উপস্থিত (দেরি)'
                              : isPresent
                                  ? 'উপস্থিত'
                                  : 'অনুপস্থিত',
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.bold,
                            color: badgeColor,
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
    );
  }
  Widget _buildScanFeedbackBanner() {
    final isSuccess = _lastSuccess == true;
    final isRateLimited = !isSuccess && _lastStatusCode == 429;
    final isSecurityAlert = !isSuccess &&
        !_lastOfflineQueued &&
        (_lastErrorCode == 'forged' ||
            _lastErrorCode == 'expired' ||
            _lastErrorCode == 'wrong_institution' ||
            isRateLimited);

    final bgColor = _lastOfflineQueued
        ? const Color(0xFFFFFBEB)
        : !isSuccess
            ? const Color(0xFFFEF2F2)
            : _lastDuplicate
                ? const Color(0xFFFFFBEB)
                : const Color(0xFFECFDF5);
    final borderColor = _lastOfflineQueued
        ? const Color(0xFFFCD34D)
        : !isSuccess
            ? const Color(0xFFFCA5A5)
            : _lastDuplicate
                ? const Color(0xFFFCD34D)
                : const Color(0xFF6EE7B7);
    final accentColor = _lastOfflineQueued
        ? const Color(0xFFD97706)
        : !isSuccess
            ? const Color(0xFFDC2626)
            : _lastDuplicate
                ? const Color(0xFFD97706)
                : const Color(0xFF059669);

    String? securityBadgeLabel;
    if (_lastOfflineQueued) {
      securityBadgeLabel = 'অফলাইন Pending Sync (সার্ভার যাচাই বাকি)';
    } else if (isRateLimited) {
      securityBadgeLabel = 'রেট লিমিট সুরক্ষা (HTTP 429)';
    } else if (_lastErrorCode == 'forged') {
      securityBadgeLabel = 'জালিয়াতি প্রতিরোধ (Invalid Signature)';
    } else if (_lastErrorCode == 'expired') {
      securityBadgeLabel = 'মেয়াদোত্তীর্ণ QR কোড';
    } else if (_lastErrorCode == 'wrong_institution') {
      securityBadgeLabel = 'ভিন্ন প্রতিষ্ঠানের QR কোড';
    }

    final studentName = _lastStudent?['name']?.toString() ?? '';
    final initials = studentName.isNotEmpty ? studentName.substring(0, 1).toUpperCase() : '#';
    final isLate = _lastAttendanceStatus == 'late';

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: bgColor,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: borderColor),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (isSuccess && _lastStudent != null)
                CircleAvatar(
                  radius: 20,
                  backgroundColor: accentColor.withValues(alpha: 0.16),
                  child: Text(
                    initials,
                    style: TextStyle(fontWeight: FontWeight.w800, color: accentColor),
                  ),
                )
              else
                Icon(
                  _lastOfflineQueued
                      ? Icons.cloud_upload_outlined
                      : isSecurityAlert
                          ? Icons.gpp_bad_outlined
                          : !isSuccess
                              ? Icons.error_outline
                              : _lastDuplicate
                                  ? Icons.info_outline
                                  : Icons.check_circle,
                  color: accentColor,
                  size: 28,
                ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (securityBadgeLabel != null)
                      Container(
                        margin: const EdgeInsets.only(bottom: 4),
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                        decoration: BoxDecoration(
                          color: const Color(0xFFFEE2E2),
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: Text(
                          securityBadgeLabel,
                          style: const TextStyle(
                            fontSize: 10,
                            fontWeight: FontWeight.w800,
                            color: Color(0xFF991B1B),
                          ),
                        ),
                      ),
                    Text(
                      _lastMessage!,
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                    ),
                    if (_lastStudent != null) ...[
                      const SizedBox(height: 4),
                      Text(
                        'নাম: $studentName • রোল #${_lastStudent!['roll_number'] ?? '-'}${_lastStudent!['admission_number'] != null ? ' • আইডি: ${_lastStudent!['admission_number']}' : ''}',
                        style: const TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w600,
                          color: Color(0xFF1E293B),
                        ),
                      ),
                      Text(
                        '${_lastStudent!['class_name'] ?? ''}${_lastStudent!['section_name'] != null ? ' (${_lastStudent!['section_name']})' : ''}${_lastDate != null && _lastDate!.isNotEmpty ? ' • তারিখ: $_lastDate' : ''}${_lastTime != null && _lastTime!.isNotEmpty ? ' • সময়: $_lastTime' : ''}',
                        style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                      ),
                    ],
                  ],
                ),
              ),
              if (isSuccess)
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                  decoration: BoxDecoration(
                    color: (isLate ? Colors.orange : const Color(0xFF059669)).withValues(alpha: 0.14),
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: Text(
                    isLate ? 'দেরিতে উপস্থিত' : 'উপস্থিত',
                    style: TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w800,
                      color: isLate ? Colors.orange.shade800 : const Color(0xFF065F46),
                    ),
                  ),
                ),
            ],
          ),
          if (isSuccess && _lastVerifiedBy == 'signed_qr')
            const Padding(
              padding: EdgeInsets.only(top: 8),
              child: Row(
                children: [
                  Icon(Icons.verified_user_outlined, size: 15, color: Color(0xFF059669)),
                  SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      'HMAC-SHA256 সুরক্ষিত QR যাচাইকৃত • স্টুডেন্ট অ্যাপে তারিখ ও সময় আপডেট হয়েছে',
                      style: TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w600,
                        color: Color(0xFF065F46),
                      ),
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _QrStatBox extends StatelessWidget {
  final String label;
  final String value;
  final Color color;

  const _QrStatBox({
    required this.label,
    required this.value,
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
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            value,
            style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: color),
          ),
          const SizedBox(height: 2),
          Text(
            label,
            style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
          ),
        ],
      ),
    );
  }
}
