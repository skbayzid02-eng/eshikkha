import 'dart:js_interop';
import 'dart:js_interop_unsafe';
import 'dart:ui_web' as ui_web;

import 'package:flutter/material.dart';

Widget buildQrCameraView({
  required bool active,
  required void Function(String code) onCodeDetected,
  required void Function(String message) onCameraError,
}) {
  return _WebQrCameraWidget(
    active: active,
    onCodeDetected: onCodeDetected,
    onCameraError: onCameraError,
  );
}

class _WebQrCameraWidget extends StatefulWidget {
  final bool active;
  final void Function(String code) onCodeDetected;
  final void Function(String message) onCameraError;

  const _WebQrCameraWidget({
    required this.active,
    required this.onCodeDetected,
    required this.onCameraError,
  });

  @override
  State<_WebQrCameraWidget> createState() => _WebQrCameraWidgetState();
}

class _WebQrCameraWidgetState extends State<_WebQrCameraWidget> {
  static int _counter = 0;
  late final String _viewType;

  @override
  void initState() {
    super.initState();
    _counter++;
    _viewType = 'eshikkha-qr-camera-$_counter';

    ui_web.platformViewRegistry.registerViewFactory(_viewType, (int _) {
      final bridge = _getBridge();
      if (bridge != null) {
        final el = bridge.callMethod<JSObject>('getOrCreateContainer'.toJS, _viewType.toJS);
        return el;
      }
      return JSObject();
    });

    if (widget.active) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _startCamera());
    }
  }

  @override
  void didUpdateWidget(covariant _WebQrCameraWidget oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.active && !oldWidget.active) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _startCamera());
    } else if (!widget.active && oldWidget.active) {
      _stopCamera();
    }
  }

  @override
  void dispose() {
    _stopCamera();
    super.dispose();
  }

  JSObject? _getBridge() {
    final obj = globalContext['eShikkhaQrScanner'];
    if (obj != null && obj.isA<JSObject>()) {
      return obj as JSObject;
    }
    return null;
  }

  void _startCamera() {
    final bridge = _getBridge();
    if (bridge == null) {
      widget.onCameraError('QR স্ক্যানার ব্রিজ লোড হয়নি। পেজটি রিফ্রেশ করে আবার চেষ্টা করুন।');
      return;
    }

    final onCodeJs = ((JSString code) {
      if (mounted) {
        widget.onCodeDetected(code.toDart);
      }
    }).toJS;

    final onErrorJs = ((JSString msg) {
      if (mounted) {
        widget.onCameraError(msg.toDart);
      }
    }).toJS;

    bridge.callMethod<JSAny?>('start'.toJS, _viewType.toJS, onCodeJs, onErrorJs);
  }

  void _stopCamera() {
    final bridge = _getBridge();
    bridge?.callMethod<JSAny?>('stop'.toJS, _viewType.toJS);
  }

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(18),
      child: SizedBox(
        height: 290,
        width: double.infinity,
        child: HtmlElementView(viewType: _viewType),
      ),
    );
  }
}
