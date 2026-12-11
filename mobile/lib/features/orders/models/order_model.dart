import '../../../core/utils/safe_json_parser.dart';
import 'dispute_model.dart';
import 'order_item_snapshot_model.dart';
import 'shipment_model.dart';

/// Full Order domain model managing 4 independent state machines, financial equation (DEC-04),
/// immutable product snapshots, and 3-tier cancellation (DEC-06 / M-OR-02..05 / M-SL-05..07).
class OrderModel {
  final int id;
  final String orderCode;
  final int buyerId;
  final String buyerName;
  final int sellerId;
  final String shopName;
  final String? shopSlug;
  final String? sellerAvatarUrl;
  final double trustScore;

  // Shipping address snapshot
  final String recipientName;
  final String recipientPhone;
  final String fullAddress;
  final Map<String, dynamic> shippingAddressSnapshot;

  // 4 Independent State Machines
  final String orderStatus; // PENDING_PAYMENT, PAID, PREPARING, SHIPPED, DELIVERED, COMPLETED, CANCELLED
  final String paymentStatus; // PENDING, PAID, REFUNDED
  final String escrowStatus; // PENDING, HELD / ESCROW_HELD, FROZEN / DISPUTE_FROZEN, RELEASED, REFUNDED
  final bool isEscrowReleased;
  final String disputeStatus; // NONE, OPEN, NEED_MORE_INFO, RESOLVED

  // Transparent Financial Equation (DEC-04)
  final double itemSubtotal;
  final double shippingFee;
  final double buyerProtectionFee;
  final double totalAmount;
  final double sellerNetPayout; // 100% itemSubtotal

  // Cancellation & Workflow Controls (DEC-06 / DEC-07)
  final bool cancellationRequested;
  final String? cancellationRequestReason;
  final String? cancelledByRole;
  final String? cancelReason;
  final String? sellerCancelRejectReason;

  // Timestamps
  final DateTime? paymentExpiresAt;
  final DateTime? paidAt;
  final DateTime? preparingAt;
  final DateTime? shippedAt;
  final DateTime? deliveredAt;
  final DateTime? autoCompleteAt;
  final DateTime? completedAt;
  final DateTime? cancelledAt;
  final DateTime? createdAt;
  final DateTime? disputeDeadlineAt;

  // Auxiliary IDs & Flags
  final int? paymentId;
  final int? auctionId;
  final String? orderSource;
  final String? paymentMethod;
  final String? shippingMethod;
  final int? activeDisputeId;
  final bool canReview;
  final bool canDispute;

  // Relational Collections
  final List<OrderItemSnapshotModel> items;
  final ShipmentModel? shipment;
  final DisputeModel? dispute;
  final int trackingStep;
  final String? nextTrackingLabel;
  final List<ShipmentTimelineEventModel> trackingEvents;

  const OrderModel({
    required this.id,
    required this.orderCode,
    required this.buyerId,
    required this.buyerName,
    required this.sellerId,
    required this.shopName,
    this.shopSlug,
    this.sellerAvatarUrl,
    this.trustScore = 100.0,
    required this.recipientName,
    required this.recipientPhone,
    required this.fullAddress,
    this.shippingAddressSnapshot = const {},
    required this.orderStatus,
    required this.paymentStatus,
    required this.escrowStatus,
    this.isEscrowReleased = false,
    required this.disputeStatus,
    required this.itemSubtotal,
    this.shippingFee = 0.0,
    required this.buyerProtectionFee,
    required this.totalAmount,
    required this.sellerNetPayout,
    this.cancellationRequested = false,
    this.cancellationRequestReason,
    this.cancelledByRole,
    this.cancelReason,
    this.sellerCancelRejectReason,
    this.paymentExpiresAt,
    this.paidAt,
    this.preparingAt,
    this.shippedAt,
    this.deliveredAt,
    this.autoCompleteAt,
    this.completedAt,
    this.cancelledAt,
    this.createdAt,
    this.disputeDeadlineAt,
    this.paymentId,
    this.auctionId,
    this.orderSource,
    this.paymentMethod,
    this.shippingMethod,
    this.activeDisputeId,
    this.canReview = false,
    this.canDispute = false,
    this.items = const [],
    this.shipment,
    this.dispute,
    this.trackingStep = 0,
    this.nextTrackingLabel,
    this.trackingEvents = const [],
  });

