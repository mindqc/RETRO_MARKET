import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/error/api_exception.dart';
import '../../../core/state/base_view_model.dart';
import '../../../core/utils/safe_json_parser.dart';
import '../models/seller_product_item_model.dart';
import '../repositories/seller_channel_repository.dart';

/// ViewModel managing the Seller's Auctions across 4 lifecycle tabs:
/// Chờ mở phiên (SCHEDULED), Đang chạy (LIVE), Chờ duyệt (PENDING), Đã kết thúc (ENDED).
class SellerAuctionsViewModel extends BaseViewModel<List<SellerProductItemModel>> {
  final SellerChannelRepository repository;

  bool _isLoading = false;
  bool _hasLoadedOnce = false;
  String? actionErrorMessage;
  final Set<int> _startingProductIds = <int>{};

  SellerAuctionsViewModel({required this.repository});

  bool get isLoadingAuctions => _isLoading;
  bool get hasLoadedOnce => _hasLoadedOnce;
  bool isStartingAuction(int productId) =>
      _startingProductIds.contains(productId);

  List<SellerProductItemModel> get allAuctionItems => state.data ?? const [];

  List<SellerProductItemModel> itemsForTab(SellerAuctionTab tab) {
    return allAuctionItems
        .where((item) => item.sellerAuctionTab == tab)
        .toList();
  }

  int countForTab(SellerAuctionTab tab) => itemsForTab(tab).length;

  bool get hasLiveAuctions => countForTab(SellerAuctionTab.live) > 0;

  /// Loads seller's auction products once per screen mount unless force == true.
  Future<void> loadAuctions({bool force = false}) async {
    if (_isLoading) return;
    if (!force && _hasLoadedOnce) return;

    _isLoading = true;
    try {
      await runCatching(
        () async {
          final items = await repository.fetchSellerAuctionProducts();
          return items.where((item) => item.sellerAuctionTab != null).toList();
        },
        isEmpty: (_) => false,
      );
      _hasLoadedOnce = true;
    } finally {
      _isLoading = false;
    }
  }

  /// Manually starts an approved SCHEDULED auction via POST /api/v1/seller/products/{id}/start-auction.
  /// Returns the started auction ID on success, or null on failure.
  Future<int?> startAuction(int productId, {int? fallbackAuctionId}) async {
    if (_startingProductIds.contains(productId)) {
      return null;
    }

    actionErrorMessage = null;
    _startingProductIds.add(productId);
    notifyListeners();

    try {
      final data = await repository.startSellerAuction(productId);
      final nestedAuction = data['auction'] is Map
          ? Map<String, dynamic>.from(data['auction'] as Map)
          : null;
      final startedAuctionId =
          SafeJsonParser.toNullableInt(nestedAuction?['id'] ?? data['id']) ??
          fallbackAuctionId;

      await loadAuctions(force: true);
      return startedAuctionId;
    } catch (e) {
      actionErrorMessage = e is ApiException
          ? e.message
          : 'Không thể mở phiên đấu giá: $e';
      notifyListeners();
      return null;
    } finally {
      _startingProductIds.remove(productId);
      notifyListeners();
    }
  }
}

/// Riverpod provider for SellerAuctionsViewModel
final sellerAuctionsViewModelProvider =
    ChangeNotifierProvider.autoDispose<SellerAuctionsViewModel>((ref) {
  final repo = ref.watch(sellerChannelRepositoryProvider);
  return SellerAuctionsViewModel(repository: repo);
});
