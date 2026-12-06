import '../../../core/utils/safe_json_parser.dart';

/// Represents a mock QR payment session with Escrow hold states.
class PaymentSessionModel {
  final int paymentId;
  final String paymentCode;
  final int orderId;
  final String orderCode;
  final double amount;
  final String? qrPayload;
  final String? qrCodeUrl;
  final String? paymentUrl;
  final String transferContent;
  final String paymentStatus;
  final String paymentMethod;
  final String orderStatus;
  final String escrowStatus;
  final String? failureReason;
  final DateTime paymentExpiresAt;
  final DateTime? paidAt;
  final DateTime? createdAt;
  final String? orderSource;
  final int? remainingPaymentSeconds;
  final DateTime? fetchedAt;
  final List<int> orderIds;
  final String? vnpTxnRef;

  /// A fresh payment session returned by the backend after a failed attempt.
  /// This is intentionally separate from the failed payment represented above.
  final PaymentSessionModel? retrySession;

  const PaymentSessionModel({
    required this.paymentId,
    required this.paymentCode,
    required this.orderId,
    required this.orderCode,
    required this.amount,
    this.qrPayload,
    this.qrCodeUrl,
    this.paymentUrl,
    required this.transferContent,
    this.paymentStatus = 'PENDING',
    this.paymentMethod = 'VIETQR',
    this.orderStatus = 'PENDING_PAYMENT',
    this.escrowStatus = 'PENDING',
    this.failureReason,
    required this.paymentExpiresAt,
    this.paidAt,
    this.createdAt,
    this.orderSource,
    this.remainingPaymentSeconds,
    this.fetchedAt,
    this.orderIds = const [],
    this.vnpTxnRef,
    this.retrySession,
  });

  bool get isCod => paymentMethod.trim().toUpperCase() == 'COD';
  bool get isPaid =>
      paymentStatus == 'PAID' ||
      paymentStatus == 'SUCCESS' ||
      orderStatus == 'PAID';
  bool get isFailed => paymentStatus == 'FAILED';
  bool get isExpired => paymentStatus == 'EXPIRED';
  bool get isCancelled => orderStatus == 'CANCELLED';
  bool get isExpiredOrCancelled => isExpired || isCancelled;
  bool get isAuctionOrder => orderSource?.toUpperCase() == 'AUCTION';
  bool get hasPaymentUrl => paymentUrl != null && paymentUrl!.trim().isNotEmpty;
  int get orderCount =>
      orderIds.isNotEmpty ? orderIds.length : (orderId > 0 ? 1 : 0);

  /// Clock-skew-safe countdown deadline anchored to local time when server provided remaining_payment_seconds.
  DateTime get effectivePaymentDeadline {
    if (remainingPaymentSeconds != null && fetchedAt != null) {
      final secs = remainingPaymentSeconds! < 0 ? 0 : remainingPaymentSeconds!;
      return fetchedAt!.add(Duration(seconds: secs));
    }
    return paymentExpiresAt;
  }

  bool get usesLocalAnchorClock =>
      remainingPaymentSeconds != null && fetchedAt != null;

  /// QR content is app-specific demo data. It is not a bank-transfer payload.
  String get qrDisplayData {
    final payload = qrPayload?.trim();
    if (payload != null && payload.isNotEmpty) return payload;
    return 'RETRO_MARKET_DEMO|PAYMENT:$paymentId|ORDER:$orderCode|AMOUNT:${amount.toStringAsFixed(0)}';
  }

  factory PaymentSessionModel.fromJson(Map<String, dynamic> json) {
    final orderMap = _asMap(json['order']);
    final primaryPayment = _asMap(json['payment'] ?? json['failed_payment']);
    final paymentMap = primaryPayment.isNotEmpty ? primaryPayment : json;

    final parsed = _fromPaymentAndOrder(
      paymentMap: paymentMap,
      orderMap: orderMap.isNotEmpty ? orderMap : json,
      root: json,
      failureReasonOverride: json['reason'] ?? json['message'],
    );

    final newPaymentMap = _asMap(json['new_payment']);
    if (newPaymentMap.isEmpty) return parsed;

    final retry = _fromPaymentAndOrder(
      paymentMap: newPaymentMap,
      orderMap: orderMap.isNotEmpty ? orderMap : json,
      root: json,
    );

    return parsed.copyWith(retrySession: retry);
  }

