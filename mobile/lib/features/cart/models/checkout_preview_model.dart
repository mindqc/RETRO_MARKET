import '../../../core/utils/safe_json_parser.dart';
import '../../profile/models/user_address_model.dart';
import 'cart_item_model.dart';

/// Previews order financial breakdown separated per seller group (DEC-04 / M-OR-01).
class CheckoutOrderGroupPreviewModel {
  final int sellerId;
  final String shopName;
  final String? shopSlug;
  final String? avatarUrl;
  final double trustScore;
  final List<CartItemModel> items;
  final double itemSubtotal;
  final String shippingMethod;
  final double shippingFee;
  final String? voucherCode;
  final double discountAmount;
  final double protectionFeeRate;
  final double protectionFixedFee;
  final double buyerProtectionFee;
  final double totalAmount;
  final double sellerNetAmount;

  const CheckoutOrderGroupPreviewModel({
    required this.sellerId,
    required this.shopName,
    this.shopSlug,
    this.avatarUrl,
    this.trustScore = 100.0,
    required this.items,
    required this.itemSubtotal,
    this.shippingMethod = 'FAST',
    this.shippingFee = 25000.0,
    this.voucherCode,
    this.discountAmount = 0.0,
    this.protectionFeeRate = 0.06,
    this.protectionFixedFee = 7000.0,
    required this.buyerProtectionFee,
    required this.totalAmount,
    required this.sellerNetAmount,
  });

  factory CheckoutOrderGroupPreviewModel.fromJson(Map<String, dynamic> json) {
    int sId = 0;
    String name = 'Tiệm Đồ Si';
    String? slug;
    String? avatar;
    double trust = 100.0;

    if (json['seller'] is Map<String, dynamic>) {
      final s = json['seller'] as Map<String, dynamic>;
      sId = SafeJsonParser.toInt(s['id'] ?? s['seller_id']);
      name = SafeJsonParser.toStringValue(
        s['display_name'] ?? s['shop_name'] ?? s['name'],
        defaultValue: 'Tiệm Đồ Si',
      );
      slug = SafeJsonParser.toNullableString(s['shop_slug']);
      avatar = SafeJsonParser.toNullableString(s['avatar_url']);
      trust = SafeJsonParser.toDouble(s['trust_score'], defaultValue: 100.0);
    } else {
      sId = SafeJsonParser.toInt(json['seller_id']);
      name = SafeJsonParser.toStringValue(json['shop_name'], defaultValue: 'Tiệm Đồ Si');
      slug = SafeJsonParser.toNullableString(json['shop_slug']);
    }

    final rawItems = json['items'];
    final List<CartItemModel> parsedItems = [];
    if (rawItems is List) {
      for (final it in rawItems) {
        if (it is Map<String, dynamic>) {
          parsedItems.add(CartItemModel.fromJson(it));
        } else if (it is Map) {
          parsedItems.add(CartItemModel.fromJson(Map<String, dynamic>.from(it)));
        }
      }
    }

    final sub = SafeJsonParser.toDouble(json['subtotal'] ?? json['item_subtotal']);
    final rate = SafeJsonParser.toDouble(json['protection_fee_rate'], defaultValue: 0.06);
    final fixedFee = SafeJsonParser.toDouble(json['protection_fixed_fee'], defaultValue: 7000.0);
    final fee = SafeJsonParser.toDouble(
      json['buyer_protection_fee'],
      defaultValue: (sub * rate + fixedFee).roundToDouble(),
    );
    final shipMethod = SafeJsonParser.toStringValue(
      json['shipping_method'],
      defaultValue: 'FAST',
    ).toUpperCase();
    final ship = SafeJsonParser.toDouble(
      json['shipping_fee'],
      defaultValue: shipMethod == 'EXPRESS' ? 55000.0 : 25000.0,
    );
    final vCode = SafeJsonParser.toNullableString(json['voucher_code'])?.toUpperCase();
    final discount = SafeJsonParser.toDouble(json['discount_amount'], defaultValue: 0.0);
    final computedDefaultTotal = (sub + ship + fee - discount).clamp(0.0, double.infinity);
    final total = SafeJsonParser.toDouble(
      json['total_amount'],
      defaultValue: computedDefaultTotal,
    );
    final net = SafeJsonParser.toDouble(json['seller_net_amount'], defaultValue: sub);

    return CheckoutOrderGroupPreviewModel(
      sellerId: sId,
      shopName: name,
      shopSlug: slug,
      avatarUrl: avatar,
      trustScore: trust,
      items: parsedItems,
      itemSubtotal: sub,
      shippingMethod: shipMethod,
      shippingFee: ship,
      voucherCode: vCode,
      discountAmount: discount,
      protectionFeeRate: rate,
      protectionFixedFee: fixedFee,
      buyerProtectionFee: fee,
      totalAmount: total,
      sellerNetAmount: net,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'seller': {
        'id': sellerId,
        'display_name': shopName,
        'shop_slug': shopSlug,
        'avatar_url': avatarUrl,
        'trust_score': trustScore,
      },
      'items': items.map((i) => i.toJson()).toList(),
      'subtotal': itemSubtotal,
      'item_subtotal': itemSubtotal,
      'shipping_method': shippingMethod,
      'shipping_fee': shippingFee,
      if (voucherCode != null) 'voucher_code': voucherCode,
      'discount_amount': discountAmount,
      'protection_fee_rate': protectionFeeRate,
      'protection_fixed_fee': protectionFixedFee,
      'buyer_protection_fee': buyerProtectionFee,
      'total_amount': totalAmount,
      'seller_net_amount': sellerNetAmount,
    };
  }
}

