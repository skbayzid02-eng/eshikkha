import 'dart:convert';
import 'package:flutter/material.dart';

/// Pure-Dart ISO/IEC 18004 Byte-Mode QR Code renderer (Error Correction Level M, Versions 1-5).
/// Zero external packages, 100% offline, scannable by any camera/QR reader.
class QrCodeWidget extends StatelessWidget {
  final String data;
  final double size;
  final Color foregroundColor;
  final Color backgroundColor;

  const QrCodeWidget({
    super.key,
    required this.data,
    this.size = 220,
    this.foregroundColor = const Color(0xFF0F172A),
    this.backgroundColor = Colors.white,
  });

  @override
  Widget build(BuildContext context) {
    final matrix = _QrEncoder.encode(data);
    return Container(
      width: size,
      height: size,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: backgroundColor,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: CustomPaint(
        painter: _QrPainter(
          data: data,
          matrix: matrix,
          foregroundColor: foregroundColor,
          backgroundColor: backgroundColor,
        ),
      ),
    );
  }
}

class _QrPainter extends CustomPainter {
  final String data;
  final List<List<bool>> matrix;
  final Color foregroundColor;
  final Color backgroundColor;

  const _QrPainter({
    required this.data,
    required this.matrix,
    required this.foregroundColor,
    required this.backgroundColor,
  });

  @override
  void paint(Canvas canvas, Size size) {
    final n = matrix.length;
    if (n == 0) return;

    final bgPaint = Paint()..color = backgroundColor;
    canvas.drawRect(Offset.zero & size, bgPaint);

    // ISO/IEC 18004 standard 4-module quiet zone around the symbol
    final totalModules = n + 8;
    final moduleSize = size.shortestSide / totalModules;
    final offsetX = (size.width - moduleSize * totalModules) / 2;
    final offsetY = (size.height - moduleSize * totalModules) / 2;

    final fgPaint = Paint()
      ..color = foregroundColor
      ..style = PaintingStyle.fill;

    for (int r = 0; r < n; r++) {
      for (int c = 0; c < n; c++) {
        if (matrix[r][c]) {
          canvas.drawRect(
            Rect.fromLTWH(
              offsetX + (c + 4) * moduleSize,
              offsetY + (r + 4) * moduleSize,
              moduleSize + 0.35,
              moduleSize + 0.35,
            ),
            fgPaint,
          );
        }
      }
    }
  }

  @override
  bool shouldRepaint(covariant _QrPainter oldDelegate) =>
      oldDelegate.data != data ||
      oldDelegate.foregroundColor != foregroundColor ||
      oldDelegate.backgroundColor != backgroundColor;
}

class _QrVersionSpec {
  final int version;
  final int size;
  final int totalDataCodewords;
  final int numBlocks;
  final int ecPerBlock;
  final List<int> alignCenters;

  const _QrVersionSpec({
    required this.version,
    required this.size,
    required this.totalDataCodewords,
    required this.numBlocks,
    required this.ecPerBlock,
    required this.alignCenters,
  });
}

class _QrEncoder {
  // Error Correction Level M specs (ISO/IEC 18004 Table 9)
  static const List<_QrVersionSpec> _specs = [
    _QrVersionSpec(version: 1, size: 21, totalDataCodewords: 16, numBlocks: 1, ecPerBlock: 10, alignCenters: []),
    _QrVersionSpec(version: 2, size: 25, totalDataCodewords: 28, numBlocks: 1, ecPerBlock: 16, alignCenters: [6, 18]),
    _QrVersionSpec(version: 3, size: 29, totalDataCodewords: 44, numBlocks: 1, ecPerBlock: 26, alignCenters: [6, 22]),
    _QrVersionSpec(version: 4, size: 33, totalDataCodewords: 64, numBlocks: 2, ecPerBlock: 18, alignCenters: [6, 26]),
    _QrVersionSpec(version: 5, size: 37, totalDataCodewords: 86, numBlocks: 2, ecPerBlock: 24, alignCenters: [6, 30]),
  ];

  // ISO/IEC 18004 Format Info strings for EC Level M (00), masks 0..7
  static const List<int> _formatInfoM = [
    0x5412,
    0x5125,
    0x5E7C,
    0x5B4B,
    0x45F9,
    0x40CE,
    0x4F97,
    0x4AA0,
  ];

