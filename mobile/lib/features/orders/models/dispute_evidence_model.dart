import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/safe_json_parser.dart';

/// Represents a single piece of evidence or counter-statement uploaded during dispute resolution (M-DP-02..03).
class DisputeEvidenceModel {
  final int id;
  final int disputeId;
  final int uploaderId;
  final String uploaderRole; // BUYER, SELLER, STAFF, ADMIN
  final String uploaderName;
  final String evidenceType; // BUYER_PROOF, SELLER_COUNTER_PROOF, STAFF_REQUEST_NOTE
  final String? fileUrl;
  final List<String> attachmentUrls;
  final String messageNote;
  final DateTime? createdAt;

  const DisputeEvidenceModel({
    required this.id,
    required this.disputeId,
    required this.uploaderId,
    required this.uploaderRole,
    required this.uploaderName,
    required this.evidenceType,
    this.fileUrl,
    this.attachmentUrls = const [],
    required this.messageNote,
    this.createdAt,
  });

  bool get isStaffNote =>
      evidenceType == 'STAFF_REQUEST_NOTE' ||
      evidenceType.startsWith('ADMIN_') ||
      uploaderRole == 'STAFF' ||
      uploaderRole == 'ADMIN';

  bool get isSellerCounterProof =>
      !isStaffNote &&
      (evidenceType == 'SELLER_COUNTER_PROOF' ||
          evidenceType == 'SELLER_ADDITIONAL_EVIDENCE' ||
          evidenceType == 'SELLER_PARTIAL_OFFER' ||
          evidenceType == 'SELLER_RETURN_COUNTER' ||
          evidenceType.startsWith('SELLER_') ||
          uploaderRole == 'SELLER');

  bool get isBuyerProof =>
      !isStaffNote &&
      !isSellerCounterProof &&
      (evidenceType == 'BUYER_PROOF' ||
          evidenceType == 'BUYER_ADDITIONAL_EVIDENCE' ||
          evidenceType == 'BUYER_RETURN_SHIPPED' ||
          evidenceType.startsWith('BUYER_') ||
          uploaderRole == 'BUYER');

  String get roleBadgeLabel {
    if (isStaffNote) return 'Admin izithrift';
    if (evidenceType == 'SELLER_PARTIAL_OFFER') return 'Shop đề xuất hoàn tiền';
    if (evidenceType == 'SELLER_RETURN_COUNTER') return 'Shop khiếu nại hàng hoàn';
    if (evidenceType == 'SELLER_ADDITIONAL_EVIDENCE') return 'Shop bổ sung chứng cứ';
    if (isSellerCounterProof) return 'Chủ tiệm bán';
    if (evidenceType == 'BUYER_RETURN_SHIPPED') return 'Người mua gửi trả hàng';
    if (evidenceType == 'BUYER_ADDITIONAL_EVIDENCE') return 'Người mua bổ sung chứng cứ';
    return 'Người mua';
  }

  static String? normalizeAttachmentUrl(String? raw) {
    if (raw == null) return null;
    final cleaned = raw.trim().replaceAll(RegExp(r'(/storage)+/', caseSensitive: false), '/storage/');
    if (cleaned.isEmpty) return null;
    return ProductImageResolver.normalizeImageUrl(cleaned) ?? cleaned;
  }

  factory DisputeEvidenceModel.fromJson(Map<String, dynamic> json) {
    String uName = 'Người dùng';
    String uRole = SafeJsonParser.toStringValue(json['uploader_role'], defaultValue: 'BUYER').toUpperCase();

    if (json['uploader'] is Map<String, dynamic>) {
      final u = json['uploader'] as Map<String, dynamic>;
      uName = SafeJsonParser.toStringValue(
        u['display_name'] ?? u['name'],
        defaultValue: 'Người dùng',
      );
      if (uRole.isEmpty && u['role'] != null) {
        uRole = SafeJsonParser.toStringValue(u['role']).toUpperCase();
      }
    }

    final List<String> urls = [];
    void appendUrl(dynamic raw) {
      if (raw == null) return;
      final normalized = normalizeAttachmentUrl(raw.toString());
      if (normalized != null && normalized.isNotEmpty && !urls.contains(normalized)) {
        urls.add(normalized);
      }
    }

    final singleFile = normalizeAttachmentUrl(
      SafeJsonParser.toNullableString(json['evidence_url'] ?? json['file_url']),
    );
    if (singleFile != null) {
      urls.add(singleFile);
    }

    for (final listKey in const ['attachment_urls', 'attachments', 'images']) {
      final rawList = json[listKey];
      if (rawList is List) {
        for (final item in rawList) {
          appendUrl(item);
        }
      }
    }

    return DisputeEvidenceModel(
      id: SafeJsonParser.toInt(json['id']),
      disputeId: SafeJsonParser.toInt(json['dispute_id']),
      uploaderId: SafeJsonParser.toInt(json['uploader_id'] ?? json['submitter_id']),
      uploaderRole: uRole,
      uploaderName: uName,
      evidenceType: SafeJsonParser.toStringValue(json['evidence_type'], defaultValue: 'BUYER_PROOF').toUpperCase(),
      fileUrl: singleFile ?? (urls.isNotEmpty ? urls.first : null),
      attachmentUrls: urls,
      messageNote: SafeJsonParser.toStringValue(
        json['message_note'] ?? json['note'] ?? json['message'],
        defaultValue: 'Không có ghi chú thêm.',
      ),
      createdAt: SafeJsonParser.toNullableDateTime(json['created_at']),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'dispute_id': disputeId,
      'uploader_id': uploaderId,
      'uploader_role': uploaderRole,
      'uploader_name': uploaderName,
      'evidence_type': evidenceType,
      'file_url': fileUrl,
      'evidence_url': fileUrl,
      'attachment_urls': attachmentUrls,
      'message_note': messageNote,
      'created_at': createdAt?.toIso8601String(),
    };
  }
}
