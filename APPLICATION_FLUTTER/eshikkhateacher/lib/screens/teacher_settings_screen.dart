import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../services/teacher_api_service.dart';

class TeacherSettingsScreen extends StatelessWidget {
  const TeacherSettingsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: TeacherLanguage.current,
      builder: (context, currentLang, _) {
        final teacher = TeacherApiService.currentTeacher;
        final institution = TeacherApiService.currentInstitution;

        return Scaffold(
          backgroundColor: const Color(0xFFF8FAFC),
          appBar: AppBar(
            title: Text(
              TeacherLanguage.t('App Settings', 'অ্যাপ সেটিংস'),
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
            ),
          ),
          body: Align(
            alignment: Alignment.topCenter,
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 720),
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  // Language Selection Card
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              const Icon(Icons.language_rounded, color: Color(0xFF059669)),
                              const SizedBox(width: 10),
                              Text(
                                TeacherLanguage.t('App Language', 'অ্যাপের ভাষা'),
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                              ),
                            ],
                          ),
                          const SizedBox(height: 6),
                          Text(
                            TeacherLanguage.t(
                              'Select your preferred language. The entire teacher app will switch immediately.',
                              'আপনার পছন্দের ভাষা নির্বাচন করুন। সম্পূর্ণ শিক্ষক অ্যাপ সাথে সাথে পরিবর্তিত হবে।',
                            ),
                            style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                          ),
                          const Divider(height: 24),
                          RadioListTile<String>(
                            title: const Text(
                              'English (International)',
                              style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                            ),
                            subtitle: const Text(
                              'Switch the entire teacher app to English',
                              style: TextStyle(fontSize: 11.5),
                            ),
                            value: 'en',
                            groupValue: currentLang,
                            activeColor: const Color(0xFF059669),
                            contentPadding: EdgeInsets.zero,
                            onChanged: (val) {
                              if (val != null) {
                                TeacherLanguage.changeLanguage(val);
                                ScaffoldMessenger.of(context).showSnackBar(
                                  const SnackBar(
                                    behavior: SnackBarBehavior.floating,
                                    backgroundColor: Color(0xFF059669),
                                    content: Text('Teacher app language switched to English'),
                                  ),
                                );
                              }
                            },
                          ),
                          RadioListTile<String>(
                            title: const Text(
                              'বাংলা (Bengali)',
                              style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                            ),
                            subtitle: const Text(
                              'সম্পূর্ণ শিক্ষক অ্যাপ্লিকেশন বাংলা ভাষায় পরিবর্তিত হবে',
                              style: TextStyle(fontSize: 11.5),
                            ),
                            value: 'bn',
                            groupValue: currentLang,
                            activeColor: const Color(0xFF059669),
                            contentPadding: EdgeInsets.zero,
                            onChanged: (val) {
                              if (val != null) {
                                TeacherLanguage.changeLanguage(val);
                                ScaffoldMessenger.of(context).showSnackBar(
                                  const SnackBar(
                                    behavior: SnackBarBehavior.floating,
                                    backgroundColor: Color(0xFF059669),
                                    content: Text('শিক্ষক অ্যাপের ভাষা বাংলায় পরিবর্তন করা হয়েছে'),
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

                  // Teacher Account Summary
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              const Icon(Icons.person_outline_rounded, color: Color(0xFF0F172A)),
                              const SizedBox(width: 10),
                              Text(
                                TeacherLanguage.t('Teacher Account', 'শিক্ষক অ্যাকাউন্ট'),
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                              ),
                            ],
                          ),
                          const SizedBox(height: 12),
                          Text(
                            '${TeacherLanguage.t('Name', 'নাম')}: ${teacher?.name ?? TeacherLanguage.t('Teacher', 'শিক্ষক')}',
                            style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
                          ),
                          if (institution != null)
                            Text(
                              '${TeacherLanguage.t('Institution', 'প্রতিষ্ঠান')}: ${institution.name}',
                              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                            ),
                          const Divider(height: 22),
                          Text(
                            TeacherLanguage.t(
                              'Active Language: English (Entire app in English)',
                              'বর্তমান ভাষা: বাংলা (সম্পূর্ণ অ্যাপ বাংলায় সক্রিয়)',
                            ),
                            style: const TextStyle(
                              fontSize: 12,
                              color: Color(0xFF059669),
                              fontWeight: FontWeight.bold,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}
