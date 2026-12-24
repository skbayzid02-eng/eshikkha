import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../localization/teacher_language.dart';
import '../services/complaint_file_picker.dart';
import '../services/teacher_api_service.dart';

class TeacherComplaintScreen extends StatefulWidget {
  const TeacherComplaintScreen({super.key});

  @override
  State<TeacherComplaintScreen> createState() => _TeacherComplaintScreenState();
}

class _TeacherComplaintScreenState extends State<TeacherComplaintScreen> {
  static const String supportPhone = '01405242920';
  static const String supportEmail = 'skbayzid02@gmail.com';

  final _formKey = GlobalKey<FormState>();
  final _subjectCtrl = TextEditingController();
  final _descriptionCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();

  String _problemArea = 'শিক্ষক অ্যাপ সমস্যা';
  String _category = 'app_issue';
  String _priority = 'medium';

  final List<PickedComplaintFile> _pickedFiles = [];
  List<Map<String, dynamic>> _complaints = [];
  bool _loading = true;
  bool _submitting = false;

  static const List<String> _problemAreas = [
    'শিক্ষক অ্যাপ সমস্যা',
    'হাজিরা ও QR স্ক্যানিং',
    'শিক্ষার্থী ফি কালেকশন',
    'মার্ক এন্ট্রি ও রেজাল্ট',
    'হোমওয়ার্ক ও ক্লাস রুটিন',
    'নোটিশ ও মেসেজিং',
    'লগইন / অ্যাকাউন্ট সমস্যা',
    'অন্যান্য সমস্যা',
  ];

  static const Map<String, String> _categories = {
    'app_issue': 'অ্যাপ সমস্যা',
    'technical': 'টেকনিক্যাল সমস্যা',
    'attendance': 'হাজিরা সংক্রান্ত',
    'academic': 'একাডেমিক / রেজাল্ট',
    'billing': 'ফি / পেমেন্ট সংক্রান্ত',
    'account_access': 'অ্যাকাউন্ট / লগইন',
    'general': 'সাধারণ অভিযোগ',
  };

  @override
  void initState() {
    super.initState();
    _phoneCtrl.text = TeacherApiService.currentTeacher?.phone ?? '';
    _loadComplaints();
  }

