import 'dart:convert';
import 'dart:io';

import 'complaint_file_picker.dart';

bool get supportsBrowserFilePicker => false;

Future<PickedComplaintFile?> pickComplaintFileFromDevice() async => null;

Future<PickedComplaintFile?> readComplaintFileFromPath(String filePath) async {
  final trimmed = filePath.trim();
  if (trimmed.isEmpty) return null;
  final file = File(trimmed);
  if (!await file.exists()) return null;

  final bytes = await file.readAsBytes();
  if (bytes.isEmpty || bytes.length > 25 * 1024 * 1024) return null;

  final name = file.uri.pathSegments.isNotEmpty ? file.uri.pathSegments.last : 'attachment.bin';
  final ext = name.contains('.') ? name.split('.').last.toLowerCase() : '';
  final mime = switch (ext) {
    'jpg' || 'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    'gif' => 'image/gif',
    'mp4' => 'video/mp4',
    'mov' => 'video/quicktime',
    'webm' => 'video/webm',
    '3gp' => 'video/3gpp',
    'mkv' => 'video/x-matroska',
    'avi' => 'video/x-msvideo',
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    _ => 'application/octet-stream',
  };

  return PickedComplaintFile(
    name: name,
    mime: mime,
    base64Data: base64Encode(bytes),
    sizeBytes: bytes.length,
  );
}
