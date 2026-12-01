import 'dart:async';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/demo/retro_demo_marketplace_store.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/error/error_code_enum.dart';
import '../../../core/services/lifecycle_polling_controller.dart';
import '../../../core/services/server_time_service.dart';
import '../../../core/state/base_view_model.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../models/auction_detail_model.dart';
import '../models/outbid_conflict_state_model.dart';
import '../repositories/auction_repository.dart';

/// ViewModel managing Live Bidding Room (M-AC-03), real-time short-polling,
/// anti-sniping alerts, bid placement with 409 conflict retention, close-early, and relist.
class LiveAuctionViewModel extends BaseViewModel<AuctionDetailModel> {
  final int auctionId;
  final AuctionRepository repository;
  final int? currentUserId;
  final bool enablePolling;
  final RetroDemoMarketplaceStore? demoStore;

  static const int maxSettlementRetries = 5;
  static const Duration settlementRetryInterval = Duration(seconds: 2);

  AuctionDetailModel? _auction;
  LifecyclePollingController? _pollingController;
  Timer? _pollTimer;
  Timer? _settlementRetryTimer;
  Timer? _expiryAutoSettleTimer;
  bool _isPollingInFlight = false;
  bool _isSettleRequestInFlight = false;
  bool _isSettlingAfterExpiry = false;
  bool _settlementFailed = false;
  int _settlementAttemptCount = 0;
  bool _isDisposed = false;

  bool _isSubmittingBid = false;
  bool _isClosingEarly = false;
  bool _isRelisting = false;
  bool _justTriggeredAntiSniping = false;
  int _antiSnipingNotificationVersion = 0;
  bool _isUsingDemoFallback = false;
  OutbidConflictStateModel? _outbidConflict;
  String? _bidErrorMessage;

  LiveAuctionViewModel({
    required this.auctionId,
    required this.repository,
    this.currentUserId,
    this.enablePolling = true,
    this.demoStore,
  });

  AuctionDetailModel? get auction => _auction;
  bool get isSubmittingBid => _isSubmittingBid;
  bool get isClosingEarly => _isClosingEarly;
  bool get isRelisting => _isRelisting;
  bool get isSettlingAfterExpiry => _isSettlingAfterExpiry;
  bool get settlementFailed => _settlementFailed;
  int get settlementAttemptCount => _settlementAttemptCount;
  bool get justTriggeredAntiSniping => _justTriggeredAntiSniping;
  int get antiSnipingNotificationVersion => _antiSnipingNotificationVersion;
  bool get isUsingDemoFallback => _isUsingDemoFallback;
  OutbidConflictStateModel? get outbidConflict => _outbidConflict;
  String? get bidErrorMessage => _bidErrorMessage;
  LifecyclePollingController? get pollingController => _pollingController;

  void _startPolling() {
    if (!enablePolling || _isDisposed || _isUsingDemoFallback) return;
    _pollTimer?.cancel();
    _pollTimer = Timer.periodic(
      const Duration(seconds: 3),
      (_) => _pollAuctionRoom(),
    );
  }

  /// Schedules automatic settlement at the exact moment the live auction countdown reaches 00:00:00.
  void _scheduleAutoSettlement(AuctionDetailModel auction) {
    _expiryAutoSettleTimer?.cancel();
    _expiryAutoSettleTimer = null;

    if (_isDisposed || _isUsingDemoFallback || !auction.isLive) return;

    final now = ServerTimeService.instance.now();
    final remaining = auction.auctionEndsAt.difference(now);

    if (remaining <= Duration.zero) {
      if (!_isSettlingAfterExpiry && !_isSettleRequestInFlight && !_settlementFailed) {
        unawaited(refreshAfterExpiry());
      }
      return;
    }

    _expiryAutoSettleTimer = Timer(
      remaining + const Duration(milliseconds: 120),
      () {
        if (_isDisposed || _auction == null || !_auction!.isLive) return;
        unawaited(refreshAfterExpiry());
      },
    );
  }

  /// Stops active 3-second polling timer and any settlement timers immediately.
  void stopPolling() {
    _pollTimer?.cancel();
    _pollTimer = null;
    _settlementRetryTimer?.cancel();
    _settlementRetryTimer = null;
    _expiryAutoSettleTimer?.cancel();
    _expiryAutoSettleTimer = null;
    _pollingController?.pause();
  }

