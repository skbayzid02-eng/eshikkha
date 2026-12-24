import 'dart:async';

import 'package:flutter/material.dart';

import '../services/offline_sync_manager.dart';
import '../services/teacher_api_service.dart';

class NotificationMessagingScreen extends StatefulWidget {
  final int initialTab; // 0 = Push History, 1 = Two-Way Chat
  final VoidCallback? onCountsChanged;

  const NotificationMessagingScreen({
    super.key,
    this.initialTab = 0,
    this.onCountsChanged,
  });

  @override
  State<NotificationMessagingScreen> createState() => _NotificationMessagingScreenState();
}

class _NotificationMessagingScreenState extends State<NotificationMessagingScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tabController;

  bool _loadingNotifs = true;
  bool _loadingThreads = true;
  List<Map<String, dynamic>> _notifications = [];
  List<Map<String, dynamic>> _threads = [];
  int _unreadNotifCount = 0;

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
    final res = await TeacherApiService.getPushNotifications();
    if (!mounted) return;
    setState(() {
      _loadingNotifs = false;
      if (res.success && res.data != null) {
        final raw = res.data!['notifications'];
        _notifications =
            raw is List ? raw.whereType<Map<String, dynamic>>().toList() : <Map<String, dynamic>>[];
        _unreadNotifCount = (res.data!['unread_count'] as num?)?.toInt() ?? 0;
      }
    });
    widget.onCountsChanged?.call();
  }

  Future<void> _loadThreads() async {
    setState(() => _loadingThreads = true);
    final res = await TeacherApiService.getChatThreads();
    if (!mounted) return;
    setState(() {
      _loadingThreads = false;
      if (res.success && res.data != null) {
        _threads = res.data!;
      }
    });
    widget.onCountsChanged?.call();
  }

  Future<void> _markAllRead() async {
    await TeacherApiService.markAllPushNotificationsRead();
    _loadNotifications();
  }

  Future<void> _openChatRoom(int peerUserId, String peerName, String peerRoleBn) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => InAppChatRoomScreen(
          peerUserId: peerUserId,
          peerName: peerName,
          peerRoleBn: peerRoleBn,
        ),
      ),
    );
    _loadThreads();
    _loadNotifications();
  }

  void _openContactPicker() {
    final searchCtrl = TextEditingController();
    List<Map<String, dynamic>> contacts = [];
    bool loading = true;

    Future<void> fetch(StateSetter setSheetState, [String? q]) async {
      setSheetState(() => loading = true);
      final res = await TeacherApiService.getChatContacts(search: q);
      if (!mounted) return;
      setSheetState(() {
        loading = false;
        contacts = res.success && res.data != null ? res.data! : [];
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
              initialChildSize: 0.78,
              maxChildSize: 0.92,
              builder: (_, scrollCtrl) => Padding(
                padding: const EdgeInsets.fromLTRB(16, 16, 16, 16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Text(
                      'নতুন বার্তা পাঠান (শিক্ষক / শিক্ষার্থী / অ্যাডমিন)',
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
                          ? const Center(
                              child: CircularProgressIndicator(color: Color(0xFF059669)),
                            )
                          : contacts.isEmpty
                              ? const Center(
                                  child: Text(
                                    'কোনো সক্রিয় শিক্ষার্থী বা অ্যাডমিন অ্যাকাউন্ট পাওয়া যায়নি।',
                                    style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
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
                                        backgroundColor: const Color(0xFFECFDF5),
                                        child: Text(
                                          name.isNotEmpty ? name.substring(0, 1).toUpperCase() : 'U',
                                          style: const TextStyle(
                                            color: Color(0xFF059669),
                                            fontWeight: FontWeight.bold,
                                          ),
                                        ),
                                      ),
                                      title: Text(
                                        name,
                                        style: const TextStyle(
                                          fontWeight: FontWeight.bold,
                                          fontSize: 14,
                                        ),
                                      ),
                                      subtitle: Text(
                                        '$roleBn${subtitle.isNotEmpty ? ' • $subtitle' : ''}',
                                        style: const TextStyle(fontSize: 12),
                                      ),
                                      trailing: const Icon(
                                        Icons.chat_bubble_outline,
                                        color: Color(0xFF059669),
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

  IconData _notifIcon(String type) {
    switch (type) {
      case 'chat_message':
        return Icons.chat_rounded;
      case 'urgent_alert':
        return Icons.warning_amber_rounded;
      case 'exam_update':
        return Icons.assignment_outlined;
      case 'attendance_alert':
      case 'qr_attendance':
      case 'gate_entry':
        return Icons.how_to_reg_outlined;
      default:
        return Icons.notifications_active_outlined;
    }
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
          if (_unreadNotifCount > 0)
            TextButton(
              onPressed: _markAllRead,
              child: const Text('সব পঠিত', style: TextStyle(fontSize: 12)),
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
          labelColor: const Color(0xFF059669),
          indicatorColor: const Color(0xFF059669),
          tabs: [
            Tab(text: 'নোটিফিকেশন ($_unreadNotifCount)'),
            const Tab(text: 'ইন-অ্যাপ মেসেজিং'),
          ],
        ),
      ),
      floatingActionButton: FloatingActionButton.extended(
        backgroundColor: const Color(0xFF059669),
        foregroundColor: Colors.white,
        onPressed: _openContactPicker,
        icon: const Icon(Icons.edit_outlined),
        label: const Text('নতুন বার্তা'),
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 920),
          child: TabBarView(
            controller: _tabController,
            children: [
              // Tab 1: Push Notification History
              _loadingNotifs
                  ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
                  : _notifications.isEmpty
                      ? const Center(
                          child: Text(
                            'এখনো কোনো পুশ নোটিফিকেশন আসেনি।',
                            style: TextStyle(color: Color(0xFF64748B)),
                          ),
                        )
                      : RefreshIndicator(
                          onRefresh: _loadNotifications,
                          child: ListView.builder(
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
                                color: isRead ? Colors.white : const Color(0xFFF0FDF4),
                                child: ListTile(
                                  leading: CircleAvatar(
                                    backgroundColor: type == 'urgent_alert'
                                        ? const Color(0xFFFEE2E2)
                                        : const Color(0xFFECFDF5),
                                    child: Icon(
                                      _notifIcon(type),
                                      size: 20,
                                      color: type == 'urgent_alert'
                                          ? const Color(0xFFDC2626)
                                          : const Color(0xFF059669),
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
                                      Text(
                                        (n['body'] ?? '').toString(),
                                        style: const TextStyle(fontSize: 12),
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        (n['created_label'] ?? '').toString(),
                                        style: const TextStyle(
                                          fontSize: 10,
                                          color: Color(0xFF94A3B8),
                                        ),
                                      ),
                                    ],
                                  ),
                                  trailing: !isRead
                                      ? Container(
                                          width: 10,
                                          height: 10,
                                          decoration: const BoxDecoration(
                                            color: Color(0xFF059669),
                                            shape: BoxShape.circle,
                                          ),
                                        )
                                      : null,
                                  onTap: () async {
                                    final id = (n['id'] as num?)?.toInt();
                                    if (id != null && !isRead) {
                                      await TeacherApiService.markPushNotificationRead(id);
                                      _loadNotifications();
                                    }
                                    if (type == 'chat_message' && data['sender_user_id'] != null) {
                                      final peerId = (data['sender_user_id'] as num).toInt();
                                      final peerName =
                                          (data['sender_name'] ?? 'ব্যবহারকারী').toString();
                                      _openChatRoom(peerId, peerName, '');
                                    }
                                  },
                                ),
                              );
                            },
                          ),
                        ),

              // Tab 2: Two-Way In-App Messaging Threads
              _loadingThreads
                  ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
                  : _threads.isEmpty
                      ? const Center(
                          child: Padding(
                            padding: EdgeInsets.all(24),
                            child: Text(
                              'এখনো কোনো কথোপকথন শুরু হয়নি। নিচের "নতুন বার্তা" বাটনে ক্লিক করে শিক্ষার্থী বা অ্যাডমিনকে বার্তা পাঠান।',
                              textAlign: TextAlign.center,
                              style: TextStyle(color: Color(0xFF64748B)),
                            ),
                          ),
                        )
                      : RefreshIndicator(
                          onRefresh: _loadThreads,
                          child: ListView.builder(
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
                                    backgroundColor: const Color(0xFFECFDF5),
                                    child: Text(
                                      peerName.isNotEmpty
                                          ? peerName.substring(0, 1).toUpperCase()
                                          : 'U',
                                      style: const TextStyle(
                                        color: Color(0xFF059669),
                                        fontWeight: FontWeight.bold,
                                      ),
                                    ),
                                  ),
                                  title: Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          peerName,
                                          style: const TextStyle(
                                            fontWeight: FontWeight.bold,
                                            fontSize: 14,
                                          ),
                                        ),
                                      ),
                                      Text(
                                        (t['last_message_at'] ?? '').toString(),
                                        style: const TextStyle(
                                          fontSize: 10,
                                          color: Color(0xFF94A3B8),
                                        ),
                                      ),
                                    ],
                                  ),
                                  subtitle: Text(
                                    '$peerRoleBn • ${t['last_message'] ?? ''}',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(fontSize: 12),
                                  ),
                                  trailing: unread > 0
                                      ? CircleAvatar(
                                          radius: 11,
                                          backgroundColor: const Color(0xFF059669),
                                          child: Text(
                                            '$unread',
                                            style: const TextStyle(
                                              color: Colors.white,
                                              fontSize: 11,
                                              fontWeight: FontWeight.bold,
                                            ),
                                          ),
                                        )
                                      : const Icon(Icons.chevron_right),
                                  onTap: () => _openChatRoom(peerId, peerName, peerRoleBn),
                                ),
                              );
                            },
                          ),
                        ),
            ],
          ),
        ),
      ),
    );
  }
}

