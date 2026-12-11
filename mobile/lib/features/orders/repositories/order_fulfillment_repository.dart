import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_envelope.dart';
import '../../../core/network/dio_client.dart';
import '../../../core/utils/safe_json_parser.dart';
import '../models/dispute_evidence_model.dart';
import '../models/dispute_model.dart';
import '../models/order_model.dart';

/// Platform-safe (Flutter Web & Mobile) in-memory upload descriptor for dispute media.
class DisputeUploadFile {
  final Uint8List bytes;
  final String fileName;

  const DisputeUploadFile({
    required this.bytes,
    required this.fileName,
  });

  int get sizeInBytes => bytes.lengthInBytes;
}

/// Unified Repository managing Buyer Purchases, Seller Fulfillment, and Dispute Resolution (P7-09).
class OrderFulfillmentRepository {
  final DioClient dioClient;

  OrderFulfillmentRepository({required this.dioClient});

  Map<String, dynamic> _extractDataMap(dynamic rawData) {
    if (rawData is Map<String, dynamic>) {
      final nested = rawData['data'];
      if (nested is Map<String, dynamic>) return nested;
      if (nested is Map) return Map<String, dynamic>.from(nested);
      return rawData;
    }
    if (rawData is Map) {
      final converted = Map<String, dynamic>.from(rawData);
      final nested = converted['data'];
      if (nested is Map<String, dynamic>) return nested;
      if (nested is Map) return Map<String, dynamic>.from(nested);
      return converted;
    }
    return <String, dynamic>{};
  }

  // ==========================================
  // BUYER PURCHASES ENDPOINTS (M-OR-02..05)
  // ==========================================

  /// Lists orders purchased by current authenticated user (M-OR-02).
  /// GET /api/v1/orders/purchases
  Future<PaginatedResponse<OrderModel>> fetchMyPurchases({
    String? status,
    int page = 1,
    int perPage = 10,
  }) async {
    final queryParams = <String, dynamic>{'page': page, 'per_page': perPage};
    if (status != null && status.isNotEmpty && status != 'ALL') {
      queryParams['status'] = status.toUpperCase();
    }

    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.myPurchases,
      queryParameters: queryParams,
    );

