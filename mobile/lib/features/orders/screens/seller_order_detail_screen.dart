import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:cached_network_image/cached_network_image.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/condition_badge.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../../core/widgets/status_pill_badge.dart';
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
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(sellerOrderViewModelProvider).loadOrderDetail(widget.orderId);
    });
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerOrderViewModelProvider);
    final order = vm.selectedOrder ?? widget.initialOrder;

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        title: Text(
          order != null ? 'Đơn bán ${order.orderCode}' : 'Chi tiết đơn bán',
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
                    child: _buildBody(order, vm),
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

  Widget _buildBody(OrderModel order, SellerOrderViewModel vm) {
    return ListView(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      children: [
        _buildStateSummaryCard(order),
        const SizedBox(height: DesignTokens.spaceMd),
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
            'Tiến trình đơn bán: ${order.orderCode}',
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
      actionButton = ElevatedButton.icon(
        key: const Key('btn_seller_detail_deliver'),
        icon: const Icon(Icons.check_circle_outline),
        label: const Text(
          'Xác nhận đã giao (Demo Shipper)',
          style: TextStyle(fontWeight: FontWeight.bold),
        ),
        style: ElevatedButton.styleFrom(
          backgroundColor: AppColors.pineDeep,
          foregroundColor: AppColors.textLight,
          elevation: 0,
          shape: const StadiumBorder(),
          padding: const EdgeInsets.symmetric(vertical: 14),
        ),
        onPressed: vm.isActionLoading
            ? null
            : () async {
                final updated = await vm.markDelivered(order.id);
                if (!mounted) return;
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(
                      updated != null
                          ? 'Đã cập nhật đơn #${order.orderCode} sang Đã giao.'
                          : (vm.actionErrorMessage ??
                              'Không thể xác nhận đã giao hàng.'),
                    ),
                  ),
                );
              },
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
