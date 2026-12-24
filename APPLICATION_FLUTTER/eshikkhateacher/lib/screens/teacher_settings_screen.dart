import 'package:flutter/material.dart';

import '../localization/teacher_language.dart';
import '../services/material_file_picker.dart';
import '../services/offline_sync_manager.dart';
import '../services/teacher_api_service.dart';
import 'teacher_login_screen.dart';

class TeacherSettingsScreen extends StatefulWidget {
  const TeacherSettingsScreen({super.key});

  @override
  State<TeacherSettingsScreen> createState() => _TeacherSettingsScreenState();
}

class _TeacherSettingsScreenState extends State<TeacherSettingsScreen> {
  static const String appVersionLabel = 'v1.1.0+2';
  static const String _notifPrefsKey = 'teacher_notif_prefs_v1';

  bool _pushEnabled = true;
  bool _chatAlerts = true;
  bool _leaveAlerts = true;
  bool _noticeAlerts = true;
  bool _uploadingPhoto = false;

  @override
  void initState() {
    super.initState();
    _loadNotifPrefs();
  }

  void _loadNotifPrefs() {
    final saved = OfflineSyncManager.readLocalJsonList(_notifPrefsKey);
    if (saved != null && saved.isNotEmpty) {
      final m = saved.first;
      _pushEnabled = m['push_enabled'] != false;
      _chatAlerts = m['chat_alerts'] != false;
      _leaveAlerts = m['leave_alerts'] != false;
      _noticeAlerts = m['notice_alerts'] != false;
    }
  }

  void _saveNotifPrefs() {
    OfflineSyncManager.saveLocalJsonList(_notifPrefsKey, [
      {
        'push_enabled': _pushEnabled,
        'chat_alerts': _chatAlerts,
        'leave_alerts': _leaveAlerts,
        'notice_alerts': _noticeAlerts,
      },
    ]);
  }

