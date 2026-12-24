import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/screens/academic_details_screen.dart';
import 'package:eshikkhastudent/services/api_service.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';

void main() {
  setUp(() {
    AppLanguage.changeLanguage('en');
    ApiService.clearSession();
    ApiService.lastResultsError = null;
  });

  tearDown(() {
    ApiService.clearSession();
  });

  test('40: resolveApiUrl rewrites localhost marksheet URLs to active production server origin', () {
    final originalOrigin = ApiService.serverOrigin;
    addTearDown(() => ApiService.setServerOrigin(originalOrigin));

    ApiService.setServerOrigin('https://school.eshikkha.edu.bd');

    final resolved = ApiService.resolveApiUrl('http://localhost:8000/api/student/marksheet/5/pdf?student_id=10');
    expect(resolved, 'https://school.eshikkha.edu.bd/api/student/marksheet/5/pdf?student_id=10');
    expect(resolved.contains('localhost'), isFalse);

    final fromRelative = ApiService.resolveApiUrl('/api/student/marksheet/5/pdf?student_id=10');
    expect(fromRelative, 'https://school.eshikkha.edu.bd/api/student/marksheet/5/pdf?student_id=10');
  });

  test('37, 38, 39, 40, 41, 43: Live exam results, year-wise history, marksheet PDF download, and 403 permission', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    final originalOrigin = ApiService.serverOrigin;

    server.listen((HttpRequest req) async {
      final path = req.uri.path;
      if (req.uri.queryParameters['student_id'] == '999') {
        req.response.statusCode = 403;
        req.response.headers.contentType = ContentType.json;
        req.response.write(jsonEncode({'success': false, 'message': 'Forbidden student result'}));
      } else if (path == '/api/student/academic-results') {
        req.response.statusCode = 200;
        req.response.headers.contentType = ContentType.json;
        req.response.write(jsonEncode({
          'success': true,
          'data': {
            'has_results': true,
            'student': {'id': 501, 'name': 'Samiul Haque'},
            'exam_id': 12,
            'exam_name': 'Annual Exam 2025',
            'exam_date': '10 Nov, 2025 to 20 Nov, 2025',
            'start_date': '10 Nov, 2025',
            'end_date': '20 Nov, 2025',
            'session_year': '2025',
            'total_marks_possible': 200,
            'total_marks_obtained': 157,
            'gpa': 4.5,
            'cgpa': 4.5,
            'grade': 'A',
            'percentage': 78.5,
            'status': 'promoted',
            'subject_marks': [
              {
                'id': 1,
                'subject': 'Physics',
                'total_marks': 100,
                'obtained_marks': 85,
                'grade': 'A+',
                'grade_point': 5.0,
                'status': 'PASS',
                'internal_items': [],
              }
            ],
            'year_wise_history': [
              {
                'year': '2025',
                'exams': [
                  {
                    'exam_id': 12,
                    'exam_name': 'Annual Exam 2025',
                    'gpa': 4.5,
                    'grade': 'A',
                    'pdf_marksheet_url': 'http://localhost:8000/api/student/marksheet/12/pdf?student_id=501',
                  }
                ],
              }
            ],
            'pdf_marksheet_url': 'http://localhost:8000/api/student/marksheet/12/pdf?student_id=501',
          },
        }));
      } else if (path == '/api/student/marksheet/12/pdf') {
        req.response.statusCode = 200;
        req.response.headers.contentType = ContentType.html;
        req.response.write('<html><body><h1>Official Marksheet: Samiul Haque</h1></body></html>');
      } else {
        req.response.statusCode = 404;
        req.response.write(jsonEncode({'success': false}));
      }
      await req.response.close();
    });

    addTearDown(() async {
      HttpOverrides.global = prevOverrides;
      ApiService.setServerOrigin(originalOrigin);
      await server.close(force: true);
    });

    final origin = 'http://${server.address.address}:${server.port}';
    ApiService.setServerOrigin(origin);
    ApiService.currentAuthToken = 'token-501';
    ApiService.currentStudentId = 501;

    // 37, 38, 40, 41: Real results, GPA 4.5, Grade A, year-wise history, and non-localhost marksheet URL
    final details = await ApiService.getAcademicResults(studentId: 501);
    expect(details, isNotNull);
    expect(details!.hasResults, isTrue);
    expect(details.gpa, 4.5);
    expect(details.grade, 'A');
    expect(details.yearWiseHistory.length, 1);
    expect(details.pdfMarksheetUrl, '$origin/api/student/marksheet/12/pdf?student_id=501');
    expect(details.pdfMarksheetUrl.contains('localhost'), isFalse);

    // 39: Real marksheet download saves file locally
    final dl = await ApiService.downloadMarksheetPdf(details.pdfMarksheetUrl, examId: 12);
    expect(dl['success'], isTrue);
    expect(StudentOfflineSyncManager.hasDownloadedFile(dl['file_id'] as String), isTrue);

    // 43: Wrong student ID returns 403 -> null (no demo fallback)
    final forbidden = await ApiService.getAcademicResults(studentId: 999);
    expect(forbidden, isNull);
    expect(ApiService.lastResultsError, contains('Forbidden'));
  });

  testWidgets('42: AcademicDetailsScreen renders Empty State (no demo GPA) when student has no exam results', (WidgetTester tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: AcademicDetailsScreen(
          studentId: 502,
          studentName: 'New Student',
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('No Exam Results Available'), findsOneWidget);
    expect(find.textContaining('8.6'), findsNothing);
    expect(find.textContaining('4.15'), findsNothing);
  });
}