  /// Loads full auction room detail initially and starts polling if live
  Future<void> loadAuction() async {
    _settlementRetryTimer?.cancel();
    _settlementRetryTimer = null;
    _expiryAutoSettleTimer?.cancel();
    _expiryAutoSettleTimer = null;
    _isSettleRequestInFlight = false;
    _isSettlingAfterExpiry = false;
    _settlementFailed = false;
    _settlementAttemptCount = 0;
    setLoading();

    final demoAuction = demoStore?.getDemoAuctionDetail(auctionId);
    if (demoAuction != null) {
      _isUsingDemoFallback = true;
      _auction = demoAuction;
      setSuccess(demoAuction);
      return;
    }

    try {
      final res = await repository.fetchAuctionDetail(
        auctionId,
        currentUserId: currentUserId,
      );
      _isUsingDemoFallback = false;
      final locallyRegistered =
          demoStore?.isAuctionRegistered(auctionId) ?? false;
      _auction = locallyRegistered && !res.isWatching
          ? res.copyWith(isWatching: true)
          : res;
      setSuccess(_auction!);

      if (enablePolling && (res.isLive || res.isScheduled)) {
        _startPolling();
      } else if (!res.isLive && !res.isScheduled) {
        stopPolling();
      }

      if (res.isLive) {
        _scheduleAutoSettlement(_auction!);
      }
    } catch (e) {
      final fallback = demoStore?.getDemoAuctionDetail(auctionId);
      if (fallback != null) {
        _isUsingDemoFallback = true;
        _auction = fallback;
        setSuccess(fallback);
        return;
      }
      setError(e.toString());
    }
  }

  /// Manually retries settlement when the user taps "Tải lại kết quả phiên".
  Future<void> retrySettlement() {
    return refreshAfterExpiry(retryAttempt: 0, manual: true);
  }

  /// Immediately calls settlement when countdown hits zero.
  /// Retries every 2 seconds (up to 5 attempts) if the server still reports LIVE/ACTIVE
  /// due to minor clock drift. Stops loading immediately on ENDED/UNSOLD or API error.
  Future<void> refreshAfterExpiry({
    int retryAttempt = 0,
    bool manual = false,
  }) async {
    if (_isDisposed || _isUsingDemoFallback) return;
    if (_isSettleRequestInFlight && !manual) return;

    _settlementRetryTimer?.cancel();
    _settlementRetryTimer = null;
    _expiryAutoSettleTimer?.cancel();
    _expiryAutoSettleTimer = null;

    if (manual || retryAttempt == 0) {
      _settlementFailed = false;
    }
    _settlementAttemptCount = retryAttempt + 1;
    _isSettleRequestInFlight = true;

    if (!_isSettlingAfterExpiry) {
      _isSettlingAfterExpiry = true;
      notifyListeners();
    }

    try {
      final previous = _auction;
      final updated = await repository.settleAuction(
        auctionId,
        currentUserId: currentUserId,
      );
      _isSettleRequestInFlight = false;
      if (_isDisposed) return;

      final endTimeExtended =
          previous != null &&
          updated.auctionEndsAt.isAfter(previous.auctionEndsAt) &&
          updated.auctionEndsAt.difference(previous.auctionEndsAt).inSeconds > 0;
      final extendedCountIncreased =
          previous != null && updated.extendedCount > previous.extendedCount;

      if (endTimeExtended || extendedCountIncreased) {
        _justTriggeredAntiSniping = true;
        _antiSnipingNotificationVersion++;
      }

      _auction = updated;
      setSuccess(updated);

      if (updated.isCompleted) {
        _isSettlingAfterExpiry = false;
        _settlementFailed = false;
        stopPolling();
        notifyListeners();
        return;
      }

      // If the server extended the auction end time into the future, resume live room cleanly.
      if (updated.isLive &&
          updated.auctionEndsAt.isAfter(ServerTimeService.instance.now())) {
        _isSettlingAfterExpiry = false;
        _settlementFailed = false;
        _startPolling();
        _scheduleAutoSettlement(updated);
        notifyListeners();
        return;
      }

      // Server still returned LIVE/ACTIVE (e.g. 1-2s clock skew) -> retry every 2s up to 5 attempts.
      if (retryAttempt + 1 < maxSettlementRetries) {
        _settlementRetryTimer = Timer(
          settlementRetryInterval,
          () => refreshAfterExpiry(retryAttempt: retryAttempt + 1),
        );
        return;
      }

      // Exhausted 5 attempts without settlement -> stop spinner and show reload button.
      _isSettlingAfterExpiry = false;
      _settlementFailed = true;
      notifyListeners();
    } catch (_) {
      _isSettleRequestInFlight = false;
      if (_isDisposed) return;
      _isSettlingAfterExpiry = false;
      _settlementFailed = true;
      notifyListeners();
    }
  }

  /// Forces a fresh GET /api/v1/auctions/{id} to synchronize overdue payment cancellation from server.
  Future<void> syncPaymentDeadlineExpiry() async {
    if (_isDisposed || _isUsingDemoFallback) return;
    await _pollAuctionRoom(force: true);
  }

