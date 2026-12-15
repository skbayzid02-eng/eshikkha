import 'dart:async';

import 'package:flutter/material.dart';

import '../services/api_service.dart';

class StudentNotificationChatScreen extends StatefulWidget {
  final int initialTab; // 0 = Push History, 1 = Two-Way Teacher Chat
  final VoidCallback? onCountsChanged;

  const StudentNotificationChatScreen({
    super.key,
    this.initialTab = 0,
    this.onCountsChanged,
  });

  @override
  State<StudentNotificationChatScreen> createState() => _StudentNotificationChatScreenState();
}

class _StudentNotificationChatScreenState extends State<StudentNotificationChatScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tabController;

  bool _loadingNotifs = true;
  bool _loadingThreads = true;
  List<Map<String, dynamic>> _notifications = [];
  List<Map<String, dynamic>> _threads = [];
  int _unreadCount = 0;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this, initialIndex: widget.initialTab);
    _loadNotifications();
    _loadThreads();
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  Future<void> _loadNotifications() async {
    setState(() => _loadingNotifs = true);
    final data = await ApiService.getStudentPushNotifications();
    if (!mounted) return;
    setState(() {
      _loadingNotifs = false;
      final raw = data['notifications'];
      _notifications =
          raw is List ? raw.whereType<Map<String, dynamic>>().toList() : <Map<String, dynamic>>[];
      _unreadCount = (data['unread_count'] as num?)?.toInt() ?? 0;
    });
    widget.onCountsChanged?.call();
  }

  Future<void> _loadThreads() async {
    setState(() => _loadingThreads = true);
    final list = await ApiService.getStudentChatThreads();
    if (!mounted) return;
    setState(() {
      _loadingThreads = false;
      _threads = list;
    });
    widget.onCountsChanged?.call();
  }

  Future<void> _openChatRoom(int peerUserId, String peerName, String peerRoleBn) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => StudentChatRoomScreen(
          peerUserId: peerUserId,
          peerName: peerName,
          peerRoleBn: peerRoleBn,
        ),
      ),
    );
    _loadThreads();
    _loadNotifications();
  }

  void _openTeacherPicker() {
    final searchCtrl = TextEditingController();
    List<Map<String, dynamic>> contacts = [];
    bool loading = true;

    Future<void> fetch(StateSetter setSheetState, [String? q]) async {
      setSheetState(() => loading = true);
      final list = await ApiService.getStudentChatContacts(search: q);
      if (!mounted) return;
      setSheetState(() {
        loading = false;
        contacts = list;
      });
    }

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) {
        bool initialized = false;
        return StatefulBuilder(
          builder: (ctx, setSheetState) {
            if (!initialized) {
              initialized = true;
              fetch(setSheetState);
            }
            return DraggableScrollableSheet(
              expand: false,
              initialChildSize: 0.75,
              maxChildSize: 0.9,
              builder: (_, scrollCtrl) => Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Text(
                      'শিক্ষক বা অ্যাডমিনকে বার্তা পাঠান',
                      style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                    ),
                    const SizedBox(height: 10),
                    TextField(
                      controller: searchCtrl,
                      onChanged: (v) => fetch(setSheetState, v),
                      decoration: InputDecoration(
                        hintText: 'নাম দিয়ে খুঁজুন...',
                        prefixIcon: const Icon(Icons.search, size: 18),
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                        contentPadding: const EdgeInsets.symmetric(vertical: 8),
                      ),
                    ),
                    const SizedBox(height: 10),
                    Expanded(
                      child: loading
                          ? const Center(child: CircularProgressIndicator())
                          : contacts.isEmpty
                              ? const Center(
                                  child: Text(
                                    'কোনো শিক্ষক বা অ্যাডমিন পাওয়া যায়নি।',
                                    style: TextStyle(color: Color(0xFF64748B)),
                                  ),
                                )
                              : ListView.builder(
                                  controller: scrollCtrl,
                                  itemCount: contacts.length,
                                  itemBuilder: (_, i) {
                                    final c = contacts[i];
                                    final uid = (c['user_id'] as num?)?.toInt() ?? 0;
                                    final name = (c['name'] ?? '').toString();
                                    final roleBn = (c['role_bn'] ?? '').toString();
                                    final subtitle = (c['subtitle'] ?? '').toString();
                                    return ListTile(
                                      leading: CircleAvatar(
                                        backgroundColor: const Color(0xFFEEF2FF),
                                        child: Text(
                                          name.isNotEmpty ? name.substring(0, 1).toUpperCase() : 'T',
                                          style: const TextStyle(
                                            color: Color(0xFF5B4DF6),
                                            fontWeight: FontWeight.bold,
                                          ),
                                        ),
                                      ),
                                      title: Text(
                                        name,
                                        style: const TextStyle(fontWeight: FontWeight.bold),
                                      ),
                                      subtitle: Text(
                                        '$roleBn${subtitle.isNotEmpty ? ' • $subtitle' : ''}',
                                        style: const TextStyle(fontSize: 12),
                                      ),
                                      trailing: const Icon(
                                        Icons.chat_bubble_outline,
                                        color: Color(0xFF5B4DF6),
                                      ),
                                      onTap: () {
                                        Navigator.of(ctx).pop();
                                        _openChatRoom(uid, name, roleBn);
                                      },
                                    );
                                  },
                                ),
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text(
          'নোটিফিকেশন ও ইন-অ্যাপ মেসেজিং',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
        ),
        actions: [
          if (_unreadCount > 0)
            TextButton(
              onPressed: () async {
                await ApiService.markAllStudentPushNotificationsRead();
                _loadNotifications();
              },
              child: const Text('সব পঠিত'),
            ),
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: () {
              _loadNotifications();
              _loadThreads();
            },
          ),
        ],
        bottom: TabBar(
          controller: _tabController,
          labelColor: const Color(0xFF5B4DF6),
          indicatorColor: const Color(0xFF5B4DF6),
          tabs: [
            Tab(text: 'নোটিফিকেশন ($_unreadCount)'),
            const Tab(text: 'শিক্ষকের সাথে বার্তা'),
          ],
        ),
      ),
      floatingActionButton: FloatingActionButton.extended(
        backgroundColor: const Color(0xFF5B4DF6),
        foregroundColor: Colors.white,
        onPressed: _openTeacherPicker,
        icon: const Icon(Icons.edit_outlined),
        label: const Text('নতুন বার্তা'),
      ),
      body: TabBarView(
        controller: _tabController,
        children: [
          _loadingNotifs
              ? const Center(child: CircularProgressIndicator())
              : _notifications.isEmpty
                  ? const Center(
                      child: Text(
                        'এখনো কোনো পুশ নোটিফিকেশন আসেনি।',
                        style: TextStyle(color: Color(0xFF64748B)),
                      ),
                    )
                  : ListView.builder(
                      padding: const EdgeInsets.fromLTRB(14, 14, 14, 80),
                      itemCount: _notifications.length,
                      itemBuilder: (_, i) {
                        final n = _notifications[i];
                        final isRead = n['is_read'] == true;
                        final type = (n['type'] ?? 'general').toString();
                        final data = n['data'] is Map<String, dynamic>
                            ? n['data'] as Map<String, dynamic>
                            : const <String, dynamic>{};

                        return Card(
                          margin: const EdgeInsets.only(bottom: 8),
                          color: isRead ? Colors.white : const Color(0xFFEEF2FF),
                          child: ListTile(
                            leading: CircleAvatar(
                              backgroundColor: const Color(0xFFEEF2FF),
                              child: Icon(
                                type == 'chat_message'
                                    ? Icons.chat_rounded
                                    : Icons.notifications_active_outlined,
                                color: const Color(0xFF5B4DF6),
                                size: 20,
                              ),
                            ),
                            title: Text(
                              (n['title'] ?? '').toString(),
                              style: TextStyle(
                                fontWeight: isRead ? FontWeight.w600 : FontWeight.w800,
                                fontSize: 14,
                              ),
                            ),
                            subtitle: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                const SizedBox(height: 3),
                                Text((n['body'] ?? '').toString(), style: const TextStyle(fontSize: 12)),
                                const SizedBox(height: 3),
                                Text(
                                  (n['created_label'] ?? '').toString(),
                                  style: const TextStyle(fontSize: 10, color: Color(0xFF94A3B8)),
                                ),
                              ],
                            ),
                            onTap: () async {
                              final id = (n['id'] as num?)?.toInt();
                              if (id != null && !isRead) {
                                await ApiService.markStudentPushNotificationRead(id);
                                _loadNotifications();
                              }
                              if (type == 'chat_message' && data['sender_user_id'] != null) {
                                final peerId = (data['sender_user_id'] as num).toInt();
                                final peerName = (data['sender_name'] ?? 'শিক্ষক').toString();
                                _openChatRoom(peerId, peerName, '');
                              }
                            },
                          ),
                        );
                      },
                    ),
          _loadingThreads
              ? const Center(child: CircularProgressIndicator())
              : _threads.isEmpty
                  ? const Center(
                      child: Padding(
                        padding: EdgeInsets.all(24),
                        child: Text(
                          'এখনো কোনো কথোপকথন নেই। নিচের "নতুন বার্তা" বাটন থেকে শিক্ষককে বার্তা পাঠান।',
                          textAlign: TextAlign.center,
                          style: TextStyle(color: Color(0xFF64748B)),
                        ),
                      ),
                    )
                  : ListView.builder(
                      padding: const EdgeInsets.fromLTRB(14, 14, 14, 80),
                      itemCount: _threads.length,
                      itemBuilder: (_, i) {
                        final t = _threads[i];
                        final peerId = (t['peer_user_id'] as num?)?.toInt() ?? 0;
                        final peerName = (t['peer_name'] ?? '').toString();
                        final peerRoleBn = (t['peer_role_bn'] ?? '').toString();
                        final unread = (t['unread_count'] as num?)?.toInt() ?? 0;
                        return Card(
                          margin: const EdgeInsets.only(bottom: 8),
                          child: ListTile(
                            leading: CircleAvatar(
                              backgroundColor: const Color(0xFFEEF2FF),
                              child: Text(
                                peerName.isNotEmpty ? peerName.substring(0, 1).toUpperCase() : 'T',
                                style: const TextStyle(
                                  color: Color(0xFF5B4DF6),
                                  fontWeight: FontWeight.bold,
                                ),
                              ),
                            ),
                            title: Text(peerName, style: const TextStyle(fontWeight: FontWeight.bold)),
                            subtitle: Text(
                              '$peerRoleBn • ${t['last_message'] ?? ''}',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                            trailing: unread > 0
                                ? CircleAvatar(
                                    radius: 11,
                                    backgroundColor: const Color(0xFF5B4DF6),
                                    child: Text(
                                      '$unread',
                                      style: const TextStyle(color: Colors.white, fontSize: 11),
                                    ),
                                  )
                                : const Icon(Icons.chevron_right),
                            onTap: () => _openChatRoom(peerId, peerName, peerRoleBn),
                          ),
                        );
                      },
                    ),
        ],
      ),
    );
  }
}

