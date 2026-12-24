import 'package:flutter/material.dart';
import '../localization/app_localizations.dart';
import '../services/api_service.dart';

class SettingsScreen extends StatelessWidget {
  const SettingsScreen({super.key});

  Map<String, String> _resolveAccountInfo(bool isBn) {
    final student = ApiService.currentStudentData ?? ApiService.registeredStudentData;
    final guardian = ApiService.currentGuardianProfile;

    final profile = (student != null && student.isNotEmpty) ? student : guardian;
    final isGuardian = (student == null || student.isEmpty) && guardian != null && guardian.isNotEmpty;

    final name = (profile?['name'] ?? '').toString().trim();
    final phone = (profile?['phone'] ?? profile?['guardian_phone'] ?? '').toString().trim();
    final email = (profile?['email'] ?? '').toString().trim();
    final roleLabel = isGuardian
        ? (isBn ? 'অভিভাবক অ্যাকাউন্ট' : 'Guardian Account')
        : (student != null && student.isNotEmpty
            ? (isBn ? 'শিক্ষার্থী অ্যাকাউন্ট' : 'Student Account')
            : (isBn ? 'লগইন করা হয়নি' : 'Not signed in'));

    return {
      'name': name.isNotEmpty ? name : (isBn ? 'তথ্য পাওয়া যায়নি' : 'Not available'),
      'phone': phone.isNotEmpty ? phone : (isBn ? 'দেওয়া নেই' : 'Not provided'),
      'email': email.isNotEmpty ? email : (isBn ? 'দেওয়া নেই' : 'Not provided'),
      'role': roleLabel,
    };
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: AppLanguage.current,
      builder: (context, currentLang, _) {
        final isBn = currentLang == 'bn';
        return Scaffold(
          appBar: AppBar(
            title: Text(
              AppStrings.tr('settings'),
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
            ),
          ),
          body: ListView(
            padding: const EdgeInsets.all(16.0),
            children: [
              // Language Selection Card
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16.0),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          const Icon(Icons.language, color: Color(0xFF5B4DF6)),
                          const SizedBox(width: 10),
                          Text(
                            AppStrings.tr('language'),
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                          ),
                        ],
                      ),
                      const SizedBox(height: 6),
                      Text(
                        AppStrings.tr('select_language'),
                        style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                      ),
                      const Divider(height: 24),

                      // English Option
                      RadioListTile<String>(
                        title: const Text('English (International)', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                        subtitle: const Text('Switch the entire app to English', style: TextStyle(fontSize: 11)),
                        value: 'en',
                        groupValue: currentLang,
                        activeColor: const Color(0xFF5B4DF6),
                        contentPadding: EdgeInsets.zero,
                        onChanged: (val) {
                          if (val != null) {
                            AppLanguage.changeLanguage(val);
                            ScaffoldMessenger.of(context).showSnackBar(
                              const SnackBar(
                                behavior: SnackBarBehavior.floating,
                                content: Text('Language switched to English'),
                              ),
                            );
                          }
                        },
                      ),

                      // Bengali Option
                      RadioListTile<String>(
                        title: const Text('বাংলা (Bengali)', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                        subtitle: const Text('সম্পূর্ণ অ্যাপ্লিকেশন বাংলা ভাষায় পরিবর্তিত হবে', style: TextStyle(fontSize: 11)),
                        value: 'bn',
                        groupValue: currentLang,
                        activeColor: const Color(0xFF5B4DF6),
                        contentPadding: EdgeInsets.zero,
                        onChanged: (val) {
                          if (val != null) {
                            AppLanguage.changeLanguage(val);
                            ScaffoldMessenger.of(context).showSnackBar(
                              const SnackBar(
                                behavior: SnackBarBehavior.floating,
                                content: Text('অ্যাপের ভাষা বাংলায় পরিবর্তন করা হয়েছে'),
                              ),
                            );
                          }
                        },
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 16),

              // Notification Permission Card
              ValueListenableBuilder<bool>(
                valueListenable: ApiService.notificationsEnabled,
                builder: (context, notifOn, _) {
                  return Card(
                    child: SwitchListTile(
                      secondary: Icon(
                        notifOn ? Icons.notifications_active_outlined : Icons.notifications_off_outlined,
                        color: const Color(0xFF5B4DF6),
                      ),
                      title: Text(
                        isBn ? 'পুশ নোটিফিকেশন অনুমতি' : 'Push Notification Permission',
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                      ),
                      subtitle: Text(
                        isBn
                            ? (notifOn ? 'হাজিরা, নোটিশ ও পরীক্ষার বার্তা চালু আছে' : 'নোটিফিকেশন বন্ধ রাখা হয়েছে')
                            : (notifOn ? 'Attendance, notice & exam alerts enabled' : 'Notifications disabled'),
                        style: const TextStyle(fontSize: 11),
                      ),
                      value: notifOn,
                      activeColor: const Color(0xFF5B4DF6),
                      onChanged: (val) => ApiService.setNotificationsEnabled(val),
                    ),
                  );
                },
              ),
              const SizedBox(height: 16),

              // Account Info Card
              Builder(
                builder: (_) {
                  final info = _resolveAccountInfo(isBn);
                  return Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16.0),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              const Icon(Icons.person_outline, color: Color(0xFF0F172A)),
                              const SizedBox(width: 10),
                              Text(
                                isBn ? 'অ্যাকাউন্টের তথ্য' : 'Account Information',
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                              ),
                            ],
                          ),
                          const SizedBox(height: 12),
                          Text(
                            '${isBn ? 'অ্যাকাউন্ট ধরন' : 'Account Type'}: ${info['role']}',
                            style: const TextStyle(fontSize: 12, color: Color(0xFF4F46E5), fontWeight: FontWeight.w600),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            '${isBn ? 'নাম' : 'Name'}: ${info['name']}',
                            style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
                          ),
                          Text(
                            '${isBn ? 'ফোন' : 'Phone'}: ${info['phone']}',
                            style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                          ),
                          Text(
                            '${isBn ? 'ইমেইল' : 'Email'}: ${info['email']}',
                            style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                          ),
                          const Divider(height: 24),
                          Text(
                            isBn
                                ? 'বর্তমান ভাষা: বাংলা (সম্পূর্ণ অ্যাপ বাংলায় সক্রিয়)'
                                : 'Active Language: English (Entire app in English)',
                            style: const TextStyle(fontSize: 12, color: Color(0xFF059669), fontWeight: FontWeight.bold),
                          ),
                        ],
                      ),
                    ),
                  );
                },
              ),
            ],
          ),
        );
      },
    );
  }
}
