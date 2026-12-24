import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/localization/app_localizations.dart';
import 'package:eshikkhastudent/services/api_service.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';

void main() {
  setUp(() {
    AppLanguage.changeLanguage('en');
    ApiService.clearSession();
  });

  tearDown(() {
    ApiService.clearSession();
  });

  test('53-59: Real fee ledger, no demo fallback, server-confirmed payment, duplicate 409 rejection, and receipt download', () async {
    final prevOverrides = HttpOverrides.current;
    HttpOverrides.global = null;
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    final originalOrigin = ApiService.serverOrigin;

    server.listen((HttpRequest req) async {
      final path = req.uri.path;
      final bodyStr = await utf8.decoder.bind(req).join();
      final body = bodyStr.isNotEmpty ? jsonDecode(bodyStr) as Map<String, dynamic> : <String, dynamic>{};

      if (path == '/api/student/fees') {
        req.response.statusCode = 200;
        req.response.headers.contentType = ContentType.json;
        req.response.write(jsonEncode({
          'success': true,
          'summary': {
            'total_billed': 1500.0,
            'total_paid': 1000.0,
            'total_due': 500.0,
            'advance_balance': 0.0,
            'payments_count': 1,
          },
          'fees': [
            {
              'id': 701,
              'invoice_no': 'INV-701',
              'title': 'Tuition Fee',
              'amount': 1500.0,
              'paid_amount': 1000.0,
              'due_amount': 500.0,
              'status': 'partial',
            }
          ],
          'payments': [
            {
              'id': 801,
              'receipt_no': 'RCP-2026-801',
              'amount': 1000.0,
              'payment_method': 'bKash',
              'receipt_url': 'http://localhost:8000/api/student/payments/801/receipt',
            }
          ],
        }));
      } else if (path == '/api/student/fees/701/pay') {
        req.response.headers.contentType = ContentType.json;
        if (body['idempotency_key'] == 'DUP-KEY') {
          req.response.statusCode = 409;
          req.response.write(jsonEncode({
            'success': false,
            'error_code': 'duplicate_transaction',
            'message': 'Duplicate payment blocked',
          }));
        } else {
          req.response.statusCode = 200;
          req.response.write(jsonEncode({
            'success': true,
            'verified': true,
            'receipt_no': 'RCP-2026-802',
            'transaction_id': 'BTX999888',
            'receipt_url': 'http://localhost:8000/api/student/payments/802/receipt',
            'message': 'Payment confirmed',
          }));
        }
      } else if (path == '/api/student/payments/801/receipt') {
        req.response.statusCode = 200;
        req.response.headers.contentType = ContentType.html;
        req.response.write('<html><body>Receipt RCP-2026-801 • Paid 1000</body></html>');
      } else {
        req.response.statusCode = 500;
        req.response.headers.contentType = ContentType.json;
        req.response.write(jsonEncode({'success': false, 'message': 'Server error'}));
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
    ApiService.currentAuthToken = 'token-701';
    ApiService.currentStudentId = 701;

    // 53 & 54 & 59: Real fee ledger loads with normalized production receipt URL
    final ledger = await ApiService.getStudentFeeLedger(studentId: 701);
    expect(ledger['success'], isTrue);
    expect(ledger['summary']['total_due'], 500.0);
    final receiptUrl = (ledger['payments'] as List).first['receipt_url'] as String;
    expect(receiptUrl, '$origin/api/student/payments/801/receipt');
    expect(receiptUrl.contains('localhost'), isFalse);

    // 55: Invalid mobile number rejected before calling server
    final badPhone = await ApiService.payStudentFee(
      feeId: 701,
      method: 'bKash',
      accountNumber: '12345',
      amount: 500,
    );
    expect(badPhone['success'], isFalse);

    // 57: Duplicate 409 returns success: false (never fakes local success!)
    final dupPay = await ApiService.payStudentFee(
      feeId: 701,
      method: 'bKash',
      accountNumber: '01718112233',
      amount: 500,
      idempotencyKey: 'DUP-KEY',
    );
    expect(dupPay['success'], isFalse);
    expect(dupPay['error_code'], 'duplicate_transaction');

    // 56: Server-confirmed payment succeeds with receipt_no
    final okPay = await ApiService.payStudentFee(
      feeId: 701,
      method: 'bKash',
      accountNumber: '01718112233',
      amount: 500,
      idempotencyKey: 'UNIQUE-KEY-1',
    );
    expect(okPay['success'], isTrue);
    expect(okPay['receipt_no'], 'RCP-2026-802');

    // 58: Download payment receipt saves real file locally
    final dl = await ApiService.downloadPaymentReceipt(receiptUrl, receiptNo: 'RCP-2026-801');
    expect(dl['success'], isTrue);
    expect(StudentOfflineSyncManager.hasDownloadedFile('receipt_RCP-2026-801'), isTrue);

    // 53 & 56: When server is unreachable, ledger & payment return success: false (NO demo/fake fallback!)
    await server.close(force: true);
    final offlineLedger = await ApiService.getStudentFeeLedger(studentId: 701);
    expect(offlineLedger['success'], isFalse);

    final offlinePay = await ApiService.payStudentFee(
      feeId: 701,
      method: 'bKash',
      accountNumber: '01718112233',
      amount: 500,
    );
    expect(offlinePay['success'], isFalse);
  });
}
