import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/widgets/retro_design_primitives.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../../core/widgets/status_pill_badge.dart';
import '../models/order_model.dart';
import '../models/shipment_model.dart';
import '../viewmodels/buyer_order_view_model.dart';

/// M-OR-05: Shipment Tracking & Escrow Lifecycle Screen.
class ShipmentTrackingScreen extends ConsumerStatefulWidget {
  final int orderId;
  final OrderModel? initialOrder;

  const ShipmentTrackingScreen({
    super.key,
    required this.orderId,
    this.initialOrder,
  });

  @override
  ConsumerState<ShipmentTrackingScreen> createState() =>
      _ShipmentTrackingScreenState();
}

class _ShipmentTrackingScreenState
    extends ConsumerState<ShipmentTrackingScreen> {
  static const Color _latestHighlightGreen = Color(0xFF148F68);
  static const Color _pastDotColor = Color(0xFFB3C2BA);
  static const Color _connectorLineColor = Color(0xFFDAD1C6);
  static const Color _latestTimeColor = Color(0xFFD07A48);
  static const Color _pastTimeColor = Color(0xFF8F8378);

  Timer? _pollingTimer;
  bool _isPollingRequestInFlight = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (!mounted) return;
      final loaded = await ref
          .read(buyerOrderViewModelProvider)
          .loadOrderDetail(widget.orderId);
      if (!mounted) return;
      _syncPollingTimer(loaded ?? widget.initialOrder);
    });
  }

  @override
  void didUpdateWidget(covariant ShipmentTrackingScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.orderId != widget.orderId) {
      _stopPollingTimer();
      WidgetsBinding.instance.addPostFrameCallback((_) async {
        if (!mounted) return;
        final loaded = await ref
            .read(buyerOrderViewModelProvider)
            .loadOrderDetail(widget.orderId);
        if (!mounted) return;
        _syncPollingTimer(loaded ?? widget.initialOrder);
      });
    }
  }

  @override
  void dispose() {
    _stopPollingTimer();
    super.dispose();
  }

  void _stopPollingTimer() {
    _pollingTimer?.cancel();
    _pollingTimer = null;
  }

  bool _isTerminalTrackingStatus(OrderModel order) {
    final upper = order.orderStatus.trim().toUpperCase();
    return order.isDelivered ||
        order.isCompleted ||
        order.isCancelled ||
        order.isRefundPending ||
        upper == 'REFUNDED';
  }

  bool _shouldPollOrder(OrderModel? order) {
    if (order == null) return false;
    if (_isTerminalTrackingStatus(order)) return false;
    return order.isPreparing ||
        order.isShipping ||
        order.isPaid ||
        order.isConfirmed;
  }

  void _syncPollingTimer(OrderModel? order) {
    if (!mounted) {
      _stopPollingTimer();
      return;
    }

    if (!_shouldPollOrder(order)) {
      _stopPollingTimer();
      return;
    }

    if (_pollingTimer != null && _pollingTimer!.isActive) {
      return;
    }

    _pollingTimer = Timer.periodic(const Duration(seconds: 2), (_) async {
      if (!mounted) {
        _stopPollingTimer();
        return;
      }
      if (_isPollingRequestInFlight) return;
      _isPollingRequestInFlight = true;
      try {
        final latest = await ref
            .read(buyerOrderViewModelProvider)
            .loadOrderDetail(widget.orderId, silent: true);
        if (!mounted) {
          _stopPollingTimer();
          return;
        }
        if (latest != null && !_shouldPollOrder(latest)) {
          _stopPollingTimer();
        }
      } finally {
        _isPollingRequestInFlight = false;
      }
    });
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

  String _resolveCarrierName(OrderModel order) {
    final rawCarrier = order.shipment?.carrierName.trim() ?? '';
    if (rawCarrier.isNotEmpty && rawCarrier != 'Đang chuẩn bị vận chuyển') {
      return rawCarrier;
    }
    final method = (order.shippingMethod ?? '').trim().toUpperCase();
    if (method == 'EXPRESS') {
      return 'Ahamove Hỏa Tốc';
    }
    if (method == 'FAST') {
      return 'Giao Hàng Nhanh (GHN)';
    }
    return rawCarrier.isNotEmpty ? rawCarrier : 'Đang kết nối vận chuyển';
  }

  String? _resolveValidTrackingCode(OrderModel order) {
    final raw = order.shipment?.trackingCode.trim() ?? '';
    if (raw.isEmpty || raw.toUpperCase() == 'CHƯA CẬP NHẬT') {
      return null;
    }
    return raw;
  }

  List<ShipmentTimelineEventModel> _resolveTrackingEvents(OrderModel order) {
    if (order.trackingEvents.isNotEmpty) {
      return order.trackingEvents;
    }
    final shipmentEvents = order.shipment?.timelineEvents ?? const [];
    if (shipmentEvents.isNotEmpty) {
      return shipmentEvents;
    }
    final completedFallback = order
        .buildFullLifecycleTimeline()
        .where((e) => e.isCompleted)
        .toList()
        .reversed
        .toList();
    return completedFallback.isNotEmpty
        ? completedFallback
        : order.buildFullLifecycleTimeline().reversed.toList();
  }

  String? _resolveEventTime(ShipmentTimelineEventModel event) {
    final formatted = event.time?.trim();
    if (formatted != null && formatted.isNotEmpty) {
      return formatted;
    }
    if (event.timestamp != null) {
      return _formatTimestamp(event.timestamp!);
    }
    return null;
  }

  Future<void> _copyTrackingCode(String trackingCode) async {
    await Clipboard.setData(ClipboardData(text: trackingCode));
    if (!mounted) return;
    final messenger = ScaffoldMessenger.of(context);
    messenger.hideCurrentSnackBar();
    messenger.showSnackBar(
      SnackBar(
        content: Text('Đã sao chép mã vận đơn $trackingCode'),
        duration: const Duration(seconds: 2),
        behavior: SnackBarBehavior.floating,
        showCloseIcon: true,
        closeIconColor: Colors.white,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(buyerOrderViewModelProvider);
    final OrderModel? order =
        (vm.selectedOrder != null && vm.selectedOrder!.id == widget.orderId)
            ? vm.selectedOrder
            : (widget.initialOrder != null &&
                    widget.initialOrder!.id == widget.orderId
                ? widget.initialOrder
                : null);

    if (order != null) {
      if (_shouldPollOrder(order) &&
          (_pollingTimer == null || !_pollingTimer!.isActive)) {
        _syncPollingTimer(order);
      } else if (!_shouldPollOrder(order) && _pollingTimer != null) {
        _stopPollingTimer();
      }
    }

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        title: Text(
          order != null ? 'Vận đơn ${order.orderCode}' : 'Theo dõi vận đơn',
        ),
        elevation: 0,
      ),
      body: SafeArea(
        child: vm.isActionLoading && order == null
            ? const Center(
                child: CircularProgressIndicator(color: AppColors.ctaTerracotta),
              )
            : order != null
                ? RefreshIndicator(
                    color: AppColors.ctaTerracotta,
                    onRefresh: () => ref
                        .read(buyerOrderViewModelProvider)
                        .loadOrderDetail(widget.orderId),
                    child: _buildTrackingBody(order),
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

  Widget _buildTrackingBody(OrderModel order) {
    final carrier = _resolveCarrierName(order);
    final validTrackingCode = _resolveValidTrackingCode(order);
    final trackingCodeDisplay = validTrackingCode ?? 'CHƯA CẬP NHẬT';
    final events = _resolveTrackingEvents(order);

    return ListView(
      padding: const EdgeInsets.all(DesignTokens.spaceMd),
      children: [
        // 1. Carrier & Tracking Code Spotlight Card
        RetroPineSpotlightContainer(
          padding: const EdgeInsets.all(DesignTokens.spaceLg),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    width: 44,
                    height: 44,
                    decoration: BoxDecoration(
                      color: AppColors.creamBadgeBg.withValues(alpha: 0.16),
                      shape: BoxShape.circle,
                      border: Border.all(
                        color: AppColors.creamBadgeBg.withValues(alpha: 0.3),
                      ),
                    ),
                    child: const Icon(
                      Icons.local_shipping_outlined,
                      color: AppColors.creamBadgeBg,
                      size: 22,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          carrier,
                          style: AppTypography.headingSmall.copyWith(
                            fontSize: 16,
                            color: Colors.white,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Flexible(
                              child: Text(
                                'Mã vận đơn: $trackingCodeDisplay',
                                style: const TextStyle(
                                  fontWeight: FontWeight.w700,
                                  fontSize: 12.5,
                                  color: AppColors.creamBadgeBg,
                                ),
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                            if (validTrackingCode != null) ...[
                              const SizedBox(width: 6),
                              Tooltip(
                                message: 'Sao chép mã vận đơn',
                                child: InkWell(
                                  onTap: () =>
                                      _copyTrackingCode(validTrackingCode),
                                  borderRadius: BorderRadius.circular(6),
                                  child: Container(
                                    padding: const EdgeInsets.symmetric(
                                      horizontal: 6,
                                      vertical: 3,
                                    ),
                                    decoration: BoxDecoration(
                                      color:
                                          Colors.white.withValues(alpha: 0.14),
                                      borderRadius: BorderRadius.circular(6),
                                      border: Border.all(
                                        color: Colors.white
                                            .withValues(alpha: 0.22),
                                      ),
                                    ),
                                    child: const Icon(
                                      Icons.copy_rounded,
                                      size: 13,
                                      color: AppColors.creamBadgeBg,
                                    ),
                                  ),
                                ),
                              ),
                            ],
                          ],
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 8),
                  StatusPillBadge(status: order.orderStatus, isCompact: true),
                ],
              ),
              const SizedBox(height: 14),
              Container(
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.10),
                  borderRadius: DesignTokens.borderRadiusMd,
                  border: Border.all(
                    color: Colors.white.withValues(alpha: 0.16),
                  ),
                ),
                child: const Row(
                  children: [
                    Icon(
                      Icons.shield_outlined,
                      color: AppColors.starGold,
                      size: 18,
                    ),
                    SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'izithrift Đảm Bảo tạm giữ tiền an toàn cho đến khi giao phát thành công.',
                        style: TextStyle(
                          color: AppColors.creamBadgeBg,
                          fontSize: 11.5,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),

        const SizedBox(height: DesignTokens.spaceLg),

        // 2. Timeline Milestones Card
        Container(
          padding: const EdgeInsets.all(DesignTokens.spaceLg),
          decoration: BoxDecoration(
            color: AppColors.surfaceCard,
            borderRadius: DesignTokens.borderRadiusBanner,
            border: Border.all(color: AppColors.borderWarm),
            boxShadow: DesignTokens.cardElevation,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Hành trình đơn hàng & izithrift Đảm Bảo',
                style: AppTypography.headingSmall.copyWith(
                  fontSize: 15.5,
                  color: AppColors.pineDeep,
                ),
              ),
              const SizedBox(height: DesignTokens.spaceLg),
              if (order.isPreparing)
                _buildWaitingPickupStep(hasNextStep: events.isNotEmpty),
              ...List.generate(events.length, (i) {
                final ev = events[i];
                final isLatest = i == 0;
                final isLast = i == events.length - 1;
                return _buildTimelineStep(
                  ev,
                  isLatest: isLatest,
                  isLast: isLast,
                );
              }),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildWaitingPickupStep({required bool hasNextStep}) {
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SizedBox(
            width: 24,
            child: Column(
              children: [
                const SizedBox(height: 3),
                Container(
                  width: 14,
                  height: 14,
                  decoration: BoxDecoration(
                    color: AppColors.surfaceCard,
                    shape: BoxShape.circle,
                    border: Border.all(
                      color: const Color(0xFFC5BCB2),
                      width: 2,
                    ),
                  ),
                ),
                if (hasNextStep)
                  Expanded(
                    child: Container(
                      width: 2,
                      margin: const EdgeInsets.only(top: 2),
                      color: _connectorLineColor.withValues(alpha: 0.75),
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Padding(
              padding: EdgeInsets.only(bottom: hasNextStep ? 18 : 4),
              child: const Text(
                'Đang chờ đơn vị vận chuyển đến lấy hàng',
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  fontStyle: FontStyle.italic,
                  color: Color(0xFF9E9489),
                  height: 1.35,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildTimelineStep(
    ShipmentTimelineEventModel event, {
    required bool isLatest,
    required bool isLast,
  }) {
    final location = event.location?.trim();
    final displayTime = _resolveEventTime(event);

    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SizedBox(
            width: 24,
            child: Column(
              children: [
                if (isLatest)
                  Container(
                    width: 24,
                    height: 24,
                    decoration: BoxDecoration(
                      color: _latestHighlightGreen.withValues(alpha: 0.16),
                      shape: BoxShape.circle,
                    ),
                    alignment: Alignment.center,
                    child: Container(
                      width: 16,
                      height: 16,
                      decoration: const BoxDecoration(
                        color: _latestHighlightGreen,
                        shape: BoxShape.circle,
                      ),
                      child: const Icon(
                        Icons.check_rounded,
                        size: 11,
                        color: Colors.white,
                      ),
                    ),
                  )
                else
                  Padding(
                    padding: const EdgeInsets.only(top: 3),
                    child: Container(
                      width: 14,
                      height: 14,
                      decoration: BoxDecoration(
                        color: event.isCompleted
                            ? _pastDotColor
                            : AppColors.surfaceCard,
                        shape: BoxShape.circle,
                        border: Border.all(
                          color: _pastDotColor,
                          width: 2,
                        ),
                      ),
                    ),
                  ),
                if (!isLast)
                  Expanded(
                    child: Container(
                      width: 2,
                      margin: const EdgeInsets.only(top: 2),
                      color: isLatest
                          ? _latestHighlightGreen.withValues(alpha: 0.35)
                          : _connectorLineColor,
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Padding(
              padding: EdgeInsets.only(bottom: isLast ? 4 : 20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    event.title,
                    style: TextStyle(
                      fontWeight: isLatest ? FontWeight.w800 : FontWeight.w700,
                      fontSize: isLatest ? 14 : 13.5,
                      color: isLatest
                          ? _latestHighlightGreen
                          : AppColors.textCharcoal,
                      height: 1.3,
                    ),
                  ),
                  if (event.description.trim().isNotEmpty) ...[
                    const SizedBox(height: 3),
                    Text(
                      event.description.trim(),
                      style: AppTypography.bodySmall.copyWith(
                        color: isLatest
                            ? AppColors.textCharcoal
                            : AppColors.textMuted,
                        fontSize: 12.5,
                        height: 1.38,
                      ),
                    ),
                  ],
                  if (location != null && location.isNotEmpty) ...[
                    const SizedBox(height: 4),
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Padding(
                          padding: const EdgeInsets.only(top: 1.5),
                          child: Icon(
                            Icons.location_on_outlined,
                            size: 13.5,
                            color: isLatest
                                ? _latestHighlightGreen
                                : AppColors.textMuted,
                          ),
                        ),
                        const SizedBox(width: 4),
                        Expanded(
                          child: Text(
                            location,
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w600,
                              color: isLatest
                                  ? AppColors.pineDeep
                                  : AppColors.textMuted,
                              height: 1.3,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                  if (displayTime != null) ...[
                    const SizedBox(height: 4),
                    Text(
                      displayTime,
                      style: TextStyle(
                        fontSize: 11.5,
                        color: isLatest ? _latestTimeColor : _pastTimeColor,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
