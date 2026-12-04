import 'dart:math';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/error/api_exception.dart';
import '../../../core/state/base_view_model.dart';
import '../../../core/utils/safe_json_parser.dart';
import '../../profile/models/user_address_model.dart';
import '../models/cart_item_model.dart';
import '../models/cart_model.dart';
import '../models/cart_seller_group_model.dart';
import '../models/checkout_preview_model.dart';
import '../models/payment_session_model.dart';
import '../repositories/cart_checkout_repository.dart';

class _OutOfStockConflictPayload {
  final String message;
  final List<int> productIds;

  const _OutOfStockConflictPayload({
    required this.message,
    this.productIds = const [],
  });
}

/// ViewModel managing Order Checkout preview, address resolution, payment method (VIETQR/COD), and order creation (DEC-04 / M-OR-01).
class CheckoutViewModel extends BaseViewModel<CheckoutPreviewModel> {
  static const String paymentMethodVietQr = 'VIETQR';
  static const String paymentMethodCod = 'COD';

  final CartCheckoutRepository repository;

  UserAddressModel? selectedAddress;
  String? orderNote;
  String _selectedPaymentMethod = paymentMethodVietQr;
  bool isSubmittingOrder = false;
  String? _submitErrorMessage;

  // Idempotency key scoped to the active checkout session / product selection
  String _idempotencyKey = _generateIdempotencyKey();
  String? _checkoutContextSignature;

  // Structured state for 409 Conflict / OUT_OF_STOCK responses
  bool _isOutOfStockConflict = false;
  String? _outOfStockConflictMessage;
  List<int> _outOfStockProductIds = const [];

  // Stored parameters for reloading preview if address changes
  String _source = 'CART';
  String _effectiveOrderSource = 'CART';
  List<int>? _cartItemIds;
  int? _productId;
  int? _auctionId;
  int? _quantity;

  CheckoutViewModel({required this.repository});

  @override
  String? get errorMessage => _submitErrorMessage ?? super.errorMessage;

  String get idempotencyKey => _idempotencyKey;
  String get selectedPaymentMethod => _selectedPaymentMethod;
  bool get isCodSelected => _selectedPaymentMethod == paymentMethodCod;
  bool get isOutOfStockConflict => _isOutOfStockConflict;
  String? get outOfStockConflictMessage => _outOfStockConflictMessage;
  List<int> get outOfStockProductIds => _outOfStockProductIds;

  void selectPaymentMethod(String method) {
    final normalized = method.trim().toUpperCase() == paymentMethodCod
        ? paymentMethodCod
        : paymentMethodVietQr;
    if (_selectedPaymentMethod == normalized) return;
    _selectedPaymentMethod = normalized;
    resetIdempotencyKey();
    notifyListeners();
  }

  static String _generateIdempotencyKey() {
    final timestamp = DateTime.now().microsecondsSinceEpoch;
    final random = Random.secure();
    final bytes = List<int>.generate(12, (_) => random.nextInt(256));
    final hex = bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
    return 'ord_${timestamp}_$hex';
  }

  /// Generates a brand new Idempotency-Key for a new checkout confirmation visit or item change.
  String resetIdempotencyKey() {
    _idempotencyKey = _generateIdempotencyKey();
    return _idempotencyKey;
  }

  void clearOutOfStockConflict() {
    _isOutOfStockConflict = false;
    _outOfStockConflictMessage = null;
    _outOfStockProductIds = const [];
  }

  String _buildContextSignature({
    required String source,
    List<int>? cartItemIds,
    int? productId,
    int? quantity,
  }) {
    final normalizedSource = source.trim().toUpperCase();
    final sortedIds = List<int>.from(cartItemIds ?? const [])..sort();
    return '$normalizedSource|${sortedIds.join(",")}|${productId ?? ""}|${quantity ?? ""}';
  }

