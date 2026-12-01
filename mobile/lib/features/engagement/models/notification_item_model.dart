import '../../../core/utils/safe_json_parser.dart';

/// Notification item model for In-App Notification Center (M-NT-01)
class NotificationItemModel {
  final int id;
  final int userId;
  final String category; // 'AUCTION', 'ORDER', 'SHOP_PROMO', 'SYSTEM'
  final String type; // Raw backend notification type (e.g. AUCTION_WON, ORDER_REVIEW, SHOP_PROMO)
  final String title;
  final String body;
  final String? targetType;
  final int? targetId;
  final String? deepLinkRoute;
  final bool isRead;
  final DateTime? readAt;
  final DateTime createdAt;

  const NotificationItemModel({
    required this.id,
    required this.userId,
    required this.category,
    this.type = 'SYSTEM',
    required this.title,
    required this.body,
    this.targetType,
    this.targetId,
    this.deepLinkRoute,
    this.isRead = false,
    this.readAt,
    required this.createdAt,
  });

  factory NotificationItemModel.fromJson(Map<String, dynamic> json) {
    final payload = json['data'] is Map
        ? Map<String, dynamic>.from(json['data'] as Map)
        : (json['payload'] is Map
              ? Map<String, dynamic>.from(json['payload'] as Map)
              : null);

    final rawType = SafeJsonParser.toStringValue(
      json['type'] ??
          json['notification_type'] ??
          json['category'] ??
          json['target_type'] ??
          payload?['type'],
      defaultValue: 'SYSTEM',
    ).toUpperCase();

    final rawCategoryHint = SafeJsonParser.toStringValue(
      json['category'] ?? rawType,
      defaultValue: rawType,
    ).toUpperCase();

    final parsedTargetType = SafeJsonParser.toNullableString(
      json['target_type'] ?? payload?['target_type'],
    )?.toUpperCase();
    final parsedTargetId = SafeJsonParser.toNullableInt(
      json['target_id'] ?? payload?['target_id'],
    );
    final parsedDeepLink = SafeJsonParser.toNullableString(
      json['deep_link_route'] ??
          json['deep_link'] ??
          payload?['deep_link_route'] ??
          payload?['deep_link'],
    );

    final combinedSignal = '$rawCategoryHint|$rawType|${parsedTargetType ?? ''}';

    // Normalize category into AUCTION, ORDER (includes shop review), SHOP_PROMO, SYSTEM (izithrift program)
    String cat = 'SYSTEM';
    if (combinedSignal.contains('AUCTION') ||
        combinedSignal.contains('BID') ||
        combinedSignal.contains('OUTBID')) {
      cat = 'AUCTION';
    } else if (combinedSignal.contains('ORDER') ||
        combinedSignal.contains('DELIVERY') ||
        combinedSignal.contains('SHIP') ||
        combinedSignal.contains('DISPUTE') ||
        combinedSignal.contains('ESCROW') ||
        combinedSignal.contains('REVIEW') ||
        combinedSignal.contains('RATING') ||
        combinedSignal.contains('PAYMENT')) {
      cat = 'ORDER';
    } else if (combinedSignal.contains('SHOP_PROMO') ||
        combinedSignal.contains('SELLER_PROMO') ||
        combinedSignal.contains('PROMO') ||
        combinedSignal.contains('VOUCHER') ||
        combinedSignal.contains('DISCOUNT') ||
        combinedSignal.contains('FLASH_SALE') ||
        combinedSignal.contains('SHOP_OFFER') ||
        combinedSignal.contains('DEAL')) {
      cat = 'SHOP_PROMO';
    }

    return NotificationItemModel(
      id: SafeJsonParser.toInt(json['id']),
      userId: SafeJsonParser.toInt(json['user_id']),
      category: cat,
      type: rawType,
      title: SafeJsonParser.toStringValue(
        json['title'],
        defaultValue: 'Thông báo izithrift',
      ),
      body: SafeJsonParser.toStringValue(
        json['body'] ?? json['message'] ?? json['content'],
      ),
      targetType: parsedTargetType,
      targetId: parsedTargetId,
      deepLinkRoute: parsedDeepLink,
      isRead: SafeJsonParser.toBool(
        json['is_read'],
        defaultValue: json['read_at'] != null,
      ),
      readAt: SafeJsonParser.toNullableDateTime(json['read_at']),
      createdAt:
          SafeJsonParser.toNullableDateTime(json['created_at']) ??
          DateTime.now(),
    );
  }

  bool get isOrderType => category == 'ORDER';
  bool get isAuctionType => category == 'AUCTION';
  bool get isShopPromoType => category == 'SHOP_PROMO';
  bool get isSystemType => category == 'SYSTEM';
  bool get isPlatformProgramType => category == 'SYSTEM';

  bool get isReviewType {
    final t = type.toUpperCase();
    final tt = (targetType ?? '').toUpperCase();
    final lowerTitle = title.toLowerCase();
    return t.contains('REVIEW') ||
        t.contains('RATING') ||
        tt.contains('REVIEW') ||
        lowerTitle.contains('đánh giá');
  }

  String get displayCategoryLabel {
    if (isAuctionType) return 'Đấu giá';
    if (isReviewType) return 'Đánh giá shop';
    if (isOrderType) return 'Đơn hàng';
    if (isShopPromoType) return 'Khuyến mãi Shop';
    return 'Chương trình izithrift';
  }

  String get formattedTime {
    final h = createdAt.hour.toString().padLeft(2, '0');
    final m = createdAt.minute.toString().padLeft(2, '0');
    return '$h:$m ${createdAt.day}/${createdAt.month}';
  }

  NotificationItemModel copyWith({
    bool? isRead,
    DateTime? readAt,
  }) {
    return NotificationItemModel(
      id: id,
      userId: userId,
      category: category,
      type: type,
      title: title,
      body: body,
      targetType: targetType,
      targetId: targetId,
      deepLinkRoute: deepLinkRoute,
      isRead: isRead ?? this.isRead,
      readAt: readAt ?? this.readAt,
      createdAt: createdAt,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'user_id': userId,
      'category': category,
      'type': type,
      'title': title,
      'body': body,
      'target_type': targetType,
      'target_id': targetId,
      'deep_link_route': deepLinkRoute,
      'is_read': isRead,
      'read_at': readAt?.toIso8601String(),
      'created_at': createdAt.toIso8601String(),
    };
  }
}