  /// Background polling cycle (every 3s) without triggering full screen loading indicator
  Future<void> _pollAuctionRoom({bool force = false}) async {
    if (_isDisposed || _auction == null || _isUsingDemoFallback) return;
    if (_isPollingInFlight && !force) return;
    _isPollingInFlight = true;
    try {
      final previous = _auction!;
      final updated = await repository.fetchAuctionDetail(
        auctionId,
        currentUserId: currentUserId,
      );
      if (_isDisposed) return;

      // Detect Anti-Sniping extension when end_time increases or extended_count increments
      final endTimeExtended =
          updated.auctionEndsAt.isAfter(previous.auctionEndsAt) &&
          updated.auctionEndsAt.difference(previous.auctionEndsAt).inSeconds > 0;
      if (endTimeExtended || updated.extendedCount > previous.extendedCount) {
        _justTriggeredAntiSniping = true;
        _antiSnipingNotificationVersion++;
      }

      _auction = updated;
      setSuccess(updated);

      // If auction finished, stop polling and clear any settling indicator immediately
      if (updated.isCompleted) {
        _isSettlingAfterExpiry = false;
        _settlementFailed = false;
        stopPolling();
      } else if (updated.isLive) {
        _scheduleAutoSettlement(updated);
      }
    } catch (_) {
      // Swallowed during background polling
    } finally {
      _isPollingInFlight = false;
    }
  }

  /// Places a concurrent bid on the auction (M-AC-04 / BR-AU-03)
  /// If 409 conflict occurs, retains and updates state so bottom sheet can adapt immediately
  Future<bool> placeBid(double bidAmount) async {
    _isSubmittingBid = true;
    _bidErrorMessage = null;
    _outbidConflict = null;
    notifyListeners();

    if (_isUsingDemoFallback && demoStore != null && _auction != null) {
      if (bidAmount < _auction!.minimumNextBid) {
        _isSubmittingBid = false;
        _bidErrorMessage = 'Mức giá phải đạt tối thiểu theo bước giá quy định.';
        notifyListeners();
        return false;
      }

      final previousExtCount = _auction!.extendedCount;
      final previousEndsAt = _auction!.auctionEndsAt;
      final updated = demoStore!.placeLocalDemoBid(
        auctionId: auctionId,
        bidAmount: bidAmount,
        bidderId: currentUserId ?? 999,
      );
      _isSubmittingBid = false;
      if (updated != null) {
        if (updated.extendedCount > previousExtCount ||
            updated.auctionEndsAt.isAfter(previousEndsAt)) {
          _justTriggeredAntiSniping = true;
          _antiSnipingNotificationVersion++;
        }
        _auction = updated;
        setSuccess(updated);
        notifyListeners();
        return true;
      }
      _bidErrorMessage = 'Không thể đặt giá cho phiên đấu giá này.';
      notifyListeners();
      return false;
    }

    try {
      final previousEndsAt = _auction?.auctionEndsAt;
      final result = await repository.placeBid(
        auctionId,
        bidAmount,
        currentUserId: currentUserId,
      );
      final updatedAuction = result['auction'] as AuctionDetailModel;
      final triggeredAntiSniping =
          (result['triggered_anti_sniping'] as bool? ?? false) ||
          (result['extended'] as bool? ?? false);
      final endTimeExtended =
          previousEndsAt != null &&
          updatedAuction.auctionEndsAt.isAfter(previousEndsAt);

      _auction = updatedAuction;
      if (triggeredAntiSniping || endTimeExtended) {
        _justTriggeredAntiSniping = true;
        _antiSnipingNotificationVersion++;
      }

      setSuccess(updatedAuction);
      if (updatedAuction.isLive) {
        _scheduleAutoSettlement(updatedAuction);
      }
      _isSubmittingBid = false;
      notifyListeners();
      return true;
    } on ApiException catch (e) {
      _isSubmittingBid = false;
      if (e.errorCodeEnum == ErrorCodeEnum.auctionOutbidConflict ||
          e.statusCode == 409) {
        // Extract 409 Conflict latest_state
        if (e.latestState != null) {
          final conflictState = OutbidConflictStateModel.fromJson(
            e.latestState!,
          );
          _outbidConflict = conflictState;

          // Merge latest state into local auction model
          if (_auction != null) {
            _auction = _auction!.copyWith(
              currentHighestBid: conflictState.currentHighestBid,
              minimumNextBid: conflictState.minimumNextBid,
              bidCount: conflictState.bidCount,
              auctionEndsAt: conflictState.auctionEndsAt,
              extendedCount: conflictState.extendedCount,
              isLeading: false,
              isOutbid: true,
            );
            setSuccess(_auction!);
          }
        }
        _bidErrorMessage = e.message;
      } else {
        _bidErrorMessage = e.message;
      }
      notifyListeners();
      return false;
    } catch (e) {
      _isSubmittingBid = false;
      _bidErrorMessage = e.toString();
      notifyListeners();
      return false;
    }
  }

