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

/// ViewModel managing Order Checkout preview, address resolution, shipping method (FAST/EXPRESS),
/// Izi Voucher (IZI30K/FREESHIP), payment method (VNPAY/BANK_TRANSFER/COD), and order creation.
class CheckoutViewModel extends BaseViewModel<CheckoutPreviewModel> {
  static const String shippingMethodFast = 'FAST';
  static const String shippingMethodExpress = 'EXPRESS';
  static const double shippingFeeFast = 25000.0;
  static const double shippingFeeExpress = 55000.0;

  static const String paymentMethodVnPay = 'VNPAY';
  static const String paymentMethodBankTransfer = 'BANK_TRANSFER';
  static const String paymentMethodCod = 'COD';
  // Legacy alias kept for compatibility
  static const String paymentMethodVietQr = 'BANK_TRANSFER';

  static const String voucherIzi30k = 'IZI30K';
  static const String voucherFreeShip = 'FREESHIP';
  static const double voucherIzi30kAmount = 30000.0;

  final CartCheckoutRepository repository;

  UserAddressModel? selectedAddress;
  String? orderNote;
  String _selectedShippingMethod = shippingMethodFast;
  String _selectedPaymentMethod = paymentMethodVnPay;
  String? _appliedVoucherCode;
  String? _voucherErrorMessage;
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
  String get selectedShippingMethod => _selectedShippingMethod;
  String get selectedPaymentMethod => _selectedPaymentMethod;
  String? get appliedVoucherCode => _appliedVoucherCode;
  String? get voucherErrorMessage => _voucherErrorMessage;
  bool get isCodSelected => _selectedPaymentMethod == paymentMethodCod;
  bool get isOutOfStockConflict => _isOutOfStockConflict;
  String? get outOfStockConflictMessage => _outOfStockConflictMessage;
  List<int> get outOfStockProductIds => _outOfStockProductIds;

  double get shippingFeePerOrder =>
      _selectedShippingMethod == shippingMethodExpress
          ? shippingFeeExpress
          : shippingFeeFast;

  int get _activeOrderGroupCount {
    final groupsCount = state.data?.orderGroups.length ?? 0;
    return groupsCount > 0 ? groupsCount : 1;
  }

  /// Dynamic shipping fee across all seller groups.
  double get effectiveShippingFee {
    final preview = state.data;
    if (preview == null) return shippingFeePerOrder;
    return shippingFeePerOrder * _activeOrderGroupCount;
  }

  /// Dynamic voucher discount amount matching backend CheckoutService::calculateOrderFinancials.
  double get effectiveDiscountAmount {
    final preview = state.data;
    if (preview == null || _appliedVoucherCode == null) return 0.0;
    final grossBeforeDiscount =
        preview.totalItemSubtotal +
        effectiveShippingFee +
        preview.totalBuyerProtectionFee;
    if (grossBeforeDiscount <= 0) return 0.0;

    if (_appliedVoucherCode == voucherFreeShip) {
      return effectiveShippingFee.clamp(0.0, grossBeforeDiscount);
    }
    if (_appliedVoucherCode == voucherIzi30k) {
      return voucherIzi30kAmount.clamp(0.0, grossBeforeDiscount);
    }
    return 0.0;
  }

  /// Dynamic grand total always aligned with shipping selection & applied voucher.
  double get effectiveGrandTotal {
    final preview = state.data;
    if (preview == null) return 0.0;
    final gross =
        preview.totalItemSubtotal +
        effectiveShippingFee +
        preview.totalBuyerProtectionFee;
    final total = gross - effectiveDiscountAmount;
    return total > 0 ? total : 0.0;
  }

  void selectShippingMethod(String method) {
    final normalized = method.trim().toUpperCase() == shippingMethodExpress
        ? shippingMethodExpress
        : shippingMethodFast;
    if (_selectedShippingMethod == normalized) return;
    _selectedShippingMethod = normalized;
    resetIdempotencyKey();
    _syncPreviewFinancialsLocally();
    notifyListeners();
  }

