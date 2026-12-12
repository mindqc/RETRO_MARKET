import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/safe_json_parser.dart';
import 'dispute_evidence_model.dart';
import 'order_model.dart';

/// Full Dispute case domain model managing 4-stage return/refund claims,
/// evidence requests, partial refund negotiation, return shipment tracking,
/// seller counter-disputes, and admin verdicts.
class DisputeModel {
  final int id;
  final String disputeCode;
  final int orderId;
  final String orderCode;
  final int buyerId;
  final int sellerId;
  final String? openedAtOrderStatus;
  final String status;
  final String? serverStatusLabel;
  final String reasonCategory;
  final String description;
  final String? videoUrl;
  final String? sellerResponse;
  final double escrowFrozenAmount;
  final String? adminVerdict;
  final double? refundAmount;
  final String? adminResolutionNote;

  // 4-Stage Return/Refund Workflow fields
  final String? evidenceRequestedFrom; // BUYER, SELLER, BOTH
  final String? evidenceRequestNote;
  final bool? serverCanSubmitEvidence;
  final bool? serverIsEvidenceRequestedForMe;
  final double? sellerOfferAmount;
  final String? sellerOfferNote;
  final String? returnTrackingCode;
  final DateTime? returnShippedAt;
  final DateTime? returnDeadlineAt;
  final DateTime? returnDeliveredAt;
  final DateTime? sellerDisputeDeadlineAt;
  final String? sellerCounterReason;
  final String? sellerCounterVideoUrl;

  final List<DisputeEvidenceModel> evidences;
  final OrderModel? order;
  final DateTime? createdAt;
  final DateTime? resolvedAt;

  const DisputeModel({
    required this.id,
    required this.disputeCode,
    required this.orderId,
    required this.orderCode,
    required this.buyerId,
    required this.sellerId,
    this.openedAtOrderStatus,
    required this.status,
    this.serverStatusLabel,
    required this.reasonCategory,
    required this.description,
    this.videoUrl,
    this.sellerResponse,
    required this.escrowFrozenAmount,
    this.adminVerdict,
    this.refundAmount,
    this.adminResolutionNote,
    this.evidenceRequestedFrom,
    this.evidenceRequestNote,
    this.serverCanSubmitEvidence,
    this.serverIsEvidenceRequestedForMe,
    this.sellerOfferAmount,
    this.sellerOfferNote,
    this.returnTrackingCode,
    this.returnShippedAt,
    this.returnDeadlineAt,
    this.returnDeliveredAt,
    this.sellerDisputeDeadlineAt,
    this.sellerCounterReason,
    this.sellerCounterVideoUrl,
    this.evidences = const [],
    this.order,
    this.createdAt,
    this.resolvedAt,
  });

  static const Set<String> terminalStatuses = {
    'RESOLVED',
    'REFUNDED',
    'COMPENSATED',
    'REJECTED',
    'CANCELLED',
    'CLOSED',
  };

  String get normalizedStatus => status.trim().toUpperCase();

  bool get isOpen => normalizedStatus == 'OPEN';
  bool get isUnderReview => normalizedStatus == 'UNDER_REVIEW';
  bool get isNeedMoreInfo =>
      normalizedStatus == 'NEED_MORE_INFO' ||
      normalizedStatus == 'NEED_MORE_EVIDENCE';
  bool get isNeedMoreEvidence => isNeedMoreInfo;
  bool get isReturnApproved => normalizedStatus == 'RETURN_APPROVED';
  bool get isPartialOffered => normalizedStatus == 'PARTIAL_OFFERED';
  bool get isWaitingForReturn => normalizedStatus == 'WAITING_FOR_RETURN';
  bool get isReturning => normalizedStatus == 'RETURNING';
  bool get isReturnDelivered => normalizedStatus == 'RETURN_DELIVERED';
  bool get isInstantRefunded => normalizedStatus == 'INSTANT_REFUNDED';
  bool get isSellerDisputing => normalizedStatus == 'SELLER_DISPUTING';
  bool get isTerminal => terminalStatuses.contains(normalizedStatus);
  bool get isResolved => isTerminal;

  /// True if Seller can still file a counter-dispute after an instant refund (within 2-day deadline).
  bool get canSellerCounterDisputeAfterInstantRefund {
    if (!isInstantRefunded) return false;
    final deadline = sellerDisputeDeadlineAt;
    if (deadline == null) return true;
    return DateTime.now().isBefore(deadline);
  }

  /// Server-backed flag indicating whether the current user can submit additional evidence.
  bool get canSubmitEvidence =>
      serverCanSubmitEvidence ??
      (isOpen || isUnderReview || isNeedMoreEvidence || isSellerDisputing);

