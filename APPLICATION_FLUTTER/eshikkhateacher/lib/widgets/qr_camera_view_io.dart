import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

Widget buildQrCameraView({
  required bool active,
  required void Function(String code) onCodeDetected,
  required void Function(String message) onCameraError,
}) {
  return _MobileQrCameraWidget(
    active: active,
    onCodeDetected: onCodeDetected,
    onCameraError: onCameraError,
  );
}

class _MobileQrCameraWidget extends StatefulWidget {
  final bool active;
  final void Function(String code) onCodeDetected;
  final void Function(String message) onCameraError;

  const _MobileQrCameraWidget({
    required this.active,
    required this.onCodeDetected,
    required this.onCameraError,
  });

  @override
  State<_MobileQrCameraWidget> createState() => _MobileQrCameraWidgetState();
}

class _MobileQrCameraWidgetState extends State<_MobileQrCameraWidget> {
  late final MobileScannerController _controller;
  String? _lastCode;
  DateTime? _lastDetectedAt;
  bool _torchOn = false;

  @override
  void initState() {
    super.initState();
    _controller = MobileScannerController(
      detectionSpeed: DetectionSpeed.normal,
      facing: CameraFacing.back,
      formats: const [BarcodeFormat.qrCode],
    );
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _handleDetect(BarcodeCapture capture) {
    if (!widget.active) return;
    for (final barcode in capture.barcodes) {
      final raw = barcode.rawValue?.trim();
      if (raw == null || raw.isEmpty) continue;

      final now = DateTime.now();
      if (_lastCode == raw &&
          _lastDetectedAt != null &&
          now.difference(_lastDetectedAt!).inMilliseconds < 2500) {
        return;
      }

      _lastCode = raw;
      _lastDetectedAt = now;
      widget.onCodeDetected(raw);
      return;
    }
  }

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(18),
      child: SizedBox(
        height: 270,
        width: double.infinity,
        child: Stack(
          fit: StackFit.expand,
          children: [
            MobileScanner(
              controller: _controller,
              onDetect: _handleDetect,
              errorBuilder: (context, error, child) {
                WidgetsBinding.instance.addPostFrameCallback((_) {
                  widget.onCameraError(
                    'ক্যামেরা চালু করা যায়নি: ${error.errorDetails?.message ?? error.errorCode.name}। ফোনের Camera Permission চালু করুন।',
                  );
                });
                return Container(
                  color: const Color(0xFF0F172A),
                  alignment: Alignment.center,
                  padding: const EdgeInsets.all(20),
                  child: const Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Icon(Icons.videocam_off_rounded, color: Color(0xFFF87171), size: 42),
                      SizedBox(height: 10),
                      Text(
                        'ক্যামেরা পারমিশন প্রয়োজন',
                        style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14),
                      ),
                    ],
                  ),
                );
              },
            ),

            // Viewfinder Frame Overlay
            Center(
              child: Container(
                width: 185,
                height: 185,
                decoration: BoxDecoration(
                  border: Border.all(color: const Color(0xFF34D399), width: 3),
                  borderRadius: BorderRadius.circular(18),
                ),
              ),
            ),

            // Top Controls (Torch & Camera Flip)
            Positioned(
              top: 10,
              right: 10,
              child: Row(
                children: [
                  Material(
                    color: Colors.black54,
                    shape: const CircleBorder(),
                    child: IconButton(
                      tooltip: 'ফ্ল্যাশলাইট',
                      icon: Icon(
                        _torchOn ? Icons.flash_on_rounded : Icons.flash_off_rounded,
                        color: _torchOn ? const Color(0xFFFDE047) : Colors.white,
                        size: 20,
                      ),
                      onPressed: () async {
                        await _controller.toggleTorch();
                        if (mounted) {
                          setState(() => _torchOn = !_torchOn);
                        }
                      },
                    ),
                  ),
                  const SizedBox(width: 6),
                  Material(
                    color: Colors.black54,
                    shape: const CircleBorder(),
                    child: IconButton(
                      tooltip: 'ক্যামেরা পরিবর্তন',
                      icon: const Icon(Icons.cameraswitch_rounded, color: Colors.white, size: 20),
                      onPressed: () => _controller.switchCamera(),
                    ),
                  ),
                ],
              ),
            ),

            // Bottom Hint Pill
            Positioned(
              bottom: 12,
              left: 16,
              right: 16,
              child: Center(
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                  decoration: BoxDecoration(
                    color: Colors.black.withValues(alpha: 0.65),
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: const Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.qr_code_scanner_rounded, color: Color(0xFF34D399), size: 15),
                      SizedBox(width: 6),
                      Flexible(
                        child: Text(
                          'QR কোড ক্যামেরার সামনে ধরুন — অটো হাজিরা হবে',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            color: Colors.white,
                            fontSize: 11,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
