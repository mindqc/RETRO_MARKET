import 'dart:typed_data';

import '../../../core/utils/safe_json_parser.dart';
import 'chat_context_card_model.dart';

/// Delivery status for optimistic client-side messaging.
enum MessageDeliveryStatus { sending, sent, failed }

/// Individual message inside a conversation room.
/// Supports text, emoji, attached products, and image/video attachments
/// (remote URLs or local/demo previews when backend upload is unavailable).
class MessageModel {
  final int id;
  final int conversationId;
  final int senderId;
  final String senderName;
  final String? senderAvatarUrl;
  final String content;
  final int? attachedProductId;
  final ChatContextCardModel? attachedProduct;
  final ChatContextCardModel? attachedOrder;
  final bool isMine;
  final bool isRead;
  final DateTime createdAt;

  /// Media attachment support: `'TEXT'` | `'IMAGE'` | `'VIDEO'` | `'ORDER'`.
  final String mediaType;
  final String? mediaPath;
  final Uint8List? mediaBytes;
  final String? mediaFileName;
  final String? mediaDurationLabel;
  final bool isLocalDemoAttachment;

  /// Client-side delivery state for optimistic UI updates & retry.
  final MessageDeliveryStatus deliveryStatus;
  final String? errorMessage;

  const MessageModel({
    required this.id,
    required this.conversationId,
    required this.senderId,
    required this.senderName,
    this.senderAvatarUrl,
    required this.content,
    this.attachedProductId,
    this.attachedProduct,
    this.attachedOrder,
    this.isMine = false,
    this.isRead = false,
    required this.createdAt,
    this.mediaType = 'TEXT',
    this.mediaPath,
    this.mediaBytes,
    this.mediaFileName,
    this.mediaDurationLabel,
    this.isLocalDemoAttachment = false,
    this.deliveryStatus = MessageDeliveryStatus.sent,
    this.errorMessage,
  });

  bool get isImage => mediaType.toUpperCase() == 'IMAGE';
  bool get isVideo => mediaType.toUpperCase() == 'VIDEO';
  bool get isOrder =>
      mediaType.toUpperCase() == 'ORDER' || attachedOrder != null;
  bool get hasMedia => isImage || isVideo || isOrder;
  bool get isSending => deliveryStatus == MessageDeliveryStatus.sending;
  bool get isFailed => deliveryStatus == MessageDeliveryStatus.failed;
  bool get isOptimistic =>
      id < 0 || deliveryStatus != MessageDeliveryStatus.sent;

  MessageModel copyWith({
    int? id,
    int? conversationId,
    int? senderId,
    String? senderName,
    String? senderAvatarUrl,
    String? content,
    int? attachedProductId,
    ChatContextCardModel? attachedProduct,
    ChatContextCardModel? attachedOrder,
    bool? isMine,
    bool? isRead,
    DateTime? createdAt,
    String? mediaType,
    String? mediaPath,
    Uint8List? mediaBytes,
    String? mediaFileName,
    String? mediaDurationLabel,
    bool? isLocalDemoAttachment,
    MessageDeliveryStatus? deliveryStatus,
    String? errorMessage,
    bool clearErrorMessage = false,
  }) {
    return MessageModel(
      id: id ?? this.id,
      conversationId: conversationId ?? this.conversationId,
      senderId: senderId ?? this.senderId,
      senderName: senderName ?? this.senderName,
      senderAvatarUrl: senderAvatarUrl ?? this.senderAvatarUrl,
      content: content ?? this.content,
      attachedProductId: attachedProductId ?? this.attachedProductId,
      attachedProduct: attachedProduct ?? this.attachedProduct,
      attachedOrder: attachedOrder ?? this.attachedOrder,
      isMine: isMine ?? this.isMine,
      isRead: isRead ?? this.isRead,
      createdAt: createdAt ?? this.createdAt,
      mediaType: mediaType ?? this.mediaType,
      mediaPath: mediaPath ?? this.mediaPath,
      mediaBytes: mediaBytes ?? this.mediaBytes,
      mediaFileName: mediaFileName ?? this.mediaFileName,
      mediaDurationLabel: mediaDurationLabel ?? this.mediaDurationLabel,
      isLocalDemoAttachment:
          isLocalDemoAttachment ?? this.isLocalDemoAttachment,
      deliveryStatus: deliveryStatus ?? this.deliveryStatus,
      errorMessage: clearErrorMessage
          ? null
          : (errorMessage ?? this.errorMessage),
    );
  }

