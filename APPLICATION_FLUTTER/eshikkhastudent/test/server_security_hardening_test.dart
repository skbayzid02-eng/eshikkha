import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:eshikkhastudent/services/api_service.dart';
import 'package:eshikkhastudent/services/secure_token_storage.dart';
import 'package:eshikkhastudent/services/student_offline_sync_manager.dart';

void main() {
  setUp(() {
    ApiService.clearSession();
    ApiService.setServerOrigin(ApiService.productionServerOrigin);
  });

  tearDown(() {
    ApiService.clearSession();
    ApiService.setServerOrigin(ApiService.productionServerOrigin);
  });

  test('Items 83, 84 & 86: Production HTTPS domain default; rejects LAN IPs & .test domains in strict mode', () {
    // Default origin is production HTTPS domain, never 192.168.0.7 or eshikkha.test
    expect(ApiService.productionServerOrigin.startsWith('https://'), isTrue);
    expect(ApiService.productionServerOrigin.contains('192.168.'), isFalse);
    expect(ApiService.productionServerOrigin.contains('eshikkha.test'), isFalse);

    // Production HTTPS validator rejects local IPs, .test domains, and plain HTTP
    expect(
      ApiService.isAllowedServerOrigin('http://192.168.0.7/eshikkha/public', enforceProductionHttps: true),
      isFalse,
    );
    expect(
      ApiService.isAllowedServerOrigin('http://eshikkha.test', enforceProductionHttps: true),
      isFalse,
    );
    expect(
      ApiService.isAllowedServerOrigin('http://eshikkha.edu.bd', enforceProductionHttps: true),
      isFalse,
    );
    expect(
      ApiService.isAllowedServerOrigin('https://eshikkha.edu.bd', enforceProductionHttps: true),
      isTrue,
    );
    expect(
      ApiService.setServerOrigin('http://192.168.0.7/eshikkha/public', enforceProductionHttps: true),
      isFalse,
    );
    expect(
      ApiService.setServerOrigin('https://portal.eshikkha.edu.bd', enforceProductionHttps: true),
      isTrue,
    );
    expect(ApiService.serverOrigin, 'https://portal.eshikkha.edu.bd');
  });

  test('Item 85: AndroidManifest disables cleartext HTTP and references network_security_config', () {
    final manifest = File('android/app/src/main/AndroidManifest.xml').readAsStringSync();
    expect(manifest.contains('android:usesCleartextTraffic="false"'), isTrue);
    expect(manifest.contains('android:usesCleartextTraffic="true"'), isFalse);
    expect(manifest.contains('android:networkSecurityConfig="@xml/network_security_config"'), isTrue);

    final netSec = File('android/app/src/main/res/xml/network_security_config.xml').readAsStringSync();
    expect(netSec.contains('cleartextTrafficPermitted="false"'), isTrue);
  });

  test('Item 87: API token is encrypted in SecureTokenStorage, never stored plaintext in store.json', () {
    const secretToken = '99|SuperSecretProductionBearerTokenXYZ';
    ApiService.currentAuthToken = secretToken;
    ApiService.currentStudentId = 77;
    ApiService.saveSession();

    // Plaintext token must NOT exist in general StudentOfflineSyncManager store
    expect(StudentOfflineSyncManager.readString('student_session_auth_token_v1'), isNull);

    // Raw vault file must NOT contain plaintext token
    final rawVault = SecureTokenStorage.readRawVaultForTesting();
    expect(rawVault, isNotNull);
    expect(rawVault!.startsWith('v2:'), isTrue);
    expect(rawVault.contains(secretToken), isFalse);

    // Clearing memory cache and re-initializing session restores exact token from encrypted vault
    SecureTokenStorage.clearMemoryCacheForTesting();
    ApiService.initSession();
    expect(ApiService.currentAuthToken, secretToken);

    // Logout wipes encrypted vault completely
    ApiService.clearSession();
    expect(SecureTokenStorage.readToken(), isNull);
    expect(SecureTokenStorage.readRawVaultForTesting(), isNull);
  });
}
