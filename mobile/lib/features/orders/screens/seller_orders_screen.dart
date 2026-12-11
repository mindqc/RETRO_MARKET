import 'dart:async';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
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
import '../models/order_model.dart';
import '../viewmodels/seller_order_view_model.dart';

/// M-SL-05: Seller Orders Management Screen backed 100% by real API
/// Tabs: Chuẩn bị hàng -> Đang giao -> Đã giao -> Hoàn thành -> Đã hủy
/// 1-tap progression: "Đã chuẩn bị & Gửi vận chuyển" (PREPARING -> SHIPPING) -> "Xác nhận đã giao (Demo Shipper)" (SHIPPING -> DELIVERED).
class SellerOrdersScreen extends ConsumerStatefulWidget {
  final String initialTab;
  final int? highlightOrderId;

  const SellerOrdersScreen({
    super.key,
    this.initialTab = 'PREPARING',
    this.highlightOrderId,
  });

  @override
  ConsumerState<SellerOrdersScreen> createState() => _SellerOrdersScreenState();
}

class _SellerOrdersScreenState extends ConsumerState<SellerOrdersScreen>
    with SingleTickerProviderStateMixin {
  static const Color _fastForwardColor = Color(0xFFF45D22);

  late TabController _tabController;
  final ScrollController _listScrollController = ScrollController();
  final Map<int, GlobalKey> _orderCardKeys = <int, GlobalKey>{};
  final Map<int, String> _fastForwardStatusByOrderId = <int, String>{};
  int? _highlightedOrderId;
  bool _hasScrolledToHighlightedOrder = false;
  Timer? _highlightClearTimer;
  bool _isDisposed = false;

  static const List<Map<String, String>> _sellerTabs = [
    {'key': 'PREPARING', 'label': 'Chuẩn bị hàng'},
    {'key': 'SHIPPING', 'label': 'Đang giao'},
    {'key': 'DELIVERED', 'label': 'Đã giao'},
    {'key': 'COMPLETED', 'label': 'Hoàn thành'},
    {'key': 'CANCELLED,REFUNDED,REFUND_PENDING', 'label': 'Đã hủy'},
  ];

  String _normalizeInitialTab(String raw) {
    final upper = raw.trim().toUpperCase();
    if (upper == 'SHIPPED' || upper == 'SHIPPING') return 'SHIPPING';
    if (upper == 'DELIVERED') return 'DELIVERED';
    if (upper == 'COMPLETED') return 'COMPLETED';
    if (upper == 'CANCELLED' ||
        upper == 'REFUNDED' ||
        upper == 'REFUND_PENDING' ||
        upper == 'CANCEL_REQUESTED' ||
        upper == 'CANCELLED,REFUNDED,REFUND_PENDING') {
      return 'CANCELLED,REFUNDED,REFUND_PENDING';
    }
    return 'PREPARING';
  }

  @override
  void initState() {
    super.initState();
    _highlightedOrderId = widget.highlightOrderId;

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
        ref
            .read(sellerOrderViewModelProvider)
            .switchTab(key, forceRefresh: true);
      }
    });

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref
          .read(sellerOrderViewModelProvider)
          .loadSellerOrders(
            tab: _sellerTabs[initialIndex]['key'],
            refresh: true,
          );
    });
  }

  @override
  void didUpdateWidget(covariant SellerOrdersScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.highlightOrderId != widget.highlightOrderId) {
      _highlightClearTimer?.cancel();
      _highlightedOrderId = widget.highlightOrderId;
      _hasScrolledToHighlightedOrder = false;
    }
    if (oldWidget.initialTab != widget.initialTab) {
      final normalizedTab = _normalizeInitialTab(widget.initialTab);
      final targetIndex =
          _sellerTabs.indexWhere((t) => t['key'] == normalizedTab);
      if (targetIndex >= 0 && targetIndex != _tabController.index) {
        _tabController.animateTo(targetIndex);
      }
    }
  }

  @override
  void dispose() {
    _isDisposed = true;
    _highlightClearTimer?.cancel();
    _listScrollController.dispose();
    _tabController.dispose();
    super.dispose();
  }

  void _startHighlightFadeTimer() {
    _highlightClearTimer?.cancel();
    _highlightClearTimer = Timer(const Duration(seconds: 5), () {
      if (_isDisposed || !mounted) return;
      setState(() {
        _highlightedOrderId = null;
      });
    });
  }

  void _scheduleScrollToHighlightedOrder(List<OrderModel> visibleOrders) {
    final targetId = _highlightedOrderId;
    if (targetId == null || _hasScrolledToHighlightedOrder) return;

    final targetIndex = visibleOrders.indexWhere((o) => o.id == targetId);
    if (targetIndex < 0) return;

    _hasScrolledToHighlightedOrder = true;

    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (_isDisposed || !mounted) return;

      final existingContext = _orderCardKeys[targetId]?.currentContext;
      if (existingContext != null && existingContext.mounted) {
        await Scrollable.ensureVisible(
          existingContext,
          duration: const Duration(milliseconds: 420),
          curve: Curves.easeOutCubic,
          alignment: 0.12,
        );
        _startHighlightFadeTimer();
        return;
      }

      if (_listScrollController.hasClients) {
        final maxExtent = _listScrollController.position.maxScrollExtent;
        final estimatedOffset = (targetIndex * 240.0).clamp(0.0, maxExtent);
        await _listScrollController.animateTo(
          estimatedOffset,
          duration: const Duration(milliseconds: 360),
          curve: Curves.easeOutCubic,
        );
        if (_isDisposed || !mounted) return;
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (_isDisposed || !mounted) return;
          final builtContext = _orderCardKeys[targetId]?.currentContext;
          if (builtContext != null && builtContext.mounted) {
            Scrollable.ensureVisible(
              builtContext,
              duration: const Duration(milliseconds: 280),
              curve: Curves.easeOutCubic,
              alignment: 0.12,
            );
          }
          _startHighlightFadeTimer();
        });
      } else {
        _startHighlightFadeTimer();
      }
    });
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
    if (_fastForwardStatusByOrderId.containsKey(order.id)) return;

    OrderModel current = order;
    if (mounted) {
      setState(() {
        _fastForwardStatusByOrderId[order.id] =
            _progressLabelForStep(current.trackingStep);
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
          _fastForwardStatusByOrderId[order.id] =
              _progressLabelForStep(current.trackingStep);
        });

        await Future<void>.delayed(const Duration(seconds: 3));
      }
    } finally {
      if (!_isDisposed && mounted) {
        setState(() {
          _fastForwardStatusByOrderId.remove(order.id);
        });
      }
    }

    if (_isDisposed || !mounted) return;

    if (delivered) {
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
    final activeTabKey = _sellerTabs[_tabController.index]['key']!;
    final visibleOrders =
        orders.where((o) => vm.matchesTab(o, activeTabKey)).toList();

    if (visibleOrders.isEmpty) {
      return RetroEmptyStateView(
        title: 'Không có đơn bán',
        message: 'Tiệm của bạn chưa có đơn bán nào trong mục này.',
        actionLabel: 'Làm mới',
        onAction: () => ref
            .read(sellerOrderViewModelProvider)
            .loadSellerOrders(tab: activeTabKey, refresh: true),
      );
    }

    _scheduleScrollToHighlightedOrder(visibleOrders);

    return ListView.separated(
      controller: _listScrollController,
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      itemCount: visibleOrders.length,
      separatorBuilder: (_, _) => const SizedBox(height: DesignTokens.spaceMd),
      itemBuilder: (context, index) {
        final order = visibleOrders[index];
        return _buildSellerOrderCard(order, vm);
      },
    );
  }

  Widget _buildSellerOrderCard(OrderModel order, SellerOrderViewModel vm) {
    final shipment = order.shipment;
    final isHighlighted = _highlightedOrderId == order.id;
    final cardKey = _orderCardKeys.putIfAbsent(order.id, () => GlobalKey());

    return AnimatedContainer(
      key: cardKey,
      duration: const Duration(milliseconds: 350),
      curve: Curves.easeOut,
      decoration: BoxDecoration(
        color: isHighlighted ? const Color(0xFFFFF6EE) : AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: isHighlighted ? AppColors.ctaTerracotta : AppColors.borderWarm,
          width: isHighlighted ? 2.2 : 1.0,
        ),
        boxShadow: isHighlighted
            ? [
                BoxShadow(
                  color: AppColors.ctaTerracotta.withValues(alpha: 0.22),
                  blurRadius: 14,
                  offset: const Offset(0, 4),
                ),
              ]
            : DesignTokens.cardElevation,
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
                      color: RoleIdentityStyle.buyer.background,
                      shape: BoxShape.circle,
                      border: Border.all(color: RoleIdentityStyle.buyer.border),
                    ),
                    child: Icon(
                      RoleIdentityStyle.buyer.icon,
                      size: 17,
                      color: RoleIdentityStyle.buyer.foreground,
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            const RoleBadgePill.buyer(label: 'Khách mua'),
                            const SizedBox(width: 6),
                            Expanded(
                              child: Text(
                                order.buyerName,
                                style: AppTypography.headingSmall.copyWith(
                                  fontSize: 14,
                                  color: RoleIdentityStyle.buyer.foreground,
                                ),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 2),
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

              if (!order.isCancelled && !order.isRefundPending) ...[
                const SizedBox(height: 10),
                _buildOrderLifecycleStepper(order),
              ],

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
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 8,
                      vertical: 4,
                    ),
                    decoration: BoxDecoration(
                      color: order.isCod
                          ? AppColors.creamBadgeSoft
                          : AppColors.surfaceWarm,
                      borderRadius: DesignTokens.borderRadiusFull,
                      border: Border.all(
                        color: order.isCod
                            ? AppColors.creamBadgeBorder
                            : AppColors.borderSubtle,
                      ),
                    ),
                    child: Text(
                      order.isCod ? 'COD' : 'VietQR',
                      style: AppTypography.caption.copyWith(
                        fontSize: 11,
                        fontWeight: FontWeight.w700,
                        color: order.isCod
                            ? AppColors.creamBadgeText
                            : AppColors.pineDeep,
                      ),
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
              child: _buildItemThumbnail(item.primaryImageUrl as String?),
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
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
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
                const SizedBox(height: 4),
                Text(
                  stages[index],
                  textAlign: TextAlign.center,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 9.5,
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

  Widget _buildPipelineActionButtons(OrderModel order, SellerOrderViewModel vm) {
    // 1. PREPARING (hoặc PAID/CONFIRMED) -> "Đã chuẩn bị & Gửi vận chuyển" (PREPARING -> SHIPPING)
    if (order.isPreparing || order.isPaid || order.isConfirmed) {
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
          Flexible(
            child: ElevatedButton.icon(
              key: Key('btn_seller_ship_order_${order.id}'),
              icon: const Icon(Icons.local_shipping_outlined, size: 16),
              label: const Text(
                'Đã chuẩn bị & Gửi vận chuyển',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.ctaTerracotta,
                foregroundColor: AppColors.textLight,
                elevation: 0,
                shape: const StadiumBorder(),
                padding:
                    const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
              ),
              onPressed: vm.isActionLoading
                  ? null
                  : () async {
                      final updated = await vm.shipOrder(order.id);
                      if (!mounted) return;
                      final messenger = ScaffoldMessenger.of(context);
                      messenger.hideCurrentSnackBar();
                      messenger.showSnackBar(
                        SnackBar(
                          content: Text(
                            updated != null
                                ? 'Đã chuyển đơn #${order.orderCode} sang Đang giao.'
                                : (vm.actionErrorMessage ??
                                    'Không thể cập nhật trạng thái vận chuyển.'),
                          ),
                          showCloseIcon: true,
                          closeIconColor: Colors.white,
                          duration: const Duration(seconds: 3),
                        ),
                      );
                    },
            ),
          ),
        ],
      );
    }

    // 2. SHIPPING -> Duy nhất 1 nút "Tua nhanh giao hàng (Demo)" tự động chạy các chặng kho
    if (order.isShipping) {
      final fastForwardLabel = _fastForwardStatusByOrderId[order.id];
      final isFastForwarding = fastForwardLabel != null;

      return Row(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          Flexible(
            child: ElevatedButton.icon(
              key: Key('btn_seller_fast_forward_${order.id}'),
              icon: isFastForwarding
                  ? const SizedBox(
                      width: 14,
                      height: 14,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : const Icon(Icons.fast_forward_rounded, size: 17),
              label: Text(
                fastForwardLabel ?? 'Tua nhanh giao hàng (Demo)',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.bold,
                ),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: _fastForwardColor,
                foregroundColor: Colors.white,
                disabledBackgroundColor:
                    _fastForwardColor.withValues(alpha: 0.72),
                disabledForegroundColor: Colors.white,
                elevation: 0,
                shape: const StadiumBorder(),
                padding:
                    const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
              ),
              onPressed: (isFastForwarding || vm.isActionLoading)
                  ? null
                  : () => _runFastForwardDelivery(order, vm),
            ),
          ),
        ],
      );
    }

    // 3. DELIVERED -> Chờ người mua xác nhận + Chi tiết
    if (order.isDelivered) {
      return Row(
        children: [
          const Expanded(
            child: Text(
              'Chờ khách xác nhận (tự hoàn thành sau 3 ngày)',
              style: TextStyle(
                fontSize: 11.5,
                color: AppColors.textMuted,
                fontWeight: FontWeight.w600,
              ),
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
            ),
          ),
          const SizedBox(width: 8),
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

    // 4. COMPLETED -> Trạng thái giải ngân Escrow + Chi tiết
    if (order.isCompleted) {
      final bool isReleased = order.isEscrowReleased;
      final Color statusColor =
          isReleased ? AppColors.verifiedLeaf : const Color(0xFFD97706);
      final IconData statusIcon = isReleased
          ? Icons.verified_rounded
          : Icons.hourglass_top_rounded;
      final String statusText = isReleased
          ? (order.isCod
              ? 'COD • Đã cộng doanh số'
              : 'Đã giải ngân vào ví & cộng doanh số')
          : 'Đang tạm giữ • Chờ giải ngân';

      return Row(
        children: [
          Expanded(
            child: Row(
              children: [
                Icon(
                  statusIcon,
                  size: 15,
                  color: statusColor,
                ),
                const SizedBox(width: 5),
                Flexible(
                  child: Text(
                    statusText,
                    style: TextStyle(
                      fontSize: 11.5,
                      color: statusColor,
                      fontWeight: FontWeight.w700,
                    ),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 8),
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

    // 5. CANCELLED / REFUNDED -> Chi tiết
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