/// Grand preview model for order checkout confirmation (DEC-04 / M-OR-01).
class CheckoutPreviewModel {
  final String source; // 'CART', 'BUY_NOW', or 'AUCTION'
  final String shippingMethod; // 'FAST' or 'EXPRESS'
  final String? voucherCode;
  final String? note;
  final UserAddressModel? shippingAddress;
  final List<CheckoutOrderGroupPreviewModel> orderGroups;
  final int sellersCount;
  final int itemsCount;
  final double totalItemSubtotal;
  final double totalShippingFee;
  final double totalBuyerProtectionFee;
  final double totalDiscountAmount;
  final double grandTotalAmount;

  const CheckoutPreviewModel({
    required this.source,
    this.shippingMethod = 'FAST',
    this.voucherCode,
    this.note,
    this.shippingAddress,
    required this.orderGroups,
    this.sellersCount = 1,
    this.itemsCount = 1,
    required this.totalItemSubtotal,
    this.totalShippingFee = 25000.0,
    required this.totalBuyerProtectionFee,
    this.totalDiscountAmount = 0.0,
    required this.grandTotalAmount,
  });

  factory CheckoutPreviewModel.fromJson(Map<String, dynamic> json) {
    UserAddressModel? addr;
    if (json['shipping_address'] is Map<String, dynamic>) {
      addr = UserAddressModel.fromJson(json['shipping_address'] as Map<String, dynamic>);
    } else if (json['shipping_address'] is Map) {
      addr = UserAddressModel.fromJson(
        Map<String, dynamic>.from(json['shipping_address'] as Map),
      );
    }

    final rawGroups = json['seller_groups'];
    final List<CheckoutOrderGroupPreviewModel> groups = [];
    if (rawGroups is List) {
      for (final g in rawGroups) {
        if (g is Map<String, dynamic>) {
          groups.add(CheckoutOrderGroupPreviewModel.fromJson(g));
        } else if (g is Map) {
          groups.add(
            CheckoutOrderGroupPreviewModel.fromJson(Map<String, dynamic>.from(g)),
          );
        }
      }
    }

    final summary = json['summary'] is Map<String, dynamic>
        ? json['summary'] as Map<String, dynamic>
        : (json['summary'] is Map
            ? Map<String, dynamic>.from(json['summary'] as Map)
            : <String, dynamic>{});

    final String shipMethod = SafeJsonParser.toStringValue(
      json['shipping_method'],
      defaultValue: 'FAST',
    ).toUpperCase();
    final String? vCode = SafeJsonParser.toNullableString(
      json['voucher_code'],
    )?.toUpperCase();
    final String? parsedNote = SafeJsonParser.toNullableString(json['note']);

    final double subtotal = SafeJsonParser.toDouble(
      summary['subtotal'] ??
          summary['item_subtotal'] ??
          json['subtotal'] ??
          json['total_item_subtotal'],
      defaultValue: groups.fold(0.0, (sum, g) => sum + g.itemSubtotal),
    );
    final double ship = SafeJsonParser.toDouble(
      summary['shipping_fee'] ?? json['shipping_fee'] ?? json['total_shipping_fee'],
      defaultValue: groups.fold(0.0, (sum, g) => sum + g.shippingFee),
    );
    final double protectionFee = SafeJsonParser.toDouble(
      summary['buyer_protection_fee'] ?? json['total_buyer_protection_fee'],
      defaultValue: groups.fold(0.0, (sum, g) => sum + g.buyerProtectionFee),
    );
    final double discount = SafeJsonParser.toDouble(
      summary['discount_amount'] ?? json['discount_amount'],
      defaultValue: groups.fold(0.0, (sum, g) => sum + g.discountAmount),
    );
    final double defaultGrandTotal =
        (subtotal + ship + protectionFee - discount).clamp(0.0, double.infinity);
    final double grandTotal = SafeJsonParser.toDouble(
      summary['total_amount'] ??
          summary['grand_total'] ??
          json['total_amount'] ??
          json['grand_total_amount'],
      defaultValue: defaultGrandTotal,
    );

    return CheckoutPreviewModel(
      source: SafeJsonParser.toStringValue(json['source'], defaultValue: 'CART').toUpperCase(),
      shippingMethod: shipMethod,
      voucherCode: vCode,
      note: parsedNote,
      shippingAddress: addr,
      orderGroups: groups,
      sellersCount: SafeJsonParser.toInt(summary['sellers_count'], defaultValue: groups.length),
      itemsCount: SafeJsonParser.toInt(
        summary['items_count'],
        defaultValue: groups.fold(
          0,
          (sum, g) => sum + g.items.fold<int>(0, (s, i) => s + i.quantity),
        ),
      ),
      totalItemSubtotal: subtotal,
      totalShippingFee: ship,
      totalBuyerProtectionFee: protectionFee,
      totalDiscountAmount: discount,
      grandTotalAmount: grandTotal,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'source': source,
      'shipping_method': shippingMethod,
      if (voucherCode != null) 'voucher_code': voucherCode,
      if (note != null) 'note': note,
      'shipping_address': shippingAddress?.toJson(),
      'seller_groups': orderGroups.map((g) => g.toJson()).toList(),
      'subtotal': totalItemSubtotal,
      'shipping_fee': totalShippingFee,
      'discount_amount': totalDiscountAmount,
      'total_amount': grandTotalAmount,
      'summary': {
        'sellers_count': sellersCount,
        'items_count': itemsCount,
        'subtotal': totalItemSubtotal,
        'item_subtotal': totalItemSubtotal,
        'shipping_fee': totalShippingFee,
        'buyer_protection_fee': totalBuyerProtectionFee,
        'discount_amount': totalDiscountAmount,
        'total_amount': grandTotalAmount,
        'grand_total': grandTotalAmount,
      },
    };
  }