  /// Clears 409 conflict and bid error message
  void clearConflict() {
    _outbidConflict = null;
    _bidErrorMessage = null;
    notifyListeners();
  }

  /// Clears anti-sniping trigger banner
  void dismissAntiSnipingBanner() {
    _justTriggeredAntiSniping = false;
    notifyListeners();
  }

  /// Toggles watch / seat reservation status
  Future<bool> toggleWatch() async {
    if (_auction == null) return false;
    final oldWatching = _auction!.isWatching;
    final newWatching = !oldWatching;

    if (_isUsingDemoFallback && demoStore != null) {
      final nowRegistered = demoStore!.toggleLocalAuctionRegistration(
        auctionId,
      );
      _auction =
          demoStore!.getDemoAuctionDetail(auctionId) ??
          _auction!.copyWith(isWatching: nowRegistered);
      setSuccess(_auction!);
      return nowRegistered;
    }

    _auction = _auction!.copyWith(isWatching: newWatching);
    setSuccess(_auction!);

    try {
      final actual = await repository.toggleWatch(auctionId);
      if (_auction!.isWatching != actual) {
        _auction = _auction!.copyWith(isWatching: actual);
        setSuccess(_auction!);
      }
      if (demoStore != null &&
          demoStore!.isAuctionRegistered(auctionId) != actual) {
        demoStore!.toggleLocalAuctionRegistration(auctionId);
      }
      return actual;
    } catch (_) {
      if (demoStore != null) {
        final localStatus = demoStore!.toggleLocalAuctionRegistration(
          auctionId,
        );
        if (_auction!.isWatching != localStatus) {
          _auction = _auction!.copyWith(isWatching: localStatus);
          setSuccess(_auction!);
        }
        return localStatus;
      }
      _auction = _auction!.copyWith(isWatching: oldWatching);
      setSuccess(_auction!);
      return oldWatching;
    }
  }

  /// Seller closes auction early for current highest bidder (M-AC-05 / BR-AU-05)
  Future<bool> closeEarly() async {
    _isClosingEarly = true;
    notifyListeners();

    try {
      final res = await repository.closeEarly(
        auctionId,
        currentUserId: currentUserId,
      );
      _auction = res;
      setSuccess(res);
      stopPolling();
      _isClosingEarly = false;
      notifyListeners();
      return true;
    } catch (e) {
      _isClosingEarly = false;
      _bidErrorMessage = e.toString();
      notifyListeners();
      return false;
    }
  }

  /// Seller relists unsold or defaulted product into a new auction (M-AC-06 / DEC-02)
  Future<AuctionDetailModel?> relistAuction({
    required double startingPrice,
    required double minBidIncrement,
    required DateTime auctionStartsAt,
    required DateTime auctionEndsAt,
    double? reservePrice,
  }) async {
    if (_auction == null) return null;
    _isRelisting = true;
    notifyListeners();

    try {
      final newAuction = await repository.relistAuction(
        _auction!.productId,
        startingPrice: startingPrice,
        minBidIncrement: minBidIncrement,
        auctionStartsAt: auctionStartsAt,
        auctionEndsAt: auctionEndsAt,
        reservePrice: reservePrice,
        currentUserId: currentUserId,
      );

      _isRelisting = false;
      notifyListeners();
      return newAuction;
    } catch (e) {
      _isRelisting = false;
      _bidErrorMessage = e.toString();
      notifyListeners();
      return null;
    }
  }

  @override
  void dispose() {
    _isDisposed = true;
    _pollTimer?.cancel();
    _pollTimer = null;
    _settlementRetryTimer?.cancel();
    _settlementRetryTimer = null;
    _expiryAutoSettleTimer?.cancel();
    _expiryAutoSettleTimer = null;
    _pollingController?.dispose();
    super.dispose();
  }
}

/// Riverpod family provider for LiveAuctionViewModel
final liveAuctionViewModelProvider =
    ChangeNotifierProvider.autoDispose.family<LiveAuctionViewModel, int>((
      ref,
      auctionId,
    ) {
      final repo = ref.watch(auctionRepositoryProvider);
      final authVm = ref.watch(authViewModelProvider);
      final demoStore = ref.read(retroDemoStoreProvider);
      final vm = LiveAuctionViewModel(
        auctionId: auctionId,
        repository: repo,
        currentUserId: authVm.currentUser?.id,
        demoStore: demoStore,
      );
      vm.loadAuction();
      return vm;
    });