  /// Server-backed flag indicating whether Admin is currently requesting evidence from the current user.
  bool get isEvidenceRequestedForMe => serverIsEvidenceRequestedForMe ?? false;

  /// Role-aware check for whether the active user may submit additional evidence (supports multiple rounds).
  bool canSubmitEvidenceForRole({
    required bool isBuyer,
    required bool isSeller,
  }) {
    if (serverCanSubmitEvidence != null) {
      return serverCanSubmitEvidence!;
    }
    return (isBuyer || isSeller) &&
        (isOpen || isUnderReview || isNeedMoreEvidence || isSellerDisputing);
  }

  /// Role-aware check for whether Admin is actively requesting evidence from the current user.
  bool isEvidenceRequestedForRole({
    required bool isBuyer,
    required bool isSeller,
  }) {
    if (serverIsEvidenceRequestedForMe != null) {
      return serverIsEvidenceRequestedForMe!;
    }
    return needsEvidenceFromRole(isBuyer: isBuyer, isSeller: isSeller);
  }

  /// Checks whether Admin requested additional evidence from the current user's role.
  bool needsEvidenceFromRole({
    required bool isBuyer,
    required bool isSeller,
  }) {
    if (!isNeedMoreEvidence) return false;
    final target = evidenceRequestedFrom?.trim().toUpperCase();
    if (target == null || target.isEmpty || target == 'BOTH') {
      return isBuyer || isSeller;
    }
    if (target == 'BUYER') return isBuyer;
    if (target == 'SELLER') return isSeller;
    return false;
  }

  /// 4-Stage Visual Progress Index:
  /// 0 = Tạo yêu cầu, 1 = Xét duyệt / Thương lượng, 2 = Trả hàng, 3 = Hoàn tất.
  int get currentStageIndex {
    switch (normalizedStatus) {
      case 'OPEN':
        return 0;
      case 'UNDER_REVIEW':
      case 'NEED_MORE_INFO':
      case 'NEED_MORE_EVIDENCE':
      case 'RETURN_APPROVED':
      case 'PARTIAL_OFFERED':
        return 1;
      case 'WAITING_FOR_RETURN':
      case 'RETURNING':
      case 'RETURN_DELIVERED':
      case 'SELLER_DISPUTING':
        return 2;
      case 'INSTANT_REFUNDED':
      case 'REFUNDED':
      case 'COMPENSATED':
      case 'REJECTED':
      case 'CANCELLED':
      case 'CLOSED':
      case 'RESOLVED':
        return 3;
      default:
        return 1;
    }
  }

  static bool isVideoPath(String? url) {
    if (url == null || url.trim().isEmpty) return false;
    final clean = url.trim().toLowerCase().split('?').first;
    return clean.endsWith('.mp4') ||
        clean.endsWith('.mov') ||
        clean.endsWith('.webm') ||
        clean.endsWith('.m4v');
  }

  String? get normalizedVideoUrl {
    final direct = ProductImageResolver.normalizeImageUrl(videoUrl);
    if (direct != null && direct.isNotEmpty) return direct;
    for (final ev in evidences) {
      for (final raw in ev.attachmentUrls) {
        if (isVideoPath(raw)) {
          final normalized = ProductImageResolver.normalizeImageUrl(raw);
          if (normalized != null && normalized.isNotEmpty) return normalized;
        }
      }
    }
    return null;
  }

  String? get normalizedSellerCounterVideoUrl {
    final direct = ProductImageResolver.normalizeImageUrl(sellerCounterVideoUrl);
    if (direct != null && direct.isNotEmpty) return direct;
    return null;
  }

  List<String> get evidenceImageUrls {
    final List<String> result = [];
    for (final ev in evidences) {
      for (final raw in ev.attachmentUrls) {
        if (isVideoPath(raw)) continue;
        final normalized = ProductImageResolver.normalizeImageUrl(raw);
        if (normalized != null &&
            normalized.isNotEmpty &&
            !result.contains(normalized)) {
          result.add(normalized);
        }
      }
    }
    return result;
  }