  /// Checks whether the checkout preview has valid order groups, items, and grand total.
  bool get isCheckoutValid {
    final preview = state.data;
    if (preview == null) return false;
    if (preview.orderGroups.isEmpty) return false;
    if (preview.itemsCount <= 0) return false;
    if (preview.orderGroups.every((g) => g.items.isEmpty)) return false;
    if (preview.grandTotalAmount <= 0) return false;
    return true;
  }

  /// Loads checkout breakdown from POST /api/v1/checkout/preview
  Future<void> loadCheckoutPreview({
    required String source,
    List<int>? cartItemIds,
    int? productId,
    int? quantity,
    int? addressId,
    bool refreshAddressFromServer = false,
  }) async {
    _submitErrorMessage = null;
    clearOutOfStockConflict();

    final nextSignature = _buildContextSignature(
      source: source,
      cartItemIds: cartItemIds,
      productId: productId,
      quantity: quantity,
    );
    if (_checkoutContextSignature != null &&
        _checkoutContextSignature != nextSignature) {
      resetIdempotencyKey();
    }
    _checkoutContextSignature = nextSignature;

    _source = source;
    _effectiveOrderSource = source.trim().toUpperCase();
    _cartItemIds = cartItemIds;
    _productId = productId;
    _auctionId = null;
    _quantity = quantity;

    final int? effectiveAddressId = refreshAddressFromServer
        ? addressId
        : (addressId ?? selectedAddress?.id);

    await runCatching(
      () async {
        final preview = await _resolveCheckoutPreview(
          source: source,
          cartItemIds: cartItemIds,
          productId: productId,
          quantity: quantity,
          addressId: effectiveAddressId,
          refreshAddressFromServer: refreshAddressFromServer,
        );

        if (refreshAddressFromServer) {
          selectedAddress = preview.shippingAddress;
        } else if (preview.shippingAddress != null &&
            (selectedAddress == null ||
                selectedAddress!.id == preview.shippingAddress!.id)) {
          selectedAddress = preview.shippingAddress;
        }

        return preview;
      },
      isEmpty: (preview) =>
          preview.orderGroups.isEmpty ||
          preview.itemsCount <= 0 ||
          preview.orderGroups.every((group) => group.items.isEmpty),
      emptyMessage: 'Không có sản phẩm nào để thanh toán.',
    );
  }

  Future<CheckoutPreviewModel> _resolveCheckoutPreview({
    required String source,
    List<int>? cartItemIds,
    int? productId,
    int? quantity,
    int? addressId,
    required bool refreshAddressFromServer,
  }) async {
    final normalizedSource = source.trim().toUpperCase();

    if (normalizedSource == 'BUY_NOW') {
      _effectiveOrderSource = 'BUY_NOW';
      _auctionId = null;
      return repository.previewCheckout(
        source: normalizedSource,
        productId: productId,
        quantity: quantity,
        addressId: addressId,
      );
    }

    final positiveIds =
        cartItemIds?.where((id) => id > 0).toList() ?? const <int>[];
    final negativeIds =
        cartItemIds?.where((id) => id < 0).toList() ?? const <int>[];

    // Direct won-auction checkout from Cart ("Xác nhận mua hàng") or LiveBiddingRoom
    if (productId != null && productId > 0 && positiveIds.isEmpty) {
      final cart = await repository.fetchCart();
      final auctionPreview = await _buildAuctionPreviewFromCart(
        cart: cart,
        targetProductId: productId,
        addressId: addressId,
        refreshAddressFromServer: refreshAddressFromServer,
      );
      if (auctionPreview != null) {
        return auctionPreview;
      }
    }

    // Selected only virtual won-auction item(s) from Cart
    if (negativeIds.isNotEmpty && positiveIds.isEmpty) {
      final cart = await repository.fetchCart();
      final auctionPreview = await _buildAuctionPreviewFromCart(
        cart: cart,
        targetNegativeCartIds: negativeIds,
        addressId: addressId,
        refreshAddressFromServer: refreshAddressFromServer,
      );
      if (auctionPreview != null) {
        return auctionPreview;
      }
    }

    try {
      final basePreview = await repository.previewCheckout(
        source: 'CART',
        cartItemIds: positiveIds.isNotEmpty ? positiveIds : null,
        addressId: addressId,
      );

      if (negativeIds.isNotEmpty) {
        final cart = await repository.fetchCart();
        final auctionGroups = _extractAuctionOrderGroups(
          cart: cart,
          targetNegativeCartIds: negativeIds,
        );
        if (auctionGroups.isNotEmpty) {
          _effectiveOrderSource = 'CART';
          _auctionId = null;
          return _mergePreviewWithGroups(basePreview, auctionGroups);
        }
      }

      _effectiveOrderSource = 'CART';
      _auctionId = null;
      return basePreview;
    } catch (_) {
      // Fallback when cart contains active won-auction item(s) without regular fixed-price cart_items
      final cart = await repository.fetchCart();
      final auctionPreview = await _buildAuctionPreviewFromCart(
        cart: cart,
        targetProductId: productId,
        targetNegativeCartIds: negativeIds.isNotEmpty ? negativeIds : null,
        addressId: addressId,
        refreshAddressFromServer: refreshAddressFromServer,
      );
      if (auctionPreview != null) {
        return auctionPreview;
      }
      rethrow;
    }
  }