  static PaymentSessionModel _fromPaymentAndOrder({
    required Map<String, dynamic> paymentMap,
    required Map<String, dynamic> orderMap,
    required Map<String, dynamic> root,
    Object? failureReasonOverride,
  }) {
    final nowLocal = DateTime.now();
    final pId = SafeJsonParser.toInt(
      paymentMap['id'] ?? paymentMap['payment_id'] ?? root['payment_id'],
    );
    final pCode = SafeJsonParser.toStringValue(
      paymentMap['payment_reference'] ??
          paymentMap['payment_code'] ??
          'PAY-$pId',
    );
    final oId = SafeJsonParser.toInt(
      orderMap['id'] ?? paymentMap['order_id'] ?? root['order_id'],
    );
    final oCode = SafeJsonParser.toStringValue(
      orderMap['order_code'] ??
          paymentMap['order_code'] ??
          root['order_code'] ??
          'ORD-$oId',
    );
    final amt = SafeJsonParser.toDouble(
      paymentMap['amount'] ?? orderMap['total_amount'] ?? root['amount'],
    );

    // Do not fabricate a VietQR URL. The QR is generated locally from this
    // app-specific payload and is only for demonstrating the UI flow.
    final qr = SafeJsonParser.toNullableString(
      paymentMap['qr_payload'] ??
          paymentMap['qr_code_url'] ??
          root['qr_payload'] ??
          root['qr_code_url'],
    );

    final rootPaymentUrl = SafeJsonParser.toNullableString(
      root['payment_url'],
    )?.trim();
    final nestedPaymentUrl = SafeJsonParser.toNullableString(
      paymentMap['payment_url'],
    )?.trim();
    final paymentUrl = (rootPaymentUrl != null && rootPaymentUrl.isNotEmpty)
        ? rootPaymentUrl
        : ((nestedPaymentUrl != null && nestedPaymentUrl.isNotEmpty)
            ? nestedPaymentUrl
            : null);

    final parsedOrderIds = <int>[];
    final rawOrderIds = root['order_ids'];
    if (rawOrderIds is List) {
      for (final rawId in rawOrderIds) {
        final id = SafeJsonParser.toInt(rawId);
        if (id > 0 && !parsedOrderIds.contains(id)) {
          parsedOrderIds.add(id);
        }
      }
    }
    if (parsedOrderIds.isEmpty && root['orders'] is List) {
      for (final entry in (root['orders'] as List)) {
        if (entry is Map) {
          final id = SafeJsonParser.toInt(entry['id']);
          if (id > 0 && !parsedOrderIds.contains(id)) {
            parsedOrderIds.add(id);
          }
        }
      }
    }
    if (parsedOrderIds.isEmpty && oId > 0) {
      parsedOrderIds.add(oId);
    }

    final vnpTxnRef = SafeJsonParser.toNullableString(
      root['vnp_txn_ref'] ?? paymentMap['payment_reference'],
    );

    final transfer =
        SafeJsonParser.toNullableString(
          paymentMap['transfer_content'] ?? root['transfer_content'],
        ) ??
        'RETRO MARKET $oCode';

    final pMethod = SafeJsonParser.toStringValue(
      root['payment_method'] ??
          orderMap['payment_method'] ??
          paymentMap['payment_method'],
      defaultValue: 'VIETQR',
    ).toUpperCase();
    final isCodMethod = pMethod == 'COD';

    final pStatus = SafeJsonParser.toStringValue(
      paymentMap['status'] ??
          orderMap['payment_status'] ??
          root['payment_status'],
      defaultValue: isCodMethod ? 'UNPAID' : 'PENDING',
    ).toUpperCase();
    final oStatus = SafeJsonParser.toStringValue(
      orderMap['order_status'] ??
          root['winner_order_status'] ??
          root['order_status'],
      defaultValue: isCodMethod
          ? 'CONFIRMED'
          : (pStatus == 'PAID' ? 'PAID' : 'PENDING_PAYMENT'),
    ).toUpperCase();
    final eStatus = SafeJsonParser.toStringValue(
      orderMap['escrow_status'] ?? root['escrow_status'],
      defaultValue: (pStatus == 'PAID' || oStatus == 'PAID')
          ? 'HELD'
          : 'PENDING',
    ).toUpperCase();

    final oSource = SafeJsonParser.toNullableString(
      orderMap['order_source'] ??
          root['order_source'] ??
          (root['winner_order_id'] != null ? 'AUCTION' : null),
    )?.toUpperCase();

    final remPaySec = SafeJsonParser.toNullableInt(
      root['remaining_payment_seconds'] ??
          orderMap['remaining_payment_seconds'] ??
          paymentMap['remaining_payment_seconds'],
    );

    final expires =
        SafeJsonParser.toNullableDateTime(
          root['payment_deadline'] ??
              orderMap['payment_deadline'] ??
              paymentMap['payment_deadline'] ??
              orderMap['payment_expires_at'] ??
              paymentMap['expires_at'] ??
              root['payment_expires_at'],
        ) ??
        (remPaySec != null
            ? nowLocal.add(Duration(seconds: remPaySec > 0 ? remPaySec : 0))
            : nowLocal.add(const Duration(hours: 12)));
    final paid = SafeJsonParser.toNullableDateTime(
      paymentMap['paid_at'] ?? orderMap['paid_at'] ?? root['paid_at'],
    );
    final created = SafeJsonParser.toNullableDateTime(
      paymentMap['created_at'] ?? orderMap['created_at'] ?? root['created_at'],
    );

    return PaymentSessionModel(
      paymentId: pId,
      paymentCode: pCode,
      orderId: oId,
      orderCode: oCode,
      amount: amt,
      qrPayload: qr,
      qrCodeUrl: null,
      paymentUrl: paymentUrl,
      transferContent: transfer,
      paymentStatus: pStatus,
      paymentMethod: pMethod,
      orderStatus: oStatus,
      escrowStatus: eStatus == 'ESCROW_HELD' ? 'HELD' : eStatus,
      failureReason: SafeJsonParser.toNullableString(
        paymentMap['failure_reason'] ??
            failureReasonOverride ??
            root['failure_reason'],
      ),
      paymentExpiresAt: expires,
      paidAt: paid,
      createdAt: created,
      orderSource: oSource,
      remainingPaymentSeconds: remPaySec,
      fetchedAt: nowLocal,
      orderIds: parsedOrderIds,
      vnpTxnRef: vnpTxnRef,
    );
  }

