import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/state/base_view_model.dart';
import '../../../core/utils/safe_json_parser.dart';
import '../models/seller_product_item_model.dart';
import '../repositories/seller_channel_repository.dart';

/// ViewModel managing Seller Products (fixed-price & auction) backed 100% by real API (M-SL-02).
class SellerListingsViewModel extends BaseViewModel<List<SellerProductItemModel>> {
  final SellerChannelRepository repository;

  String _selectedStatus = 'ACTIVE';
  int _currentPage = 1;
  bool _hasMore = false;
  final bool _isLoadingMore = false;
  bool _isLoadingProducts = false;
  bool _hasLoadedOnce = false;
  String? _inFlightStatus;
  String? actionErrorMessage;
  final Set<int> _startingAuctionProductIds = <int>{};

  SellerListingsViewModel({required this.repository});

  String get selectedStatus => _selectedStatus;
  bool get hasMore => _hasMore;
  bool get isLoadingMore => _isLoadingMore;
  bool get isLoadingProducts => _isLoadingProducts;
  bool get hasLoadedOnce => _hasLoadedOnce;
  bool isStartingAuction(int productId) =>
      _startingAuctionProductIds.contains(productId);

  String _normalizeStatus(String status) {
    final upper = status.trim().toUpperCase();
    if (upper.isEmpty || upper == 'ALL') return 'ALL';
    if (upper == 'APPROVED' || upper == 'ACTIVE') return 'ACTIVE';
    if (upper == 'SOLD' || upper == 'SOLD_OUT') return 'SOLD_OUT';
    if (upper == 'HIDDEN') return 'HIDDEN';
    if (upper == 'AUCTION') return 'AUCTION';
    return upper;
  }

  /// Single initialization entry point so opening the screen loads products strictly once.
  Future<void> initAndLoad(String initialStatus) async {
    final normalized = _normalizeStatus(initialStatus);
    if (_hasLoadedOnce && _selectedStatus == normalized) {
      return;
    }
    _selectedStatus = normalized;
    await loadProducts(refresh: true, force: true);
  }

  void setStatusFilter(String status) {
    final normalized = _normalizeStatus(status);
    if (_selectedStatus == normalized && _hasLoadedOnce) {
      return;
    }
    if (_selectedStatus != normalized) {
      _selectedStatus = normalized;
      loadProducts(refresh: true, force: true);
    }
  }

  /// Loads seller products directly from GET /api/v1/seller/products (zero local mock fallback)
  Future<void> loadProducts({bool refresh = false, bool force = false}) async {
    if (_isLoadingProducts && _inFlightStatus == _selectedStatus) {
      return;
    }
    if (!force && !refresh && _hasLoadedOnce) {
      return;
    }

    if (refresh) {
      _currentPage = 1;
    }

    final requestedStatus = _selectedStatus;
    _isLoadingProducts = true;
    _inFlightStatus = requestedStatus;
    try {
      await runCatching(
        () async {
          final res = await repository.fetchSellerProducts(
            status: requestedStatus,
            page: _currentPage,
          );
          _hasMore = res.meta.hasMorePages;
          return res.items;
        },
        isEmpty: (items) => items.isEmpty,
        emptyMessage: 'Không có sản phẩm nào trong mục này.',
      );
      _hasLoadedOnce = true;
    } finally {
      if (_inFlightStatus == requestedStatus) {
        _isLoadingProducts = false;
        _inFlightStatus = null;
      }
    }
  }