  static final List<int> _gfExp = _buildGfExp();
  static final List<int> _gfLog = _buildGfLog();

  static List<int> _buildGfExp() {
    final exp = List<int>.filled(512, 0);
    int x = 1;
    for (int i = 0; i < 255; i++) {
      exp[i] = x;
      x <<= 1;
      if ((x & 0x100) != 0) x ^= 0x11D;
    }
    for (int i = 255; i < 512; i++) {
      exp[i] = exp[i - 255];
    }
    return exp;
  }

  static List<int> _buildGfLog() {
    final log = List<int>.filled(256, 0);
    for (int i = 0; i < 255; i++) {
      log[_gfExp[i]] = i;
    }
    return log;
  }

  static int _gfMul(int a, int b) {
    if (a == 0 || b == 0) return 0;
    return _gfExp[_gfLog[a] + _gfLog[b]];
  }

  static List<int> _rsCompute(List<int> data, int ecLen) {
    List<int> gen = [1];
    for (int i = 0; i < ecLen; i++) {
      final next = List<int>.filled(gen.length + 1, 0);
      final root = _gfExp[i];
      for (int j = 0; j < gen.length; j++) {
        next[j] ^= gen[j];
        next[j + 1] ^= _gfMul(gen[j], root);
      }
      gen = next;
    }

    final res = List<int>.filled(ecLen, 0);
    for (final byte in data) {
      final factor = byte ^ res[0];
      for (int i = 0; i < ecLen - 1; i++) {
        res[i] = res[i + 1];
      }
      res[ecLen - 1] = 0;
      if (factor != 0) {
        for (int i = 0; i < ecLen; i++) {
          res[i] ^= _gfMul(gen[i + 1], factor);
        }
      }
    }
    return res;
  }

