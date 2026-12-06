import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/network/api_envelope.dart';
import '../../../core/state/base_view_model.dart';
import '../../seller/viewmodels/seller_hub_view_model.dart';
import '../models/order_model.dart';
import '../repositories/order_fulfillment_repository.dart';

/// ViewModel managing Buyer Purchases list, detail, 3-tier cancellation, delivery confirmation, and shop review (M-OR-02..05).
class BuyerOrderViewModel extends BaseViewModel<PaginatedResponse<OrderModel>> {
  final OrderFulfillmentRepository repository;
  final VoidCallback? onOrderCompleted;

  String currentTab = 'ALL';
  OrderModel? selectedOrder;
  OrderCancellationResult? lastCancellationResult;
  bool isActionLoading = false;
  String? actionErrorMessage;

  BuyerOrderViewModel({
    required this.repository,
    this.onOrderCompleted,
  });

  String _extractErrorMessage(Object error) {
    if (error is DioException) {
      if (error.error is ApiException) {
        return (error.error as ApiException).message;
      }
      final data = error.response?.data;
      if (data is Map && data['message'] != null) {
        return data['message'].toString();
      }
      return error.message ?? 'Không thể kết nối đến máy chủ.';
    }
    if (error is ApiException) {
      return error.message;
    }
    return error.toString();
  }

  /// Loads purchases according to current tab filter
  Future<void> loadPurchases({String? tab, bool refresh = false}) async {
    if (tab != null) {
      currentTab = tab;
    }

    await runCatching(
      () async {
        final statusFilter = currentTab == 'ALL' ? null : currentTab;
        return await repository.fetchMyPurchases(status: statusFilter, page: 1);
      },
      isEmpty: (res) => res.items.isEmpty,
      emptyMessage: 'Bạn chưa có đơn mua nào trong mục này.',
    );
  }

  /// Changes active tab filter and reloads orders
  void switchTab(String newTab) {
    if (currentTab == newTab) return;
    currentTab = newTab;
    notifyListeners();
    loadPurchases(tab: newTab);
  }

  /// Loads full detail of a specific purchase order
  Future<OrderModel?> loadOrderDetail(
    int orderId, {
    bool silent = false,
  }) async {
    if (!silent) {
      if (selectedOrder != null && selectedOrder!.id != orderId) {
        selectedOrder = null;
      }
      isActionLoading = true;
      actionErrorMessage = null;
      notifyListeners();
    }

    try {
      final order = await repository.fetchOrderDetail(orderId);
      selectedOrder = order;
      _updateOrderInList(order);
      if (!silent) {
        isActionLoading = false;
      }
      notifyListeners();
      return order;
    } catch (e) {
      if (!silent) {
        isActionLoading = false;
        actionErrorMessage =
            'Không thể tải chi tiết đơn hàng: ${_extractErrorMessage(e)}';
        notifyListeners();
      }
      return null;
    }
  }

  /// Cancels order or requests cancellation (DEC-06 / M-OR-04)
  Future<OrderModel?> submitCancelOrder(
    int orderId, {
    required String reason,
  }) async {
    isActionLoading = true;
    actionErrorMessage = null;
    lastCancellationResult = null;
    notifyListeners();

    try {
      final result = await repository.cancelOrderWithResult(
        orderId,
        reason: reason,
      );
      lastCancellationResult = result;
      selectedOrder = result.order;
      _updateOrderInList(result.order);
      isActionLoading = false;
      notifyListeners();
      return result.order;
    } catch (e) {
      isActionLoading = false;
      actionErrorMessage =
          'Không thể hủy đơn hàng: ${_extractErrorMessage(e)}';
      notifyListeners();
      return null;
    }
  }

  /// Withdraws pending cancel request in PREPARING status
  Future<OrderModel?> withdrawCancel(int orderId) async {
    isActionLoading = true;
    actionErrorMessage = null;
    notifyListeners();

    try {
      final updated = await repository.withdrawCancelRequest(orderId);
      selectedOrder = updated;
      _updateOrderInList(updated);
      isActionLoading = false;
      notifyListeners();
      return updated;
    } catch (e) {
      isActionLoading = false;
      actionErrorMessage =
          'Không thể rút yêu cầu hủy: ${_extractErrorMessage(e)}';
      notifyListeners();
      return null;
    }
  }

  /// Confirms delivery (POST /orders/{id}/confirm-received) and transitions order to COMPLETED (DEC-04 / OF-05)
  Future<OrderModel?> confirmDelivery(int orderId) async {
    isActionLoading = true;
    actionErrorMessage = null;
    notifyListeners();

    try {
      final completed = await repository.confirmDeliveryAndReleaseEscrow(
        orderId,
      );
      selectedOrder = completed;
      _updateOrderInList(completed);
      onOrderCompleted?.call();
      isActionLoading = false;
      notifyListeners();
      return completed;
    } catch (e) {
      isActionLoading = false;
      actionErrorMessage =
          'Không thể xác nhận nhận hàng: ${_extractErrorMessage(e)}';
      notifyListeners();
      return null;
    }
  }

  /// Submits shop feedback review (POST /orders/{id}/review) after order is COMPLETED
  Future<bool> submitReview(
    int orderId, {
    required int rating,
    String? comment,
  }) async {
    isActionLoading = true;
    actionErrorMessage = null;
    notifyListeners();

    try {
      await repository.submitOrderReview(
        orderId,
        rating: rating,
        comment: comment,
      );

      if (selectedOrder != null && selectedOrder!.id == orderId) {
        selectedOrder = selectedOrder!.copyWith(canReview: false);
      }
      final current = state.data;
      if (current != null) {
        final updatedItems = current.items.map((o) {
          return o.id == orderId ? o.copyWith(canReview: false) : o;
        }).toList();
        setSuccess(PaginatedResponse(
          items: updatedItems,
          meta: current.meta,
        ));
      }

      isActionLoading = false;
      notifyListeners();
      return true;
    } catch (e) {
      isActionLoading = false;
      actionErrorMessage =
          'Không thể gửi đánh giá: ${_extractErrorMessage(e)}';
      notifyListeners();
      return false;
    }
  }

  void _updateOrderInList(OrderModel updated) {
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
}

/// Riverpod provider for BuyerOrderViewModel
final buyerOrderViewModelProvider =
    ChangeNotifierProvider.autoDispose<BuyerOrderViewModel>((ref) {
  final repo = ref.watch(orderFulfillmentRepositoryProvider);
  return BuyerOrderViewModel(
    repository: repo,
    onOrderCompleted: () {
      ref.read(sellerHubRefreshTickProvider.notifier).state++;
    },
  );
});
