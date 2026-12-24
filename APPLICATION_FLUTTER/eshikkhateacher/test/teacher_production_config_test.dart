import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test('Items 230-238: Android production config enforces HTTPS, e-Shikkha Teacher label, release keystore wiring, R8 & version', () {
    final manifest = File('android/app/src/main/AndroidManifest.xml').readAsStringSync();
    expect(manifest, contains('android:label="e-Shikkha Teacher"'));
    expect(manifest, contains('android:usesCleartextTraffic="false"'));
    expect(manifest, contains('android:networkSecurityConfig="@xml/network_security_config"'));
    expect(manifest, contains('android.permission.CAMERA'));
    expect(manifest, contains('android.permission.POST_NOTIFICATIONS'));

    final netConfig = File('android/app/src/main/res/xml/network_security_config.xml').readAsStringSync();
    expect(netConfig, contains('cleartextTrafficPermitted="false"'));

    final gradle = File('android/app/build.gradle.kts').readAsStringSync();
    expect(gradle, contains('key.properties'));
    expect(gradle, contains('isMinifyEnabled = true'));
    expect(gradle, contains('isShrinkResources = true'));

    final pubspec = File('pubspec.yaml').readAsStringSync();
    expect(pubspec, contains('version: 1.1.0+2'));
    expect(pubspec, contains('firebase_core:'));
    expect(pubspec, contains('firebase_messaging:'));

    final readme = File('README.md').readAsStringSync();
    expect(readme, contains('e-Shikkha Teacher Mobile App'));
    expect(readme, contains('ESHIKKHA_API_ORIGIN=https://eshikkha.edu.bd'));
  });
}
