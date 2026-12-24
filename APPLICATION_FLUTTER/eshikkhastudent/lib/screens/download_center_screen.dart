import 'package:flutter/material.dart';

import '../localization/app_localizations.dart';
import '../models/student_hub_models.dart';
import '../services/api_service.dart';
import '../services/student_offline_sync_manager.dart';
import '../widgets/offline_sync_banner.dart';

class DownloadCenterScreen extends StatefulWidget {
  final int studentId;
  final String className;

  const DownloadCenterScreen({
    super.key,
    required this.studentId,
    required this.className,
  });

  @override
  State<DownloadCenterScreen> createState() => _DownloadCenterScreenState();
}

class _DownloadCenterScreenState extends State<DownloadCenterScreen> {
  late List<DownloadResourceItem> _resources;
  String _selectedCategory = 'all';
  bool _onlyDownloaded = false;
  String _search = '';
  final Set<String> _downloadingIds = {};
  final Set<String> _downloadedIds = {};

  @override
  void initState() {
    super.initState();
    _resources = ApiService.getDownloadResources(studentId: widget.studentId);
    _scanDownloadedFiles();
    _loadServerMaterials();
  }

  Future<void> _loadServerMaterials() async {
    final serverMaterials = await ApiService.fetchTeachingMaterials(studentId: widget.studentId);
    if (!mounted || serverMaterials.isEmpty) return;
    setState(() {
      final existingIds = _resources.map((r) => r.id).toSet();
      final fresh = serverMaterials.where((m) => !existingIds.contains(m.id)).toList();
      _resources = [...fresh, ..._resources];
      _scanDownloadedFiles();
    });
  }

  void _scanDownloadedFiles() {
    _downloadedIds.clear();
    for (final item in _resources) {
      if (StudentOfflineSyncManager.hasDownloadedFile(item.id)) {
        _downloadedIds.add(item.id);
      }
    }
  }