class StudentChatRoomScreen extends StatefulWidget {
  final int peerUserId;
  final String peerName;
  final String peerRoleBn;

  const StudentChatRoomScreen({
    super.key,
    required this.peerUserId,
    required this.peerName,
    required this.peerRoleBn,
  });

  @override
  State<StudentChatRoomScreen> createState() => _StudentChatRoomScreenState();
}

class _StudentChatRoomScreenState extends State<StudentChatRoomScreen> {
  final _msgCtrl = TextEditingController();
  final _scrollCtrl = ScrollController();
  Timer? _pollTimer;
  bool _loading = true;
  bool _sending = false;
  List<Map<String, dynamic>> _messages = [];

  @override
  void initState() {
    super.initState();
    _loadMessages();
    _pollTimer = Timer.periodic(const Duration(seconds: 5), (_) => _loadMessages(silent: true));
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _msgCtrl.dispose();
    _scrollCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadMessages({bool silent = false}) async {
    if (!silent) setState(() => _loading = true);
    final list = await ApiService.getStudentChatMessages(widget.peerUserId);
    if (!mounted) return;
    setState(() {
      _loading = false;
      _messages = list;
    });
  }

  Future<void> _send() async {
    final text = _msgCtrl.text.trim();
    if (text.isEmpty || _sending) return;
    setState(() => _sending = true);
    _msgCtrl.clear();

    final ok = await ApiService.sendStudentChatMessage(
      receiverUserId: widget.peerUserId,
      body: text,
    );
    if (!mounted) return;
    setState(() => _sending = false);

    if (ok) {
      await _loadMessages(silent: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(widget.peerName, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
            if (widget.peerRoleBn.isNotEmpty)
              Text(widget.peerRoleBn, style: const TextStyle(fontSize: 11, color: Color(0xFF64748B))),
          ],
        ),
      ),
      body: Column(
        children: [
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _messages.isEmpty
                    ? const Center(child: Text('উত্তর বা নতুন বার্তা লিখুন...'))
                    : ListView.builder(
                        controller: _scrollCtrl,
                        padding: const EdgeInsets.all(14),
                        itemCount: _messages.length,
                        itemBuilder: (_, i) {
                          final m = _messages[i];
                          final isMine = m['is_mine'] == true;
                          return Align(
                            alignment: isMine ? Alignment.centerRight : Alignment.centerLeft,
                            child: Container(
                              margin: const EdgeInsets.only(bottom: 8),
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                              constraints: const BoxConstraints(maxWidth: 320),
                              decoration: BoxDecoration(
                                color: isMine ? const Color(0xFF5B4DF6) : Colors.white,
                                borderRadius: BorderRadius.circular(14),
                                border: isMine ? null : Border.all(color: const Color(0xFFE2E8F0)),
                              ),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    (m['body'] ?? '').toString(),
                                    style: TextStyle(
                                      color: isMine ? Colors.white : const Color(0xFF0F172A),
                                      fontSize: 13,
                                    ),
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    (m['time_label'] ?? '').toString(),
                                    style: TextStyle(
                                      fontSize: 10,
                                      color: isMine
                                          ? const Color(0xFFE0E7FF)
                                          : const Color(0xFF94A3B8),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          );
                        },
                      ),
          ),
          Container(
            color: Colors.white,
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 12),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _msgCtrl,
                    onSubmitted: (_) => _send(),
                    decoration: InputDecoration(
                      hintText: 'বার্তা বা উত্তর লিখুন...',
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)),
                      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                IconButton.filled(
                  style: IconButton.styleFrom(backgroundColor: const Color(0xFF5B4DF6)),
                  onPressed: _sending ? null : _send,
                  icon: const Icon(Icons.send_rounded, color: Colors.white),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