class InAppChatRoomScreen extends StatefulWidget {
  final int peerUserId;
  final String peerName;
  final String peerRoleBn;

  const InAppChatRoomScreen({
    super.key,
    required this.peerUserId,
    required this.peerName,
    required this.peerRoleBn,
  });

  @override
  State<InAppChatRoomScreen> createState() => _InAppChatRoomScreenState();
}

class _InAppChatRoomScreenState extends State<InAppChatRoomScreen> {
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

  List<Map<String, dynamic>> _pendingMessagesForPeer() {
    final pending = OfflineSyncManager.getOutbox()
        .where((m) => (m['entity_type'] ?? '').toString() == 'chat_message');
    final items = <Map<String, dynamic>>[];
    for (final m in pending) {
      final payload = m['payload'] is Map
          ? Map<String, dynamic>.from(m['payload'] as Map)
          : const <String, dynamic>{};
      final receiverId = payload['receiver_user_id'] is int
          ? payload['receiver_user_id'] as int
          : int.tryParse('${payload['receiver_user_id']}');
      if (receiverId != widget.peerUserId) continue;
      items.add({
        'id': m['client_mutation_id'] ?? 'pending_${items.length}',
        'body': (payload['body'] ?? '').toString(),
        'is_mine': true,
        'is_read': false,
        'is_pending': true,
        'time_label': 'Pending Sync (অপেক্ষমাণ)',
      });
    }
    return items;
  }

