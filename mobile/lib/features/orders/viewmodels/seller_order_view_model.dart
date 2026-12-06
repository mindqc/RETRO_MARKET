import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/network/api_envelope.dart';
import '../../../core/state/base_view_model.dart';
import '../../seller/viewmodels/seller_hub_view_model.dart';
import '../models/order_model.dart';
import '../repositories/order_fulfillment_repository.dart';

/// ViewModel managing Seller Order Fulfillment pipeline, shipment updates, and cancel requests (M-SL-05..07).
class SellerOrderViewModel extends BaseViewModel<PaginatedResponse<OrderModel>> {
  final OrderFulfillmentRepository repository;
  final VoidCallback? onSellerMetricsChanged;

  String currentTab = 'PREPARING';
  OrderModel? selectedOrder;
  bool isActionLoading = false;
  String? actionErrorMessage;

  int _loadRequestSeq = 0;
  final Set<int> _observedCompletedOrderIds = <int>{};

  SellerOrderViewModel({
    required this.repository,
    this.onSellerMetricsChanged,
  });

  bool _isPreparingTab(String tab) {
    final upper = tab.trim().toUpperCase();
    return upper == 'PREPARING' ||
        upper == 'PAID' ||
        upper == 'CONFIRMED' ||
        upper == 'PREPARING,PAID,CONFIRMED';
  }

  /// Strict client-side filter ensuring orders never appear in the wrong status tab.
  bool matchesTab(OrderModel order, String tab) {
    final upper = tab.trim().toUpperCase();
    if (upper == 'ALL' || upper.isEmpty) return true;

    if (_isPreparingTab(upper)) {
      // Strictly only PREPARING orders (never SHIPPING/SHIPPED/DELIVERED/COMPLETED/CANCELLED)
      return order.isPreparing && !order.isShipping;
    }
    if (upper == 'SHIPPING' || upper == 'SHIPPED') {
      return order.isShipping;
    }
    if (upper == 'DELIVERED') {
      return order.isDelivered;
    }
    if (upper == 'COMPLETED') {
      return order.isCompleted;
    }
    if (upper.contains('CANCELLED') || upper.contains('REFUND')) {
      return order.isCancelled ||
          order.isRefundPending ||
          order.orderStatus == 'REFUNDED';
    }

    return order.orderStatus == upper;
  }

  void _syncCompletedOrdersSignal(Iterable<OrderModel> orders) {
    bool foundNewCompleted = false;
    for (final order in orders) {
      if (order.isCompleted && _observedCompletedOrderIds.add(order.id)) {
        foundNewCompleted = true;
      }
    }
    if (foundNewCompleted) {
      onSellerMetricsChanged?.call();
    }
  }

  /// Loads seller store orders according to tab filter with stale-response protection
  Future<void> loadSellerOrders({
    String? tab,
    bool refresh = false,
    bool silent = false,
  }) async {
    if (tab != null) {
      currentTab = tab;
    }

    final int requestSeq = ++_loadRequestSeq;
    final String requestedTab = currentTab;

    if (!silent) {
      setLoading();
    }

    try {
      final statusFilter = requestedTab == 'ALL' ? null : requestedTab;
      final result =
          await repository.fetchSellerOrders(status: statusFilter, page: 1);

      // Ignore stale responses if the user switched tabs or triggered a newer reload
      if (isDisposed || requestSeq != _loadRequestSeq) return;

      _syncCompletedOrdersSignal(result.items);

      final filteredItems =
          result.items.where((o) => matchesTab(o, requestedTab)).toList();

      if (filteredItems.isEmpty) {
        setEmpty('Tiệm của bạn chưa có đơn bán nào trong mục này.');
      } else {
        setSuccess(
          PaginatedResponse(
            items: filteredItems,
            meta: result.meta,
          ),
        );
      }
    } catch (e) {
      if (isDisposed || requestSeq != _loadRequestSeq) return;
      if (!silent) {
        setError('Không thể tải danh sách đơn bán: $e');
      }
    }
  }

