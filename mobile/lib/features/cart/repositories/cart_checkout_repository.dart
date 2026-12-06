import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/dio_client.dart';
import '../../../core/services/server_time_service.dart';
import '../../../core/utils/safe_json_parser.dart';
import '../../profile/models/user_address_model.dart';
import '../models/cart_item_model.dart';
import '../models/cart_model.dart';
import '../models/checkout_preview_model.dart';
import '../models/payment_session_model.dart';

/// Unified Repository managing Cart, Checkout (DEC-04) and Mock QR Escrow Payments (M-PM-01..03).
class CartCheckoutRepository {
  final DioClient dioClient;

  CartCheckoutRepository({required this.dioClient});

  /// Safely extracts a JSON Map from dynamic response data.
  /// Prevents runtime TypeErrors if backend envelopes return a List, null, or unexpected type.
  Map<String, dynamic> _extractDataMap(dynamic responseData) {
    if (responseData is! Map) return <String, dynamic>{};

    final data = responseData['data'];

    if (data is Map<String, dynamic>) {
      return data;
    }

    if (data is Map) {
      return Map<String, dynamic>.from(data);
    }

    return <String, dynamic>{};
  }

  /// Visible for testing safe data extraction.
  Map<String, dynamic> extractDataMap(dynamic responseData) =>
      _extractDataMap(responseData);