  static Map<String, dynamic> _asMap(Object? value) {
    if (value is Map<String, dynamic>) return value;
    if (value is Map) return Map<String, dynamic>.from(value);
    return <String, dynamic>{};
  }

  Map<String, dynamic> toJson() {
    return {
      'payment': {
        'id': paymentId,
        'payment_reference': paymentCode,
        'order_id': orderId,
        'amount': amount,
        'qr_payload': qrPayload,
        'payment_url': paymentUrl,
        'status': paymentStatus,
        'failure_reason': failureReason,
        'expires_at': paymentExpiresAt.toIso8601String(),
        'payment_deadline': paymentExpiresAt.toIso8601String(),
        'remaining_payment_seconds': remainingPaymentSeconds,
        'paid_at': paidAt?.toIso8601String(),
        'created_at': createdAt?.toIso8601String(),
      },
      'payment_method': paymentMethod,
      'payment_url': paymentUrl,
      if (vnpTxnRef != null) 'vnp_txn_ref': vnpTxnRef,
      if (orderIds.isNotEmpty) 'order_ids': orderIds,
      'payment_deadline': paymentExpiresAt.toIso8601String(),
      'remaining_payment_seconds': remainingPaymentSeconds,
      'order': {
        'id': orderId,
        'order_code': orderCode,
        'order_source': orderSource,
        'payment_method': paymentMethod,
        'total_amount': amount,
        'order_status': orderStatus,
        'escrow_status': escrowStatus,
        'payment_deadline': paymentExpiresAt.toIso8601String(),
      },
    };
  }

  PaymentSessionModel copyWith({
    int? paymentId,
    String? paymentCode,
    int? orderId,
    String? orderCode,
    double? amount,
    String? qrPayload,
    String? qrCodeUrl,
    String? paymentUrl,
    String? transferContent,
    String? paymentStatus,
    String? paymentMethod,
    String? orderStatus,
    String? escrowStatus,
    String? failureReason,
    DateTime? paymentExpiresAt,
    DateTime? paidAt,
    DateTime? createdAt,
    String? orderSource,
    int? remainingPaymentSeconds,
    DateTime? fetchedAt,
    List<int>? orderIds,
    String? vnpTxnRef,
    PaymentSessionModel? retrySession,
  }) {
    return PaymentSessionModel(
      paymentId: paymentId ?? this.paymentId,
      paymentCode: paymentCode ?? this.paymentCode,
      orderId: orderId ?? this.orderId,
      orderCode: orderCode ?? this.orderCode,
      amount: amount ?? this.amount,
      qrPayload: qrPayload ?? this.qrPayload,
      qrCodeUrl: qrCodeUrl ?? this.qrCodeUrl,
      paymentUrl: paymentUrl ?? this.paymentUrl,
      transferContent: transferContent ?? this.transferContent,
      paymentStatus: paymentStatus ?? this.paymentStatus,
      paymentMethod: paymentMethod ?? this.paymentMethod,
      orderStatus: orderStatus ?? this.orderStatus,
      escrowStatus: escrowStatus ?? this.escrowStatus,
      failureReason: failureReason ?? this.failureReason,
      paymentExpiresAt: paymentExpiresAt ?? this.paymentExpiresAt,
      paidAt: paidAt ?? this.paidAt,
      createdAt: createdAt ?? this.createdAt,
      orderSource: orderSource ?? this.orderSource,
      remainingPaymentSeconds:
          remainingPaymentSeconds ?? this.remainingPaymentSeconds,
      fetchedAt: fetchedAt ?? this.fetchedAt,
      orderIds: orderIds ?? this.orderIds,
      vnpTxnRef: vnpTxnRef ?? this.vnpTxnRef,
      retrySession: retrySession ?? this.retrySession,
    );
  }
}
