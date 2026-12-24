import 'package:flutter/material.dart';

import '../localization/app_localizations.dart';
import '../models/student_hub_models.dart';
import '../services/api_service.dart';
import '../services/student_offline_sync_manager.dart';
import '../widgets/offline_sync_banner.dart';

class ClassDiscussionScreen extends StatefulWidget {
  final int studentId;
  final String studentName;
  final String className;
  final String sectionName;

  const ClassDiscussionScreen({
    super.key,
    required this.studentId,
    required this.studentName,
    required this.className,
    required this.sectionName,
  });

  @override
  State<ClassDiscussionScreen> createState() => _ClassDiscussionScreenState();
}

class _ClassDiscussionScreenState extends State<ClassDiscussionScreen> {
  late List<ClassDiscussionPost> _posts;
  String _selectedSubject = 'সব';

  @override
  void initState() {
    super.initState();
    _posts = ApiService.getClassDiscussions(
      studentId: widget.studentId,
      className: widget.className,
      sectionName: widget.sectionName,
    );
  }

  void _toggleLike(ClassDiscussionPost post) {
    setState(() {
      post.isLiked = !post.isLiked;
      post.likesCount += post.isLiked ? 1 : -1;
    });
    ApiService.saveClassDiscussions(widget.studentId, _posts);
  }