  /// Toggles visibility between APPROVED and HIDDEN via PATCH /api/v1/seller/products/{id}/status
  Future<bool> toggleVisibility(int productId, String currentStatus) async {
    final nextStatus = currentStatus == 'APPROVED' ? 'HIDDEN' : 'APPROVED';
    final currentList = state.data ?? [];
    actionErrorMessage = null;

    try {
      final updated = await repository.quickUpdateProduct(
        productId,
        status: nextStatus,
      );

      if (_selectedStatus == 'ACTIVE' && nextStatus == 'HIDDEN') {
        final remaining =
            currentList.where((item) => item.id != productId).toList();
        if (remaining.isEmpty) {
          setEmpty('Không có sản phẩm nào trong mục này.');
        } else {
          setSuccess(remaining);
        }
      } else if (_selectedStatus == 'HIDDEN' && nextStatus == 'APPROVED') {
        final remaining =
            currentList.where((item) => item.id != productId).toList();
        if (remaining.isEmpty) {
          setEmpty('Không có sản phẩm nào trong mục này.');
        } else {
          setSuccess(remaining);
        }
      } else {
        final updatedList = currentList.map((item) {
          return item.id == productId ? updated : item;
        }).toList();
        setSuccess(updatedList);
      }
      return true;
    } catch (e) {
      actionErrorMessage = 'Không thể cập nhật trạng thái sản phẩm: $e';
      notifyListeners();
      return false;
    }
  }

  /// Quick-updates price and/or stock quantity via PATCH /api/v1/seller/products/{id}/status
  Future<bool> quickUpdateProduct(
    int productId, {
    double? price,
    int? availableQuantity,
    String? status,
  }) async {
    final currentList = state.data ?? [];
    actionErrorMessage = null;

    try {
      final updated = await repository.quickUpdateProduct(
        productId,
        price: price,
        availableQuantity: availableQuantity,
        status: status,
      );

      final updatedList = currentList.map((item) {
        return item.id == productId ? updated : item;
      }).toList();
      setSuccess(updatedList);
      return true;
    } catch (e) {
      actionErrorMessage = 'Không thể cập nhật sản phẩm: $e';
      notifyListeners();
      return false;
    }
  }

  /// Relists an auction product (DEC-02)
  Future<bool> relistProduct(
    int productId,
    Map<String, dynamic> scheduleData,
  ) async {
    try {
      await repository.relistAuctionProduct(productId, scheduleData);
      await loadProducts(refresh: true, force: true);
      return true;
    } catch (e) {
      return false;
    }
  }

  /// Manually starts an approved SCHEDULED auction via POST /api/v1/seller/products/{id}/start-auction.
  /// Returns the started auction ID on success, or null on failure.
  Future<int?> startAuction(int productId, {int? fallbackAuctionId}) async {
    if (_startingAuctionProductIds.contains(productId)) {
      return null;
    }

    actionErrorMessage = null;
    _startingAuctionProductIds.add(productId);
    notifyListeners();

    try {
      final data = await repository.startSellerAuction(productId);
      final nestedAuction = data['auction'] is Map
          ? Map<String, dynamic>.from(data['auction'] as Map)
          : null;
      final startedAuctionId =
          SafeJsonParser.toNullableInt(nestedAuction?['id'] ?? data['id']) ??
          fallbackAuctionId;

      await loadProducts(refresh: true, force: true);
      return startedAuctionId;
    } catch (e) {
      actionErrorMessage = e is ApiException
          ? e.message
          : 'Không thể mở phiên đấu giá: $e';
      notifyListeners();
      return null;
    } finally {
      _startingAuctionProductIds.remove(productId);
      notifyListeners();
    }
  }

  /// Deletes or archives a draft listing
  Future<bool> deleteDraft(int productId) async {
    final currentList = state.data ?? [];
    final updatedList = currentList.where((p) => p.id != productId).toList();
    setSuccess(updatedList);

    try {
      await repository.updateProductStatus(productId, 'ARCHIVED');
      if (updatedList.isEmpty) {
        setEmpty('Không có sản phẩm nào trong mục này.');
      }
      return true;
    } catch (e) {
      setSuccess(currentList);
      return false;
    }
  }
}

/// Riverpod provider for SellerListingsViewModel
final sellerListingsViewModelProvider =
    ChangeNotifierProvider.autoDispose<SellerListingsViewModel>((ref) {
  final repo = ref.watch(sellerChannelRepositoryProvider);
  return SellerListingsViewModel(repository: repo);
});
