import 'package:eshikkhastudent/services/secure_token_storage.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('SecureTokenStorage encrypts and authenticates offline payload with HMAC-SHA256', () {
    const plain = '{"student_name":"Rahim","guardian_phone":"01711223344","pending":"homework"}';

    final encrypted = SecureTokenStorage.encryptPayload(plain);
    expect(encrypted.startsWith('encv2:'), isTrue);
    expect(encrypted.contains('Rahim'), isFalse);
    expect(encrypted.contains('01711223344'), isFalse);

    final decrypted = SecureTokenStorage.decryptPayload(encrypted);
    expect(decrypted, equals(plain));

    // Tampered ciphertext must fail HMAC verification and return null
    final tampered = '${encrypted.substring(0, encrypted.length - 1)}${encrypted.endsWith('0') ? '1' : '0'}';
    expect(SecureTokenStorage.decryptPayload(tampered), isNull);
  });
}
