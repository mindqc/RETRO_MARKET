import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/state/base_view_model.dart';
import '../models/seller_dashboard_model.dart';
import '../models/seller_product_item_model.dart';
import '../models/seller_wallet_overview_model.dart';
import '../repositories/seller_channel_repository.dart';

/// ViewModel managing Seller Hub metrics (M-SL-01), auction summary counters,
/// and Wallet Ledger overview (M-SL-08).
class SellerHubViewModel extends BaseViewModel<SellerDashboardModel> {
  final SellerChannelRepository repository;

  SellerWalletOverviewModel? _walletOverview;
  List<SellerProductItemModel> _auctionItems = const [];
  bool _hasLoadedAuctions = false;
  bool _isLoadingWallet = false;
  bool _isLoadingDashboard = false;
  bool _hasLoadedOnce = false;
  DateTime? _lastRefreshAt;

  SellerHubViewModel({required this.repository});

  SellerWalletOverviewModel? get walletOverview => _walletOverview;
  List<SellerProductItemModel> get auctionItems => _auctionItems;
  bool get hasLoadedAuctions => _hasLoadedAuctions;
  bool get isLoadingWallet => _isLoadingWallet;
  bool get isLoadingDashboard => _isLoadingDashboard;
  bool get hasLoadedOnce => _hasLoadedOnce;

  int countAuctionsForTab(SellerAuctionTab tab) =>
      _auctionItems.where((item) => item.sellerAuctionTab == tab).length;

  int get scheduledAuctionsCount =>
      countAuctionsForTab(SellerAuctionTab.scheduled);
  int get liveAuctionsCount => countAuctionsForTab(SellerAuctionTab.live);
  int get pendingAuctionsCount => countAuctionsForTab(SellerAuctionTab.pending);
  int get endedAuctionsCount => countAuctionsForTab(SellerAuctionTab.ended);

  Future<void> _fetchAuctionSummarySafely() async {
    try {
      final items = await repository.fetchSellerAuctionProducts();
      _auctionItems = items
          .where((item) => item.sellerAuctionTab != null)
          .toList();
      _hasLoadedAuctions = true;
    } catch (_) {
      // Keep previous auction counts if auction fetch fails so dashboard stays usable.
    }
  }

  /// Loads dashboard metrics from GET /api/v1/seller/dashboard and auction summary counts
  Future<void> loadDashboard({bool force = false}) async {
    if (_isLoadingDashboard) return;
    if (!force && _hasLoadedOnce) return;

    _isLoadingDashboard = true;
    try {
      await runCatching(
        () => repository.fetchDashboard(),
        emptyMessage: 'Không có thông tin bảng điều khiển.',
      );
      await _fetchAuctionSummarySafely();
      _hasLoadedOnce = true;
      _lastRefreshAt = DateTime.now();
      notifyListeners();
    } finally {
      _isLoadingDashboard = false;
    }
  }

  /// Loads wallet balance and transaction ledger (M-SL-08)
  Future<void> loadWalletLedger({int page = 1}) async {
    if (_isLoadingWallet) return;
    _isLoadingWallet = true;
    notifyListeners();

    try {
      final res = await repository.fetchWalletLedger(page: page);
      _walletOverview = res;
      _isLoadingWallet = false;
      notifyListeners();
    } catch (e) {
      _isLoadingWallet = false;
      notifyListeners();
    }
  }

  /// Pull to refresh dashboard & auction counters
  Future<void> refresh({bool force = false}) async {
    if (_isLoadingDashboard) return;
    if (!force &&
        _lastRefreshAt != null &&
        DateTime.now().difference(_lastRefreshAt!) <
            const Duration(seconds: 3)) {
      return;
    }

    if (state.data == null) {
      await loadDashboard(force: true);
      return;
    }

    _isLoadingDashboard = true;
    try {
      final res = await repository.fetchDashboard();
      await _fetchAuctionSummarySafely();
      _hasLoadedOnce = true;
      _lastRefreshAt = DateTime.now();
      setSuccess(res);
    } catch (_) {
      // Keep existing dashboard data on refresh failure without triggering a retry loop.
    } finally {
      _isLoadingDashboard = false;
    }
  }
}

/// Signal incremented whenever an order transitions to COMPLETED or seller order metrics change.
final sellerHubRefreshTickProvider = StateProvider<int>((ref) => 0);

/// Riverpod provider for SellerHubViewModel
final sellerHubViewModelProvider =
    ChangeNotifierProvider.autoDispose<SellerHubViewModel>((ref) {
  final repo = ref.watch(sellerChannelRepositoryProvider);
  final vm = SellerHubViewModel(repository: repo);

  ref.listen<int>(sellerHubRefreshTickProvider, (previous, next) {
    if (previous != null && previous != next) {
      vm.refresh(force: true);
    }
  });

  return vm;
});
