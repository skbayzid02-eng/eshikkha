import 'package:flutter/material.dart';

import 'qr_camera_view_stub.dart'
    if (dart.library.js_interop) 'qr_camera_view_web.dart'
    if (dart.library.io) 'qr_camera_view_io.dart' as impl;

class QrCameraView extends StatelessWidget {
  final bool active;
  final void Function(String code) onCodeDetected;
  final void Function(String message) onCameraError;

  const QrCameraView({
    super.key,
    required this.active,
    required this.onCodeDetected,
    required this.onCameraError,
  });

  @override
  Widget build(BuildContext context) {
    return impl.buildQrCameraView(
      active: active,
      onCodeDetected: onCodeDetected,
      onCameraError: onCameraError,
    );
  }
}
