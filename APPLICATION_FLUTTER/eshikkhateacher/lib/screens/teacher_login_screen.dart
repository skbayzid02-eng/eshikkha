import 'package:flutter/material.dart';

import '../services/teacher_api_service.dart';
import 'teacher_shell_screen.dart';

class TeacherLoginScreen extends StatefulWidget {
  final bool sessionExpired;

  const TeacherLoginScreen({super.key, this.sessionExpired = false});

  @override
  State<TeacherLoginScreen> createState() => _TeacherLoginScreenState();
}

class _TeacherLoginScreenState extends State<TeacherLoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _identifierController = TextEditingController();
  final _passwordController = TextEditingController();
  bool _obscurePassword = true;
  bool _isLoading = false;
  String? _errorMessage;
  TeacherAuthErrorType _errorType = TeacherAuthErrorType.none;

  @override
  void initState() {
    super.initState();
    if (widget.sessionExpired) {
      _errorType = TeacherAuthErrorType.sessionExpired;
      _errorMessage = 'আপনার সেশনের মেয়াদ শেষ হয়ে গেছে। অনুগ্রহ করে পুনরায় লগইন করুন।';
    }
  }

  @override
  void dispose() {
    _identifierController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _login() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;

    setState(() {
      _isLoading = true;
      _errorMessage = null;
      _errorType = TeacherAuthErrorType.none;
    });

    final result = await TeacherApiService.login(
      _identifierController.text.trim(),
      _passwordController.text,
    );

    if (!mounted) return;
    setState(() => _isLoading = false);

    if (result.success) {
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(builder: (_) => const TeacherShellScreen()),
      );
    } else {
      setState(() {
        _errorMessage = result.message;
        _errorType = result.errorType;
      });
    }
  }

  void _openServerConfigDialog() {
    final urlCtrl = TextEditingController(text: TeacherApiService.serverOrigin);
    String? statusMsg;
    bool? statusOk;
    bool checking = false;

    showDialog<void>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) => AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
          title: const Row(
            children: [
              Icon(Icons.dns_outlined, color: Color(0xFF059669)),
              SizedBox(width: 10),
              Text('সার্ভার সেটিংস', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
            ],
          ),
          content: SizedBox(
            width: 380,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text(
                  'লারাভেল ব্যাকএন্ড সার্ভারের ঠিকানা নির্ধারণ করুন:',
                  style: TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: urlCtrl,
                  decoration: InputDecoration(
                    labelText: 'Server URL (HTTPS)',
                    hintText: TeacherApiService.productionServerOrigin,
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
                        TeacherApiService.productionServerOrigin.replaceFirst('https://', ''),
                        style: const TextStyle(fontSize: 11),
                      ),
                      onPressed: () {
                        urlCtrl.text = TeacherApiService.productionServerOrigin;
                        setDialogState(() {
                          statusMsg = null;
                          statusOk = null;
                        });
                      },
                    ),
                  ],
                ),
                if (statusMsg != null) ...[
                  const SizedBox(height: 12),
                  Container(
                    padding: const EdgeInsets.all(10),
                    decoration: BoxDecoration(
                      color: statusOk == true ? const Color(0xFFECFDF5) : const Color(0xFFFEF2F2),
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(
                        color: statusOk == true ? const Color(0xFFA7F3D0) : const Color(0xFFFECACA),
                      ),
                    ),
                    child: Text(
                      statusMsg!,
                      style: TextStyle(
                        fontSize: 12,
                        color: statusOk == true ? const Color(0xFF065F46) : const Color(0xFF991B1B),
                      ),
                    ),
                  ),
                ],
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: checking
                  ? null
                  : () async {
                      setDialogState(() {
                        checking = true;
                        statusMsg = null;
                      });
                      final ping = await TeacherApiService.checkHealthForOrigin(urlCtrl.text);
                      if (!ctx.mounted) return;
                      setDialogState(() {
                        checking = false;
                        statusOk = ping.success;
                        statusMsg = ping.message;
                      });
                    },
              child: checking
                  ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2))
                  : const Text('সংযোগ পরীক্ষা'),
            ),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFF059669),
                foregroundColor: Colors.white,
              ),
              onPressed: checking
                  ? null
                  : () async {
                      setDialogState(() {
                        checking = true;
                        statusMsg = null;
                      });
                      final verified = await TeacherApiService.verifyAndSetServerOrigin(urlCtrl.text);
                      if (!ctx.mounted) return;
                      if (verified.success) {
                        Navigator.of(ctx).pop();
                        if (mounted) setState(() {});
                      } else {
                        setDialogState(() {
                          checking = false;
                          statusOk = false;
                          statusMsg = verified.message;
                        });
                      }
                    },
              child: const Text('সংরক্ষণ'),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        actions: [
          TextButton.icon(
            onPressed: _openServerConfigDialog,
            icon: const Icon(Icons.dns_outlined, size: 18, color: Color(0xFF475569)),
            label: Text(
              TeacherApiService.serverOrigin.replaceFirst(RegExp(r'^https?://'), ''),
              style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
            ),
          ),
          const SizedBox(width: 8),
        ],
      ),
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 16),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: Form(
                key: _formKey,
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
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
                              color: const Color(0xFF059669).withValues(alpha: 0.2),
                              blurRadius: 18,
                              offset: const Offset(0, 8),
                            ),
                          ],
                        ),
                        child: ClipRRect(
                          borderRadius: BorderRadius.circular(20),
                          child: Image.asset(
                            'assets/images/teacher_app_logo.png',
                            fit: BoxFit.contain,
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(height: 18),
                    const Text(
                      'ই-শিক্ষা শিক্ষক অ্যাপ',
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        fontSize: 25,
                        fontWeight: FontWeight.w800,
                        color: Color(0xFF0F172A),
                      ),
                    ),
                    const SizedBox(height: 4),
                    const Text(
                      'eShikkha Teacher Portal • বাংলাদেশ',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 13, color: Color(0xFF64748B)),
                    ),
                    const SizedBox(height: 28),
                    if (_errorMessage != null) ...[
                      Builder(
                        builder: (_) {
                          final isWarning = _errorType == TeacherAuthErrorType.sessionExpired ||
                              _errorType == TeacherAuthErrorType.accountNotActivated ||
                              _errorType == TeacherAuthErrorType.accountInactive;
                          final icon = switch (_errorType) {
                            TeacherAuthErrorType.accountInactive => Icons.block_rounded,
                            TeacherAuthErrorType.accountNotActivated => Icons.verified_user_outlined,
                            TeacherAuthErrorType.sessionExpired => Icons.lock_clock_outlined,
                            TeacherAuthErrorType.network => Icons.wifi_off_rounded,
                            TeacherAuthErrorType.server => Icons.cloud_off_rounded,
                            _ => Icons.error_outline,
                          };
                          return Container(
                            padding: const EdgeInsets.all(12),
                            decoration: BoxDecoration(
                              color: isWarning ? const Color(0xFFFFFBEB) : const Color(0xFFFEF2F2),
                              borderRadius: BorderRadius.circular(14),
                              border: Border.all(
                                color: isWarning ? const Color(0xFFFCD34D) : const Color(0xFFFCA5A5),
                              ),
                            ),
                            child: Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Icon(
                                  icon,
                                  color: isWarning ? const Color(0xFFD97706) : const Color(0xFFDC2626),
                                  size: 20,
                                ),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: Text(
                                    _errorMessage!,
                                    style: TextStyle(
                                      color: isWarning ? const Color(0xFF92400E) : const Color(0xFF991B1B),
                                      fontSize: 13,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          );
                        },
                      ),
                      const SizedBox(height: 16),
                    ],
                    Container(
                      padding: const EdgeInsets.all(22),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(22),
                        border: Border.all(color: const Color(0xFFE2E8F0)),
                        boxShadow: [
                          BoxShadow(
                            color: Colors.black.withValues(alpha: 0.04),
                            blurRadius: 16,
                            offset: const Offset(0, 6),
                          ),
                        ],
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          const Text(
                            'শিক্ষকের ইমেইল, মোবাইল বা এমপ্লয়ি আইডি',
                            style: TextStyle(
                              fontWeight: FontWeight.w700,
                              fontSize: 13,
                              color: Color(0xFF334155),
                            ),
                          ),
                          const SizedBox(height: 8),
                          TextFormField(
                            controller: _identifierController,
                            keyboardType: TextInputType.emailAddress,
                            textInputAction: TextInputAction.next,
                            decoration: InputDecoration(
                              prefixIcon: const Icon(Icons.person_outline, color: Color(0xFF059669)),
                              filled: true,
                              fillColor: Colors.white,
                              border: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                              enabledBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                            ),
                            validator: (value) {
                              if (value == null || value.trim().isEmpty) {
                                return 'দয়া করে ইমেইল, মোবাইল বা আইডি লিখুন';
                              }
                              return null;
                            },
                          ),
                          const SizedBox(height: 16),
                          const Text(
                            'পাসওয়ার্ড',
                            style: TextStyle(
                              fontWeight: FontWeight.w700,
                              fontSize: 13,
                              color: Color(0xFF334155),
                            ),
                          ),
                          const SizedBox(height: 8),
                          TextFormField(
                            controller: _passwordController,
                            obscureText: _obscurePassword,
                            textInputAction: TextInputAction.done,
                            onFieldSubmitted: (_) => _isLoading ? null : _login(),
                            decoration: InputDecoration(
                              prefixIcon: const Icon(Icons.lock_outline, color: Color(0xFF059669)),
                              suffixIcon: IconButton(
                                icon: Icon(
                                  _obscurePassword
                                      ? Icons.visibility_off_outlined
                                      : Icons.visibility_outlined,
                                  color: const Color(0xFF64748B),
                                ),
                                onPressed: () {
                                  setState(() => _obscurePassword = !_obscurePassword);
                                },
                              ),
                              filled: true,
                              fillColor: Colors.white,
                              border: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                              enabledBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(14),
                                borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                              ),
                            ),
                            validator: (value) {
                              if (value == null || value.isEmpty) {
                                return 'দয়া করে পাসওয়ার্ড লিখুন';
                              }
                              if (value.length < 6) {
                                return 'পাসওয়ার্ড সর্বনিম্ন ৬ অক্ষরের হতে হবে';
                              }
                              return null;
                            },
                          ),
                          const SizedBox(height: 22),
                          SizedBox(
                            height: 50,
                            child: ElevatedButton(
                              onPressed: _isLoading ? null : _login,
                              style: ElevatedButton.styleFrom(
                                backgroundColor: const Color(0xFF059669),
                                foregroundColor: Colors.white,
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(14),
                                ),
                                elevation: 1,
                              ),
                              child: _isLoading
                                  ? const SizedBox(
                                      height: 20,
                                      width: 20,
                                      child: CircularProgressIndicator(
                                        color: Colors.white,
                                        strokeWidth: 2.2,
                                      ),
                                    )
                                  : const Text(
                                      'শিক্ষক প্যানেলে প্রবেশ করুন',
                                      style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold),
                                    ),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 16),
                    const Text(
                      'প্রতিষ্ঠান কর্তৃক নিবন্ধিত ইমেইল, ফোন নম্বর অথবা এমপ্লয়ি আইডি দিয়ে লগইন করুন।',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