  /// Switches active tab in seller orders and always fetches fresh server data
  void switchTab(String newTab, {bool forceRefresh = true}) {
    if (currentTab == newTab && !forceRefresh) return;
    currentTab = newTab;
    notifyListeners();
    loadSellerOrders(tab: newTab, refresh: true);
  }

  /// Loads full details of a specific seller order
  Future<OrderModel?> loadOrderDetail(int orderId) async {
    isActionLoading = true;
    actionErrorMessage = null;
    notifyListeners();

    try {
      final order = await repository.fetchOrderDetail(orderId);
      selectedOrder = order;
      _syncCompletedOrdersSignal([order]);
      isActionLoading = false;
      notifyListeners();
      return order;
    } catch (e) {
      isActionLoading = false;
      actionErrorMessage = 'Không thể tải chi tiết đơn bán: $e';
      notifyListeners();
      return null;
    }
  }

  /// Transitions order from PAID/CONFIRMED -> PREPARING (M-SL-06)
  Future<OrderModel?> markPreparing(int orderId) async {
    isActionLoading = true;
    actionErrorMessage = null;
    notifyListeners();

    try {
      final updated = await repository.markOrderPreparing(orderId);
      selectedOrder = updated;
      _updateOrderInList(updated);
      onSellerMetricsChanged?.call();
      isActionLoading = false;
      notifyListeners();
      return updated;
    } catch (e) {
      isActionLoading = false;
      actionErrorMessage = 'Lỗi chuyển trạng thái chuẩn bị: $e';
      notifyListeners();
      return null;
    }
  }

  /// Transitions order from PREPARING -> SHIPPING (M-SL-07).
  /// Immediately removes the order from the PREPARING tab list and refreshes fresh server state.
  Future<OrderModel?> shipOrder(
    int orderId, {
    String? carrierName,
    String? trackingCode,
    String? shippingNote,
    bool rethrowOnError = false,
  }) async {
    isActionLoading = true;
    actionErrorMessage = null;
    notifyListeners();

    try {
      final updated = await repository.shipOrder(
        orderId,
        carrierName: carrierName,
        trackingCode: trackingCode,
        shippingNote: shippingNote,
      );
      selectedOrder = updated;
      if (!matchesTab(updated, currentTab)) {
        _removeOrderFromList(orderId);
      } else {
        _updateOrderInList(updated);
      }
      onSellerMetricsChanged?.call();
      isActionLoading = false;
      notifyListeners();

      // Re-sync active tab cleanly with backend after immediate local removal
      await loadSellerOrders(tab: currentTab, refresh: true, silent: true);
      return updated;
    } catch (e) {
      isActionLoading = false;
      actionErrorMessage = 'Lỗi xác nhận gửi vận chuyển: $e';
      notifyListeners();
      if (rethrowOnError) rethrow;
      return null;
    }
  }

  /// Advances shipping tracking step by 1 (POST /api/v1/orders/{id}/advance-tracking).
  /// Returns the updated OrderModel (which auto-transitions to DELIVERED at step 5), or null on error.
  Future<OrderModel?> advanceTrackingStep(int orderId) async {
    actionErrorMessage = null;

    try {
      final updated = await repository.advanceOrderTracking(orderId);
      if (selectedOrder != null && selectedOrder!.id == orderId) {
        selectedOrder = updated;
      }
      if (!matchesTab(updated, currentTab)) {
        _removeOrderFromList(orderId);
      } else {
        _updateOrderInList(updated);
      }
      if (updated.isDelivered) {
        onSellerMetricsChanged?.call();
      }
      notifyListeners();
      return updated;
    } catch (e) {
      actionErrorMessage = 'Lỗi cập nhật chặng vận chuyển: $e';
      notifyListeners();
      return null;
    }
  }