  // State Convenience Getters
  bool get isPendingPayment => orderStatus == 'PENDING_PAYMENT';
  bool get isConfirmed => orderStatus == 'CONFIRMED';
  bool get isPaid => orderStatus == 'PAID';
  bool get isPreparing => orderStatus == 'PREPARING';
  bool get isShipping => orderStatus == 'SHIPPING' || orderStatus == 'SHIPPED';
  bool get isShipped => isShipping;
  bool get isDelivered => orderStatus == 'DELIVERED';
  bool get isCompleted => orderStatus == 'COMPLETED';
  bool get isCancelled => orderStatus == 'CANCELLED';
  bool get isRefundPending =>
      orderStatus == 'REFUND_PENDING' ||
      paymentStatus == 'REFUND_PENDING' ||
      escrowStatus == 'REFUND_PENDING';
  bool get hasDispute =>
      dispute != null ||
      (activeDisputeId != null && activeDisputeId! > 0) ||
      (disputeStatus != 'NONE' && disputeStatus.isNotEmpty);
  bool get isDisputed =>
      (disputeStatus != 'NONE' &&
          disputeStatus.isNotEmpty &&
          !DisputeModel.terminalStatuses.contains(disputeStatus.toUpperCase())) ||
      (dispute != null && !dispute!.isTerminal);

  // Source & Pre-Cancellation Payment Getters
  bool get isCod => paymentMethod?.toUpperCase() == 'COD';
  bool get isAuctionOrder =>
      (auctionId != null && auctionId! > 0) ||
      orderSource?.toUpperCase() == 'AUCTION';
  bool get wasPaidBeforeCancel =>
      isPaid || paymentStatus == 'PAID' || isEscrowHeld || paidAt != null;

  // Escrow State Getters
  bool get isEscrowHeld =>
      escrowStatus == 'HELD' || escrowStatus == 'ESCROW_HELD';
  bool get isEscrowFrozen =>
      escrowStatus == 'FROZEN' || escrowStatus == 'DISPUTE_FROZEN';
  bool get isEscrowRefunded => escrowStatus == 'REFUNDED';

  // 3-Tier Cancellation Capabilities (DEC-06)
  bool get canBuyerCancelImmediately =>
      isPendingPayment || isConfirmed || isPaid;
  bool get canBuyerRequestCancel => isPreparing && !cancellationRequested;
  bool get canBuyerWithdrawCancel => isPreparing && cancellationRequested;
  bool get canSellerRespondCancel => isPreparing && cancellationRequested;

  // Completion & Dispute Capabilities
  DateTime? get effectiveDisputeDeadlineAt =>
      disputeDeadlineAt ?? createdAt?.add(const Duration(days: 15));
  bool get isDisputeWindowExpired {
    final deadline = effectiveDisputeDeadlineAt;
    if (deadline == null) {
      return isCompleted && !hasDispute && !canDispute;
    }
    return DateTime.now().isAfter(deadline) ||
        (isCompleted && !hasDispute && !canDispute);
  }

  bool get canBuyerConfirmDelivery => isDelivered && !hasDispute;
  bool get canBuyerOpenDispute => isCompleted && !hasDispute && canDispute;

