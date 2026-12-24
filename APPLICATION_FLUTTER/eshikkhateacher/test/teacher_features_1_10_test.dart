import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:eshikkhateacher/models/academic_models.dart';
import 'package:eshikkhateacher/screens/attendance_calendar_screen.dart';
import 'package:eshikkhateacher/screens/teacher_academic_tab.dart';

void main() {
  final sampleClasses = [
    const AcademicClassModel(
      id: 1,
      name: 'দশম শ্রেণি',
      numericLevel: 10,
      sections: [
        SectionModel(id: 11, name: 'বিজ্ঞান - ক'),
        SectionModel(id: 12, name: 'মানবিক - খ'),
      ],
    ),
  ];

  testWidgets('AttendanceCalendarScreen renders monthly calendar grid and class/section selectors',
      (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: AttendanceCalendarScreen(classes: sampleClasses),
      ),
    );
    await tester.pump();
    expect(find.text('মাসভিত্তিক হাজিরা ক্যালেন্ডার'), findsOneWidget);
    expect(find.text('শনি'), findsOneWidget);
    expect(find.text('শুক্র'), findsOneWidget);
    expect(find.text('উপস্থিতির হার'), findsOneWidget);
  });

  testWidgets('TeacherAcademicTab renders Homework Creator & Daily Class Report sections',
      (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: TeacherAcademicTab(
          classes: sampleClasses,
          initialSection: 'homework',
          onDataChanged: () async {},
        ),
      ),
    );
    await tester.pump();
    expect(find.text('ক্লাস রিপোর্ট, হোমওয়ার্ক ও রুটিন'), findsOneWidget);
    expect(find.text('নতুন হোমওয়ার্ক'), findsOneWidget);
    expect(find.text('ক্লাস রিপোর্ট'), findsOneWidget);
    expect(find.text('হোমওয়ার্ক'), findsOneWidget);
  });
}