  /// Transitions order from SHIPPING/SHIPPED -> DELIVERED (M-SL-06 / OF-04)
  Future<OrderModel?> markDelivered(int orderId) async {
    isActionLoading = true;
    actionErrorMessage = null;
    notifyListeners();

    try {
      final updated = await repository.markOrderDelivered(orderId);
      selectedOrder = updated;
      if (!matchesTab(updated, currentTab)) {
        _removeOrderFromList(orderId);
      } else {
        _updateOrderInList(updated);
      }
      onSellerMetricsChanged?.call();
      isActionLoading = false;
      notifyListeners();
      return updated;
    } catch (e) {
      isActionLoading = false;
      actionErrorMessage = 'Lỗi xác nhận đã giao hàng: $e';
      notifyListeners();
      return null;
    }
  }

  /// Seller cancels order before shipping with cancel_reason
  Future<OrderModel?> cancelSellerOrder(
    int orderId, {
    required String cancelReason,
  }) async {
    isActionLoading = true;
    actionErrorMessage = null;
    notifyListeners();

    try {
      final updated = await repository.cancelSellerOrder(
        orderId,
        cancelReason: cancelReason,
      );
      selectedOrder = updated;
      if (!matchesTab(updated, currentTab)) {
        _removeOrderFromList(orderId);
      } else {
        _updateOrderInList(updated);
      }
      onSellerMetricsChanged?.call();
      isActionLoading = false;
      notifyListeners();
      return updated;
    } catch (e) {
      isActionLoading = false;
      actionErrorMessage = 'Lỗi hủy đơn hàng: $e';
      notifyListeners();
      return null;
    }
  }

  /// Seller responds to buyer's cancellation request (APPROVE or REJECT) (DEC-06 / DEC-07)
  Future<OrderModel?> respondCancelRequest(
    int orderId, {
    required String action, // 'APPROVE' or 'REJECT'
    String? reason,
  }) async {
    isActionLoading = true;
    actionErrorMessage = null;
    notifyListeners();

    try {
      final updated = await repository.respondToCancelRequest(
        orderId,
        action: action,
        reason: reason,
      );
      selectedOrder = updated;
      if (!matchesTab(updated, currentTab)) {
        _removeOrderFromList(orderId);
      } else {
        _updateOrderInList(updated);
      }
      onSellerMetricsChanged?.call();
      isActionLoading = false;
      notifyListeners();
      return updated;
    } catch (e) {
      isActionLoading = false;
      actionErrorMessage = 'Lỗi phản hồi yêu cầu hủy: $e';
      notifyListeners();
      return null;
    }
  }

  void _updateOrderInList(OrderModel updated) {
    if (!matchesTab(updated, currentTab)) {
      _removeOrderFromList(updated.id);
      return;
    }

    final current = state.data;
    if (current == null) return;

    final updatedItems = current.items.map((o) {
      return o.id == updated.id ? updated : o;
    }).toList();

    setSuccess(PaginatedResponse(
      items: updatedItems,
      meta: current.meta,
    ));
  }

  void _removeOrderFromList(int orderId) {
    final current = state.data;
    if (current == null) return;

    final updatedItems = current.items.where((o) => o.id != orderId).toList();
    if (updatedItems.isEmpty) {
      setEmpty('Tiệm của bạn chưa có đơn bán nào trong mục này.');
      return;
    }

    setSuccess(PaginatedResponse(
      items: updatedItems,
      meta: current.meta,
    ));
  }
}

/// Riverpod provider for SellerOrderViewModel
final sellerOrderViewModelProvider =
    ChangeNotifierProvider.autoDispose<SellerOrderViewModel>((ref) {
  final repo = ref.watch(orderFulfillmentRepositoryProvider);
  return SellerOrderViewModel(
    repository: repo,
    onSellerMetricsChanged: () {
      ref.read(sellerHubRefreshTickProvider.notifier).state++;
    },
  );
});