  String get statusLabel {
    if (serverStatusLabel != null && serverStatusLabel!.trim().isNotEmpty) {
      return serverStatusLabel!.trim();
    }
    switch (normalizedStatus) {
      case 'OPEN':
        return 'Mới mở khiếu nại';
      case 'UNDER_REVIEW':
        return 'Admin đang xem xét';
      case 'NEED_MORE_INFO':
      case 'NEED_MORE_EVIDENCE':
        return 'Cần bổ sung chứng cứ';
      case 'RETURN_APPROVED':
        return 'Chờ người bán phản hồi';
      case 'PARTIAL_OFFERED':
        return 'Người bán đề xuất hoàn một phần';
      case 'WAITING_FOR_RETURN':
        return 'Chờ người mua gửi trả hàng';
      case 'RETURNING':
        return 'Đang vận chuyển hàng hoàn';
      case 'RETURN_DELIVERED':
        return 'Hàng hoàn đã giao tới Shop';
      case 'INSTANT_REFUNDED':
        return 'Đã hoàn tiền ngay';
      case 'SELLER_DISPUTING':
        return 'Shop đang khiếu nại lại';
      case 'REFUNDED':
        return 'Đã hoàn tiền';
      case 'COMPENSATED':
        return 'Đã bồi hoàn cho Shop';
      case 'REJECTED':
        return 'Khiếu nại bị từ chối';
      case 'CANCELLED':
        return 'Đã hủy khiếu nại';
      case 'CLOSED':
        return 'Đã đóng hồ sơ';
      case 'RESOLVED':
        return 'Đã giải quyết';
      default:
        return 'Đang khiếu nại';
    }
  }

  String get reasonCategoryLabel {
    switch (reasonCategory.toUpperCase()) {
      case 'ITEM_NOT_AS_DESCRIBED':
        return 'Sản phẩm không đúng mô tả';
      case 'DAMAGED_DEFECTIVE':
        return 'Hàng lỗi / rách / hư hỏng';
      case 'DAMAGED_IN_TRANSIT':
        return 'Hàng lỗi / hư hỏng khi vận chuyển';
      case 'MISSING_WRONG_SIZE':
        return 'Thiếu phụ kiện / sai size';
      case 'COUNTERFEIT_FAKE':
        return 'Nghi ngờ hàng giả / hàng nhái';
      case 'ITEM_NOT_RECEIVED':
        return 'Chưa nhận được kiện hàng';
      case 'OTHER':
        return 'Lý do khác';
      default:
        return reasonCategory;
    }
  }

