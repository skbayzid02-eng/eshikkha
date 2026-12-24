import 'package:flutter/material.dart';
import '../localization/app_localizations.dart';
import '../services/api_service.dart';
import 'student_dashboard_screen.dart';
import 'student_register_screen.dart';

class StudentLoginScreen extends StatefulWidget {
  final String? prefilledEmail;
  final bool sessionExpired;

  const StudentLoginScreen({
    super.key,
    this.prefilledEmail,
    this.sessionExpired = false,
  });

  @override
  State<StudentLoginScreen> createState() => _StudentLoginScreenState();
}

class _StudentLoginScreenState extends State<StudentLoginScreen> {
  late final TextEditingController _idController;
  final _schoolCodeController = TextEditingController();
  final _passwordController = TextEditingController();
  bool _obscurePassword = true;
  bool _isLoading = false;
  String? _errorMessage;
  AuthErrorType _errorType = AuthErrorType.none;

  @override
  void initState() {
    super.initState();
    _idController = TextEditingController(
      text: widget.prefilledEmail ?? '',
    );
    if (widget.sessionExpired) {
      _errorType = AuthErrorType.sessionExpired;
      _errorMessage = ApiService.lastLoginError ??
          (AppLanguage.isBangla
              ? 'আপনার সেশনের মেয়াদ শেষ হয়ে গেছে। অনুগ্রহ করে পুনরায় লগইন করুন।'
              : 'Your session has expired. Please log in again.');
    }
  }