  void selectPaymentMethod(String method) {
    final upper = method.trim().toUpperCase();
    final String normalized;
    if (upper == paymentMethodCod) {
      normalized = paymentMethodCod;
    } else if (upper == paymentMethodBankTransfer || upper == 'VIETQR') {
      normalized = paymentMethodBankTransfer;
    } else {
      normalized = paymentMethodVnPay;
    }
    if (_selectedPaymentMethod == normalized) return;
    _selectedPaymentMethod = normalized;
    resetIdempotencyKey();
    notifyListeners();
  }

  /// Validates and applies demo Izi Voucher (case-insensitive: IZI30K or FREESHIP).
  bool applyVoucher(String rawCode) {
    final normalized = rawCode.trim().toUpperCase();
    if (normalized.isEmpty) {
      _appliedVoucherCode = null;
      _voucherErrorMessage = 'Vui lòng nhập mã Izi Voucher.';
      _syncPreviewFinancialsLocally();
      notifyListeners();
      return false;
    }

    if (normalized != voucherIzi30k && normalized != voucherFreeShip) {
      _voucherErrorMessage =
          'Mã "$normalized" không hợp lệ. Thử IZI30K hoặc FREESHIP.';
      notifyListeners();
      return false;
    }

    _appliedVoucherCode = normalized;
    _voucherErrorMessage = null;
    resetIdempotencyKey();
    _syncPreviewFinancialsLocally();
    notifyListeners();
    return true;
  }

  void clearVoucher() {
    if (_appliedVoucherCode == null && _voucherErrorMessage == null) return;
    _appliedVoucherCode = null;
    _voucherErrorMessage = null;
    resetIdempotencyKey();
    _syncPreviewFinancialsLocally();
    notifyListeners();
  }

  void clearVoucherError() {
    if (_voucherErrorMessage == null) return;
    _voucherErrorMessage = null;
    notifyListeners();
  }