  Future<void> _uploadProfilePhoto() async {
    if (_uploadingPhoto) return;
    try {
      final picked = await MaterialFilePicker.pickFromDevice('image');
      if (picked == null || !mounted) return;
      setState(() => _uploadingPhoto = true);
      final res = await TeacherApiService.updateProfile(
        photoBase64: picked.base64Data,
        photoName: picked.name,
      );
      if (!mounted) return;
      setState(() => _uploadingPhoto = false);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          behavior: SnackBarBehavior.floating,
          backgroundColor: res.success ? const Color(0xFF059669) : const Color(0xFFDC2626),
          content: Text(res.message),
        ),
      );
    } catch (_) {
      if (!mounted) return;
      setState(() => _uploadingPhoto = false);
    }
  }

  Future<void> _openEditProfileModal() async {
    final teacher = TeacherApiService.currentTeacher;
    final nameCtrl = TextEditingController(text: teacher?.name ?? '');
    final phoneCtrl = TextEditingController(text: teacher?.phone ?? '');
    final desigCtrl = TextEditingController(text: teacher?.designation ?? '');
    final deptCtrl = TextEditingController(text: teacher?.department ?? '');
    bool saving = false;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) => Padding(
          padding: EdgeInsets.fromLTRB(20, 16, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  TeacherLanguage.t('Edit Teacher Profile', 'শিক্ষক প্রোফাইল সম্পাদনা'),
                  style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: nameCtrl,
                  decoration: InputDecoration(
                    labelText: TeacherLanguage.t('Full Name *', 'পূর্ণ নাম *'),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: phoneCtrl,
                  keyboardType: TextInputType.phone,
                  decoration: InputDecoration(
                    labelText: TeacherLanguage.t('Phone Number', 'মোবাইল নম্বর'),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: desigCtrl,
                  decoration: InputDecoration(
                    labelText: TeacherLanguage.t('Designation', 'পদবি'),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: deptCtrl,
                  decoration: InputDecoration(
                    labelText: TeacherLanguage.t('Department', 'বিভাগ'),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 14),
                ElevatedButton(
                  onPressed: saving
                      ? null
                      : () async {
                          if (nameCtrl.text.trim().isEmpty) return;
                          setSheetState(() => saving = true);
                          final res = await TeacherApiService.updateProfile(
                            name: nameCtrl.text,
                            phone: phoneCtrl.text,
                            designation: desigCtrl.text,
                            department: deptCtrl.text,
                          );
                          if (!ctx.mounted) return;
                          Navigator.of(ctx).pop();
                          if (!mounted) return;
                          setState(() {});
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(
                              behavior: SnackBarBehavior.floating,
                              backgroundColor: res.success ? const Color(0xFF059669) : const Color(0xFFDC2626),
                              content: Text(res.message),
                            ),
                          );
                        },
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF059669),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                  child: Text(
                    saving
                        ? TeacherLanguage.t('Saving...', 'সংরক্ষণ হচ্ছে...')
                        : TeacherLanguage.t('Save Changes', 'পরিবর্তন সংরক্ষণ করুন'),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _openChangePasswordModal() async {
    final currentCtrl = TextEditingController();
    final newCtrl = TextEditingController();
    final confirmCtrl = TextEditingController();
    String? errorMsg;
    bool saving = false;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) => Padding(
          padding: EdgeInsets.fromLTRB(20, 16, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  TeacherLanguage.t('Change Password', 'পাসওয়ার্ড পরিবর্তন করুন'),
                  style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: currentCtrl,
                  obscureText: true,
                  decoration: InputDecoration(
                    labelText: TeacherLanguage.t('Current Password *', 'বর্তমান পাসওয়ার্ড *'),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: newCtrl,
                  obscureText: true,
                  decoration: InputDecoration(
                    labelText: TeacherLanguage.t('New Password (min 6 chars) *', 'নতুন পাসওয়ার্ড (কমপক্ষে ৬ অক্ষর) *'),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: confirmCtrl,
                  obscureText: true,
                  decoration: InputDecoration(
                    labelText: TeacherLanguage.t('Confirm New Password *', 'পাসওয়ার্ড নিশ্চিত করুন *'),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                if (errorMsg != null) ...[
                  const SizedBox(height: 8),
                  Text(errorMsg!, style: const TextStyle(color: Color(0xFFDC2626), fontSize: 12)),
                ],
                const SizedBox(height: 14),
                ElevatedButton(
                  onPressed: saving
                      ? null
                      : () async {
                          if (currentCtrl.text.isEmpty || newCtrl.text.length < 6) {
                            setSheetState(() {
                              errorMsg = TeacherLanguage.t(
                                'New password must be at least 6 characters.',
                                'নতুন পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে।',
                              );
                            });
                            return;
                          }
                          if (newCtrl.text != confirmCtrl.text) {
                            setSheetState(() {
                              errorMsg = TeacherLanguage.t(
                                'New password and confirmation do not match.',
                                'নতুন পাসওয়ার্ড ও নিশ্চিতকরণ পাসওয়ার্ড মেলেনি।',
                              );
                            });
                            return;
                          }
                          setSheetState(() {
                            saving = true;
                            errorMsg = null;
                          });
                          final res = await TeacherApiService.changePassword(
                            currentPassword: currentCtrl.text,
                            newPassword: newCtrl.text,
                            confirmPassword: confirmCtrl.text,
                          );
                          if (!ctx.mounted) return;
                          if (res.success) {
                            Navigator.of(ctx).pop();
                            if (!mounted) return;
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(
                                behavior: SnackBarBehavior.floating,
                                backgroundColor: const Color(0xFF059669),
                                content: Text(res.message),
                              ),
                            );
                          } else {
                            setSheetState(() {
                              saving = false;
                              errorMsg = res.message;
                            });
                          }
                        },
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF0F172A),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                  child: Text(
                    saving
                        ? TeacherLanguage.t('Updating...', 'হালনাগাদ হচ্ছে...')
                        : TeacherLanguage.t('Update Password', 'পাসওয়ার্ড পরিবর্তন করুন'),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _confirmLogout() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(TeacherLanguage.t('Logout?', 'লগআউট করবেন?')),
        content: Text(
          TeacherLanguage.t(
            'Your session, auth token, and offline cache will be securely cleared.',
            'আপনার সেশন, টোকেন এবং অফলাইন ক্যাশ নিরাপদে মুছে ফেলা হবে।',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(false),
            child: Text(TeacherLanguage.t('Cancel', 'বাতিল')),
          ),
          ElevatedButton(
            onPressed: () => Navigator.of(ctx).pop(true),
            style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFFDC2626), foregroundColor: Colors.white),
            child: Text(TeacherLanguage.t('Logout', 'লগআউট')),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    await TeacherApiService.logout();
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => const TeacherLoginScreen()),
      (route) => false,
    );
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: TeacherLanguage.current,
      builder: (context, currentLang, _) {
        final teacher = TeacherApiService.currentTeacher;
        final institution = TeacherApiService.currentInstitution;

        return Scaffold(
          backgroundColor: const Color(0xFFF8FAFC),
          appBar: AppBar(
            title: Text(
              TeacherLanguage.t('App Settings', 'অ্যাপ সেটিংস'),
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
            ),
          ),
          body: Align(
            alignment: Alignment.topCenter,
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 720),
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  // 213 & 214: Teacher Profile & Photo Card
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              CircleAvatar(
                                radius: 28,
                                backgroundColor: const Color(0xFFECFDF5),
                                backgroundImage: (teacher?.photo != null && teacher!.photo!.isNotEmpty)
                                    ? NetworkImage(teacher.photo!)
                                    : null,
                                child: (teacher?.photo == null || teacher!.photo!.isEmpty)
                                    ? const Icon(Icons.person_rounded, size: 30, color: Color(0xFF059669))
                                    : null,
                              ),
                              const SizedBox(width: 14),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      teacher?.name ?? TeacherLanguage.t('Teacher', 'শিক্ষক'),
                                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                                    ),
                                    if (teacher != null && teacher.designation.isNotEmpty)
                                      Text(
                                        '${teacher.designation}${teacher.department.isNotEmpty ? ' • ${teacher.department}' : ''}',
                                        style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                                      ),
                                    if (teacher?.phone != null && teacher!.phone!.isNotEmpty)
                                      Text(
                                        teacher.phone!,
                                        style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                                      ),
                                  ],
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 12),
                          Wrap(
                            spacing: 8,
                            runSpacing: 8,
                            children: [
                              OutlinedButton.icon(
                                onPressed: _openEditProfileModal,
                                icon: const Icon(Icons.edit_outlined, size: 16),
                                label: Text(TeacherLanguage.t('Edit Profile', 'প্রোফাইল সম্পাদনা')),
                              ),
                              OutlinedButton.icon(
                                onPressed: _uploadingPhoto ? null : _uploadProfilePhoto,
                                icon: _uploadingPhoto
                                    ? const SizedBox(
                                        width: 14,
                                        height: 14,
                                        child: CircularProgressIndicator(strokeWidth: 2),
                                      )
                                    : const Icon(Icons.camera_alt_outlined, size: 16),
                                label: Text(TeacherLanguage.t('Upload Photo', 'ছবি আপলোড')),
                              ),
                              OutlinedButton.icon(
                                onPressed: _openChangePasswordModal,
                                icon: const Icon(Icons.lock_reset_rounded, size: 16),
                                label: Text(TeacherLanguage.t('Change Password', 'পাসওয়ার্ড পরিবর্তন')),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 14),

                  // 216: App Language Selection Card
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              const Icon(Icons.language_rounded, color: Color(0xFF059669)),
                              const SizedBox(width: 10),
                              Text(
                                TeacherLanguage.t('App Language', 'অ্যাপের ভাষা'),
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                              ),
                            ],
                          ),
                          const Divider(height: 20),
                          RadioListTile<String>(
                            title: const Text('English (International)', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                            value: 'en',
                            groupValue: currentLang,
                            activeColor: const Color(0xFF059669),
                            contentPadding: EdgeInsets.zero,
                            onChanged: (val) {
                              if (val != null) TeacherLanguage.changeLanguage(val);
                            },
                          ),
                          RadioListTile<String>(
                            title: const Text('বাংলা (Bengali)', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                            value: 'bn',
                            groupValue: currentLang,
                            activeColor: const Color(0xFF059669),
                            contentPadding: EdgeInsets.zero,
                            onChanged: (val) {
                              if (val != null) TeacherLanguage.changeLanguage(val);
                            },
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 14),

                  // 211: PDF & Report Language Selection Card
                  ValueListenableBuilder<String>(
                    valueListenable: TeacherLanguage.reportLanguage,
                    builder: (context, reportLang, _) {
                      return Card(
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  const Icon(Icons.picture_as_pdf_rounded, color: Color(0xFF2563EB)),
                                  const SizedBox(width: 10),
                                  Text(
                                    TeacherLanguage.t('PDF & Report Language', 'PDF ও রিপোর্টের ভাষা'),
                                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 10),
                              SegmentedButton<String>(
                                segments: const [
                                  ButtonSegment(value: 'bn', label: Text('বাংলা (Bangla)')),
                                  ButtonSegment(value: 'en', label: Text('English')),
                                ],
                                selected: {reportLang},
                                onSelectionChanged: (s) => TeacherLanguage.changeReportLanguage(s.first),
                              ),
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                  const SizedBox(height: 14),

                  // 217: Notification Settings Card
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              const Icon(Icons.notifications_active_outlined, color: Color(0xFFD97706)),
                              const SizedBox(width: 10),
                              Text(
                                TeacherLanguage.t('Notification Settings', 'নোটিফিকেশন সেটিংস'),
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                              ),
                            ],
                          ),
                          const Divider(height: 18),
                          SwitchListTile(
                            contentPadding: EdgeInsets.zero,
                            activeColor: const Color(0xFF059669),
                            title: Text(TeacherLanguage.t('Push Notifications', 'পুশ নোটিফিকেশন'), style: const TextStyle(fontSize: 13.5)),
                            value: _pushEnabled,
                            onChanged: (v) {
                              setState(() => _pushEnabled = v);
                              _saveNotifPrefs();
                            },
                          ),
                          SwitchListTile(
                            contentPadding: EdgeInsets.zero,
                            activeColor: const Color(0xFF059669),
                            title: Text(TeacherLanguage.t('Chat Message Alerts', 'চ্যাট বার্তা সতর্কতা'), style: const TextStyle(fontSize: 13.5)),
                            value: _chatAlerts,
                            onChanged: (v) {
                              setState(() => _chatAlerts = v);
                              _saveNotifPrefs();
                            },
                          ),
                          SwitchListTile(
                            contentPadding: EdgeInsets.zero,
                            activeColor: const Color(0xFF059669),
                            title: Text(TeacherLanguage.t('Leave Approval Alerts', 'ছুটি অনুমোদনের নোটিফিকেশন'), style: const TextStyle(fontSize: 13.5)),
                            value: _leaveAlerts,
                            onChanged: (v) {
                              setState(() => _leaveAlerts = v);
                              _saveNotifPrefs();
                            },
                          ),
                          SwitchListTile(
                            contentPadding: EdgeInsets.zero,
                            activeColor: const Color(0xFF059669),
                            title: Text(TeacherLanguage.t('Class Notice Alerts', 'ক্লাস নোটিশ সতর্কতা'), style: const TextStyle(fontSize: 13.5)),
                            value: _noticeAlerts,
                            onChanged: (v) {
                              setState(() => _noticeAlerts = v);
                              _saveNotifPrefs();
                            },
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 14),

                  // 218: Institution Information Card
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              const Icon(Icons.school_outlined, color: Color(0xFF0F172A)),
                              const SizedBox(width: 10),
                              Text(
                                TeacherLanguage.t('Institution Information', 'প্রতিষ্ঠানের তথ্য'),
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                              ),
                            ],
                          ),
                          const Divider(height: 18),
                          Text(
                            '${TeacherLanguage.t('Institution', 'প্রতিষ্ঠান')}: ${institution?.name ?? TeacherLanguage.t('Not linked', 'সংযুক্ত নয়')}',
                            style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
                          ),
                          if (institution?.code != null && institution!.code!.isNotEmpty)
                            Text(
                              '${TeacherLanguage.t('Code', 'কোড')}: ${institution.code}',
                              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                            ),
                          if (institution?.address != null && institution!.address!.isNotEmpty)
                            Text(
                              '${TeacherLanguage.t('Address', 'ঠিকানা')}: ${institution.address}',
                              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                            ),
                          if (institution?.phone != null && institution!.phone!.isNotEmpty)
                            Text(
                              '${TeacherLanguage.t('Phone', 'ফোন')}: ${institution.phone}',
                              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                            ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 14),

                  // 219 & 220: App Version & Logout Card
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Row(
                        children: [
                          const Icon(Icons.info_outline_rounded, color: Color(0xFF64748B)),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  TeacherLanguage.t('App Version', 'অ্যাপ ভার্সন'),
                                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                ),
                                const Text(
                                  'eShikkha Teacher $appVersionLabel',
                                  style: TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                                ),
                              ],
                            ),
                          ),
                          ElevatedButton.icon(
                            onPressed: _confirmLogout,
                            style: ElevatedButton.styleFrom(
                              backgroundColor: const Color(0xFFDC2626),
                              foregroundColor: Colors.white,
                            ),
                            icon: const Icon(Icons.logout_rounded, size: 16),
                            label: Text(TeacherLanguage.t('Logout', 'লগআউট')),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}