  factory MessageModel.fromJson(
    Map<String, dynamic> json, {
    int? currentUserId,
  }) {
    final senderId = SafeJsonParser.toInt(json['sender_id']);
    String sName = 'Người dùng';
    String? sAvatar;

    if (json['sender'] is Map) {
      final sMap = json['sender'] as Map;
      sName = SafeJsonParser.toStringValue(
        sMap['display_name'],
        defaultValue: sName,
      );
      sAvatar = SafeJsonParser.toNullableString(sMap['avatar_url']);
    }

    final isMine =
        (currentUserId != null && senderId == currentUserId) ||
        SafeJsonParser.toBool(json['is_mine'], defaultValue: false);

    ChatContextCardModel? attached;
    if (json['attached_product'] is Map) {
      attached = ChatContextCardModel.fromProductJson(
        Map<String, dynamic>.from(json['attached_product'] as Map),
      );
    }

    ChatContextCardModel? attachedOrd;
    if (json['attached_order'] is Map) {
      attachedOrd = ChatContextCardModel.fromOrderJson(
        Map<String, dynamic>.from(json['attached_order'] as Map),
      );
    }

    final mediaType = SafeJsonParser.toStringValue(
      json['media_type'],
      defaultValue: attachedOrd != null ? 'ORDER' : 'TEXT',
    ).toUpperCase();

    return MessageModel(
      id: SafeJsonParser.toInt(json['id']),
      conversationId: SafeJsonParser.toInt(json['conversation_id']),
      senderId: senderId,
      senderName: sName,
      senderAvatarUrl: sAvatar,
      content: SafeJsonParser.toStringValue(
        json['message_text'] ?? json['content'],
      ),
      attachedProductId: SafeJsonParser.toNullableInt(
        json['attached_product_id'],
      ),
      attachedProduct: attached,
      attachedOrder: attachedOrd,
      isMine: isMine,
      isRead: SafeJsonParser.toBool(json['is_read'], defaultValue: false),
      createdAt:
          SafeJsonParser.toNullableDateTime(json['created_at']) ??
          DateTime.now(),
      mediaType: mediaType,
      mediaPath: SafeJsonParser.toNullableString(
        json['media_url'] ?? json['media_path'],
      ),
      mediaFileName: SafeJsonParser.toNullableString(json['media_file_name']),
      mediaDurationLabel: SafeJsonParser.toNullableString(
        json['media_duration_label'],
      ),
      isLocalDemoAttachment: SafeJsonParser.toBool(
        json['is_local_demo_attachment'],
        defaultValue: false,
      ),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'conversation_id': conversationId,
      'sender_id': senderId,
      'sender': {
        'id': senderId,
        'display_name': senderName,
        'avatar_url': senderAvatarUrl,
      },
      'message_text': content,
      'attached_product_id': attachedProductId,
      'attached_product': attachedProduct?.toJson(),
      if (attachedOrder != null) 'attached_order': attachedOrder!.toJson(),
      'is_mine': isMine,
      'is_read': isRead,
      'created_at': createdAt.toIso8601String(),
      'media_type': mediaType,
      if (mediaPath != null) 'media_path': mediaPath,
      if (mediaFileName != null) 'media_file_name': mediaFileName,
      if (mediaDurationLabel != null)
        'media_duration_label': mediaDurationLabel,
      if (isLocalDemoAttachment) 'is_local_demo_attachment': true,
    };
  }
}
