import 'dart:convert';
import 'dart:io';

import 'package:flutter/services.dart';

import 'complaint_file_picker.dart';

const MethodChannel _nativePickerChannel = MethodChannel('com.bayzid.eshikkhateacher/file_picker');

bool get supportsBrowserFilePicker => Platform.isAndroid;

String _mimeForExtension(String ext) {
  return switch (ext) {
    'jpg' || 'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    'gif' => 'image/gif',
    'mp4' => 'video/mp4',
    'mov' => 'video/quicktime',
    'webm' => 'video/webm',
    '3gp' => 'video/3gpp',
    'mkv' => 'video/x-matroska',
    'pdf' => 'application/pdf',
    _ => 'application/octet-stream',
  };
}

Future<PickedComplaintFile?> pickComplaintFileFromDevice() async {
  if (!Platform.isAndroid) return null;

  final raw = await _nativePickerChannel.invokeMapMethod<String, dynamic>('pickFile', {
    'type': 'media',
  });
  if (raw == null) return null;

  final name = (raw['name'] ?? '').toString().trim();
  final base64Str = (raw['base64'] ?? '').toString();
  if (base64Str.isEmpty) return null;

  final ext = name.contains('.') ? name.split('.').last.toLowerCase() : '';
  if (!kAllowedComplaintExtensions.contains(ext)) {
    throw const FormatException('শুধুমাত্র ছবি (JPG/PNG/WebP), PDF বা ভিডিও (MP4/WebM/MOV) সংযুক্ত করা যাবে।');
  }

  final sizeBytes = raw['size_bytes'] is int ? raw['size_bytes'] as int : base64Decode(base64Str).length;
  if (sizeBytes <= 0 || sizeBytes > kMaxComplaintFileBytes) {
    throw const FormatException('প্রতিটি ফাইলের আকার সর্বোচ্চ ১০ মেগাবাইট (10 MB) হতে পারবে।');
  }

  final rawMime = (raw['mime'] ?? '').toString().trim();
  final mime = rawMime.isNotEmpty ? rawMime : _mimeForExtension(ext);

  return PickedComplaintFile(
    name: name.isNotEmpty ? name : 'attachment.$ext',
    mime: mime,
    base64Data: base64Str,
    sizeBytes: sizeBytes,
  );
}

Future<PickedComplaintFile?> readComplaintFileFromPath(String filePath) async {
  final trimmed = filePath.trim();
  if (trimmed.isEmpty) return null;
  final file = File(trimmed);
  if (!await file.exists()) return null;

  final bytes = await file.readAsBytes();
  if (bytes.isEmpty || bytes.length > kMaxComplaintFileBytes) return null;

  final name = file.uri.pathSegments.isNotEmpty ? file.uri.pathSegments.last : 'attachment.bin';
  final ext = name.contains('.') ? name.split('.').last.toLowerCase() : '';
  if (!kAllowedComplaintExtensions.contains(ext)) return null;

  return PickedComplaintFile(
    name: name,
    mime: _mimeForExtension(ext),
    base64Data: base64Encode(bytes),
    sizeBytes: bytes.length,
  );
}
