import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../cart/viewmodels/cart_view_model.dart';
import '../../catalog/viewmodels/catalog_search_view_model.dart';
import '../../catalog/viewmodels/product_detail_view_model.dart';
import '../../catalog/viewmodels/seller_storefront_view_model.dart';
import '../../home/viewmodels/home_view_model.dart';
import '../viewmodels/buyer_order_view_model.dart';

/// Synchronizes all active product/catalog/cart/order Riverpod ViewModels immediately
/// after order placement, payment confirmation, or order cancellation so inventory
/// counts update in place without requiring a full page reload (F5).
class InventoryRefreshHelper {
  InventoryRefreshHelper._();

  static void refreshAll(
    WidgetRef ref,
    BuildContext context, {
    int? productId,
    bool includeOrders = true,
  }) {
    try {
      final container = ProviderScope.containerOf(context, listen: false);

      if (container.exists(homeViewModelProvider)) {
        unawaited(ref.read(homeViewModelProvider).refresh());
      }

      if (container.exists(productDetailViewModelProvider)) {
        unawaited(
          ref
              .read(productDetailViewModelProvider)
              .refreshCurrentProduct(productId: productId, silent: true),
        );
      }

      if (container.exists(catalogSearchViewModelProvider)) {
        unawaited(ref.read(catalogSearchViewModelProvider).refresh(silent: true));
      }

      if (container.exists(sellerStorefrontViewModelProvider)) {
        unawaited(
          ref
              .read(sellerStorefrontViewModelProvider)
              .refreshCurrentStorefront(silent: true),
        );
      }

      if (container.exists(cartViewModelProvider)) {
        unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));
      }

      if (includeOrders && container.exists(buyerOrderViewModelProvider)) {
        unawaited(
          ref.read(buyerOrderViewModelProvider).loadPurchases(refresh: true),
        );
      }
    } catch (_) {
      // Safe fallback when invoked inside isolated widget tests without full ProviderScope state.
    }
  }
}
