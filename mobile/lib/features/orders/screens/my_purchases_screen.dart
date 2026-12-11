import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:cached_network_image/cached_network_image.dart';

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
import '../../cart/viewmodels/cart_view_model.dart';
import '../models/order_model.dart';
import '../utils/inventory_refresh_helper.dart';
import '../utils/order_rebuy_helper.dart';
import '../viewmodels/buyer_order_view_model.dart';
import 'order_cancellation_dialog.dart';
import 'order_review_bottom_sheet.dart';

/// M-OR-02: My Purchases Screen with 9 status tabs,
/// order snapshots, and contextual action buttons.
class MyPurchasesScreen extends ConsumerStatefulWidget {
  final String initialTab;

  const MyPurchasesScreen({super.key, this.initialTab = 'ALL'});

  @override
  ConsumerState<MyPurchasesScreen> createState() => _MyPurchasesScreenState();
}

class _MyPurchasesScreenState extends ConsumerState<MyPurchasesScreen>
    with SingleTickerProviderStateMixin {
  late TabController _tabController;
  int? _rebuyingOrderId;
  int? _confirmingOrderId;

  static const List<Map<String, String>> _orderTabs = [
    {'key': 'ALL', 'label': 'Tất cả'},
    {'key': 'PENDING_PAYMENT', 'label': 'Chờ thanh toán'},
    {'key': 'PAID', 'label': 'Đã thanh toán'},
    {'key': 'PREPARING', 'label': 'Đang chuẩn bị'},
    {'key': 'SHIPPED', 'label': 'Đang giao'},
    {'key': 'DELIVERED', 'label': 'Đã giao'},
    {'key': 'COMPLETED', 'label': 'Hoàn thành'},
    {'key': 'CANCELLED', 'label': 'Đã hủy'},
    {'key': 'DISPUTED', 'label': 'Khiếu nại'},
  ];

  @override
  void initState() {
    super.initState();

    int initialIndex = _orderTabs.indexWhere(
      (tab) => tab['key'] == widget.initialTab,
    );
    if (initialIndex < 0) initialIndex = 0;

    _tabController = TabController(
      length: _orderTabs.length,
      vsync: this,
      initialIndex: initialIndex,
    );

    _tabController.addListener(() {
      if (_tabController.indexIsChanging) {
        final key = _orderTabs[_tabController.index]['key']!;
        ref.read(buyerOrderViewModelProvider).switchTab(key);
      }
    });

    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref
          .read(buyerOrderViewModelProvider)
          .loadPurchases(tab: _orderTabs[initialIndex]['key']);
    });
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  void _refreshOnReturn() {
    if (mounted) {
      ref.read(buyerOrderViewModelProvider).loadPurchases(refresh: true);
    }
  }

  String _formatOrderTime(DateTime dateTime) {
    final local = dateTime.toLocal();
    final day = local.day.toString().padLeft(2, '0');
    final month = local.month.toString().padLeft(2, '0');
    final year = local.year.toString();
    final hour = local.hour.toString().padLeft(2, '0');
    final minute = local.minute.toString().padLeft(2, '0');
    return '$day/$month/$year $hour:$minute';
  }

  void _openOrderDetail(OrderModel order) {
    context
        .push(AppRoutes.orderDetailPath(order.id), extra: order)
        .then((_) => _refreshOnReturn());
  }

  Future<void> _openReturnRefundRequest(OrderModel order) async {
    final result = await context.push(
      AppRoutes.openDisputePath(order.id),
      extra: order,
    );
    if (!mounted) return;
    if (result != null) {
      await ref.read(buyerOrderViewModelProvider).loadPurchases(refresh: true);
    } else {
      _refreshOnReturn();
    }
  }

  void _openPaymentQr(OrderModel order) {
    context
        .push(AppRoutes.paymentQrPath(order.paymentId ?? order.id))
        .then((_) => _refreshOnReturn());
  }

  Future<void> _handleRebuyOrder(OrderModel order) async {
    if (_rebuyingOrderId != null) return;
    setState(() => _rebuyingOrderId = order.id);
    try {
      await OrderRebuyHelper.rebuyOrder(
        context: context,
        ref: ref,
        order: order,
      );
    } finally {
      if (mounted) {
        setState(() => _rebuyingOrderId = null);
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
    if (_confirmingOrderId != null) return;
    setState(() => _confirmingOrderId = order.id);

    OrderModel? completed;
    try {
      completed = await vm.confirmDelivery(order.id);
    } finally {
      if (mounted) {
        setState(() => _confirmingOrderId = null);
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

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(buyerOrderViewModelProvider);

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        surfaceTintColor: Colors.transparent,
        title: const Text('Đơn mua của tôi'),
        elevation: 0,
        centerTitle: false,
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(52),
          child: Container(
            alignment: Alignment.centerLeft,
            decoration: const BoxDecoration(
              border: Border(bottom: BorderSide(color: AppColors.borderWarm)),
            ),
            child: TabBar(
              controller: _tabController,
              isScrollable: true,
              tabAlignment: TabAlignment.start,
              padding: const EdgeInsets.symmetric(horizontal: 12),
              labelColor: AppColors.priceCrimson,
              unselectedLabelColor: AppColors.textMuted,
              indicatorColor: AppColors.priceCrimson,
              indicatorWeight: 3,
              indicatorSize: TabBarIndicatorSize.label,
              labelStyle: const TextStyle(
                fontWeight: FontWeight.w800,
                fontSize: 13,
              ),
              unselectedLabelStyle: const TextStyle(
                fontWeight: FontWeight.w500,
                fontSize: 13,
              ),
              tabs: _orderTabs.map((tab) => Tab(text: tab['label'])).toList(),
            ),
          ),
        ),
      ),
      body: SafeArea(
        child: RefreshIndicator(
          color: AppColors.ctaTerracotta,
          onRefresh: () => ref
              .read(buyerOrderViewModelProvider)
              .loadPurchases(refresh: true),
          child: vm.state.when(
            initial: () => const _PurchasesLoadingState(),
            loading: () => const _PurchasesLoadingState(),
            error: (msg, err) => RetroErrorRetryView(
              errorMessage: msg,
              onRetry: () => ref
                  .read(buyerOrderViewModelProvider)
                  .loadPurchases(refresh: true),
            ),
            empty: (msg) => RetroEmptyStateView(
              title: 'Không có đơn mua',
              message: msg ?? 'Bạn chưa có đơn mua nào trong mục này.',
              actionLabel: 'Khám phá ngay',
              onAction: () => context.go(AppRoutes.home),
            ),
            success: (data) => _buildOrdersList(data.items, vm),
          ),
        ),
      ),
    );
  }

  Widget _buildOrdersList(List<OrderModel> orders, BuyerOrderViewModel vm) {
    if (orders.isEmpty) {
      return RetroEmptyStateView(
        title: 'Không có đơn mua',
        message: 'Bạn chưa có đơn mua nào trong mục này.',
        actionLabel: 'Khám phá ngay',
        onAction: () => context.go(AppRoutes.home),
      );
    }

    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(
        DesignTokens.spaceMd,
        DesignTokens.spaceMd,
        DesignTokens.spaceMd,
        28,
      ),
      itemCount: orders.length,
      separatorBuilder: (_, _) => const SizedBox(height: DesignTokens.spaceMd),
      itemBuilder: (context, index) {
        final order = orders[index];
        return _buildOrderCard(order, vm);
      },
    );
  }

  Widget _buildOrderCard(OrderModel order, BuyerOrderViewModel vm) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: InkWell(
        borderRadius: DesignTokens.borderRadiusLg,
        onTap: () => _openOrderDetail(order),
        child: Padding(
          padding: const EdgeInsets.all(DesignTokens.spaceMd),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _buildOrderHeader(order),
              if (order.cancellationRequested) ...[
                const SizedBox(height: 10),
                _buildCancellationNotice(),
              ],
              const SizedBox(height: 12),
              InkWell(
                borderRadius: DesignTokens.borderRadiusMd,
                onTap: () => _openOrderDetail(order),
                child: Container(
                  padding: const EdgeInsets.symmetric(vertical: 4),
                  decoration: const BoxDecoration(
                    border: Border.symmetric(
                      horizontal: BorderSide(color: AppColors.borderSubtle),
                    ),
                  ),
                  child: Column(
                    children: order.items.map(_buildItemRow).toList(),
                  ),
                ),
              ),
              const SizedBox(height: 12),
              _buildOrderFooter(order, vm),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildOrderHeader(OrderModel order) {
    final String badgeStatus =
        order.isDisputed ? 'DISPUTED' : order.orderStatus;
    final String? formattedCreatedAt =
        order.createdAt != null ? _formatOrderTime(order.createdAt!) : null;
    final String orderMetaText = [
      if (order.orderCode.isNotEmpty) order.orderCode,
      if (formattedCreatedAt != null) formattedCreatedAt,
    ].join(' • ');

    return Row(
      children: [
        Container(
          width: 34,
          height: 34,
          decoration: BoxDecoration(
            color: RoleIdentityStyle.seller.background,
            shape: BoxShape.circle,
            border: Border.all(color: RoleIdentityStyle.seller.border),
          ),
          child: Icon(
            RoleIdentityStyle.seller.icon,
            size: 17,
            color: RoleIdentityStyle.seller.foreground,
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const RoleBadgePill.seller(label: 'Shop'),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      order.shopName,
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 14.5,
                        color: RoleIdentityStyle.seller.foreground,
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ],
              ),
              if (orderMetaText.isNotEmpty) ...[
                const SizedBox(height: 2),
                Text(
                  orderMetaText,
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textMuted,
                  ),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ],
            ],
          ),
        ),
        const SizedBox(width: 8),
        StatusPillBadge(status: badgeStatus, isCompact: true),
      ],
    );
  }

  Widget _buildCancellationNotice() {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
      decoration: BoxDecoration(
        color: AppColors.creamBadgeSoft,
        borderRadius: DesignTokens.borderRadiusMd,
        border: Border.all(color: AppColors.creamBadgeBorder),
      ),
      child: const Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(
            Icons.hourglass_empty_rounded,
            size: 15,
            color: AppColors.creamBadgeText,
          ),
          SizedBox(width: 7),
          Expanded(
            child: Text(
              'Đang chờ Tiệm duyệt hủy đơn (DEC-06)',
              style: TextStyle(
                fontSize: 11.5,
                fontWeight: FontWeight.w700,
                color: AppColors.creamBadgeText,
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildOrderItemThumbnail(String? rawImageUrl) {
    const Widget placeholder = Center(
      child: Icon(
        Icons.image_not_supported_outlined,
        color: AppColors.textMuted,
        size: 24,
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
          width: 18,
          height: 18,
          child: CircularProgressIndicator(
            strokeWidth: 2,
            color: AppColors.ctaTerracotta,
          ),
        ),
      ),
      errorWidget: (_, _, _) => placeholder,
    );
  }

  Widget _buildItemRow(dynamic item) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 9),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ClipRRect(
            borderRadius: DesignTokens.borderRadiusMd,
            child: Container(
              width: 68,
              height: 68,
              decoration: BoxDecoration(
                color: AppColors.surfaceWarm,
                border: Border.all(color: AppColors.borderSubtle),
                borderRadius: DesignTokens.borderRadiusMd,
              ),
              child: _buildOrderItemThumbnail(item.primaryImageUrl as String?),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  item.productTitle,
                  style: AppTypography.bodySmall.copyWith(
                    fontWeight: FontWeight.w700,
                    color: AppColors.textCharcoal,
                  ),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: 6),
                Wrap(
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 6,
                  runSpacing: 5,
                  children: [
                    ConditionBadge(condition: item.condition, isCompact: true),
                    Text(
                      'x${item.quantity}',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 5),
                Text(
                  VndFormatter.format(item.unitPrice),
                  style: AppTypography.bodySmall.copyWith(
                    fontWeight: FontWeight.w700,
                    color: AppColors.textMuted,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildOrderFooter(OrderModel order, BuyerOrderViewModel vm) {
    final Widget? actionButtons = _buildContextualButtons(order, vm);
    final bool showDeliveredNotice = order.isDelivered && !order.hasDispute;
    final bool showDisputeBanner = order.hasDispute;
    final bool hasFooterExtras =
        showDeliveredNotice || showDisputeBanner || actionButtons != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          children: [
            const Icon(
              Icons.receipt_long_rounded,
              size: 16,
              color: AppColors.textMuted,
            ),
            const SizedBox(width: 6),
            Expanded(
              child: Text(
                'Tổng thanh toán',
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                ),
              ),
            ),
            Text(
              VndFormatter.format(order.totalAmount),
              style: AppTypography.priceSmall.copyWith(
                color: AppColors.priceCrimson,
                fontSize: 17,
              ),
            ),
          ],
        ),
        if (hasFooterExtras) const SizedBox(height: 12),
        if (showDeliveredNotice) ...[
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
            margin: EdgeInsets.only(bottom: actionButtons != null ? 10 : 0),
            decoration: BoxDecoration(
              color: AppColors.verifiedLeafBg,
              borderRadius: DesignTokens.borderRadiusMd,
              border: Border.all(
                color: AppColors.verifiedLeaf.withValues(alpha: 0.28),
              ),
            ),
            child: const Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(
                  Icons.videocam_outlined,
                  size: 16,
                  color: AppColors.pineDeep,
                ),
                SizedBox(width: 7),
                Expanded(
                  child: Text(
                    'Vui lòng quay video mở hàng để đảm bảo quyền lợi khi cần khiếu nại Trả hàng / Hoàn tiền.',
                    style: TextStyle(
                      fontSize: 11.5,
                      color: AppColors.pineDeep,
                      fontWeight: FontWeight.w600,
                      height: 1.35,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
        if (showDisputeBanner) ...[
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
            margin: EdgeInsets.only(bottom: actionButtons != null ? 10 : 0),
            decoration: BoxDecoration(
              color: AppColors.priceCrimsonSoft,
              borderRadius: DesignTokens.borderRadiusMd,
              border: Border.all(color: AppColors.priceCrimsonBorder),
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Icon(
                  Icons.assignment_return_outlined,
                  size: 15,
                  color: AppColors.priceCrimson,
                ),
                const SizedBox(width: 7),
                Expanded(
                  child: Text(
                    order.dispute != null
                        ? 'Khiếu nại: ${order.dispute!.reasonCategoryLabel} • ${order.dispute!.statusLabel}'
                        : 'Đơn hàng đang trong quá trình xử lý khiếu nại Trả hàng / Hoàn tiền.',
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 11.5,
                      color: AppColors.priceCrimson,
                      fontWeight: FontWeight.w700,
                      height: 1.35,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
        if (actionButtons != null)
          Align(
            alignment: Alignment.centerRight,
            child: actionButtons,
          ),
      ],
    );
  }

  Widget _buildRebuyButton(OrderModel order) {
    final isRebuying = _rebuyingOrderId == order.id;
    return ElevatedButton.icon(
      key: Key('btn_rebuy_order_${order.id}'),
      style: _primaryActionStyle(),
      onPressed: isRebuying ? null : () => _handleRebuyOrder(order),
      icon: isRebuying
          ? const SizedBox(
              width: 14,
              height: 14,
              child: CircularProgressIndicator(
                strokeWidth: 2,
                color: Colors.white,
              ),
            )
          : const Icon(Icons.replay_rounded, size: 16),
      label: Text(
        isRebuying ? 'Đang xử lý...' : 'Mua lại',
        style: const TextStyle(fontWeight: FontWeight.bold),
      ),
    );
  }

  Widget? _buildContextualButtons(OrderModel order, BuyerOrderViewModel vm) {
    if (order.hasDispute) {
      return Wrap(
        alignment: WrapAlignment.end,
        spacing: 8,
        runSpacing: 8,
        children: [
          ElevatedButton.icon(
            key: Key('btn_view_dispute_order_${order.id}'),
            style: _disputeActionStyle(),
            onPressed: () => _openOrderDetail(order),
            icon: const Icon(Icons.gavel_rounded, size: 15),
            label: const Text(
              'Xem khiếu nại',
              style: TextStyle(fontWeight: FontWeight.bold),
            ),
          ),
        ],
      );
    }

    if (order.isPendingPayment) {
      return Wrap(
        alignment: WrapAlignment.end,
        spacing: 8,
        runSpacing: 8,
        children: [
          OutlinedButton(
            style: _outlinedActionStyle(),
            onPressed: () => _handleCancelOrder(order, vm),
            child: const Text('Hủy'),
          ),
          ElevatedButton(
            style: _primaryActionStyle(),
            onPressed: () => _openPaymentQr(order),
            child: const Text(
              'Thanh toán',
              style: TextStyle(fontWeight: FontWeight.bold),
            ),
          ),
        ],
      );
    }

    if (order.isConfirmed || order.isPaid) {
      return Wrap(
        alignment: WrapAlignment.end,
        spacing: 8,
        runSpacing: 8,
        children: [
          OutlinedButton(
            style: _outlinedActionStyle(),
            onPressed: () => _handleCancelOrder(order, vm),
            child: const Text('Hủy'),
          ),
        ],
      );
    }

    if (order.isDelivered) {
      final isConfirming = _confirmingOrderId == order.id;
      return Wrap(
        alignment: WrapAlignment.end,
        spacing: 8,
        runSpacing: 8,
        children: [
          ElevatedButton.icon(
            key: Key('btn_confirm_received_order_${order.id}'),
            style: _pineActionStyle(),
            onPressed: (isConfirming || vm.isActionLoading)
                ? null
                : () => _handleConfirmReceived(order, vm),
            icon: isConfirming
                ? const SizedBox(
                    width: 14,
                    height: 14,
                    child: CircularProgressIndicator(
                      strokeWidth: 2,
                      color: Colors.white,
                    ),
                  )
                : const Icon(Icons.check_circle_outline_rounded, size: 16),
            label: Text(
              isConfirming ? 'Đang xác nhận...' : 'Xác nhận đã nhận được hàng',
              style: const TextStyle(fontWeight: FontWeight.bold),
            ),
          ),
        ],
      );
    }

    if (order.isShipping) {
      return Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            Icons.local_shipping_outlined,
            size: 14,
            color: AppColors.pineDeep.withValues(alpha: 0.8),
          ),
          const SizedBox(width: 5),
          Text(
            'Chạm vào sản phẩm để xem hành trình vận đơn',
            style: AppTypography.caption.copyWith(
              color: AppColors.pineDeep,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(width: 2),
          const Icon(
            Icons.chevron_right_rounded,
            size: 16,
            color: AppColors.pineDeep,
          ),
        ],
      );
    }

    if (order.isCancelled) {
      return Wrap(
        alignment: WrapAlignment.end,
        spacing: 8,
        runSpacing: 8,
        children: [
          _buildRebuyButton(order),
        ],
      );
    }

    if (order.isCompleted) {
      if (!order.canDispute) {
        return Wrap(
          alignment: WrapAlignment.end,
          spacing: 8,
          runSpacing: 8,
          children: [
            _buildRebuyButton(order),
          ],
        );
      }

      return Wrap(
        alignment: WrapAlignment.end,
        spacing: 8,
        runSpacing: 8,
        children: [
          OutlinedButton(
            key: Key('btn_return_refund_order_${order.id}'),
            style: _outlinedReturnStyle(),
            onPressed: () => _openReturnRefundRequest(order),
            child: const Text('Trả hàng / Hoàn tiền'),
          ),
          if (order.canReview)
            ElevatedButton.icon(
              key: Key('btn_review_shop_order_${order.id}'),
              style: _primaryActionStyle(),
              onPressed: () => _openShopReviewSheet(order, vm),
              icon: const Icon(Icons.star_rounded, size: 16),
              label: const Text(
                'Đánh giá Shop',
                style: TextStyle(fontWeight: FontWeight.bold),
              ),
            ),
        ],
      );
    }

    return null;
  }

  ButtonStyle _outlinedActionStyle() {
    return OutlinedButton.styleFrom(
      foregroundColor: AppColors.pineDeep,
      side: const BorderSide(color: AppColors.pineDeep),
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
      minimumSize: const Size(0, 38),
      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
      shape: const StadiumBorder(),
      textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
    );
  }

  ButtonStyle _outlinedReturnStyle() {
    return OutlinedButton.styleFrom(
      foregroundColor: AppColors.textCharcoal,
      side: const BorderSide(color: AppColors.borderWarm, width: 1.2),
      backgroundColor: AppColors.surfaceWarm,
      padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 9),
      minimumSize: const Size(0, 38),
      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
      shape: const StadiumBorder(),
      textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
    );
  }

  ButtonStyle _disputeActionStyle() {
    return ElevatedButton.styleFrom(
      backgroundColor: AppColors.priceCrimson,
      foregroundColor: AppColors.textLight,
      padding: const EdgeInsets.symmetric(horizontal: 15, vertical: 9),
      minimumSize: const Size(0, 38),
      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
      elevation: 0,
      shape: const StadiumBorder(),
      textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
    );
  }

  ButtonStyle _primaryActionStyle() {
    return ElevatedButton.styleFrom(
      backgroundColor: AppColors.ctaTerracotta,
      foregroundColor: AppColors.textLight,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
      minimumSize: const Size(0, 38),
      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
      elevation: 0,
      shape: const StadiumBorder(),
      textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
    );
  }

  ButtonStyle _pineActionStyle() {
    return ElevatedButton.styleFrom(
      backgroundColor: AppColors.pineDeep,
      foregroundColor: AppColors.textLight,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
      minimumSize: const Size(0, 38),
      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
      elevation: 0,
      shape: const StadiumBorder(),
      textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
    );
  }
}

class _PurchasesLoadingState extends StatelessWidget {
  const _PurchasesLoadingState();

  @override
  Widget build(BuildContext context) {
    return const Center(
      child: CircularProgressIndicator(color: AppColors.ctaTerracotta),
    );
  }
}
