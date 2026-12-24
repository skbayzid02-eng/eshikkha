import 'complaint_file_picker_stub.dart'
    if (dart.library.io) 'complaint_file_picker_io.dart'
    if (dart.library.js_interop) 'complaint_file_picker_web.dart' as impl;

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

  Map<String, dynamic> toUploadJson() => {
        'name': name,
        'mime': mime,
        'data': base64Data,
      };
}

bool get supportsBrowserFilePicker => impl.supportsBrowserFilePicker;

Future<PickedComplaintFile?> pickComplaintFileFromDevice() {
  return impl.pickComplaintFileFromDevice();
}

Future<PickedComplaintFile?> readComplaintFileFromPath(String filePath) {
  return impl.readComplaintFileFromPath(filePath);
}
