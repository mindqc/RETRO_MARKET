import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/retro_design_primitives.dart';
import '../../../core/widgets/role_identity_widgets.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../../core/widgets/status_pill_badge.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../models/dispute_evidence_model.dart';
import '../models/dispute_model.dart';
import '../repositories/order_fulfillment_repository.dart';
import '../viewmodels/dispute_view_model.dart';

/// M-DP-02: Dispute Case Detail Screen supporting the 4-stage Return/Refund workflow
/// for both Buyer and Seller (Evidence Request, Seller Response / Partial Offer,
/// Return Tracking & Inspection, Instant Refund Counter-Dispute, and Admin Verdict).
class DisputeDetailScreen extends ConsumerStatefulWidget {
  final int disputeId;
  final DisputeModel? initialDispute;

  const DisputeDetailScreen({
    super.key,
    required this.disputeId,
    this.initialDispute,
  });

  @override
  ConsumerState<DisputeDetailScreen> createState() =>
      _DisputeDetailScreenState();
}

class _DisputeDetailScreenState extends ConsumerState<DisputeDetailScreen> {
  static const Color _amberAccent = Color(0xFFC25E00);
  static const Color _amberBg = Color(0xFFFFF3E0);
  static const Color _amberBorder = Color(0xFFFFB74D);
  static const Color _blueAccent = Color(0xFF0E6390);
  static const Color _blueBg = Color(0xFFE7F2F8);
  static const Color _blueBorder = Color(0xFFB5D8EB);
  static const Color _purpleAccent = Color(0xFF5E35B1);
  static const Color _purpleBg = Color(0xFFEDE7F6);
  static const Color _purpleBorder = Color(0xFFD1C4E9);

  static const int _maxVideoBytes = 50 * 1024 * 1024;
  static const int _maxImageBytes = 5 * 1024 * 1024;
  static const int _maxExtraImages = 5;