  List<CheckoutOrderGroupPreviewModel> _extractAuctionOrderGroups({
    required CartModel cart,
    int? targetProductId,
    List<int>? targetNegativeCartIds,
  }) {
    final Set<int>? negativeIdSet =
        targetNegativeCartIds != null && targetNegativeCartIds.isNotEmpty
            ? targetNegativeCartIds.toSet()
            : null;
    final groups = <CheckoutOrderGroupPreviewModel>[];

    for (final CartSellerGroupModel group in cart.sellerGroups) {
      final matchedItems = group.items.where((CartItemModel item) {
        if (!item.isAuctionItem || item.isSoldOut) return false;
        if (targetProductId != null && targetProductId > 0) {
          return item.productId == targetProductId;
        }
        if (negativeIdSet != null) {
          return negativeIdSet.contains(item.id) ||
              (item.auctionId != null &&
                  negativeIdSet.contains(-item.auctionId!));
        }
        return item.effectiveIsSelected;
      }).toList();

      if (matchedItems.isEmpty) continue;

      final double itemSubtotal = matchedItems.fold<double>(
        0.0,
        (sum, item) => sum + item.itemSubtotal,
      );
      const double feeRate = 0.06;
      const double fixedFee = 7000.0;
      final double protectionFee =
          (itemSubtotal * feeRate + fixedFee).roundToDouble();
      final double groupTotal = itemSubtotal + protectionFee;

      groups.add(
        CheckoutOrderGroupPreviewModel(
          sellerId: group.sellerId,
          shopName: group.shopName,
          shopSlug: group.shopSlug,
          avatarUrl: group.avatarUrl,
          trustScore: group.trustScore,
          items: matchedItems,
          itemSubtotal: itemSubtotal,
          shippingFee: 0.0,
          protectionFeeRate: feeRate,
          protectionFixedFee: fixedFee,
          buyerProtectionFee: protectionFee,
          totalAmount: groupTotal,
          sellerNetAmount: itemSubtotal,
        ),
      );
    }

    return groups;
  }