  void _openNewPostSheet() {
    final subjectCtrl = TextEditingController(text: _selectedSubject == 'সব' ? 'উচ্চতর গণিত' : _selectedSubject);
    final titleCtrl = TextEditingController();
    final bodyCtrl = TextEditingController();

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
        ),
        padding: EdgeInsets.fromLTRB(20, 16, 20, MediaQuery.of(ctx).viewInsets.bottom + 24),
        child: SafeArea(
          top: false,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text(
                  'নতুন ক্লাস আলোচনা শুরু করুন',
                  style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                ),
                const SizedBox(height: 4),
                Text(
                  'শুধুমাত্র ${widget.className} (${widget.sectionName}) এর অনুমোদিত শিক্ষার্থী ও শিক্ষকরা দেখতে পারবেন',
                  style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                ),
                const SizedBox(height: 14),
                TextField(
                  controller: subjectCtrl,
                  decoration: InputDecoration(
                    labelText: 'বিষয়',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: titleCtrl,
                  decoration: InputDecoration(
                    labelText: 'আলোচনার শিরোনাম / প্রশ্ন',
                    hintText: 'যেমন: অধ্যায় ৪ এর সৃজনশীল প্রশ্ন ২ বুঝতে সাহায্য চাই',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: bodyCtrl,
                  maxLines: 3,
                  decoration: InputDecoration(
                    labelText: 'বিস্তারিত লিখুন',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
                const SizedBox(height: 14),
                ElevatedButton.icon(
                  onPressed: () {
                    if (titleCtrl.text.trim().isEmpty || bodyCtrl.text.trim().isEmpty) return;
                    final isOffline = !StudentOfflineSyncManager.status.value.isOnline ||
                        ApiService.currentAuthToken == null;
                    final post = ClassDiscussionPost(
                      id: 'disc_${DateTime.now().millisecondsSinceEpoch}',
                      subject: subjectCtrl.text.trim().isEmpty ? 'সাধারণ' : subjectCtrl.text.trim(),
                      title: titleCtrl.text.trim(),
                      body: bodyCtrl.text.trim(),
                      authorName: widget.studentName,
                      authorRole: 'student',
                      className: widget.className,
                      sectionName: widget.sectionName,
                      createdAt: 'এইমাত্র',
                      pendingSync: isOffline,
                    );
                    setState(() => _posts.insert(0, post));
                    ApiService.saveClassDiscussions(
                      widget.studentId,
                      _posts,
                      queuedEntityType: 'class_discussion_post',
                      queuedTitle: 'ক্লাস আলোচনা: ${post.title}',
                      queuedDetail: '${post.subject} • ${post.className}',
                      queuedPayload: post.toJson(),
                    );
                    Navigator.pop(ctx);
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(
                        behavior: SnackBarBehavior.floating,
                        content: Text(
                          isOffline
                              ? 'আলোচনাটি অফলাইনে সংরক্ষিত হয়েছে, নেট ফিরলে সিঙ্ক হবে।'
                              : 'আলোচনাটি ক্লাস বোর্ডে পোস্ট করা হয়েছে!',
                        ),
                      ),
                    );
                  },
                  icon: const Icon(Icons.send_rounded, size: 18),
                  label: const Text('পোস্ট করুন', style: TextStyle(fontWeight: FontWeight.bold)),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF4F46E5),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  void _openThreadDetail(ClassDiscussionPost post) {
    final replyCtrl = TextEditingController();
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => Container(
          height: MediaQuery.of(ctx).size.height * 0.82,
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
          ),
          padding: EdgeInsets.fromLTRB(18, 12, 18, MediaQuery.of(ctx).viewInsets.bottom + 14),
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
              const SizedBox(height: 12),
              Row(
                children: [
                  _roleBadge(post.authorRole),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      post.authorName,
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                    ),
                  ),
                  Text(post.createdAt, style: TextStyle(fontSize: 11, color: Colors.grey.shade600)),
                ],
              ),
              const SizedBox(height: 8),
              Text(
                post.title,
                style: const TextStyle(fontSize: 17, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
              ),
              const SizedBox(height: 6),
              Text(
                post.body,
                style: const TextStyle(fontSize: 13.5, color: Color(0xFF334155), height: 1.5),
              ),
              const SizedBox(height: 12),
              const Divider(),
              Text(
                'উত্তর ও আলোচনা (${post.replies.length})',
                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF475569)),
              ),
              const SizedBox(height: 8),
              Expanded(
                child: post.replies.isEmpty
                    ? Center(
                        child: Text(
                          'এখনও কোনো উত্তর নেই। প্রথম উত্তর দিন!',
                          style: TextStyle(color: Colors.grey.shade500),
                        ),
                      )
                    : ListView.builder(
                        itemCount: post.replies.length,
                        itemBuilder: (_, idx) {
                          final r = post.replies[idx];
                          final isTeacher = r.authorRole == 'teacher';
                          return Container(
                            margin: const EdgeInsets.only(bottom: 10),
                            padding: const EdgeInsets.all(12),
                            decoration: BoxDecoration(
                              color: isTeacher ? const Color(0xFFEEF2FF) : const Color(0xFFF8FAFC),
                              borderRadius: BorderRadius.circular(14),
                              border: Border.all(
                                color: isTeacher ? const Color(0xFFC7D2FE) : const Color(0xFFE2E8F0),
                              ),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    _roleBadge(r.authorRole),
                                    const SizedBox(width: 6),
                                    Expanded(
                                      child: Text(
                                        r.authorName,
                                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12),
                                      ),
                                    ),
                                    Text(r.createdAt, style: TextStyle(fontSize: 10, color: Colors.grey.shade600)),
                                  ],
                                ),
                                const SizedBox(height: 6),
                                Text(r.body, style: const TextStyle(fontSize: 13, height: 1.4)),
                              ],
                            ),
                          );
                        },
                      ),
              ),
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: replyCtrl,
                      decoration: InputDecoration(
                        hintText: 'আপনার উত্তর বা মতামত লিখুন...',
                        filled: true,
                        fillColor: const Color(0xFFF1F5F9),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                        border: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(20),
                          borderSide: BorderSide.none,
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  CircleAvatar(
                    backgroundColor: const Color(0xFF4F46E5),
                    child: IconButton(
                      icon: const Icon(Icons.send_rounded, color: Colors.white, size: 18),
                      onPressed: () {
                        final text = replyCtrl.text.trim();
                        if (text.isEmpty) return;
                        final isOffline = !StudentOfflineSyncManager.status.value.isOnline ||
                            ApiService.currentAuthToken == null;
                        final reply = ClassDiscussionReply(
                          id: 'rep_${DateTime.now().millisecondsSinceEpoch}',
                          authorName: widget.studentName,
                          authorRole: 'student',
                          body: text,
                          createdAt: 'এইমাত্র',
                          pendingSync: isOffline,
                        );
                        setState(() => post.replies.add(reply));
                        setModalState(() {});
                        replyCtrl.clear();
                        ApiService.saveClassDiscussions(
                          widget.studentId,
                          _posts,
                          queuedEntityType: 'class_discussion_reply',
                          queuedTitle: 'আলোচনায় উত্তর: ${post.title}',
                          queuedDetail: text,
                          queuedPayload: {'post_id': post.id, ...reply.toJson()},
                        );
                      },
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _roleBadge(String role) {
    final isTeacher = role == 'teacher';
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
      decoration: BoxDecoration(
        color: isTeacher ? const Color(0xFF4F46E5) : const Color(0xFF0284C7),
        borderRadius: BorderRadius.circular(6),
      ),
      child: Text(
        isTeacher ? AppLanguage.t('Teacher', 'শিক্ষক') : AppLanguage.t('Student', 'শিক্ষার্থী'),
        style: const TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.bold),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final subjects = ['সব', ..._posts.map((p) => p.subject).toSet()];
    final filtered = _selectedSubject == 'সব'
        ? _posts
        : _posts.where((p) => p.subject == _selectedSubject).toList();

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      appBar: AppBar(
        title: Text(AppLanguage.t('Class Discussion', 'ক্লাস আলোচনা'), style: const TextStyle(fontWeight: FontWeight.bold)),
      ),
      body: Column(
        children: [
          const StudentOfflineSyncBanner(),
          Container(
            width: double.infinity,
            margin: const EdgeInsets.fromLTRB(16, 10, 16, 8),
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: const Color(0xFFEEF2FF),
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: const Color(0xFFC7D2FE)),
            ),
            child: Row(
              children: [
                const Icon(Icons.verified_user_rounded, color: Color(0xFF4F46E5), size: 22),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '${widget.className} • ${widget.sectionName}',
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF1E1B4B)),
                      ),
                      Text(
                        AppLanguage.t(
                          'Verified class-based discussion for authorized students & teachers',
                          'অনুমোদিত শিক্ষার্থী ও শিক্ষকদের নিরাপদ ক্লাসভিত্তিক আলোচনা বোর্ড',
                        ),
                        style: const TextStyle(fontSize: 11, color: Color(0xFF4338CA)),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          SizedBox(
            height: 44,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              children: subjects.map((s) {
                final selected = _selectedSubject == s;
                return Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(
                      s,
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: selected ? Colors.white : const Color(0xFF475569),
                      ),
                    ),
                    selected: selected,
                    selectedColor: const Color(0xFF4F46E5),
                    backgroundColor: Colors.white,
                    onSelected: (_) => setState(() => _selectedSubject = s),
                  ),
                );
              }).toList(),
            ),
          ),
          const SizedBox(height: 6),
          Expanded(
            child: ListView.builder(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 90),
              itemCount: filtered.length,
              itemBuilder: (_, idx) {
                final post = filtered[idx];
                return Container(
                  margin: const EdgeInsets.only(bottom: 12),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(
                      color: post.isPinned ? const Color(0xFFC7D2FE) : const Color(0xFFE2E8F0),
                    ),
                  ),
                  child: InkWell(
                    borderRadius: BorderRadius.circular(18),
                    onTap: () => _openThreadDetail(post),
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              _roleBadge(post.authorRole),
                              const SizedBox(width: 6),
                              Expanded(
                                child: Text(
                                  post.authorName,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12),
                                ),
                              ),
                              if (post.pendingSync)
                                Container(
                                  margin: const EdgeInsets.only(right: 6),
                                  padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                  decoration: BoxDecoration(
                                    color: const Color(0xFFFEF3C7),
                                    borderRadius: BorderRadius.circular(6),
                                  ),
                                  child: const Text(
                                    'অপেক্ষায়',
                                    style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: Color(0xFF92400E)),
                                  ),
                                ),
                              Text(post.createdAt, style: TextStyle(fontSize: 11, color: Colors.grey.shade500)),
                            ],
                          ),
                          const SizedBox(height: 8),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                            decoration: BoxDecoration(
                              color: const Color(0xFFF1F5F9),
                              borderRadius: BorderRadius.circular(6),
                            ),
                            child: Text(
                              post.subject,
                              style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: Color(0xFF475569)),
                            ),
                          ),
                          const SizedBox(height: 6),
                          Text(
                            post.title,
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15, color: Color(0xFF0F172A)),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            post.body,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(fontSize: 13, color: Colors.grey.shade700, height: 1.4),
                          ),
                          const SizedBox(height: 10),
                          Row(
                            children: [
                              InkWell(
                                onTap: () => _toggleLike(post),
                                child: Row(
                                  children: [
                                    Icon(
                                      post.isLiked ? Icons.thumb_up_rounded : Icons.thumb_up_outlined,
                                      size: 16,
                                      color: post.isLiked ? const Color(0xFF4F46E5) : Colors.grey.shade600,
                                    ),
                                    const SizedBox(width: 4),
                                    Text(
                                      '${post.likesCount}',
                                      style: TextStyle(fontSize: 12, color: Colors.grey.shade700),
                                    ),
                                  ],
                                ),
                              ),
                              const SizedBox(width: 18),
                              Icon(Icons.forum_outlined, size: 16, color: Colors.grey.shade600),
                              const SizedBox(width: 4),
                              Text(
                                '${post.replies.length}টি উত্তর',
                                style: TextStyle(fontSize: 12, color: Colors.grey.shade700),
                              ),
                              const Spacer(),
                              const Text(
                                'আলোচনা দেখুন →',
                                style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFF4F46E5)),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                );
              },
            ),
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _openNewPostSheet,
        backgroundColor: const Color(0xFF4F46E5),
        foregroundColor: Colors.white,
        icon: const Icon(Icons.add_comment_rounded),
        label: Text(AppLanguage.t('New Question', 'নতুন প্রশ্ন')),
      ),
    );
  }
}
