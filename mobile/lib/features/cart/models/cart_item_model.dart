import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/safe_json_parser.dart';

/// Represents a single item inside the grouped shopping cart (M-CR-01).
class CartItemModel {
  final int id;
  final int productId;
  final String productCode;
  final String title;
  final String? slug;
  final String? primaryImageUrl;
  final String condition;
  final double unitPrice;
  final int quantity;
  final int availableQuantity;
  final double itemSubtotal;
  final String? productStatus;
  final bool isAvailable;
  final bool isSelected;
  final bool isAuctionItem;
  final int? auctionId;
  final DateTime? paymentDeadline;
  final int? remainingPaymentSeconds;
  final DateTime? fetchedAt;
  final bool canDelete;

  const CartItemModel({
    required this.id,
    required this.productId,
    required this.productCode,
    required this.title,
    this.slug,
    this.primaryImageUrl,
    required this.condition,
    required this.unitPrice,
    this.quantity = 1,
    this.availableQuantity = 1,
    required this.itemSubtotal,
    this.productStatus,
    this.isAvailable = true,
    this.isSelected = true,
    this.isAuctionItem = false,
    this.auctionId,
    this.paymentDeadline,
    this.remainingPaymentSeconds,
    this.fetchedAt,
    this.canDelete = true,
  });

  bool get isSoldOut {
    if (isAuctionItem) {
      return !isAvailable || isPaymentDeadlineExpired;
    }
    final normalizedStatus = productStatus?.trim().toUpperCase();
    return availableQuantity <= 0 ||
        normalizedStatus == 'SOLD_OUT' ||
        normalizedStatus == 'SOLD' ||
        !isAvailable;
  }

  bool get isSelectable => isAvailable && !isSoldOut;

  bool get effectiveIsSelected => isSelectable && isSelected;

  bool get isAuctionLocked => isAuctionItem && !canDelete;

  /// Computes remaining payment seconds (>= 0) for won-auction items, or null if not applicable.
  int? computeRemainingPaymentSeconds({DateTime? now}) {
    if (!isAuctionItem) return null;
    final current = now ?? DateTime.now();
    if (remainingPaymentSeconds != null) {
      if (remainingPaymentSeconds! <= 0) return 0;
      final anchor = fetchedAt ?? current;
      final elapsed = current.difference(anchor).inSeconds;
      final rem = remainingPaymentSeconds! - (elapsed > 0 ? elapsed : 0);
      return rem > 0 ? rem : 0;
    }
    if (paymentDeadline != null) {
      final rem = paymentDeadline!.difference(current).inSeconds;
      return rem > 0 ? rem : 0;
    }
    return null;
  }

  bool get isPaymentDeadlineExpired {
    if (!isAuctionItem) return false;
    final rem = computeRemainingPaymentSeconds();
    return rem != null && rem <= 0;
  }