  Future<CheckoutPreviewModel?> _buildAuctionPreviewFromCart({
    required CartModel cart,
    int? targetProductId,
    List<int>? targetNegativeCartIds,
    int? addressId,
    required bool refreshAddressFromServer,
  }) async {
    final groups = _extractAuctionOrderGroups(
      cart: cart,
      targetProductId: targetProductId,
      targetNegativeCartIds: targetNegativeCartIds,
    );
    if (groups.isEmpty) return null;

    final allItems = groups.expand((g) => g.items).toList();
    if (allItems.length == 1 &&
        allItems.first.auctionId != null &&
        allItems.first.auctionId! > 0) {
      _effectiveOrderSource = 'AUCTION';
      _auctionId = allItems.first.auctionId;
    } else {
      _effectiveOrderSource = 'CART';
      _auctionId = null;
    }

    final UserAddressModel? resolvedAddress =
        (!refreshAddressFromServer && selectedAddress != null)
            ? selectedAddress
            : await repository.fetchDefaultAddress(
                preferredAddressId: addressId,
              );

    final double totalSubtotal = groups.fold<double>(
      0.0,
      (sum, g) => sum + g.itemSubtotal,
    );
    final double totalShipping = groups.fold<double>(
      0.0,
      (sum, g) => sum + g.shippingFee,
    );
    final double totalProtectionFee = groups.fold<double>(
      0.0,
      (sum, g) => sum + g.buyerProtectionFee,
    );
    final double grandTotal = groups.fold<double>(
      0.0,
      (sum, g) => sum + g.totalAmount,
    );
    final int totalCount = allItems.fold<int>(
      0,
      (sum, item) => sum + item.quantity,
    );

    return CheckoutPreviewModel(
      source: _effectiveOrderSource,
      shippingAddress: resolvedAddress,
      orderGroups: groups,
      sellersCount: groups.length,
      itemsCount: totalCount,
      totalItemSubtotal: totalSubtotal,
      totalShippingFee: totalShipping,
      totalBuyerProtectionFee: totalProtectionFee,
      grandTotalAmount: grandTotal,
    );
  }

  CheckoutPreviewModel _mergePreviewWithGroups(
    CheckoutPreviewModel base,
    List<CheckoutOrderGroupPreviewModel> extraGroups,
  ) {
    final mergedGroups = <CheckoutOrderGroupPreviewModel>[
      ...base.orderGroups,
      ...extraGroups,
    ];
    final double totalSubtotal = mergedGroups.fold<double>(
      0.0,
      (sum, g) => sum + g.itemSubtotal,
    );
    final double totalShipping = mergedGroups.fold<double>(
      0.0,
      (sum, g) => sum + g.shippingFee,
    );
    final double totalProtectionFee = mergedGroups.fold<double>(
      0.0,
      (sum, g) => sum + g.buyerProtectionFee,
    );
    final double grandTotal = mergedGroups.fold<double>(
      0.0,
      (sum, g) => sum + g.totalAmount,
    );
    final int totalCount = mergedGroups.fold<int>(
      0,
      (sum, g) => sum + g.items.fold<int>(0, (s, i) => s + i.quantity),
    );

    return base.copyWith(
      orderGroups: mergedGroups,
      sellersCount: mergedGroups.length,
      itemsCount: totalCount,
      totalItemSubtotal: totalSubtotal,
      totalShippingFee: totalShipping,
      totalBuyerProtectionFee: totalProtectionFee,
      grandTotalAmount: grandTotal,
    );
  }

  /// Updates delivery address and refreshes cost preview
  void updateShippingAddress(UserAddressModel address) {
    selectedAddress = address;
    notifyListeners();
    loadCheckoutPreview(
      source: _source,
      cartItemIds: _cartItemIds,
      productId: _productId,
      quantity: _quantity,
      addressId: address.id,
    );
  }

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