  OrderModel copyWith({
    String? orderStatus,
    String? escrowStatus,
    bool? isEscrowReleased,
    String? disputeStatus,
    int? activeDisputeId,
    DisputeModel? dispute,
    bool? canReview,
    DateTime? disputeDeadlineAt,
    bool? canDispute,
  }) {
    final nextOrderStatus = orderStatus ?? this.orderStatus;
    final nextDisputeStatus = disputeStatus ?? this.disputeStatus;
    final nextActiveDisputeId = activeDisputeId ?? this.activeDisputeId;
    final nextDispute = dispute ?? this.dispute;
    final nextHasDispute =
        nextDispute != null ||
        (nextActiveDisputeId != null && nextActiveDisputeId > 0) ||
        (nextDisputeStatus != 'NONE' && nextDisputeStatus.isNotEmpty);
    final nextCanDispute =
        canDispute ??
        (nextHasDispute
            ? false
            : (nextOrderStatus == 'COMPLETED' ? this.canDispute : false));

    return OrderModel(
      id: id,
      orderCode: orderCode,
      buyerId: buyerId,
      buyerName: buyerName,
      sellerId: sellerId,
      shopName: shopName,
      shopSlug: shopSlug,
      sellerAvatarUrl: sellerAvatarUrl,
      trustScore: trustScore,
      recipientName: recipientName,
      recipientPhone: recipientPhone,
      fullAddress: fullAddress,
      shippingAddressSnapshot: shippingAddressSnapshot,
      orderStatus: nextOrderStatus,
      paymentStatus: paymentStatus,
      escrowStatus: escrowStatus ?? this.escrowStatus,
      isEscrowReleased: isEscrowReleased ?? this.isEscrowReleased,
      disputeStatus: nextDisputeStatus,
      itemSubtotal: itemSubtotal,
      shippingFee: shippingFee,
      buyerProtectionFee: buyerProtectionFee,
      totalAmount: totalAmount,
      sellerNetPayout: sellerNetPayout,
      cancellationRequested: cancellationRequested,
      cancellationRequestReason: cancellationRequestReason,
      cancelledByRole: cancelledByRole,
      cancelReason: cancelReason,
      sellerCancelRejectReason: sellerCancelRejectReason,
      paymentExpiresAt: paymentExpiresAt,
      paidAt: paidAt,
      preparingAt: preparingAt,
      shippedAt: shippedAt,
      deliveredAt: deliveredAt,
      autoCompleteAt: autoCompleteAt,
      completedAt: completedAt,
      cancelledAt: cancelledAt,
      createdAt: createdAt,
      disputeDeadlineAt: disputeDeadlineAt ?? this.disputeDeadlineAt,
      paymentId: paymentId,
      auctionId: auctionId,
      orderSource: orderSource,
      paymentMethod: paymentMethod,
      shippingMethod: shippingMethod,
      activeDisputeId: nextActiveDisputeId,
      canReview: canReview ?? this.canReview,
      canDispute: nextCanDispute,
      items: items,
      shipment: shipment,
      dispute: nextDispute,
      trackingStep: trackingStep,
      nextTrackingLabel: nextTrackingLabel,
      trackingEvents: trackingEvents,
    );
  }

