import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/condition_badge.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../../core/widgets/status_pill_badge.dart';
import '../models/order_model.dart';
import '../viewmodels/seller_order_view_model.dart';
import 'ship_order_form_modal.dart';

/// M-SL-05: Seller Orders Management Screen backed 100% by real API
/// Tabs: Chờ xử lý -> Đang chuẩn bị -> Đang giao -> Đã giao -> Hoàn tất / Hủy
/// 1-tap progression: Chuẩn bị hàng -> Giao vận chuyển (popup mã vận đơn) -> Đã giao hàng (+ Huỷ đơn trước khi giao).
class SellerOrdersScreen extends ConsumerStatefulWidget {
  final String initialTab;

  const SellerOrdersScreen({
    super.key,
    this.initialTab = 'PAID',
  });

  @override
  ConsumerState<SellerOrdersScreen> createState() => _SellerOrdersScreenState();
}

class _SellerOrdersScreenState extends ConsumerState<SellerOrdersScreen>
    with SingleTickerProviderStateMixin {
  late TabController _tabController;

  static const List<Map<String, String>> _sellerTabs = [
    {'key': 'PAID', 'label': 'Chờ xử lý'},
    {'key': 'PREPARING', 'label': 'Đang chuẩn bị'},
    {'key': 'SHIPPING', 'label': 'Đang giao'},
    {'key': 'DELIVERED', 'label': 'Đã giao'},
    {'key': 'COMPLETED,CANCELLED', 'label': 'Hoàn tất / Hủy'},
  ];

  String _normalizeInitialTab(String raw) {
    final upper = raw.trim().toUpperCase();
    if (upper == 'PREPARING') return 'PREPARING';
    if (upper == 'SHIPPED' || upper == 'SHIPPING') return 'SHIPPING';
    if (upper == 'DELIVERED') return 'DELIVERED';
    if (upper == 'COMPLETED' ||
        upper == 'CANCELLED' ||
        upper == 'CANCEL_REQUESTED' ||
        upper == 'COMPLETED,CANCELLED') {
      return 'COMPLETED,CANCELLED';
    }
    return 'PAID';
  }

  @override
  void initState() {
    super.initState();
    final normalizedTab = _normalizeInitialTab(widget.initialTab);
    int initialIndex =
        _sellerTabs.indexWhere((t) => t['key'] == normalizedTab);
    if (initialIndex < 0) initialIndex = 0;

    _tabController = TabController(
      length: _sellerTabs.length,
      vsync: this,
      initialIndex: initialIndex,
    );

    _tabController.addListener(() {
      if (!_tabController.indexIsChanging) {
        final key = _sellerTabs[_tabController.index]['key']!;
        ref.read(sellerOrderViewModelProvider).switchTab(key);
      }
    });

    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref
          .read(sellerOrderViewModelProvider)
          .loadSellerOrders(tab: _sellerTabs[initialIndex]['key']);
    });
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerOrderViewModelProvider);

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        title: const Text('Quản lý đơn bán'),
        elevation: 0,
        scrolledUnderElevation: 0,
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(48),
          child: Container(
            decoration: const BoxDecoration(
              border: Border(bottom: BorderSide(color: AppColors.borderWarm)),
            ),
            child: TabBar(
              controller: _tabController,
              isScrollable: true,
              tabAlignment: TabAlignment.start,
              labelColor: AppColors.pineDeep,
              unselectedLabelColor: AppColors.textMuted,
              indicatorColor: AppColors.pineDeep,
              indicatorWeight: 3,
              labelStyle:
                  const TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
              unselectedLabelStyle:
                  const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
              tabs: _sellerTabs.map((t) => Tab(text: t['label'])).toList(),
            ),
          ),
        ),
      ),
      body: SafeArea(
        child: RefreshIndicator(
          color: AppColors.ctaTerracotta,
          onRefresh: () => ref
              .read(sellerOrderViewModelProvider)
              .loadSellerOrders(refresh: true),
          child: vm.state.when(
            initial: () => const Center(
              child: CircularProgressIndicator(color: AppColors.ctaTerracotta),
            ),
            loading: () => const Center(
              child: CircularProgressIndicator(color: AppColors.ctaTerracotta),
            ),
            error: (msg, err) => RetroErrorRetryView(
              errorMessage: msg,
              onRetry: () => ref
                  .read(sellerOrderViewModelProvider)
                  .loadSellerOrders(refresh: true),
            ),
            empty: (msg) => RetroEmptyStateView(
              title: 'Không có đơn bán',
              message:
                  msg ?? 'Tiệm của bạn chưa có đơn bán nào trong mục này.',
              actionLabel: 'Làm mới',
              onAction: () => ref
                  .read(sellerOrderViewModelProvider)
                  .loadSellerOrders(refresh: true),
            ),
            success: (data) => _buildOrdersList(data.items, vm),
          ),
        ),
      ),
    );
  }

  Widget _buildOrdersList(List<OrderModel> orders, SellerOrderViewModel vm) {
    if (orders.isEmpty) {
      return RetroEmptyStateView(
        title: 'Không có đơn bán',
        message: 'Tiệm của bạn chưa có đơn bán nào trong mục này.',
        actionLabel: 'Làm mới',
        onAction: () => ref
            .read(sellerOrderViewModelProvider)
            .loadSellerOrders(refresh: true),
      );
    }

    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      itemCount: orders.length,
      separatorBuilder: (_, _) => const SizedBox(height: DesignTokens.spaceMd),
      itemBuilder: (context, index) {
        final order = orders[index];
        return _buildSellerOrderCard(order, vm);
      },
    );
  }

  Widget _buildSellerOrderCard(OrderModel order, SellerOrderViewModel vm) {
    final shipment = order.shipment;

    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: InkWell(
        borderRadius: DesignTokens.borderRadiusLg,
        onTap: () async {
          await context.push(AppRoutes.sellerOrderDetailPath(order.id));
          if (mounted) {
            ref
                .read(sellerOrderViewModelProvider)
                .loadSellerOrders(refresh: true);
          }
        },
        child: Padding(
          padding: const EdgeInsets.all(DesignTokens.spaceMd),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // Buyer & Status Header
              Row(
                children: [
                  Container(
                    width: 32,
                    height: 32,
                    decoration: BoxDecoration(
                      color: AppColors.creamBadgeSoft,
                      shape: BoxShape.circle,
                      border: Border.all(color: AppColors.creamBadgeBorder),
                    ),
                    child: const Icon(
                      Icons.person_outline_rounded,
                      size: 17,
                      color: AppColors.pineDeep,
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          order.buyerName,
                          style: AppTypography.headingSmall.copyWith(
                            fontSize: 14.5,
                            color: AppColors.pineDeep,
                          ),
                          overflow: TextOverflow.ellipsis,
                        ),
                        Text(
                          '#${order.orderCode}',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.textMuted,
                            fontSize: 11,
                            fontWeight: FontWeight.w600,
                          ),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 6),
                  StatusPillBadge(status: order.orderStatus, isCompact: true),
                ],
              ),

              // Urgent Cancel Alert
              if (order.cancellationRequested) ...[
                const SizedBox(height: 10),
                Container(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                  decoration: BoxDecoration(
                    color: AppColors.creamBadgeSoft,
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(color: AppColors.creamBadgeBorder),
                  ),
                  child: const Row(
                    children: [
                      Icon(
                        Icons.warning_amber_rounded,
                        size: 16,
                        color: AppColors.creamBadgeText,
                      ),
                      SizedBox(width: 6),
                      Expanded(
                        child: Text(
                          'Khách đã gửi yêu cầu hủy đơn! Vui lòng vào chi tiết để duyệt hoặc từ chối.',
                          style: TextStyle(
                            fontSize: 11.5,
                            fontWeight: FontWeight.w700,
                            color: AppColors.creamBadgeText,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ],

              // Shipment info strip when shipped/delivered
              if (shipment != null &&
                  (order.isShipped || order.isDelivered || order.isCompleted)) ...[
                const SizedBox(height: 8),
                Container(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                  decoration: BoxDecoration(
                    color: AppColors.surfaceWarm,
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(color: AppColors.borderSubtle),
                  ),
                  child: Row(
                    children: [
                      const Icon(
                        Icons.local_shipping_outlined,
                        size: 14,
                        color: AppColors.pineDeep,
                      ),
                      const SizedBox(width: 6),
                      Expanded(
                        child: Text(
                          shipment.trackingCode.isNotEmpty
                              ? '${shipment.carrierName} • Mã: ${shipment.trackingCode}'
                              : shipment.carrierName,
                          style: AppTypography.caption.copyWith(
                            color: AppColors.textCharcoal,
                            fontWeight: FontWeight.w600,
                            fontSize: 11.5,
                          ),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ],
                  ),
                ),
              ],

              const Divider(height: 18, color: AppColors.borderSubtle),

              // Products list
              ...order.items.map(_buildProductRow),

              const Divider(height: 18, color: AppColors.borderSubtle),

              // Price summary row (Tổng tiền & Thực nhận)
              Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Tổng tiền: ${VndFormatter.format(order.totalAmount)}',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.textMuted,
                            fontWeight: FontWeight.w600,
                            fontSize: 11.5,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          'Thực nhận: ${VndFormatter.format(order.sellerNetPayout)}',
                          style: AppTypography.priceSmall.copyWith(
                            color: AppColors.verifiedLeaf,
                            fontSize: 15.5,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),

              // Pipeline 1-tap action buttons
              _buildPipelineActionButtons(order, vm),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildProductRow(dynamic item) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        children: [
          ClipRRect(
            borderRadius: DesignTokens.borderRadiusMd,
            child: Container(
              width: 52,
              height: 52,
              color: AppColors.surfaceWarm,
              child: item.primaryImageUrl != null &&
                      item.primaryImageUrl!.isNotEmpty
                  ? CachedNetworkImage(
                      imageUrl: item.primaryImageUrl!,
                      fit: BoxFit.cover,
                    )
                  : const Icon(Icons.checkroom, color: AppColors.pineDeep),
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
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: 4),
                Row(
                  children: [
                    ConditionBadge(condition: item.condition, isCompact: true),
                    const Spacer(),
                    Text(
                      '${VndFormatter.format(item.unitPrice)} x ${item.quantity}',
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: AppColors.textMuted,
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

  Widget _buildPipelineActionButtons(OrderModel order, SellerOrderViewModel vm) {
    // 1. PAID -> 1-tap "Chuẩn bị hàng" (+ optional "Huỷ đơn")
    if (order.isPaid) {
      return Row(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          if (!order.cancellationRequested) ...[
            OutlinedButton(
              key: Key('btn_seller_cancel_order_${order.id}'),
              style: OutlinedButton.styleFrom(
                foregroundColor: AppColors.priceCrimson,
                side: const BorderSide(color: AppColors.priceCrimsonBorder),
                shape: const StadiumBorder(),
                padding:
                    const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
              ),
              onPressed: vm.isActionLoading
                  ? null
                  : () => _showSellerCancelDialog(order, vm),
              child: const Text(
                'Huỷ đơn',
                style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
              ),
            ),
            const SizedBox(width: 8),
          ],
          ElevatedButton.icon(
            key: Key('btn_seller_prepare_order_${order.id}'),
            icon: const Icon(Icons.inventory_2_outlined, size: 16),
            label: const Text(
              'Chuẩn bị hàng',
              style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold),
            ),
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.pineDeep,
              foregroundColor: AppColors.textLight,
              elevation: 0,
              shape: const StadiumBorder(),
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
            ),
            onPressed: vm.isActionLoading
                ? null
                : () async {
                    final updated = await vm.markPreparing(order.id);
                    if (!mounted) return;
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(
                        content: Text(
                          updated != null
                              ? 'Đã chuyển đơn #${order.orderCode} sang Đang chuẩn bị.'
                              : (vm.actionErrorMessage ??
                                  'Không thể cập nhật trạng thái đơn hàng.'),
                        ),
                      ),
                    );
                  },
          ),
        ],
      );
    }

    // 2. PREPARING -> 1-tap "Giao vận chuyển" (with popup tracking code) + optional "Huỷ đơn"
    if (order.isPreparing) {
      return Row(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          if (!order.cancellationRequested) ...[
            OutlinedButton(
              key: Key('btn_seller_cancel_order_${order.id}'),
              style: OutlinedButton.styleFrom(
                foregroundColor: AppColors.priceCrimson,
                side: const BorderSide(color: AppColors.priceCrimsonBorder),
                shape: const StadiumBorder(),
                padding:
                    const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
              ),
              onPressed: vm.isActionLoading
                  ? null
                  : () => _showSellerCancelDialog(order, vm),
              child: const Text(
                'Huỷ đơn',
                style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
              ),
            ),
            const SizedBox(width: 8),
          ],
          ElevatedButton.icon(
            key: Key('btn_seller_ship_order_${order.id}'),
            icon: const Icon(Icons.local_shipping_outlined, size: 16),
            label: const Text(
              'Giao vận chuyển',
              style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold),
            ),
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.ctaTerracotta,
              foregroundColor: AppColors.textLight,
              elevation: 0,
              shape: const StadiumBorder(),
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
            ),
            onPressed: vm.isActionLoading
                ? null
                : () async {
                    final shipped = await ShipOrderFormModal.show(
                      context,
                      orderId: order.id,
                      orderCode: order.orderCode,
                      onConfirmShip: ({
                        required carrierName,
                        String? trackingCode,
                        shippingNote,
                      }) async {
                        await vm.shipOrder(
                          order.id,
                          carrierName: carrierName,
                          trackingCode: trackingCode,
                          shippingNote: shippingNote,
                        );
                      },
                    );
                    if (shipped == true && mounted) {
                      ScaffoldMessenger.of(context).showSnackBar(
                        SnackBar(
                          content: Text(
                            'Đã bàn giao vận chuyển đơn #${order.orderCode} và chuyển sang tab Đang giao.',
                          ),
                        ),
                      );
                    }
                  },
          ),
        ],
      );
    }

    // 3. SHIPPED -> 1-tap "Đã giao hàng"
    if (order.isShipped) {
      return Row(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          ElevatedButton.icon(
            key: Key('btn_seller_deliver_order_${order.id}'),
            icon: const Icon(Icons.check_circle_outline, size: 16),
            label: const Text(
              'Đã giao hàng',
              style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold),
            ),
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.pineDeep,
              foregroundColor: AppColors.textLight,
              elevation: 0,
              shape: const StadiumBorder(),
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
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
                              ? 'Đã cập nhật đơn #${order.orderCode} sang Đã giao hàng.'
                              : (vm.actionErrorMessage ??
                                  'Không thể xác nhận đã giao hàng.'),
                        ),
                      ),
                    );
                  },
          ),
        ],
      );
    }

    // 4. DELIVERED / COMPLETED / CANCELLED -> Chi tiết
    return Row(
      mainAxisAlignment: MainAxisAlignment.end,
      children: [
        OutlinedButton(
          style: OutlinedButton.styleFrom(
            foregroundColor: AppColors.pineDeep,
            side: const BorderSide(color: AppColors.borderWarm),
            shape: const StadiumBorder(),
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
          ),
          onPressed: () async {
            await context.push(AppRoutes.sellerOrderDetailPath(order.id));
            if (mounted) {
              ref
                  .read(sellerOrderViewModelProvider)
                  .loadSellerOrders(refresh: true);
            }
          },
          child: const Text(
            'Chi tiết',
            style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
          ),
        ),
      ],
    );
  }

  Future<void> _showSellerCancelDialog(
    OrderModel order,
    SellerOrderViewModel vm,
  ) async {
    final reasonController = TextEditingController();
    final confirmedReason = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
          side: const BorderSide(color: AppColors.borderWarm),
        ),
        title: Text(
          'Hủy đơn #${order.orderCode}',
          style: AppTypography.headingSmall.copyWith(fontSize: 17),
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Toàn bộ số tiền thanh toán sẽ được hoàn trả 100% cho người mua. Vui lòng nhập lý do hủy đơn:',
              style: AppTypography.bodySmall.copyWith(color: AppColors.textMuted),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: reasonController,
              maxLines: 2,
              decoration: InputDecoration(
                filled: true,
                fillColor: AppColors.surfaceWarm,
                hintText: 'Ví dụ: Hết hàng, sản phẩm phát hiện lỗi...',
                border: OutlineInputBorder(
                  borderRadius: DesignTokens.borderRadiusMd,
                  borderSide: const BorderSide(color: AppColors.borderWarm),
                ),
              ),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('Đóng'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.priceCrimson,
              foregroundColor: AppColors.textLight,
              shape: const StadiumBorder(),
              elevation: 0,
            ),
            onPressed: () {
              final reason = reasonController.text.trim().isNotEmpty
                  ? reasonController.text.trim()
                  : 'Người bán chủ động hủy đơn hàng.';
              Navigator.pop(ctx, reason);
            },
            child: const Text('Xác nhận hủy'),
          ),
        ],
      ),
    );
    reasonController.dispose();

    if (confirmedReason == null || !mounted) return;
    final updated = await vm.cancelSellerOrder(
      order.id,
      cancelReason: confirmedReason,
    );
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          updated != null
              ? 'Đã hủy đơn #${order.orderCode} và gửi thông báo cho người mua.'
              : (vm.actionErrorMessage ?? 'Không thể hủy đơn hàng.'),
        ),
      ),
    );
  }
}