  factory DisputeModel.fromJson(Map<String, dynamic> json) {
    OrderModel? orderObj;
    String oCode = SafeJsonParser.toStringValue(
      json['order_code'],
      defaultValue: 'ORD-0',
    );
    double frozenAmt = SafeJsonParser.toDouble(json['escrow_frozen_amount']);

    if (json['order'] is Map<String, dynamic>) {
      orderObj = OrderModel.fromJson(json['order'] as Map<String, dynamic>);
      oCode = orderObj.orderCode;
      if (frozenAmt == 0.0) {
        frozenAmt = orderObj.totalAmount;
      }
    } else if (json['order'] is Map) {
      orderObj = OrderModel.fromJson(
        Map<String, dynamic>.from(json['order'] as Map),
      );
      oCode = orderObj.orderCode;
      if (frozenAmt == 0.0) {
        frozenAmt = orderObj.totalAmount;
      }
    }

    final rawEvidences = json['evidences'];
    final List<DisputeEvidenceModel> evidenceList = [];
    if (rawEvidences is List) {
      for (final ev in rawEvidences) {
        if (ev is Map<String, dynamic>) {
          evidenceList.add(DisputeEvidenceModel.fromJson(ev));
        } else if (ev is Map) {
          evidenceList.add(
            DisputeEvidenceModel.fromJson(Map<String, dynamic>.from(ev)),
          );
        }
      }
    }

    String? parsedVideoUrl = SafeJsonParser.toNullableString(
      json['video_url'] ?? json['evidence_video_url'],
    );
    if (parsedVideoUrl == null) {
      for (final ev in evidenceList) {
        for (final rawUrl in ev.attachmentUrls) {
          if (isVideoPath(rawUrl)) {
            parsedVideoUrl = rawUrl;
            break;
          }
        }
        if (parsedVideoUrl != null) break;
      }
    }

    final parsedEvidenceRequestedFrom = SafeJsonParser.toNullableString(
      json['evidence_requested_from'],
    )?.trim().toUpperCase();

    return DisputeModel(
      id: SafeJsonParser.toInt(json['id']),
      disputeCode: SafeJsonParser.toStringValue(
        json['dispute_code'],
        defaultValue: 'DSP-${json['id']}',
      ),
      orderId: SafeJsonParser.toInt(json['order_id']),
      orderCode: oCode,
      buyerId: SafeJsonParser.toInt(json['buyer_id']),
      sellerId: SafeJsonParser.toInt(json['seller_id']),
      openedAtOrderStatus: SafeJsonParser.toNullableString(
        json['opened_at_order_status'],
      ),
      status: SafeJsonParser.toStringValue(
        json['status'],
        defaultValue: 'OPEN',
      ).toUpperCase(),
      serverStatusLabel: SafeJsonParser.toNullableString(json['status_label']),
      reasonCategory: SafeJsonParser.toStringValue(
        json['reason_category'] ?? json['reason'],
        defaultValue: 'ITEM_NOT_AS_DESCRIBED',
      ),
      description: SafeJsonParser.toStringValue(
        json['buyer_description'] ?? json['description'],
        defaultValue: 'Không có mô tả chi tiết.',
      ),
      videoUrl: parsedVideoUrl,
      sellerResponse: SafeJsonParser.toNullableString(json['seller_response']),
      escrowFrozenAmount: frozenAmt,
      adminVerdict: SafeJsonParser.toNullableString(json['admin_verdict']),
      refundAmount: SafeJsonParser.toNullableDouble(
        json['partial_refund_to_buyer'] ?? json['refund_amount'],
      ),
      adminResolutionNote: SafeJsonParser.toNullableString(
        json['admin_note'] ??
            json['resolution_note'] ??
            json['admin_resolution_note'],
      ),
      evidenceRequestedFrom: parsedEvidenceRequestedFrom,
      evidenceRequestNote: SafeJsonParser.toNullableString(
        json['evidence_request_note'],
      ),
      serverCanSubmitEvidence: json.containsKey('can_submit_evidence') &&
              json['can_submit_evidence'] != null
          ? SafeJsonParser.toBool(json['can_submit_evidence'])
          : null,
      serverIsEvidenceRequestedForMe:
          json.containsKey('is_evidence_requested_for_me') &&
                  json['is_evidence_requested_for_me'] != null
              ? SafeJsonParser.toBool(json['is_evidence_requested_for_me'])
              : null,
      sellerOfferAmount: SafeJsonParser.toNullableDouble(
        json['seller_offer_amount'],
      ),
      sellerOfferNote: SafeJsonParser.toNullableString(
        json['seller_offer_note'],
      ),
      returnTrackingCode: SafeJsonParser.toNullableString(
        json['return_tracking_code'],
      ),
      returnShippedAt: SafeJsonParser.toNullableDateTime(
        json['return_shipped_at'],
      ),
      returnDeadlineAt: SafeJsonParser.toNullableDateTime(
        json['return_deadline_at'],
      ),
      returnDeliveredAt: SafeJsonParser.toNullableDateTime(
        json['return_delivered_at'],
      ),
      sellerDisputeDeadlineAt: SafeJsonParser.toNullableDateTime(
        json['seller_dispute_deadline_at'],
      ),
      sellerCounterReason: SafeJsonParser.toNullableString(
        json['seller_counter_reason'],
      ),
      sellerCounterVideoUrl: SafeJsonParser.toNullableString(
        json['seller_counter_video_url'],
      ),
      evidences: evidenceList,
      order: orderObj,
      createdAt: SafeJsonParser.toNullableDateTime(json['created_at']),
      resolvedAt: SafeJsonParser.toNullableDateTime(json['resolved_at']),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'dispute_code': disputeCode,
      'order_id': orderId,
      'order_code': orderCode,
      'buyer_id': buyerId,
      'seller_id': sellerId,
      'opened_at_order_status': openedAtOrderStatus,
      'status': status,
      'status_label': serverStatusLabel,
      'reason_category': reasonCategory,
      'description': description,
      'video_url': videoUrl,
      'seller_response': sellerResponse,
      'escrow_frozen_amount': escrowFrozenAmount,
      'admin_verdict': adminVerdict,
      'refund_amount': refundAmount,
      'admin_resolution_note': adminResolutionNote,
      'evidence_requested_from': evidenceRequestedFrom,
      'evidence_request_note': evidenceRequestNote,
      'can_submit_evidence': canSubmitEvidence,
      'is_evidence_requested_for_me': isEvidenceRequestedForMe,
      'seller_offer_amount': sellerOfferAmount,
      'seller_offer_note': sellerOfferNote,
      'return_tracking_code': returnTrackingCode,
      'return_shipped_at': returnShippedAt?.toIso8601String(),
      'return_deadline_at': returnDeadlineAt?.toIso8601String(),
      'return_delivered_at': returnDeliveredAt?.toIso8601String(),
      'seller_dispute_deadline_at': sellerDisputeDeadlineAt?.toIso8601String(),
      'seller_counter_reason': sellerCounterReason,
      'seller_counter_video_url': sellerCounterVideoUrl,
      'evidences': evidences.map((e) => e.toJson()).toList(),
      'order': order?.shippingAddressSnapshot,
      'created_at': createdAt?.toIso8601String(),
      'resolved_at': resolvedAt?.toIso8601String(),
    };
  }
}
