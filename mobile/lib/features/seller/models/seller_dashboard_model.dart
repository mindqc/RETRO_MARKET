import '../../../core/utils/safe_json_parser.dart';

/// Metrics and action counters for the Seller Channel Hub (M-SL-01).
class SellerDashboardModel {
  final String shopName;
  final String? shopSlug;
  final double trustScore;
  final double walletBalance;
  final double escrowHeldBalance;
  final double totalRevenue;
  final double totalSales;
  final double averageRating;
  final int reviewCount;
  final int completedOrdersCount;
  final int pendingShipmentCount;
  final int preparingOrdersCount;
  final int shippingOrdersCount;
  final int deliveredOrdersCount;
  final int ordersToProcessCount;
  final int disputedOrdersCount;
  final int cancelledOrdersCount;
  final int pendingReviewCount;
  final int rejectedProductsCount;
  final int activeProductsCount;
  final int hiddenProductsCount;
  final int soldOutProductsCount;
  final int activeAuctionsCount;

  const SellerDashboardModel({
    required this.shopName,
    this.shopSlug,
    this.trustScore = 100.0,
    this.walletBalance = 0.0,
    this.escrowHeldBalance = 0.0,
    this.totalRevenue = 0.0,
    this.totalSales = 0.0,
    this.averageRating = 5.0,
    this.reviewCount = 0,
    this.completedOrdersCount = 0,
    this.pendingShipmentCount = 0,
    this.preparingOrdersCount = 0,
    this.shippingOrdersCount = 0,
    this.deliveredOrdersCount = 0,
    this.ordersToProcessCount = 0,
    this.disputedOrdersCount = 0,
    this.cancelledOrdersCount = 0,
    this.pendingReviewCount = 0,
    this.rejectedProductsCount = 0,
    this.activeProductsCount = 0,
    this.hiddenProductsCount = 0,
    this.soldOutProductsCount = 0,
    this.activeAuctionsCount = 0,
  });

  /// Backward-compatible aliases
  int get paidOrdersCount => pendingShipmentCount;
  int get soldProductsCount => soldOutProductsCount;
  int get cancelledOrDisputedOrdersCount =>
      disputedOrdersCount + cancelledOrdersCount;
  double get availableBalance => walletBalance;
  double get effectiveTotalSales =>
      totalSales > 0 ? totalSales : totalRevenue;

  factory SellerDashboardModel.fromJson(Map<String, dynamic> json) {
    final actionCounters = json['action_counters'] is Map<String, dynamic>
        ? json['action_counters'] as Map<String, dynamic>
        : <String, dynamic>{};

    final rawSlug = SafeJsonParser.toNullableString(json['shop_slug']);
    final resolvedShopName = SafeJsonParser.toStringValue(
      json['shop_name'] ?? json['name'] ?? json['display_name'],
      defaultValue: rawSlug != null && rawSlug.isNotEmpty
          ? '@$rawSlug'
          : 'Tiệm Đồ Si Vintage',
    );

    final pendingShip = SafeJsonParser.toInt(
      json['pending_shipment_count'] ??
          actionCounters['orders_pending_shipment'] ??
          json['paid_orders_count'],
    );
    final preparing = SafeJsonParser.toInt(
      json['preparing_orders_count'] ?? actionCounters['orders_preparing'],
    );
    final toProcess = SafeJsonParser.toInt(
      json['orders_to_process_count'] ?? actionCounters['orders_to_process'],
      defaultValue: pendingShip + preparing,
    );
    final parsedRevenue = SafeJsonParser.toDouble(json['total_revenue']);
    final parsedSales = SafeJsonParser.toDouble(
      json['total_sales'],
      defaultValue: parsedRevenue,
    );

    return SellerDashboardModel(
      shopName: resolvedShopName,
      shopSlug: rawSlug,
      trustScore:
          SafeJsonParser.toDouble(json['trust_score'], defaultValue: 100.0),
      walletBalance: SafeJsonParser.toDouble(
        json['available_balance'] ?? json['wallet_balance'],
      ),
      escrowHeldBalance: SafeJsonParser.toDouble(json['escrow_held_balance']),
      totalRevenue: parsedRevenue,
      totalSales: parsedSales > 0 ? parsedSales : parsedRevenue,
      averageRating:
          SafeJsonParser.toDouble(json['average_rating'], defaultValue: 0.0),
      reviewCount: SafeJsonParser.toInt(json['review_count']),
      completedOrdersCount: SafeJsonParser.toInt(json['completed_orders_count']),
      pendingShipmentCount: pendingShip,
      preparingOrdersCount: preparing,
      shippingOrdersCount: SafeJsonParser.toInt(
        json['shipping_orders_count'] ?? actionCounters['orders_shipping'],
      ),
      deliveredOrdersCount: SafeJsonParser.toInt(
        json['delivered_orders_count'] ?? actionCounters['orders_delivered'],
      ),
      ordersToProcessCount: toProcess,
      disputedOrdersCount: SafeJsonParser.toInt(
        actionCounters['open_disputes'] ?? json['disputed_orders_count'],
      ),
      cancelledOrdersCount: SafeJsonParser.toInt(
        json['cancelled_orders_count'] ?? actionCounters['orders_cancelled'],
      ),
      pendingReviewCount: SafeJsonParser.toInt(
        actionCounters['products_pending_review'] ??
            json['pending_review_count'],
      ),
      rejectedProductsCount: SafeJsonParser.toInt(
        actionCounters['products_rejected'] ?? json['rejected_products_count'],
      ),
      activeProductsCount: SafeJsonParser.toInt(
        json['active_products_count'] ?? actionCounters['products_approved'],
      ),
      hiddenProductsCount: SafeJsonParser.toInt(
        json['hidden_products_count'] ?? actionCounters['products_hidden'],
      ),
      soldOutProductsCount: SafeJsonParser.toInt(
        json['sold_out_products_count'] ??
            actionCounters['products_sold'] ??
            json['sold_products_count'],
      ),
      activeAuctionsCount: SafeJsonParser.toInt(json['active_auctions_count']),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'shop_name': shopName,
      'shop_slug': shopSlug,
      'trust_score': trustScore,
      'wallet_balance': walletBalance,
      'available_balance': walletBalance,
      'escrow_held_balance': escrowHeldBalance,
      'total_revenue': totalRevenue,
      'total_sales': effectiveTotalSales,
      'average_rating': averageRating,
      'review_count': reviewCount,
      'completed_orders_count': completedOrdersCount,
      'pending_shipment_count': pendingShipmentCount,
      'preparing_orders_count': preparingOrdersCount,
      'shipping_orders_count': shippingOrdersCount,
      'delivered_orders_count': deliveredOrdersCount,
      'orders_to_process_count': ordersToProcessCount,
      'active_products_count': activeProductsCount,
      'hidden_products_count': hiddenProductsCount,
      'sold_out_products_count': soldOutProductsCount,
      'active_auctions_count': activeAuctionsCount,
      'action_counters': {
        'orders_pending_shipment': pendingShipmentCount,
        'orders_preparing': preparingOrdersCount,
        'orders_shipping': shippingOrdersCount,
        'orders_delivered': deliveredOrdersCount,
        'orders_to_process': ordersToProcessCount,
        'open_disputes': disputedOrdersCount,
        'orders_cancelled': cancelledOrdersCount,
        'products_pending_review': pendingReviewCount,
        'products_rejected': rejectedProductsCount,
        'products_approved': activeProductsCount,
        'products_hidden': hiddenProductsCount,
        'products_sold': soldOutProductsCount,
      },
    };
  }
}
