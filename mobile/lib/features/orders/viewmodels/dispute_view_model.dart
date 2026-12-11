import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/state/base_view_model.dart';
import '../models/dispute_evidence_model.dart';
import '../models/dispute_model.dart';
import '../repositories/order_fulfillment_repository.dart';

/// ViewModel managing Dispute Case creation (with unboxing video & defect photos),
/// 2-way evidence submission, and case details (DEC-03 / BR-DP-02 / M-DP-01..03).
class DisputeViewModel extends BaseViewModel<DisputeModel> {
  final OrderFulfillmentRepository repository;

  bool isSubmitting = false;
  String? submitErrorMessage;

  DisputeViewModel({required this.repository});

  String _extractErrorMessage(Object error) {
    if (error is DioException) {
      if (error.error is ApiException) {
        return (error.error as ApiException).message;
      }
      final data = error.response?.data;
      if (data is Map) {
        if (data['errors'] is Map) {
          final errors = data['errors'] as Map;
          for (final entry in errors.values) {
            if (entry is List && entry.isNotEmpty) {
              return entry.first.toString();
            }
          }
        }
        if (data['message'] != null && data['message'].toString().trim().isNotEmpty) {
          return data['message'].toString().trim();
        }
      }
      return error.message ?? 'Không thể kết nối đến máy chủ.';
    }
    if (error is ApiException) {
      return error.message;
    }
    return error.toString();
  }

  /// Loads full details of a specific dispute case
  Future<void> loadDisputeDetail(int disputeId) async {
    await runCatching(
      () => repository.fetchDisputeDetail(disputeId),
      emptyMessage: 'Không tìm thấy hồ sơ khiếu nại.',
    );
  }

  /// Opens a new return/refund dispute against an order (DEC-03 / BR-DP-02 / M-DP-01)
  Future<DisputeModel?> openDispute({
    required int orderId,
    required String reasonCategory,
    required String description,
    DisputeUploadFile? videoFile,
    List<DisputeUploadFile> imageFiles = const [],
    List<String> attachmentUrls = const [],
  }) async {
    final trimmedDesc = description.trim();
    if (trimmedDesc.length < 10) {
      submitErrorMessage =
          'Vui lòng mô tả chi tiết lý do khiếu nại (tối thiểu 10 ký tự).';
      notifyListeners();
      return null;
    }

    if (imageFiles.length > 5 || attachmentUrls.length > 5) {
      submitErrorMessage = 'Chỉ được đính kèm tối đa 5 ảnh chụp bổ sung.';
      notifyListeners();
      return null;
    }

    if (isSubmitting) return null;

    isSubmitting = true;
    submitErrorMessage = null;
    notifyListeners();

    try {
      final dispute = await repository.openDispute(
        orderId,
        reasonCategory: reasonCategory,
        description: trimmedDesc,
        videoFile: videoFile,
        imageFiles: imageFiles,
        attachmentUrls: attachmentUrls,
      );
      isSubmitting = false;
      setSuccess(dispute);
      return dispute;
    } catch (e) {
      isSubmitting = false;
      submitErrorMessage = _extractErrorMessage(e);
      notifyListeners();
      return null;
    }
  }

  /// Submits additional evidence or counter-statement to active dispute (M-DP-03)
  Future<DisputeEvidenceModel?> submitEvidence({
    required int disputeId,
    required String messageNote,
    String? evidenceType,
    List<String> attachmentUrls = const [],
  }) async {
    final trimmedNote = messageNote.trim();
    if (trimmedNote.isEmpty) {
      submitErrorMessage =
          'Vui lòng nhập nội dung giải trình hoặc ghi chú bằng chứng.';
      notifyListeners();
      return null;
    }

    isSubmitting = true;
    submitErrorMessage = null;
    notifyListeners();

    try {
      final evidence = await repository.submitDisputeEvidence(
        disputeId,
        messageNote: trimmedNote,
        evidenceType: evidenceType,
        attachmentUrls: attachmentUrls,
      );

      await loadDisputeDetail(disputeId);

      isSubmitting = false;
      notifyListeners();
      return evidence;
    } catch (e) {
      isSubmitting = false;
      submitErrorMessage = 'Không thể gửi bằng chứng: ${_extractErrorMessage(e)}';
      notifyListeners();
      return null;
    }
  }