  _OutOfStockConflictPayload? _parseOutOfStockConflict(Object error) {
    const defaultMessage =
        'Rất tiếc, sản phẩm này vừa có người khác mua mất!';

    if (error is ApiException) {
      if (error.isOutOfStockConflict) {
        final msg = error.message.trim();
        return _OutOfStockConflictPayload(
          message: msg.isNotEmpty ? msg : defaultMessage,
          productIds: error.outOfStockProductIds,
        );
      }
      return null;
    }

    if (error is DioException) {
      final inner = error.error;
      if (inner is ApiException && inner.isOutOfStockConflict) {
        final msg = inner.message.trim();
        return _OutOfStockConflictPayload(
          message: msg.isNotEmpty ? msg : defaultMessage,
          productIds: inner.outOfStockProductIds,
        );
      }

      final statusCode = error.response?.statusCode;
      final data = error.response?.data;
      final String? rawCode = data is Map
          ? data['error_code']?.toString().trim().toUpperCase()
          : null;
      final bool isConflict = statusCode == 409 ||
          rawCode == 'OUT_OF_STOCK' ||
          rawCode == 'PRODUCT_OUT_OF_STOCK';

      if (isConflict) {
        final rawMsg = data is Map ? data['message']?.toString().trim() : null;
        final List<int> ids = [];
        if (data is Map && data['out_of_stock_product_ids'] is List) {
          for (final item in (data['out_of_stock_product_ids'] as List)) {
            final parsedId = SafeJsonParser.toInt(item);
            if (parsedId > 0) ids.add(parsedId);
          }
        }
        return _OutOfStockConflictPayload(
          message: (rawMsg != null && rawMsg.isNotEmpty)
              ? rawMsg
              : defaultMessage,
          productIds: ids,
        );
      }
    }

    return null;
  }

  /// Places the order and returns the Payment session (M-PM-01)
  Future<PaymentSessionModel?> placeOrder({String? idempotencyKey}) async {
    if (isSubmittingOrder) {
      return null;
    }

    _submitErrorMessage = null;
    clearOutOfStockConflict();
    final preview = state.data;

    if (preview == null ||
        preview.orderGroups.isEmpty ||
        preview.itemsCount <= 0 ||
        preview.orderGroups.every((group) => group.items.isEmpty)) {
      _submitErrorMessage = 'Không có sản phẩm hợp lệ để đặt hàng.';
      notifyListeners();
      return null;
    }

    if (preview.grandTotalAmount <= 0) {
      _submitErrorMessage = 'Tổng thanh toán không hợp lệ.';
      notifyListeners();
      return null;
    }

    if (selectedAddress == null || selectedAddress!.id <= 0) {
      _submitErrorMessage = 'Vui lòng chọn hoặc thêm địa chỉ nhận hàng.';
      notifyListeners();
      return null;
    }

    if (_idempotencyKey.trim().isEmpty) {
      resetIdempotencyKey();
    }
    final effectiveIdempotencyKey =
        (idempotencyKey != null && idempotencyKey.trim().isNotEmpty)
            ? idempotencyKey.trim()
            : _idempotencyKey;

    isSubmittingOrder = true;
    notifyListeners();

    try {
      final paymentSession = await repository.placeOrder(
        source: _effectiveOrderSource,
        cartItemIds: _cartItemIds,
        productId: _productId,
        auctionId: _auctionId,
        quantity: _quantity,
        shippingAddressId: selectedAddress!.id,
        paymentMethod: _selectedPaymentMethod,
        note: orderNote,
        idempotencyKey: effectiveIdempotencyKey,
      );

      isSubmittingOrder = false;
      notifyListeners();
      return paymentSession;
    } catch (e) {
      isSubmittingOrder = false;
      final conflict = _parseOutOfStockConflict(e);
      if (conflict != null) {
        _isOutOfStockConflict = true;
        _outOfStockConflictMessage = conflict.message;
        _outOfStockProductIds = conflict.productIds;
        _submitErrorMessage = conflict.message;
      } else {
        _submitErrorMessage = 'Lỗi khi đặt hàng: ${_extractErrorMessage(e)}';
      }
      notifyListeners();
      return null;
    }
  }
}

/// Riverpod provider for CheckoutViewModel
final checkoutViewModelProvider =
    ChangeNotifierProvider.autoDispose<CheckoutViewModel>((ref) {
      final repo = ref.watch(cartCheckoutRepositoryProvider);
      return CheckoutViewModel(repository: repo);
    });