  Future<void> _loadMessages({bool silent = false}) async {
    if (!silent) {
      setState(() => _loading = true);
    }
    final pending = _pendingMessagesForPeer();
    final res = await TeacherApiService.getChatMessages(widget.peerUserId);
    if (!mounted) return;
    setState(() {
      _loading = false;
      if (res.success && res.data != null) {
        final raw = res.data!['messages'];
        final serverMsgs =
            raw is List ? raw.whereType<Map<String, dynamic>>().toList() : <Map<String, dynamic>>[];
        _messages = [...serverMsgs, ...pending];
      } else if (pending.isNotEmpty) {
        _messages = pending;
      }
    });
    if (!silent) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (_scrollCtrl.hasClients) {
          _scrollCtrl.jumpTo(_scrollCtrl.position.maxScrollExtent);
        }
      });
    }
  }

  Future<void> _send() async {
    final text = _msgCtrl.text.trim();
    if (text.isEmpty || _sending) return;

    setState(() => _sending = true);
    _msgCtrl.clear();

    final res = await TeacherApiService.sendChatMessage(
      receiverUserId: widget.peerUserId,
      body: text,
    );

    if (!mounted) return;
    setState(() => _sending = false);

    if (res.success) {
      if (res.isOfflinePending) {
        setState(() {
          _messages = [
            ..._messages.where((m) => m['is_pending'] != true),
            ..._pendingMessagesForPeer(),
          ];
        });
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(res.message), backgroundColor: const Color(0xFFD97706)),
        );
      } else {
        await _loadMessages(silent: true);
      }
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (_scrollCtrl.hasClients) {
          _scrollCtrl.animateTo(
            _scrollCtrl.position.maxScrollExtent,
            duration: const Duration(milliseconds: 250),
            curve: Curves.easeOut,
          );
        }
      });
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(res.message), backgroundColor: Colors.red),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              widget.peerName,
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
            ),
            if (widget.peerRoleBn.isNotEmpty)
              Text(
                widget.peerRoleBn,
                style: const TextStyle(fontSize: 11, color: Color(0xFF64748B)),
              ),
          ],
        ),
      ),
      body: Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 820),
          child: Column(
            children: [
              Expanded(
                child: _loading
                    ? const Center(child: CircularProgressIndicator(color: Color(0xFF059669)))
                    : _messages.isEmpty
                        ? const Center(
                            child: Text(
                              'কথোপকথন শুরু করতে নিচে বার্তা লিখুন...',
                              style: TextStyle(color: Color(0xFF64748B)),
                            ),
                          )
                        : ListView.builder(
                            controller: _scrollCtrl,
                            padding: const EdgeInsets.all(14),
                            itemCount: _messages.length,
                            itemBuilder: (_, i) {
                              final m = _messages[i];
                              final isMine = m['is_mine'] == true;
                              final isPending = m['is_pending'] == true;
                              return Align(
                                alignment: isMine ? Alignment.centerRight : Alignment.centerLeft,
                                child: Container(
                                  margin: const EdgeInsets.only(bottom: 8),
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 14,
                                    vertical: 10,
                                  ),
                                  constraints: const BoxConstraints(maxWidth: 320),
                                  decoration: BoxDecoration(
                                    color: isPending
                                        ? const Color(0xFFD97706)
                                        : (isMine ? const Color(0xFF059669) : Colors.white),
                                    borderRadius: BorderRadius.circular(14),
                                    border: isMine
                                        ? null
                                        : Border.all(color: const Color(0xFFE2E8F0)),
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
                                      Row(
                                        mainAxisSize: MainAxisSize.min,
                                        children: [
                                          if (isPending) ...[
                                            const Icon(Icons.schedule_rounded, size: 12, color: Colors.white),
                                            const SizedBox(width: 4),
                                          ],
                                          Text(
                                            (m['time_label'] ?? '').toString(),
                                            style: TextStyle(
                                              fontSize: 10,
                                              color: isPending
                                                  ? Colors.white
                                                  : (isMine
                                                      ? const Color(0xFFD1FAE5)
                                                      : const Color(0xFF94A3B8)),
                                            ),
                                          ),
                                        ],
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
                      style: IconButton.styleFrom(backgroundColor: const Color(0xFF059669)),
                      onPressed: _sending ? null : _send,
                      icon: _sending
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                            )
                          : const Icon(Icons.send_rounded, color: Colors.white),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