  /// Fetches the current user's shopping cart grouped by store (M-CR-01).
  /// GET /api/v1/cart
  Future<CartModel> fetchCart() async {
    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.cart,
    );
    final data = _extractDataMap(response.data);
    return CartModel.fromJson(data);
  }

  /// Adds a product to the cart (M-CR-01 / M-PD-01).
  /// POST /api/v1/cart/items
  Future<CartItemModel> addToCart({
    required int productId,
    int quantity = 1,
  }) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.cartItems,
      data: {'product_id': productId, 'quantity': quantity},
    );
    final data = _extractDataMap(response.data);
    return CartItemModel.fromJson(data);
  }

  /// Updates quantity of an item in cart.
  /// PUT /api/v1/cart/items/{id}
  Future<CartItemModel> updateCartItemQuantity({
    required int cartItemId,
    required int quantity,
  }) async {
    final response = await dioClient.put<Map<String, dynamic>>(
      ApiEndpoints.cartItemDetail(cartItemId),
      data: {'quantity': quantity},
    );
    final data = _extractDataMap(response.data);
    return CartItemModel.fromJson(data);
  }

  /// Updates selection status of an item in cart (Batch 2.1 Selection Synchronization).
  /// PUT /api/v1/cart/items/{id}
  Future<CartItemModel> updateCartItemSelection({
    required int cartItemId,
    required bool isSelected,
  }) async {
    final response = await dioClient.put<Map<String, dynamic>>(
      ApiEndpoints.cartItemDetail(cartItemId),
      data: {'is_selected': isSelected},
    );
    final data = _extractDataMap(response.data);
    return CartItemModel.fromJson(data);
  }

  /// Removes an item from the cart.
  /// DELETE /api/v1/cart/items/{id}
  Future<bool> removeCartItem(int cartItemId) async {
    await dioClient.delete<Map<String, dynamic>>(
      ApiEndpoints.cartItemDetail(cartItemId),
    );
    return true;
  }

  /// Previews checkout breakdown with shipping, Buyer Protection Fee, and demo voucher (DEC-04 / M-OR-01).
  /// POST /api/v1/checkout/preview
  Future<CheckoutPreviewModel> previewCheckout({
    required String source, // 'CART', 'BUY_NOW', or 'AUCTION'
    List<int>? cartItemIds,
    int? productId,
    int? auctionId,
    int? quantity,
    int? addressId,
    String shippingMethod = 'FAST',
    String? paymentMethod,
    String? voucherCode,
    String? note,
  }) async {
    final normalizedSource = source.trim().toUpperCase();
    final payload = <String, dynamic>{
      'source': normalizedSource,
      'shipping_method': shippingMethod.trim().toUpperCase(),
    };
    if (normalizedSource == 'AUCTION') {
      if (auctionId != null && auctionId > 0) {
        payload['auction_id'] = auctionId;
      }
    } else if (normalizedSource == 'BUY_NOW') {
      if (productId != null && productId > 0) {
        payload['product_id'] = productId;
        payload['quantity'] = (quantity != null && quantity > 0) ? quantity : 1;
      }
    } else {
      final validIds = cartItemIds?.where((id) => id > 0).toList();
      if (validIds != null && validIds.isNotEmpty) {
        payload['cart_item_ids'] = validIds;
      }
    }
    if (addressId != null && addressId > 0) {
      payload['address_id'] = addressId;
      payload['shipping_address_id'] = addressId;
    }
    final cleanPayment = paymentMethod?.trim().toUpperCase();
    if (cleanPayment != null && cleanPayment.isNotEmpty) {
      payload['payment_method'] = cleanPayment;
    }
    final cleanVoucher = voucherCode?.trim().toUpperCase();
    if (cleanVoucher != null && cleanVoucher.isNotEmpty) {
      payload['voucher_code'] = cleanVoucher;
    }
    final cleanNote = note?.trim();
    if (cleanNote != null && cleanNote.isNotEmpty) {
      payload['note'] = cleanNote;
    }

    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.checkoutPreview,
      data: payload,
    );
    final data = _extractDataMap(response.data);
    return CheckoutPreviewModel.fromJson(data);
  }

  /// Fetches the buyer's default (or first available) shipping address.
  /// GET /api/v1/profile/addresses
  Future<UserAddressModel?> fetchDefaultAddress({int? preferredAddressId}) async {
    try {
      final response = await dioClient.get<Map<String, dynamic>>(
        ApiEndpoints.addresses,
      );
      final raw = response.data?['data'];
      List<dynamic> list = const [];
      if (raw is List) {
        list = raw;
      } else if (raw is Map && raw['addresses'] is List) {
        list = raw['addresses'] as List;
      } else if (raw is Map && raw['items'] is List) {
        list = raw['items'] as List;
      }

      final addresses = <UserAddressModel>[];
      for (final entry in list) {
        if (entry is Map<String, dynamic>) {
          addresses.add(UserAddressModel.fromJson(entry));
        } else if (entry is Map) {
          addresses.add(
            UserAddressModel.fromJson(Map<String, dynamic>.from(entry)),
          );
        }
      }
      if (addresses.isEmpty) return null;

      if (preferredAddressId != null && preferredAddressId > 0) {
        for (final addr in addresses) {
          if (addr.id == preferredAddressId) return addr;
        }
      }
      for (final addr in addresses) {
        if (addr.isDefault) return addr;
      }
      return addresses.first;
    } catch (_) {
      return null;
    }
  }

  /// Places order and creates initial payment session (M-OR-01 / OF-02).
  /// Supports VNPAY, BANK_TRANSFER (or VIETQR), and COD, plus shipping_method and voucher_code.
  /// POST /api/v1/orders
  Future<PaymentSessionModel> placeOrder({
    required String source, // 'CART', 'BUY_NOW', or 'AUCTION'
    List<int>? cartItemIds,
    int? productId,
    int? auctionId,
    int? quantity,
    required int shippingAddressId,
    String shippingMethod = 'FAST',
    String paymentMethod = 'VNPAY',
    String? voucherCode,
    String? note,
    String? idempotencyKey,
  }) async {
    final normalizedSource = source.trim().toUpperCase();
    final normalizedPaymentMethod = paymentMethod.trim().toUpperCase();
    final normalizedShippingMethod = shippingMethod.trim().toUpperCase() == 'EXPRESS'
        ? 'EXPRESS'
        : 'FAST';
    final payload = <String, dynamic>{
      'source': normalizedSource,
      'shipping_method': normalizedShippingMethod,
      'payment_method': normalizedPaymentMethod,
      'address_id': shippingAddressId,
      'shipping_address_id': shippingAddressId,
    };
    if (normalizedSource == 'AUCTION') {
      if (auctionId != null && auctionId > 0) {
        payload['auction_id'] = auctionId;
      }
    } else if (normalizedSource == 'BUY_NOW') {
      if (productId != null && productId > 0) {
        payload['product_id'] = productId;
        payload['quantity'] = (quantity != null && quantity > 0) ? quantity : 1;
      }
    } else {
      final validIds = cartItemIds
          ?.where((id) => id != 0)
          .toSet()
          .toList();
      if (validIds != null && validIds.isNotEmpty) {
        payload['cart_item_ids'] = validIds;
      }
      if (auctionId != null && auctionId > 0) {
        payload['auction_id'] = auctionId;
      }
    }
    final trimmedVoucher = voucherCode?.trim().toUpperCase();
    if (trimmedVoucher != null && trimmedVoucher.isNotEmpty) {
      payload['voucher_code'] = trimmedVoucher;
    }
    final trimmedNote = note?.trim();
    if (trimmedNote != null && trimmedNote.isNotEmpty) {
      payload['note'] = trimmedNote;
    }

    final trimmedIdempotencyKey = idempotencyKey?.trim();
    final Options? requestOptions =
        trimmedIdempotencyKey != null && trimmedIdempotencyKey.isNotEmpty
            ? Options(
                headers: {'Idempotency-Key': trimmedIdempotencyKey},
              )
            : null;

    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.placeOrder,
      data: payload,
      options: requestOptions,
    );
    final data = _extractDataMap(response.data);
    return PaymentSessionModel.fromJson(data);
  }

  /// Fetches payment QR session details (M-PM-01).
  /// GET /api/v1/payments/{id}
  Future<PaymentSessionModel> fetchPaymentStatus(int paymentId) async {
    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.paymentDetail(paymentId),
    );
    final data = _extractDataMap(response.data);
    final serverTime = SafeJsonParser.toNullableDateTime(
      data['server_time'] ?? response.data?['server_time'],
    );
    if (serverTime != null) {
      ServerTimeService.instance.syncWithServer(serverTime);
    }
    return PaymentSessionModel.fromJson(data);
  }

  /// Simulates QR payment success (M-PM-01 -> M-PM-02 / BR-FN-03).
  /// POST /api/v1/payments/{id}/simulate-success
  Future<PaymentSessionModel> simulatePaymentSuccess(int paymentId) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.simulatePaymentSuccess(paymentId),
    );
    final data = _extractDataMap(response.data);
    return PaymentSessionModel.fromJson(data);
  }

  /// Simulates QR payment failure (M-PM-01 -> M-PM-03).
  /// POST /api/v1/payments/{id}/simulate-failure
  Future<PaymentSessionModel> simulatePaymentFailure(
    int paymentId, {
    String? reason,
  }) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.simulatePaymentFailure(paymentId),
      data: reason != null ? {'reason': reason} : null,
    );
    final data = _extractDataMap(response.data);
    return PaymentSessionModel.fromJson(data);
  }
}

/// Riverpod provider for CartCheckoutRepository
final cartCheckoutRepositoryProvider = Provider<CartCheckoutRepository>((ref) {
  final dioClient = ref.watch(dioClientProvider);
  return CartCheckoutRepository(dioClient: dioClient);
});