  Future<DisputeModel?> _runDisputeAction(
    Future<DisputeModel> Function() action, {
    String? errorPrefix,
  }) async {
    if (isSubmitting) return null;
    isSubmitting = true;
    submitErrorMessage = null;
    notifyListeners();

    try {
      final updated = await action();
      isSubmitting = false;
      setSuccess(updated);
      return updated;
    } catch (e) {
      isSubmitting = false;
      final msg = _extractErrorMessage(e);
      submitErrorMessage =
          (errorPrefix != null && errorPrefix.isNotEmpty) ? '$errorPrefix: $msg' : msg;
      notifyListeners();
      return null;
    }
  }

  /// Submits additional evidence (text + optional images/video) requested by Admin.
  Future<DisputeModel?> submitAdditionalEvidence({
    required int disputeId,
    required String note,
    List<DisputeUploadFile> imageFiles = const [],
    DisputeUploadFile? videoFile,
  }) async {
    final trimmed = note.trim();
    if (trimmed.isEmpty && imageFiles.isEmpty && videoFile == null) {
      submitErrorMessage =
          'Vui lòng nhập nội dung giải trình hoặc đính kèm ảnh/video chứng cứ.';
      notifyListeners();
      return null;
    }
    return _runDisputeAction(
      () => repository.submitAdditionalEvidence(
        disputeId,
        note: trimmed.isNotEmpty ? trimmed : 'Đính kèm chứng cứ bổ sung',
        imageFiles: imageFiles,
        videoFile: videoFile,
      ),
      errorPrefix: 'Không thể gửi chứng cứ bổ sung',
    );
  }

  /// Stage 2 (Seller): Responds to RETURN_APPROVED (ACCEPT_RETURN / PROPOSE_PARTIAL / ACCEPT_FULL_REFUND).
  Future<DisputeModel?> sellerRespondReturnApproved({
    required int disputeId,
    required String action,
    double? offerAmount,
    String? note,
  }) {
    return _runDisputeAction(
      () => repository.sellerRespondReturnApproved(
        disputeId,
        action: action,
        offerAmount: offerAmount,
        note: note,
      ),
      errorPrefix: 'Không thể gửi phản hồi',
    );
  }

  /// Stage 2 (Buyer): Accepts or rejects Seller's partial refund offer (PARTIAL_OFFERED).
  Future<DisputeModel?> buyerRespondPartialOffer({
    required int disputeId,
    required bool accept,
  }) {
    return _runDisputeAction(
      () => repository.buyerRespondPartialOffer(disputeId, accept: accept),
      errorPrefix: 'Không thể phản hồi đề xuất hoàn tiền',
    );
  }

  /// Stage 3 (Buyer): Marks return package as shipped (WAITING_FOR_RETURN -> RETURNING).
  Future<DisputeModel?> buyerMarkReturnShipped({
    required int disputeId,
    String? returnTrackingCode,
  }) {
    return _runDisputeAction(
      () => repository.buyerMarkReturnShipped(
        disputeId,
        returnTrackingCode: returnTrackingCode,
      ),
      errorPrefix: 'Không thể xác nhận gửi trả hàng',
    );
  }

  /// Stage 3 (Seller): Confirms intact returned item (CONFIRM_OK) or files counter-dispute (COUNTER_DISPUTE).
  Future<DisputeModel?> sellerConfirmReturn({
    required int disputeId,
    required String action,
    String? reason,
    DisputeUploadFile? videoFile,
  }) {
    return _runDisputeAction(
      () => repository.sellerConfirmReturn(
        disputeId,
        action: action,
        reason: reason,
        videoFile: videoFile,
      ),
      errorPrefix: 'Không thể xử lý xác nhận hàng hoàn',
    );
  }

  /// Stage 4 (Seller): Files counter-dispute within 2 days of INSTANT_REFUNDED.
  Future<DisputeModel?> sellerSubmitCounterDispute({
    required int disputeId,
    required String reason,
    DisputeUploadFile? videoFile,
  }) async {
    final trimmed = reason.trim();
    if (trimmed.length < 10) {
      submitErrorMessage =
          'Vui lòng mô tả rõ lý do khiếu nại quyết định (tối thiểu 10 ký tự).';
      notifyListeners();
      return null;
    }
    return _runDisputeAction(
      () => repository.sellerSubmitCounterDispute(
        disputeId,
        reason: trimmed,
        videoFile: videoFile,
      ),
      errorPrefix: 'Không thể gửi khiếu nại quyết định',
    );
  }
}

/// Riverpod provider for DisputeViewModel
final disputeViewModelProvider =
    ChangeNotifierProvider.autoDispose<DisputeViewModel>((ref) {
  final repo = ref.watch(orderFulfillmentRepositoryProvider);
  return DisputeViewModel(repository: repo);
});