  factory OrderModel.fromJson(Map<String, dynamic> json) {
    // 1. Seller & Buyer Parsing
    int sId = 0;
    String sName = 'Tiệm Đồ Si';
    String? sSlug;
    String? sAvatar;
    double tScore = 100.0;

    if (json['seller'] is Map<String, dynamic>) {
      final s = json['seller'] as Map<String, dynamic>;
      final sellerProfile = s['seller_profile'] is Map<String, dynamic>
          ? s['seller_profile'] as Map<String, dynamic>
          : null;
      sId = SafeJsonParser.toInt(s['id'] ?? s['seller_id']);
      sName = SafeJsonParser.toStringValue(
        sellerProfile?['shop_name'] ??
            s['shop_name'] ??
            s['display_name'] ??
            s['name'],
        defaultValue: 'Tiệm Đồ Si',
      );
      sSlug = SafeJsonParser.toNullableString(
        sellerProfile?['shop_slug'] ?? s['shop_slug'],
      );
      sAvatar = SafeJsonParser.toNullableString(s['avatar_url']);
      tScore = SafeJsonParser.toDouble(s['trust_score'], defaultValue: 100.0);
    } else {
      sId = SafeJsonParser.toInt(json['seller_id']);
      sName = SafeJsonParser.toStringValue(
        json['shop_name'] ?? json['seller_shop_name'] ?? json['seller_name'],
        defaultValue: 'Tiệm Đồ Si',
      );
      sSlug = SafeJsonParser.toNullableString(json['shop_slug']);
    }

    int bId = 0;
    String bName = 'Người mua';
    if (json['buyer'] is Map<String, dynamic>) {
      final b = json['buyer'] as Map<String, dynamic>;
      bId = SafeJsonParser.toInt(b['id'] ?? b['buyer_id']);
      bName = SafeJsonParser.toStringValue(
        b['display_name'] ?? b['name'],
        defaultValue: 'Người mua',
      );
    } else {
      bId = SafeJsonParser.toInt(json['buyer_id']);
      bName = SafeJsonParser.toStringValue(
        json['buyer_name'],
        defaultValue: 'Người mua',
      );
    }

    // 2. Shipping Address Snapshot
    Map<String, dynamic> addrMap = {};
    if (json['shipping_address_snapshot'] is Map<String, dynamic>) {
      addrMap = json['shipping_address_snapshot'] as Map<String, dynamic>;
    } else if (json['shipping_address'] is Map<String, dynamic>) {
      addrMap = json['shipping_address'] as Map<String, dynamic>;
    }

    final String recipient = SafeJsonParser.toStringValue(
      addrMap['recipient_name'] ?? addrMap['name'] ?? json['recipient_name'],
      defaultValue: bName,
    );
    final String phone = SafeJsonParser.toStringValue(
      addrMap['recipient_phone'] ?? addrMap['phone'] ?? json['recipient_phone'],
      defaultValue: '',
    );
    final String address = SafeJsonParser.toStringValue(
      addrMap['full_address'] ??
          addrMap['street_address'] ??
          json['shipping_address_text'] ??
          'Địa chỉ nhận hàng',
      defaultValue: 'Địa chỉ nhận hàng',
    );

    // 3. 4 Independent State Machines
    final String oStatus = SafeJsonParser.toStringValue(
      json['order_status'] ?? json['status'],
      defaultValue: 'PENDING_PAYMENT',
    ).toUpperCase();

    final String pStatus = SafeJsonParser.toStringValue(
      json['payment_status'],
      defaultValue: 'PENDING',
    ).toUpperCase();

    final String eStatus = SafeJsonParser.toStringValue(
      json['escrow_status'],
      defaultValue: (oStatus == 'PAID' || pStatus == 'PAID')
          ? 'HELD'
          : 'PENDING',
    ).toUpperCase();

    final bool parsedIsEscrowReleased =
        json.containsKey('is_escrow_released') &&
                json['is_escrow_released'] != null
            ? SafeJsonParser.toBool(
                json['is_escrow_released'],
                defaultValue: eStatus == 'RELEASED',
              )
            : eStatus == 'RELEASED';

    final String dStatus = SafeJsonParser.toStringValue(
      json['dispute_status'],
      defaultValue: 'NONE',
    ).toUpperCase();

    // 4. Financials (DEC-04)
    final double subtotal = SafeJsonParser.toDouble(json['item_subtotal']);
    final double ship = SafeJsonParser.toDouble(
      json['shipping_fee'],
      defaultValue: 0.0,
    );
    final double protectFee = SafeJsonParser.toDouble(
      json['buyer_protection_fee'] ?? json['protection_fee'],
      defaultValue: (subtotal * 0.06) + 7000.0,
    );
    final double grandTotal = SafeJsonParser.toDouble(
      json['total_amount'],
      defaultValue: subtotal + ship + protectFee,
    );
    final double netPayout = SafeJsonParser.toDouble(
      json['seller_net_amount'] ?? json['seller_net_payout'],
      defaultValue: subtotal, // 100% net item subtotal
    );

    // 5. Items Snapshot
    final rawItems = json['items'];
    final List<OrderItemSnapshotModel> itemsList = [];
    if (rawItems is List) {
      for (final it in rawItems) {
        if (it is Map<String, dynamic>) {
          itemsList.add(OrderItemSnapshotModel.fromJson(it));
        }
      }
    }

    // 6. Shipment Model
    ShipmentModel? shipmentObj;
    if (json['shipment'] is Map<String, dynamic>) {
      shipmentObj = ShipmentModel.fromJson(
        json['shipment'] as Map<String, dynamic>,
      );
    } else if (json['tracking_code'] != null || json['carrier_name'] != null) {
      shipmentObj = ShipmentModel(
        id: SafeJsonParser.toInt(json['shipment_id']),
        orderId: SafeJsonParser.toInt(json['id']),
        carrierName: SafeJsonParser.toStringValue(
          json['carrier_name'],
          defaultValue: 'Đang vận chuyển',
        ),
        trackingCode: SafeJsonParser.toStringValue(
          json['tracking_code'],
          defaultValue: 'CHƯA CẬP NHẬT',
        ),
        status: oStatus == 'DELIVERED'
            ? 'DELIVERED'
            : ((oStatus == 'SHIPPING' || oStatus == 'SHIPPED')
                ? 'SHIPPED'
                : 'PENDING'),
        shippedAt: SafeJsonParser.toNullableDateTime(json['shipped_at']),
        deliveredAt: SafeJsonParser.toNullableDateTime(json['delivered_at']),
      );
    }

    // 6b. Top-level Tracking Events (newest first from backend)
    final List<ShipmentTimelineEventModel> parsedTrackingEvents = [];
    final rawTrackingEvents = json['tracking_events'];
    if (rawTrackingEvents is List) {
      for (final ev in rawTrackingEvents) {
        if (ev is Map<String, dynamic>) {
          parsedTrackingEvents.add(ShipmentTimelineEventModel.fromJson(ev));
        }
      }
    }
    final List<ShipmentTimelineEventModel> effectiveTrackingEvents =
        parsedTrackingEvents.isNotEmpty
            ? parsedTrackingEvents
            : (shipmentObj?.timelineEvents ?? const []);

    final Map<String, dynamic>? shipmentMap =
        json['shipment'] is Map<String, dynamic>
            ? json['shipment'] as Map<String, dynamic>
            : null;
    final int parsedTrackingStep = SafeJsonParser.toInt(
      json['tracking_step'] ?? shipmentMap?['tracking_step'],
      defaultValue: 0,
    );
    final String? parsedNextTrackingLabel = SafeJsonParser.toNullableString(
      json['next_tracking_label'] ?? shipmentMap?['next_tracking_label'],
    );

    // 7. Payment ID resolution
    int? pId;
    if (json['latest_payment'] is Map<String, dynamic>) {
      pId = SafeJsonParser.toNullableInt(json['latest_payment']['id']);
    } else if (json['payments'] is List &&
        (json['payments'] as List).isNotEmpty) {
      final lastP = (json['payments'] as List).last;
      if (lastP is Map<String, dynamic>) {
        pId = SafeJsonParser.toNullableInt(lastP['id']);
      }
    }
    pId ??= SafeJsonParser.toNullableInt(
      json['payment_id'] ?? json['current_payment_id'],
    );

    int? parsedAuctionId = SafeJsonParser.toNullableInt(json['auction_id']);
    if (parsedAuctionId == null && json['auction'] is Map<String, dynamic>) {
      parsedAuctionId = SafeJsonParser.toNullableInt(
        (json['auction'] as Map<String, dynamic>)['id'],
      );
    }

    String? parsedPaymentMethod = SafeJsonParser.toNullableString(
      json['payment_method'],
    );
    if (parsedPaymentMethod == null &&
        json['latest_payment'] is Map<String, dynamic>) {
      final latestPay = json['latest_payment'] as Map<String, dynamic>;
      parsedPaymentMethod = SafeJsonParser.toNullableString(
        latestPay['payment_method'] ?? latestPay['method'],
      );
    }

    final DateTime? parsedCreatedAt = SafeJsonParser.toNullableDateTime(
      json['created_at'],
    );
    final DateTime? parsedDisputeDeadlineAt =
        SafeJsonParser.toNullableDateTime(json['dispute_deadline_at']) ??
        parsedCreatedAt?.add(const Duration(days: 15));
    final DisputeModel? parsedDispute = json['dispute'] is Map<String, dynamic>
        ? DisputeModel.fromJson(json['dispute'] as Map<String, dynamic>)
        : (json['dispute'] is Map
            ? DisputeModel.fromJson(
                Map<String, dynamic>.from(json['dispute'] as Map),
              )
            : null);
    final int? parsedActiveDisputeId = SafeJsonParser.toNullableInt(
      json['active_dispute_id'] ??
          json['dispute_id'] ??
          (json['dispute'] is Map ? (json['dispute'] as Map)['id'] : null),
    );
    final bool hasExistingDispute =
        parsedDispute != null ||
        (parsedActiveDisputeId != null && parsedActiveDisputeId > 0) ||
        (dStatus != 'NONE' && dStatus.isNotEmpty);
    final bool fallbackCanDispute =
        oStatus == 'COMPLETED' &&
        !hasExistingDispute &&
        parsedDisputeDeadlineAt != null &&
        !DateTime.now().isAfter(parsedDisputeDeadlineAt);
    final bool parsedCanDispute =
        json.containsKey('can_dispute') && json['can_dispute'] != null
            ? SafeJsonParser.toBool(
                json['can_dispute'],
                defaultValue: fallbackCanDispute,
              )
            : fallbackCanDispute;

    return OrderModel(
      id: SafeJsonParser.toInt(json['id']),
      orderCode: SafeJsonParser.toStringValue(
        json['order_code'],
        defaultValue: 'ORD-${json['id']}',
      ),
      buyerId: bId,
      buyerName: bName,
      sellerId: sId,
      shopName: sName,
      shopSlug: sSlug,
      sellerAvatarUrl: sAvatar,
      trustScore: tScore,
      recipientName: recipient,
      recipientPhone: phone,
      fullAddress: address,
      shippingAddressSnapshot: addrMap,
      orderStatus: oStatus,
      paymentStatus: pStatus,
      escrowStatus: eStatus,
      isEscrowReleased: parsedIsEscrowReleased,
      disputeStatus: dStatus,
      itemSubtotal: subtotal,
      shippingFee: ship,
      buyerProtectionFee: protectFee,
      totalAmount: grandTotal,
      sellerNetPayout: netPayout,
      cancellationRequested: SafeJsonParser.toBool(
        json['cancellation_requested'],
        defaultValue: false,
      ),
      cancellationRequestReason: SafeJsonParser.toNullableString(
        json['cancellation_request_reason'],
      ),
      cancelledByRole: SafeJsonParser.toNullableString(
        json['cancelled_by_role'],
      ),
      cancelReason: SafeJsonParser.toNullableString(json['cancel_reason']),
      sellerCancelRejectReason: SafeJsonParser.toNullableString(
        json['seller_cancel_reject_reason'],
      ),
      paymentExpiresAt: SafeJsonParser.toNullableDateTime(
        json['payment_deadline'] ?? json['payment_expires_at'],
      ),
      paidAt: SafeJsonParser.toNullableDateTime(json['paid_at']),
      preparingAt: SafeJsonParser.toNullableDateTime(json['preparing_at']),
      shippedAt: SafeJsonParser.toNullableDateTime(json['shipped_at']),
      deliveredAt: SafeJsonParser.toNullableDateTime(json['delivered_at']),
      autoCompleteAt: SafeJsonParser.toNullableDateTime(
        json['auto_complete_at'],
      ),
      completedAt: SafeJsonParser.toNullableDateTime(json['completed_at']),
      cancelledAt: SafeJsonParser.toNullableDateTime(json['cancelled_at']),
      createdAt: parsedCreatedAt,
      disputeDeadlineAt: parsedDisputeDeadlineAt,
      paymentId: pId,
      auctionId: parsedAuctionId,
      orderSource: SafeJsonParser.toNullableString(json['order_source']),
      paymentMethod: parsedPaymentMethod,
      shippingMethod: SafeJsonParser.toNullableString(json['shipping_method']),
      activeDisputeId: parsedActiveDisputeId,
      canReview: SafeJsonParser.toBool(
        json['can_review'],
        defaultValue: oStatus == 'COMPLETED',
      ),
      canDispute: parsedCanDispute,
      items: itemsList,
      shipment: shipmentObj,
      dispute: parsedDispute,
      trackingStep: parsedTrackingStep,
      nextTrackingLabel: parsedNextTrackingLabel,
      trackingEvents: effectiveTrackingEvents,
    );
  }

