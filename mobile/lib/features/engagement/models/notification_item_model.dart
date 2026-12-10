import '../../../core/utils/safe_json_parser.dart';

/// Notification item model for In-App Notification Center (M-NT-01)
class NotificationItemModel {
  final int id;
  final int userId;
  final String category; // 'AUCTION', 'ORDER', 'SHOP_PROMO', 'SYSTEM'
  final String type; // Raw backend notification type (e.g. AUCTION_WON, SELLER_NEW_ORDER, ORDER_REVIEW, SHOP_PROMO)
  final String title;
  final String body;
  final String? targetType;
  final int? targetId;
  final String? deepLinkRoute;
  final Map<String, dynamic>? data;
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
    this.data,
    this.isRead = false,
    this.readAt,
    required this.createdAt,
  });

  factory NotificationItemModel.fromJson(Map<String, dynamic> json) {
    final payload = json['data'] is Map
        ? Map<String, dynamic>.from(json['data'] as Map)
        : (json['meta'] is Map
              ? Map<String, dynamic>.from(json['meta'] as Map)
              : (json['payload'] is Map
                    ? Map<String, dynamic>.from(json['payload'] as Map)
                    : null));

    final mergedPayload = <String, dynamic>{
      if (payload != null) ...payload,
      if (json['listing_type'] != null &&
          !(payload?.containsKey('listing_type') ?? false))
        'listing_type': json['listing_type'],
      if (json['auction_id'] != null &&
          !(payload?.containsKey('auction_id') ?? false))
        'auction_id': json['auction_id'],
    };
    final effectivePayload = mergedPayload.isNotEmpty ? mergedPayload : null;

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
      json['target_id'] ?? payload?['target_id'] ?? payload?['order_id'],
    );
    final parsedDeepLink = SafeJsonParser.toNullableString(
      json['deep_link_route'] ??
          json['deep_link'] ??
          payload?['deep_link_route'] ??
          payload?['deep_link'],
    );

    final combinedSignal =
        '$rawCategoryHint|$rawType|${parsedTargetType ?? ''}|${SafeJsonParser.toNullableString(effectivePayload?['listing_type'])?.toUpperCase() ?? ''}';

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
      data: effectivePayload,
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

  String? get listingType {
    final raw = SafeJsonParser.toNullableString(data?['listing_type'])?.trim();
    return (raw != null && raw.isNotEmpty) ? raw.toUpperCase() : null;
  }

  int? get auctionId {
    final fromData = SafeJsonParser.toNullableInt(data?['auction_id']);
    if (fromData != null && fromData > 0) return fromData;

    final link = deepLinkRoute?.trim();
    if (link != null && link.isNotEmpty) {
      final match = RegExp(r'^/auctions/(\d+)').firstMatch(link);
      if (match != null) {
        final parsed = int.tryParse(match.group(1)!);
        if (parsed != null && parsed > 0) return parsed;
      }
    }

    final normalizedTargetType = targetType?.trim().toUpperCase();
    if ((normalizedTargetType == 'AUCTION' ||
            normalizedTargetType == 'AUCTIONS' ||
            normalizedTargetType == 'AUCTION_BID' ||
            normalizedTargetType == 'AUCTION_RESULT' ||
            normalizedTargetType == 'BID') &&
        targetId != null &&
        targetId! > 0) {
      return targetId;
    }

    return null;
  }

  bool get isAuctionListing {
    if (listingType == 'AUCTION') return true;
    final aid = auctionId;
    return aid != null && aid > 0;
  }

  int? get orderId {
    final fromData = SafeJsonParser.toNullableInt(data?['order_id']);
    if (fromData != null && fromData > 0) return fromData;
    final fromTarget = targetId;
    if (fromTarget != null && fromTarget > 0) return fromTarget;
    return null;
  }

  String? get orderCode {
    final raw = SafeJsonParser.toNullableString(data?['order_code'])?.trim();
    return (raw != null && raw.isNotEmpty) ? raw : null;
  }

  String? get orderStatus {
    final raw = SafeJsonParser.toNullableString(
      data?['status'] ?? data?['order_status'],
    )?.trim();
    return (raw != null && raw.isNotEmpty) ? raw.toUpperCase() : null;
  }

  String? get role {
    final raw = SafeJsonParser.toNullableString(data?['role'])?.trim();
    return (raw != null && raw.isNotEmpty) ? raw.toLowerCase() : null;
  }

  /// True when this notification represents a seller-side order event
  /// (e.g. `SELLER_NEW_ORDER`, `role == 'seller'`, or `/seller/orders/...` deep link).
  bool get isSellerOrderNotification {
    final rawRole = role;
    final deepLink = deepLinkRoute?.trim() ?? '';
    if (rawRole == 'buyer' || deepLink.startsWith('/buyer/')) {
      return false;
    }

    final upperType = type.trim().toUpperCase();
    if (upperType == 'SELLER_NEW_ORDER' ||
        upperType.startsWith('SELLER_ORDER') ||
        upperType == 'ORDER_PAID') {
      return true;
    }
    if (rawRole == 'seller') {
      return true;
    }
    if (deepLink.startsWith('/seller/orders')) {
      return true;
    }
    return false;
  }

  /// Target tab key on [SellerOrdersScreen] for seller order notifications (defaults to `PREPARING`).
  String get sellerOrdersTargetTab {
    final status = orderStatus;
    if (status != null) {
      if (status == 'SHIPPING' || status == 'SHIPPED') return 'SHIPPING';
      if (status == 'DELIVERED') return 'DELIVERED';
      if (status == 'COMPLETED') return 'COMPLETED';
      if (status == 'CANCELLED' ||
          status == 'REFUNDED' ||
          status == 'REFUND_PENDING') {
        return 'CANCELLED,REFUNDED,REFUND_PENDING';
      }
      return 'PREPARING';
    }

    final upperType = type.trim().toUpperCase();
    if (upperType == 'ORDER_CANCELLED' ||
        upperType == 'ORDER_CANCEL_APPROVED') {
      return 'CANCELLED,REFUNDED,REFUND_PENDING';
    }
    if (upperType.contains('SHIPPING') ||
        upperType.contains('OUT_FOR_DELIVERY')) {
      return 'SHIPPING';
    }
    if (upperType == 'ORDER_DELIVERED') return 'DELIVERED';
    if (upperType == 'ORDER_COMPLETED') return 'COMPLETED';
    return 'PREPARING';
  }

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
      data: data,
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
      'data': data,
      'is_read': isRead,
      'read_at': readAt?.toIso8601String(),
      'created_at': createdAt.toIso8601String(),
    };
  }
}
