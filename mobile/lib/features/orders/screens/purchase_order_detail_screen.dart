import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/services/server_time_service.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/condition_badge.dart';
import '../../../core/widgets/price_breakdown_card.dart';
import '../../../core/widgets/role_identity_widgets.dart';
import '../../../core/widgets/server_countdown_timer.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../../core/widgets/status_pill_badge.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../../cart/viewmodels/cart_view_model.dart';
import '../models/dispute_model.dart';
import '../models/order_model.dart';
import '../utils/inventory_refresh_helper.dart';
import '../utils/order_rebuy_helper.dart';
import '../viewmodels/buyer_order_view_model.dart';
import 'order_cancellation_dialog.dart';
import 'order_review_bottom_sheet.dart';

class PurchaseOrderDetailScreen extends ConsumerStatefulWidget {
  final int orderId;
  final OrderModel? initialOrder;

  const PurchaseOrderDetailScreen({
    super.key,
    required this.orderId,
    this.initialOrder,
  });

  @override
  ConsumerState<PurchaseOrderDetailScreen> createState() =>
      _PurchaseOrderDetailScreenState();
}

class _PurchaseOrderDetailScreenState
    extends ConsumerState<PurchaseOrderDetailScreen> {
  bool _isRebuying = false;
  bool _isConfirmingReceived = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref.read(buyerOrderViewModelProvider).loadOrderDetail(widget.orderId);
    });
  }

  @override
  void didUpdateWidget(covariant PurchaseOrderDetailScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.orderId != widget.orderId) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        ref.read(buyerOrderViewModelProvider).loadOrderDetail(widget.orderId);
      });
    }
  }

  String _formatTimestamp(DateTime dateTime) {
    final local = dateTime.toLocal();
    final day = local.day.toString().padLeft(2, '0');
    final month = local.month.toString().padLeft(2, '0');
    final year = local.year.toString();
    final hour = local.hour.toString().padLeft(2, '0');
    final minute = local.minute.toString().padLeft(2, '0');
    return '$day/$month/$year $hour:$minute';
  }

  Future<void> _handleRebuyOrder(OrderModel order) async {
    if (_isRebuying) return;
    setState(() => _isRebuying = true);
    try {
      await OrderRebuyHelper.rebuyOrder(
        context: context,
        ref: ref,
        order: order,
      );
    } finally {
      if (mounted) {
        setState(() => _isRebuying = false);
      }
    }
  }

  void _invalidateAndRefreshCart() {
    try {
      final container = ProviderScope.containerOf(context, listen: false);
      final cartMounted = container.exists(cartViewModelProvider);
      ref.invalidate(cartViewModelProvider);
      if (cartMounted) {
        unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));
      }
    } catch (_) {
      ref.invalidate(cartViewModelProvider);
    }
  }

  Future<void> _handleCancelOrder(
    OrderModel order,
    BuyerOrderViewModel vm,
  ) async {
    final bool wasPreparing = order.isPreparing;
    final bool wasPaidOrder = order.wasPaidBeforeCancel;
    final bool wasAuctionOrder = order.isAuctionOrder;

    final confirmed = await OrderCancellationDialog.show(
      context,
      order: order,
      onConfirmCancel: (reason) async {
        final updated = await vm.submitCancelOrder(
          order.id,
          reason: reason,
        );
        if (updated == null) {
          throw Exception(
            vm.actionErrorMessage ?? 'Không thể huỷ đơn hàng.',
          );
        }
      },
    );

    if (confirmed != true || !mounted) return;

    if (wasPreparing) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: AppColors.pineDeep,
          duration: const Duration(seconds: 4),
          content: Text(
            'Đã gửi yêu cầu xin huỷ đơn hàng ${order.orderCode}.',
          ),
        ),
      );
      return;
    }

    final cancelResult = vm.lastCancellationResult;
    final bool isAuction =
        wasAuctionOrder ||
        (cancelResult?.order.isAuctionOrder ?? false) ||
        (cancelResult?.auctionReopenedInCart ?? false);
    final bool isRefundInitiated =
        (cancelResult?.refundInitiated ?? false) ||
        wasPaidOrder ||
        (cancelResult?.order.isRefundPending ?? false);

    InventoryRefreshHelper.refreshAll(ref, context);
    if (isAuction) {
      _invalidateAndRefreshCart();
    }

    if (isAuction) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: AppColors.pineDeep,
          duration: const Duration(seconds: 5),
          content: Text(
            'Đơn đấu giá ${order.orderCode} đã được đưa trở lại Giỏ hàng để tiếp tục đếm ngược trong hạn 12 giờ.',
          ),
        ),
      );
    } else if (!isRefundInitiated) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: AppColors.pineDeep,
          duration: const Duration(seconds: 4),
          content: Text(
            'Đã huỷ đơn hàng ${order.orderCode} thành công. Bạn có thể mua lại trong mục Đơn mua của tôi.',
          ),
        ),
      );
    }

    if (isRefundInitiated && mounted) {
      await OrderCancellationDialog.showRefundInitiatedDialog(
        context,
        refundMessage: cancelResult?.refundMessage,
        isAuctionReturnedToCart: isAuction,
      );
    }
  }

  Future<void> _handleConfirmReceived(
    OrderModel order,
    BuyerOrderViewModel vm,
  ) async {
    if (_isConfirmingReceived) return;
    setState(() => _isConfirmingReceived = true);

    OrderModel? completed;
    try {
      completed = await vm.confirmDelivery(order.id);
    } finally {
      if (mounted) {
        setState(() => _isConfirmingReceived = false);
      }
    }

    if (!mounted) return;

    if (completed == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: AppColors.priceCrimson,
          content: Text(
            vm.actionErrorMessage ??
                'Không thể xác nhận đã nhận được hàng. Vui lòng thử lại.',
          ),
        ),
      );
      return;
    }

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        backgroundColor: AppColors.pineDeep,
        content: Text(
          'Đơn hàng #${completed.orderCode} đã chuyển sang trạng thái Hoàn thành!',
        ),
      ),
    );

    await _openShopReviewSheet(completed, vm);
  }

  Future<void> _openShopReviewSheet(
    OrderModel order,
    BuyerOrderViewModel vm,
  ) async {
    final submitted = await OrderReviewBottomSheet.show(
      context,
      order: order,
      onSubmitReview: (rating, comment) async {
        final ok = await vm.submitReview(
          order.id,
          rating: rating,
          comment: comment,
        );
        if (ok) return null;
        return vm.actionErrorMessage ?? 'Không thể gửi đánh giá cho shop.';
      },
    );

    if (submitted == true && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          backgroundColor: AppColors.pineDeep,
          content: Text('Cảm ơn bạn đã gửi đánh giá cho shop!'),
        ),
      );
    }
  }

  Future<void> _openReturnRefundRequest(OrderModel order) async {
    final result = await context.push(
      AppRoutes.openDisputePath(order.id),
      extra: order,
    );
    if (!mounted) return;
    if (result != null) {
      final vm = ref.read(buyerOrderViewModelProvider);
      await vm.loadOrderDetail(order.id);
      unawaited(vm.loadPurchases(refresh: true));
    }
  }

  Future<void> _launchExternalMedia(String url) async {
    final uri = Uri.tryParse(url);
    if (uri == null) return;
    final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!ok && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          backgroundColor: AppColors.priceCrimson,
          content: Text('Không thể mở liên kết tệp đính kèm.'),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(buyerOrderViewModelProvider);
    final int? currentUserId = ref.watch(
      authViewModelProvider.select((auth) => auth.currentUser?.id),
    );
    final OrderModel? order =
        (vm.selectedOrder != null && vm.selectedOrder!.id == widget.orderId)
            ? vm.selectedOrder
            : (widget.initialOrder != null &&
                    widget.initialOrder!.id == widget.orderId
                ? widget.initialOrder
                : null);

    final bool isViewingAsSeller =
        order != null && currentUserId != null && currentUserId == order.sellerId;

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        title: Text(
          isViewingAsSeller ? 'Chi tiết đơn bán' : 'Chi tiết đơn mua',
        ),
        elevation: 0,
      ),
      bottomNavigationBar:
          order != null ? _buildBottomActionBar(order, vm) : null,
      body: SafeArea(
        child: vm.isActionLoading && order == null
            ? const Center(
                child: CircularProgressIndicator(
                  color: AppColors.ctaTerracotta,
                ),
              )
            : order != null
                ? RefreshIndicator(
                    color: AppColors.ctaTerracotta,
                    onRefresh: () => ref
                        .read(buyerOrderViewModelProvider)
                        .loadOrderDetail(widget.orderId),
                    child: _buildOrderBody(
                      order,
                      vm,
                      isSeller: isViewingAsSeller,
                    ),
                  )
                : RetroErrorRetryView(
                    errorMessage: vm.actionErrorMessage ??
                        'Không tìm thấy thông tin đơn hàng.',
                    onRetry: () => ref
                        .read(buyerOrderViewModelProvider)
                        .loadOrderDetail(widget.orderId),
                  ),
      ),
    );
  }

  Widget _buildOrderBody(
    OrderModel order,
    BuyerOrderViewModel vm, {
    required bool isSeller,
  }) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(
        DesignTokens.spaceMd,
        DesignTokens.spaceSm,
        DesignTokens.spaceMd,
        DesignTokens.spaceMd,
      ),
      children: [
        _buildOrderHero(order, isSeller: isSeller),
        const SizedBox(height: DesignTokens.spaceMd),
        if (order.hasDispute) ...[
          _buildBuyerDisputeInfoCard(order),
          const SizedBox(height: DesignTokens.spaceMd),
        ],
        _buildShipmentTimeline(order),
        const SizedBox(height: DesignTokens.spaceMd),
        _buildFourStateMachinesCard(order),
        const SizedBox(height: DesignTokens.spaceMd),
        if (order.cancellationRequested) _buildCancellationAlertBox(order, vm),
        if (order.isDelivered && !order.hasDispute)
          _buildAutoCompleteTimerBox(order),
        _buildAddressSnapshotCard(order),
        const SizedBox(height: DesignTokens.spaceMd),
        _buildItemsSnapshotCard(order),
        const SizedBox(height: DesignTokens.spaceMd),
        PriceBreakdownCard(
          itemSubtotal: order.itemSubtotal,
          shippingFee: order.shippingFee,
          customBuyerProtectionFee: order.buyerProtectionFee,
          showSellerNetAmount: false,
          showEscrowNotice: false,
        ),
        const SizedBox(height: DesignTokens.spaceMd),
        _buildEscrowSecurityCard(order),
        const SizedBox(height: 100),
      ],
    );
  }

  Widget _buildOrderHero(OrderModel order, {required bool isSeller}) {
    final String badgeStatus =
        order.isDisputed ? 'DISPUTED' : order.orderStatus;
    final DateTime? disputeDeadline = order.effectiveDisputeDeadlineAt;
    final bool showCompletedReturnPolicyNote =
        order.isCompleted && !order.hasDispute;
    final String counterpartyName = isSeller
        ? order.buyerName.trim()
        : order.shopName.trim();
    final Color subtleAccentColor =
        isSeller ? Colors.white.withValues(alpha: 0.92) : AppColors.creamBadgeBg;
    final bool showMetaBox = order.createdAt != null ||
        counterpartyName.isNotEmpty ||
        showCompletedReturnPolicyNote;

    return RoleHeaderSpotlightContainer(
      role: isSeller ? UserPerspectiveRole.seller : UserPerspectiveRole.buyer,
      padding: const EdgeInsets.all(DesignTokens.spaceLg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.16),
                  shape: BoxShape.circle,
                  border: Border.all(
                    color: Colors.white.withValues(alpha: 0.3),
                  ),
                ),
                child: Icon(
                  isSeller
                      ? Icons.storefront_rounded
                      : Icons.shopping_bag_rounded,
                  color: Colors.white,
                  size: 22,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    RoleHeaderContextPill(
                      icon: isSeller
                          ? Icons.storefront_rounded
                          : Icons.shopping_bag_outlined,
                      label: isSeller ? 'ĐƠN KHÁCH ĐẶT' : 'ĐƠN BẠN ĐẶT MUA',
                    ),
                    const SizedBox(height: 6),
                    Text(
                      'Mã đơn: ${order.orderCode}',
                      style: AppTypography.headingSmall.copyWith(
                        color: Colors.white,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              StatusPillBadge(status: badgeStatus, isCompact: true),
            ],
          ),
          if (showMetaBox) ...[
            const SizedBox(height: 12),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
              decoration: BoxDecoration(
                color: Colors.white.withValues(alpha: isSeller ? 0.14 : 0.08),
                borderRadius: DesignTokens.borderRadiusMd,
                border: Border.all(
                  color: Colors.white.withValues(alpha: isSeller ? 0.24 : 0.18),
                ),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (order.createdAt != null)
                    Row(
                      children: [
                        Icon(
                          Icons.schedule_rounded,
                          size: 14,
                          color: subtleAccentColor,
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            'Thời gian đặt hàng: ${_formatTimestamp(order.createdAt!)}',
                            style: AppTypography.caption.copyWith(
                              color: Colors.white.withValues(alpha: 0.96),
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ],
                    ),
                  if (counterpartyName.isNotEmpty) ...[
                    if (order.createdAt != null) const SizedBox(height: 5),
                    Row(
                      children: [
                        Icon(
                          isSeller
                              ? Icons.person_outline_rounded
                              : Icons.storefront_outlined,
                          size: 14,
                          color: subtleAccentColor,
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            isSeller
                                ? 'Khách hàng: $counterpartyName'
                                : 'Mua từ shop: $counterpartyName',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppTypography.caption.copyWith(
                              color: Colors.white.withValues(alpha: 0.96),
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                  if (showCompletedReturnPolicyNote) ...[
                    if (order.createdAt != null || counterpartyName.isNotEmpty)
                      const SizedBox(height: 5),
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Icon(
                          order.canDispute
                              ? Icons.verified_user_outlined
                              : Icons.info_outline_rounded,
                          size: 14,
                          color: subtleAccentColor,
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            order.canDispute && disputeDeadline != null
                                ? 'Hỗ trợ Trả hàng / Hoàn tiền đến hết ${_formatTimestamp(disputeDeadline)}'
                                : 'Đã quá hạn 15 ngày Trả hàng / Hoàn tiền',
                            style: AppTypography.caption.copyWith(
                              color: subtleAccentColor,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildBuyerDisputeInfoCard(OrderModel order) {
    final DisputeModel? dispute = order.dispute;
    final String statusCode = dispute?.status ?? order.disputeStatus;
    final String? videoUrl = dispute?.normalizedVideoUrl;
    final List<String> photoUrls = dispute?.evidenceImageUrls ?? const [];
    final int? targetDisputeId = dispute?.id ?? order.activeDisputeId;

    final bool needsBuyerAction = dispute != null &&
        (dispute.needsEvidenceFromRole(isBuyer: true, isSeller: false) ||
            dispute.isPartialOffered ||
            dispute.isWaitingForReturn);

    String? buyerActionBanner;
    if (dispute != null) {
      if (dispute.needsEvidenceFromRole(isBuyer: true, isSeller: false)) {
        buyerActionBanner =
            'Admin yêu cầu bạn bổ sung thêm chứng cứ giải trình. Vui lòng mở hồ sơ để nộp ngay.';
      } else if (dispute.isPartialOffered) {
        final offerText = dispute.sellerOfferAmount != null
            ? VndFormatter.format(dispute.sellerOfferAmount!)
            : '';
        buyerActionBanner =
            'Người bán đề xuất hoàn một phần${offerText.isNotEmpty ? ' ($offerText)' : ''}. Vui lòng mở hồ sơ để chấp nhận hoặc từ chối.';
      } else if (dispute.isWaitingForReturn) {
        buyerActionBanner =
            'Đã chuyển sang bước trả hàng. Vui lòng gửi trả hàng và xác nhận trên hồ sơ khiếu nại.';
      }
    }

    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: needsBuyerAction ? const Color(0xFFFFF8EE) : AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: needsBuyerAction
              ? const Color(0xFFE68A00)
              : AppColors.priceCrimsonBorder,
          width: needsBuyerAction ? 1.5 : 1.3,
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
                  color: needsBuyerAction
                      ? const Color(0xFFFFF3E0)
                      : AppColors.priceCrimsonSoft,
                  shape: BoxShape.circle,
                  border: Border.all(
                    color: needsBuyerAction
                        ? const Color(0xFFFFCC80)
                        : AppColors.priceCrimsonBorder,
                  ),
                ),
                child: Icon(
                  Icons.assignment_return_outlined,
                  color: needsBuyerAction
                      ? const Color(0xFFC25E00)
                      : AppColors.priceCrimson,
                  size: 18,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      needsBuyerAction
                          ? 'Khiếu nại cần bạn phản hồi'
                          : 'Thông tin khiếu nại của bạn',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 15,
                        color: needsBuyerAction
                            ? const Color(0xFFC25E00)
                            : AppColors.priceCrimson,
                      ),
                    ),
                    if (dispute != null) ...[
                      const SizedBox(height: 2),
                      Text(
                        'Mã hồ sơ: ${dispute.disputeCode}'
                        '${dispute.createdAt != null ? ' • ${_formatTimestamp(dispute.createdAt!)}' : ''}',
                        style: AppTypography.caption.copyWith(
                          color: AppColors.textMuted,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              const SizedBox(width: 8),
              StatusPillBadge(status: statusCode, isCompact: true),
            ],
          ),
          if (buyerActionBanner != null) ...[
            const SizedBox(height: 10),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
              decoration: BoxDecoration(
                color: const Color(0xFFFFF3E0),
                borderRadius: DesignTokens.borderRadiusMd,
                border: Border.all(color: const Color(0xFFFFCC80)),
              ),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(
                    Icons.notifications_active_outlined,
                    size: 16,
                    color: Color(0xFFC25E00),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      buyerActionBanner,
                      style: AppTypography.bodySmall.copyWith(
                        fontSize: 12,
                        fontWeight: FontWeight.w700,
                        color: const Color(0xFF8A4200),
                        height: 1.4,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],
          const SizedBox(height: 12),
          const Divider(height: 1, color: AppColors.borderSubtle),
          const SizedBox(height: 12),
          if (dispute != null) ...[
            _disputeDetailField('Lý do khiếu nại', dispute.reasonCategoryLabel),
            const SizedBox(height: 10),
            _disputeDetailField('Mô tả chi tiết', dispute.description),
            if (dispute.returnTrackingCode != null &&
                dispute.returnTrackingCode!.trim().isNotEmpty) ...[
              const SizedBox(height: 10),
              _disputeDetailField(
                'Mã vận đơn trả hàng',
                dispute.returnTrackingCode!.trim(),
              ),
            ],
            if (videoUrl != null && videoUrl.isNotEmpty) ...[
              const SizedBox(height: 12),
              Text(
                'Video mở hàng đã gửi',
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                  fontWeight: FontWeight.w700,
                ),
              ),
              const SizedBox(height: 6),
              InkWell(
                borderRadius: DesignTokens.borderRadiusMd,
                onTap: () => _launchExternalMedia(videoUrl),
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
                              'Video mở hàng (unbox)',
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
            if (photoUrls.isNotEmpty) ...[
              const SizedBox(height: 12),
              Text(
                'Ảnh chụp bằng chứng đính kèm (${photoUrls.length})',
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                  fontWeight: FontWeight.w700,
                ),
              ),
              const SizedBox(height: 6),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: photoUrls.map((photoUrl) {
                  return InkWell(
                    borderRadius: DesignTokens.borderRadiusMd,
                    onTap: () => _launchExternalMedia(photoUrl),
                    child: ClipRRect(
                      borderRadius: DesignTokens.borderRadiusMd,
                      child: Container(
                        width: 66,
                        height: 66,
                        decoration: BoxDecoration(
                          color: AppColors.surfaceWarm,
                          border: Border.all(color: AppColors.borderWarm),
                          borderRadius: DesignTokens.borderRadiusMd,
                        ),
                        child: CachedNetworkImage(
                          imageUrl: photoUrl,
                          fit: BoxFit.cover,
                          errorWidget: (_, _, _) => const Center(
                            child: Icon(
                              Icons.image_outlined,
                              size: 22,
                              color: AppColors.textMuted,
                            ),
                          ),
                        ),
                      ),
                    ),
                  );
                }).toList(),
              ),
            ],
            if (dispute.adminResolutionNote != null &&
                dispute.adminResolutionNote!.trim().isNotEmpty) ...[
              const SizedBox(height: 12),
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: AppColors.creamBadgeSoft,
                  borderRadius: DesignTokens.borderRadiusMd,
                  border: Border.all(color: AppColors.creamBadgeBorder),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Phản hồi từ Quản trị viên',
                      style: AppTypography.caption.copyWith(
                        fontWeight: FontWeight.w800,
                        color: AppColors.creamBadgeText,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      dispute.adminResolutionNote!,
                      style: AppTypography.bodySmall.copyWith(
                        color: AppColors.textCharcoal,
                        height: 1.4,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ] else ...[
            Text(
              'Yêu cầu Trả hàng / Hoàn tiền của bạn đã được tiếp nhận và đang được đội ngũ hỗ trợ xem xét.',
              style: AppTypography.bodySmall.copyWith(
                color: AppColors.textCharcoal,
                height: 1.45,
              ),
            ),
          ],
          if (targetDisputeId != null && targetDisputeId > 0) ...[
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton.icon(
                onPressed: () async {
                  await context.push(
                    AppRoutes.disputeDetailPath(targetDisputeId),
                    extra: dispute,
                  );
                  if (!mounted) return;
                  await ref
                      .read(buyerOrderViewModelProvider)
                      .loadOrderDetail(widget.orderId);
                },
                icon: const Icon(Icons.open_in_new_rounded, size: 16),
                label: Text(
                  needsBuyerAction
                      ? 'Mở hồ sơ khiếu nại & Xử lý ngay'
                      : 'Xem hồ sơ đối chất chi tiết',
                  style: const TextStyle(
                    fontWeight: FontWeight.w700,
                    fontSize: 13,
                  ),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: needsBuyerAction
                      ? const Color(0xFFC25E00)
                      : AppColors.pineDeep,
                  foregroundColor: Colors.white,
                  elevation: 0,
                  shape: const StadiumBorder(),
                  padding: const EdgeInsets.symmetric(vertical: 11),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _disputeDetailField(String label, String value) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: AppTypography.caption.copyWith(
            color: AppColors.textMuted,
            fontWeight: FontWeight.w700,
          ),
        ),
        const SizedBox(height: 3),
        Text(
          value,
          style: AppTypography.bodySmall.copyWith(
            color: AppColors.textCharcoal,
            fontWeight: FontWeight.w600,
            height: 1.45,
          ),
        ),
      ],
    );
  }

  Widget _buildShipmentTimeline(OrderModel order) {
    final shipment = order.shipment;
    final events = order.trackingEvents.isNotEmpty
        ? order.trackingEvents
        : ((shipment != null && shipment.timelineEvents.isNotEmpty)
              ? shipment.timelineEvents
              : order.buildFullLifecycleTimeline());

    return _sectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _sectionHeader(
            icon: Icons.route_outlined,
            title: 'Hành trình đơn hàng',
            subtitle: 'Cập nhật trạng thái & mốc thời gian',
          ),
          if (shipment != null) ...[
            const SizedBox(height: 12),
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: AppColors.surfaceSection,
                borderRadius: DesignTokens.borderRadiusMd,
                border: Border.all(color: AppColors.borderSubtle),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (shipment.carrierName.isNotEmpty)
                    _infoLine(
                      Icons.local_shipping_outlined,
                      'Đơn vị vận chuyển',
                      shipment.carrierName,
                    ),
                  if (shipment.trackingCode.isNotEmpty) ...[
                    const SizedBox(height: 8),
                    _infoLine(
                      Icons.qr_code_2_rounded,
                      'Mã vận đơn',
                      shipment.trackingCode,
                    ),
                  ],
                ],
              ),
            ),
          ],
          if (events.isNotEmpty) ...[
            const SizedBox(height: 16),
            ...List.generate(events.length, (index) {
              final event = events[index];
              final isLast = index == events.length - 1;

              return _timelineEvent(
                title: event.title,
                description: event.description,
                timestamp: event.timestamp,
                completed: event.isCompleted,
                isLast: isLast,
              );
            }),
          ] else ...[
            const SizedBox(height: 12),
            const Text(
              'Thông tin hành trình sẽ được cập nhật khi đơn hàng có tiến trình vận chuyển.',
              style: TextStyle(fontSize: 12, color: AppColors.textMuted),
            ),
          ],
        ],
      ),
    );
  }

  Widget _timelineEvent({
    required String title,
    required String description,
    DateTime? timestamp,
    required bool completed,
    required bool isLast,
  }) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 28,
          child: Column(
            children: [
              Icon(
                completed
                    ? Icons.check_circle_rounded
                    : Icons.radio_button_unchecked_rounded,
                color: completed ? AppColors.verifiedLeaf : AppColors.textMuted,
                size: 20,
              ),
              if (!isLast)
                Container(
                  width: 2,
                  height: 44,
                  margin: const EdgeInsets.symmetric(vertical: 3),
                  color: completed
                      ? AppColors.verifiedLeaf.withValues(alpha: 0.35)
                      : AppColors.borderWarm,
                ),
            ],
          ),
        ),
        Expanded(
          child: Padding(
            padding: const EdgeInsets.only(bottom: 14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: completed ? FontWeight.w700 : FontWeight.w500,
                    color:
                        completed ? AppColors.textCharcoal : AppColors.textMuted,
                  ),
                ),
                if (description.isNotEmpty) ...[
                  const SizedBox(height: 3),
                  Text(
                    description,
                    style: AppTypography.caption.copyWith(
                      color: AppColors.textMuted,
                    ),
                  ),
                ],
                if (timestamp != null) ...[
                  const SizedBox(height: 3),
                  Text(
                    _formatTimestamp(timestamp),
                    style: const TextStyle(
                      fontSize: 11,
                      color: AppColors.ctaTerracotta,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildFourStateMachinesCard(OrderModel order) {
    return _sectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _sectionHeader(
            icon: Icons.fact_check_outlined,
            title: 'Trạng thái giao dịch',
            subtitle: 'Theo dõi từng trạng thái riêng biệt',
          ),
          const SizedBox(height: 14),
          _buildStateRow('Trạng thái đơn hàng', order.orderStatus),
          const SizedBox(height: 8),
          _buildStateRow('Trạng thái thanh toán', order.paymentStatus),
          const SizedBox(height: 8),
          _buildStateRow('Tạm giữ tiền an toàn', order.escrowStatus),
          const SizedBox(height: 8),
          _buildStateRow('Trạng thái khiếu nại', order.disputeStatus),
        ],
      ),
    );
  }

  Widget _buildStateRow(String label, String status) {
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 9, horizontal: 12),
      decoration: BoxDecoration(
        color: AppColors.surfaceSection,
        borderRadius: DesignTokens.borderRadiusMd,
        border: Border.all(color: AppColors.borderSubtle),
      ),
      child: Row(
        children: [
          Expanded(
            child: Text(
              label,
              style: const TextStyle(
                fontSize: 12.5,
                color: AppColors.textMuted,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          StatusPillBadge(status: status, isCompact: true),
        ],
      ),
    );
  }

  Widget _buildCancellationAlertBox(OrderModel order, BuyerOrderViewModel vm) {
    return Container(
      margin: const EdgeInsets.only(bottom: DesignTokens.spaceMd),
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.creamBadgeSoft,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.creamBadgeBorder),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            children: [
              Icon(
                Icons.hourglass_top_rounded,
                color: AppColors.creamBadgeText,
                size: 20,
              ),
              SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Yêu cầu xin hủy đơn đang chờ duyệt (DEC-06)',
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    fontSize: 13,
                    color: AppColors.creamBadgeText,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            'Lý do: ${order.cancellationRequestReason ?? order.cancelReason ?? "Chờ tiệm phản hồi"}',
            style:
                const TextStyle(fontSize: 12, color: AppColors.creamBadgeText),
          ),
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            child: OutlinedButton(
              style: OutlinedButton.styleFrom(
                foregroundColor: AppColors.creamBadgeText,
                side: const BorderSide(color: AppColors.creamBadgeText),
              ),
              onPressed: vm.isActionLoading
                  ? null
                  : () async {
                      await vm.withdrawCancel(order.id);
                      if (mounted) {
                        ScaffoldMessenger.of(context).showSnackBar(
                          const SnackBar(
                            content: Text(
                              'Đã rút lại yêu cầu xin hủy đơn thành công!',
                            ),
                          ),
                        );
                      }
                    },
              child: const Text('Rút lại yêu cầu xin hủy'),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildAutoCompleteTimerBox(OrderModel order) {
    return Container(
      margin: const EdgeInsets.only(bottom: DesignTokens.spaceMd),
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.verifiedLeafBg,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: AppColors.verifiedLeaf.withValues(alpha: 0.3),
        ),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(
            Icons.timer_outlined,
            color: AppColors.pineDeep,
            size: 22,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Đơn hàng đã được giao đến bạn',
                  style: TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w800,
                    color: AppColors.pineDeep,
                  ),
                ),
                const SizedBox(height: 4),
                const Text(
                  'Vui lòng quay video mở hàng để đảm bảo quyền lợi khi cần khiếu nại Trả hàng / Hoàn tiền.',
                  style: TextStyle(
                    fontSize: 12,
                    color: AppColors.pineBanner,
                    height: 1.35,
                  ),
                ),
                if (order.autoCompleteAt != null) ...[
                  const SizedBox(height: 8),
                  ServerCountdownTimer(
                    endsAt: order.autoCompleteAt!,
                    customClock: () => ServerTimeService.instance.now(),
                    onExpired: () => ref
                        .read(buyerOrderViewModelProvider)
                        .loadOrderDetail(order.id),
                  ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildAddressSnapshotCard(OrderModel order) {
    return _sectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _sectionHeader(
            icon: Icons.location_on_outlined,
            title: 'Địa chỉ nhận hàng',
            subtitle: 'Thông tin tại thời điểm đặt đơn',
          ),
          const SizedBox(height: 12),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: AppColors.surfaceSection,
              borderRadius: DesignTokens.borderRadiusMd,
              border: Border.all(color: AppColors.borderSubtle),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${order.recipientName} • ${order.recipientPhone}',
                  style: const TextStyle(
                    fontWeight: FontWeight.w700,
                    fontSize: 13.5,
                    color: AppColors.textCharcoal,
                  ),
                ),
                const SizedBox(height: 8),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Icon(
                      Icons.place_outlined,
                      size: 17,
                      color: AppColors.ctaTerracotta,
                    ),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        order.fullAddress,
                        style: AppTypography.bodySmall.copyWith(
                          color: AppColors.textMuted,
                        ),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildOrderItemImage(String? rawImageUrl) {
    const Widget placeholder = ColoredBox(
      color: AppColors.surfaceWarm,
      child: Center(
        child: Icon(
          Icons.image_not_supported_outlined,
          color: AppColors.textMuted,
          size: 28,
        ),
      ),
    );

    final normalized = ProductImageResolver.normalizeImageUrl(rawImageUrl);
    if (normalized == null ||
        ProductImageResolver.isGenericOrBrokenUrl(normalized)) {
      return placeholder;
    }

    if (ProductImageResolver.isLocalAsset(normalized)) {
      return Image.asset(
        normalized,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => placeholder,
      );
    }

    return CachedNetworkImage(
      imageUrl: normalized,
      fit: BoxFit.cover,
      placeholder: (_, _) => const ColoredBox(
        color: AppColors.surfaceWarm,
        child: Center(
          child: SizedBox(
            width: 18,
            height: 18,
            child: CircularProgressIndicator(
              strokeWidth: 2,
              color: AppColors.ctaTerracotta,
            ),
          ),
        ),
      ),
      errorWidget: (_, _, _) => placeholder,
    );
  }

  Widget _buildItemsSnapshotCard(OrderModel order) {
    return _sectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _sectionHeader(
            icon: Icons.storefront_outlined,
            title: order.shopName,
            subtitle: 'Thông tin sản phẩm đã mua',
          ),
          const SizedBox(height: 12),
          const Divider(height: 1, color: AppColors.borderSubtle),
          const SizedBox(height: 6),
          ...order.items.map((item) {
            return Padding(
              padding: const EdgeInsets.symmetric(vertical: 10),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  ClipRRect(
                    borderRadius: DesignTokens.borderRadiusMd,
                    child: SizedBox(
                      width: 82,
                      height: 98,
                      child: _buildOrderItemImage(item.primaryImageUrl),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          item.productTitle,
                          style: const TextStyle(
                            fontSize: 13.5,
                            fontWeight: FontWeight.w700,
                            color: AppColors.textCharcoal,
                          ),
                        ),
                        const SizedBox(height: 6),
                        ConditionBadge(
                          condition: item.condition,
                          isCompact: true,
                        ),
                        const SizedBox(height: 8),
                        Text(
                          '${VndFormatter.format(item.unitPrice)} × ${item.quantity}',
                          style: AppTypography.bodySmall.copyWith(
                            color: AppColors.priceCrimson,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        if (item.defectInfo != null &&
                            item.defectInfo!.isNotEmpty) ...[
                          const SizedBox(height: 6),
                          Container(
                            padding: const EdgeInsets.all(8),
                            decoration: BoxDecoration(
                              color: AppColors.creamBadgeSoft,
                              borderRadius: DesignTokens.borderRadiusSm,
                              border:
                                  Border.all(color: AppColors.creamBadgeBorder),
                            ),
                            child: Text(
                              'Tình trạng sản phẩm: ${item.defectInfo}',
                              style: const TextStyle(
                                fontSize: 11,
                                color: AppColors.creamBadgeText,
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ],
              ),
            );
          }),
        ],
      ),
    );
  }

  Widget _buildEscrowSecurityCard(OrderModel order) {
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.verifiedLeafBg,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: AppColors.verifiedLeaf.withValues(alpha: 0.3),
        ),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            padding: const EdgeInsets.all(8),
            decoration: const BoxDecoration(
              color: AppColors.surfaceCard,
              shape: BoxShape.circle,
            ),
            child: const Icon(
              Icons.shield_outlined,
              color: AppColors.verifiedLeaf,
              size: 20,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'izithrift Đảm Bảo',
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    color: AppColors.pineDeep,
                    fontSize: 13.5,
                  ),
                ),
                const SizedBox(height: 5),
                Text(
                  'Tiền hàng của bạn được tạm giữ an toàn qua izithrift Đảm Bảo và chỉ được giải ngân cho Người bán sau khi đơn hàng hoàn thành và không có khiếu nại.',
                  style: AppTypography.caption.copyWith(
                    color: AppColors.pineBanner,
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

  Widget _buildBottomActionBar(OrderModel order, BuyerOrderViewModel vm) {
    final bool canRequestReturnOrDispute = order.canBuyerOpenDispute;
    final bool isCompletedReturnExpired =
        order.isCompleted && !order.hasDispute && !order.canDispute;
    final bool showReturnExpiredNote = isCompletedReturnExpired;
    final bool showRebuyButton = order.isCancelled || isCompletedReturnExpired;

    final List<Widget> wrapActions = [
      if (order.canBuyerCancelImmediately || order.canBuyerRequestCancel)
        OutlinedButton(
          key: const Key('btn_cancel_order_cta'),
          style: OutlinedButton.styleFrom(
            foregroundColor: AppColors.priceCrimson,
            side: const BorderSide(color: AppColors.priceCrimson),
            shape: const StadiumBorder(),
          ),
          onPressed: () => _handleCancelOrder(order, vm),
          child: Text(
            order.isPreparing ? 'Xin hủy đơn' : 'Hủy đơn hàng',
          ),
        ),
      if (canRequestReturnOrDispute)
        OutlinedButton(
          key: const Key('btn_open_dispute_cta'),
          style: OutlinedButton.styleFrom(
            foregroundColor: AppColors.textCharcoal,
            backgroundColor: AppColors.surfaceWarm,
            side: const BorderSide(
              color: AppColors.borderWarm,
              width: 1.2,
            ),
            shape: const StadiumBorder(),
            padding: const EdgeInsets.symmetric(
              horizontal: 16,
              vertical: 11,
            ),
          ),
          onPressed: () => _openReturnRefundRequest(order),
          child: const Text(
            'Trả hàng / Hoàn tiền',
            style: TextStyle(fontWeight: FontWeight.w700),
          ),
        ),
      if (order.activeDisputeId != null)
        ElevatedButton.icon(
          icon: const Icon(Icons.gavel_rounded, size: 16),
          label: const Text('Xem hồ sơ khiếu nại'),
          style: ElevatedButton.styleFrom(
            backgroundColor: AppColors.priceCrimson,
            foregroundColor: AppColors.textLight,
            elevation: 0,
            shape: const StadiumBorder(),
          ),
          onPressed: () => context.push(
            AppRoutes.disputeDetailPath(order.activeDisputeId!),
            extra: order.dispute,
          ),
        ),
      if (order.isCompleted &&
          order.canDispute &&
          order.canReview &&
          !order.hasDispute)
        ElevatedButton.icon(
          key: const Key('btn_review_order_cta'),
          icon: const Icon(Icons.star_rounded, size: 18),
          label: const Text(
            'Đánh giá Shop',
            style: TextStyle(fontWeight: FontWeight.bold),
          ),
          style: ElevatedButton.styleFrom(
            backgroundColor: AppColors.ctaTerracotta,
            foregroundColor: AppColors.textLight,
            elevation: 0,
            shape: const StadiumBorder(),
            padding: const EdgeInsets.symmetric(
              horizontal: 18,
              vertical: 11,
            ),
          ),
          onPressed: () => _openShopReviewSheet(order, vm),
        ),
      if (order.isPendingPayment)
        ElevatedButton.icon(
          icon: const Icon(Icons.qr_code_rounded, size: 18),
          label: const Text(
            'Thanh toán QR ngay',
            style: TextStyle(fontWeight: FontWeight.bold),
          ),
          style: ElevatedButton.styleFrom(
            backgroundColor: AppColors.ctaTerracotta,
            foregroundColor: AppColors.textLight,
            shape: const StadiumBorder(),
          ),
          onPressed: () {
            context
                .push(
                  AppRoutes.paymentQrPath(
                    order.paymentId ?? order.id,
                  ),
                )
                .then((_) {
                  if (mounted) {
                    ref
                        .read(buyerOrderViewModelProvider)
                        .loadOrderDetail(widget.orderId);
                  }
                });
          },
        ),
      if (showRebuyButton)
        ElevatedButton.icon(
          key: const Key('btn_rebuy_order_detail'),
          icon: _isRebuying
              ? const SizedBox(
                  width: 16,
                  height: 16,
                  child: CircularProgressIndicator(
                    strokeWidth: 2,
                    color: Colors.white,
                  ),
                )
              : const Icon(Icons.replay_rounded, size: 18),
          label: Text(
            _isRebuying ? 'Đang xử lý...' : 'Mua lại',
            style: const TextStyle(fontWeight: FontWeight.bold),
          ),
          style: ElevatedButton.styleFrom(
            backgroundColor: AppColors.ctaTerracotta,
            foregroundColor: AppColors.textLight,
            shape: const StadiumBorder(),
            padding: const EdgeInsets.symmetric(
              horizontal: 18,
              vertical: 11,
            ),
          ),
          onPressed: _isRebuying ? null : () => _handleRebuyOrder(order),
        ),
    ];

    if (!showReturnExpiredNote &&
        !order.canBuyerConfirmDelivery &&
        wrapActions.isEmpty) {
      return const SizedBox.shrink();
    }

    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: DesignTokens.spaceMd,
        vertical: 12,
      ),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        border: const Border(top: BorderSide(color: AppColors.borderWarm)),
        boxShadow: DesignTokens.bottomNavElevation,
      ),
      child: SafeArea(
        top: false,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (showReturnExpiredNote)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Icon(
                      Icons.info_outline_rounded,
                      size: 14,
                      color: AppColors.textMuted,
                    ),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        'Đã quá hạn 15 ngày Trả hàng / Hoàn tiền',
                        style: AppTypography.caption.copyWith(
                          color: AppColors.textMuted,
                          fontStyle: FontStyle.italic,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            if (order.canBuyerConfirmDelivery) ...[
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(
                    Icons.videocam_outlined,
                    size: 15,
                    color: AppColors.pineDeep,
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      'Vui lòng quay video mở hàng để đảm bảo quyền lợi khi cần khiếu nại Trả hàng / Hoàn tiền.',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.pineDeep,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              ElevatedButton.icon(
                key: const Key('btn_confirm_delivery_release_escrow'),
                icon: _isConfirmingReceived
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: Colors.white,
                        ),
                      )
                    : const Icon(Icons.check_circle_outline_rounded, size: 19),
                label: Text(
                  _isConfirmingReceived
                      ? 'Đang xác nhận...'
                      : 'Xác nhận đã nhận được hàng',
                  style: const TextStyle(
                    fontWeight: FontWeight.bold,
                    fontSize: 14,
                  ),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.pineDeep,
                  foregroundColor: AppColors.textLight,
                  elevation: 0,
                  shape: const StadiumBorder(),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 18,
                    vertical: 13,
                  ),
                ),
                onPressed: (_isConfirmingReceived || vm.isActionLoading)
                    ? null
                    : () => _handleConfirmReceived(order, vm),
              ),
            ],
            if (wrapActions.isNotEmpty)
              Wrap(
                alignment: WrapAlignment.end,
                crossAxisAlignment: WrapCrossAlignment.center,
                spacing: 8,
                runSpacing: 8,
                children: wrapActions,
              ),
          ],
        ),
      ),
    );
  }

  Widget _sectionCard({required Widget child}) {
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: child,
    );
  }

  Widget _sectionHeader({
    required IconData icon,
    required String title,
    String? subtitle,
  }) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Container(
          width: 36,
          height: 36,
          decoration: BoxDecoration(
            color: AppColors.creamBadgeSoft,
            shape: BoxShape.circle,
            border: Border.all(color: AppColors.creamBadgeBorder),
          ),
          child: Icon(icon, color: AppColors.pineDeep, size: 18),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                style: AppTypography.headingSmall.copyWith(
                  fontSize: 15,
                  color: AppColors.pineDeep,
                ),
              ),
              if (subtitle != null) ...[
                const SizedBox(height: 2),
                Text(
                  subtitle,
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textMuted,
                  ),
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }

  Widget _infoLine(IconData icon, String label, String value) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 16, color: AppColors.pineDeep),
        const SizedBox(width: 8),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                label,
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                value,
                style: const TextStyle(
                  fontSize: 12.5,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}