  /// Dynamically builds ordered lifecycle timeline events for M-OR-05
  List<ShipmentTimelineEventModel> buildFullLifecycleTimeline() {
    final List<ShipmentTimelineEventModel> events = [];

    // 1. Order Placed
    events.add(
      ShipmentTimelineEventModel(
        title: 'Đặt hàng thành công',
        description: 'Đơn hàng $orderCode đã được khởi tạo thành công.',
        timestamp: createdAt,
        isCompleted: true,
      ),
    );

    // 2. Escrow Payment Held
    final bool isPaidStep =
        paidAt != null ||
        isPaid ||
        isPreparing ||
        isShipped ||
        isDelivered ||
        isCompleted;

    if (isCancelled || isRefundPending) {
      if (isPaidStep || isRefundPending) {
        events.add(
          ShipmentTimelineEventModel(
            title: 'Thanh toán & Tạm giữ tiền an toàn',
            description:
                'Đơn hàng đã thanh toán trước khi hủy. Số tiền sẽ được hoàn về tài khoản quý khách trong vòng 24h tới.',
            timestamp: paidAt,
            isCompleted: true,
          ),
        );
      }
      final reasonText = (cancelReason != null && cancelReason!.trim().isNotEmpty)
          ? 'Lý do: ${cancelReason!.trim()}'
          : (isRefundPending
              ? 'Đơn hàng đã hủy và đang trong quá trình hoàn tiền.'
              : 'Đơn hàng đã được hủy.');
      events.add(
        ShipmentTimelineEventModel(
          title: isRefundPending
              ? 'Đơn hàng đã hủy — Đang chờ hoàn tiền'
              : 'Đơn hàng đã hủy',
          description: reasonText,
          timestamp: cancelledAt,
          isCompleted: true,
        ),
      );
      return events;
    }

    final bool isCodOrder = paymentMethod?.toUpperCase() == 'COD';
    events.add(
      ShipmentTimelineEventModel(
        title: isCodOrder
            ? 'Thanh toán khi nhận hàng (COD)'
            : 'Thanh toán & Tạm giữ tiền an toàn',
        description: isCodOrder
            ? 'Đơn hàng đã xác nhận thanh toán trực tiếp bằng tiền mặt khi nhận hàng.'
            : (isPaidStep
                ? 'Tiền đã được tạm giữ tiền an toàn bởi izithrift Đảm Bảo.'
                : 'Chờ người mua hoàn tất thanh toán chuyển khoản QR.'),
        timestamp: paidAt ?? (isCodOrder ? createdAt : null),
        isCompleted: isPaidStep || (isCodOrder && isConfirmed),
      ),
    );

    // 3. Seller Preparing
    final bool isPrepStep =
        preparingAt != null ||
        isPreparing ||
        isShipped ||
        isDelivered ||
        isCompleted;
    events.add(
      ShipmentTimelineEventModel(
        title: 'Tiệm đang chuẩn bị hàng',
        description: isPrepStep
            ? 'Shop đang đóng gói sản phẩm để bàn giao cho đơn vị vận chuyển.'
            : 'Chờ tiệm tiếp nhận và đóng gói.',
        timestamp: preparingAt,
        isCompleted: isPrepStep,
      ),
    );

    // 4. Shipped to Carrier
    final bool isShipStep =
        shippedAt != null || isShipped || isDelivered || isCompleted;
    final carrier = shipment?.carrierName ?? 'Đơn vị vận chuyển';
    final tracking = shipment?.trackingCode ?? '';
    events.add(
      ShipmentTimelineEventModel(
        title: 'Đã giao cho vận chuyển ($carrier)',
        description: isShipStep
            ? (tracking.isNotEmpty
                ? 'Mã vận đơn: $tracking. Kiện hàng đang trên đường giao.'
                : 'Kiện hàng đã được bàn giao và đang trên đường giao.')
            : 'Chờ tiệm bàn giao cho đơn vị vận chuyển.',
        timestamp: shippedAt,
        isCompleted: isShipStep,
      ),
    );

    // 5. Delivered to Buyer
    final bool isDeliverStep =
        deliveredAt != null || isDelivered || isCompleted;
    events.add(
      ShipmentTimelineEventModel(
        title: 'Đã giao đến người mua',
        description: isDeliverStep
            ? 'Kiện hàng đã được phát thành công đến địa chỉ người nhận.'
            : 'Đang lưu thông trên tuyến giao nhận.',
        timestamp: deliveredAt,
        isCompleted: isDeliverStep,
      ),
    );

    // 6. Buyer Confirmed Delivery
    final bool isCompleteStep = completedAt != null || isCompleted;
    events.add(
      ShipmentTimelineEventModel(
        title: 'Người mua đã xác nhận nhận hàng',
        description: isCompleteStep
            ? 'Người mua đã xác nhận đã nhận được hàng thành công.'
            : 'Chờ người mua xác nhận đã nhận được hàng.',
        timestamp: completedAt,
        isCompleted: isCompleteStep,
      ),
    );

    // 7. Escrow Released to Shop (ONLY shown when Escrow is actually released)
    if (isCompleteStep && isEscrowReleased) {
      events.add(
        ShipmentTimelineEventModel(
          title: 'Đã giải ngân cho shop',
          description:
              'izithrift Đảm Bảo đã giải ngân tiền hàng vào ví khả dụng của tiệm.',
          timestamp: completedAt,
          isCompleted: true,
        ),
      );
    }

    return events;
  }
}

/// Outcome metadata returned after a buyer cancels an order (`POST /api/v1/orders/{id}/cancel`).
class OrderCancellationResult {
  final OrderModel order;
  final bool refundInitiated;
  final String? refundMessage;
  final bool auctionReopenedInCart;
  final String? message;

  const OrderCancellationResult({
    required this.order,
    this.refundInitiated = false,
    this.refundMessage,
    this.auctionReopenedInCart = false,
    this.message,
  });
}