  @override
  void dispose() {
    _subjectCtrl.dispose();
    _descriptionCtrl.dispose();
    _phoneCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadComplaints() async {
    setState(() => _loading = true);
    final res = await TeacherApiService.getComplaints();
    if (!mounted) return;
    setState(() {
      _loading = false;
      if (res.success && res.data != null) {
        _complaints = res.data!;
      }
    });
  }

  Future<void> _copyText(String label, String value) async {
    await Clipboard.setData(ClipboardData(text: value));
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text('$label কপি হয়েছে: $value'),
        backgroundColor: const Color(0xFF059669),
      ),
    );
  }

  int get _totalPickedBytes =>
      _pickedFiles.fold<int>(0, (sum, item) => sum + item.sizeBytes);

  Future<void> _pickMedia() async {
    if (_pickedFiles.length >= kMaxComplaintAttachments) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('সর্বোচ্চ ৫টি ছবি/PDF/ভিডিও ফাইল যুক্ত করা যাবে।')),
      );
      return;
    }

    try {
      final picked = await pickComplaintFileFromDevice();
      if (picked == null || !mounted) return;

      if (picked.sizeBytes > kMaxComplaintFileBytes) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            backgroundColor: Color(0xFFDC2626),
            content: Text('প্রতিটি ফাইলের আকার সর্বোচ্চ ১০ মেগাবাইট (10 MB) হতে পারবে।'),
          ),
        );
        return;
      }

      if (_totalPickedBytes + picked.sizeBytes > kMaxTotalComplaintBytes) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            backgroundColor: Color(0xFFDC2626),
            content: Text('সব ফাইল মিলিয়ে মোট আকার সর্বোচ্চ ২০ মেগাবাইট (20 MB) হতে পারবে।'),
          ),
        );
        return;
      }

      setState(() => _pickedFiles.add(picked));
    } on PlatformException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: const Color(0xFFDC2626),
          content: Text(e.message ?? 'ফাইল নির্বাচন করা যায়নি।'),
        ),
      );
    } on FormatException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: const Color(0xFFDC2626),
          content: Text(e.message),
        ),
      );
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          backgroundColor: Color(0xFFDC2626),
          content: Text('ফাইল নির্বাচন করতে সমস্যা হয়েছে।'),
        ),
      );
    }
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() => _submitting = true);

    final res = await TeacherApiService.submitComplaint(
      subject: _subjectCtrl.text,
      description: _descriptionCtrl.text,
      problemArea: _problemArea,
      category: _category,
      priority: _priority,
      phone: _phoneCtrl.text,
      attachmentsBase64: _pickedFiles.map((f) => f.toUploadJson()).toList(),
    );

    if (!mounted) return;
    setState(() => _submitting = false);

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(res.message),
        backgroundColor: res.success ? const Color(0xFF059669) : const Color(0xFFE11D48),
      ),
    );

    if (res.success) {
      _subjectCtrl.clear();
      _descriptionCtrl.clear();
      setState(() => _pickedFiles.clear());
      await _loadComplaints();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(
          TeacherLanguage.t('Complaint & Support Box', 'অভিযোগ ও সাপোর্ট বক্স'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
        ),
        backgroundColor: const Color(0xFF0F172A),
        foregroundColor: Colors.white,
        actions: [
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _loadComplaints,
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _loadComplaints,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            // Direct Support Contact Card
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  colors: [Color(0xFF0F172A), Color(0xFF064E3B)],
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                ),
                borderRadius: BorderRadius.circular(18),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Row(
                    children: [
                      Icon(Icons.support_agent_rounded, color: Color(0xFF34D399), size: 22),
                      SizedBox(width: 8),
                      Text(
                        'সুপার অ্যাডমিন সাপোর্ট ও অভিযোগ বক্স',
                        style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 15),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  const Text(
                    'যেকোনো সমস্যা বিস্তারিত লিখে ছবি বা ভিডিওসহ পাঠান — সরাসরি সুপার অ্যাডমিন প্যানেলে যুক্ত হয়ে সমাধান পাবেন।',
                    style: TextStyle(color: Color(0xFFCBD5E1), fontSize: 12),
                  ),
                  const SizedBox(height: 12),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      ActionChip(
                        avatar: const Icon(Icons.phone, size: 16, color: Color(0xFF059669)),
                        label: const Text(supportPhone, style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                        backgroundColor: Colors.white,
                        onPressed: () => _copyText('হেল্পলাইন নম্বর', supportPhone),
                      ),
                      ActionChip(
                        avatar: const Icon(Icons.email_outlined, size: 16, color: Color(0xFF0284C7)),
                        label: const Text(supportEmail, style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                        backgroundColor: Colors.white,
                        onPressed: () => _copyText('সাপোর্ট ইমেইল', supportEmail),
                      ),
                    ],
                  ),
                ],
              ),
            ),

            const SizedBox(height: 16),

            // New Complaint Form
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(18),
                border: Border.all(color: const Color(0xFFE2E8F0)),
              ),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'নতুন অভিযোগ পাঠান',
                      style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16, color: Color(0xFF0F172A)),
                    ),
                    const SizedBox(height: 12),
                    DropdownButtonFormField<String>(
                      value: _problemArea,
                      decoration: const InputDecoration(
                        labelText: 'কোথায় সমস্যা হচ্ছে?',
                        border: OutlineInputBorder(),
                        isDense: true,
                      ),
                      items: _problemAreas
                          .map((a) => DropdownMenuItem(value: a, child: Text(a, style: const TextStyle(fontSize: 13))))
                          .toList(),
                      onChanged: (v) => setState(() => _problemArea = v ?? _problemAreas.first),
                    ),
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Expanded(
                          child: DropdownButtonFormField<String>(
                            value: _category,
                            decoration: const InputDecoration(
                              labelText: 'ক্যাটাগরি',
                              border: OutlineInputBorder(),
                              isDense: true,
                            ),
                            items: _categories.entries
                                .map((e) => DropdownMenuItem(value: e.key, child: Text(e.value, style: const TextStyle(fontSize: 12))))
                                .toList(),
                            onChanged: (v) => setState(() => _category = v ?? 'app_issue'),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: DropdownButtonFormField<String>(
                            value: _priority,
                            decoration: const InputDecoration(
                              labelText: 'অগ্রাধিকার',
                              border: OutlineInputBorder(),
                              isDense: true,
                            ),
                            items: const [
                              DropdownMenuItem(value: 'low', child: Text('নিম্ন')),
                              DropdownMenuItem(value: 'medium', child: Text('মধ্যম')),
                              DropdownMenuItem(value: 'high', child: Text('উচ্চ')),
                              DropdownMenuItem(value: 'urgent', child: Text('জরুরি')),
                            ],
                            onChanged: (v) => setState(() => _priority = v ?? 'medium'),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _subjectCtrl,
                      decoration: const InputDecoration(
                        labelText: 'অভিযোগের বিষয় *',
                        hintText: 'যেমন: হাজিরা সেভ হচ্ছে না',
                        border: OutlineInputBorder(),
                        isDense: true,
                      ),
                      validator: (v) => (v == null || v.trim().isEmpty) ? 'বিষয় লিখুন' : null,
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _descriptionCtrl,
                      maxLines: 4,
                      decoration: const InputDecoration(
                        labelText: 'সমস্যার বিস্তারিত বিবরণ *',
                        hintText: 'কোথায় কী সমস্যা হচ্ছে তা বিস্তারিত লিখুন...',
                        border: OutlineInputBorder(),
                      ),
                      validator: (v) => (v == null || v.trim().isEmpty) ? 'বিস্তারিত বিবরণ লিখুন' : null,
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _phoneCtrl,
                      keyboardType: TextInputType.phone,
                      decoration: const InputDecoration(
                        labelText: 'আপনার মোবাইল নম্বর',
                        hintText: '01XXXXXXXXX',
                        border: OutlineInputBorder(),
                        isDense: true,
                      ),
                    ),
                    const SizedBox(height: 12),
                    OutlinedButton.icon(
                      onPressed: _pickMedia,
                      icon: const Icon(Icons.attach_file_rounded, size: 18),
                      label: const Text('ছবি / ভিডিও / ফাইল যুক্ত করুন (সর্বোচ্চ ৫টি)'),
                      style: OutlinedButton.styleFrom(
                        minimumSize: const Size(double.infinity, 44),
                        foregroundColor: const Color(0xFF059669),
                        side: const BorderSide(color: Color(0xFF059669)),
                      ),
                    ),
                    if (_pickedFiles.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 6,
                        runSpacing: 6,
                        children: _pickedFiles.asMap().entries.map((entry) {
                          final idx = entry.key;
                          final f = entry.value;
                          return Chip(
                            avatar: Icon(
                              f.isVideo ? Icons.videocam : (f.isImage ? Icons.image : Icons.insert_drive_file),
                              size: 16,
                              color: const Color(0xFF059669),
                            ),
                            label: Text(f.name, style: const TextStyle(fontSize: 11)),
                            onDeleted: () => setState(() => _pickedFiles.removeAt(idx)),
                          );
                        }).toList(),
                      ),
                    ],
                    const SizedBox(height: 14),
                    SizedBox(
                      width: double.infinity,
                      height: 46,
                      child: FilledButton.icon(
                        onPressed: _submitting ? null : _submit,
                        icon: _submitting
                            ? const SizedBox(
                                width: 16,
                                height: 16,
                                child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                              )
                            : const Icon(Icons.send_rounded, size: 18),
                        label: Text(_submitting ? 'পাঠানো হচ্ছে...' : 'সুপার অ্যাডমিন বক্সে পাঠান'),
                        style: FilledButton.styleFrom(backgroundColor: const Color(0xFFE11D48)),
                      ),
                    ),
                  ],
                ),
              ),
            ),

            const SizedBox(height: 18),
            Text(
              'আমার দাখিলকৃত অভিযোগসমূহ (${_complaints.length})',
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Color(0xFF0F172A)),
            ),
            const SizedBox(height: 10),

            if (_loading)
              const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator()))
            else if (_complaints.isEmpty)
              Container(
                padding: const EdgeInsets.all(24),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(color: const Color(0xFFE2E8F0)),
                ),
                child: const Center(
                  child: Text('এখনো কোনো অভিযোগ দাখিল করা হয়নি।', style: TextStyle(color: Color(0xFF64748B))),
                ),
              )
            else
              ..._complaints.map((cmp) {
                final status = (cmp['status'] ?? 'open').toString();
                final statusLabel = (cmp['status_label'] ?? status).toString();
                final resolution = (cmp['resolution_summary'] ?? cmp['admin_reply'] ?? '').toString();
                final attachments = (cmp['attachments'] as List?) ?? [];
                final isResolved = status == 'resolved' || status == 'closed';

                return Container(
                  margin: const EdgeInsets.only(bottom: 12),
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(16),
                    border: Border.all(color: const Color(0xFFE2E8F0)),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                            decoration: BoxDecoration(
                              color: const Color(0xFFF1F5F9),
                              borderRadius: BorderRadius.circular(8),
                            ),
                            child: Text(
                              (cmp['ticket_no'] ?? '').toString(),
                              style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                            ),
                          ),
                          const SizedBox(width: 8),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                            decoration: BoxDecoration(
                              color: isResolved ? const Color(0xFFD1FAE5) : const Color(0xFFFFE4E6),
                              borderRadius: BorderRadius.circular(8),
                            ),
                            child: Text(
                              statusLabel,
                              style: TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.bold,
                                color: isResolved ? const Color(0xFF065F46) : const Color(0xFF9F1239),
                              ),
                            ),
                          ),
                          if (attachments.isNotEmpty) ...[
                            const Spacer(),
                            Text(
                              '📎 ${attachments.length} ফাইল',
                              style: const TextStyle(fontSize: 11, color: Color(0xFF059669), fontWeight: FontWeight.bold),
                            ),
                          ],
                        ],
                      ),
                      const SizedBox(height: 8),
                      Text(
                        (cmp['subject'] ?? '').toString(),
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        (cmp['description'] ?? '').toString(),
                        style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                      ),
                      if (resolution.isNotEmpty) ...[
                        const SizedBox(height: 10),
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(
                            color: const Color(0xFFECFDF5),
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: const Color(0xFFA7F3D0)),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text(
                                'সুপার অ্যাডমিনের সমাধান:',
                                style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Color(0xFF065F46)),
                              ),
                              const SizedBox(height: 3),
                              Text(resolution, style: const TextStyle(fontSize: 12, color: Color(0xFF064E3B))),
                            ],
                          ),
                        ),
                      ],
                    ],
                  ),
                );
              }),
          ],
        ),
      ),
    );
  }
}
