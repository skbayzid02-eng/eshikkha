class ClassNoticeItem {
  final int id;
  final String title;
  final String body;
  final String category; // 'urgent', 'exam', 'class', 'general'
  final String className;
  final String sectionName;
  final String publishedBy;
  final String publishedAt;
  final String? attachmentName;
  final bool isPinned;
  bool isRead;

  ClassNoticeItem({
    required this.id,
    required this.title,
    required this.body,
    required this.category,
    required this.className,
    required this.sectionName,
    required this.publishedBy,
    required this.publishedAt,
    this.attachmentName,
    this.isPinned = false,
    this.isRead = false,
  });

  factory ClassNoticeItem.fromJson(Map<String, dynamic> json) {
    return ClassNoticeItem(
      id: (json['id'] as num?)?.toInt() ?? 0,
      title: (json['title'] ?? 'শ্রেণির নোটিশ').toString(),
      body: (json['body'] ?? json['content'] ?? json['description'] ?? '').toString(),
      category: (json['category'] ?? json['type'] ?? 'class').toString().toLowerCase(),
      className: (json['class_name'] ?? 'একাদশ শ্রেণি').toString(),
      sectionName: (json['section_name'] ?? 'সকল শাখা').toString(),
      publishedBy: (json['published_by'] ?? json['author'] ?? 'শ্রেণি শিক্ষক').toString(),
      publishedAt: (json['published_at'] ?? json['date'] ?? json['created_at'] ?? '').toString(),
      attachmentName: json['attachment_name']?.toString(),
      isPinned: json['is_pinned'] == true || json['is_pinned'] == 1,
      isRead: json['is_read'] == true || json['is_read'] == 1,
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'title': title,
        'body': body,
        'category': category,
        'class_name': className,
        'section_name': sectionName,
        'published_by': publishedBy,
        'published_at': publishedAt,
        'attachment_name': attachmentName,
        'is_pinned': isPinned,
        'is_read': isRead,
      };
}

class ExamPrepTopic {
  final String id;
  final String subject;
  final String chapter;
  final String syllabusDetails;
  final String priority; // 'high', 'medium', 'normal'
  String status; // 'pending', 'revising', 'completed'

  ExamPrepTopic({
    required this.id,
    required this.subject,
    required this.chapter,
    required this.syllabusDetails,
    this.priority = 'medium',
    this.status = 'pending',
  });

  factory ExamPrepTopic.fromJson(Map<String, dynamic> json) {
    return ExamPrepTopic(
      id: (json['id'] ?? '').toString(),
      subject: (json['subject'] ?? '').toString(),
      chapter: (json['chapter'] ?? '').toString(),
      syllabusDetails: (json['syllabus_details'] ?? '').toString(),
      priority: (json['priority'] ?? 'medium').toString(),
      status: (json['status'] ?? 'pending').toString(),
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'subject': subject,
        'chapter': chapter,
        'syllabus_details': syllabusDetails,
        'priority': priority,
        'status': status,
      };
}

class TeacherInfoItem {
  final int id;
  final String name;
  final String banglaName;
  final String subject;
  final String designation;
  final String qualification;
  final String room;
  final String officeHours;
  final String phone;
  final String email;
  final bool isClassTeacher;
  final String colorTheme;

  TeacherInfoItem({
    required this.id,
    required this.name,
    required this.banglaName,
    required this.subject,
    required this.designation,
    required this.qualification,
    required this.room,
    required this.officeHours,
    required this.phone,
    required this.email,
    this.isClassTeacher = false,
    this.colorTheme = 'blue',
  });

  factory TeacherInfoItem.fromJson(Map<String, dynamic> json) {
    return TeacherInfoItem(
      id: (json['id'] as num?)?.toInt() ?? 0,
      name: (json['name'] ?? '').toString(),
      banglaName: (json['bangla_name'] ?? json['name'] ?? '').toString(),
      subject: (json['subject'] ?? '').toString(),
      designation: (json['designation'] ?? 'শিক্ষক').toString(),
      qualification: (json['qualification'] ?? '').toString(),
      room: (json['room'] ?? 'শিক্ষক কক্ষ').toString(),
      officeHours: (json['office_hours'] ?? 'রবি-বৃহস্পতি, ১০:০০ - ০১:০০').toString(),
      phone: (json['phone'] ?? '').toString(),
      email: (json['email'] ?? '').toString(),
      isClassTeacher: json['is_class_teacher'] == true || json['is_class_teacher'] == 1,
      colorTheme: (json['color_theme'] ?? 'blue').toString(),
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'bangla_name': banglaName,
        'subject': subject,
        'designation': designation,
        'qualification': qualification,
        'room': room,
        'office_hours': officeHours,
        'phone': phone,
        'email': email,
        'is_class_teacher': isClassTeacher,
        'color_theme': colorTheme,
      };
}

class ClassDiscussionReply {
  final String id;
  final String authorName;
  final String authorRole; // 'teacher' | 'student'
  final String body;
  final String createdAt;
  final bool pendingSync;

  ClassDiscussionReply({
    required this.id,
    required this.authorName,
    required this.authorRole,
    required this.body,
    required this.createdAt,
    this.pendingSync = false,
  });

  factory ClassDiscussionReply.fromJson(Map<String, dynamic> json) {
    return ClassDiscussionReply(
      id: (json['id'] ?? '').toString(),
      authorName: (json['author_name'] ?? '').toString(),
      authorRole: (json['author_role'] ?? 'student').toString(),
      body: (json['body'] ?? '').toString(),
      createdAt: (json['created_at'] ?? '').toString(),
      pendingSync: json['pending_sync'] == true,
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'author_name': authorName,
        'author_role': authorRole,
        'body': body,
        'created_at': createdAt,
        'pending_sync': pendingSync,
      };
}

class ClassDiscussionPost {
  final String id;
  final String subject;
  final String title;
  final String body;
  final String authorName;
  final String authorRole; // 'teacher' | 'student'
  final String className;
  final String sectionName;
  final String createdAt;
  final bool isPinned;
  final bool pendingSync;
  int likesCount;
  bool isLiked;
  final List<ClassDiscussionReply> replies;

  ClassDiscussionPost({
    required this.id,
    required this.subject,
    required this.title,
    required this.body,
    required this.authorName,
    required this.authorRole,
    required this.className,
    required this.sectionName,
    required this.createdAt,
    this.isPinned = false,
    this.pendingSync = false,
    this.likesCount = 0,
    this.isLiked = false,
    List<ClassDiscussionReply>? replies,
  }) : replies = replies ?? [];

  factory ClassDiscussionPost.fromJson(Map<String, dynamic> json) {
    final rawReplies = json['replies'] is List ? json['replies'] as List : const [];
    return ClassDiscussionPost(
      id: (json['id'] ?? '').toString(),
      subject: (json['subject'] ?? 'সাধারণ').toString(),
      title: (json['title'] ?? '').toString(),
      body: (json['body'] ?? '').toString(),
      authorName: (json['author_name'] ?? '').toString(),
      authorRole: (json['author_role'] ?? 'student').toString(),
      className: (json['class_name'] ?? '').toString(),
      sectionName: (json['section_name'] ?? '').toString(),
      createdAt: (json['created_at'] ?? '').toString(),
      isPinned: json['is_pinned'] == true || json['is_pinned'] == 1,
      pendingSync: json['pending_sync'] == true,
      likesCount: (json['likes_count'] as num?)?.toInt() ?? 0,
      isLiked: json['is_liked'] == true,
      replies: rawReplies
          .whereType<Map<String, dynamic>>()
          .map(ClassDiscussionReply.fromJson)
          .toList(),
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'subject': subject,
        'title': title,
        'body': body,
        'author_name': authorName,
        'author_role': authorRole,
        'class_name': className,
        'section_name': sectionName,
        'created_at': createdAt,
        'is_pinned': isPinned,
        'pending_sync': pendingSync,
        'likes_count': likesCount,
        'is_liked': isLiked,
        'replies': replies.map((r) => r.toJson()).toList(),
      };
}

class DownloadResourceItem {
  final String id;
  final String title;
  final String subject;
  final String category; // 'book', 'note', 'pdf', 'material'
  final String fileType; // 'PDF', 'DOC', 'NOTE'
  final String fileSizeLabel;
  final String uploadedBy;
  final String uploadedAt;
  final String previewContent;
  final String? downloadUrl;

  DownloadResourceItem({
    required this.id,
    required this.title,
    required this.subject,
    required this.category,
    required this.fileType,
    required this.fileSizeLabel,
    required this.uploadedBy,
    required this.uploadedAt,
    required this.previewContent,
    this.downloadUrl,
  });

  factory DownloadResourceItem.fromJson(Map<String, dynamic> json) {
    return DownloadResourceItem(
      id: (json['id'] ?? '').toString(),
      title: (json['title'] ?? '').toString(),
      subject: (json['subject'] ?? '').toString(),
      category: (json['category'] ?? 'pdf').toString(),
      fileType: (json['file_type'] ?? 'PDF').toString(),
      fileSizeLabel: (json['file_size_label'] ?? '1.2 MB').toString(),
      uploadedBy: (json['uploaded_by'] ?? 'শিক্ষা বোর্ড / শিক্ষক').toString(),
      uploadedAt: (json['uploaded_at'] ?? '').toString(),
      previewContent: (json['preview_content'] ?? '').toString(),
      downloadUrl: json['download_url']?.toString(),
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'title': title,
        'subject': subject,
        'category': category,
        'file_type': fileType,
        'file_size_label': fileSizeLabel,
        'uploaded_by': uploadedBy,
        'uploaded_at': uploadedAt,
        'preview_content': previewContent,
        'download_url': downloadUrl,
      };
}

class GuardianNotificationItem {
  final int id;
  final int studentId;
  final String studentName;
  final String category; // 'attendance', 'study', 'exam', 'general'
  final String title;
  final String body;
  final String createdAt;
  bool isRead;

  GuardianNotificationItem({
    required this.id,
    required this.studentId,
    required this.studentName,
    required this.category,
    required this.title,
    required this.body,
    required this.createdAt,
    this.isRead = false,
  });

  factory GuardianNotificationItem.fromJson(Map<String, dynamic> json) {
    final rawType = (json['category'] ?? json['type'] ?? 'general').toString().toLowerCase();
    String normalized = 'general';
    if (rawType.contains('attend') || rawType.contains('gate') || rawType.contains('qr')) {
      normalized = 'attendance';
    } else if (rawType.contains('study') || rawType.contains('homework') || rawType.contains('class')) {
      normalized = 'study';
    } else if (rawType.contains('exam') || rawType.contains('result') || rawType.contains('mark')) {
      normalized = 'exam';
    }
    return GuardianNotificationItem(
      id: (json['id'] as num?)?.toInt() ?? 0,
      studentId: (json['student_id'] as num?)?.toInt() ?? 0,
      studentName: (json['student_name'] ?? 'সন্তান').toString(),
      category: normalized,
      title: (json['title'] ?? 'অভিভাবক আপডেট').toString(),
      body: (json['body'] ?? json['message'] ?? '').toString(),
      createdAt: (json['created_at'] ?? '').toString(),
      isRead: json['is_read'] == true || json['is_read'] == 1 || json['read_at'] != null,
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'student_id': studentId,
        'student_name': studentName,
        'category': category,
        'title': title,
        'body': body,
        'created_at': createdAt,
        'is_read': isRead,
      };
}
