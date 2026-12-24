import 'package:flutter/material.dart';
import '../localization/app_localizations.dart';
import '../services/api_service.dart';

class AddChildScreen extends StatefulWidget {
  const AddChildScreen({super.key});

  @override
  State<AddChildScreen> createState() => _AddChildScreenState();
}

class _AddChildScreenState extends State<AddChildScreen> {
  int _currentStep = 1;
  final _studentIdController = TextEditingController();
  final _otpController = TextEditingController();

  bool _isLoading = false;
  String? _errorMessage;
  Map<String, dynamic>? _previewData;
  String _selectedRelationship = 'father';

  @override
  void dispose() {
    _studentIdController.dispose();
    _otpController.dispose();
    super.dispose();
  }

  // Step 2: Lookup Student & Institution Info (real server lookup only)
  Future<void> _lookupStudent() async {
    if (_isLoading) return;
    final q = _studentIdController.text.trim();
    if (q.isEmpty) {
      setState(() {
        _errorMessage = AppLanguage.isBangla
            ? 'দয়া করে শিক্ষার্থীর সঠিক Admission Number লিখুন।'
            : 'Please enter the Student Admission Number.';
      });
      return;
    }

    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });
    final data = await ApiService.lookupStudent(q);
    if (!mounted) return;
    setState(() {
      _isLoading = false;
      if (data != null) {
        _previewData = data;
        _currentStep = 2; // Move to preview & relationship step
      } else {
        _errorMessage = ApiService.lastGuardianError ??
            (AppLanguage.isBangla
                ? 'প্রদত্ত Admission Number দিয়ে কোনো শিক্ষার্থী পাওয়া যায়নি।'
                : 'Student ID not found. Please verify and try again.');
      }
    });
  }

  // Step 4: Request Link & Send Server-Generated OTP (strictly verifies API response)
  Future<void> _sendOtp() async {
    if (_isLoading || _previewData == null) return;
    const validRelationships = {'father', 'mother', 'guardian'};
    if (!validRelationships.contains(_selectedRelationship)) {
      setState(() {
        _errorMessage = AppLanguage.isBangla
            ? 'সঠিক সম্পর্ক নির্বাচন করুন (Father, Mother অথবা Guardian)।'
            : 'Please select a valid relationship (Father, Mother, or Guardian).';
      });
      return;
    }

    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });
    final sent = await ApiService.requestLink(
      int.tryParse(_previewData!['id'].toString()) ?? 0,
      _selectedRelationship,
    );
    if (!mounted) return;
    setState(() {
      _isLoading = false;
      if (sent) {
        _otpController.clear();
        _currentStep = 3; // Move to OTP step only on real server success
      } else {
        _errorMessage = ApiService.lastGuardianError ??
            (AppLanguage.isBangla
                ? 'ওটিপি (OTP) পাঠানো ব্যর্থ হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।'
                : 'Failed to send OTP request. Please try again.');
      }
    });
  }

  // Step 5: Strictly Verify Server OTP & Add Child to Account
  Future<void> _verifyOtpAndConnect() async {
    if (_isLoading || _previewData == null) return;
    final otp = _otpController.text.trim();
    if (!RegExp(r'^\d{6}$').hasMatch(otp)) {
      setState(() {
        _errorMessage = AppLanguage.isBangla
            ? 'অনুগ্রহ করে ৬ ডিজিটের সঠিক ওটিপি (OTP) কোড লিখুন।'
            : 'Please enter a valid 6-digit OTP code.';
      });
      return;
    }

    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });
    final success = await ApiService.verifyOtp(
      int.tryParse(_previewData!['id'].toString()) ?? 0,
      otp,
      _previewData!,
      _selectedRelationship,
    );
    if (!mounted) return;
    setState(() => _isLoading = false);

    if (success) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AppStrings.tr('child_added_success')),
          backgroundColor: const Color(0xFF059669),
        ),
      );
      Navigator.pop(context, true); // Return to home and reload from server
    } else {
      setState(() {
        _errorMessage = ApiService.lastGuardianError ??
            (AppLanguage.isBangla
                ? 'প্রদত্ত ওটিপি (OTP) কোডটি সঠিক নয়। আবার চেষ্টা করুন।'
                : 'Invalid OTP code. Please verify and try again.');
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: AppLanguage.current,
      builder: (context, lang, _) {
        return Scaffold(
          appBar: AppBar(
            title: Text(
              AppStrings.tr('add_child_title'),
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
            ),
          ),
          body: SingleChildScrollView(
            padding: const EdgeInsets.all(20.0),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // Step Progress Indicator
                _buildProgressIndicator(),
                const SizedBox(height: 16),

                if (_errorMessage != null) ...[
                  Container(
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: const Color(0xFFFEE2E2),
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: const Color(0xFFFCA5A5)),
                    ),
                    child: Row(
                      children: [
                        const Icon(Icons.error_outline, color: Color(0xFFDC2626), size: 20),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Text(
                            _errorMessage!,
                            style: const TextStyle(color: Color(0xFF991B1B), fontSize: 12.5),
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 16),
                ],

                // Step 1: Write Student ID
                if (_currentStep == 1) _buildStep1(),

                // Step 2 & 3: Preview Institution & Select Relationship
                if (_currentStep == 2) _buildStep2(),

                // Step 4 & 5: OTP Verification & Approval
                if (_currentStep == 3) _buildStep3(),
              ],
            ),
          ),
        );
      },
    );
  }

  Widget _buildProgressIndicator() {
    return Row(
      children: [
        _buildStepDot(1, 'ID'),
        Expanded(child: Container(height: 2, color: _currentStep >= 2 ? const Color(0xFF2563EB) : const Color(0xFFE2E8F0))),
        _buildStepDot(2, 'Preview'),
        Expanded(child: Container(height: 2, color: _currentStep >= 3 ? const Color(0xFF2563EB) : const Color(0xFFE2E8F0))),
        _buildStepDot(3, 'OTP'),
      ],
    );
  }

  Widget _buildStepDot(int step, String label) {
    final isActive = _currentStep >= step;
    return Column(
      children: [
        CircleAvatar(
          radius: 14,
          backgroundColor: isActive ? const Color(0xFF2563EB) : const Color(0xFFE2E8F0),
          child: Text(
            '$step',
            style: TextStyle(color: isActive ? Colors.white : const Color(0xFF64748B), fontSize: 11, fontWeight: FontWeight.bold),
          ),
        ),
        const SizedBox(height: 4),
        Text(label, style: TextStyle(fontSize: 10, color: isActive ? const Color(0xFF2563EB) : const Color(0xFF94A3B8), fontWeight: FontWeight.w600)),
      ],
    );
  }

  Widget _buildStep1() {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              AppStrings.tr('add_child_step1'),
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
            ),
            const SizedBox(height: 6),
            Text(
              AppStrings.tr('add_child_step1_desc'),
              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
            ),
            const SizedBox(height: 20),

            TextField(
              controller: _studentIdController,
              decoration: InputDecoration(
                labelText: AppStrings.tr('enter_student_id'),
                prefixIcon: const Icon(Icons.badge_outlined),
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)),
                hintText: AppLanguage.isBangla
                    ? 'স্কুলের দেওয়া Admission Number লিখুন'
                    : 'Enter official Admission Number',
              ),
            ),
            const SizedBox(height: 24),

            ElevatedButton(
              onPressed: _isLoading ? null : _lookupStudent,
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFF2563EB),
                foregroundColor: Colors.white,
                padding: const EdgeInsets.symmetric(vertical: 14),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
              ),
              child: _isLoading
                  ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                  : Text(AppStrings.tr('lookup_button'), style: const TextStyle(fontWeight: FontWeight.bold)),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildStep2() {
    final st = _previewData!;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // Institution & Student Preview Card (Step 3)
        Card(
          child: Padding(
            padding: const EdgeInsets.all(18),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      AppStrings.tr('add_child_step2'),
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                      decoration: BoxDecoration(
                        color: const Color(0xFFECFDF5),
                        borderRadius: BorderRadius.circular(6),
                      ),
                      child: const Text('Found', style: TextStyle(color: Color(0xFF059669), fontSize: 10, fontWeight: FontWeight.bold)),
                    ),
                  ],
                ),
                const SizedBox(height: 14),

                _buildPreviewRow(AppStrings.tr('attr_institution'), st['institution_name']),
                _buildPreviewRow('Type', (st['institution_type'] as String).toUpperCase()),
                _buildPreviewRow(AppStrings.tr('attr_name'), st['name']),
                _buildPreviewRow(AppStrings.tr('attr_class_semester'), '${st['class_name']} • ${st['section_name']}'),
                _buildPreviewRow(AppStrings.tr('roll'), '#${st['roll_number']}'),
                _buildPreviewRow('Registered Phone', st['masked_guardian_phone']),
              ],
            ),
          ),
        ),
        const SizedBox(height: 16),

        // Select Relationship Card (Step 4)
        Card(
          child: Padding(
            padding: const EdgeInsets.all(18),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  AppStrings.tr('add_child_step3'),
                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                ),
                const SizedBox(height: 6),
                Text(
                  AppStrings.tr('relationship_prompt'),
                  style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                ),
                const SizedBox(height: 14),

                DropdownButtonFormField<String>(
                  value: _selectedRelationship,
                  decoration: InputDecoration(
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                    contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                  ),
                  items: [
                    DropdownMenuItem(value: 'father', child: Text(AppStrings.tr('father'))),
                    DropdownMenuItem(value: 'mother', child: Text(AppStrings.tr('mother'))),
                    DropdownMenuItem(value: 'guardian', child: Text(AppStrings.tr('legal_guardian'))),
                  ],
                  onChanged: (val) => setState(() => _selectedRelationship = val!),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 20),

        Row(
          children: [
            Expanded(
              child: OutlinedButton(
                onPressed: () => setState(() => _currentStep = 1),
                style: OutlinedButton.styleFrom(
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                ),
                child: Text(AppStrings.tr('back')),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: ElevatedButton(
                onPressed: _isLoading ? null : _sendOtp,
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFF2563EB),
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                ),
                child: _isLoading
                    ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                    : Text(AppStrings.tr('next'), style: const TextStyle(fontWeight: FontWeight.bold)),
              ),
            ),
          ],
        ),
      ],
    );
  }

  Widget _buildStep3() {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              AppStrings.tr('add_child_step4'),
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
            ),
            const SizedBox(height: 6),
            Text(
              '${AppStrings.tr('otp_desc')} ${_previewData?['masked_guardian_phone']}',
              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
            ),
            const SizedBox(height: 20),

            TextField(
              controller: _otpController,
              keyboardType: TextInputType.number,
              maxLength: 6,
              textAlign: TextAlign.center,
              style: const TextStyle(fontSize: 22, letterSpacing: 8, fontWeight: FontWeight.bold),
              decoration: InputDecoration(
                labelText: AppStrings.tr('enter_otp'),
                hintText: '••••••',
                counterText: '',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)),
              ),
            ),
            const SizedBox(height: 24),

            ElevatedButton(
              onPressed: _isLoading ? null : _verifyOtpAndConnect,
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFF059669),
                foregroundColor: Colors.white,
                padding: const EdgeInsets.symmetric(vertical: 14),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
              ),
              child: _isLoading
                  ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                  : Text(AppStrings.tr('verify_and_link'), style: const TextStyle(fontWeight: FontWeight.bold)),
            ),
            const SizedBox(height: 10),
            TextButton(
              onPressed: () => setState(() => _currentStep = 2),
              child: Text(AppStrings.tr('back')),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildPreviewRow(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 110,
            child: Text(label, style: const TextStyle(fontSize: 12, color: Color(0xFF64748B))),
          ),
          Expanded(
            child: Text(value, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFF0F172A))),
          ),
        ],
      ),
    );
  }
}
