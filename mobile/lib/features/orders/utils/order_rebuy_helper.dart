import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/error/api_exception.dart';
import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../cart/repositories/cart_checkout_repository.dart';
import '../../cart/viewmodels/cart_view_model.dart';
import '../models/order_item_snapshot_model.dart';
import '../models/order_model.dart';
import '../repositories/order_fulfillment_repository.dart';

/// Shared helper to re-order items from a cancelled order and navigate
/// straight to the Order Confirmation screen (Step 2 - Checkout).
class OrderRebuyHelper {
  OrderRebuyHelper._();

  static String _extractErrorMessage(Object error) {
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

  static Future<bool> rebuyOrder({
    required BuildContext context,
    required WidgetRef ref,
    required OrderModel order,
  }) async {
    try {
      List<OrderItemSnapshotModel> items = order.items
          .where((it) => it.productId > 0)
          .toList();

      // Fetch full order detail if list response did not embed items.
      if (items.isEmpty && order.id > 0) {
        final fullOrder = await ref
            .read(orderFulfillmentRepositoryProvider)
            .fetchOrderDetail(order.id);
        items = fullOrder.items.where((it) => it.productId > 0).toList();
      }

      if (items.isEmpty) {
        if (context.mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(
              backgroundColor: AppColors.priceCrimson,
              content: Text('Không tìm thấy sản phẩm để mua lại từ đơn hàng này.'),
            ),
          );
        }
        return false;
      }

      // Single-item order -> open Checkout Confirmation directly via BUY_NOW.
      if (items.length == 1) {
        final single = items.first;
        if (!context.mounted) return false;
        final router = GoRouter.maybeOf(context);
        if (router != null) {
          router.push(
            AppRoutes.checkout,
            extra: {
              'source': 'BUY_NOW',
              'productId': single.productId,
              'quantity': single.quantity > 0 ? single.quantity : 1,
            },
          );
        }
        return true;
      }

      // Multi-item order -> add each item back to cart and pass cartItemIds to Checkout.
      final cartRepo = ref.read(cartCheckoutRepositoryProvider);
      final List<int> cartItemIds = [];
      final Set<int> targetProductIds = {};
      String? lastAddError;

      for (final item in items) {
        targetProductIds.add(item.productId);
        try {
          final added = await cartRepo.addToCart(
            productId: item.productId,
            quantity: item.quantity > 0 ? item.quantity : 1,
          );
          if (added.id > 0 && !cartItemIds.contains(added.id)) {
            cartItemIds.add(added.id);
          }
        } catch (e) {
          lastAddError = _extractErrorMessage(e);
        }
      }

      // Fallback: match existing cart items by productId if any addToCart returned id == 0
      // or item was already in cart.
      if (cartItemIds.length < targetProductIds.length) {
        try {
          final cart = await cartRepo.fetchCart();
          for (final group in cart.sellerGroups) {
            for (final cartItem in group.items) {
              if (targetProductIds.contains(cartItem.productId) &&
                  cartItem.id > 0 &&
                  !cartItemIds.contains(cartItem.id)) {
                cartItemIds.add(cartItem.id);
              }
            }
          }
        } catch (_) {}
      }

      if (cartItemIds.isEmpty) {
        if (context.mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(
              backgroundColor: AppColors.priceCrimson,
              content: Text(
                lastAddError ??
                    'Sản phẩm trong đơn này hiện không còn khả dụng để mua lại.',
              ),
            ),
          );
        }
        return false;
      }

      // Refresh cart provider silently if active.
      if (context.mounted) {
        try {
          final container = ProviderScope.containerOf(context, listen: false);
          if (container.exists(cartViewModelProvider)) {
            ref.read(cartViewModelProvider).loadCart(silent: true);
          }
        } catch (_) {}

        final router = GoRouter.maybeOf(context);
        if (router != null) {
          router.push(
            AppRoutes.checkout,
            extra: {
              'source': 'CART',
              'cartItemIds': cartItemIds,
            },
          );
        }
      }
      return true;
    } catch (e) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            backgroundColor: AppColors.priceCrimson,
            content: Text(
              'Không thể mua lại đơn hàng: ${_extractErrorMessage(e)}',
            ),
          ),
        );
      }
      return false;
    }
  }
}
