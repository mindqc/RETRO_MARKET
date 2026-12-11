import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/state/base_view_model.dart';
import '../models/seller_bank_account_model.dart';
import '../models/seller_dashboard_model.dart';
import '../models/seller_product_item_model.dart';
import '../models/seller_wallet_overview_model.dart';
import '../models/seller_wallet_stats_model.dart';
import '../models/wallet_transaction_model.dart';
import '../repositories/seller_channel_repository.dart';

/// ViewModel managing Seller Hub metrics (M-SL-01), auction summary counters,
/// and Wallet Ledger overview / bank accounts / withdrawals / revenue stats (M-SL-08).
class SellerHubViewModel extends BaseViewModel<SellerDashboardModel> {
  final SellerChannelRepository repository;

  SellerWalletOverviewModel? _walletOverview;
  List<SellerBankAccountModel> _bankAccounts = const [];
  SellerWalletStatsModel? _walletStats;
  String _selectedStatsPeriod = 'month';
  List<SellerProductItemModel> _auctionItems = const [];
  bool _hasLoadedAuctions = false;
  bool _isLoadingWallet = false;
  bool _isLoadingBankAccounts = false;
  bool _isSavingBankAccount = false;
  bool _isWithdrawing = false;
  bool _isLoadingStats = false;
  String? _statsError;
  bool _isLoadingDashboard = false;
  bool _hasLoadedOnce = false;
  DateTime? _lastRefreshAt;

  SellerHubViewModel({required this.repository});

  SellerWalletOverviewModel? get walletOverview => _walletOverview;
  List<SellerBankAccountModel> get bankAccounts => _bankAccounts;
  SellerBankAccountModel? get defaultBankAccount {
    if (_bankAccounts.isEmpty) return null;
    for (final acc in _bankAccounts) {
      if (acc.isDefault) return acc;
    }
    return _bankAccounts.first;
  }

  SellerWalletStatsModel? get walletStats => _walletStats;
  String get selectedStatsPeriod => _selectedStatsPeriod;
  List<SellerProductItemModel> get auctionItems => _auctionItems;
  bool get hasLoadedAuctions => _hasLoadedAuctions;
  bool get isLoadingWallet => _isLoadingWallet;
  bool get isLoadingBankAccounts => _isLoadingBankAccounts;
  bool get isSavingBankAccount => _isSavingBankAccount;
  bool get isWithdrawing => _isWithdrawing;
  bool get isLoadingStats => _isLoadingStats;
  String? get statsError => _statsError;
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

  /// Loads wallet ledger, linked bank accounts, and current period stats together.
  Future<void> loadWalletScreenData({String? period}) async {
    await Future.wait<void>([
      loadWalletLedger(),
      loadBankAccounts(),
      loadWalletStats(period: period ?? _selectedStatsPeriod),
    ]);
  }

  /// Loads wallet balance and transaction ledger (M-SL-08)
  Future<void> loadWalletLedger({int page = 1}) async {
    if (_isLoadingWallet) return;
    _isLoadingWallet = true;
    notifyListeners();

    try {
      final res = await repository.fetchWalletLedger(page: page);
      _walletOverview = res;
    } catch (_) {
      // Preserve previous wallet overview on transient error.
    } finally {
      _isLoadingWallet = false;
      notifyListeners();
    }
  }

  /// Loads linked bank accounts for the authenticated seller
  Future<void> loadBankAccounts() async {
    if (_isLoadingBankAccounts) return;
    _isLoadingBankAccounts = true;
    notifyListeners();

    try {
      _bankAccounts = await repository.fetchBankAccounts();
    } catch (_) {
      // Keep existing list if fetch fails.
    } finally {
      _isLoadingBankAccounts = false;
      notifyListeners();
    }
  }

  /// Links a new bank account and immediately updates the local list.
  Future<SellerBankAccountModel> addBankAccount({
    required String bankCode,
    required String bankName,
    required String accountNumber,
    required String accountHolder,
    bool? isDefault,
  }) async {
    if (_isSavingBankAccount) {
      throw StateError('Đang lưu tài khoản ngân hàng...');
    }
    _isSavingBankAccount = true;
    notifyListeners();

    try {
      final created = await repository.createBankAccount(
        bankCode: bankCode,
        bankName: bankName,
        accountNumber: accountNumber,
        accountHolder: accountHolder,
        isDefault: isDefault,
      );
      _bankAccounts = await repository.fetchBankAccounts();
      return created;
    } finally {
      _isSavingBankAccount = false;
      notifyListeners();
    }
  }

  /// Deletes a linked bank account and immediately updates the local list.
  Future<void> deleteBankAccount(int id) async {
    await repository.deleteBankAccount(id);
    _bankAccounts = _bankAccounts.where((a) => a.id != id).toList();
    notifyListeners();
    await loadBankAccounts();
  }

  /// Executes simulated withdrawal, immediately updates available balance & prepends
  /// the new WITHDRAWAL transaction, then syncs stats in background.
  Future<({double availableBalance, WalletTransactionModel? transaction})>
      withdrawToBank({
    required int bankAccountId,
    required double amount,
  }) async {
    if (_isWithdrawing) {
      throw StateError('Đang xử lý yêu cầu rút tiền...');
    }
    _isWithdrawing = true;
    notifyListeners();

    try {
      final result = await repository.withdrawFunds(
        bankAccountId: bankAccountId,
        amount: amount,
      );

      final current = _walletOverview;
      if (current != null) {
        final updatedTxs = <WalletTransactionModel>[
          if (result.transaction != null) result.transaction!,
          ...current.transactions.where(
            (tx) => result.transaction == null || tx.id != result.transaction!.id,
          ),
        ];
        _walletOverview = current.copyWith(
          walletBalance: result.availableBalance,
          withdrawnTotal: current.withdrawnTotal + amount,
          transactions: updatedTxs,
        );
      }
      notifyListeners();

      // Re-sync wallet ledger & stats with server in background
      await Future.wait<void>([
        loadWalletLedger(),
        loadWalletStats(period: _selectedStatsPeriod),
      ]);

      return result;
    } finally {
      _isWithdrawing = false;
      notifyListeners();
    }
  }

  /// Loads revenue & withdrawal statistics for month | quarter | year
  Future<void> loadWalletStats({String? period}) async {
    final targetPeriod = (period ?? _selectedStatsPeriod).trim().toLowerCase();
    _selectedStatsPeriod = targetPeriod;
    _isLoadingStats = true;
    _statsError = null;
    notifyListeners();

    try {
      _walletStats = await repository.fetchWalletStats(period: targetPeriod);
    } on ApiException catch (e) {
      _statsError = e.message;
    } catch (_) {
      _statsError = 'Không thể tải thống kê doanh thu. Vui lòng thử lại.';
    } finally {
      _isLoadingStats = false;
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
