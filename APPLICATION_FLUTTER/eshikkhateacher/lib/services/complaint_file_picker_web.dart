import 'dart:async';
import 'dart:js_interop';
import 'dart:js_interop_unsafe';

import 'complaint_file_picker.dart';

bool get supportsBrowserFilePicker => true;

Future<PickedComplaintFile?> pickComplaintFileFromDevice() async {
  final completer = Completer<PickedComplaintFile?>();
  try {
    final doc = globalContext['document'] as JSObject?;
    if (doc == null) return null;

    final input = doc.callMethod<JSObject>('createElement'.toJS, 'input'.toJS);
    input['type'] = 'file'.toJS;
    input['accept'] = 'image/*,video/*,.pdf,.doc,.docx'.toJS;

    final onChange = ((JSAny? _) {
      try {
        final files = input['files'] as JSObject?;
        if (files == null) {
          if (!completer.isCompleted) completer.complete(null);
          return;
        }
        final lengthProp = files['length'];
        final len = (lengthProp != null && lengthProp.isA<JSNumber>())
            ? (lengthProp as JSNumber).toDartInt
            : 0;
        if (len == 0) {
          if (!completer.isCompleted) completer.complete(null);
          return;
        }

        final file = files.callMethod<JSObject?>('item'.toJS, 0.toJS);
        if (file == null) {
          if (!completer.isCompleted) completer.complete(null);
          return;
        }

        final name = (file['name'] as JSString?)?.toDart ?? 'attachment.bin';
        final mime = (file['type'] as JSString?)?.toDart ?? 'application/octet-stream';
        final sizeProp = file['size'];
        final size = (sizeProp != null && sizeProp.isA<JSNumber>())
            ? (sizeProp as JSNumber).toDartInt
            : 0;

        if (size <= 0 || size > 25 * 1024 * 1024) {
          if (!completer.isCompleted) completer.complete(null);
          return;
        }

        final readerCtor = globalContext['FileReader'] as JSFunction?;
        if (readerCtor == null) {
          if (!completer.isCompleted) completer.complete(null);
          return;
        }
        final reader = readerCtor.callAsConstructor<JSObject>();
        reader['onload'] = ((JSAny? _) {
          final result = (reader['result'] as JSString?)?.toDart ?? '';
          if (!completer.isCompleted) {
            completer.complete(
              result.isEmpty
                  ? null
                  : PickedComplaintFile(
                      name: name,
                      mime: mime.isEmpty ? 'application/octet-stream' : mime,
                      base64Data: result,
                      sizeBytes: size,
                    ),
            );
          }
        }).toJS;
        reader['onerror'] = ((JSAny? _) {
          if (!completer.isCompleted) completer.complete(null);
        }).toJS;
        reader.callMethod<JSAny?>('readAsDataURL'.toJS, file);
      } catch (_) {
        if (!completer.isCompleted) completer.complete(null);
      }
    }).toJS;

    input['onchange'] = onChange;
    input.callMethod<JSAny?>('click'.toJS);
  } catch (_) {
    if (!completer.isCompleted) completer.complete(null);
  }

  return completer.future.timeout(
    const Duration(minutes: 2),
    onTimeout: () => null,
  );
}

Future<PickedComplaintFile?> readComplaintFileFromPath(String filePath) async => null;