    return PaginatedResponse.fromJson(
      response.data ?? {},
      (json) => OrderModel.fromJson(json),
    );
  }

  /// Retrieves order details by order ID (M-OR-03 / M-SL-06).
  /// GET /api/v1/orders/{id}
  Future<OrderModel> fetchOrderDetail(int orderId) async {
    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.orderDetail(orderId),
    );
    final data = _extractDataMap(response.data);
    return OrderModel.fromJson(data);
  }

  /// Cancels order or requests cancellation according to 3-tier rules (DEC-06 / M-OR-04),
  /// returning both the updated order and refund/auction-reopen metadata from the API.
  /// POST /api/v1/orders/{id}/cancel
  Future<OrderCancellationResult> cancelOrderWithResult(
    int orderId, {
    required String reason,
  }) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.cancelOrder(orderId),
      data: {'reason': reason},
    );

    final Map<String, dynamic> raw = response.data ?? <String, dynamic>{};
    final data = _extractDataMap(raw);

    Map<String, dynamic> orderMap = data;
    if (data['order'] is Map<String, dynamic>) {
      orderMap = data['order'] as Map<String, dynamic>;
    } else if (data['order'] is Map) {
      orderMap = Map<String, dynamic>.from(data['order'] as Map);
    }

    final order = OrderModel.fromJson(orderMap);

    final bool refundInitiated = SafeJsonParser.toBool(
      data['refund_initiated'] ??
          raw['refund_initiated'] ??
          orderMap['refund_initiated'],
      defaultValue: false,
    );

    final String? refundMessage = SafeJsonParser.toNullableString(
      data['refund_message'] ??
          raw['refund_message'] ??
          orderMap['refund_message'],
    );

    final bool auctionReopenedInCart = SafeJsonParser.toBool(
      data['auction_reopened'] ??
          data['reopened_in_cart'] ??
          data['returned_to_cart'] ??
          data['auction_returned_to_cart'] ??
          raw['auction_reopened'] ??
          raw['reopened_in_cart'] ??
          raw['returned_to_cart'] ??
          raw['auction_returned_to_cart'],
      defaultValue: false,
    );

    final String? message = SafeJsonParser.toNullableString(
      data['message'] ?? raw['message'],
    );

    return OrderCancellationResult(
      order: order,
      refundInitiated: refundInitiated || order.isRefundPending,
      refundMessage: refundMessage,
      auctionReopenedInCart: auctionReopenedInCart,
      message: message,
    );
  }

  /// Cancels order or requests cancellation according to 3-tier rules (DEC-06 / M-OR-04).
  /// POST /api/v1/orders/{id}/cancel
  Future<OrderModel> cancelOrder(int orderId, {required String reason}) async {
    final result = await cancelOrderWithResult(orderId, reason: reason);
    return result.order;
  }

  /// Withdraws pending buyer cancellation request during PREPARING status (DEC-06).
  /// POST /api/v1/orders/{id}/withdraw-cancel-request
  Future<OrderModel> withdrawCancelRequest(int orderId) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.withdrawCancelRequest(orderId),
    );
    final data = _extractDataMap(response.data);
    return OrderModel.fromJson(data);
  }

  /// Buyer confirms satisfactory delivery, immediately releasing escrow / crediting sales (DEC-04 / OF-05).
  /// POST /api/v1/orders/{id}/confirm-received
  Future<OrderModel> confirmDeliveryAndReleaseEscrow(int orderId) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      '/orders/$orderId/confirm-received',
    );
    final data = _extractDataMap(response.data);
    if (data['order'] is Map<String, dynamic>) {
      return OrderModel.fromJson(data['order'] as Map<String, dynamic>);
    }
    if (data['order'] is Map) {
      return OrderModel.fromJson(
        Map<String, dynamic>.from(data['order'] as Map),
      );
    }
    return OrderModel.fromJson(data);
  }

  /// Buyer submits shop rating & comment after order is COMPLETED.
  /// POST /api/v1/orders/{id}/review
  Future<Map<String, dynamic>> submitOrderReview(
    int orderId, {
    required int rating,
    String? comment,
  }) async {
    final trimmedComment = comment?.trim() ?? '';
    final response = await dioClient.post<Map<String, dynamic>>(
      '/orders/$orderId/review',
      data: {
        'rating': rating,
        if (trimmedComment.isNotEmpty) 'comment': trimmedComment,
      },
    );
    return _extractDataMap(response.data);
  }

  // ==========================================
  // SELLER FULFILLMENT ENDPOINTS (M-SL-05..07)
  // ==========================================

  /// Lists orders sold by the authenticated seller's store (M-SL-05).
  /// GET /api/v1/seller/orders
  Future<PaginatedResponse<OrderModel>> fetchSellerOrders({
    String? status,
    int page = 1,
    int perPage = 12,
  }) async {
    final queryParams = <String, dynamic>{'page': page, 'per_page': perPage};
    if (status != null && status.isNotEmpty && status != 'ALL') {
      queryParams['status'] = status.toUpperCase();
    }

    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.sellerOrders,
      queryParameters: queryParams,
    );

    return PaginatedResponse.fromJson(
      response.data ?? {},
      (json) => OrderModel.fromJson(json),
    );
  }

  /// Unified seller order status update:
  /// PATCH /api/v1/seller/orders/{id}/status
  Future<OrderModel> updateSellerOrderStatus(
    int orderId, {
    required String status,
    String? shippingCarrier,
    String? trackingCode,
    String? shippingNote,
    String? cancelReason,
  }) async {
    final trimmedCarrier = shippingCarrier?.trim() ?? '';
    final trimmedTracking = trackingCode?.trim() ?? '';
    final trimmedNote = shippingNote?.trim() ?? '';
    final trimmedReason = cancelReason?.trim() ?? '';

    final response = await dioClient.patch<Map<String, dynamic>>(
      ApiEndpoints.sellerOrderStatus(orderId),
      data: {
        'status': status.trim().toUpperCase(),
        if (trimmedCarrier.isNotEmpty) 'shipping_carrier': trimmedCarrier,
        if (trimmedCarrier.isNotEmpty) 'carrier_name': trimmedCarrier,
        if (trimmedTracking.isNotEmpty) 'tracking_code': trimmedTracking,
        if (trimmedNote.isNotEmpty) 'shipping_note': trimmedNote,
        if (trimmedReason.isNotEmpty) 'cancel_reason': trimmedReason,
      },
    );
    final data = _extractDataMap(response.data);
    return OrderModel.fromJson(data);
  }

  /// Marks paid order as PREPARING (M-SL-06).
  /// PATCH /api/v1/seller/orders/{id}/status
  Future<OrderModel> markOrderPreparing(int orderId) {
    return updateSellerOrderStatus(orderId, status: 'PREPARING');
  }

  /// Attaches optional shipping details and transitions order to SHIPPING/SHIPPED (M-SL-07).
  /// PATCH /api/v1/seller/orders/{id}/status
  Future<OrderModel> shipOrder(
    int orderId, {
    String? carrierName,
    String? trackingCode,
    String? shippingNote,
  }) {
    return updateSellerOrderStatus(
      orderId,
      status: 'SHIPPING',
      shippingCarrier: carrierName,
      trackingCode: trackingCode,
      shippingNote: shippingNote,
    );
  }

  /// Advances order shipping tracking progress by 1 step (steps 1 -> 2 -> 3 -> 4 -> 5/DELIVERED).
  /// POST /api/v1/orders/{id}/advance-tracking
  Future<OrderModel> advanceOrderTracking(int orderId) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      '/orders/$orderId/advance-tracking',
    );
    final data = _extractDataMap(response.data);
    return OrderModel.fromJson(data);
  }

  /// Marks order as DELIVERED to buyer, starting countdown to auto-complete (OF-04).
  /// PATCH /api/v1/seller/orders/{id}/status
  Future<OrderModel> markOrderDelivered(int orderId) {
    return updateSellerOrderStatus(orderId, status: 'DELIVERED');
  }

  /// Seller cancels order before shipping with reason.
  /// PATCH /api/v1/seller/orders/{id}/status
  Future<OrderModel> cancelSellerOrder(
    int orderId, {
    required String cancelReason,
  }) {
    return updateSellerOrderStatus(
      orderId,
      status: 'CANCELLED',
      cancelReason: cancelReason,
    );
  }

  /// Seller responds to buyer's cancellation request (APPROVE or REJECT) (DEC-06 / DEC-07).
  /// POST /api/v1/seller/orders/{id}/respond-cancel
  Future<OrderModel> respondToCancelRequest(
    int orderId, {
    required String action, // 'APPROVE' or 'REJECT'
    String? reason,
  }) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.sellerOrderRespondCancel(orderId),
      data: {
        'decision': action.toUpperCase(),
        if (reason != null && reason.isNotEmpty) 'note': reason,
      },
    );
    final data = _extractDataMap(response.data);
    return OrderModel.fromJson(data);
  }

  // ==========================================
  // DISPUTE RESOLUTION ENDPOINTS (M-DP-01..03)
  // ==========================================

  /// Lists all disputes involving the user as buyer or seller.
  /// GET /api/v1/disputes
  Future<PaginatedResponse<DisputeModel>> fetchDisputes({
    int page = 1,
    int perPage = 10,
  }) async {
    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.disputes,
      queryParameters: {'page': page, 'per_page': perPage},
    );

    return PaginatedResponse.fromJson(
      response.data ?? {},
      (json) => DisputeModel.fromJson(json),
    );
  }

  /// Fetches dispute detail and full 2-way counter evidence thread (M-DP-02).
  /// GET /api/v1/disputes/{id}
  Future<DisputeModel> fetchDisputeDetail(int disputeId) async {
    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.disputeDetail(disputeId),
    );
    final data = _extractDataMap(response.data);
    return DisputeModel.fromJson(data);
  }

  /// Opens a return/refund dispute against an order with mandatory unboxing video and optional defect photos.
  /// POST /api/v1/orders/{id}/disputes
  Future<DisputeModel> openDispute(
    int orderId, {
    required String reasonCategory,
    required String description,
    DisputeUploadFile? videoFile,
    List<DisputeUploadFile> imageFiles = const [],
    List<String> attachmentUrls = const [],
  }) async {
    final bool useMultipart = videoFile != null || imageFiles.isNotEmpty;

    final dynamic payload;
    if (useMultipart) {
      final formData = FormData();
      formData.fields.add(MapEntry('reason_category', reasonCategory));
      formData.fields.add(MapEntry('description', description));

      if (videoFile != null) {
        formData.files.add(
          MapEntry(
            'video',
            MultipartFile.fromBytes(
              videoFile.bytes,
              filename: videoFile.fileName,
            ),
          ),
        );
      }

      for (final img in imageFiles) {
        formData.files.add(
          MapEntry(
            'images[]',
            MultipartFile.fromBytes(
              img.bytes,
              filename: img.fileName,
            ),
          ),
        );
      }

      for (final url in attachmentUrls) {
        formData.fields.add(MapEntry('file_urls[]', url));
      }

      payload = formData;
    } else {
      payload = {
        'reason_category': reasonCategory,
        'description': description,
        if (attachmentUrls.isNotEmpty) 'file_urls': attachmentUrls,
      };
    }

    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.openDispute(orderId),
      data: payload,
      options: useMultipart
          ? Options(
              sendTimeout: const Duration(minutes: 2),
              receiveTimeout: const Duration(minutes: 2),
            )
          : null,
    );
    final data = _extractDataMap(response.data);
    return DisputeModel.fromJson(data);
  }

  /// Submits additional evidence or counter-statement to active dispute (legacy endpoint).
  /// POST /api/v1/disputes/{id}/evidences
  Future<DisputeEvidenceModel> submitDisputeEvidence(
    int disputeId, {
    required String messageNote,
    String? evidenceType,
    List<String> attachmentUrls = const [],
  }) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.disputeEvidences(disputeId),
      data: {
        'message_note': messageNote,
        'evidence_type': ?evidenceType,
        if (attachmentUrls.isNotEmpty) 'file_url': attachmentUrls.first,
      },
    );
    final data = _extractDataMap(response.data);
    return DisputeEvidenceModel.fromJson(data);
  }

  /// Submits additional evidence (note + optional images/video) requested by Admin.
  /// POST /api/v1/disputes/{id}/evidence
  Future<DisputeModel> submitAdditionalEvidence(
    int disputeId, {
    required String note,
    List<DisputeUploadFile> imageFiles = const [],
    DisputeUploadFile? videoFile,
  }) async {
    final bool useMultipart = videoFile != null || imageFiles.isNotEmpty;

    final dynamic payload;
    if (useMultipart) {
      final formData = FormData();
      formData.fields.add(MapEntry('message_note', note));
      formData.fields.add(MapEntry('note', note));

      if (videoFile != null) {
        formData.files.add(
          MapEntry(
            'video',
            MultipartFile.fromBytes(
              videoFile.bytes,
              filename: videoFile.fileName,
            ),
          ),
        );
      }

      for (final img in imageFiles) {
        formData.files.add(
          MapEntry(
            'images[]',
            MultipartFile.fromBytes(
              img.bytes,
              filename: img.fileName,
            ),
          ),
        );
      }
      payload = formData;
    } else {
      payload = {
        'message_note': note,
        'note': note,
      };
    }

    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.disputeEvidence(disputeId),
      data: payload,
      options: useMultipart
          ? Options(
              sendTimeout: const Duration(minutes: 2),
              receiveTimeout: const Duration(minutes: 2),
            )
          : null,
    );
    final data = _extractDataMap(response.data);
    return DisputeModel.fromJson(data);
  }

  /// Stage 2 (Seller): Responds to RETURN_APPROVED with ACCEPT_RETURN, PROPOSE_PARTIAL, or ACCEPT_FULL_REFUND.
  /// POST /api/v1/disputes/{id}/seller-response
  Future<DisputeModel> sellerRespondReturnApproved(
    int disputeId, {
    required String action,
    double? offerAmount,
    String? note,
  }) async {
    final trimmedNote = note?.trim() ?? '';
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.disputeSellerResponse(disputeId),
      data: {
        'action': action.trim().toUpperCase(),
        if (offerAmount != null) 'offer_amount': offerAmount,
        if (trimmedNote.isNotEmpty) 'note': trimmedNote,
      },
    );
    final data = _extractDataMap(response.data);
    return DisputeModel.fromJson(data);
  }

  /// Stage 2 (Buyer): Accepts or rejects Seller's partial refund proposal (PARTIAL_OFFERED).
  /// POST /api/v1/disputes/{id}/buyer-offer-response
  Future<DisputeModel> buyerRespondPartialOffer(
    int disputeId, {
    required bool accept,
  }) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.disputeBuyerOfferResponse(disputeId),
      data: {'accept': accept},
    );
    final data = _extractDataMap(response.data);
    return DisputeModel.fromJson(data);
  }

  /// Stage 3 (Buyer): Confirms return shipment has been dispatched (WAITING_FOR_RETURN -> RETURNING).
  /// POST /api/v1/disputes/{id}/buyer-return-shipped
  Future<DisputeModel> buyerMarkReturnShipped(
    int disputeId, {
    String? returnTrackingCode,
  }) async {
    final trimmedCode = returnTrackingCode?.trim() ?? '';
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.disputeBuyerReturnShipped(disputeId),
      data: {
        if (trimmedCode.isNotEmpty) 'return_tracking_code': trimmedCode,
      },
    );
    final data = _extractDataMap(response.data);
    return DisputeModel.fromJson(data);
  }

  /// Stage 3 (Seller): Confirms intact returned item (CONFIRM_OK) or files counter-dispute (COUNTER_DISPUTE).
  /// POST /api/v1/disputes/{id}/seller-confirm-return
  Future<DisputeModel> sellerConfirmReturn(
    int disputeId, {
    required String action,
    String? reason,
    DisputeUploadFile? videoFile,
  }) async {
    final normalizedAction = action.trim().toUpperCase();
    final trimmedReason = reason?.trim() ?? '';
    final bool useMultipart = videoFile != null;

    final dynamic payload;
    if (useMultipart) {
      final formData = FormData();
      formData.fields.add(MapEntry('action', normalizedAction));
      if (trimmedReason.isNotEmpty) {
        formData.fields.add(MapEntry('reason', trimmedReason));
      }
      formData.files.add(
        MapEntry(
          'video',
          MultipartFile.fromBytes(
            videoFile.bytes,
            filename: videoFile.fileName,
          ),
        ),
      );
      payload = formData;
    } else {
      payload = {
        'action': normalizedAction,
        if (trimmedReason.isNotEmpty) 'reason': trimmedReason,
      };
    }

    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.disputeSellerConfirmReturn(disputeId),
      data: payload,
      options: useMultipart
          ? Options(
              sendTimeout: const Duration(minutes: 2),
              receiveTimeout: const Duration(minutes: 2),
            )
          : null,
    );
    final data = _extractDataMap(response.data);
    return DisputeModel.fromJson(data);
  }

  /// Stage 4 (Seller): Files counter-dispute within 2 days of INSTANT_REFUNDED with original packing video.
  /// POST /api/v1/disputes/{id}/seller-counter-dispute
  Future<DisputeModel> sellerSubmitCounterDispute(
    int disputeId, {
    required String reason,
    DisputeUploadFile? videoFile,
  }) async {
    final trimmedReason = reason.trim();
    final bool useMultipart = videoFile != null;

    final dynamic payload;
    if (useMultipart) {
      final formData = FormData();
      formData.fields.add(MapEntry('reason', trimmedReason));
      formData.files.add(
        MapEntry(
          'video',
          MultipartFile.fromBytes(
            videoFile.bytes,
            filename: videoFile.fileName,
          ),
        ),
      );
      payload = formData;
    } else {
      payload = {'reason': trimmedReason};
    }

    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.disputeSellerCounterDispute(disputeId),
      data: payload,
      options: useMultipart
          ? Options(
              sendTimeout: const Duration(minutes: 2),
              receiveTimeout: const Duration(minutes: 2),
            )
          : null,
    );
    final data = _extractDataMap(response.data);
    return DisputeModel.fromJson(data);
  }
}

/// Riverpod provider for OrderFulfillmentRepository
final orderFulfillmentRepositoryProvider = Provider<OrderFulfillmentRepository>(
  (ref) {
    final dioClient = ref.watch(dioClientProvider);
    return OrderFulfillmentRepository(dioClient: dioClient);
  },
);
