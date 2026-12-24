package com.bayzid.eshikkhateacher

import android.app.Activity
import android.content.Intent
import android.net.Uri
import android.provider.OpenableColumns
import android.util.Base64
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    companion object {
        private const val FILE_PICKER_CHANNEL = "com.bayzid.eshikkhateacher/file_picker"
        private const val REQUEST_PICK_MATERIAL_FILE = 49101
        private const val MAX_FILE_SIZE_BYTES = 10L * 1024L * 1024L
    }

    private var pendingPickerResult: MethodChannel.Result? = null

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, FILE_PICKER_CHANNEL)
            .setMethodCallHandler { call, result ->
                if (call.method == "pickFile") {
                    if (pendingPickerResult != null) {
                        result.error("BUSY", "Another file pick is in progress.", null)
                        return@setMethodCallHandler
                    }
                    val type = call.argument<String>("type") ?: "pdf"
                    pendingPickerResult = result
                    val intent = Intent(Intent.ACTION_OPEN_DOCUMENT).apply {
                        addCategory(Intent.CATEGORY_OPENABLE)
                        when (type) {
                            "image" -> this.type = "image/*"
                            "media" -> {
                                this.type = "*/*"
                                putExtra(
                                    Intent.EXTRA_MIME_TYPES,
                                    arrayOf("image/*", "application/pdf", "video/*")
                                )
                            }
                            else -> this.type = "application/pdf"
                        }
                    }
                    startActivityForResult(intent, REQUEST_PICK_MATERIAL_FILE)
                } else {
                    result.notImplemented()
                }
            }
    }

    @Deprecated("Deprecated in Java")
    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode != REQUEST_PICK_MATERIAL_FILE) return

        val callback = pendingPickerResult
        pendingPickerResult = null
        if (callback == null) return

        if (resultCode != Activity.RESULT_OK || data?.data == null) {
            callback.success(null)
            return
        }

        val uri: Uri = data.data!!
        try {
            var displayName = "material"
            contentResolver.query(uri, null, null, null, null)?.use { cursor ->
                val nameIndex = cursor.getColumnIndex(OpenableColumns.DISPLAY_NAME)
                if (cursor.moveToFirst() && nameIndex >= 0) {
                    displayName = cursor.getString(nameIndex) ?: displayName
                }
            }

            val bytes = contentResolver.openInputStream(uri)?.use { it.readBytes() }
            if (bytes == null || bytes.isEmpty()) {
                callback.error("EMPTY_FILE", "ফাঁকা ফাইল নির্বাচন করা হয়েছে।", null)
                return
            }
            if (bytes.size.toLong() > MAX_FILE_SIZE_BYTES) {
                callback.error("FILE_TOO_LARGE", "ফাইলের আকার সর্বোচ্চ ১০ মেগাবাইট (10 MB) হতে পারবে।", null)
                return
            }

            val mimeType = contentResolver.getType(uri) ?: ""
            val encoded = Base64.encodeToString(bytes, Base64.NO_WRAP)

            callback.success(
                mapOf(
                    "name" to displayName,
                    "mime" to mimeType,
                    "size_bytes" to bytes.size,
                    "base64" to encoded
                )
            )
        } catch (e: Exception) {
            callback.error("READ_FAILED", e.message ?: "ফাইল পড়তে সমস্যা হয়েছে।", null)
        }
    }
}