  CheckoutPreviewModel copyWith({
    String? source,
    String? shippingMethod,
    String? voucherCode,
    bool clearVoucherCode = false,
    String? note,
    UserAddressModel? shippingAddress,
    List<CheckoutOrderGroupPreviewModel>? orderGroups,
    int? sellersCount,
    int? itemsCount,
    double? totalItemSubtotal,
    double? totalShippingFee,
    double? totalBuyerProtectionFee,
    double? totalDiscountAmount,
    double? grandTotalAmount,
  }) {
    return CheckoutPreviewModel(
      source: source ?? this.source,
      shippingMethod: shippingMethod ?? this.shippingMethod,
      voucherCode: clearVoucherCode ? null : (voucherCode ?? this.voucherCode),
      note: note ?? this.note,
      shippingAddress: shippingAddress ?? this.shippingAddress,
      orderGroups: orderGroups ?? this.orderGroups,
      sellersCount: sellersCount ?? this.sellersCount,
      itemsCount: itemsCount ?? this.itemsCount,
      totalItemSubtotal: totalItemSubtotal ?? this.totalItemSubtotal,
      totalShippingFee: totalShippingFee ?? this.totalShippingFee,
      totalBuyerProtectionFee:
          totalBuyerProtectionFee ?? this.totalBuyerProtectionFee,
      totalDiscountAmount: totalDiscountAmount ?? this.totalDiscountAmount,
      grandTotalAmount: grandTotalAmount ?? this.grandTotalAmount,
    );
  }
}
