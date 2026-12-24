import 'package:flutter/material.dart';
import '../localization/app_localizations.dart';
import '../services/api_service.dart';
import 'student_dashboard_screen.dart';
import 'student_login_screen.dart';

class StudentRegisterScreen extends StatefulWidget {
  const StudentRegisterScreen({super.key});

  @override
  State<StudentRegisterScreen> createState() => _StudentRegisterScreenState();
}

class _StudentRegisterScreenState extends State<StudentRegisterScreen> {
  final _nameController = TextEditingController();
  final _emailController = TextEditingController();
  final _institutionController = TextEditingController();
  final _schoolCodeController = TextEditingController();
  final _rollController = TextEditingController();
  final _passwordController = TextEditingController();
  final _confirmPasswordController = TextEditingController();

  String? _selectedClass;
  String? _selectedGroup;
  bool _obscurePassword = true;
  bool _obscureConfirmPassword = true;
  bool _isLoading = false;
  String? _errorMessage;

  bool _needsGroupSelection(String? cls) {
    if (cls == null) return false;
    final lower = cls.toLowerCase();
    return lower.contains('class 9') ||
        lower.contains('class 10') ||
        lower.contains('class 11') ||
        lower.contains('class 12') ||
        lower.contains('hsc') ||
        lower.contains('ssc') ||
        cls.contains('নবম') ||
        cls.contains('দশম') ||
        cls.contains('একাদশ') ||
        cls.contains('দ্বাদশ');
  }

  @override
  void dispose() {
    _nameController.dispose();
    _emailController.dispose();
    _institutionController.dispose();
    _schoolCodeController.dispose();
    _rollController.dispose();
    _passwordController.dispose();
    _confirmPasswordController.dispose();
    super.dispose();
  }

  Future<void> _handleRegister() async {
    if (_isLoading) return;

    final name = _nameController.text.trim();
    final email = _emailController.text.trim();
    final institutionName = _institutionController.text.trim();
    final schoolCode = _schoolCodeController.text.trim();
    final roll = _rollController.text.trim();
    final password = _passwordController.text;
    final confirmPassword = _confirmPasswordController.text;

    if (name.isEmpty || email.isEmpty || institutionName.isEmpty || roll.isEmpty || password.isEmpty) {
      setState(() {
        _errorMessage = AppLanguage.isBangla
            ? 'দয়া করে নাম, ইমেইল, স্কুলের নাম, রোল ও পাসওয়ার্ড পূরণ করুন।'
            : 'Please fill in name, email, school name, roll number, and password.';
      });
      return;
    }

    if (schoolCode.isNotEmpty && !RegExp(r'^[A-Za-z0-9\-_]{3,40}$').hasMatch(schoolCode)) {
      setState(() {
        _errorMessage = AppLanguage.isBangla
            ? 'সঠিক স্কুল কোড বা EIIN নম্বর লিখুন (যেমন: DRMC-101 বা 108210)।'
            : 'Please enter a valid School Code or EIIN (e.g. DRMC-101 or 108210).';
      });
      return;
    }

    if (_selectedClass == null || _selectedClass!.isEmpty) {
      setState(() {
        _errorMessage = AppLanguage.isBangla
            ? 'দয়া করে আপনার শ্রেণি নির্বাচন করুন।'
            : 'Please select your class.';
      });
      return;
    }

    if (_needsGroupSelection(_selectedClass) && (_selectedGroup == null || _selectedGroup!.isEmpty)) {
      setState(() {
        _errorMessage = AppLanguage.isBangla
            ? 'দয়া করে আপনার বিভাগ (বিজ্ঞান / মানবিক / ব্যবসায় শিক্ষা) নির্বাচন করুন।'
            : 'Please select your group (Science / Humanities / Business Studies).';
      });
      return;
    }

    if (!email.contains('@')) {
      setState(() {
        _errorMessage = AppLanguage.isBangla
            ? 'স্কুলের দেওয়া সঠিক ইমেইল ঠিকানা প্রদান করুন।'
            : 'Please enter a valid school-registered email address.';
      });
      return;
    }

    if (password.length < 6) {
      setState(() {
        _errorMessage = AppLanguage.isBangla
            ? 'পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে।'
            : 'Password must be at least 6 characters.';
      });
      return;
    }

    if (password != confirmPassword) {
      setState(() {
        _errorMessage = AppLanguage.isBangla
            ? 'পাসওয়ার্ড দুটি মেলেনি। আবার যাচাই করুন।'
            : 'Passwords do not match. Please verify.';
      });
      return;
    }

    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    final result = await ApiService.studentRegister(
      name: name,
      email: email,
      password: password,
      confirmPassword: confirmPassword,
      rollNumber: roll,
      className: _selectedClass!,
      group: _selectedGroup,
      institutionName: institutionName,
      schoolCode: schoolCode.isNotEmpty ? schoolCode : null,
    );

    if (!mounted) return;

    if (result['success'] == true && ApiService.currentStudentId > 0) {
      Navigator.pushAndRemoveUntil(
        context,
        MaterialPageRoute(
          builder: (_) => StudentDashboardScreen(studentId: ApiService.currentStudentId),
        ),
        (route) => false,
      );
    } else {
      setState(() {
        _isLoading = false;
        _errorMessage = result['message']?.toString() ??
            (AppLanguage.isBangla
                ? 'রেজিস্ট্রেশন ব্যর্থ হয়েছে। স্কুলের দেওয়া সঠিক ইমেইল ব্যবহার করুন।'
                : 'Activation failed. Please use your school-registered email.');
      });
    }
  }