  @override
  void dispose() {
    _idController.dispose();
    _schoolCodeController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _handleLogin() async {
    if (_isLoading) return;

    final identifier = _idController.text.trim();
    final schoolCode = _schoolCodeController.text.trim();
    final password = _passwordController.text;

    if (identifier.isEmpty || password.isEmpty) {
      setState(() {
        _errorType = AuthErrorType.validation;
        _errorMessage = AppLanguage.isBangla
            ? 'দয়া করে আইডি/ইমেইল এবং পাসওয়ার্ড প্রদান করুন।'
            : 'Please enter both ID/email and password.';
      });
      return;
    }

    if (identifier.length < 3) {
      setState(() {
        _errorType = AuthErrorType.validation;
        _errorMessage = AppLanguage.isBangla
            ? 'সঠিক ইমেইল অথবা স্টুডেন্ট আইডি (কমপক্ষে ৩ অক্ষর) প্রদান করুন।'
            : 'Please enter a valid email or Student ID (at least 3 characters).';
      });
      return;
    }

    if (schoolCode.isNotEmpty && !RegExp(r'^[A-Za-z0-9\-_]{3,40}$').hasMatch(schoolCode)) {
      setState(() {
        _errorType = AuthErrorType.validation;
        _errorMessage = AppLanguage.isBangla
            ? 'সঠিক স্কুল কোড বা EIIN নম্বর লিখুন (যেমন: DRMC-101 বা 108210)।'
            : 'Please enter a valid School Code or EIIN (e.g. DRMC-101 or 108210).';
      });
      return;
    }

    if (password.length < 6) {
      setState(() {
        _errorType = AuthErrorType.validation;
        _errorMessage = AppLanguage.isBangla
            ? 'পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে।'
            : 'Password must be at least 6 characters.';
      });
      return;
    }

    setState(() {
      _isLoading = true;
      _errorMessage = null;
      _errorType = AuthErrorType.none;
    });

    final success = await ApiService.studentLogin(
      identifier: identifier,
      password: password,
      schoolCode: schoolCode.isNotEmpty ? schoolCode : null,
    );

    if (!mounted) return;

    if (success && ApiService.currentStudentId > 0) {
      final sid = ApiService.currentStudentId;
      Navigator.pushReplacement(
        context,
        MaterialPageRoute(builder: (_) => StudentDashboardScreen(studentId: sid)),
      );
    } else {
      setState(() {
        _isLoading = false;
        _errorType = ApiService.lastLoginErrorType;
        _errorMessage = ApiService.lastLoginError ??
            (AppLanguage.isBangla
                ? 'স্কুলের দেওয়া ইমেইল/আইডি অথবা পাসওয়ার্ড সঠিক নয়। পুনরায় চেষ্টা করুন।'
                : 'Invalid school email/ID or password. Please try again.');
      });
    }
  }

  void _openServerConfigDialog() {
    final urlCtrl = TextEditingController(text: ApiService.serverOrigin);
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
        title: const Row(
          children: [
            Icon(Icons.dns_outlined, color: Color(0xFF5B4DF6)),
            SizedBox(width: 8),
            Text('সার্ভার সেটিংস', style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold)),
          ],
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text(
              'স্কুলের সার্ভার ঠিকানা (URL/IP) নির্ধারণ করুন:',
              style: TextStyle(fontSize: 12, color: Color(0xFF64748B)),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: urlCtrl,
              decoration: InputDecoration(
                labelText: 'Server URL (HTTPS)',
                hintText: ApiService.productionServerOrigin,
                prefixIcon: const Icon(Icons.link),
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
              ),
            ),
            const SizedBox(height: 10),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: [
                ActionChip(
                  label: Text(
                    ApiService.productionServerOrigin.replaceFirst('https://', ''),
                    style: const TextStyle(fontSize: 11),
                  ),
                  onPressed: () => urlCtrl.text = ApiService.productionServerOrigin,
                ),
              ],
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('বাতিল'),
          ),
          ElevatedButton(
            onPressed: () {
              final saved = ApiService.setServerOrigin(urlCtrl.text);
              if (!saved) {
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(
                    behavior: SnackBarBehavior.floating,
                    backgroundColor: Color(0xFFDC2626),
                    content: Text('সঠিক HTTPS প্রোডাকশন সার্ভার ডোমেইন দিন (যেমন: https://eshikkha.edu.bd)'),
                  ),
                );
                return;
              }
              Navigator.pop(ctx);
              ScaffoldMessenger.of(context).showSnackBar(
                SnackBar(
                  behavior: SnackBarBehavior.floating,
                  content: Text('সার্ভার সেট হয়েছে: ${ApiService.serverOrigin}'),
                ),
              );
            },
            style: ElevatedButton.styleFrom(
              backgroundColor: const Color(0xFF5B4DF6),
              foregroundColor: Colors.white,
            ),
            child: const Text('সংরক্ষণ'),
          ),
        ],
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
            actions: [
              IconButton(
                tooltip: 'সার্ভার সেটিংস',
                icon: const Icon(Icons.dns_outlined, size: 20, color: Color(0xFF5B4DF6)),
                onPressed: _openServerConfigDialog,
              ),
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
          body: Center(
            child: SingleChildScrollView(
              padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 16),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 440),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    // Brand Logo & Badge
                    Center(
                      child: Container(
                        width: 104,
                        height: 104,
                        padding: const EdgeInsets.all(6),
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(26),
                          border: Border.all(color: const Color(0xFFE2E8F0), width: 1.5),
                          boxShadow: [
                            BoxShadow(
                              color: const Color(0xFF2563EB).withValues(alpha: 0.18),
                              blurRadius: 18,
                              offset: const Offset(0, 8),
                            ),
                          ],
                        ),
                        child: ClipRRect(
                          borderRadius: BorderRadius.circular(20),
                          child: Image.asset(
                            'assets/images/student_app_logo.png',
                            fit: BoxFit.contain,
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(height: 20),

                    // Title
                    Text(
                      AppStrings.tr('student_login_title'),
                      textAlign: TextAlign.center,
                      style: const TextStyle(
                        fontSize: 24,
                        fontWeight: FontWeight.w800,
                        color: Color(0xFF0F172A),
                      ),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      AppStrings.tr('app_subtitle'),
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        fontSize: 13,
                        color: Colors.grey.shade600,
                      ),
                    ),
                    const SizedBox(height: 28),

                    // Registration Success Banner
                    if (widget.prefilledEmail != null && _errorMessage == null) ...[
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: const Color(0xFFECFDF5),
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(color: const Color(0xFFA7F3D0)),
                        ),
                        child: Row(
                          children: [
                            const Icon(Icons.check_circle_outline, color: Color(0xFF059669), size: 20),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Text(
                                AppStrings.tr('registration_success_msg'),
                                style: const TextStyle(color: Color(0xFF065F46), fontSize: 13, fontWeight: FontWeight.bold),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                    ],

                    // Error Message Container (distinct styling for network/server vs credentials/validation)
                    if (_errorMessage != null) ...[
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: (_errorType == AuthErrorType.network || _errorType == AuthErrorType.server)
                              ? const Color(0xFFFFFBEB)
                              : const Color(0xFFFEE2E2),
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(
                            color: (_errorType == AuthErrorType.network || _errorType == AuthErrorType.server)
                                ? const Color(0xFFFCD34D)
                                : const Color(0xFFFCA5A5),
                          ),
                        ),
                        child: Row(
                          children: [
                            Icon(
                              (_errorType == AuthErrorType.network || _errorType == AuthErrorType.server)
                                  ? Icons.cloud_off_rounded
                                  : Icons.error_outline,
                              color: (_errorType == AuthErrorType.network || _errorType == AuthErrorType.server)
                                  ? const Color(0xFFD97706)
                                  : const Color(0xFFDC2626),
                              size: 20,
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Text(
                                _errorMessage!,
                                style: TextStyle(
                                  color: (_errorType == AuthErrorType.network || _errorType == AuthErrorType.server)
                                      ? const Color(0xFF92400E)
                                      : const Color(0xFF991B1B),
                                  fontSize: 13,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                    ],

                    // Input Card
                    Container(
                      padding: const EdgeInsets.all(22),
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
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            AppLanguage.isBangla
                                ? 'স্কুলের দেওয়া Gmail অথবা আইডি কার্ড নম্বর'
                                : 'School Gmail or ID Card Number',
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF334155)),
                          ),
                          const SizedBox(height: 8),
                          TextField(
                            controller: _idController,
                            decoration: InputDecoration(
                              hintText: AppLanguage.isBangla
                                  ? 'ভর্তির সময় দেওয়া Gmail বা আইডি কার্ডের নম্বর লিখুন'
                                  : 'Enter school-registered Gmail or ID card no',
                              prefixIcon: const Icon(Icons.badge_outlined, color: Color(0xFF5B4DF6)),
                              filled: true,
                              fillColor: const Color(0xFFF8FAFC),
                              contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                              border: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                              enabledBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                              focusedBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFF5B4DF6), width: 1.5),
                              ),
                            ),
                          ),
                          const SizedBox(height: 18),

                          Text(
                            AppLanguage.isBangla
                                ? 'স্কুল কোড / EIIN (ঐচ্ছিক)'
                                : 'School Code / EIIN (Optional)',
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF334155)),
                          ),
                          const SizedBox(height: 8),
                          TextField(
                            controller: _schoolCodeController,
                            textCapitalization: TextCapitalization.characters,
                            decoration: InputDecoration(
                              hintText: AppLanguage.isBangla
                                  ? 'যেমন: DRMC-101 বা EIIN নম্বর'
                                  : 'e.g. DRMC-101 or EIIN number',
                              prefixIcon: const Icon(Icons.account_balance_outlined, color: Color(0xFF5B4DF6)),
                              filled: true,
                              fillColor: const Color(0xFFF8FAFC),
                              contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                              border: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                              enabledBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                              focusedBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFF5B4DF6), width: 1.5),
                              ),
                            ),
                          ),
                          const SizedBox(height: 18),

                          Text(
                            AppLanguage.isBangla ? 'পাসওয়ার্ড' : 'Password',
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF334155)),
                          ),
                          const SizedBox(height: 8),
                          TextField(
                            controller: _passwordController,
                            obscureText: _obscurePassword,
                            decoration: InputDecoration(
                              hintText: '••••••••',
                              prefixIcon: const Icon(Icons.lock_outline, color: Color(0xFF5B4DF6)),
                              suffixIcon: IconButton(
                                icon: Icon(
                                  _obscurePassword ? Icons.visibility_off_outlined : Icons.visibility_outlined,
                                  color: Colors.grey,
                                ),
                                onPressed: () {
                                  setState(() => _obscurePassword = !_obscurePassword);
                                },
                              ),
                              filled: true,
                              fillColor: const Color(0xFFF8FAFC),
                              contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                              border: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                              enabledBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                              focusedBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFF5B4DF6), width: 1.5),
                              ),
                            ),
                          ),
                          const SizedBox(height: 22),

                          // Login Submit Button
                          SizedBox(
                            width: double.infinity,
                            height: 50,
                            child: ElevatedButton(
                              onPressed: _isLoading ? null : _handleLogin,
                              style: ElevatedButton.styleFrom(
                                backgroundColor: const Color(0xFF5B4DF6),
                                foregroundColor: Colors.white,
                                elevation: 0,
                                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                              ),
                              child: _isLoading
                                  ? const SizedBox(
                                      width: 22,
                                      height: 22,
                                      child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                                    )
                                  : Text(
                                      AppStrings.tr('login_btn'),
                                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                                    ),
                            ),
                          ),
                        ],
                      ),
                    ),
                    // Register Screen Link
                    const SizedBox(height: 14),
                    Wrap(
                      alignment: WrapAlignment.center,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        Text(
                          AppLanguage.isBangla ? 'নতুন শিক্ষার্থী?' : "New student?",
                          style: TextStyle(color: Colors.grey.shade600, fontSize: 13),
                        ),
                        TextButton(
                          onPressed: () {
                            Navigator.push(
                              context,
                              MaterialPageRoute(builder: (_) => const StudentRegisterScreen()),
                            );
                          },
                          child: Text(
                            AppStrings.tr('new_student_register'),
                            style: const TextStyle(color: Color(0xFF5B4DF6), fontWeight: FontWeight.bold, fontSize: 13),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}
