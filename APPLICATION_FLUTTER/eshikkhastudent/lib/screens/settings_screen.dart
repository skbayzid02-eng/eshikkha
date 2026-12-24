import 'package:flutter/material.dart';
import '../localization/app_localizations.dart';

class SettingsScreen extends StatelessWidget {
  const SettingsScreen({super.key});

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

              // Account Info Card
              Card(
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
                        isBn
                            ? 'নাম: মোঃ রফিকুল ইসলাম চৌধুরী'
                            : 'Name: Md. Rafiqul Islam Chowdhury',
                        style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
                      ),
                      Text(
                        isBn ? 'ফোন: 01711000000' : 'Phone: 01711000000',
                        style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                      ),
                      Text(
                        isBn ? 'ইমেইল: guardian@eshikkha.com' : 'Email: guardian@eshikkha.com',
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
              ),
            ],
          ),
        );
      },
    );
  }
}
