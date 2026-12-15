import 'package:flutter/material.dart';

Widget buildQrCameraView({
  required bool active,
  required void Function(String code) onCodeDetected,
  required void Function(String message) onCameraError,
}) {
  return Container(
    height: 220,
    alignment: Alignment.center,
    padding: const EdgeInsets.all(20),
    decoration: BoxDecoration(
      color: const Color(0xFF0F172A),
      borderRadius: BorderRadius.circular(18),
    ),
    child: const Column(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Icon(Icons.qr_code_scanner, color: Color(0xFF34D399), size: 48),
        SizedBox(height: 12),
        Text(
          'লাইভ ক্যামেরা স্ক্যান ওয়েব ব্রাউজারে (Chrome/Edge) সরাসরি কাজ করে।',
          textAlign: TextAlign.center,
          style: TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w600),
        ),
        SizedBox(height: 6),
        Text(
          'এই ডিভাইসে নিচের স্ক্যানার / ভর্তি নম্বর বক্স ব্যবহার করে সাথে সাথে হাজিরা নিন।',
          textAlign: TextAlign.center,
          style: TextStyle(color: Color(0xFF94A3B8), fontSize: 11),
        ),
      ],
    ),
  );
}
