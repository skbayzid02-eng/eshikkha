import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';

class PickedMaterialFile {
  final String name;
  final String mimeType;
  final String base64Data;
  final int sizeBytes;

  const PickedMaterialFile({
    required this.name,
    required this.mimeType,
    required this.base64Data,
    required this.sizeBytes,
  });

  String get humanSize {
    if (sizeBytes < 1024) return '$sizeBytes B';
    if (sizeBytes < 1024 * 1024) {
      return '${(sizeBytes / 1024).toStringAsFixed(1)} KB';
    }
    return '${(sizeBytes / (1024 * 1024)).toStringAsFixed(2)} MB';
  }
}

class MaterialFileValidationResult {
  final bool valid;
  final String? errorMessage;

  const MaterialFileValidationResult.ok()
      : valid = true,
        errorMessage = null;

  const MaterialFileValidationResult.error(this.errorMessage) : valid = false;
}

class MaterialFilePicker {
  static const int maxFileSizeBytes = 10 * 1024 * 1024; // 10 MB
  static const MethodChannel _channel = MethodChannel('com.bayzid.eshikkhateacher/file_picker');

  static const Set<String> allowedPdfExts = {'pdf'};
  static const Set<String> allowedImageExts = {'jpg', 'jpeg', 'png', 'webp', 'gif'};

  /// Optional test hook so widget/unit tests can supply real PDF/Image bytes without native Activity UI.
  @visibleForTesting
  static Future<PickedMaterialFile?> Function(String type)? debugOverridePicker;

  static MaterialFileValidationResult validate({
    required String materialType,
    required String fileName,
    required Uint8List bytes,
    String? mimeType,
  }) {
    if (bytes.isEmpty) {
      return const MaterialFileValidationResult.error('ফাঁকা ফাইল আপলোড করা যাবে না।');
    }
    if (bytes.length > maxFileSizeBytes) {
      return const MaterialFileValidationResult.error('ফাইলের আকার সর্বোচ্চ ১০ মেগাবাইট (10 MB) হতে পারবে।');
    }

    final trimmedName = fileName.trim();
    final ext = trimmedName.contains('.') ? trimmedName.split('.').last.toLowerCase() : '';
    final mime = (mimeType ?? '').trim().toLowerCase();

    if (materialType == 'pdf') {
      final hasPdfMagic = bytes.length >= 4 &&
          bytes[0] == 0x25 && // %
          bytes[1] == 0x50 && // P
          bytes[2] == 0x44 && // D
          bytes[3] == 0x46; // F
      if (!allowedPdfExts.contains(ext) || !hasPdfMagic) {
        return const MaterialFileValidationResult.error('শুধুমাত্র বৈধ PDF (.pdf) ফাইল নির্বাচন করুন।');
      }
      if (mime.isNotEmpty && mime != 'application/pdf') {
        return const MaterialFileValidationResult.error('অবৈধ PDF MIME ধরন।');
      }
      return const MaterialFileValidationResult.ok();
    }

    if (materialType == 'image') {
      if (!allowedImageExts.contains(ext)) {
        return const MaterialFileValidationResult.error('শুধুমাত্র বৈধ ছবি (JPG, PNG, WebP, GIF) নির্বাচন করুন।');
      }
      if (mime.isNotEmpty && !mime.startsWith('image/')) {
        return const MaterialFileValidationResult.error('অবৈধ ছবির ধরন।');
      }
      return const MaterialFileValidationResult.ok();
    }

    return const MaterialFileValidationResult.ok();
  }

  static String inferMimeType(String fileName, String fallbackType) {
    final ext = fileName.contains('.') ? fileName.split('.').last.toLowerCase() : '';
    return switch (ext) {
      'pdf' => 'application/pdf',
      'png' => 'image/png',
      'webp' => 'image/webp',
      'gif' => 'image/gif',
      'jpg' || 'jpeg' => 'image/jpeg',
      _ => fallbackType == 'pdf' ? 'application/pdf' : 'image/jpeg',
    };
  }

  static Future<PickedMaterialFile?> pickFromDevice(String materialType) async {
    if (debugOverridePicker != null) {
      return debugOverridePicker!(materialType);
    }
    if (kIsWeb || !Platform.isAndroid) {
      return null;
    }

    final raw = await _channel.invokeMapMethod<String, dynamic>('pickFile', {
      'type': materialType,
    });
    if (raw == null) return null;

    final name = (raw['name'] ?? '').toString().trim();
    final base64Str = (raw['base64'] ?? '').toString();
    final mime = (raw['mime'] ?? '').toString().trim();
    final size = raw['size_bytes'] is int ? raw['size_bytes'] as int : base64Decode(base64Str).length;

    return PickedMaterialFile(
      name: name.isNotEmpty ? name : (materialType == 'pdf' ? 'material.pdf' : 'material.jpg'),
      mimeType: mime.isNotEmpty ? mime : inferMimeType(name, materialType),
      base64Data: base64Str,
      sizeBytes: size,
    );
  }

  static Future<PickedMaterialFile?> readFromPath(String filePath, String materialType) async {
    final trimmed = filePath.trim();
    if (trimmed.isEmpty) return null;
    final file = File(trimmed);
    if (!await file.exists()) return null;

    final bytes = await file.readAsBytes();
    final name = file.uri.pathSegments.isNotEmpty ? file.uri.pathSegments.last : 'material';
    final mime = inferMimeType(name, materialType);

    final validation = validate(
      materialType: materialType,
      fileName: name,
      bytes: bytes,
      mimeType: mime,
    );
    if (!validation.valid) {
      throw FormatException(validation.errorMessage ?? 'অবৈধ ফাইল।');
    }

    return PickedMaterialFile(
      name: name,
      mimeType: mime,
      base64Data: base64Encode(bytes),
      sizeBytes: bytes.length,
    );
  }
}
