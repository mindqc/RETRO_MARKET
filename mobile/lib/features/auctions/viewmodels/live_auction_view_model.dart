import 'dart:async';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/demo/retro_demo_marketplace_store.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/error/error_code_enum.dart';
import '../../../core/services/lifecycle_polling_controller.dart';
import '../../../core/services/server_time_service.dart';
import '../../../core/state/base_view_model.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../../engagement/viewmodels/notification_view_model.dart';
import '../models/auction_bid_item_model.dart';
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
  final VoidCallback? onAuctionSettled;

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
  int _settleRequestSeq = 0;
  bool _hasNotifiedSettlement = false;
  bool _isDisposed = false;

  bool _isSubmittingBid = false;
  bool _isClosingEarly = false;
  bool _isRelisting = false;
  bool _justTriggeredAntiSniping = false;
  int _antiSnipingNotificationVersion = 0;
  OutbidConflictStateModel? _outbidConflict;
  String? _bidErrorMessage;

  LiveAuctionViewModel({
    required this.auctionId,
    required this.repository,
    this.currentUserId,
    this.enablePolling = true,
    this.demoStore,
    this.onAuctionSettled,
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
  bool get isUsingDemoFallback => false;
  OutbidConflictStateModel? get outbidConflict => _outbidConflict;
  String? get bidErrorMessage => _bidErrorMessage;
  LifecyclePollingController? get pollingController => _pollingController;

  void _notifyAuctionSettled({bool force = false}) {
    if (_isDisposed) return;
    if (!force && _hasNotifiedSettlement) return;
    _hasNotifiedSettlement = true;
    onAuctionSettled?.call();
  }

  /// Preserves previously loaded product title, images, seller info, and bid history
  /// if a bid/settle/poll response returns a partial Auction payload.
  AuctionDetailModel _mergePreservingProductInfo(
    AuctionDetailModel? previous,
    AuctionDetailModel incoming, {
    AuctionBidItemModel? newBid,
    bool autoWatched = false,
  }) {
    List<AuctionBidItemModel> resolveBids(List<AuctionBidItemModel> baseBids) {
      if (incoming.recentBids.isNotEmpty) {
        return incoming.recentBids;
      }
      if (newBid != null && newBid.bidAmount > 0) {
        final filtered = baseBids
            .where((b) => newBid.id <= 0 || b.id != newBid.id)
            .toList();
        return [newBid, ...filtered];
      }
      return baseBids;
    }

    if (previous == null) {
      return incoming.copyWith(
        recentBids: resolveBids(incoming.recentBids),
        watchCount: incoming.watchCount,
        isWatching: autoWatched ? true : incoming.isWatching,
      );
    }

    final incomingTitle = incoming.productTitle.trim();
    final previousTitle = previous.productTitle.trim();
    final incomingHasRealTitle =
        incomingTitle.isNotEmpty &&
        incomingTitle != AuctionDetailModel.fallbackProductTitle;
    final previousHasRealTitle =
        previousTitle.isNotEmpty &&
        previousTitle != AuctionDetailModel.fallbackProductTitle;

    final resolvedTitle = incomingHasRealTitle
        ? incomingTitle
        : (previousHasRealTitle ? previousTitle : incoming.productTitle);

    final resolvedPrimaryImage =
        (incoming.primaryImageUrl != null &&
                incoming.primaryImageUrl!.trim().isNotEmpty)
            ? incoming.primaryImageUrl
            : previous.primaryImageUrl;

    final resolvedImages = incoming.productImages.isNotEmpty
        ? incoming.productImages
        : previous.productImages;

    final resolvedSlug =
        (incoming.productSlug != null &&
                incoming.productSlug!.trim().isNotEmpty)
            ? incoming.productSlug
            : previous.productSlug;

    final resolvedDescription =
        (incoming.productDescription != null &&
                incoming.productDescription!.trim().isNotEmpty)
            ? incoming.productDescription
            : previous.productDescription;

    final resolvedCategory =
        (incoming.categoryName != null &&
                incoming.categoryName!.trim().isNotEmpty)
            ? incoming.categoryName
            : previous.categoryName;

    final resolvedCondition =
        (incoming.condition != null && incoming.condition!.trim().isNotEmpty)
            ? incoming.condition
            : previous.condition;

    final resolvedSellerName =
        (incoming.sellerDisplayName != null &&
                incoming.sellerDisplayName!.trim().isNotEmpty)
            ? incoming.sellerDisplayName
            : previous.sellerDisplayName;

    final resolvedSellerAvatar =
        (incoming.sellerAvatarUrl != null &&
                incoming.sellerAvatarUrl!.trim().isNotEmpty)
            ? incoming.sellerAvatarUrl
            : previous.sellerAvatarUrl;

    final resolvedSellerSlug =
        (incoming.sellerShopSlug != null &&
                incoming.sellerShopSlug!.trim().isNotEmpty)
            ? incoming.sellerShopSlug
            : previous.sellerShopSlug;

    final resolvedWatchCount = incoming.watchCount > 0
        ? incoming.watchCount
        : previous.watchCount;

    return incoming.copyWith(
      productTitle: resolvedTitle,
      productSlug: resolvedSlug,
      productDescription: resolvedDescription,
      primaryImageUrl: resolvedPrimaryImage,
      productImages: resolvedImages,
      categoryName: resolvedCategory,
      condition: resolvedCondition,
      authenticityGuarantee:
          incoming.authenticityGuarantee || previous.authenticityGuarantee,
      sellerDisplayName: resolvedSellerName,
      sellerAvatarUrl: resolvedSellerAvatar,
      sellerShopSlug: resolvedSellerSlug,
      sellerTrustScore: incoming.sellerDisplayName != null
          ? incoming.sellerTrustScore
          : previous.sellerTrustScore,
      watchCount: resolvedWatchCount,
      isWatching: autoWatched
          ? true
          : (incoming.isWatching || previous.isWatching),
      isOwner: incoming.isOwner || previous.isOwner,
      recentBids: resolveBids(previous.recentBids),
    );
  }

  void _startPolling() {
    if (!enablePolling || _isDisposed) return;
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

    if (_isDisposed || !auction.isLive) return;

    final now = ServerTimeService.instance.now();
    final remaining = auction.auctionEndsAt.difference(now);

    if (remaining <= Duration.zero) {
      if (!_isSettleRequestInFlight && !_settlementFailed) {
        unawaited(refreshAfterExpiry(retryAttempt: 0, force: true));
      }
      return;
    }

    _expiryAutoSettleTimer = Timer(
      remaining + const Duration(milliseconds: 120),
      () {
        if (_isDisposed || _auction == null || !_auction!.isLive) return;
        unawaited(refreshAfterExpiry(retryAttempt: 0, force: true));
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

  /// Loads full auction room detail directly from GET /api/v1/auctions/{id}
  /// and starts polling or immediate settlement if already expired.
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

    try {
      final res = await repository.fetchAuctionDetail(
        auctionId,
        currentUserId: currentUserId,
      );
      if (_isDisposed) return;

      _auction = res;
      setSuccess(res);

      if (res.isCompleted) {
        stopPolling();
        _notifyAuctionSettled();
        return;
      }

      if (enablePolling && (res.isLive || res.isScheduled)) {
        _startPolling();
      } else {
        stopPolling();
      }

      if (res.isLive) {
        final now = ServerTimeService.instance.now();
        if (!res.auctionEndsAt.isAfter(now)) {
          unawaited(refreshAfterExpiry(retryAttempt: 0, force: true));
        } else {
          _scheduleAutoSettlement(res);
        }
      }
    } catch (e) {
      if (_isDisposed) return;
      setError(e.toString());
    }
  }

  /// Manually retries settlement when the user taps "Tải lại kết quả phiên".
  /// Never blocked by loading/settling flags.
  Future<void> retrySettlement() {
    return refreshAfterExpiry(retryAttempt: 0, manual: true, force: true);
  }

  /// Immediately calls POST /api/v1/auctions/{id}/settle when countdown hits 00:00:00
  /// or when the user taps "Tải lại kết quả phiên".
  /// Retries every 2 seconds (up to 5 attempts) if the server still reports LIVE/ACTIVE
  /// due to minor clock drift. Stops loading immediately on ENDED/UNSOLD or API error.
  Future<void> refreshAfterExpiry({
    int retryAttempt = 0,
    bool manual = false,
    bool force = false,
  }) async {
    if (_isDisposed) return;
    if (!manual && !force && _isSettleRequestInFlight) return;

    _settlementRetryTimer?.cancel();
    _settlementRetryTimer = null;
    _expiryAutoSettleTimer?.cancel();
    _expiryAutoSettleTimer = null;

    final requestSeq = ++_settleRequestSeq;

    if (manual || force || retryAttempt == 0) {
      _settlementFailed = false;
    }
    _settlementAttemptCount = retryAttempt + 1;
    _isSettleRequestInFlight = true;
    _isSettlingAfterExpiry = true;
    notifyListeners();

    try {
      final previous = _auction;
      final updated = await repository.settleAuction(
        auctionId,
        currentUserId: currentUserId,
      );
      if (_isDisposed || requestSeq != _settleRequestSeq) return;
      _isSettleRequestInFlight = false;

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

      final merged = _mergePreservingProductInfo(previous, updated);
      _auction = merged;
      setSuccess(merged);

      if (updated.isCompleted) {
        _isSettlingAfterExpiry = false;
        _settlementFailed = false;
        stopPolling();
        _notifyAuctionSettled(force: manual);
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
      if (_isDisposed || requestSeq != _settleRequestSeq) return;
      _isSettleRequestInFlight = false;
      _isSettlingAfterExpiry = false;
      _settlementFailed = true;
      notifyListeners();
    }
  }

  /// Forces a fresh GET /api/v1/auctions/{id} to synchronize overdue payment cancellation from server.
  Future<void> syncPaymentDeadlineExpiry() async {
    if (_isDisposed) return;
    await _pollAuctionRoom(force: true);
  }

  /// Background polling cycle (every 3s) without triggering full screen loading indicator
  Future<void> _pollAuctionRoom({bool force = false}) async {
    if (_isDisposed || _auction == null) return;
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

      final merged = _mergePreservingProductInfo(previous, updated);
      _auction = merged;
      setSuccess(merged);

      // If auction finished, stop polling, refresh notifications, and clear settling indicator
      if (updated.isCompleted) {
        _isSettlingAfterExpiry = false;
        _settlementFailed = false;
        stopPolling();
        _notifyAuctionSettled();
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

    try {
      final previousAuction = _auction;
      final previousEndsAt = previousAuction?.auctionEndsAt;
      final result = await repository.placeBid(
        auctionId,
        bidAmount,
        currentUserId: currentUserId,
      );
      final rawUpdatedAuction = result['auction'] as AuctionDetailModel;
      final placedBid = result['bid'] is AuctionBidItemModel
          ? result['bid'] as AuctionBidItemModel
          : null;
      final updatedAuction = _mergePreservingProductInfo(
        previousAuction,
        rawUpdatedAuction,
        newBid: placedBid,
        autoWatched: true,
      );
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

  /// Toggles watch / seat reservation status directly via API
  Future<bool> toggleWatch() async {
    if (_auction == null) return false;
    final oldWatching = _auction!.isWatching;
    final newWatching = !oldWatching;

    _auction = _auction!.copyWith(isWatching: newWatching);
    setSuccess(_auction!);

    try {
      final actual = await repository.toggleWatch(auctionId);
      if (_isDisposed) return actual;
      if (_auction!.isWatching != actual) {
        _auction = _auction!.copyWith(isWatching: actual);
        setSuccess(_auction!);
      }
      return actual;
    } catch (_) {
      if (_isDisposed) return oldWatching;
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
      final merged = _mergePreservingProductInfo(_auction, res);
      _auction = merged;
      setSuccess(merged);
      stopPolling();
      if (res.isCompleted) {
        _notifyAuctionSettled();
      }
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
      final vm = LiveAuctionViewModel(
        auctionId: auctionId,
        repository: repo,
        currentUserId: authVm.currentUser?.id,
        onAuctionSettled: () {
          unawaited(
            ref.read(notificationViewModelProvider).refreshUnreadCount(),
          );
        },
      );
      vm.loadAuction();
      return vm;
    });
