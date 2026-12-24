import 'package:eshikkhateacher/localization/teacher_language.dart';
import 'package:eshikkhateacher/screens/teacher_settings_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  tearDown(() {
    TeacherLanguage.changeLanguage('bn');
  });

  testWidgets('Items 213-220: TeacherSettingsScreen renders Profile Edit, Photo Upload, Password Change, Notification Settings, Institution Info, App Version & Logout', (tester) async {
    TeacherLanguage.changeLanguage('bn');
    await tester.pumpWidget(const MaterialApp(home: TeacherSettingsScreen()));
    await tester.pumpAndSettle();

    expect(find.text('প্রোফাইল সম্পাদনা'), findsOneWidget);
    expect(find.text('ছবি আপলোড'), findsOneWidget);
    expect(find.text('পাসওয়ার্ড পরিবর্তন'), findsOneWidget);

    await tester.drag(find.byType(ListView).first, const Offset(0, -600));
    await tester.pumpAndSettle();
    expect(find.text('নোটিফিকেশন সেটিংস'), findsOneWidget);

    await tester.drag(find.byType(ListView).first, const Offset(0, -600));
    await tester.pumpAndSettle();
    expect(find.text('প্রতিষ্ঠানের তথ্য'), findsOneWidget);
    expect(find.textContaining('v1.1.0+2'), findsOneWidget);
    expect(find.text('লগআউট'), findsOneWidget);
  });
}
