import 'package:flutter/foundation.dart';

import 'complaint_file_picker_stub.dart'
    if (dart.library.io) 'complaint_file_picker_io.dart'
    if (dart.library.js_interop) 'complaint_file_picker_web.dart' as impl;

const int kMaxComplaintAttachments = 5;
const int kMaxComplaintFileBytes = 10 * 1024 * 1024; // 10 MB per file
const int kMaxTotalComplaintBytes = 20 * 1024 * 1024; // 20 MB total across all attachments

const Set<String> kAllowedComplaintExtensions = {
  'jpg',
  'jpeg',
  'png',
  'webp',
  'gif',
  'pdf',
  'mp4',
  'mov',
  'webm',
  '3gp',
  'mkv',
};

class PickedComplaintFile {
  final String name;
  final String mime;
  final String base64Data;
  final int sizeBytes;

  const PickedComplaintFile({
    required this.name,
    required this.mime,
    required this.base64Data,
    required this.sizeBytes,
  });

  bool get isImage => mime.startsWith('image/');
  bool get isVideo => mime.startsWith('video/');
  bool get isPdf => mime == 'application/pdf' || name.toLowerCase().endsWith('.pdf');

  Map<String, dynamic> toUploadJson() => {
        'name': name,
        'mime': mime,
        'data': base64Data,
      };
}

@visibleForTesting
Future<PickedComplaintFile?> Function()? debugOverrideComplaintPicker;

bool get supportsBrowserFilePicker => impl.supportsBrowserFilePicker;

Future<PickedComplaintFile?> pickComplaintFileFromDevice() {
  if (debugOverrideComplaintPicker != null) {
    return debugOverrideComplaintPicker!();
  }
  return impl.pickComplaintFileFromDevice();
}

Future<PickedComplaintFile?> readComplaintFileFromPath(String filePath) {
  return impl.readComplaintFileFromPath(filePath);
}