  factory CartItemModel.fromJson(Map<String, dynamic> json) {
    final nowLocal = DateTime.now();
    final int? parsedAuctionId = SafeJsonParser.toNullableInt(
      json['auction_id'],
    );
    final bool parsedIsAuctionItem = SafeJsonParser.toBool(
      json['is_auction_item'],
      defaultValue: parsedAuctionId != null && parsedAuctionId > 0,
    );
    final DateTime? parsedPaymentDeadline = SafeJsonParser.toNullableDateTime(
      json['payment_deadline'] ?? json['payment_expires_at'],
    );
    final int? parsedRemainingPaymentSeconds = SafeJsonParser.toNullableInt(
      json['remaining_payment_seconds'],
    );
    final bool parsedCanDelete = SafeJsonParser.toBool(
      json['can_delete'],
      defaultValue: !parsedIsAuctionItem,
    );

    final double price = SafeJsonParser.toDouble(
      json['unit_price'] ?? json['price'],
    );
    final int rawQty = SafeJsonParser.toInt(json['quantity'], defaultValue: 1);
    final int qty = parsedIsAuctionItem ? 1 : (rawQty > 0 ? rawQty : 1);
    final double subtotal = SafeJsonParser.toDouble(
      json['line_total'] ?? json['item_subtotal'],
      defaultValue: price * qty,
    );

    final Map<String, dynamic>? nestedProduct = json['product'] is Map
        ? Map<String, dynamic>.from(json['product'] as Map)
        : null;

    final int? parsedStock =
        (json['stock_quantity'] ?? nestedProduct?['stock_quantity']) != null
            ? SafeJsonParser.toInt(
                json['stock_quantity'] ?? nestedProduct?['stock_quantity'],
              )
            : null;
    final int? parsedAvailable = json['available_quantity'] != null
        ? SafeJsonParser.toInt(json['available_quantity'])
        : null;
    final int resolvedAvailableQty = parsedIsAuctionItem
        ? 1
        : ((parsedStock != null && parsedAvailable != null)
              ? (parsedStock < parsedAvailable ? parsedStock : parsedAvailable)
              : (parsedStock ?? parsedAvailable ?? 1));

    final String? parsedStatus = SafeJsonParser.toNullableString(
      json['product_status'] ?? json['status'] ?? nestedProduct?['status'],
    );
    final normalizedStatus = parsedStatus?.trim().toUpperCase();
    final bool statusSoldOut =
        !parsedIsAuctionItem &&
        (normalizedStatus == 'SOLD_OUT' || normalizedStatus == 'SOLD');

    final bool rawIsAvailable = SafeJsonParser.toBool(
      json['is_available'],
      defaultValue: true,
    );
    final bool effectiveIsAvailable = parsedIsAuctionItem
        ? rawIsAvailable
        : (rawIsAvailable && resolvedAvailableQty > 0 && !statusSoldOut);

    final bool rawIsSelected = SafeJsonParser.toBool(
      json['is_selected'],
      defaultValue: true,
    );
    final bool effectiveIsSelected =
        effectiveIsAvailable ? rawIsSelected : false;

    String? extractImageFromMap(Map<String, dynamic>? map) {
      if (map == null) return null;
      final direct = SafeJsonParser.toNullableString(
        map['primary_image_url'] ??
            map['product_image'] ??
            map['thumbnail'] ??
            map['image_url'] ??
            map['primary_image_snapshot'],
      );
      if (direct != null && direct.trim().isNotEmpty) {
        return direct.trim();
      }
      final rawPrimary = map['primary_image'];
      if (rawPrimary is Map) {
        final fromPrimary = SafeJsonParser.toNullableString(
          rawPrimary['image_url'] ?? rawPrimary['url'],
        );
        if (fromPrimary != null && fromPrimary.trim().isNotEmpty) {
          return fromPrimary.trim();
        }
      } else if (rawPrimary is String && rawPrimary.trim().isNotEmpty) {
        return rawPrimary.trim();
      }
      final rawImages = map['images'];
      if (rawImages is List && rawImages.isNotEmpty) {
        final first = rawImages.first;
        if (first is Map) {
          final fromFirst = SafeJsonParser.toNullableString(
            first['image_url'] ?? first['url'],
          );
          if (fromFirst != null && fromFirst.trim().isNotEmpty) {
            return fromFirst.trim();
          }
        } else if (first is String && first.trim().isNotEmpty) {
          return first.trim();
        }
      }
      return null;
    }

    final rawImageUrl =
        extractImageFromMap(json) ?? extractImageFromMap(nestedProduct);
    final normalizedImageUrl =
        ProductImageResolver.normalizeImageUrl(rawImageUrl) ?? rawImageUrl;

    return CartItemModel(
      id: SafeJsonParser.toInt(json['id'] ?? json['cart_item_id']),
      productId: SafeJsonParser.toInt(json['product_id']),
      productCode: SafeJsonParser.toStringValue(
        json['product_code'],
        defaultValue: 'PRD-ITEM',
      ),
      title: SafeJsonParser.toStringValue(
        json['title'],
        defaultValue: 'Sản phẩm vintage',
      ),
      slug: SafeJsonParser.toNullableString(json['slug']),
      primaryImageUrl: normalizedImageUrl,
      condition: SafeJsonParser.toStringValue(
        json['condition'],
        defaultValue: 'GOOD',
      ),
      unitPrice: price,
      quantity: qty,
      availableQuantity: resolvedAvailableQty,
      itemSubtotal: subtotal,
      productStatus: parsedStatus,
      isAvailable: effectiveIsAvailable,
      isSelected: effectiveIsSelected,
      isAuctionItem: parsedIsAuctionItem,
      auctionId: parsedAuctionId,
      paymentDeadline: parsedPaymentDeadline,
      remainingPaymentSeconds: parsedRemainingPaymentSeconds,
      fetchedAt: nowLocal,
      canDelete: parsedCanDelete,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'product_id': productId,
      'product_code': productCode,
      'title': title,
      'slug': slug,
      'primary_image_url': primaryImageUrl,
      'condition': condition,
      'unit_price': unitPrice,
      'quantity': quantity,
      'available_quantity': availableQuantity,
      'item_subtotal': itemSubtotal,
      if (productStatus != null) 'product_status': productStatus,
      'is_available': isAvailable,
      'is_selected': effectiveIsSelected,
      'is_auction_item': isAuctionItem,
      if (auctionId != null) 'auction_id': auctionId,
      if (paymentDeadline != null)
        'payment_deadline': paymentDeadline!.toIso8601String(),
      if (remainingPaymentSeconds != null)
        'remaining_payment_seconds': remainingPaymentSeconds,
      'can_delete': canDelete,
    };
  }

  CartItemModel copyWith({
    int? id,
    int? productId,
    String? productCode,
    String? title,
    String? slug,
    String? primaryImageUrl,
    String? condition,
    double? unitPrice,
    int? quantity,
    int? availableQuantity,
    double? itemSubtotal,
    String? productStatus,
    bool? isAvailable,
    bool? isSelected,
    bool? isAuctionItem,
    int? auctionId,
    DateTime? paymentDeadline,
    int? remainingPaymentSeconds,
    DateTime? fetchedAt,
    bool? canDelete,
  }) {
    final resolvedIsAuction = isAuctionItem ?? this.isAuctionItem;
    final newPrice = unitPrice ?? this.unitPrice;
    final newQty = resolvedIsAuction ? 1 : (quantity ?? this.quantity);
    return CartItemModel(
      id: id ?? this.id,
      productId: productId ?? this.productId,
      productCode: productCode ?? this.productCode,
      title: title ?? this.title,
      slug: slug ?? this.slug,
      primaryImageUrl: primaryImageUrl ?? this.primaryImageUrl,
      condition: condition ?? this.condition,
      unitPrice: newPrice,
      quantity: newQty,
      availableQuantity: availableQuantity ?? this.availableQuantity,
      itemSubtotal: itemSubtotal ?? (newPrice * newQty),
      productStatus: productStatus ?? this.productStatus,
      isAvailable: isAvailable ?? this.isAvailable,
      isSelected: isSelected ?? this.isSelected,
      isAuctionItem: resolvedIsAuction,
      auctionId: auctionId ?? this.auctionId,
      paymentDeadline: paymentDeadline ?? this.paymentDeadline,
      remainingPaymentSeconds:
          remainingPaymentSeconds ?? this.remainingPaymentSeconds,
      fetchedAt: fetchedAt ?? this.fetchedAt,
      canDelete: canDelete ?? this.canDelete,
    );
  }
}