  static List<List<bool>> encode(String text) {
    final bytes = utf8.encode(text);
    _QrVersionSpec spec = _specs.last;
    for (final s in _specs) {
      if (bytes.length + 2 <= s.totalDataCodewords) {
        spec = s;
        break;
      }
    }

    final maxBytes = spec.totalDataCodewords - 2;
    final payload = bytes.length > maxBytes ? bytes.sublist(0, maxBytes) : bytes;

    // Build bit buffer: Mode 0100 (Byte), 8-bit length, payload bytes, terminator, pad bytes
    final bits = <int>[];
    void pushBits(int value, int count) {
      for (int i = count - 1; i >= 0; i--) {
        bits.add((value >> i) & 1);
      }
    }

    pushBits(0x4, 4); // Byte mode
    pushBits(payload.length, 8);
    for (final b in payload) {
      pushBits(b, 8);
    }

    final totalDataBits = spec.totalDataCodewords * 8;
    final termLen = (totalDataBits - bits.length).clamp(0, 4);
    pushBits(0, termLen);
    while (bits.length % 8 != 0) {
      bits.add(0);
    }

    final dataCodewords = <int>[];
    for (int i = 0; i < bits.length; i += 8) {
      int val = 0;
      for (int j = 0; j < 8; j++) {
        val = (val << 1) | bits[i + j];
      }
      dataCodewords.add(val);
    }

    const padBytes = [0xEC, 0x11];
    int padIdx = 0;
    while (dataCodewords.length < spec.totalDataCodewords) {
      dataCodewords.add(padBytes[padIdx % 2]);
      padIdx++;
    }

    // Split into blocks & compute Reed-Solomon EC codewords
    final blockSize = spec.totalDataCodewords ~/ spec.numBlocks;
    final dataBlocks = <List<int>>[];
    final ecBlocks = <List<int>>[];

    for (int b = 0; b < spec.numBlocks; b++) {
      final block = dataCodewords.sublist(b * blockSize, (b + 1) * blockSize);
      dataBlocks.add(block);
      ecBlocks.add(_rsCompute(block, spec.ecPerBlock));
    }

    // Interleave data then EC codewords
    final finalCodewords = <int>[];
    for (int i = 0; i < blockSize; i++) {
      for (final blk in dataBlocks) {
        finalCodewords.add(blk[i]);
      }
    }
    for (int i = 0; i < spec.ecPerBlock; i++) {
      for (final ec in ecBlocks) {
        finalCodewords.add(ec[i]);
      }
    }

    final n = spec.size;
    final modules = List.generate(n, (_) => List<bool>.filled(n, false));
    final isFunction = List.generate(n, (_) => List<bool>.filled(n, false));

    void setFunc(int r, int c, bool dark) {
      if (r < 0 || r >= n || c < 0 || c >= n) return;
      modules[r][c] = dark;
      isFunction[r][c] = true;
    }

    void drawFinder(int top, int left) {
      for (int dr = -1; dr <= 7; dr++) {
        for (int dc = -1; dc <= 7; dc++) {
          final r = top + dr;
          final c = left + dc;
          if (r < 0 || r >= n || c < 0 || c >= n) continue;
          final dark = (dr >= 0 && dr <= 6 && dc >= 0 && dc <= 6) &&
              (dr == 0 || dr == 6 || dc == 0 || dc == 6 || (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4));
          setFunc(r, c, dark);
        }
      }
    }

    // 1. Finder patterns
    drawFinder(0, 0);
    drawFinder(0, n - 7);
    drawFinder(n - 7, 0);

    // 2. Timing patterns
    for (int i = 8; i < n - 8; i++) {
      setFunc(6, i, i % 2 == 0);
      setFunc(i, 6, i % 2 == 0);
    }

    // 3. Alignment patterns
    for (final r in spec.alignCenters) {
      for (final c in spec.alignCenters) {
        if (isFunction[r][c]) continue;
        for (int dr = -2; dr <= 2; dr++) {
          for (int dc = -2; dc <= 2; dc++) {
            final dark = dr.abs() == 2 || dc.abs() == 2 || (dr == 0 && dc == 0);
            setFunc(r + dr, c + dc, dark);
          }
        }
      }
    }

    // 4. Dark module & reserve format info areas
    setFunc(4 * spec.version + 9, 8, true);
    for (int i = 0; i < 9; i++) {
      if (i != 6) {
        isFunction[8][i] = true;
        isFunction[i][8] = true;
      }
    }
    for (int i = 0; i < 8; i++) {
      isFunction[8][n - 1 - i] = true;
      isFunction[n - 1 - i][8] = true;
    }

    // 5. Place data bits in zig-zag order
    int bitIndex = 0;
    final totalBits = finalCodewords.length * 8;
    bool upward = true;

    for (int right = n - 1; right >= 1; right -= 2) {
      if (right == 6) right = 5;
      for (int vert = 0; vert < n; vert++) {
        final r = upward ? (n - 1 - vert) : vert;
        for (int j = 0; j < 2; j++) {
          final c = right - j;
          if (isFunction[r][c]) continue;
          bool dark = false;
          if (bitIndex < totalBits) {
            final byte = finalCodewords[bitIndex >> 3];
            dark = ((byte >> (7 - (bitIndex & 7))) & 1) == 1;
            bitIndex++;
          }
          // Apply Mask 0: (r + c) % 2 == 0
          if ((r + c) % 2 == 0) {
            dark = !dark;
          }
          modules[r][c] = dark;
        }
      }
      upward = !upward;
    }

    // 6. Write Format Info for Level M, Mask 0
    final fmt = _formatInfoM[0];
    for (int i = 0; i <= 5; i++) {
      modules[8][i] = ((fmt >> (14 - i)) & 1) == 1;
    }
    modules[8][7] = ((fmt >> 8) & 1) == 1;
    modules[8][8] = ((fmt >> 7) & 1) == 1;
    modules[7][8] = ((fmt >> 6) & 1) == 1;
    for (int i = 0; i <= 5; i++) {
      modules[5 - i][8] = ((fmt >> (5 - i)) & 1) == 1;
    }

    for (int i = 0; i < 8; i++) {
      modules[8][n - 1 - i] = ((fmt >> i) & 1) == 1;
    }
    for (int i = 0; i < 7; i++) {
      modules[n - 1 - i][8] = ((fmt >> (14 - i)) & 1) == 1;
    }

    return modules;
  }
}