  final ImagePicker _picker = ImagePicker();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref.read(disputeViewModelProvider).loadDisputeDetail(widget.disputeId);
    });
  }

  String _formatDateTime(DateTime dt) {
    final local = dt.toLocal();
    final d = local.day.toString().padLeft(2, '0');
    final m = local.month.toString().padLeft(2, '0');
    final y = local.year.toString();
    final hh = local.hour.toString().padLeft(2, '0');
    final mm = local.minute.toString().padLeft(2, '0');
    return '$d/$m/$y $hh:$mm';
  }

  String _formatFileSize(int bytes) {
    if (bytes < 1024) return '$bytes B';
    if (bytes < 1024 * 1024) {
      return '${(bytes / 1024).toStringAsFixed(1)} KB';
    }
    return '${(bytes / (1024 * 1024)).toStringAsFixed(2)} MB';
  }

  void _showSnack(String message, {bool isError = false}) {
    if (!mounted) return;
    final messenger = ScaffoldMessenger.of(context);
    messenger.hideCurrentSnackBar();
    messenger.showSnackBar(
      SnackBar(
        backgroundColor: isError ? AppColors.priceCrimson : AppColors.pineDeep,
        content: Text(message),
        duration: const Duration(seconds: 3),
      ),
    );
  }

  Future<void> _openMediaUrl(String rawUrl) async {
    final normalized = ProductImageResolver.normalizeImageUrl(rawUrl) ?? rawUrl;
    final uri = Uri.tryParse(normalized);
    if (uri == null) return;
    final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!ok && mounted) {
      _showSnack('Không thể mở tệp đính kèm.', isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(disputeViewModelProvider);
    final authVm = ref.watch(authViewModelProvider);
    final int? currentUserId = authVm.currentUser?.id;
    final DisputeModel? dispute = vm.state.data ?? widget.initialDispute;

    final bool isBuyer =
        dispute != null && currentUserId != null && currentUserId == dispute.buyerId;
    final bool isSeller =
        dispute != null && currentUserId != null && currentUserId == dispute.sellerId;

    final bool canSubmitEvidence = dispute != null &&
        dispute.canSubmitEvidenceForRole(
          isBuyer: isBuyer,
          isSeller: isSeller,
        );

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        elevation: 0,
        scrolledUnderElevation: 0,
        title: Text(
          isSeller
              ? 'Xử lý khiếu nại từ khách'
              : (isBuyer ? 'Yêu cầu trả hàng / hoàn tiền' : 'Chi tiết khiếu nại'),
          style: AppTypography.headingMedium.copyWith(fontSize: 18),
        ),
      ),
      bottomNavigationBar:
          canSubmitEvidence ? _buildBottomActionBar(dispute) : null,
      body: SafeArea(
        child: vm.state.when(
          initial: () => const Center(
            child: CircularProgressIndicator(color: AppColors.pineDeep),
          ),
          loading: () => dispute != null
              ? _buildRefreshableBody(dispute, vm, isBuyer: isBuyer, isSeller: isSeller)
              : const Center(
                  child: CircularProgressIndicator(color: AppColors.pineDeep),
                ),
          error: (msg, err) => RetroErrorRetryView(
            errorMessage: msg,
            onRetry: () => ref
                .read(disputeViewModelProvider)
                .loadDisputeDetail(widget.disputeId),
          ),
          empty: (msg) => RetroEmptyStateView(
            title: 'Không tìm thấy hồ sơ',
            message: msg ?? 'Không tìm thấy thông tin khiếu nại.',
            actionLabel: 'Quay lại',
            onAction: () => context.pop(),
          ),
          success: (data) =>
              _buildRefreshableBody(data, vm, isBuyer: isBuyer, isSeller: isSeller),
        ),
      ),
    );
  }

  Widget _buildRefreshableBody(
    DisputeModel dispute,
    DisputeViewModel vm, {
    required bool isBuyer,
    required bool isSeller,
  }) {
    return RefreshIndicator(
      color: AppColors.pineDeep,
      onRefresh: () => ref
          .read(disputeViewModelProvider)
          .loadDisputeDetail(widget.disputeId),
      child: _buildDisputeBody(
        dispute,
        vm,
        isBuyer: isBuyer,
        isSeller: isSeller,
      ),
    );
  }

  Widget _buildDisputeBody(
    DisputeModel dispute,
    DisputeViewModel vm, {
    required bool isBuyer,
    required bool isSeller,
  }) {
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
      children: [
        // 1. Dispute Status & Escrow Frozen Spotlight Card
        _buildStatusHeaderCard(dispute, isBuyer: isBuyer, isSeller: isSeller),
        const SizedBox(height: 14),

        // 2. Visual 4-Stage Progress Stepper
        _buildFourStageStepperCard(dispute),
        const SizedBox(height: 14),

        // 3. Evidence Request Banner (NEED_MORE_EVIDENCE / NEED_MORE_INFO — supports multiple rounds)
        if (dispute.isNeedMoreEvidence ||
            dispute.isEvidenceRequestedForRole(
              isBuyer: isBuyer,
              isSeller: isSeller,
            )) ...[
          _buildEvidenceRequestBanner(
            dispute,
            vm,
            isBuyer: isBuyer,
            isSeller: isSeller,
          ),
          const SizedBox(height: 14),
        ],

        // 4. Seller Stage Action Cards
        if (isSeller && dispute.isReturnApproved) ...[
          _buildSellerReturnApprovedCard(dispute, vm),
          const SizedBox(height: 14),
        ],
        if (isSeller && (dispute.isReturning || dispute.isReturnDelivered)) ...[
          _buildSellerConfirmReturnCard(dispute, vm),
          const SizedBox(height: 14),
        ],
        if (isSeller && dispute.isInstantRefunded) ...[
          _buildSellerInstantRefundCounterCard(dispute, vm),
          const SizedBox(height: 14),
        ],

        // 5. Buyer Stage Action Cards
        if (isBuyer && dispute.isPartialOffered) ...[
          _buildBuyerPartialOfferCard(dispute, vm),
          const SizedBox(height: 14),
        ],
        if (isBuyer && dispute.isWaitingForReturn) ...[
          _buildBuyerWaitingReturnCard(dispute, vm),
          const SizedBox(height: 14),
        ],

        // 6. Passive Stage Info Cards (so the waiting party sees live context)
        if (!isBuyer && dispute.isPartialOffered && dispute.sellerOfferAmount != null) ...[
          _buildInfoCalloutCard(
            icon: Icons.handshake_outlined,
            accent: _purpleAccent,
            bgColor: _purpleBg,
            borderColor: _purpleBorder,
            title:
                'Đã gửi đề xuất hoàn một phần: ${VndFormatter.format(dispute.sellerOfferAmount!)}',
            body: dispute.sellerOfferNote != null &&
                    dispute.sellerOfferNote!.trim().isNotEmpty
                ? 'Ghi chú của bạn: "${dispute.sellerOfferNote!}"\nĐang chờ Người mua phản hồi chấp nhận hoặc từ chối.'
                : 'Đang chờ Người mua phản hồi chấp nhận hoặc từ chối đề xuất này.',
          ),
          const SizedBox(height: 14),
        ],
        if (!isBuyer && dispute.isWaitingForReturn) ...[
          _buildInfoCalloutCard(
            icon: Icons.local_shipping_outlined,
            accent: _blueAccent,
            bgColor: _blueBg,
            borderColor: _blueBorder,
            title: 'Đang chờ Người mua gửi trả hàng',
            body: dispute.returnDeadlineAt != null
                ? 'Hạn chót gửi hàng hoàn: ${_formatDateTime(dispute.returnDeadlineAt!)}. Nếu quá hạn không gửi, hệ thống sẽ tự hủy khiếu nại và giải ngân về cho Shop.'
                : 'Người mua cần gửi trả hàng trong thời hạn quy định (6 ngày).',
          ),
          const SizedBox(height: 14),
        ],
        if (isBuyer && (dispute.isReturning || dispute.isReturnDelivered)) ...[
          _buildInfoCalloutCard(
            icon: Icons.local_shipping_outlined,
            accent: _blueAccent,
            bgColor: _blueBg,
            borderColor: _blueBorder,
            title: dispute.isReturnDelivered
                ? 'Kiện hàng hoàn đã tới Shop'
                : 'Đang vận chuyển hàng hoàn về Shop',
            body:
                '${dispute.returnTrackingCode != null ? 'Mã vận đơn trả hàng: ${dispute.returnTrackingCode}\n' : ''}'
                'Đang chờ Người bán kiểm tra và xác nhận tình trạng hàng hoàn để hệ thống hoàn tiền.',
          ),
          const SizedBox(height: 14),
        ],
        if (isBuyer && dispute.isReturnApproved) ...[
          _buildInfoCalloutCard(
            icon: Icons.hourglass_top_rounded,
            accent: _amberAccent,
            bgColor: _amberBg,
            borderColor: _amberBorder,
            title: 'Admin đã chấp thuận trả hàng',
            body:
                'Đang chờ Người bán chọn phương án xử lý (Nhận hàng hoàn / Đề xuất hoàn một phần / Hoàn tiền ngay). Bạn sẽ nhận được thông báo ngay khi Shop phản hồi.',
          ),
          const SizedBox(height: 14),
        ],

        // 7. Seller Counter-Dispute Summary (if filed)
        if (dispute.isSellerDisputing ||
            (dispute.sellerCounterReason != null &&
                dispute.sellerCounterReason!.trim().isNotEmpty)) ...[
          _buildSellerCounterSummaryCard(dispute),
          const SizedBox(height: 14),
        ],

        // 8. Admin Verdict / Resolution Card
        if (dispute.isTerminal ||
            dispute.isInstantRefunded ||
            dispute.adminVerdict != null) ...[
          _buildAdminVerdictCard(dispute),
        ],

        // 9. Initial Buyer Claim Card
        _buildBuyerInitialClaimCard(dispute),
        const SizedBox(height: 20),

        // 10. Two-Way Counter Evidence Thread Header
        Row(
          children: [
            const Expanded(
              child: RetroSectionHeader(
                title: 'Tiến trình đối chất & Bằng chứng',
                icon: Icons.forum_outlined,
                iconColor: AppColors.pineDeep,
              ),
            ),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
              decoration: BoxDecoration(
                color: AppColors.creamBadgeSoft,
                borderRadius: DesignTokens.borderRadiusFull,
                border: Border.all(color: AppColors.creamBadgeBorder),
              ),
              child: Text(
                '${dispute.evidences.length} phản hồi',
                style: AppTypography.caption.copyWith(
                  fontSize: 11.5,
                  fontWeight: FontWeight.w700,
                  color: AppColors.creamBadgeText,
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),

        // 11. Evidence Timeline Cards
        if (dispute.evidences.isEmpty)
          Container(
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              color: AppColors.surfaceSection,
              borderRadius: DesignTokens.borderRadiusLg,
              border: Border.all(color: AppColors.borderWarm),
            ),
            child: Column(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    gradient: const RadialGradient(
                      colors: [
                        AppColors.categoryCircleStart,
                        AppColors.categoryCircleEnd,
                      ],
                    ),
                    border: Border.all(color: AppColors.creamBadgeBorder),
                  ),
                  child: const Icon(
                    Icons.inventory_2_outlined,
                    color: AppColors.pineDeep,
                    size: 20,
                  ),
                ),
                const SizedBox(height: 10),
                Text(
                  'Chưa có lời giải trình hoặc chứng cứ bổ sung nào.',
                  textAlign: TextAlign.center,
                  style: AppTypography.bodySmall.copyWith(
                    color: AppColors.textMuted,
                  ),
                ),
              ],
            ),
          )
        else
          ...dispute.evidences.map(_buildEvidenceCard),
      ],
    );
  }

  Widget _buildStatusHeaderCard(
    DisputeModel dispute, {
    required bool isBuyer,
    required bool isSeller,
  }) {
    final String buyerName = dispute.order?.buyerName.trim() ?? '';
    final String sellerName = dispute.order?.shopName.trim() ?? '';
    final String? rolePillLabel = isSeller
        ? (buyerName.isNotEmpty
            ? 'Khiếu nại từ khách • Khách: $buyerName'
            : 'Khiếu nại từ khách')
        : (isBuyer
            ? (sellerName.isNotEmpty
                ? 'Khiếu nại của bạn • Shop: $sellerName'
                : 'Khiếu nại của bạn')
            : null);

    return RoleHeaderSpotlightContainer(
      role: isSeller ? UserPerspectiveRole.seller : UserPerspectiveRole.buyer,
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (rolePillLabel != null) ...[
            RoleHeaderContextPill(
              icon: isSeller
                  ? Icons.storefront_rounded
                  : Icons.shopping_bag_outlined,
              label: rolePillLabel,
              uppercase: false,
            ),
            const SizedBox(height: 10),
          ],
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Mã khiếu nại: ${dispute.disputeCode}',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 15,
                        color: Colors.white,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Text(
                      'Đơn hàng: ${dispute.orderCode}',
                      style: AppTypography.caption.copyWith(
                        fontSize: 12,
                        color: Colors.white.withValues(alpha: 0.9),
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              StatusPillBadge(status: dispute.status, isCompact: true),
            ],
          ),
          const SizedBox(height: 12),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: BoxDecoration(
              color: AppColors.creamBadgeSoft,
              borderRadius: DesignTokens.borderRadiusMd,
              border: Border.all(color: AppColors.creamBadgeBorder),
            ),
            child: Row(
              children: [
                Container(
                  width: 38,
                  height: 38,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: AppColors.creamBadgeBg,
                    border: Border.all(color: AppColors.creamBadgeBorder),
                  ),
                  child: const Icon(
                    Icons.lock_rounded,
                    color: AppColors.creamBadgeText,
                    size: 19,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        dispute.isTerminal
                            ? 'Giá trị đơn hàng liên quan:'
                            : 'Tiền tạm giữ đang khóa an toàn:',
                        style: AppTypography.caption.copyWith(
                          fontSize: 11.5,
                          color: AppColors.creamBadgeText,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        VndFormatter.format(dispute.escrowFrozenAmount),
                        style: AppTypography.priceDisplay.copyWith(
                          fontSize: 17,
                          color: AppColors.priceCrimson,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// Requirement 5: Visual 4-Stage Progress Stepper
  Widget _buildFourStageStepperCard(DisputeModel dispute) {
    final int currentStage = dispute.currentStageIndex;
    const List<({String title, IconData icon})> stages = [
      (title: 'Tạo yêu cầu', icon: Icons.edit_note_rounded),
      (title: 'Xét duyệt /\nThương lượng', icon: Icons.balance_rounded),
      (title: 'Trả hàng', icon: Icons.local_shipping_outlined),
      (title: 'Hoàn tất', icon: Icons.verified_rounded),
    ];

    return Container(
      padding: const EdgeInsets.fromLTRB(14, 14, 14, 12),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                Icons.timeline_rounded,
                size: 17,
                color: AppColors.pineDeep,
              ),
              const SizedBox(width: 6),
              Text(
                'Tiến trình xử lý khiếu nại',
                style: AppTypography.labelStrong.copyWith(
                  fontSize: 13.5,
                  color: AppColors.pineDeep,
                ),
              ),
              const Spacer(),
              Text(
                'Bước ${currentStage + 1}/4',
                style: AppTypography.caption.copyWith(
                  fontWeight: FontWeight.w800,
                  color: AppColors.ctaTerracotta,
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: List.generate(stages.length, (index) {
              final bool isCompleted = index < currentStage ||
                  (index == 3 && dispute.isTerminal);
              final bool isCurrent = index == currentStage;
              final bool isActiveOrDone = isCompleted || isCurrent;

              return Expanded(
                child: Column(
                  children: [
                    Row(
                      children: [
                        if (index > 0)
                          Expanded(
                            child: Container(
                              height: 2.5,
                              color: index <= currentStage
                                  ? AppColors.pineDeep
                                  : AppColors.borderWarm,
                            ),
                          ),
                        Container(
                          width: isCurrent ? 28 : 24,
                          height: isCurrent ? 28 : 24,
                          decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            color: isCompleted
                                ? AppColors.verifiedLeaf
                                : (isCurrent
                                    ? AppColors.pineDeep
                                    : AppColors.surfaceWarm),
                            border: Border.all(
                              color: isCurrent
                                  ? AppColors.ctaTerracotta
                                  : (isCompleted
                                      ? AppColors.verifiedLeaf
                                      : AppColors.borderWarm),
                              width: isCurrent ? 2 : 1.2,
                            ),
                          ),
                          child: Icon(
                            isCompleted ? Icons.check_rounded : stages[index].icon,
                            size: isCurrent ? 15 : 13,
                            color: isActiveOrDone
                                ? Colors.white
                                : AppColors.textMuted,
                          ),
                        ),
                        if (index < stages.length - 1)
                          Expanded(
                            child: Container(
                              height: 2.5,
                              color: index < currentStage
                                  ? AppColors.pineDeep
                                  : AppColors.borderWarm,
                            ),
                          ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      stages[index].title,
                      textAlign: TextAlign.center,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.caption.copyWith(
                        fontSize: 10.5,
                        height: 1.25,
                        fontWeight: isCurrent ? FontWeight.w800 : FontWeight.w600,
                        color: isActiveOrDone
                            ? AppColors.pineDeep
                            : AppColors.textMuted,
                      ),
                    ),
                  ],
                ),
              );
            }),
          ),
          const SizedBox(height: 10),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
            decoration: BoxDecoration(
              color: AppColors.surfaceWarm,
              borderRadius: DesignTokens.borderRadiusSm,
              border: Border.all(color: AppColors.borderSubtle),
            ),
            child: Text(
              'Trạng thái hiện tại: ${dispute.statusLabel}',
              style: AppTypography.caption.copyWith(
                fontSize: 12,
                fontWeight: FontWeight.w700,
                color: AppColors.textCharcoal,
              ),
            ),
          ),
        ],
      ),
    );
  }

  /// Requirement 2: Prominent Evidence Request Banner (`NEED_MORE_EVIDENCE`)
  Widget _buildEvidenceRequestBanner(
    DisputeModel dispute,
    DisputeViewModel vm, {
    required bool isBuyer,
    required bool isSeller,
  }) {
    final bool isMyTurn = dispute.isEvidenceRequestedForRole(
      isBuyer: isBuyer,
      isSeller: isSeller,
    );
    final String requestedTargetLabel;
    switch (dispute.evidenceRequestedFrom?.toUpperCase()) {
      case 'BUYER':
        requestedTargetLabel = 'Người mua';
        break;
      case 'SELLER':
        requestedTargetLabel = 'Người bán (Shop)';
        break;
      default:
        requestedTargetLabel = 'Cả Người mua & Người bán';
    }

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: isMyTurn ? _amberBg : AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: isMyTurn ? _amberAccent : _amberBorder,
          width: isMyTurn ? 1.6 : 1.2,
        ),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: isMyTurn ? _amberAccent : _amberBg,
                ),
                child: Icon(
                  Icons.priority_high_rounded,
                  color: isMyTurn ? Colors.white : _amberAccent,
                  size: 20,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      isMyTurn
                          ? 'Admin yêu cầu bạn bổ sung chứng cứ'
                          : 'Admin đang yêu cầu bổ sung chứng cứ',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 14.5,
                        color: _amberAccent,
                      ),
                    ),
                    Text(
                      'Đối tượng cần nộp: $requestedTargetLabel',
                      style: AppTypography.caption.copyWith(
                        fontWeight: FontWeight.w700,
                        color: const Color(0xFF8A4200),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (dispute.evidenceRequestNote != null &&
              dispute.evidenceRequestNote!.trim().isNotEmpty) ...[
            const SizedBox(height: 10),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: AppColors.surfaceCard,
                borderRadius: DesignTokens.borderRadiusMd,
                border: Border.all(color: _amberBorder),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Nội dung Admin yêu cầu:',
                    style: AppTypography.caption.copyWith(
                      fontWeight: FontWeight.w800,
                      color: _amberAccent,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    dispute.evidenceRequestNote!.trim(),
                    style: AppTypography.bodySmall.copyWith(
                      color: AppColors.textCharcoal,
                      height: 1.45,
                    ),
                  ),
                ],
              ),
            ),
          ],
          if (isMyTurn) ...[
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              height: 46,
              child: ElevatedButton.icon(
                key: const Key('btn_open_additional_evidence_sheet'),
                onPressed: vm.isSubmitting
                    ? null
                    : () => _showSubmitEvidenceBottomSheet(dispute),
                icon: const Icon(Icons.upload_file_rounded, size: 19),
                label: const Text(
                  'Nộp thêm chứng cứ giải trình',
                  style: TextStyle(fontWeight: FontWeight.w800),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: _amberAccent,
                  foregroundColor: Colors.white,
                  elevation: 0,
                  shape: const StadiumBorder(),
                ),
              ),
            ),
          ] else ...[
            const SizedBox(height: 8),
            Text(
              'Bạn có thể theo dõi tiến trình tại đây trong khi đối phương bổ sung chứng cứ cho Admin.',
              style: AppTypography.caption.copyWith(
                color: AppColors.textMuted,
                height: 1.4,
              ),
            ),
          ],
        ],
      ),
    );
  }

  /// Requirement 3a: Seller Stage 2 Action Card (`RETURN_APPROVED`)
  Widget _buildSellerReturnApprovedCard(
    DisputeModel dispute,
    DisputeViewModel vm,
  ) {
    final double maxOrderAmount =
        dispute.order?.totalAmount ?? dispute.escrowFrozenAmount;

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: _amberAccent, width: 1.5),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: const BoxDecoration(
                  color: _amberBg,
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.storefront_rounded,
                  color: _amberAccent,
                  size: 20,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Admin đã duyệt trả hàng — Chọn phương án',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 14.5,
                        color: _amberAccent,
                      ),
                    ),
                    Text(
                      'Vui lòng chọn 1 trong 3 phương án phản hồi cho Người mua:',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),
          SizedBox(
            width: double.infinity,
            height: 46,
            child: ElevatedButton.icon(
              key: const Key('btn_seller_accept_return'),
              onPressed: vm.isSubmitting
                  ? null
                  : () => _confirmSellerSimpleAction(
                        dispute: dispute,
                        action: 'ACCEPT_RETURN',
                        title: 'Đồng ý nhận hàng hoàn?',
                        content:
                            'Người mua sẽ có 6 ngày để gửi trả hàng về cho Shop. Tiền hàng vẫn được tạm giữ an toàn cho tới khi bạn xác nhận nhận hàng hoàn.',
                        confirmLabel: 'Đồng ý nhận hàng hoàn',
                        successMessage:
                            'Đã đồng ý nhận hàng hoàn. Đang chờ Người mua gửi hàng.',
                      ),
              icon: const Icon(Icons.assignment_return_rounded, size: 18),
              label: const Text(
                'Đồng ý nhận hàng hoàn',
                style: TextStyle(fontWeight: FontWeight.w700),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.pineDeep,
                foregroundColor: Colors.white,
                elevation: 0,
                shape: const StadiumBorder(),
              ),
            ),
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            height: 46,
            child: OutlinedButton.icon(
              key: const Key('btn_seller_propose_partial'),
              onPressed: vm.isSubmitting
                  ? null
                  : () => _showSellerPartialOfferSheet(dispute, maxOrderAmount),
              icon: const Icon(Icons.handshake_outlined, size: 18),
              label: const Text(
                'Đề xuất hoàn một phần',
                style: TextStyle(fontWeight: FontWeight.w700),
              ),
              style: OutlinedButton.styleFrom(
                foregroundColor: _purpleAccent,
                side: const BorderSide(color: _purpleAccent, width: 1.4),
                shape: const StadiumBorder(),
              ),
            ),
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            height: 46,
            child: OutlinedButton.icon(
              key: const Key('btn_seller_accept_full_refund'),
              onPressed: vm.isSubmitting
                  ? null
                  : () => _confirmSellerSimpleAction(
                        dispute: dispute,
                        action: 'ACCEPT_FULL_REFUND',
                        title: 'Hoàn 100% ngay (Không nhận hàng)?',
                        content:
                            'Hệ thống sẽ hoàn toàn bộ ${VndFormatter.format(maxOrderAmount)} cho Người mua ngay lập tức mà không yêu cầu gửi trả hàng. Bạn chắc chắn muốn tiếp tục?',
                        confirmLabel: 'Xác nhận hoàn 100%',
                        isDestructive: true,
                        successMessage:
                            'Đã hoàn 100% cho Người mua và khép lại khiếu nại.',
                      ),
              icon: const Icon(Icons.currency_exchange_rounded, size: 18),
              label: const Text(
                'Hoàn 100% ngay (Không nhận hàng)',
                style: TextStyle(fontWeight: FontWeight.w700),
              ),
              style: OutlinedButton.styleFrom(
                foregroundColor: AppColors.priceCrimson,
                side: const BorderSide(color: AppColors.priceCrimson, width: 1.3),
                shape: const StadiumBorder(),
              ),
            ),
          ),
        ],
      ),
    );
  }

  /// Requirement 3b: Seller Stage 3 Action Card (`RETURNING` / `RETURN_DELIVERED`)
  Widget _buildSellerConfirmReturnCard(
    DisputeModel dispute,
    DisputeViewModel vm,
  ) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: _blueAccent, width: 1.5),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: const BoxDecoration(
                  color: _blueBg,
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.inventory_rounded,
                  color: _blueAccent,
                  size: 20,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Kiểm tra & Xác nhận hàng hoàn',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 14.5,
                        color: _blueAccent,
                      ),
                    ),
                    Text(
                      dispute.isReturnDelivered
                          ? 'Kiện hàng hoàn đã giao tới Shop.'
                          : 'Người mua đã gửi trả hàng về Shop.',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: _blueBg,
              borderRadius: DesignTokens.borderRadiusMd,
              border: Border.all(color: _blueBorder),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Mã vận đơn trả hàng:',
                  style: AppTypography.caption.copyWith(
                    color: _blueAccent,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 3),
                Text(
                  (dispute.returnTrackingCode != null &&
                          dispute.returnTrackingCode!.trim().isNotEmpty)
                      ? dispute.returnTrackingCode!.trim()
                      : 'Đang cập nhật mã vận đơn',
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 15,
                    color: AppColors.pineDeep,
                  ),
                ),
                if (dispute.returnShippedAt != null) ...[
                  const SizedBox(height: 4),
                  Text(
                    'Ngày gửi trả: ${_formatDateTime(dispute.returnShippedAt!)}',
                    style: AppTypography.caption.copyWith(
                      color: AppColors.textCharcoal,
                    ),
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(height: 14),
          SizedBox(
            width: double.infinity,
            height: 46,
            child: ElevatedButton.icon(
              key: const Key('btn_seller_confirm_return_ok'),
              onPressed: vm.isSubmitting
                  ? null
                  : () => _confirmSellerReturnOk(dispute),
              icon: const Icon(Icons.check_circle_outline_rounded, size: 19),
              label: const Text(
                'Đã nhận hàng hoàn nguyên vẹn',
                style: TextStyle(fontWeight: FontWeight.w700),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.verifiedLeaf,
                foregroundColor: Colors.white,
                elevation: 0,
                shape: const StadiumBorder(),
              ),
            ),
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            height: 46,
            child: OutlinedButton.icon(
              key: const Key('btn_seller_return_counter_dispute'),
              onPressed: vm.isSubmitting
                  ? null
                  : () => _showSellerCounterVideoSheet(
                        dispute: dispute,
                        isReturnInspection: true,
                      ),
              icon: const Icon(Icons.report_problem_outlined, size: 18),
              label: const Text(
                'Khiếu nại hàng hoàn (Lỗi / Tráo)',
                style: TextStyle(fontWeight: FontWeight.w700),
              ),
              style: OutlinedButton.styleFrom(
                foregroundColor: AppColors.priceCrimson,
                side: const BorderSide(color: AppColors.priceCrimson, width: 1.4),
                shape: const StadiumBorder(),
              ),
            ),
          ),
        ],
      ),
    );
  }

  /// Requirement 3c: Seller Stage 4 Counter-Dispute Card (`INSTANT_REFUNDED`)
  Widget _buildSellerInstantRefundCounterCard(
    DisputeModel dispute,
    DisputeViewModel vm,
  ) {
    final bool canCounter = dispute.canSellerCounterDisputeAfterInstantRefund;

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: canCounter ? const Color(0xFFFFF8EE) : AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: canCounter ? AppColors.priceCrimson : AppColors.borderWarm,
          width: canCounter ? 1.5 : 1.1,
        ),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: BoxDecoration(
                  color: AppColors.priceCrimsonSoft,
                  shape: BoxShape.circle,
                  border: Border.all(color: AppColors.priceCrimsonBorder),
                ),
                child: const Icon(
                  Icons.gavel_rounded,
                  color: AppColors.priceCrimson,
                  size: 19,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Đơn đã được Admin hoàn tiền ngay cho Người mua',
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 14.5,
                    color: AppColors.priceCrimson,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            canCounter
                ? 'Nếu bạn cho rằng hàng gửi đi hoàn toàn đúng mô tả và nguyên vẹn, bạn có quyền gửi khiếu nại ngược kèm video đóng gói gốc trong vòng 2 ngày để Admin xem xét bồi hoàn cho Shop.'
                : 'Đã quá thời hạn 2 ngày để khiếu nại quyết định hoàn tiền ngay.',
            style: AppTypography.bodySmall.copyWith(
              color: AppColors.textCharcoal,
              height: 1.45,
            ),
          ),
          if (dispute.sellerDisputeDeadlineAt != null) ...[
            const SizedBox(height: 8),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
              decoration: BoxDecoration(
                color: AppColors.creamBadgeSoft,
                borderRadius: DesignTokens.borderRadiusSm,
                border: Border.all(color: AppColors.creamBadgeBorder),
              ),
              child: Text(
                'Hạn chót khiếu nại quyết định: ${_formatDateTime(dispute.sellerDisputeDeadlineAt!)}',
                style: AppTypography.caption.copyWith(
                  fontWeight: FontWeight.w700,
                  color: AppColors.creamBadgeText,
                ),
              ),
            ),
          ],
          if (canCounter) ...[
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              height: 46,
              child: ElevatedButton.icon(
                key: const Key('btn_seller_counter_instant_refund'),
                onPressed: vm.isSubmitting
                    ? null
                    : () => _showSellerCounterVideoSheet(
                          dispute: dispute,
                          isReturnInspection: false,
                        ),
                icon: const Icon(Icons.videocam_outlined, size: 19),
                label: const Text(
                  'Khiếu nại quyết định (trong 2 ngày)',
                  style: TextStyle(fontWeight: FontWeight.w800),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.priceCrimson,
                  foregroundColor: Colors.white,
                  elevation: 0,
                  shape: const StadiumBorder(),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }

  /// Requirement 4a: Buyer Stage 2 Action Card (`PARTIAL_OFFERED`)
  Widget _buildBuyerPartialOfferCard(
    DisputeModel dispute,
    DisputeViewModel vm,
  ) {
    final double offerAmount = dispute.sellerOfferAmount ?? 0;

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: _purpleBg,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: _purpleAccent, width: 1.5),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: const BoxDecoration(
                  color: _purpleAccent,
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.handshake_rounded,
                  color: Colors.white,
                  size: 19,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Người bán đề xuất hoàn một phần',
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 15,
                    color: _purpleAccent,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: AppColors.surfaceCard,
              borderRadius: DesignTokens.borderRadiusMd,
              border: Border.all(color: _purpleBorder),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Số tiền đề xuất hoàn (bạn giữ lại sản phẩm):',
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textMuted,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  VndFormatter.format(offerAmount),
                  style: AppTypography.priceDisplay.copyWith(
                    fontSize: 20,
                    color: _purpleAccent,
                  ),
                ),
                if (dispute.sellerOfferNote != null &&
                    dispute.sellerOfferNote!.trim().isNotEmpty) ...[
                  const SizedBox(height: 8),
                  const Divider(height: 1, color: AppColors.borderSubtle),
                  const SizedBox(height: 8),
                  Text(
                    'Lời nhắn từ Người bán:',
                    style: AppTypography.caption.copyWith(
                      color: AppColors.textMuted,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    '"${dispute.sellerOfferNote!.trim()}"',
                    style: AppTypography.bodySmall.copyWith(
                      color: AppColors.textCharcoal,
                      height: 1.45,
                    ),
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(height: 14),
          SizedBox(
            width: double.infinity,
            height: 46,
            child: ElevatedButton.icon(
              key: const Key('btn_buyer_accept_partial_offer'),
              onPressed: vm.isSubmitting
                  ? null
                  : () => _confirmBuyerPartialOfferResponse(
                        dispute: dispute,
                        accept: true,
                      ),
              icon: const Icon(Icons.check_rounded, size: 19),
              label: const Text(
                'Chấp nhận hoàn một phần',
                style: TextStyle(fontWeight: FontWeight.w800),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.verifiedLeaf,
                foregroundColor: Colors.white,
                elevation: 0,
                shape: const StadiumBorder(),
              ),
            ),
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            height: 46,
            child: OutlinedButton.icon(
              key: const Key('btn_buyer_reject_partial_offer'),
              onPressed: vm.isSubmitting
                  ? null
                  : () => _confirmBuyerPartialOfferResponse(
                        dispute: dispute,
                        accept: false,
                      ),
              icon: const Icon(Icons.assignment_return_outlined, size: 18),
              label: const Text(
                'Từ chối (Trả hàng hoàn 100%)',
                style: TextStyle(fontWeight: FontWeight.w700),
              ),
              style: OutlinedButton.styleFrom(
                foregroundColor: AppColors.priceCrimson,
                side: const BorderSide(color: AppColors.priceCrimson, width: 1.4),
                backgroundColor: AppColors.surfaceCard,
                shape: const StadiumBorder(),
              ),
            ),
          ),
        ],
      ),
    );
  }

  /// Requirement 4b: Buyer Stage 3 Action Card (`WAITING_FOR_RETURN`)
  Widget _buildBuyerWaitingReturnCard(
    DisputeModel dispute,
    DisputeViewModel vm,
  ) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: _blueBg,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: _blueAccent, width: 1.5),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: const BoxDecoration(
                  color: _blueAccent,
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.local_shipping_rounded,
                  color: Colors.white,
                  size: 19,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Vui lòng gửi trả hàng về cho Shop',
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 15,
                    color: _blueAccent,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            'Đóng gói sản phẩm cẩn thận và bàn giao cho đơn vị vận chuyển, sau đó nhấn xác nhận bên dưới để cập nhật mã vận đơn trả hàng.',
            style: AppTypography.bodySmall.copyWith(
              color: AppColors.textCharcoal,
              height: 1.45,
            ),
          ),
          if (dispute.returnDeadlineAt != null) ...[
            const SizedBox(height: 10),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              decoration: BoxDecoration(
                color: AppColors.surfaceCard,
                borderRadius: DesignTokens.borderRadiusMd,
                border: Border.all(color: _blueBorder),
              ),
              child: Row(
                children: [
                  const Icon(
                    Icons.schedule_rounded,
                    size: 17,
                    color: _amberAccent,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Hạn chót gửi trả hàng (6 ngày): ${_formatDateTime(dispute.returnDeadlineAt!)}',
                      style: AppTypography.caption.copyWith(
                        fontSize: 12,
                        fontWeight: FontWeight.w800,
                        color: _amberAccent,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],
          const SizedBox(height: 14),
          SizedBox(
            width: double.infinity,
            height: 46,
            child: ElevatedButton.icon(
              key: const Key('btn_buyer_mark_return_shipped'),
              onPressed: vm.isSubmitting
                  ? null
                  : () => _showBuyerReturnShippedDialog(dispute),
              icon: const Icon(Icons.check_circle_outline_rounded, size: 19),
              label: const Text(
                'Xác nhận đã gửi trả hàng',
                style: TextStyle(fontWeight: FontWeight.w800),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: _blueAccent,
                foregroundColor: Colors.white,
                elevation: 0,
                shape: const StadiumBorder(),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildInfoCalloutCard({
    required IconData icon,
    required Color accent,
    required Color bgColor,
    required Color borderColor,
    required String title,
    required String body,
  }) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: bgColor,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: borderColor, width: 1.2),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, color: accent, size: 22),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: AppTypography.labelStrong.copyWith(
                    fontSize: 13.5,
                    color: accent,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  body,
                  style: AppTypography.bodySmall.copyWith(
                    color: AppColors.textCharcoal,
                    height: 1.45,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildSellerCounterSummaryCard(DisputeModel dispute) {
    final String? counterVideoUrl = dispute.normalizedSellerCounterVideoUrl;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.priceCrimsonSoft,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.priceCrimsonBorder, width: 1.3),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                Icons.shield_outlined,
                color: AppColors.priceCrimson,
                size: 19,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Khiếu nại ngược từ Người bán (Chờ Admin phán quyết)',
                  style: AppTypography.labelStrong.copyWith(
                    fontSize: 13.5,
                    color: AppColors.priceCrimson,
                  ),
                ),
              ),
            ],
          ),
          if (dispute.sellerCounterReason != null &&
              dispute.sellerCounterReason!.trim().isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              dispute.sellerCounterReason!.trim(),
              style: AppTypography.bodySmall.copyWith(
                color: AppColors.textCharcoal,
                height: 1.45,
              ),
            ),
          ],
          if (counterVideoUrl != null && counterVideoUrl.isNotEmpty) ...[
            const SizedBox(height: 10),
            InkWell(
              borderRadius: DesignTokens.borderRadiusMd,
              onTap: () => _openMediaUrl(counterVideoUrl),
              child: Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
                decoration: BoxDecoration(
                  color: AppColors.surfaceCard,
                  borderRadius: DesignTokens.borderRadiusMd,
                  border: Border.all(color: AppColors.priceCrimsonBorder),
                ),
                child: const Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(
                      Icons.play_circle_filled_rounded,
                      color: AppColors.priceCrimson,
                      size: 20,
                    ),
                    SizedBox(width: 8),
                    Text(
                      'Xem video bằng chứng của Người bán',
                      style: TextStyle(
                        fontSize: 12.5,
                        fontWeight: FontWeight.w700,
                        color: AppColors.priceCrimson,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildAdminVerdictCard(DisputeModel dispute) {
    String verdictTitle = 'Kết quả xử lý khiếu nại';
    Color bannerColor = AppColors.verifiedLeaf;
    Color bgColor = AppColors.verifiedLeafBg;

    final verdict = (dispute.adminVerdict ?? '').toUpperCase();
    switch (verdict) {
      case 'FULL_REFUND_TO_BUYER':
      case 'APPROVE_BUYER_REFUND':
      case 'INSTANT_REFUND':
        verdictTitle = 'Hoàn tiền 100% cho Người mua';
        bannerColor = AppColors.verifiedLeaf;
        bgColor = AppColors.verifiedLeafBg;
        break;
      case 'SELLER_ACCEPTED_FULL_REFUND':
        verdictTitle = 'Shop đồng ý hoàn 100% không nhận hàng';
        bannerColor = AppColors.verifiedLeaf;
        bgColor = AppColors.verifiedLeafBg;
        break;
      case 'SELLER_CONFIRMED_RETURN':
        verdictTitle = 'Shop xác nhận nhận hàng hoàn — Đã hoàn tiền';
        bannerColor = AppColors.verifiedLeaf;
        bgColor = AppColors.verifiedLeafBg;
        break;
      case 'BUYER_ACCEPTED_PARTIAL':
      case 'PARTIAL_REFUND':
        verdictTitle = 'Hòa giải thành công — Hoàn tiền một phần';
        bannerColor = AppColors.creamBadgeText;
        bgColor = AppColors.creamBadgeSoft;
        break;
      case 'APPROVE_RETURN':
        verdictTitle = 'Admin đã chấp thuận cho phép trả hàng';
        bannerColor = _blueAccent;
        bgColor = _blueBg;
        break;
      case 'COMPENSATE_SELLER':
        verdictTitle = 'Admin chấp nhận khiếu nại của Shop — Bồi hoàn cho Shop';
        bannerColor = AppColors.verifiedLeaf;
        bgColor = AppColors.verifiedLeafBg;
        break;
      case 'KEEP_BUYER_REFUND':
        verdictTitle = 'Giữ nguyên quyết định hoàn tiền cho Người mua';
        bannerColor = AppColors.ctaTerracotta;
        bgColor = AppColors.priceCrimsonSoft;
        break;
      case 'RELEASE_TO_SELLER':
      case 'REJECT_DISPUTE':
      case 'RETURN_EXPIRED_AUTO_CANCEL':
        verdictTitle = verdict == 'RETURN_EXPIRED_AUTO_CANCEL'
            ? 'Hết hạn gửi trả hàng — Đã giải ngân cho Shop'
            : 'Từ chối khiếu nại — Giải ngân cho Tiệm bán';
        bannerColor = AppColors.ctaTerracotta;
        bgColor = AppColors.priceCrimsonSoft;
        break;
      default:
        verdictTitle = 'Kết quả: ${dispute.statusLabel}';
    }

    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: bgColor,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: bannerColor.withValues(alpha: 0.45),
          width: 1.4,
        ),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 34,
                height: 34,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: AppColors.surfaceCard,
                  border: Border.all(
                    color: bannerColor.withValues(alpha: 0.35),
                  ),
                ),
                child: Icon(Icons.gavel_rounded, color: bannerColor, size: 18),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  verdictTitle,
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 14.5,
                    color: bannerColor,
                  ),
                ),
              ),
            ],
          ),
          if (dispute.refundAmount != null && dispute.refundAmount! > 0) ...[
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
              decoration: BoxDecoration(
                color: AppColors.surfaceCard,
                borderRadius: DesignTokens.borderRadiusSm,
              ),
              child: Text(
                'Số tiền hoàn trả: ${VndFormatter.format(dispute.refundAmount!)}',
                style: AppTypography.labelStrong.copyWith(
                  color: bannerColor,
                  fontSize: 13.5,
                ),
              ),
            ),
          ],
          if (dispute.adminResolutionNote != null &&
              dispute.adminResolutionNote!.trim().isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              'Căn cứ phân xử: "${dispute.adminResolutionNote!}"',
              style: AppTypography.bodySmall.copyWith(
                color: AppColors.textCharcoal,
                height: 1.45,
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildBuyerInitialClaimCard(DisputeModel dispute) {
    final String? videoUrl = dispute.normalizedVideoUrl;

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.all(6),
                decoration: BoxDecoration(
                  color: AppColors.priceCrimsonSoft,
                  borderRadius: DesignTokens.borderRadiusSm,
                  border: Border.all(color: AppColors.priceCrimsonBorder),
                ),
                child: const Icon(
                  Icons.report_problem_outlined,
                  color: AppColors.priceCrimson,
                  size: 16,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Lý do: ${dispute.reasonCategoryLabel}',
                  style: AppTypography.headingSmall.copyWith(
                    fontSize: 14.5,
                    color: AppColors.textCharcoal,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          const Divider(height: 1, color: AppColors.borderSubtle),
          const SizedBox(height: 10),
          Text(
            dispute.description,
            style: AppTypography.bodyMedium.copyWith(
              color: AppColors.textCharcoal,
              height: 1.5,
            ),
          ),
          if (videoUrl != null && videoUrl.isNotEmpty) ...[
            const SizedBox(height: 14),
            InkWell(
              borderRadius: DesignTokens.borderRadiusMd,
              onTap: () => _openMediaUrl(videoUrl),
              child: Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 12,
                  vertical: 10,
                ),
                decoration: BoxDecoration(
                  color: AppColors.verifiedLeafBg,
                  borderRadius: DesignTokens.borderRadiusMd,
                  border: Border.all(
                    color: AppColors.verifiedLeaf.withValues(alpha: 0.35),
                  ),
                ),
                child: Row(
                  children: [
                    Container(
                      width: 38,
                      height: 38,
                      decoration: BoxDecoration(
                        color: AppColors.pineDeep,
                        borderRadius: DesignTokens.borderRadiusSm,
                      ),
                      child: const Icon(
                        Icons.play_arrow_rounded,
                        color: Colors.white,
                        size: 24,
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Video mở hàng (unbox) đã gửi',
                            style: AppTypography.labelStrong.copyWith(
                              fontSize: 13,
                              color: AppColors.pineDeep,
                            ),
                          ),
                          Text(
                            videoUrl.split('/').last,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppTypography.caption.copyWith(
                              color: AppColors.textMuted,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 5,
                      ),
                      decoration: BoxDecoration(
                        color: AppColors.pineDeep,
                        borderRadius: DesignTokens.borderRadiusFull,
                      ),
                      child: const Text(
                        'Xem video',
                        style: TextStyle(
                          fontSize: 11.5,
                          fontWeight: FontWeight.w700,
                          color: Colors.white,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildEvidenceCard(DisputeEvidenceModel evidence) {
    Color roleBadgeColor = AppColors.ctaTerracotta;
    Color roleBg = AppColors.priceCrimsonSoft;
    final String roleLabel = evidence.roleBadgeLabel;

    if (evidence.isSellerCounterProof) {
      roleBadgeColor = AppColors.verifiedLeaf;
      roleBg = AppColors.verifiedLeafBg;
    } else if (evidence.isStaffNote) {
      roleBadgeColor = AppColors.creamBadgeText;
      roleBg = AppColors.creamBadgeSoft;
    }

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: roleBg,
                  borderRadius: DesignTokens.borderRadiusFull,
                ),
                child: Text(
                  roleLabel,
                  style: AppTypography.caption.copyWith(
                    fontWeight: FontWeight.w700,
                    fontSize: 11,
                    color: roleBadgeColor,
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  evidence.uploaderName,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppTypography.labelStrong.copyWith(fontSize: 13),
                ),
              ),
              if (evidence.createdAt != null) ...[
                const SizedBox(width: 6),
                Text(
                  _formatDateTime(evidence.createdAt!),
                  style: AppTypography.caption.copyWith(
                    fontSize: 11,
                    color: AppColors.textMuted,
                  ),
                ),
              ],
            ],
          ),
          const SizedBox(height: 10),
          Text(
            evidence.messageNote,
            style: AppTypography.bodySmall.copyWith(
              color: AppColors.textCharcoal,
              height: 1.45,
            ),
          ),
          if (evidence.attachmentUrls.isNotEmpty) ...[
            const SizedBox(height: 10),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: evidence.attachmentUrls.map((rawUrl) {
                final cleanedRaw = rawUrl.trim().replaceAll(
                      RegExp(r'(/storage)+/', caseSensitive: false),
                      '/storage/',
                    );
                final normalized =
                    ProductImageResolver.normalizeImageUrl(cleanedRaw) ??
                        cleanedRaw;
                final isVideo = DisputeModel.isVideoPath(normalized);

                if (isVideo) {
                  return InkWell(
                    borderRadius: DesignTokens.borderRadiusMd,
                    onTap: () => _openMediaUrl(normalized),
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 8,
                      ),
                      decoration: BoxDecoration(
                        borderRadius: DesignTokens.borderRadiusMd,
                        border: Border.all(
                          color: AppColors.verifiedLeaf.withValues(alpha: 0.35),
                        ),
                        color: AppColors.verifiedLeafBg,
                      ),
                      child: const Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(
                            Icons.play_circle_filled_rounded,
                            size: 18,
                            color: AppColors.pineDeep,
                          ),
                          SizedBox(width: 6),
                          Text(
                            'Xem video đính kèm',
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w700,
                              color: AppColors.pineDeep,
                            ),
                          ),
                        ],
                      ),
                    ),
                  );
                }

                return InkWell(
                  borderRadius: DesignTokens.borderRadiusMd,
                  onTap: () => _showEvidenceImageLightbox(
                    normalized,
                    caption: '${evidence.roleBadgeLabel} • ${evidence.uploaderName}',
                  ),
                  child: ClipRRect(
                    borderRadius: DesignTokens.borderRadiusMd,
                    child: Container(
                      width: 78,
                      height: 78,
                      decoration: BoxDecoration(
                        borderRadius: DesignTokens.borderRadiusMd,
                        border: Border.all(color: AppColors.borderWarm),
                        color: AppColors.surfaceWarm,
                      ),
                      child: Stack(
                        fit: StackFit.expand,
                        children: [
                          CachedNetworkImage(
                            imageUrl: normalized,
                            fit: BoxFit.cover,
                            placeholder: (_, __) => const Center(
                              child: SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                  color: AppColors.pineDeep,
                                ),
                              ),
                            ),
                            errorWidget: (_, __, ___) => const Center(
                              child: Icon(
                                Icons.broken_image_outlined,
                                size: 22,
                                color: AppColors.textMuted,
                              ),
                            ),
                          ),
                          Positioned(
                            right: 4,
                            bottom: 4,
                            child: Container(
                              padding: const EdgeInsets.all(3),
                              decoration: BoxDecoration(
                                color: Colors.black.withValues(alpha: 0.55),
                                borderRadius: BorderRadius.circular(6),
                              ),
                              child: const Icon(
                                Icons.zoom_in_rounded,
                                size: 12,
                                color: Colors.white,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                );
              }).toList(),
            ),
          ],
        ],
      ),
    );
  }

  Future<void> _showEvidenceImageLightbox(
    String imageUrl, {
    String? caption,
  }) async {
    await showDialog<void>(
      context: context,
      barrierColor: Colors.black.withValues(alpha: 0.88),
      builder: (dialogCtx) {
        return Dialog(
          backgroundColor: Colors.transparent,
          insetPadding: const EdgeInsets.all(14),
          child: Stack(
            alignment: Alignment.center,
            children: [
              Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Flexible(
                    child: ClipRRect(
                      borderRadius: DesignTokens.borderRadiusLg,
                      child: InteractiveViewer(
                        minScale: 1.0,
                        maxScale: 4.0,
                        child: CachedNetworkImage(
                          imageUrl: imageUrl,
                          fit: BoxFit.contain,
                          placeholder: (_, __) => const SizedBox(
                            width: 160,
                            height: 160,
                            child: Center(
                              child: CircularProgressIndicator(
                                color: Colors.white,
                              ),
                            ),
                          ),
                          errorWidget: (_, __, ___) => Container(
                            padding: const EdgeInsets.all(24),
                            decoration: BoxDecoration(
                              color: AppColors.surfaceCard,
                              borderRadius: DesignTokens.borderRadiusLg,
                            ),
                            child: Column(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                const Icon(
                                  Icons.broken_image_outlined,
                                  size: 36,
                                  color: AppColors.textMuted,
                                ),
                                const SizedBox(height: 8),
                                Text(
                                  'Không tải được ảnh bằng chứng',
                                  style: AppTypography.bodySmall.copyWith(
                                    color: AppColors.textCharcoal,
                                  ),
                                ),
                                const SizedBox(height: 10),
                                TextButton(
                                  onPressed: () => _openMediaUrl(imageUrl),
                                  child: const Text('Mở bằng trình duyệt'),
                                ),
                              ],
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                  if (caption != null && caption.trim().isNotEmpty) ...[
                    const SizedBox(height: 10),
                    Text(
                      caption,
                      textAlign: TextAlign.center,
                      style: AppTypography.caption.copyWith(
                        color: Colors.white.withValues(alpha: 0.92),
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ],
              ),
              Positioned(
                top: 0,
                right: 0,
                child: IconButton(
                  onPressed: () => Navigator.of(dialogCtx).pop(),
                  icon: const Icon(Icons.close_rounded, color: Colors.white),
                  style: IconButton.styleFrom(
                    backgroundColor: Colors.black.withValues(alpha: 0.55),
                  ),
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  Widget _buildBottomActionBar(DisputeModel dispute) {
    return Container(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
      decoration: const BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
        boxShadow: DesignTokens.bottomNavElevation,
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: 48,
          child: ElevatedButton.icon(
            key: const Key('btn_submit_counter_evidence'),
            icon: const Icon(Icons.add_photo_alternate_outlined, size: 19),
            label: const Text(
              'Bổ sung thêm chứng cứ',
              style: TextStyle(fontWeight: FontWeight.w700),
            ),
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.pineDeep,
              foregroundColor: AppColors.textLight,
              shape: const StadiumBorder(),
              elevation: 0,
            ),
            onPressed: () => _showSubmitEvidenceBottomSheet(dispute),
          ),
        ),
      ),
    );
  }

  // =========================================================================
  // INTERACTIVE MODALS & DIALOGS (4-STAGE WORKFLOW)
  // =========================================================================

  Future<DisputeUploadFile?> _pickVideoFile() async {
    final XFile? picked = await _picker.pickVideo(source: ImageSource.gallery);
    if (picked == null) return null;
    final bytes = await picked.readAsBytes();
    if (bytes.isEmpty) {
      _showSnack('Không đọc được tệp video. Vui lòng thử tệp khác.', isError: true);
      return null;
    }
    if (bytes.lengthInBytes > _maxVideoBytes) {
      _showSnack(
        'Video vượt quá 50MB (${_formatFileSize(bytes.lengthInBytes)}). Vui lòng chọn video ngắn hơn.',
        isError: true,
      );
      return null;
    }
    String fileName = picked.name.trim().isNotEmpty ? picked.name.trim() : 'evidence_video.mp4';
    final lower = fileName.toLowerCase();
    if (!lower.endsWith('.mp4') &&
        !lower.endsWith('.mov') &&
        !lower.endsWith('.webm') &&
        !lower.endsWith('.m4v')) {
      fileName = '$fileName.mp4';
    }
    return DisputeUploadFile(bytes: bytes, fileName: fileName);
  }

  Future<List<DisputeUploadFile>> _pickImageFiles(int remainingSlots) async {
    if (remainingSlots <= 0) return const [];
    final List<XFile> picked = await _picker.pickMultiImage(imageQuality: 85);
    if (picked.isEmpty) return const [];
    final List<DisputeUploadFile> results = [];
    for (final x in picked.take(remainingSlots)) {
      final bytes = await x.readAsBytes();
      if (bytes.isEmpty || bytes.lengthInBytes > _maxImageBytes) continue;
      final name = x.name.trim().isNotEmpty ? x.name.trim() : 'evidence_${results.length + 1}.jpg';
      results.add(DisputeUploadFile(bytes: bytes, fileName: name));
    }
    return results;
  }

  /// Bottom sheet for `POST /api/v1/disputes/{id}/evidence` (note + images + video)
  Future<void> _showSubmitEvidenceBottomSheet(DisputeModel dispute) async {
    final noteController = TextEditingController();
    final List<DisputeUploadFile> selectedImages = [];
    DisputeUploadFile? selectedVideo;
    bool isSubmittingLocal = false;
    String? localError;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surfaceCard,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (sheetCtx) {
        return StatefulBuilder(
          builder: (ctx, setSheetState) {
            return Padding(
              padding: EdgeInsets.fromLTRB(
                18,
                16,
                18,
                MediaQuery.of(ctx).viewInsets.bottom + 20,
              ),
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Center(
                      child: Container(
                        width: 40,
                        height: 4,
                        decoration: BoxDecoration(
                          color: AppColors.borderWarm,
                          borderRadius: DesignTokens.borderRadiusFull,
                        ),
                      ),
                    ),
                    const SizedBox(height: 14),
                    Text(
                      'Nộp thêm chứng cứ giải trình',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 16.5,
                        color: AppColors.pineDeep,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      'Gửi thêm giải trình, hình ảnh hoặc video làm rõ cho Admin izithrift.',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                    const SizedBox(height: 14),
                    TextField(
                      controller: noteController,
                      maxLines: 4,
                      decoration: InputDecoration(
                        labelText: 'Nội dung giải trình',
                        hintText: 'Nhập thông tin làm rõ theo yêu cầu của Admin...',
                        filled: true,
                        fillColor: AppColors.surfaceWarm,
                        border: OutlineInputBorder(
                          borderRadius: DesignTokens.borderRadiusMd,
                          borderSide:
                              const BorderSide(color: AppColors.borderWarm),
                        ),
                      ),
                    ),
                    const SizedBox(height: 14),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton.icon(
                            onPressed: isSubmittingLocal ||
                                    selectedImages.length >= _maxExtraImages
                                ? null
                                : () async {
                                    final files = await _pickImageFiles(
                                      _maxExtraImages - selectedImages.length,
                                    );
                                    if (files.isNotEmpty) {
                                      setSheetState(() {
                                        selectedImages.addAll(files);
                                        localError = null;
                                      });
                                    }
                                  },
                            icon: const Icon(Icons.add_photo_alternate_outlined, size: 18),
                            label: Text('Chọn ảnh (${selectedImages.length}/$_maxExtraImages)'),
                            style: OutlinedButton.styleFrom(
                              foregroundColor: AppColors.pineDeep,
                              side: const BorderSide(color: AppColors.pineDeep),
                              shape: const StadiumBorder(),
                            ),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: OutlinedButton.icon(
                            onPressed: isSubmittingLocal
                                ? null
                                : () async {
                                    final video = await _pickVideoFile();
                                    if (video != null) {
                                      setSheetState(() {
                                        selectedVideo = video;
                                        localError = null;
                                      });
                                    }
                                  },
                            icon: const Icon(Icons.videocam_outlined, size: 18),
                            label: Text(selectedVideo != null ? 'Đổi video' : 'Đính kèm video'),
                            style: OutlinedButton.styleFrom(
                              foregroundColor: AppColors.ctaTerracotta,
                              side: const BorderSide(color: AppColors.ctaTerracotta),
                              shape: const StadiumBorder(),
                            ),
                          ),
                        ),
                      ],
                    ),
                    if (selectedImages.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: selectedImages.asMap().entries.map((entry) {
                          return Stack(
                            children: [
                              ClipRRect(
                                borderRadius: DesignTokens.borderRadiusSm,
                                child: Image.memory(
                                  entry.value.bytes,
                                  width: 62,
                                  height: 62,
                                  fit: BoxFit.cover,
                                ),
                              ),
                              Positioned(
                                top: 2,
                                right: 2,
                                child: InkWell(
                                  onTap: () => setSheetState(
                                    () => selectedImages.removeAt(entry.key),
                                  ),
                                  child: Container(
                                    padding: const EdgeInsets.all(2),
                                    decoration: const BoxDecoration(
                                      color: Colors.black87,
                                      shape: BoxShape.circle,
                                    ),
                                    child: const Icon(
                                      Icons.close,
                                      size: 12,
                                      color: Colors.white,
                                    ),
                                  ),
                                ),
                              ),
                            ],
                          );
                        }).toList(),
                      ),
                    ],
                    if (selectedVideo != null) ...[
                      const SizedBox(height: 10),
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 10,
                          vertical: 8,
                        ),
                        decoration: BoxDecoration(
                          color: AppColors.verifiedLeafBg,
                          borderRadius: DesignTokens.borderRadiusMd,
                          border: Border.all(
                            color: AppColors.verifiedLeaf.withValues(alpha: 0.35),
                          ),
                        ),
                        child: Row(
                          children: [
                            const Icon(
                              Icons.video_file_outlined,
                              color: AppColors.pineDeep,
                              size: 20,
                            ),
                            const SizedBox(width: 8),
                            Expanded(
                              child: Text(
                                '${selectedVideo!.fileName} (${_formatFileSize(selectedVideo!.sizeInBytes)})',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: AppTypography.caption.copyWith(
                                  color: AppColors.pineDeep,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ),
                            IconButton(
                              constraints: const BoxConstraints(),
                              padding: EdgeInsets.zero,
                              icon: const Icon(Icons.close, size: 18),
                              onPressed: () =>
                                  setSheetState(() => selectedVideo = null),
                            ),
                          ],
                        ),
                      ),
                    ],
                    if (localError != null) ...[
                      const SizedBox(height: 10),
                      Text(
                        localError!,
                        style: AppTypography.caption.copyWith(
                          color: AppColors.priceCrimson,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                    const SizedBox(height: 16),
                    SizedBox(
                      width: double.infinity,
                      height: 48,
                      child: ElevatedButton(
                        onPressed: isSubmittingLocal
                            ? null
                            : () async {
                                final note = noteController.text.trim();
                                if (note.isEmpty &&
                                    selectedImages.isEmpty &&
                                    selectedVideo == null) {
                                  setSheetState(() {
                                    localError =
                                        'Vui lòng nhập lời giải trình hoặc chọn ảnh/video chứng cứ.';
                                  });
                                  return;
                                }
                                setSheetState(() {
                                  isSubmittingLocal = true;
                                  localError = null;
                                });
                                final vm = ref.read(disputeViewModelProvider);
                                final updated = await vm.submitAdditionalEvidence(
                                  disputeId: dispute.id,
                                  note: note,
                                  imageFiles: selectedImages,
                                  videoFile: selectedVideo,
                                );
                                if (!ctx.mounted) return;
                                if (updated != null) {
                                  Navigator.of(ctx).pop();
                                  _showSnack('Đã nộp chứng cứ bổ sung thành công!');
                                } else {
                                  setSheetState(() {
                                    isSubmittingLocal = false;
                                    localError = vm.submitErrorMessage ??
                                        'Không thể gửi chứng cứ bổ sung.';
                                  });
                                }
                              },
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.pineDeep,
                          foregroundColor: Colors.white,
                          elevation: 0,
                          shape: const StadiumBorder(),
                        ),
                        child: isSubmittingLocal
                            ? const SizedBox(
                                width: 20,
                                height: 20,
                                child: CircularProgressIndicator(
                                  color: Colors.white,
                                  strokeWidth: 2,
                                ),
                              )
                            : const Text(
                                'Gửi chứng cứ bổ sung',
                                style: TextStyle(fontWeight: FontWeight.w800),
                              ),
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );
    noteController.dispose();
  }

  /// Confirmation dialog for Seller `ACCEPT_RETURN` / `ACCEPT_FULL_REFUND`
  Future<void> _confirmSellerSimpleAction({
    required DisputeModel dispute,
    required String action,
    required String title,
    required String content,
    required String confirmLabel,
    required String successMessage,
    bool isDestructive = false,
  }) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogCtx) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
        ),
        title: Text(
          title,
          style: AppTypography.headingSmall.copyWith(color: AppColors.pineDeep),
        ),
        content: Text(content),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogCtx).pop(false),
            child: const Text('Hủy'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor:
                  isDestructive ? AppColors.priceCrimson : AppColors.pineDeep,
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.of(dialogCtx).pop(true),
            child: Text(confirmLabel),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    final vm = ref.read(disputeViewModelProvider);
    final updated = await vm.sellerRespondReturnApproved(
      disputeId: dispute.id,
      action: action,
    );
    if (!mounted) return;
    if (updated != null) {
      _showSnack(successMessage);
    } else {
      _showSnack(
        vm.submitErrorMessage ?? 'Không thể xử lý yêu cầu.',
        isError: true,
      );
    }
  }

  /// Bottom sheet for Seller `PROPOSE_PARTIAL` (`offer_amount` + `note`)
  Future<void> _showSellerPartialOfferSheet(
    DisputeModel dispute,
    double maxOrderAmount,
  ) async {
    final amountController = TextEditingController();
    final noteController = TextEditingController();
    bool isSubmittingLocal = false;
    String? localError;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surfaceCard,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (sheetCtx) {
        return StatefulBuilder(
          builder: (ctx, setSheetState) {
            return Padding(
              padding: EdgeInsets.fromLTRB(
                18,
                16,
                18,
                MediaQuery.of(ctx).viewInsets.bottom + 20,
              ),
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Center(
                      child: Container(
                        width: 40,
                        height: 4,
                        decoration: BoxDecoration(
                          color: AppColors.borderWarm,
                          borderRadius: DesignTokens.borderRadiusFull,
                        ),
                      ),
                    ),
                    const SizedBox(height: 14),
                    Text(
                      'Đề xuất hoàn tiền một phần',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 16.5,
                        color: _purpleAccent,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      'Người mua giữ lại sản phẩm và nhận khoản tiền hoàn thương lượng (tối đa ${VndFormatter.format(maxOrderAmount)}).',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                    const SizedBox(height: 14),
                    TextField(
                      controller: amountController,
                      keyboardType: TextInputType.number,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                      decoration: InputDecoration(
                        labelText: 'Số tiền đề xuất hoàn (VNĐ)',
                        hintText: 'Ví dụ: 50000',
                        suffixText: 'đ',
                        filled: true,
                        fillColor: AppColors.surfaceWarm,
                        border: OutlineInputBorder(
                          borderRadius: DesignTokens.borderRadiusMd,
                        ),
                      ),
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: noteController,
                      maxLines: 3,
                      decoration: InputDecoration(
                        labelText: 'Lời nhắn gửi Người mua (tùy chọn)',
                        hintText: 'Ví dụ: Shop xin hỗ trợ hoàn một phần để bạn giữ lại sử dụng...',
                        filled: true,
                        fillColor: AppColors.surfaceWarm,
                        border: OutlineInputBorder(
                          borderRadius: DesignTokens.borderRadiusMd,
                        ),
                      ),
                    ),
                    if (localError != null) ...[
                      const SizedBox(height: 10),
                      Text(
                        localError!,
                        style: AppTypography.caption.copyWith(
                          color: AppColors.priceCrimson,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                    const SizedBox(height: 16),
                    SizedBox(
                      width: double.infinity,
                      height: 48,
                      child: ElevatedButton(
                        onPressed: isSubmittingLocal
                            ? null
                            : () async {
                                final parsed =
                                    double.tryParse(amountController.text.trim());
                                if (parsed == null || parsed <= 0) {
                                  setSheetState(() {
                                    localError =
                                        'Vui lòng nhập số tiền hoàn hợp lệ lớn hơn 0đ.';
                                  });
                                  return;
                                }
                                if (maxOrderAmount > 0 &&
                                    parsed > maxOrderAmount) {
                                  setSheetState(() {
                                    localError =
                                        'Số tiền đề xuất không được vượt quá ${VndFormatter.format(maxOrderAmount)}.';
                                  });
                                  return;
                                }
                                setSheetState(() {
                                  isSubmittingLocal = true;
                                  localError = null;
                                });
                                final vm = ref.read(disputeViewModelProvider);
                                final updated =
                                    await vm.sellerRespondReturnApproved(
                                  disputeId: dispute.id,
                                  action: 'PROPOSE_PARTIAL',
                                  offerAmount: parsed,
                                  note: noteController.text.trim(),
                                );
                                if (!ctx.mounted) return;
                                if (updated != null) {
                                  Navigator.of(ctx).pop();
                                  _showSnack(
                                    'Đã gửi đề xuất hoàn ${VndFormatter.format(parsed)} cho Người mua!',
                                  );
                                } else {
                                  setSheetState(() {
                                    isSubmittingLocal = false;
                                    localError = vm.submitErrorMessage ??
                                        'Không thể gửi đề xuất hoàn một phần.';
                                  });
                                }
                              },
                        style: ElevatedButton.styleFrom(
                          backgroundColor: _purpleAccent,
                          foregroundColor: Colors.white,
                          elevation: 0,
                          shape: const StadiumBorder(),
                        ),
                        child: isSubmittingLocal
                            ? const SizedBox(
                                width: 20,
                                height: 20,
                                child: CircularProgressIndicator(
                                  color: Colors.white,
                                  strokeWidth: 2,
                                ),
                              )
                            : const Text(
                                'Gửi đề xuất hoàn một phần',
                                style: TextStyle(fontWeight: FontWeight.w800),
                              ),
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );
    amountController.dispose();
    noteController.dispose();
  }

  /// Confirmation dialog for Buyer `buyer-offer-response` (`accept: true / false`)
  Future<void> _confirmBuyerPartialOfferResponse({
    required DisputeModel dispute,
    required bool accept,
  }) async {
    final offerStr = VndFormatter.format(dispute.sellerOfferAmount ?? 0);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogCtx) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
        ),
        title: Text(
          accept ? 'Chấp nhận hoàn một phần?' : 'Từ chối & Trả hàng hoàn 100%?',
          style: AppTypography.headingSmall.copyWith(color: AppColors.pineDeep),
        ),
        content: Text(
          accept
              ? 'Bạn đồng ý giữ lại sản phẩm và nhận khoản hoàn $offerStr? Phần còn lại sẽ được giải ngân cho Shop và kết thúc khiếu nại.'
              : 'Bạn từ chối đề xuất hoàn một phần và muốn gửi trả hàng về Shop để được hoàn 100% giá trị đơn hàng?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogCtx).pop(false),
            child: const Text('Hủy'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor:
                  accept ? AppColors.verifiedLeaf : AppColors.priceCrimson,
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.of(dialogCtx).pop(true),
            child: Text(accept ? 'Chấp nhận hoàn $offerStr' : 'Từ chối & Trả hàng'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    final vm = ref.read(disputeViewModelProvider);
    final updated = await vm.buyerRespondPartialOffer(
      disputeId: dispute.id,
      accept: accept,
    );
    if (!mounted) return;
    if (updated != null) {
      _showSnack(
        accept
            ? 'Đã chấp nhận hoàn một phần thành công!'
            : 'Đã từ chối đề xuất. Vui lòng gửi trả hàng trong 6 ngày.',
      );
    } else {
      _showSnack(
        vm.submitErrorMessage ?? 'Không thể gửi phản hồi.',
        isError: true,
      );
    }
  }

  /// Dialog for Buyer `buyer-return-shipped` (optional tracking code)
  Future<void> _showBuyerReturnShippedDialog(DisputeModel dispute) async {
    final trackingController = TextEditingController();
    final submitted = await showDialog<bool>(
      context: context,
      builder: (dialogCtx) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
        ),
        title: Text(
          'Xác nhận đã gửi trả hàng',
          style: AppTypography.headingSmall.copyWith(color: AppColors.pineDeep),
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              'Nhập mã vận đơn trả hàng (nếu có). Nếu để trống, hệ thống sẽ tự sinh mã vận đơn trả hàng mẫu.',
              style: TextStyle(fontSize: 13, height: 1.4),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: trackingController,
              decoration: InputDecoration(
                labelText: 'Mã vận đơn trả hàng (tùy chọn)',
                hintText: 'Ví dụ: RET-GHTK-889900',
                filled: true,
                fillColor: AppColors.surfaceWarm,
                border: OutlineInputBorder(
                  borderRadius: DesignTokens.borderRadiusMd,
                ),
              ),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogCtx).pop(false),
            child: const Text('Hủy'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: _blueAccent,
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.of(dialogCtx).pop(true),
            child: const Text('Xác nhận đã gửi'),
          ),
        ],
      ),
    );
    final code = trackingController.text.trim();
    trackingController.dispose();
    if (submitted != true || !mounted) return;

    final vm = ref.read(disputeViewModelProvider);
    final updated = await vm.buyerMarkReturnShipped(
      disputeId: dispute.id,
      returnTrackingCode: code.isEmpty ? null : code,
    );
    if (!mounted) return;
    if (updated != null) {
      _showSnack('Đã xác nhận gửi trả hàng thành công!');
    } else {
      _showSnack(
        vm.submitErrorMessage ?? 'Không thể xác nhận gửi trả hàng.',
        isError: true,
      );
    }
  }

  /// Confirmation dialog for Seller `CONFIRM_OK`
  Future<void> _confirmSellerReturnOk(DisputeModel dispute) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogCtx) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
        ),
        title: Text(
          'Xác nhận đã nhận hàng hoàn nguyên vẹn?',
          style: AppTypography.headingSmall.copyWith(color: AppColors.pineDeep),
        ),
        content: const Text(
          'Sau khi xác nhận hàng hoàn nguyên vẹn, hệ thống sẽ hoàn 100% tiền đơn hàng cho Người mua và hoàn tất khiếu nại.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogCtx).pop(false),
            child: const Text('Hủy'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.verifiedLeaf,
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.of(dialogCtx).pop(true),
            child: const Text('Xác nhận & Hoàn tiền'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    final vm = ref.read(disputeViewModelProvider);
    final updated = await vm.sellerConfirmReturn(
      disputeId: dispute.id,
      action: 'CONFIRM_OK',
    );
    if (!mounted) return;
    if (updated != null) {
      _showSnack('Đã xác nhận nhận hàng hoàn nguyên vẹn!');
    } else {
      _showSnack(
        vm.submitErrorMessage ?? 'Không thể xác nhận hàng hoàn.',
        isError: true,
      );
    }
  }

  /// Bottom sheet for Seller counter-dispute with reason + video:
  /// - `isReturnInspection == true` -> `POST /seller-confirm-return` (`COUNTER_DISPUTE`)
  /// - `isReturnInspection == false` -> `POST /seller-counter-dispute` (within 2 days of `INSTANT_REFUNDED`)
  Future<void> _showSellerCounterVideoSheet({
    required DisputeModel dispute,
    required bool isReturnInspection,
  }) async {
    final reasonController = TextEditingController();
    DisputeUploadFile? selectedVideo;
    bool isSubmittingLocal = false;
    String? localError;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surfaceCard,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (sheetCtx) {
        return StatefulBuilder(
          builder: (ctx, setSheetState) {
            return Padding(
              padding: EdgeInsets.fromLTRB(
                18,
                16,
                18,
                MediaQuery.of(ctx).viewInsets.bottom + 20,
              ),
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Center(
                      child: Container(
                        width: 40,
                        height: 4,
                        decoration: BoxDecoration(
                          color: AppColors.borderWarm,
                          borderRadius: DesignTokens.borderRadiusFull,
                        ),
                      ),
                    ),
                    const SizedBox(height: 14),
                    Text(
                      isReturnInspection
                          ? 'Khiếu nại hàng hoàn (Lỗi / Tráo hàng)'
                          : 'Khiếu nại quyết định hoàn tiền ngay',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 16,
                        color: AppColors.priceCrimson,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      isReturnInspection
                          ? 'Vui lòng mô tả rõ tình trạng bất thường và tải lên video mở kiện hàng hoàn để Admin đối chiếu.'
                          : 'Vui lòng mô tả lý do và tải lên video đóng gói hàng gốc để Admin xem xét bồi hoàn cho Shop.',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.textMuted,
                        height: 1.4,
                      ),
                    ),
                    const SizedBox(height: 14),
                    TextField(
                      controller: reasonController,
                      maxLines: 4,
                      decoration: InputDecoration(
                        labelText: 'Lý do khiếu nại chi tiết',
                        hintText: isReturnInspection
                            ? 'Ví dụ: Kiện hoàn bị tráo sản phẩm khác, mất phụ kiện hoặc hư hỏng...'
                            : 'Ví dụ: Video đóng gói cho thấy sản phẩm hoàn toàn nguyên vẹn đúng mô tả...',
                        filled: true,
                        fillColor: AppColors.surfaceWarm,
                        border: OutlineInputBorder(
                          borderRadius: DesignTokens.borderRadiusMd,
                        ),
                      ),
                    ),
                    const SizedBox(height: 12),
                    SizedBox(
                      width: double.infinity,
                      child: OutlinedButton.icon(
                        onPressed: isSubmittingLocal
                            ? null
                            : () async {
                                final video = await _pickVideoFile();
                                if (video != null) {
                                  setSheetState(() {
                                    selectedVideo = video;
                                    localError = null;
                                  });
                                }
                              },
                        icon: const Icon(Icons.videocam_outlined, size: 19),
                        label: Text(
                          selectedVideo != null
                              ? 'Đổi video (${selectedVideo!.fileName})'
                              : (isReturnInspection
                                  ? 'Tải lên video mở hàng hoàn'
                                  : 'Tải lên video đóng gói gốc'),
                          overflow: TextOverflow.ellipsis,
                        ),
                        style: OutlinedButton.styleFrom(
                          foregroundColor: AppColors.pineDeep,
                          side: const BorderSide(color: AppColors.pineDeep),
                          shape: const StadiumBorder(),
                          padding: const EdgeInsets.symmetric(
                            horizontal: 14,
                            vertical: 12,
                          ),
                        ),
                      ),
                    ),
                    if (selectedVideo != null) ...[
                      const SizedBox(height: 8),
                      Text(
                        'Đã chọn: ${selectedVideo!.fileName} (${_formatFileSize(selectedVideo!.sizeInBytes)})',
                        style: AppTypography.caption.copyWith(
                          color: AppColors.verifiedLeaf,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                    if (localError != null) ...[
                      const SizedBox(height: 10),
                      Text(
                        localError!,
                        style: AppTypography.caption.copyWith(
                          color: AppColors.priceCrimson,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                    const SizedBox(height: 16),
                    SizedBox(
                      width: double.infinity,
                      height: 48,
                      child: ElevatedButton(
                        onPressed: isSubmittingLocal
                            ? null
                            : () async {
                                final reason = reasonController.text.trim();
                                if (reason.length < 10) {
                                  setSheetState(() {
                                    localError =
                                        'Vui lòng nhập lý do chi tiết tối thiểu 10 ký tự.';
                                  });
                                  return;
                                }
                                setSheetState(() {
                                  isSubmittingLocal = true;
                                  localError = null;
                                });
                                final vm = ref.read(disputeViewModelProvider);
                                final DisputeModel? updated = isReturnInspection
                                    ? await vm.sellerConfirmReturn(
                                        disputeId: dispute.id,
                                        action: 'COUNTER_DISPUTE',
                                        reason: reason,
                                        videoFile: selectedVideo,
                                      )
                                    : await vm.sellerSubmitCounterDispute(
                                        disputeId: dispute.id,
                                        reason: reason,
                                        videoFile: selectedVideo,
                                      );
                                if (!ctx.mounted) return;
                                if (updated != null) {
                                  Navigator.of(ctx).pop();
                                  _showSnack(
                                    'Đã gửi khiếu nại ngược lên Admin xem xét!',
                                  );
                                } else {
                                  setSheetState(() {
                                    isSubmittingLocal = false;
                                    localError = vm.submitErrorMessage ??
                                        'Không thể gửi khiếu nại ngược.';
                                  });
                                }
                              },
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.priceCrimson,
                          foregroundColor: Colors.white,
                          elevation: 0,
                          shape: const StadiumBorder(),
                        ),
                        child: isSubmittingLocal
                            ? const SizedBox(
                                width: 20,
                                height: 20,
                                child: CircularProgressIndicator(
                                  color: Colors.white,
                                  strokeWidth: 2,
                                ),
                              )
                            : const Text(
                                'Gửi khiếu nại lên Admin',
                                style: TextStyle(fontWeight: FontWeight.w800),
                              ),
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );
    reasonController.dispose();
  }
}