  Future<void> _downloadItem(DownloadResourceItem item) async {
    if (_downloadingIds.contains(item.id)) return;
    if (item.id.trim().isEmpty || item.id.contains('..')) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          behavior: SnackBarBehavior.floating,
          backgroundColor: Color(0xFFDC2626),
          content: Text('অবৈধ ফাইল আইডি — ডাউনলোড বাতিল করা হয়েছে।'),
        ),
      );
      return;
    }
    setState(() => _downloadingIds.add(item.id));
    try {
      String content = '${item.title}\nবিষয়: ${item.subject}\nধরন: ${item.fileType}\nপ্রকাশক: ${item.uploadedBy}\n\n${item.previewContent}';
      if (item.id.startsWith('mat_')) {
        final rawId = int.tryParse(item.id.substring(4));
        if (rawId != null) {
          final downloaded = await ApiService.downloadTeachingMaterialContent(
            rawId,
            studentId: widget.studentId,
          );
          if (downloaded != null && downloaded.isNotEmpty) {
            content = downloaded;
          }
        }
      }
      await StudentOfflineSyncManager.saveDownloadedFile(item.id, content);
      if (!mounted) return;
      setState(() {
        _downloadingIds.remove(item.id);
        _downloadedIds.add(item.id);
      });
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          behavior: SnackBarBehavior.floating,
          backgroundColor: const Color(0xFF059669),
          content: Text('অফলাইন ব্যবহারের জন্য নিরাপদ ডাউনলোড সম্পন্ন: ${item.title}'),
        ),
      );
    } catch (_) {
      if (!mounted) return;
      setState(() => _downloadingIds.remove(item.id));
    }
  }

  void _deleteDownload(DownloadResourceItem item) {
    StudentOfflineSyncManager.deleteDownloadedFile(item.id);
    setState(() => _downloadedIds.remove(item.id));
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        behavior: SnackBarBehavior.floating,
        content: Text('ডাউনলোডকৃত ফাইল ডিভাইস থেকে মুছে ফেলা হয়েছে'),
      ),
    );
  }

  void _openOfflineReader(DownloadResourceItem item) {
    final bodyText = StudentOfflineSyncManager.readDownloadedFile(item.id) ?? item.previewContent;

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        height: MediaQuery.of(ctx).size.height * 0.78,
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
        ),
        padding: const EdgeInsets.fromLTRB(20, 14, 20, 20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Center(
              child: Container(
                width: 44,
                height: 4,
                decoration: BoxDecoration(color: Colors.grey.shade300, borderRadius: BorderRadius.circular(2)),
              ),
            ),
            const SizedBox(height: 14),
            Row(
              children: [
                const Icon(Icons.offline_pin_rounded, color: Color(0xFF059669), size: 22),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    item.title,
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              '${item.subject} • ${item.fileType} (${item.fileSizeLabel}) • অফলাইন রিডার',
              style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
            ),
            const SizedBox(height: 12),
            const Divider(),
            Expanded(
              child: SingleChildScrollView(
                child: Text(
                  bodyText,
                  style: const TextStyle(fontSize: 14, color: Color(0xFF1E293B), height: 1.7),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  (IconData, Color, Color, String) _catMeta(String category) {
    switch (category) {
      case 'book':
        return (Icons.menu_book_rounded, const Color(0xFF059669), const Color(0xFFECFDF5), AppLanguage.t('Book', 'বই'));
      case 'note':
        return (Icons.edit_note_rounded, const Color(0xFF2563EB), const Color(0xFFEFF6FF), AppLanguage.t('Note', 'নোট'));
      case 'pdf':
        return (Icons.picture_as_pdf_rounded, const Color(0xFFDC2626), const Color(0xFFFEE2E2), 'PDF');
      default:
        return (Icons.folder_copy_rounded, const Color(0xFF7C3AED), const Color(0xFFF3E8FF), AppLanguage.t('Material', 'উপকরণ'));
    }
  }

  @override
  Widget build(BuildContext context) {
    final q = _search.trim().toLowerCase();
    final filtered = _resources.where((item) {
      final matchCat = _selectedCategory == 'all' || item.category == _selectedCategory;
      final matchDl = !_onlyDownloaded || _downloadedIds.contains(item.id);
      final matchSearch = q.isEmpty ||
          item.title.toLowerCase().contains(q) ||
          item.subject.toLowerCase().contains(q);
      return matchCat && matchDl && matchSearch;
    }).toList();

    final cats = [
      ('all', AppLanguage.t('All', 'সব')),
      ('book', AppLanguage.t('Books', 'বই')),
      ('note', AppLanguage.t('Notes', 'নোট')),
      ('pdf', 'PDF'),
      ('material', AppLanguage.t('Study Materials', 'পড়ার উপকরণ')),
    ];

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(AppLanguage.t('Download Center', 'ডাউনলোড সেন্টার'), style: const TextStyle(fontWeight: FontWeight.bold)),
        actions: [
          FilterChip(
            label: Text(
              '${AppLanguage.t('Downloaded', 'ডাউনলোডকৃত')} (${_downloadedIds.length})',
              style: TextStyle(
                fontSize: 11,
                fontWeight: FontWeight.bold,
                color: _onlyDownloaded ? Colors.white : const Color(0xFF059669),
              ),
            ),
            selected: _onlyDownloaded,
            selectedColor: const Color(0xFF059669),
            backgroundColor: const Color(0xFFECFDF5),
            onSelected: (v) => setState(() => _onlyDownloaded = v),
          ),
          const SizedBox(width: 12),
        ],
      ),
      body: Column(
        children: [
          const StudentOfflineSyncBanner(),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            child: TextField(
              onChanged: (v) => setState(() => _search = v),
              decoration: InputDecoration(
                hintText: AppLanguage.t('Search books, notes or PDFs...', 'বই, নোট বা PDF খুঁজুন...'),
                prefixIcon: const Icon(Icons.search_rounded, size: 20),
                filled: true,
                fillColor: Colors.white,
                contentPadding: const EdgeInsets.symmetric(vertical: 10),
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(14),
                  borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                ),
                enabledBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(14),
                  borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                ),
              ),
            ),
          ),
          SizedBox(
            height: 44,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              children: cats.map((c) {
                final selected = _selectedCategory == c.$1;
                return Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(
                      c.$2,
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: selected ? Colors.white : const Color(0xFF475569),
                      ),
                    ),
                    selected: selected,
                    selectedColor: const Color(0xFF4F46E5),
                    backgroundColor: Colors.white,
                    onSelected: (_) => setState(() => _selectedCategory = c.$1),
                  ),
                );
              }).toList(),
            ),
          ),
          const SizedBox(height: 6),
          Expanded(
            child: filtered.isEmpty
                ? const Center(
                    child: Text(
                      'কোনো ডাউনলোডযোগ্য উপকরণ পাওয়া যায়নি।',
                      style: TextStyle(color: Color(0xFF64748B)),
                    ),
                  )
                : ListView.builder(
                    padding: const EdgeInsets.fromLTRB(16, 4, 16, 20),
                    itemCount: filtered.length,
                    itemBuilder: (_, idx) {
                      final item = filtered[idx];
                      final meta = _catMeta(item.category);
                      final isDownloaded = _downloadedIds.contains(item.id);
                      final isDownloading = _downloadingIds.contains(item.id);

                      return Container(
                        margin: const EdgeInsets.only(bottom: 12),
                        padding: const EdgeInsets.all(14),
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(18),
                          border: Border.all(
                            color: isDownloaded ? const Color(0xFFA7F3D0) : const Color(0xFFE2E8F0),
                          ),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Container(
                                  width: 44,
                                  height: 44,
                                  decoration: BoxDecoration(
                                    color: meta.$3,
                                    borderRadius: BorderRadius.circular(12),
                                  ),
                                  child: Icon(meta.$1, color: meta.$2, size: 22),
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        children: [
                                          Container(
                                            padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                            decoration: BoxDecoration(
                                              color: meta.$3,
                                              borderRadius: BorderRadius.circular(6),
                                            ),
                                            child: Text(
                                              '${meta.$4} • ${item.fileType}',
                                              style: TextStyle(
                                                fontSize: 10,
                                                fontWeight: FontWeight.bold,
                                                color: meta.$2,
                                              ),
                                            ),
                                          ),
                                          const SizedBox(width: 6),
                                          Text(
                                            item.fileSizeLabel,
                                            style: TextStyle(fontSize: 11, color: Colors.grey.shade600),
                                          ),
                                          const Spacer(),
                                          if (isDownloaded)
                                            const Icon(Icons.offline_pin_rounded, color: Color(0xFF059669), size: 18),
                                        ],
                                      ),
                                      const SizedBox(height: 5),
                                      Text(
                                        item.title,
                                        style: const TextStyle(
                                          fontWeight: FontWeight.bold,
                                          fontSize: 14,
                                          color: Color(0xFF0F172A),
                                        ),
                                      ),
                                      const SizedBox(height: 2),
                                      Text(
                                        '${item.subject} • ${item.uploadedBy}',
                                        style: TextStyle(fontSize: 11, color: Colors.grey.shade600),
                                      ),
                                    ],
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 12),
                            Row(
                              children: [
                                if (isDownloading)
                                  const Expanded(
                                    child: LinearProgressIndicator(minHeight: 6),
                                  )
                                else if (isDownloaded) ...[
                                  Expanded(
                                    child: ElevatedButton.icon(
                                      onPressed: () => _openOfflineReader(item),
                                      icon: const Icon(Icons.menu_book_rounded, size: 16),
                                      label: Text(
                                        AppLanguage.t('Read Offline', 'অফলাইনে পড়ুন'),
                                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                                      ),
                                      style: ElevatedButton.styleFrom(
                                        backgroundColor: const Color(0xFF059669),
                                        foregroundColor: Colors.white,
                                        elevation: 0,
                                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                      ),
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  IconButton(
                                    tooltip: 'ডাউনলোড মুছুন',
                                    icon: const Icon(Icons.delete_outline_rounded, color: Color(0xFFEF4444)),
                                    onPressed: () => _deleteDownload(item),
                                  ),
                                ] else
                                  Expanded(
                                    child: OutlinedButton.icon(
                                      onPressed: () => _downloadItem(item),
                                      icon: const Icon(Icons.download_rounded, size: 17),
                                      label: Text(
                                        AppLanguage.t('Download', 'ডাউনলোড করুন'),
                                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                                      ),
                                      style: OutlinedButton.styleFrom(
                                        foregroundColor: const Color(0xFF4F46E5),
                                        side: const BorderSide(color: Color(0xFF4F46E5)),
                                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                      ),
                                    ),
                                  ),
                              ],
                            ),
                          ],
                        ),
                      );
                    },
                  ),
          ),
        ],
      ),
    );
  }
}