  Widget _fieldLabel(String number, String label) {
    return Row(
      children: [
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
          decoration: BoxDecoration(
            color: const Color(0xFFEFF6FF),
            borderRadius: BorderRadius.circular(6),
          ),
          child: Text(
            number,
            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 11, color: Color(0xFF2563EB)),
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: Text(
            label,
            style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: Color(0xFF1E293B)),
          ),
        ),
      ],
    );
  }

  InputDecoration _inputDecoration({
    required String hint,
    required IconData icon,
    Color iconColor = const Color(0xFF475569),
    Widget? suffixIcon,
  }) {
    return InputDecoration(
      hintText: hint,
      prefixIcon: Icon(icon, size: 20, color: iconColor),
      suffixIcon: suffixIcon,
      filled: true,
      fillColor: const Color(0xFFF8FAFC),
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: AppLanguage.current,
      builder: (context, lang, _) {
        return Scaffold(
          backgroundColor: const Color(0xFFF8FAFC),
          appBar: AppBar(
            backgroundColor: Colors.transparent,
            elevation: 0,
            leading: IconButton(
              icon: const Icon(Icons.arrow_back_rounded, color: Color(0xFF0F172A)),
              onPressed: () {
                if (Navigator.canPop(context)) {
                  Navigator.pop(context);
                } else {
                  Navigator.pushReplacement(
                    context,
                    MaterialPageRoute(builder: (_) => const StudentLoginScreen()),
                  );
                }
              },
            ),
            actions: [
              TextButton.icon(
                onPressed: () {
                  AppLanguage.changeLanguage(AppLanguage.isBangla ? 'en' : 'bn');
                },
                icon: const Icon(Icons.language, size: 16, color: Color(0xFF5B4DF6)),
                label: Text(
                  AppLanguage.isBangla ? 'English' : 'বাংলা',
                  style: const TextStyle(fontWeight: FontWeight.bold, color: Color(0xFF5B4DF6)),
                ),
              ),
              const SizedBox(width: 8),
            ],
          ),
          body: SafeArea(
            child: Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 8),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 460),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        AppStrings.tr('student_register_title'),
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                          fontSize: 22,
                          fontWeight: FontWeight.w800,
                          color: Color(0xFF0F172A),
                        ),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        AppLanguage.isBangla
                            ? 'স্কুলের অ্যাডমিন প্যানেলে দেওয়া Gmail দিয়ে অ্যাপ অ্যাক্টিভ করুন — আপনার সব তথ্য অটোমেটিক প্রোফাইলে চলে আসবে'
                            : 'Activate with your school-registered Gmail — all your profile details will load automatically',
                        textAlign: TextAlign.center,
                        style: const TextStyle(fontSize: 12.5, color: Color(0xFF64748B)),
                      ),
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
                        const SizedBox(height: 14),
                      ],

                      Container(
                        padding: const EdgeInsets.all(20),
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(24),
                          border: Border.all(color: const Color(0xFFE2E8F0)),
                          boxShadow: [
                            BoxShadow(
                              color: Colors.black.withValues(alpha: 0.04),
                              blurRadius: 16,
                              offset: const Offset(0, 4),
                            ),
                          ],
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            // 1. Student Name
                            _fieldLabel('1', AppLanguage.isBangla ? 'শিক্ষার্থীর নাম (Student Name)' : 'Student Name'),
                            const SizedBox(height: 6),
                            TextField(
                              controller: _nameController,
                              decoration: _inputDecoration(
                                hint: AppLanguage.isBangla ? 'আপনার পূর্ণ নাম লিখুন' : 'Enter your full name',
                                icon: Icons.person_outline,
                                iconColor: const Color(0xFF5B4DF6),
                              ),
                            ),
                            const SizedBox(height: 14),

                            // 2. School-Registered Email (Gmail)
                            _fieldLabel(
                              '2',
                              AppLanguage.isBangla ? 'স্কুলের দেওয়া ইমেইল (Gmail)' : 'School-Registered Email (Gmail)',
                            ),
                            const SizedBox(height: 6),
                            TextField(
                              controller: _emailController,
                              keyboardType: TextInputType.emailAddress,
                              decoration: _inputDecoration(
                                hint: AppLanguage.isBangla ? 'ভর্তির সময় দেওয়া Gmail লিখুন' : 'Enter school-registered Gmail',
                                icon: Icons.email_outlined,
                                iconColor: const Color(0xFF2563EB),
                              ),
                            ),
                            const SizedBox(height: 14),

                            // 3. School Name
                            _fieldLabel('3', AppLanguage.isBangla ? 'স্কুলের নাম (School Name)' : 'School / Institution Name'),
                            const SizedBox(height: 6),
                            TextField(
                              controller: _institutionController,
                              decoration: _inputDecoration(
                                hint: AppLanguage.isBangla ? 'আপনার স্কুল / প্রতিষ্ঠানের নাম লিখুন' : 'Enter your school name',
                                icon: Icons.account_balance_outlined,
                                iconColor: const Color(0xFF0284C7),
                              ),
                            ),
                            const SizedBox(height: 14),

                            // 3.1 School Code / EIIN (Optional)
                            _fieldLabel('3.1', AppLanguage.isBangla ? 'স্কুল কোড / EIIN (ঐচ্ছিক)' : 'School Code / EIIN (Optional)'),
                            const SizedBox(height: 6),
                            TextField(
                              controller: _schoolCodeController,
                              textCapitalization: TextCapitalization.characters,
                              decoration: _inputDecoration(
                                hint: AppLanguage.isBangla ? 'যেমন: DRMC-101 বা EIIN নম্বর' : 'e.g. DRMC-101 or EIIN',
                                icon: Icons.qr_code_2_rounded,
                                iconColor: const Color(0xFF0284C7),
                              ),
                            ),
                            const SizedBox(height: 14),

                            // 4. Class
                            _fieldLabel('4', AppLanguage.isBangla ? 'শ্রেণি (Class)' : 'Class'),
                            const SizedBox(height: 6),
                            DropdownButtonFormField<String>(
                              value: _selectedClass,
                              isExpanded: true,
                              hint: Text(
                                AppLanguage.isBangla ? 'শ্রেণি নির্বাচন করুন' : 'Select Class',
                                style: TextStyle(color: Colors.grey.shade500, fontSize: 13),
                              ),
                              decoration: _inputDecoration(
                                hint: '',
                                icon: Icons.class_outlined,
                              ),
                              items: ApiService.classDegreeOptions.map((c) {
                                return DropdownMenuItem<String>(
                                  value: c['id'],
                                  child: Text(
                                    AppLanguage.isBangla ? c['name_bn']! : c['name']!,
                                    style: const TextStyle(fontSize: 13),
                                  ),
                                );
                              }).toList(),
                              onChanged: (val) {
                                setState(() {
                                  _selectedClass = val;
                                  if (_needsGroupSelection(val)) {
                                    _selectedGroup ??= 'science';
                                  } else {
                                    _selectedGroup = null;
                                  }
                                });
                              },
                            ),

                            if (_needsGroupSelection(_selectedClass)) ...[
                              const SizedBox(height: 12),
                              _fieldLabel('4.1', AppLanguage.isBangla ? 'বিভাগ (Group)' : 'Group / Department'),
                              const SizedBox(height: 6),
                              DropdownButtonFormField<String>(
                                value: _selectedGroup,
                                isExpanded: true,
                                decoration: _inputDecoration(
                                  hint: '',
                                  icon: Icons.account_tree_outlined,
                                  iconColor: const Color(0xFF2563EB),
                                ),
                                items: const [
                                  DropdownMenuItem(value: 'science', child: Text('বিজ্ঞান বিভাগ (Science)')),
                                  DropdownMenuItem(value: 'humanities', child: Text('মানবিক বিভাগ (Humanities)')),
                                  DropdownMenuItem(value: 'business', child: Text('ব্যবসায় শিক্ষা বিভাগ (Business Studies)')),
                                ],
                                onChanged: (val) => setState(() => _selectedGroup = val),
                              ),
                            ],
                            const SizedBox(height: 14),

                            // 5. Roll Number
                            _fieldLabel('5', AppLanguage.isBangla ? 'রোল নম্বর (Roll Number)' : 'Roll Number'),
                            const SizedBox(height: 6),
                            TextField(
                              controller: _rollController,
                              keyboardType: TextInputType.number,
                              decoration: _inputDecoration(
                                hint: AppLanguage.isBangla ? 'আপনার রোল নম্বর লিখুন' : 'Enter your roll number',
                                icon: Icons.format_list_numbered_rounded,
                              ),
                            ),
                            const SizedBox(height: 14),

                            // 6. Password
                            _fieldLabel('6', AppLanguage.isBangla ? 'পাসওয়ার্ড (Password)' : 'Password'),
                            const SizedBox(height: 6),
                            TextField(
                              controller: _passwordController,
                              obscureText: _obscurePassword,
                              decoration: _inputDecoration(
                                hint: AppLanguage.isBangla ? 'নতুন পাসওয়ার্ড লিখুন (কমপক্ষে ৬ অক্ষর)' : 'Enter password (min 6 chars)',
                                icon: Icons.lock_outline_rounded,
                                suffixIcon: IconButton(
                                  icon: Icon(_obscurePassword ? Icons.visibility_off_outlined : Icons.visibility_outlined, size: 20),
                                  onPressed: () => setState(() => _obscurePassword = !_obscurePassword),
                                ),
                              ),
                            ),
                            const SizedBox(height: 14),

                            // 7. Confirm Password
                            _fieldLabel('7', AppLanguage.isBangla ? 'কনফার্ম পাসওয়ার্ড (Confirm Password)' : 'Confirm Password'),
                            const SizedBox(height: 6),
                            TextField(
                              controller: _confirmPasswordController,
                              obscureText: _obscureConfirmPassword,
                              decoration: _inputDecoration(
                                hint: AppLanguage.isBangla ? 'পাসওয়ার্ড পুনরায় লিখুন' : 'Re-enter password',
                                icon: Icons.lock_outline_rounded,
                                suffixIcon: IconButton(
                                  icon: Icon(_obscureConfirmPassword ? Icons.visibility_off_outlined : Icons.visibility_outlined, size: 20),
                                  onPressed: () => setState(() => _obscureConfirmPassword = !_obscureConfirmPassword),
                                ),
                              ),
                            ),
                            const SizedBox(height: 22),

                            SizedBox(
                              width: double.infinity,
                              height: 50,
                              child: ElevatedButton(
                                onPressed: _isLoading ? null : _handleRegister,
                                style: ElevatedButton.styleFrom(
                                  backgroundColor: const Color(0xFF5B4DF6),
                                  foregroundColor: Colors.white,
                                  elevation: 0,
                                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                                ),
                                child: _isLoading
                                    ? const SizedBox(
                                        width: 20,
                                        height: 20,
                                        child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                                      )
                                    : Text(
                                        AppStrings.tr('register_btn'),
                                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                                      ),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),

                      Center(
                        child: TextButton.icon(
                          onPressed: () {
                            Navigator.pushReplacement(
                              context,
                              MaterialPageRoute(builder: (_) => const StudentLoginScreen()),
                            );
                          },
                          icon: const Icon(Icons.login_rounded, size: 18, color: Color(0xFF5B4DF6)),
                          label: Text(
                            AppStrings.tr('already_registered_login'),
                            style: const TextStyle(color: Color(0xFF5B4DF6), fontWeight: FontWeight.bold, fontSize: 13),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}