  void _syncPreviewFinancialsLocally() {
    final preview = state.data;
    if (preview == null) return;
    final updated = preview.copyWith(
      shippingMethod: _selectedShippingMethod,
      voucherCode: _appliedVoucherCode,
      clearVoucherCode: _appliedVoucherCode == null,
      totalShippingFee: effectiveShippingFee,
      totalDiscountAmount: effectiveDiscountAmount,
      grandTotalAmount: effectiveGrandTotal,
    );
    setSuccess(updated);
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
    int? auctionId,
    int? quantity,
  }) {
    final normalizedSource = source.trim().toUpperCase();
    final sortedIds = List<int>.from(cartItemIds ?? const [])..sort();
    return '$normalizedSource|${sortedIds.join(",")}|${productId ?? ""}|${auctionId ?? ""}|${quantity ?? ""}';
  }

  /// Checks whether the checkout preview has valid order groups and items.
  bool get isCheckoutValid {
    final preview = state.data;
    if (preview == null) return false;
    if (preview.orderGroups.isEmpty) return false;
    if (preview.itemsCount <= 0) return false;
    if (preview.orderGroups.every((g) => g.items.isEmpty)) return false;
    return effectiveGrandTotal >= 0;
  }

  /// Loads checkout breakdown from POST /api/v1/checkout/preview
  Future<void> loadCheckoutPreview({
    required String source,
    List<int>? cartItemIds,
    int? productId,
    int? auctionId,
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
      auctionId: auctionId,
      quantity: quantity,
    );
    if (_checkoutContextSignature != null &&
        _checkoutContextSignature != nextSignature) {
      resetIdempotencyKey();
    }
    _checkoutContextSignature = nextSignature;

    final normalizedCartItemIds = cartItemIds
        ?.where((id) => id != 0)
        .toSet()
        .toList();

    _source = source;
    _effectiveOrderSource = source.trim().toUpperCase();
    _cartItemIds =
        (normalizedCartItemIds != null && normalizedCartItemIds.isNotEmpty)
            ? normalizedCartItemIds
            : null;
    _productId = productId;
    _auctionId = auctionId;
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
          auctionId: auctionId,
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

    if (state.data != null) {
      _syncPreviewFinancialsLocally();
    }
  }

  Future<CheckoutPreviewModel> _resolveCheckoutPreview({
    required String source,
    List<int>? cartItemIds,
    int? productId,
    int? auctionId,
    int? quantity,
    int? addressId,
    required bool refreshAddressFromServer,
  }) async {
    final normalizedSource = source.trim().toUpperCase();

    // Direct won-auction checkout with explicit auctionId
    if ((normalizedSource == 'AUCTION' ||
            (auctionId != null && auctionId > 0)) &&
        (cartItemIds == null || cartItemIds.isEmpty)) {
      if (auctionId != null && auctionId > 0) {
        try {
          _effectiveOrderSource = 'AUCTION';
          _auctionId = auctionId;
          final auctionPreview = await repository.previewCheckout(
            source: 'AUCTION',
            auctionId: auctionId,
            addressId: addressId,
            shippingMethod: _selectedShippingMethod,
            paymentMethod: _selectedPaymentMethod,
            voucherCode: _appliedVoucherCode,
            note: orderNote,
          );
          // Mark items as won-auction items for consistent badge rendering
          final taggedGroups = auctionPreview.orderGroups
              .map(
                (group) => CheckoutOrderGroupPreviewModel(
                  sellerId: group.sellerId,
                  shopName: group.shopName,
                  shopSlug: group.shopSlug,
                  avatarUrl: group.avatarUrl,
                  trustScore: group.trustScore,
                  items: group.items
                      .map(
                        (item) => item.copyWith(
                          isAuctionItem: true,
                          auctionId: item.auctionId ?? auctionId,
                        ),
                      )
                      .toList(),
                  itemSubtotal: group.itemSubtotal,
                  shippingMethod: group.shippingMethod,
                  shippingFee: group.shippingFee,
                  voucherCode: group.voucherCode,
                  discountAmount: group.discountAmount,
                  protectionFeeRate: group.protectionFeeRate,
                  protectionFixedFee: group.protectionFixedFee,
                  buyerProtectionFee: group.buyerProtectionFee,
                  totalAmount: group.totalAmount,
                  sellerNetAmount: group.sellerNetAmount,
                ),
              )
              .toList();
          return auctionPreview.copyWith(orderGroups: taggedGroups);
        } catch (_) {
          // Fallback to cart lookup below
          final cart = await repository.fetchCart();
          final fallback = await _buildAuctionPreviewFromCart(
            cart: cart,
            targetProductId: productId,
            targetAuctionId: auctionId,
            addressId: addressId,
            refreshAddressFromServer: refreshAddressFromServer,
          );
          if (fallback != null) {
            return fallback;
          }
          rethrow;
        }
      }
    }

    if (normalizedSource == 'BUY_NOW') {
      _effectiveOrderSource = 'BUY_NOW';
      _auctionId = null;
      return repository.previewCheckout(
        source: normalizedSource,
        productId: productId,
        quantity: quantity,
        addressId: addressId,
        shippingMethod: _selectedShippingMethod,
        paymentMethod: _selectedPaymentMethod,
        voucherCode: _appliedVoucherCode,
        note: orderNote,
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
        targetAuctionId: auctionId,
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
        shippingMethod: _selectedShippingMethod,
        paymentMethod: _selectedPaymentMethod,
        voucherCode: _appliedVoucherCode,
        note: orderNote,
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
        targetAuctionId: auctionId,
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
    int? targetAuctionId,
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
        if (targetAuctionId != null && targetAuctionId > 0) {
          return item.auctionId == targetAuctionId;
        }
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
      final double shipFee = shippingFeePerOrder;
      final double groupTotal = itemSubtotal + shipFee + protectionFee;

      groups.add(
        CheckoutOrderGroupPreviewModel(
          sellerId: group.sellerId,
          shopName: group.shopName,
          shopSlug: group.shopSlug,
          avatarUrl: group.avatarUrl,
          trustScore: group.trustScore,
          items: matchedItems,
          itemSubtotal: itemSubtotal,
          shippingMethod: _selectedShippingMethod,
          shippingFee: shipFee,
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
    int? targetAuctionId,
    List<int>? targetNegativeCartIds,
    int? addressId,
    required bool refreshAddressFromServer,
  }) async {
    final groups = _extractAuctionOrderGroups(
      cart: cart,
      targetProductId: targetProductId,
      targetAuctionId: targetAuctionId,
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
      _auctionId = targetAuctionId;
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
      shippingMethod: _selectedShippingMethod,
      voucherCode: _appliedVoucherCode,
      shippingAddress: resolvedAddress,
      orderGroups: groups,
      sellersCount: groups.length,
      itemsCount: totalCount,
      totalItemSubtotal: totalSubtotal,
      totalShippingFee: totalShipping,
      totalBuyerProtectionFee: totalProtectionFee,
      totalDiscountAmount: 0.0,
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

  /// Updates delivery address immediately on UI and resets idempotency key.
  void updateShippingAddress(UserAddressModel address) {
    selectedAddress = address;
    resetIdempotencyKey();
    final preview = state.data;
    if (preview != null) {
      setSuccess(preview.copyWith(shippingAddress: address));
    } else {
      notifyListeners();
    }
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

  /// Resolves the complete list of selected cart item IDs (positive cart_item IDs and negative
  /// virtual won-auction IDs) so multi-product / multi-shop cart checkout never drops items.
  Future<List<int>?> _resolveCartItemIdsForSubmit(
    CheckoutPreviewModel preview,
  ) async {
    if (_effectiveOrderSource != 'CART') {
      return _cartItemIds;
    }

    final resolved = <int>{};
    if (_cartItemIds != null) {
      for (final id in _cartItemIds!) {
        if (id != 0) resolved.add(id);
      }
    }

    final previewItems = preview.orderGroups.expand((g) => g.items).toList();
    for (final item in previewItems) {
      if (item.id != 0) {
        resolved.add(item.id);
      } else if (item.isAuctionItem &&
          item.auctionId != null &&
          item.auctionId! > 0) {
        resolved.add(-item.auctionId!);
      }
    }

    if (resolved.isEmpty && previewItems.isNotEmpty) {
      try {
        final cart = await repository.fetchCart();
        final previewProductIds = previewItems
            .map((i) => i.productId)
            .where((id) => id > 0)
            .toSet();
        for (final group in cart.sellerGroups) {
          for (final item in group.items) {
            if (!item.isSelectable) continue;
            final matchesPreview = previewProductIds.contains(item.productId);
            if ((matchesPreview || item.effectiveIsSelected) && item.id != 0) {
              resolved.add(item.id);
            }
          }
        }
      } catch (_) {
        // Fallback to server-side is_selected = true items if cart lookup fails
      }
    }

    return resolved.isNotEmpty ? resolved.toList() : null;
  }

  /// Places the order and returns the Payment session.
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
      final resolvedCartItemIds = await _resolveCartItemIdsForSubmit(preview);
      final paymentSession = await repository.placeOrder(
        source: _effectiveOrderSource,
        cartItemIds: resolvedCartItemIds,
        productId: _productId,
        auctionId: _auctionId,
        quantity: _quantity,
        shippingAddressId: selectedAddress!.id,
        shippingMethod: _selectedShippingMethod,
        paymentMethod: _selectedPaymentMethod,
        voucherCode: _appliedVoucherCode,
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

  /// Confirms simulated VN-Pay / Bank Transfer payment from the quick-pay BottomSheet.
  Future<PaymentSessionModel?> confirmQuickPayment(int paymentId) async {
    try {
      return await repository.simulatePaymentSuccess(paymentId);
    } catch (e) {
      _submitErrorMessage =
          'Không thể xác nhận thanh toán: ${_extractErrorMessage(e)}';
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
