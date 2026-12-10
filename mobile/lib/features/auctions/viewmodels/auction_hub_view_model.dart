import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/demo/retro_demo_marketplace_store.dart';
import '../../../core/network/api_envelope.dart';
import '../../../core/state/base_view_model.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../models/auction_card_model.dart';
import '../repositories/auction_repository.dart';

/// ViewModel managing the Scheduled Auction Hub (M-AC-01)
/// Supports tabs: live, ending_soon, upcoming, completed, all
class AuctionHubViewModel extends BaseViewModel<List<AuctionCardModel>> {
  final AuctionRepository repository;
  final int? currentUserId;
  final RetroDemoMarketplaceStore? demoStore;

  String _currentTab = 'live';
  PaginationMeta? _paginationMeta;
  bool _isLoadingMore = false;
  bool _isRefreshing = false;
  String? _inFlightTab;
  final List<AuctionCardModel> _items = [];

  AuctionHubViewModel({
    required this.repository,
    this.currentUserId,
    this.demoStore,
  });

  String get currentTab => _currentTab;
  List<AuctionCardModel> get items => List.unmodifiable(_items);
  PaginationMeta? get paginationMeta => _paginationMeta;
  bool get isLoadingMore => _isLoadingMore;
  bool get isRefreshing => _isRefreshing;
  bool get hasMore => _paginationMeta?.hasMorePages ?? false;

  /// Loads initial list for the specified tab (live, ending_soon, upcoming, completed, all)
  Future<void> switchTab(String tab) async {
    if (_currentTab == tab && _items.isNotEmpty) {
      await silentRefresh();
      return;
    }
    _currentTab = tab;
    await fetchInitial();
  }

  /// Fetches page 1 of current tab directly from GET /api/v1/auctions
  /// without mixing or falling back to demo data.
  /// When [silent] is true, refreshes in background without showing a loading
  /// state or clearing the currently displayed items.
  Future<void> fetchInitial({bool silent = false}) async {
    if (silent && _isRefreshing) return;
    if (!silent && _isRefreshing && _inFlightTab == _currentTab) return;

    final requestedTab = _currentTab;
    _isRefreshing = true;
    _inFlightTab = requestedTab;

    if (!silent) {
      setLoading();
    }

    try {
      final apiTab = requestedTab == 'all' ? 'live' : requestedTab;
      final res = await repository.fetchHubAuctions(
        tab: apiTab,
        page: 1,
        perPage: 12,
        currentUserId: currentUserId,
      );

      if (isDisposed || _currentTab != requestedTab) return;

      _items
        ..clear()
        ..addAll(res.items);
      _paginationMeta = res.meta;

      setSuccess(List.unmodifiable(_items));
    } catch (e) {
      if (isDisposed || _currentTab != requestedTab) return;
      if (!silent && _items.isEmpty) {
        setError(e.toString());
      }
    } finally {
      if (_inFlightTab == requestedTab) {
        _isRefreshing = false;
        _inFlightTab = null;
      }
    }
  }

  /// Silent background refresh without loading overlay or list flash.
  Future<void> silentRefresh() => fetchInitial(silent: true);

  /// Loads next page of current tab
  Future<void> loadMore() async {
    if (_isLoadingMore || !hasMore) return;
    final nextPage = (_paginationMeta?.currentPage ?? 1) + 1;

    _isLoadingMore = true;
    notifyListeners();

    try {
      final apiTab = _currentTab == 'all' ? 'live' : _currentTab;
      final res = await repository.fetchHubAuctions(
        tab: apiTab,
        page: nextPage,
        perPage: 12,
        currentUserId: currentUserId,
      );

      _items.addAll(res.items);
      _paginationMeta = res.meta;
      setSuccess(List.unmodifiable(_items));
    } catch (_) {
      // Keep existing data on loadMore error
    } finally {
      _isLoadingMore = false;
      notifyListeners();
    }
  }

  /// Optimistically toggles watch / seat-reservation status on an auction card
  Future<void> toggleWatch(int auctionId) async {
    final idx = _items.indexWhere((item) => item.id == auctionId);
    if (idx == -1) return;

    final oldItem = _items[idx];
    final newIsWatching = !oldItem.isWatching;

    // Optimistic update
    _items[idx] = oldItem.copyWith(isWatching: newIsWatching);
    notifyListeners();

    try {
      final actualStatus = await repository.toggleWatch(auctionId);
      if (_items[idx].isWatching != actualStatus) {
        _items[idx] = _items[idx].copyWith(isWatching: actualStatus);
        notifyListeners();
      }
    } catch (_) {
      _items[idx] = oldItem;
      notifyListeners();
    }
  }
}

/// Riverpod provider for AuctionHubViewModel
final auctionHubViewModelProvider =
    ChangeNotifierProvider.autoDispose<AuctionHubViewModel>((ref) {
      final repo = ref.watch(auctionRepositoryProvider);
      final authVm = ref.watch(authViewModelProvider);
      final vm = AuctionHubViewModel(
        repository: repo,
        currentUserId: authVm.currentUser?.id,
      );
      vm.fetchInitial();
      return vm;
    });
