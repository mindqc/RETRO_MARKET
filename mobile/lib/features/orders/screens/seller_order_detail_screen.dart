import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:go_router/go_router.dart';
import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/condition_badge.dart';
import '../../../core/widgets/role_identity_widgets.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../../core/widgets/status_pill_badge.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../models/dispute_model.dart';
import '../models/order_model.dart';
import '../viewmodels/seller_order_view_model.dart';

/// M-SL-06: Seller Order Detail Screen managing cancellation responses (DEC-06),
/// 100% seller net revenue reconciliation (DEC-04), and shipping pipeline triggers.
class SellerOrderDetailScreen extends ConsumerStatefulWidget {
  final int orderId;
  final OrderModel? initialOrder;

  const SellerOrderDetailScreen({
    super.key,
    required this.orderId,
    this.initialOrder,
  });

  @override
  ConsumerState<SellerOrderDetailScreen> createState() =>
      _SellerOrderDetailScreenState();
}

class _SellerOrderDetailScreenState
    extends ConsumerState<SellerOrderDetailScreen> {
  static const Color _fastForwardColor = Color(0xFFF45D22);

  String? _fastForwardProgressLabel;
  bool _isDisposed = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref.read(sellerOrderViewModelProvider).loadOrderDetail(widget.orderId);
    });
  }

  @override
  void dispose() {
    _isDisposed = true;
    super.dispose();
  }

  String _progressLabelForStep(int step) {
    if (step <= 1) return 'Đang luân chuyển kho...';
    if (step == 2) return 'Đang tới bưu cục phát...';
    if (step == 3) return 'Shipper đang giao hàng...';
    return 'Đang xác nhận đã giao...';
  }

  Future<void> _runFastForwardDelivery(
    OrderModel order,
    SellerOrderViewModel vm,
  ) async {
    if (_fastForwardProgressLabel != null) return;

    OrderModel current = order;
    if (mounted) {
      setState(() {
        _fastForwardProgressLabel = _progressLabelForStep(current.trackingStep);
      });
    }

    bool delivered = false;
    String? errorMessage;

    try {
      int guard = 0;
      while (!_isDisposed && mounted && guard < 6) {
        guard++;
        final updated = await vm.advanceTrackingStep(order.id);
        if (_isDisposed || !mounted) return;

        if (updated == null) {
          errorMessage = vm.actionErrorMessage ??
              'Không thể cập nhật tiến độ giao hàng.';
          break;
        }

        current = updated;
        if (current.isDelivered || current.trackingStep >= 5) {
          delivered = true;
          break;
        }

        setState(() {
          _fastForwardProgressLabel =
              _progressLabelForStep(current.trackingStep);
        });

        await Future<void>.delayed(const Duration(seconds: 3));
      }
    } finally {
      if (!_isDisposed && mounted) {
        setState(() {
          _fastForwardProgressLabel = null;
        });
      }
    }

    if (_isDisposed || !mounted) return;

    if (delivered) {
      await vm.loadOrderDetail(order.id);
      if (_isDisposed || !mounted) return;
      await vm.loadSellerOrders(refresh: true);
      if (_isDisposed || !mounted) return;
      final messenger = ScaffoldMessenger.of(context);
      messenger.hideCurrentSnackBar();
      messenger.showSnackBar(
        const SnackBar(
          content: Text('Đơn hàng đã giao thành công!'),
          showCloseIcon: true,
          closeIconColor: Colors.white,
          duration: Duration(seconds: 3),
        ),
      );
    } else if (errorMessage != null) {
      final messenger = ScaffoldMessenger.of(context);
      messenger.hideCurrentSnackBar();
      messenger.showSnackBar(
        SnackBar(
          content: Text(errorMessage),
          showCloseIcon: true,
          closeIconColor: Colors.white,
          duration: const Duration(seconds: 3),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerOrderViewModelProvider);
    final int? currentUserId = ref.watch(
      authViewModelProvider.select((auth) => auth.currentUser?.id),
    );
    final order = vm.selectedOrder ?? widget.initialOrder;
    final bool isViewingAsBuyer =
        order != null && currentUserId != null && currentUserId == order.buyerId && currentUserId != order.sellerId;

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        title: Text(
          isViewingAsBuyer ? 'Chi tiết đơn mua' : 'Chi tiết đơn bán',
        ),
        elevation: 0,
      ),
      bottomNavigationBar:
          order != null ? _buildBottomPipelineBar(order, vm) : null,
      body: SafeArea(
        child: vm.isActionLoading && order == null
            ? const Center(
                child: CircularProgressIndicator(color: AppColors.ctaTerracotta),
              )
            : order != null
                ? RefreshIndicator(
                    color: AppColors.ctaTerracotta,
                    onRefresh: () => ref
                        .read(sellerOrderViewModelProvider)
                        .loadOrderDetail(widget.orderId),
                    child: _buildBody(
                      order,
                      vm,
                      isSeller: !isViewingAsBuyer,
                    ),
                  )
                : RetroErrorRetryView(
                    errorMessage: vm.actionErrorMessage ??
                        'Không tìm thấy thông tin đơn bán.',
                    onRetry: () => ref
                        .read(sellerOrderViewModelProvider)
                        .loadOrderDetail(widget.orderId),
                  ),
      ),
    );
  }

  Widget _buildBody(
    OrderModel order,
    SellerOrderViewModel vm, {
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
        _buildStateSummaryCard(order),
        const SizedBox(height: DesignTokens.spaceMd),
        if (order.hasDispute) ...[
          _buildSellerDisputeCard(order),
          const SizedBox(height: DesignTokens.spaceMd),
        ],
        if (order.cancellationRequested)
          _buildCancellationDecisionCard(order, vm),
        _buildBuyerAddressCard(order),
        const SizedBox(height: DesignTokens.spaceMd),
        _buildProductsCard(order),
        const SizedBox(height: DesignTokens.spaceMd),
        _buildSellerSettlementCard(order),
        const SizedBox(height: 80),
      ],
    );
  }

  String _formatTimestamp(DateTime dt) {
    final local = dt.toLocal();
    final day = local.day.toString().padLeft(2, '0');
    final month = local.month.toString().padLeft(2, '0');
    final year = local.year.toString();
    final hour = local.hour.toString().padLeft(2, '0');
    final minute = local.minute.toString().padLeft(2, '0');
    return '$day/$month/$year $hour:$minute';
  }

  Widget _buildOrderHero(OrderModel order, {required bool isSeller}) {
    final String badgeStatus =
        order.isDisputed ? 'DISPUTED' : order.orderStatus;
    final String counterpartyName = isSeller
        ? order.buyerName.trim()
        : order.shopName.trim();
    final Color subtleAccentColor =
        isSeller ? Colors.white.withValues(alpha: 0.92) : AppColors.creamBadgeBg;
    final bool showMetaBox =
        order.createdAt != null || counterpartyName.isNotEmpty;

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
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildStateSummaryCard(OrderModel order) {
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Tiến trình đơn bán',
            style: AppTypography.headingSmall.copyWith(
              fontSize: 15.5,
              color: AppColors.pineDeep,
            ),
          ),
          const SizedBox(height: 10),
          const Divider(height: 1, color: AppColors.borderSubtle),
          if (!order.isCancelled && !order.isRefundPending) ...[
            const SizedBox(height: 12),
            _buildOrderLifecycleStepper(order),
          ],
          const SizedBox(height: 10),
          _buildRow('Trạng thái đơn hàng', order.orderStatus),
          const SizedBox(height: 8),
          _buildTextRow(
            'Phương thức thanh toán',
            order.isCod ? 'Thanh toán trực tiếp (COD)' : 'Chuyển khoản / VietQR',
          ),
          const SizedBox(height: 8),
          _buildRow('Thanh toán người mua', order.paymentStatus),
          const SizedBox(height: 8),
          _buildRow('Tạm giữ tiền an toàn', order.escrowStatus),
          const SizedBox(height: 8),
          _buildRow('Trạng thái khiếu nại', order.disputeStatus),
        ],
      ),
    );
  }

  Widget _buildOrderLifecycleStepper(OrderModel order) {
    final int currentStep;
    if (order.isCompleted) {
      currentStep = 3;
    } else if (order.isDelivered) {
      currentStep = 2;
    } else if (order.isShipping) {
      currentStep = 1;
    } else {
      currentStep = 0;
    }

    const stages = ['Chuẩn bị hàng', 'Đang giao', 'Đã giao', 'Hoàn thành'];

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
      decoration: BoxDecoration(
        color: AppColors.surfaceWarm,
        borderRadius: DesignTokens.borderRadiusMd,
        border: Border.all(color: AppColors.borderSubtle),
      ),
      child: Row(
        children: List.generate(stages.length, (index) {
          final isDone = index <= currentStep;
          final isCurrent = index == currentStep;
          return Expanded(
            child: Column(
              children: [
                Row(
                  children: [
                    if (index > 0)
                      Expanded(
                        child: Container(
                          height: 2,
                          color: isDone
                              ? AppColors.pineDeep
                              : AppColors.borderWarm,
                        ),
                      ),
                    Container(
                      width: isCurrent ? 12 : 9,
                      height: isCurrent ? 12 : 9,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color: isDone
                            ? AppColors.pineDeep
                            : AppColors.borderWarm,
                        border: isCurrent
                            ? Border.all(
                                color: AppColors.ctaTerracotta,
                                width: 2,
                              )
                            : null,
                      ),
                    ),
                    if (index < stages.length - 1)
                      Expanded(
                        child: Container(
                          height: 2,
                          color: index < currentStep
                              ? AppColors.pineDeep
                              : AppColors.borderWarm,
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 5),
                Text(
                  stages[index],
                  textAlign: TextAlign.center,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 10,
                    fontWeight: isCurrent ? FontWeight.w800 : FontWeight.w600,
                    color: isDone ? AppColors.pineDeep : AppColors.textMuted,
                  ),
                ),
              ],
            ),
          );
        }),
      ),
    );
  }

  Widget _buildTextRow(String label, String value) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 9),
      decoration: BoxDecoration(
        color: AppColors.surfaceSection,
        borderRadius: DesignTokens.borderRadiusMd,
        border: Border.all(color: AppColors.borderSubtle),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            label,
            style: const TextStyle(fontSize: 12.5, color: AppColors.textMuted),
          ),
          const SizedBox(width: 8),
          Flexible(
            child: Text(
              value,
              textAlign: TextAlign.right,
              style: const TextStyle(
                fontSize: 12.5,
                fontWeight: FontWeight.w700,
                color: AppColors.pineDeep,
              ),
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildRow(String label, String status) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
      decoration: BoxDecoration(
        color: AppColors.surfaceSection,
        borderRadius: DesignTokens.borderRadiusMd,
        border: Border.all(color: AppColors.borderSubtle),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            label,
            style: const TextStyle(fontSize: 12.5, color: AppColors.textMuted),
          ),
          StatusPillBadge(status: status, isCompact: true),
        ],
      ),
    );
  }

  Widget _buildSellerDisputeCard(OrderModel order) {
    final DisputeModel? dispute = order.dispute;
    final String statusCode = dispute?.status ?? order.disputeStatus;
    final int? targetDisputeId = dispute?.id ?? order.activeDisputeId;
    final bool needsSellerAction = dispute != null &&
        (dispute.needsEvidenceFromRole(isBuyer: false, isSeller: true) ||
            dispute.isReturnApproved ||
            dispute.isReturning ||
            dispute.isReturnDelivered ||
            dispute.canSellerCounterDisputeAfterInstantRefund);

    String actionHint = 'Nhấn để xem chi tiết khiếu nại và theo dõi tiến trình xử lý.';
    if (dispute != null) {
      if (dispute.needsEvidenceFromRole(isBuyer: false, isSeller: true)) {
        actionHint =
            'Admin đang yêu cầu Shop bổ sung chứng cứ giải trình. Vui lòng phản hồi ngay.';
      } else if (dispute.isReturnApproved) {
        actionHint =
            'Admin đã duyệt trả hàng. Vui lòng chọn phương án xử lý (Nhận hàng hoàn / Đề xuất hoàn một phần / Hoàn 100%).';
      } else if (dispute.isReturning || dispute.isReturnDelivered) {
        actionHint =
            'Người mua đã gửi hàng hoàn. Vui lòng kiểm tra và xác nhận tình trạng hàng hoàn.';
      } else if (dispute.canSellerCounterDisputeAfterInstantRefund) {
        actionHint =
            'Đơn hàng đã hoàn tiền ngay cho người mua. Bạn có 2 ngày để khiếu nại quyết định nếu có video đóng gói.';
      }
    }

    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: needsSellerAction ? const Color(0xFFFFF8EE) : AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: needsSellerAction
              ? const Color(0xFFE68A00)
              : AppColors.priceCrimsonBorder,
          width: needsSellerAction ? 1.5 : 1.2,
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
                  color: needsSellerAction
                      ? const Color(0xFFFFF3E0)
                      : AppColors.priceCrimsonSoft,
                  shape: BoxShape.circle,
                  border: Border.all(
                    color: needsSellerAction
                        ? const Color(0xFFFFCC80)
                        : AppColors.priceCrimsonBorder,
                  ),
                ),
                child: Icon(
                  Icons.gavel_rounded,
                  color: needsSellerAction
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
                      needsSellerAction
                          ? 'Hồ sơ khiếu nại cần Shop phản hồi'
                          : 'Hồ sơ khiếu nại / Trả hàng',
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 14.5,
                        color: needsSellerAction
                            ? const Color(0xFFC25E00)
                            : AppColors.priceCrimson,
                      ),
                    ),
                    if (dispute != null) ...[
                      const SizedBox(height: 2),
                      Text(
                        'Mã hồ sơ: ${dispute.disputeCode}',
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
          const SizedBox(height: 10),
          const Divider(height: 1, color: AppColors.borderSubtle),
          const SizedBox(height: 10),
          if (dispute != null) ...[
            Text(
              'Lý do: ${dispute.reasonCategoryLabel}',
              style: AppTypography.labelStrong.copyWith(
                fontSize: 13,
                color: AppColors.textCharcoal,
              ),
            ),
            const SizedBox(height: 4),
          ],
          Text(
            actionHint,
            style: AppTypography.bodySmall.copyWith(
              color: AppColors.textCharcoal,
              height: 1.45,
            ),
          ),
          if (targetDisputeId != null && targetDisputeId > 0) ...[
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton.icon(
                key: const Key('btn_seller_open_dispute_detail'),
                onPressed: () async {
                  await context.push(
                    AppRoutes.disputeDetailPath(targetDisputeId),
                    extra: dispute,
                  );
                  if (!mounted) return;
                  await ref
                      .read(sellerOrderViewModelProvider)
                      .loadOrderDetail(widget.orderId);
                },
                icon: const Icon(Icons.open_in_new_rounded, size: 17),
                label: Text(
                  needsSellerAction
                      ? 'Mở hồ sơ & Phản hồi ngay'
                      : 'Xem chi tiết hồ sơ khiếu nại',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: needsSellerAction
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

  Widget _buildCancellationDecisionCard(
    OrderModel order,
    SellerOrderViewModel vm,
  ) {
    return Container(
      margin: const EdgeInsets.only(bottom: DesignTokens.spaceMd),
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.creamBadgeSoft,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.creamBadgeBorder, width: 1.5),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            children: [
              Icon(
                Icons.warning_amber_rounded,
                color: AppColors.creamBadgeText,
                size: 20,
              ),
              SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Khách mua gửi yêu cầu xin hủy đơn (DEC-06)',
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    fontSize: 13.5,
                    color: AppColors.creamBadgeText,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            'Lý do từ người mua: "${order.cancellationRequestReason ?? order.cancelReason ?? "Đổi ý không mua nữa"}"',
            style:
                const TextStyle(fontSize: 12, color: AppColors.creamBadgeText),
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  key: const Key('btn_seller_reject_cancel'),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: AppColors.creamBadgeText,
                    side: const BorderSide(color: AppColors.creamBadgeText),
                    shape: const StadiumBorder(),
                  ),
                  onPressed: () => _showRejectCancelDialog(order, vm),
                  child: const Text('Từ chối hủy (Tiếp tục gửi)'),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: ElevatedButton(
                  key: const Key('btn_seller_approve_cancel'),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.priceCrimson,
                    foregroundColor: AppColors.textLight,
                    shape: const StadiumBorder(),
                  ),
                  onPressed: () => _showApproveCancelDialog(order, vm),
                  child: const Text('Đồng ý hủy & Hoàn tiền'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildBuyerAddressCard(OrderModel order) {
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            children: [
              Icon(
                Icons.person_pin_circle_outlined,
                color: AppColors.pineDeep,
                size: 20,
              ),
              SizedBox(width: 6),
              Text(
                'Thông tin khách hàng & Địa chỉ giao',
                style: TextStyle(
                  fontWeight: FontWeight.w800,
                  fontSize: 14.5,
                  color: AppColors.pineDeep,
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            '${order.recipientName} • ${order.recipientPhone}',
            style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5),
          ),
          const SizedBox(height: 4),
          Text(
            order.fullAddress,
            style: AppTypography.bodySmall.copyWith(color: AppColors.textMuted),
          ),
        ],
      ),
    );
  }

  Widget _buildItemThumbnail(String? rawImageUrl) {
    const Widget placeholder = Center(
      child: Icon(
        Icons.image_not_supported_outlined,
        color: AppColors.textMuted,
        size: 22,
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
      placeholder: (_, _) => const Center(
        child: SizedBox(
          width: 16,
          height: 16,
          child: CircularProgressIndicator(
            strokeWidth: 2,
            color: AppColors.ctaTerracotta,
          ),
        ),
      ),
      errorWidget: (_, _, _) => placeholder,
    );
  }

  Widget _buildProductsCard(OrderModel order) {
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Danh sách món đồ đóng gói (${order.items.length})',
            style: const TextStyle(
              fontWeight: FontWeight.w800,
              fontSize: 14.5,
              color: AppColors.pineDeep,
            ),
          ),
          const SizedBox(height: 8),
          const Divider(height: 1, color: AppColors.borderSubtle),
          const SizedBox(height: 8),
          ...order.items.map((item) {
            return Padding(
              padding: const EdgeInsets.symmetric(vertical: 6),
              child: Row(
                children: [
                  ClipRRect(
                    borderRadius: DesignTokens.borderRadiusMd,
                    child: Container(
                      width: 52,
                      height: 52,
                      color: AppColors.surfaceWarm,
                      child: _buildItemThumbnail(item.primaryImageUrl),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          item.productTitle,
                          style: const TextStyle(
                            fontWeight: FontWeight.w700,
                            fontSize: 13,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Row(
                          children: [
                            ConditionBadge(
                              condition: item.condition,
                              isCompact: true,
                            ),
                            const Spacer(),
                            Text(
                              '${VndFormatter.format(item.unitPrice)} x ${item.quantity}',
                              style: const TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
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
          }),
        ],
      ),
    );
  }

  Widget _buildSellerSettlementCard(OrderModel order) {
    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Đối soát doanh thu đơn bán (DEC-04)',
            style: AppTypography.headingSmall.copyWith(
              fontSize: 15,
              color: AppColors.pineDeep,
            ),
          ),
          const SizedBox(height: 10),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text(
                'Tổng tiền hàng:',
                style: TextStyle(color: AppColors.textMuted, fontSize: 13),
              ),
              Text(
                VndFormatter.format(order.itemSubtotal),
                style:
                    const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
              ),
            ],
          ),
          const SizedBox(height: 6),
          const Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'Chiết khấu phí sàn izithrift:',
                style: TextStyle(color: AppColors.verifiedLeaf, fontSize: 13),
              ),
              Text(
                '0% (0đ)',
                style: TextStyle(
                  color: AppColors.verifiedLeaf,
                  fontWeight: FontWeight.bold,
                  fontSize: 13,
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          const Divider(height: 1, color: AppColors.borderSubtle),
          const SizedBox(height: 10),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text(
                'Tiệm thực nhận 100%:',
                style: TextStyle(
                  fontWeight: FontWeight.w800,
                  fontSize: 14,
                  color: AppColors.textCharcoal,
                ),
              ),
              Text(
                VndFormatter.format(order.sellerNetPayout),
                style: AppTypography.priceLarge.copyWith(
                  color: AppColors.verifiedLeaf,
                  fontSize: 18.5,
                ),
              ),
            ],
          ),
          if (order.isCompleted) ...[
            const SizedBox(height: 10),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
              decoration: BoxDecoration(
                color: order.isEscrowReleased
                    ? AppColors.verifiedLeafBg
                    : const Color(0xFFFFFBEB),
                borderRadius: DesignTokens.borderRadiusMd,
                border: Border.all(
                  color: order.isEscrowReleased
                      ? AppColors.verifiedLeaf.withValues(alpha: 0.3)
                      : const Color(0xFFFDE68A),
                ),
              ),
              child: Row(
                children: [
                  Icon(
                    order.isEscrowReleased
                        ? Icons.verified_rounded
                        : Icons.hourglass_top_rounded,
                    size: 16,
                    color: order.isEscrowReleased
                        ? AppColors.verifiedLeaf
                        : const Color(0xFFD97706),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      order.isEscrowReleased
                          ? (order.isCod
                              ? 'COD • Đã cộng doanh số'
                              : 'Đã giải ngân vào ví & cộng doanh số')
                          : 'Đang tạm giữ • Chờ giải ngân',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w700,
                        color: order.isEscrowReleased
                            ? AppColors.verifiedLeaf
                            : const Color(0xFFD97706),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildBottomPipelineBar(OrderModel order, SellerOrderViewModel vm) {
    Widget? actionButton;

    if (order.isPreparing || order.isPaid || order.isConfirmed) {
      actionButton = ElevatedButton.icon(
        key: const Key('btn_seller_detail_ship'),
        icon: const Icon(Icons.local_shipping_outlined),
        label: const Text(
          'Đã chuẩn bị & Gửi vận chuyển',
          style: TextStyle(fontWeight: FontWeight.bold),
        ),
        style: ElevatedButton.styleFrom(
          backgroundColor: AppColors.ctaTerracotta,
          foregroundColor: AppColors.textLight,
          elevation: 0,
          shape: const StadiumBorder(),
          padding: const EdgeInsets.symmetric(vertical: 14),
        ),
        onPressed: vm.isActionLoading
            ? null
            : () async {
                final updated = await vm.shipOrder(order.id);
                if (!mounted) return;
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(
                      updated != null
                          ? 'Đã chuyển đơn #${order.orderCode} sang Đang giao.'
                          : (vm.actionErrorMessage ??
                              'Không thể cập nhật trạng thái vận chuyển.'),
                    ),
                  ),
                );
              },
      );
    } else if (order.isShipping) {
      final isFastForwarding = _fastForwardProgressLabel != null;
      actionButton = ElevatedButton.icon(
        key: const Key('btn_seller_detail_fast_forward'),
        icon: isFastForwarding
            ? const SizedBox(
                width: 16,
                height: 16,
                child: CircularProgressIndicator(
                  strokeWidth: 2,
                  color: Colors.white,
                ),
              )
            : const Icon(Icons.fast_forward_rounded),
        label: Text(
          isFastForwarding
              ? _fastForwardProgressLabel!
              : 'Tua nhanh giao hàng (Demo)',
          style: const TextStyle(fontWeight: FontWeight.bold),
        ),
        style: ElevatedButton.styleFrom(
          backgroundColor: _fastForwardColor,
          foregroundColor: Colors.white,
          disabledBackgroundColor: _fastForwardColor.withValues(alpha: 0.72),
          disabledForegroundColor: Colors.white,
          elevation: 0,
          shape: const StadiumBorder(),
          padding: const EdgeInsets.symmetric(vertical: 14),
        ),
        onPressed: (isFastForwarding || vm.isActionLoading)
            ? null
            : () => _runFastForwardDelivery(order, vm),
      );
    }

    if (actionButton == null) return const SizedBox.shrink();

    return Container(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        border: const Border(top: BorderSide(color: AppColors.borderWarm)),
        boxShadow: DesignTokens.bottomNavElevation,
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(width: double.infinity, child: actionButton),
      ),
    );
  }

  void _showApproveCancelDialog(OrderModel order, SellerOrderViewModel vm) {
    showDialog(
      context: context,
      builder: (dialogContext) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
        ),
        title: Text(
          'Đồng ý hủy đơn & Hoàn tiền?',
          style: AppTypography.headingSmall.copyWith(color: AppColors.pineDeep),
        ),
        content: const Text(
          'Bạn xác nhận đồng ý yêu cầu hủy đơn? 100% tiền sẽ được hoàn lại cho người mua (DEC-07) và đơn hàng chuyển sang trạng thái ĐÃ HỦY.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: const Text('Đóng'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.priceCrimson,
              foregroundColor: Colors.white,
            ),
            onPressed: () async {
              Navigator.of(dialogContext).pop();
              await vm.respondCancelRequest(order.id, action: 'APPROVE');
            },
            child: const Text('Đồng ý hủy'),
          ),
        ],
      ),
    );
  }

  void _showRejectCancelDialog(OrderModel order, SellerOrderViewModel vm) {
    final noteController = TextEditingController();
    showDialog(
      context: context,
      builder: (dialogContext) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
        ),
        title: Text(
          'Từ chối yêu cầu hủy đơn',
          style: AppTypography.headingSmall.copyWith(color: AppColors.pineDeep),
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Vui lòng nhập lý do từ chối gửi đến người mua:'),
            const SizedBox(height: 8),
            TextField(
              controller: noteController,
              decoration: const InputDecoration(
                hintText: 'Ví dụ: Hàng đã đóng gói và chuẩn bị giao',
              ),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: const Text('Hủy'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.statusWarning,
              foregroundColor: Colors.white,
            ),
            onPressed: () async {
              final reason = noteController.text.trim();
              Navigator.of(dialogContext).pop();
              await vm.respondCancelRequest(
                order.id,
                action: 'REJECT',
                reason: reason,
              );
            },
            child: const Text('Từ chối & Tiếp tục đơn'),
          ),
        ],
      ),
    ).whenComplete(noteController.dispose);
  }
}
