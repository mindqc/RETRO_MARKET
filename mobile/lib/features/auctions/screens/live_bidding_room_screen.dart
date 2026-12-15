import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/error/api_exception.dart';
import '../../../core/router/app_routes.dart';
import '../../../core/services/server_time_service.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/condition_badge.dart';
import '../../../core/widgets/retro_design_primitives.dart';
import '../../../core/widgets/retro_product_image.dart';
import '../../../core/widgets/retro_shop_avatar.dart';
import '../../../core/widgets/server_countdown_timer.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../../core/widgets/status_pill_badge.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../../auth/widgets/auth_login_bottom_sheet.dart';
import '../../cart/viewmodels/cart_view_model.dart';
import '../../engagement/models/chat_context_card_model.dart';
import '../../engagement/repositories/communication_engagement_repository.dart';
import '../../engagement/viewmodels/notification_view_model.dart';
import '../../seller/repositories/seller_channel_repository.dart';
import '../models/auction_detail_model.dart';
import '../viewmodels/live_auction_view_model.dart';
import 'bid_placement_bottom_sheet.dart';
import 'seller_close_early_modal.dart';
import 'seller_relist_auction_modal.dart';

/// Screen M-AC-03: Live Bidding Room, Upcoming Seat Reservation & Anti-Sniping Hub
class LiveBiddingRoomScreen extends ConsumerStatefulWidget {
  final int auctionId;

  const LiveBiddingRoomScreen({super.key, required this.auctionId});

  @override
  ConsumerState<LiveBiddingRoomScreen> createState() =>
      _LiveBiddingRoomScreenState();
}

class _LiveBiddingRoomScreenState extends ConsumerState<LiveBiddingRoomScreen> {
  final PageController _photoController = PageController();
  int _currentPhotoIndex = 0;
  int _lastSeenAntiSnipingVersion = 0;
  bool _isNavigatingToPayment = false;
  bool _isStartingAuction = false;
  LiveAuctionViewModel? _boundAuctionVm;

  // Locks bidding the exact moment the live auction countdown reaches 00:00:00
  DateTime? _expiredForAuctionEndsAt;

  // Compact top-right floating popup for last-10-second extension (auto-hides after 8s)
  bool _showExtensionPopup = false;
  Timer? _extensionPopupTimer;

  // Dismissible leading banner state (resets if user loses lead and regains it)
  bool _isLeadingBannerDismissed = false;
  bool _wasLeading = false;

  // Collapsible live bid history (shows top 3 by default when > 3 bids)
  bool _isBidHistoryExpanded = false;

  // 2-step quick-bid selection: 1 (+1x), 2 (+2x), 3 (+3x), or null
  int? _selectedQuickBidStep;

  // 12-hour payment deadline countdown for Winner & Seller
  Timer? _paymentCountdownTimer;
  final ValueNotifier<int?> _remainingPaymentSecondsNotifier =
      ValueNotifier<int?>(null);
  bool _isPaymentExpiredLocally = false;
  bool _hasSyncedPaymentExpiry = false;
  String? _paymentCountdownSignature;

  // One-time congratulation dialog when live countdown hits 00:00:00 and settles for winner
  bool _wasLiveInCurrentSession = false;
  int? _winnerDialogShownForAuctionId;
  bool _isWinnerDialogShowing = false;
  int? _notificationRefreshedForAuctionId;

  @override
  void dispose() {
    _extensionPopupTimer?.cancel();
    _extensionPopupTimer = null;
    _stopPaymentCountdownTimer();
    _remainingPaymentSecondsNotifier.dispose();
    _boundAuctionVm?.stopPolling();
    _photoController.dispose();
    super.dispose();
  }

  void _triggerExtensionPopup() {
    _extensionPopupTimer?.cancel();
    if (!mounted) return;
    setState(() {
      _showExtensionPopup = true;
    });
    _extensionPopupTimer = Timer(const Duration(seconds: 8), () {
      if (!mounted) return;
      setState(() {
        _showExtensionPopup = false;
      });
    });
  }

  void _dismissExtensionPopup() {
    _extensionPopupTimer?.cancel();
    _extensionPopupTimer = null;
    if (!mounted) return;
    setState(() {
      _showExtensionPopup = false;
    });
  }

  void _selectQuickBidStep(int step) {
    if (!mounted) return;
    final allowed = requireAuthOrPrompt(
      context,
      ref,
      featureTitle: 'Đăng nhập để đặt giá thầu',
      description:
          'Đăng nhập tài khoản izithrift để tham gia đấu giá trực tiếp và giữ vị trí dẫn đầu.',
      intendedTarget: PendingNavigationTarget(
        route: AppRoutes.auctionRoomPath(widget.auctionId),
        returnToCaller: true,
      ),
      icon: Icons.gavel_rounded,
    );
    if (!allowed) return;
    setState(() {
      _selectedQuickBidStep = _selectedQuickBidStep == step ? null : step;
    });
  }

  void _stopPaymentCountdownTimer() {
    _paymentCountdownTimer?.cancel();
    _paymentCountdownTimer = null;
  }

  String _formatMmSs(int totalSeconds) {
    final safe = totalSeconds < 0 ? 0 : totalSeconds;
    final hours = safe ~/ 3600;
    final minutes = ((safe % 3600) ~/ 60).toString().padLeft(2, '0');
    final seconds = (safe % 60).toString().padLeft(2, '0');
    if (hours > 0) {
      return '${hours.toString().padLeft(2, '0')}:$minutes:$seconds';
    }
    return '$minutes:$seconds';
  }

  void _syncPaymentCountdown(
    LiveAuctionViewModel vm,
    AuctionDetailModel auction, {
    required bool shouldTrack,
  }) {
    if (!shouldTrack || !auction.hasPaymentDeadline) {
      if (_paymentCountdownTimer != null || _paymentCountdownSignature != null) {
        _stopPaymentCountdownTimer();
        _paymentCountdownSignature = null;
        if (!auction.isWinnerOrderCancelled) {
          _remainingPaymentSecondsNotifier.value = null;
          _isPaymentExpiredLocally = false;
          _hasSyncedPaymentExpiry = false;
        }
      }
      return;
    }

    final signature =
        '${auction.id}|${auction.winnerOrderId}|${auction.winnerOrderStatus}|'
        '${auction.paymentDeadlineAt?.toIso8601String()}|'
        '${auction.remainingPaymentSeconds}|${auction.fetchedAt?.millisecondsSinceEpoch}';

    if (_paymentCountdownSignature == signature) {
      return;
    }
    _paymentCountdownSignature = signature;

    final initialRemaining = auction.computeRemainingPaymentSeconds(
      serverNow: ServerTimeService.instance.now(),
    );
    if (initialRemaining == null) return;

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      _stopPaymentCountdownTimer();

      if (initialRemaining <= 0) {
        _handlePaymentDeadlineReached(vm, auction);
        return;
      }

      _remainingPaymentSecondsNotifier.value = initialRemaining;
      if (_isPaymentExpiredLocally || _hasSyncedPaymentExpiry) {
        setState(() {
          _isPaymentExpiredLocally = false;
          _hasSyncedPaymentExpiry = false;
        });
      }

      _paymentCountdownTimer = Timer.periodic(
        const Duration(seconds: 1),
        (_) {
          if (!mounted) {
            _stopPaymentCountdownTimer();
            return;
          }
          final latestAuction = vm.auction ?? auction;
          final nextRemaining = latestAuction.computeRemainingPaymentSeconds(
            serverNow: ServerTimeService.instance.now(),
          );
          if (nextRemaining == null) {
            _stopPaymentCountdownTimer();
            return;
          }
          if (nextRemaining <= 0) {
            _handlePaymentDeadlineReached(vm, latestAuction);
          } else if (_remainingPaymentSecondsNotifier.value != nextRemaining) {
            _remainingPaymentSecondsNotifier.value = nextRemaining;
          }
        },
      );
    });
  }

  void _handlePaymentDeadlineReached(
    LiveAuctionViewModel vm,
    AuctionDetailModel auction,
  ) {
    _stopPaymentCountdownTimer();
    if (!mounted) return;

    final wasAlreadyExpired = _isPaymentExpiredLocally;
    _remainingPaymentSecondsNotifier.value = 0;
    setState(() {
      _isPaymentExpiredLocally = true;
    });

    if (!_hasSyncedPaymentExpiry) {
      _hasSyncedPaymentExpiry = true;
      unawaited(vm.syncPaymentDeadlineExpiry());
    }

    if (!wasAlreadyExpired) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            content: Text(
              'Đã quá hạn thanh toán 12 giờ. Đơn hàng đã tự động huỷ.',
            ),
            backgroundColor: AppColors.priceCrimson,
            duration: Duration(seconds: 4),
          ),
        );
    }
  }

  Future<void> _refreshCartQuietly() async {
    if (!mounted || !ref.read(authViewModelProvider).isAuthenticated) return;
    try {
      await ref.read(cartViewModelProvider).loadCart(silent: true);
    } catch (_) {
      // Ignore background cart refresh errors
    }
  }

  void _syncWinnerCongratulationDialog(
    LiveAuctionViewModel vm,
    AuctionDetailModel auction, {
    required bool shouldShow,
  }) {
    if (!shouldShow) return;
    if (_winnerDialogShownForAuctionId == auction.id ||
        _isWinnerDialogShowing) {
      return;
    }

    _winnerDialogShownForAuctionId = auction.id;
    _isWinnerDialogShowing = true;

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) {
        _isWinnerDialogShowing = false;
        return;
      }
      final latestAuction = vm.auction ?? auction;
      if (_isPaymentExpiredLocally ||
          latestAuction.isWinnerOrderCancelled ||
          latestAuction.isWinnerOrderPaid) {
        _isWinnerDialogShowing = false;
        return;
      }
      unawaited(_showWinnerCongratulationDialog(context, vm, latestAuction));
    });
  }

  Future<void> _showWinnerCongratulationDialog(
    BuildContext context,
    LiveAuctionViewModel vm,
    AuctionDetailModel auction,
  ) async {
    final String? productImageUrl =
        (auction.primaryImageUrl != null && auction.primaryImageUrl!.isNotEmpty)
            ? auction.primaryImageUrl
            : (auction.productImages.isNotEmpty
                  ? auction.productImages.first
                  : null);
    final DateTime effectiveDeadline =
        auction.paymentDeadlineAt ??
        auction.auctionEndsAt.add(const Duration(hours: 12));

    String? action;
    try {
      action = await showDialog<String>(
        context: context,
        barrierDismissible: false,
        builder: (dialogContext) {
          return Dialog(
            key: const Key('winner_congratulation_dialog'),
            backgroundColor: AppColors.surfaceCard,
            surfaceTintColor: Colors.transparent,
            insetPadding: const EdgeInsets.symmetric(
              horizontal: 20,
              vertical: 24,
            ),
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(20),
              side: const BorderSide(color: AppColors.starGold, width: 1.4),
            ),
            child: SingleChildScrollView(
              child: Padding(
                padding: const EdgeInsets.all(20),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Container(
                      width: 56,
                      height: 56,
                      decoration: BoxDecoration(
                        color: AppColors.pineDeep,
                        shape: BoxShape.circle,
                        border: Border.all(
                          color: AppColors.starGold,
                          width: 2,
                        ),
                      ),
                      child: const Icon(
                        Icons.emoji_events_rounded,
                        color: AppColors.starGold,
                        size: 30,
                      ),
                    ),
                    const SizedBox(height: 12),
                    Text(
                      'Bạn đã thắng phiên đấu giá',
                      textAlign: TextAlign.center,
                      style: AppTypography.headingSmall.copyWith(
                        color: AppColors.pineDeep,
                        fontSize: 19,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      'Chúc mừng! Món đồ vintage đã được giữ riêng cho bạn.',
                      textAlign: TextAlign.center,
                      style: AppTypography.bodySmall.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                    const SizedBox(height: 16),
                    Container(
                      width: double.infinity,
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: AppColors.canvasParchment,
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(color: AppColors.borderWarm),
                      ),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          ClipRRect(
                            borderRadius: BorderRadius.circular(10),
                            child: SizedBox(
                              width: 72,
                              height: 72,
                              child: RetroProductImage(
                                imageUrl: productImageUrl,
                                title: auction.productTitle,
                                categoryName: auction.categoryName,
                                productId: auction.productId,
                              ),
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  auction.productTitle,
                                  maxLines: 2,
                                  overflow: TextOverflow.ellipsis,
                                  style: AppTypography.bodyMedium.copyWith(
                                    color: AppColors.textCharcoal,
                                    fontWeight: FontWeight.w800,
                                    height: 1.3,
                                  ),
                                ),
                                const SizedBox(height: 6),
                                Text(
                                  'Giá chốt',
                                  style: AppTypography.caption.copyWith(
                                    color: AppColors.textMuted,
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                                Text(
                                  VndFormatter.format(
                                    auction.effectiveFinalPrice,
                                  ),
                                  style: AppTypography.priceMedium.copyWith(
                                    color: AppColors.priceCrimson,
                                    fontSize: 17,
                                    fontWeight: FontWeight.w900,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 12),
                    Container(
                      width: double.infinity,
                      padding: const EdgeInsets.symmetric(
                        horizontal: 12,
                        vertical: 10,
                      ),
                      decoration: BoxDecoration(
                        color: AppColors.creamBadgeSoft,
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: AppColors.creamBadgeBorder),
                      ),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Padding(
                            padding: EdgeInsets.only(top: 1),
                            child: Icon(
                              Icons.schedule_rounded,
                              size: 18,
                              color: AppColors.ctaTerracotta,
                            ),
                          ),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  'Hạn xác nhận thanh toán: 12 giờ',
                                  style: AppTypography.bodySmall.copyWith(
                                    color: AppColors.pineDeep,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                                const SizedBox(height: 2),
                                Text(
                                  'Vui lòng xác nhận trước ${_formatDateTime(effectiveDeadline)}. Sản phẩm cũng được lưu sẵn trong giỏ hàng của bạn.',
                                  style: AppTypography.caption.copyWith(
                                    color: AppColors.textCharcoal,
                                    height: 1.35,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 18),
                    SizedBox(
                      width: double.infinity,
                      height: 46,
                      child: ElevatedButton.icon(
                        key: const Key('btn_winner_dialog_checkout'),
                        onPressed: () =>
                            Navigator.of(dialogContext).pop('checkout'),
                        icon: const Icon(
                          Icons.shopping_cart_checkout_rounded,
                          size: 19,
                        ),
                        label: const Text(
                          'Xác nhận để thanh toán',
                          style: TextStyle(fontWeight: FontWeight.w800),
                        ),
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.ctaTerracotta,
                          foregroundColor: Colors.white,
                          shape: const StadiumBorder(),
                        ),
                      ),
                    ),
                    const SizedBox(height: 10),
                    SizedBox(
                      width: double.infinity,
                      height: 44,
                      child: OutlinedButton.icon(
                        key: const Key('btn_winner_dialog_save_cart'),
                        onPressed: () =>
                            Navigator.of(dialogContext).pop('later'),
                        icon: const Icon(
                          Icons.shopping_bag_outlined,
                          size: 18,
                        ),
                        label: const Text(
                          'Để sau (Lưu trong giỏ hàng)',
                          style: TextStyle(fontWeight: FontWeight.w700),
                        ),
                        style: OutlinedButton.styleFrom(
                          foregroundColor: AppColors.pineDeep,
                          side: const BorderSide(color: AppColors.pineDeep),
                          shape: const StadiumBorder(),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          );
        },
      );
    } finally {
      _isWinnerDialogShowing = false;
    }

    if (!mounted || !context.mounted) return;

    if (action == 'checkout') {
      await _navigateToWinnerCheckout(context, vm, auction);
    } else {
      await _refreshCartQuietly();
      if (!context.mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            content: Text(
              'Đã lưu sản phẩm thắng đấu giá trong giỏ hàng. Vui lòng xác nhận trong 12 giờ.',
            ),
            backgroundColor: AppColors.pineDeep,
            duration: Duration(seconds: 3),
          ),
        );
    }
  }

  Future<void> _handleToggleReservation(
    BuildContext context,
    LiveAuctionViewModel vm,
    bool isScheduled,
  ) async {
    final allowed = requireAuthOrPrompt(
      context,
      ref,
      featureTitle: isScheduled
          ? 'Đăng nhập để giữ chỗ đấu giá'
          : 'Đăng nhập để theo dõi phiên đấu giá',
      description:
          'Nhận thông báo khi phiên sắp bắt đầu, sắp kết thúc hoặc có người vượt giá.',
      intendedTarget: PendingNavigationTarget(
        route: AppRoutes.auctionRoomPath(widget.auctionId),
        returnToCaller: true,
      ),
      icon: Icons.notifications_active_outlined,
    );
    if (!allowed) return;

    final nowWatching = await vm.toggleWatch();
    if (!context.mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          nowWatching
              ? (isScheduled
                    ? '✓ Đã đăng ký giữ chỗ tham gia đấu giá! Bạn sẽ nhận nhắc nhở trước giờ mở.'
                    : '✓ Đã thêm phiên đấu giá vào danh sách theo dõi.')
              : (isScheduled
                    ? 'Đã hủy giữ chỗ tham gia phiên đấu giá này.'
                    : 'Đã bỏ theo dõi phiên đấu giá này.'),
        ),
        backgroundColor: nowWatching ? AppColors.pineDeep : AppColors.textMuted,
      ),
    );
  }

  Future<void> _handleStartScheduledAuction(
    BuildContext context,
    LiveAuctionViewModel vm,
    AuctionDetailModel auction,
  ) async {
    if (_isStartingAuction) return;
    setState(() => _isStartingAuction = true);

    try {
      await ref
          .read(sellerChannelRepositoryProvider)
          .startSellerAuction(auction.productId);
      if (!mounted) return;
      setState(() {
        _expiredForAuctionEndsAt = null;
      });
      await vm.loadAuction();
      if (!context.mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            content: Text('Đã mở phiên đấu giá thành công!'),
            backgroundColor: AppColors.pineDeep,
          ),
        );
    } catch (e) {
      if (!context.mounted) return;
      final message = e is ApiException
          ? e.message
          : 'Không thể mở phiên đấu giá lúc này. Vui lòng thử lại.';
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            content: Text(message),
            backgroundColor: AppColors.priceCrimson,
          ),
        );
    } finally {
      if (mounted) {
        setState(() => _isStartingAuction = false);
      }
    }
  }

  Future<void> _confirmAndSubmitQuickBid(
    BuildContext context,
    LiveAuctionViewModel vm,
    double amount,
  ) async {
    final allowed = requireAuthOrPrompt(
      context,
      ref,
      featureTitle: 'Đăng nhập để đặt giá thầu',
      description:
          'Xác thực tài khoản izithrift để đặt giá và bảo vệ quyền thắng thầu của bạn.',
      intendedTarget: PendingNavigationTarget(
        route: AppRoutes.auctionRoomPath(widget.auctionId),
        returnToCaller: true,
      ),
      icon: Icons.gavel_rounded,
    );
    if (!allowed) return;

    final formattedAmount = VndFormatter.format(amount);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) {
        return AlertDialog(
          backgroundColor: AppColors.surfaceCard,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
          ),
          title: Text(
            'Xác nhận đặt giá',
            style: AppTypography.headingSmall.copyWith(fontSize: 17),
          ),
          content: Text(
            'Xác nhận trả giá $formattedAmount cho sản phẩm này?',
            style: AppTypography.bodyMedium.copyWith(
              color: AppColors.textCharcoal,
              height: 1.45,
            ),
          ),
          actions: [
            TextButton(
              key: const Key('btn_cancel_quick_bid_dialog'),
              onPressed: () => Navigator.of(dialogContext).pop(false),
              style: TextButton.styleFrom(
                foregroundColor: AppColors.textMuted,
              ),
              child: const Text(
                'Hủy',
                style: TextStyle(fontWeight: FontWeight.w700),
              ),
            ),
            ElevatedButton(
              key: const Key('btn_confirm_quick_bid_dialog'),
              onPressed: () => Navigator.of(dialogContext).pop(true),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.ctaTerracotta,
                foregroundColor: Colors.white,
                shape: const StadiumBorder(),
              ),
              child: const Text(
                'Xác nhận đặt giá',
                style: TextStyle(fontWeight: FontWeight.w800),
              ),
            ),
          ],
        );
      },
    );

    if (confirmed != true || !context.mounted) return;

    final success = await vm.placeBid(amount);
    if (!context.mounted) return;

    if (success) {
      if (mounted) {
        setState(() {
          _selectedQuickBidStep = null;
        });
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('🎉 Đã đặt giá thành công: $formattedAmount!'),
          backgroundColor: AppColors.pineDeep,
        ),
      );
    } else if (vm.outbidConflict != null) {
      await BidPlacementBottomSheet.show(context, widget.auctionId);
    } else if (vm.bidErrorMessage != null) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(vm.bidErrorMessage!),
          backgroundColor: AppColors.priceCrimson,
        ),
      );
    }
  }

  Future<void> _openChatWithSeller(
    BuildContext context,
    AuctionDetailModel auction,
  ) async {
    final allowed = requireAuthOrPrompt(
      context,
      ref,
      featureTitle: 'Đăng nhập để nhắn tin chủ phiên',
      description:
          'Trao đổi trực tiếp với chủ tiệm về tình trạng món đồ và lịch sử kiểm định.',
      intendedTarget: PendingNavigationTarget(
        route: AppRoutes.auctionRoomPath(widget.auctionId),
        returnToCaller: true,
      ),
      icon: Icons.chat_bubble_outline_rounded,
    );
    if (!allowed) return;

    final productContext = ChatContextCardModel(
      contextType: 'PRODUCT',
      referenceId: auction.productId,
      title: auction.productTitle,
      thumbnailUrl: auction.primaryImageUrl ??
          (auction.productImages.isNotEmpty
              ? auction.productImages.first
              : null),
      priceOrTotal: auction.currentHighestBid,
      status: auction.status,
    );

    try {
      final authVM = ref.read(authViewModelProvider);
      final repo = ref.read(communicationEngagementRepositoryProvider);
      final conv = await repo.startOrGetConversation(
        recipientId: auction.sellerId,
        contextProductId: auction.productId,
        currentUserId: authVM.currentUser?.id,
      );
      if (context.mounted) {
        context.push(AppRoutes.chatRoomPath(conv.id), extra: productContext);
      }
    } catch (_) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'Không thể mở cuộc trò chuyện lúc này. Vui lòng thử lại.',
            ),
            backgroundColor: AppColors.statusDanger,
          ),
        );
      }
    }
  }

  Future<void> _navigateToWinnerCheckout(
    BuildContext context,
    LiveAuctionViewModel vm,
    AuctionDetailModel auction,
  ) async {
    if (_isNavigatingToPayment ||
        _isPaymentExpiredLocally ||
        auction.isWinnerOrderCancelled) {
      return;
    }
    setState(() => _isNavigatingToPayment = true);

    try {
      await _refreshCartQuietly();
      if (!context.mounted) return;

      await context.push(
        AppRoutes.checkout,
        extra: <String, dynamic>{
          'source': 'AUCTION',
          'productId': auction.productId,
          'quantity': 1,
          'auctionId': auction.id,
        },
      );

      if (mounted) {
        unawaited(vm.syncPaymentDeadlineExpiry());
        unawaited(_refreshCartQuietly());
      }
    } finally {
      if (mounted) {
        setState(() => _isNavigatingToPayment = false);
      }
    }
  }

  String _formatDateTime(DateTime dt) {
    final local = dt.toLocal();
    final hh = local.hour.toString().padLeft(2, '0');
    final mm = local.minute.toString().padLeft(2, '0');
    final dd = local.day.toString().padLeft(2, '0');
    final mo = local.month.toString().padLeft(2, '0');
    return '$hh:$mm • $dd/$mo/${local.year}';
  }

  String _formatBidTimestamp(DateTime dt) {
    final local = dt.toLocal();
    final hh = local.hour.toString().padLeft(2, '0');
    final mm = local.minute.toString().padLeft(2, '0');
    final ss = local.second.toString().padLeft(2, '0');
    final diff = DateTime.now().difference(local);
    if (diff.inSeconds < 60 && diff.inSeconds >= 0) {
      return '$hh:$mm:$ss • Vừa xong';
    }
    if (diff.inMinutes < 60 && diff.inMinutes > 0) {
      return '$hh:$mm:$ss • ${diff.inMinutes} phút trước';
    }
    if (diff.inHours < 24 && diff.inHours > 0) {
      return '$hh:$mm • ${diff.inHours} giờ trước';
    }
    final dd = local.day.toString().padLeft(2, '0');
    final mo = local.month.toString().padLeft(2, '0');
    return '$hh:$mm • $dd/$mo';
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(liveAuctionViewModelProvider(widget.auctionId));
    _boundAuctionVm = vm;

    if (vm.antiSnipingNotificationVersion > _lastSeenAntiSnipingVersion) {
      _lastSeenAntiSnipingVersion = vm.antiSnipingNotificationVersion;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        _triggerExtensionPopup();
      });
    }

    if (vm.isLoading && vm.auction == null) {
      return Scaffold(
        backgroundColor: AppColors.canvasParchment,
        appBar: AppBar(title: const Text('Phòng Đấu Giá')),
        body: const Center(
          child: CircularProgressIndicator(color: AppColors.ctaTerracotta),
        ),
      );
    }

    if (vm.isError && vm.auction == null) {
      return Scaffold(
        backgroundColor: AppColors.canvasParchment,
        appBar: AppBar(title: const Text('Phòng Đấu Giá')),
        body: RetroErrorRetryView(
          errorMessage:
              vm.errorMessage ?? 'Không thể tải chi tiết phòng đấu giá.',
          onRetry: () => ref
              .read(liveAuctionViewModelProvider(widget.auctionId).notifier)
              .loadAuction(),
        ),
      );
    }

    final auction = vm.auction!;

    if (auction.isLive) {
      _wasLiveInCurrentSession = true;
    }

    final isCurrentlyLeading = auction.isLive && auction.isLeading;
    if (!isCurrentlyLeading && _wasLeading) {
      _wasLeading = false;
      _isLeadingBannerDismissed = false;
    } else if (isCurrentlyLeading && !_wasLeading) {
      _wasLeading = true;
      _isLeadingBannerDismissed = false;
    }

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        leading: IconButton(
          icon: const Icon(
            Icons.arrow_back_rounded,
            color: AppColors.textCharcoal,
          ),
          onPressed: () => context.pop(),
        ),
        title: Text(
          auction.productTitle,
          style: AppTypography.headingSmall.copyWith(fontSize: 16),
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
        actions: [
          IconButton(
            tooltip: auction.isScheduled
                ? (auction.isWatching ? 'Hủy giữ chỗ' : 'Giữ chỗ tham gia')
                : 'Theo dõi phiên',
            icon: Icon(
              auction.isWatching
                  ? (auction.isScheduled
                        ? Icons.notifications_active_rounded
                        : Icons.favorite_rounded)
                  : (auction.isScheduled
                        ? Icons.notifications_none_rounded
                        : Icons.favorite_border_rounded),
              color: auction.isWatching
                  ? AppColors.priceCrimson
                  : AppColors.textCharcoal,
            ),
            onPressed: () =>
                _handleToggleReservation(context, vm, auction.isScheduled),
          ),
        ],
      ),
      body: Stack(
        children: [
          Column(
            children: [
              Expanded(
                child: RefreshIndicator(
                  color: AppColors.ctaTerracotta,
                  onRefresh: () => ref
                      .read(
                        liveAuctionViewModelProvider(widget.auctionId).notifier,
                      )
                      .loadAuction(),
                  child: SingleChildScrollView(
                    physics: const AlwaysScrollableScrollPhysics(),
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (isCurrentlyLeading && !_isLeadingBannerDismissed)
                          _buildLeadingBanner(),
                        _buildCountdownStage(vm, auction),
                        if (auction.isCompleted) ...[
                          const SizedBox(height: 14),
                          _buildEndedAuctionResultBanner(vm, auction),
                        ],
                        const SizedBox(height: 14),
                        _buildProductSection(auction),
                        const SizedBox(height: 14),
                        _buildSellerAndReserveSection(context, auction),
                        const SizedBox(height: 14),
                        _buildAuctionRulesCard(auction),
                        const SizedBox(height: 20),
                        _buildBidHistorySection(auction),
                      ],
                    ),
                  ),
                ),
              ),
              _buildBottomActionBar(context, vm, auction),
            ],
          ),
          _buildExtensionFloatingPopup(),
        ],
      ),
    );
  }

  Widget _buildExtensionFloatingPopup() {
    return Positioned(
      top: 10,
      right: 12,
      child: IgnorePointer(
        ignoring: !_showExtensionPopup,
        child: AnimatedSlide(
          offset: _showExtensionPopup
              ? Offset.zero
              : const Offset(0.18, -0.25),
          duration: const Duration(milliseconds: 280),
          curve: Curves.easeOutCubic,
          child: AnimatedOpacity(
            opacity: _showExtensionPopup ? 1.0 : 0.0,
            duration: const Duration(milliseconds: 240),
            child: Material(
              key: const Key('auction_extension_floating_popup'),
              color: Colors.transparent,
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 276),
                child: Container(
                  padding: const EdgeInsets.fromLTRB(12, 10, 8, 10),
                  decoration: BoxDecoration(
                    color: AppColors.surfaceDark,
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(
                      color: AppColors.ctaTerracotta.withValues(alpha: 0.85),
                      width: 1.2,
                    ),
                    boxShadow: [
                      BoxShadow(
                        color: Colors.black.withValues(alpha: 0.24),
                        blurRadius: 14,
                        offset: const Offset(0, 6),
                      ),
                    ],
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Expanded(
                        child: Text(
                          '⏱️ Có người trả giá phút chót! Phiên được cộng thêm 30 giây.',
                          style: AppTypography.caption.copyWith(
                            color: Colors.white,
                            fontWeight: FontWeight.w700,
                            height: 1.35,
                          ),
                        ),
                      ),
                      const SizedBox(width: 4),
                      InkWell(
                        onTap: _dismissExtensionPopup,
                        borderRadius: BorderRadius.circular(12),
                        child: const Padding(
                          padding: EdgeInsets.all(2),
                          child: Icon(
                            Icons.close_rounded,
                            size: 16,
                            color: Colors.white70,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildLeadingBanner() {
    return Container(
      key: const Key('leading_bidder_banner'),
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.fromLTRB(10, 4, 4, 4),
      decoration: BoxDecoration(
        color: AppColors.verifiedLeafBg,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: AppColors.verifiedLeaf),
      ),
      child: Row(
        children: [
          const Icon(
            Icons.workspace_premium_rounded,
            size: 17,
            color: AppColors.verifiedLeaf,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              'Bạn đang là người dẫn đầu phiên đấu giá này!',
              style: AppTypography.bodySmall.copyWith(
                color: AppColors.verifiedLeaf,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          IconButton(
            key: const Key('btn_dismiss_leading_banner'),
            icon: const Icon(
              Icons.close,
              size: 18,
              color: AppColors.verifiedLeaf,
            ),
            tooltip: 'Đóng thông báo',
            padding: EdgeInsets.zero,
            constraints: const BoxConstraints(minWidth: 28, minHeight: 28),
            visualDensity: VisualDensity.compact,
            onPressed: () {
              setState(() {
                _isLeadingBannerDismissed = true;
              });
            },
          ),
        ],
      ),
    );
  }

  Widget _buildCountdownStage(
    LiveAuctionViewModel vm,
    AuctionDetailModel auction,
  ) {
    final now = ServerTimeService.instance.now();
    final targetTime = auction.isScheduled && auction.auctionStartsAt != null
        ? auction.auctionStartsAt!
        : auction.auctionEndsAt;
    final remaining = auction.auctionEndsAt.difference(now);
    final isEndingSoon =
        auction.isLive && remaining.inSeconds > 0 && remaining.inMinutes < 15;

    final String statusTag;
    final Color statusTagBg;
    if (auction.isScheduled) {
      statusTag = '⏳ CHỜ MỞ PHIÊN';
      statusTagBg = AppColors.ctaTerracotta;
    } else if (isEndingSoon) {
      statusTag = '⚡ SẮP KẾT THÚC';
      statusTagBg = AppColors.priceCrimson;
    } else if (auction.isLive) {
      statusTag = '🔴 ĐANG DIỄN RA';
      statusTagBg = AppColors.priceCrimson;
    } else {
      statusTag = '✓ ĐÃ KẾT THÚC';
      statusTagBg = Colors.white24;
    }

    return RetroPineSpotlightContainer(
      padding: const EdgeInsets.all(16),
      child: Column(
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 10,
                  vertical: 4,
                ),
                decoration: BoxDecoration(
                  color: statusTagBg,
                  borderRadius: DesignTokens.borderRadiusFull,
                ),
                child: Text(
                  statusTag,
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 10.5,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.3,
                  ),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 10,
                  vertical: 4,
                ),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.14),
                  borderRadius: DesignTokens.borderRadiusFull,
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(
                      Icons.people_alt_outlined,
                      size: 13,
                      color: AppColors.starGold,
                    ),
                    const SizedBox(width: 4),
                    Text(
                      auction.isScheduled
                          ? '${auction.watchCount} người giữ chỗ'
                          : '${auction.bidCount} lượt • ${auction.watchCount} theo dõi',
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 11,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          if (auction.isScheduled) ...[
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
              decoration: BoxDecoration(
                color: Colors.white.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(14),
                border: Border.all(
                  color: AppColors.starGold.withValues(alpha: 0.45),
                ),
              ),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Padding(
                    padding: EdgeInsets.only(top: 1),
                    child: Icon(
                      Icons.hourglass_top_rounded,
                      size: 18,
                      color: AppColors.starGold,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      'Phiên đấu giá đã được duyệt và đang chờ người bán mở phiên',
                      style: AppTypography.bodySmall.copyWith(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                        height: 1.4,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ] else ...[
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Icon(
                  auction.isLive
                      ? Icons.gavel_rounded
                      : Icons.lock_clock_outlined,
                  size: 17,
                  color: AppColors.starGold,
                ),
                const SizedBox(width: 7),
                Text(
                  auction.isLive
                      ? 'Thời gian còn lại của phiên đấu giá:'
                      : 'Phiên đấu giá đã kết thúc:',
                  style: AppTypography.bodySmall.copyWith(
                    color: Colors.white.withValues(alpha: 0.9),
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            ServerCountdownTimer(
              endsAt: targetTime,
              extendedCount: auction.extendedCount,
              customClock: () => ServerTimeService.instance.now(),
              onExpired: () {
                if (auction.isLive && !auction.isCompleted) {
                  if (mounted) {
                    setState(() {
                      _wasLiveInCurrentSession = true;
                      _expiredForAuctionEndsAt = auction.auctionEndsAt;
                      _selectedQuickBidStep = null;
                    });
                  }
                  unawaited(vm.refreshAfterExpiry(retryAttempt: 0, force: true));
                }
              },
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildEndedAuctionResultBanner(
    LiveAuctionViewModel vm,
    AuctionDetailModel auction,
  ) {
    final currentUserId =
        vm.currentUserId ?? ref.watch(authViewModelProvider).currentUser?.id;
    final participation = auction.resolveUserParticipation(
      currentUserId: currentUserId,
    );
    final isWinner = participation == 'WINNER';

    if (!auction.hasWinner) {
      return Container(
        key: const Key('auction_result_summary_card'),
        width: double.infinity,
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: AppColors.surfaceCard,
          borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
          border: Border.all(color: AppColors.creamBadgeBorder, width: 1.5),
          boxShadow: DesignTokens.cardElevation,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 10,
                    vertical: 4,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.creamBadgeSoft,
                    borderRadius: DesignTokens.borderRadiusFull,
                    border: Border.all(color: AppColors.creamBadgeBorder),
                  ),
                  child: Text(
                    '🏆 Kết quả phiên đấu giá',
                    style: AppTypography.caption.copyWith(
                      color: AppColors.pineDeep,
                      fontWeight: FontWeight.w800,
                      fontSize: 12,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                const Icon(
                  Icons.info_outline_rounded,
                  color: AppColors.ctaTerracotta,
                  size: 22,
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    'Phiên đấu giá kết thúc — Chưa có người thắng',
                    style: AppTypography.bodyMedium.copyWith(
                      color: AppColors.textCharcoal,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 6),
            Text(
              'Không có lượt trả giá hợp lệ hoặc mức giá cao nhất chưa đạt giá sàn bảo lưu.',
              style: AppTypography.caption.copyWith(
                color: AppColors.textMuted,
                height: 1.4,
              ),
            ),
          ],
        ),
      );
    }

    final rawWinnerName = auction.winnerName ?? 'Người thắng cuộc';
    final displayWinnerName = isWinner
        ? '$rawWinnerName (Bạn)'
        : rawWinnerName;

    return Container(
      key: const Key('auction_result_summary_card'),
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [AppColors.pineDeep, AppColors.pineBanner],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
        border: Border.all(color: AppColors.starGold, width: 1.6),
        boxShadow: [
          BoxShadow(
            color: AppColors.pineDeep.withValues(alpha: 0.22),
            blurRadius: 14,
            offset: const Offset(0, 6),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  '🏆 Kết quả phiên đấu giá',
                  style: AppTypography.headingSmall.copyWith(
                    color: AppColors.starGold,
                    fontSize: 16.5,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.16),
                  borderRadius: DesignTokens.borderRadiusFull,
                  border: Border.all(
                    color: AppColors.starGold.withValues(alpha: 0.7),
                  ),
                ),
                child: const Text(
                  'ĐÃ CHỐT',
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: 10,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.4,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.10),
              borderRadius: BorderRadius.circular(12),
              border: Border.all(
                color: Colors.white.withValues(alpha: 0.18),
              ),
            ),
            child: Column(
              children: [
                Row(
                  children: [
                    CircleAvatar(
                      radius: 18,
                      backgroundColor: AppColors.starGold,
                      child: Text(
                        rawWinnerName.isNotEmpty
                            ? rawWinnerName.substring(0, 1).toUpperCase()
                            : 'W',
                        style: const TextStyle(
                          color: AppColors.pineDeep,
                          fontWeight: FontWeight.w900,
                          fontSize: 14,
                        ),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Người thắng cuộc',
                            style: AppTypography.caption.copyWith(
                              color: Colors.white.withValues(alpha: 0.78),
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            displayWinnerName,
                            style: AppTypography.bodyMedium.copyWith(
                              color: Colors.white,
                              fontWeight: FontWeight.w800,
                              fontSize: 15,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                Divider(
                  height: 20,
                  color: Colors.white.withValues(alpha: 0.18),
                ),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  crossAxisAlignment: CrossAxisAlignment.baseline,
                  textBaseline: TextBaseline.alphabetic,
                  children: [
                    Text(
                      'Giá chốt cuối cùng',
                      style: AppTypography.bodySmall.copyWith(
                        color: Colors.white.withValues(alpha: 0.85),
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(
                      VndFormatter.format(auction.effectiveFinalPrice),
                      style: AppTypography.priceLarge.copyWith(
                        color: AppColors.starGold,
                        fontSize: 24,
                        fontWeight: FontWeight.w900,
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildProductSection(AuctionDetailModel auction) {
    final galleryImages = auction.productImages.isNotEmpty
        ? auction.productImages
        : (auction.primaryImageUrl != null &&
                  auction.primaryImageUrl!.isNotEmpty
              ? [auction.primaryImageUrl!]
              : <String>[]);

    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(14),
            child: AspectRatio(
              aspectRatio: 16 / 10,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  if (galleryImages.length > 1)
                    PageView.builder(
                      controller: _photoController,
                      itemCount: galleryImages.length,
                      onPageChanged: (idx) {
                        setState(() => _currentPhotoIndex = idx);
                      },
                      itemBuilder: (context, idx) => RetroProductImage(
                        imageUrl: galleryImages[idx],
                        title: auction.productTitle,
                        categoryName: auction.categoryName,
                        productId: auction.productId + idx,
                      ),
                    )
                  else
                    RetroProductImage(
                      imageUrl: galleryImages.isNotEmpty
                          ? galleryImages.first
                          : auction.primaryImageUrl,
                      title: auction.productTitle,
                      categoryName: auction.categoryName,
                      productId: auction.productId,
                    ),
                  if (galleryImages.length > 1)
                    Positioned(
                      right: 10,
                      bottom: 10,
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 9,
                          vertical: 4,
                        ),
                        decoration: BoxDecoration(
                          color: Colors.black.withValues(alpha: 0.6),
                          borderRadius: DesignTokens.borderRadiusFull,
                        ),
                        child: Text(
                          '${_currentPhotoIndex + 1}/${galleryImages.length}',
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 11,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
          if (galleryImages.length > 1) ...[
            const SizedBox(height: 8),
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: List.generate(galleryImages.length, (idx) {
                final active = idx == _currentPhotoIndex;
                return AnimatedContainer(
                  duration: const Duration(milliseconds: 200),
                  margin: const EdgeInsets.symmetric(horizontal: 3),
                  width: active ? 18 : 6,
                  height: 6,
                  decoration: BoxDecoration(
                    color: active ? AppColors.pineDeep : AppColors.borderWarm,
                    borderRadius: DesignTokens.borderRadiusFull,
                  ),
                );
              }),
            ),
          ],
          const SizedBox(height: 14),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              if (auction.condition != null)
                ConditionBadge(condition: auction.condition!),
              StatusPillBadge(status: auction.status),
              if (auction.categoryName != null &&
                  auction.categoryName!.isNotEmpty)
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 10,
                    vertical: 4,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.surfaceSection,
                    borderRadius: DesignTokens.borderRadiusFull,
                    border: Border.all(color: AppColors.borderWarm),
                  ),
                  child: Text(
                    auction.categoryName!,
                    style: AppTypography.caption.copyWith(
                      color: AppColors.textCharcoal,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            auction.productTitle,
            style: AppTypography.headingMedium.copyWith(fontSize: 19),
          ),
          if (auction.productDescription != null &&
              auction.productDescription!.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(
              auction.productDescription!,
              style: AppTypography.bodySmall.copyWith(
                color: AppColors.textMuted,
                height: 1.45,
              ),
            ),
          ],
          const SizedBox(height: 14),
          if (auction.isLive && auction.isOutbid) ...[
            Container(
              width: double.infinity,
              margin: const EdgeInsets.only(bottom: 10),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              decoration: BoxDecoration(
                color: AppColors.priceCrimsonSoft,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: AppColors.priceCrimsonBorder),
              ),
              child: Row(
                children: [
                  const Icon(
                    Icons.trending_up_rounded,
                    size: 18,
                    color: AppColors.priceCrimson,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Bạn đã bị vượt giá! Đặt mức cao hơn để giành lại vị trí dẫn đầu.',
                      style: AppTypography.bodySmall.copyWith(
                        color: AppColors.priceCrimson,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: AppColors.creamBadgeSoft,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: AppColors.creamBadgeBorder),
            ),
            child: Column(
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          auction.isScheduled
                              ? 'Giá khởi điểm:'
                              : (auction.isCompleted
                                    ? (auction.hasWinner
                                          ? 'Giá chốt cuối cùng:'
                                          : 'Giá khởi điểm:')
                                    : 'Giá cao nhất hiện tại:'),
                          style: AppTypography.caption.copyWith(
                            color: AppColors.creamBadgeText,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          VndFormatter.format(
                            auction.isScheduled
                                ? auction.startingPrice
                                : (auction.isCompleted
                                      ? (auction.hasWinner
                                            ? auction.effectiveFinalPrice
                                            : auction.startingPrice)
                                      : auction.currentHighestBid),
                          ),
                          style: AppTypography.priceLarge.copyWith(
                            color: AppColors.priceCrimson,
                            fontSize: 23,
                          ),
                        ),
                      ],
                    ),
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        Text(
                          auction.isScheduled ? 'Đã giữ chỗ:' : 'Lượt trả giá:',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.creamBadgeText,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 10,
                            vertical: 4,
                          ),
                          decoration: BoxDecoration(
                            color: AppColors.surfaceCard,
                            borderRadius: DesignTokens.borderRadiusFull,
                            border: Border.all(
                              color: AppColors.creamBadgeBorder,
                            ),
                          ),
                          child: Text(
                            auction.isScheduled
                                ? '${auction.watchCount} người'
                                : '${auction.bidCount} lượt',
                            style: AppTypography.bodySmall.copyWith(
                              fontWeight: FontWeight.w800,
                              color: AppColors.textCharcoal,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
                const Divider(height: 20, color: AppColors.creamBadgeBorder),
                Row(
                  children: [
                    Expanded(
                      child: _buildPriceStatTile(
                        label: 'Giá khởi điểm',
                        value: VndFormatter.format(auction.startingPrice),
                      ),
                    ),
                    Expanded(
                      child: _buildPriceStatTile(
                        label: 'Bước giá',
                        value: '+${VndFormatter.format(auction.minBidIncrement)}',
                      ),
                    ),
                    if (!auction.isCompleted)
                      Expanded(
                        child: _buildPriceStatTile(
                          label: auction.isScheduled
                              ? 'Trạng thái'
                              : 'Giá kế tiếp',
                          value: auction.isScheduled
                              ? (auction.isWatching ? 'Đã giữ chỗ' : 'Mở đăng ký')
                              : VndFormatter.format(auction.minimumNextBid),
                          highlight: !auction.isScheduled,
                        ),
                      ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildPriceStatTile({
    required String label,
    required String value,
    bool highlight = false,
  }) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: AppTypography.caption.copyWith(
            fontSize: 10.5,
            color: AppColors.textMuted,
          ),
        ),
        const SizedBox(height: 2),
        Text(
          value,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: AppTypography.bodySmall.copyWith(
            fontWeight: FontWeight.w800,
            color: highlight ? AppColors.pineDeep : AppColors.textCharcoal,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
      ],
    );
  }

  Widget _buildSellerAndReserveSection(
    BuildContext context,
    AuctionDetailModel auction,
  ) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      padding: const EdgeInsets.all(14),
      child: Column(
        children: [
          InkWell(
            borderRadius: BorderRadius.circular(12),
            onTap: () =>
                context.push(AppRoutes.sellerStorefrontPath(auction.sellerId)),
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 2),
              child: Row(
                children: [
                  RetroShopAvatar(
                    sellerId: auction.sellerId,
                    shopName: auction.sellerDisplayName ?? 'Chủ tiệm Retro',
                    avatarUrl: auction.sellerAvatarUrl,
                    size: 44,
                    borderColor: AppColors.creamBadgeBorder,
                    borderWidth: 1.5,
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          auction.sellerDisplayName ?? 'Chủ tiệm Retro',
                          style: AppTypography.bodyMedium.copyWith(
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          'Độ tin cậy: ${auction.sellerTrustScore.toStringAsFixed(0)}% uy tín • Xem tiệm',
                          style: AppTypography.caption,
                        ),
                      ],
                    ),
                  ),
                  if (auction.isOwner)
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 4,
                      ),
                      decoration: BoxDecoration(
                        color: AppColors.verifiedLeafBg,
                        borderRadius: DesignTokens.borderRadiusFull,
                      ),
                      child: const Text(
                        'Tiệm của bạn',
                        style: TextStyle(
                          color: AppColors.verifiedLeaf,
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    )
                  else
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        OutlinedButton.icon(
                          onPressed: () => _openChatWithSeller(context, auction),
                          icon: const Icon(
                            Icons.chat_bubble_outline_rounded,
                            size: 14,
                            color: AppColors.pineDeep,
                          ),
                          label: const Text(
                            'Nhắn tin',
                            style: TextStyle(
                              fontFamily: AppTypography.fontBody,
                              fontSize: 12,
                              fontWeight: FontWeight.w700,
                              color: AppColors.pineDeep,
                            ),
                          ),
                          style: OutlinedButton.styleFrom(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 10,
                              vertical: 6,
                            ),
                            minimumSize: const Size(0, 32),
                            side: const BorderSide(color: AppColors.pineDeep),
                          ),
                        ),
                      ],
                    ),
                ],
              ),
            ),
          ),
          if (auction.hasReservePrice) ...[
            const Divider(height: 22),
            Row(
              children: [
                Icon(
                  auction.reservePriceMet
                      ? Icons.check_circle_rounded
                      : Icons.shield_outlined,
                  size: 18,
                  color: auction.reservePriceMet
                      ? AppColors.verifiedLeaf
                      : AppColors.ctaTerracotta,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    auction.reservePriceMet
                        ? 'Đã đạt giá sàn bảo lưu của người bán.'
                        : (auction.reservePrice != null
                              ? 'Giá sàn: ${VndFormatter.format(auction.reservePrice!)} (Chưa đạt)'
                              : 'Phiên đấu giá có giá sàn bảo lưu ẩn.'),
                    style: AppTypography.bodySmall.copyWith(
                      color: auction.reservePriceMet
                          ? AppColors.verifiedLeaf
                          : AppColors.ctaTerracotta,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildAuctionRulesCard(AuctionDetailModel auction) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceSection,
        borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
        border: Border.all(color: AppColors.borderWarm),
      ),
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                Icons.verified_user_outlined,
                size: 17,
                color: AppColors.pineDeep,
              ),
              const SizedBox(width: 6),
              Text(
                'Quy định & Bảo vệ người mua',
                style: AppTypography.bodySmall.copyWith(
                  fontWeight: FontWeight.w800,
                  color: AppColors.pineDeep,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          _buildRuleRow(
            Icons.update_rounded,
            title: 'Gia hạn giờ công bằng',
            body:
                'Nếu có người trả giá trong 10 giây cuối, phiên sẽ tự động cộng thêm 30 giây để mọi người kịp cân nhắc.',
          ),
          const SizedBox(height: 6),
          _buildRuleRow(
            Icons.timer_outlined,
            title: 'Giữ quyền mua trong 12 giờ',
            body:
                'Người trả giá cao nhất cần hoàn tất thanh toán trong 12 giờ sau khi kết thúc phiên.',
          ),
          const SizedBox(height: 6),
          _buildRuleRow(
            Icons.shield_outlined,
            title: 'Thanh toán an toàn',
            body:
                'Tiền của bạn được izithrift tạm giữ an toàn và chỉ chuyển cho người bán khi bạn nhận hàng đúng mô tả.',
          ),
        ],
      ),
    );
  }

  Widget _buildRuleRow(
    IconData icon, {
    required String title,
    required String body,
  }) {
    final baseStyle = AppTypography.caption.copyWith(
      color: AppColors.textCharcoal,
      height: 1.4,
    );
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.only(top: 2),
          child: Icon(icon, size: 14, color: AppColors.ctaTerracotta),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: Text.rich(
            TextSpan(
              style: baseStyle,
              children: [
                TextSpan(
                  text: '$title: ',
                  style: baseStyle.copyWith(fontWeight: FontWeight.w800),
                ),
                TextSpan(text: body),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildBidHistorySection(AuctionDetailModel auction) {
    final bids = auction.recentBids;
    final hasMoreBids = bids.length > 3;
    final visibleBids = hasMoreBids && !_isBidHistoryExpanded
        ? bids.take(3).toList()
        : bids;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            const Icon(
              Icons.history_rounded,
              size: 19,
              color: AppColors.pineDeep,
            ),
            const SizedBox(width: 6),
            Text(
              'Lịch Sử Trả Giá Trực Tiếp',
              style: AppTypography.headingSmall.copyWith(fontSize: 16),
            ),
            const Spacer(),
            Text(
              auction.isLive
                  ? 'Tự động làm mới mỗi 3s'
                  : (auction.isScheduled ? 'Chờ mở phiên' : 'Đã chốt kết quả'),
              style: AppTypography.caption.copyWith(fontSize: 11),
            ),
          ],
        ),
        const SizedBox(height: 10),
        if (bids.isEmpty)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              color: AppColors.surfaceCard,
              borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
              border: Border.all(color: AppColors.borderWarm),
            ),
            child: Center(
              child: Text(
                auction.isScheduled
                    ? 'Phiên đấu giá chưa bắt đầu. Hãy nhấn "Đăng ký tham gia đấu giá" để giữ chỗ trước!'
                    : 'Chưa có lượt trả giá nào. Hãy là người đầu tiên đặt giá!',
                textAlign: TextAlign.center,
                style: AppTypography.bodySmall.copyWith(
                  color: AppColors.textMuted,
                ),
              ),
            ),
          )
        else ...[
          ListView.separated(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            itemCount: visibleBids.length,
            separatorBuilder: (context, index) => const SizedBox(height: 8),
            itemBuilder: (context, index) {
              final bid = visibleBids[index];
              final isTop = index == 0;
              return Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 12,
                  vertical: 10,
                ),
                decoration: BoxDecoration(
                  color: isTop
                      ? AppColors.verifiedLeafBg
                      : AppColors.surfaceCard,
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(
                    color: isTop
                        ? AppColors.verifiedLeaf
                        : AppColors.borderWarm,
                  ),
                ),
                child: Row(
                  children: [
                    CircleAvatar(
                      radius: 16,
                      backgroundColor: isTop
                          ? AppColors.pineDeep
                          : AppColors.creamBadgeBg,
                      child: Text(
                        bid.bidderName.isNotEmpty
                            ? bid.bidderName.substring(0, 1).toUpperCase()
                            : 'U',
                        style: TextStyle(
                          fontSize: 12,
                          color: isTop
                              ? Colors.white
                              : AppColors.creamBadgeText,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Wrap(
                            spacing: 6,
                            runSpacing: 4,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            children: [
                              Text(
                                bid.bidderName,
                                style: AppTypography.bodySmall.copyWith(
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                              if (isTop)
                                Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 7,
                                    vertical: 2,
                                  ),
                                  decoration: BoxDecoration(
                                    color: auction.hasWinner
                                        ? AppColors.pineDeep
                                        : (auction.isCompleted
                                              ? AppColors.textMuted
                                              : AppColors.pineDeep),
                                    borderRadius: DesignTokens.borderRadiusFull,
                                    border: auction.hasWinner
                                        ? Border.all(
                                            color: AppColors.starGold,
                                            width: 0.9,
                                          )
                                        : null,
                                  ),
                                  child: Text(
                                    auction.hasWinner
                                        ? '🏆 Người thắng'
                                        : (auction.isCompleted
                                              ? 'Giá cao nhất'
                                              : '👑 Dẫn đầu'),
                                    style: TextStyle(
                                      color: auction.hasWinner
                                          ? AppColors.starGold
                                          : Colors.white,
                                      fontSize: 10,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                ),
                              if (bid.isMine)
                                Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 7,
                                    vertical: 2,
                                  ),
                                  decoration: BoxDecoration(
                                    color: AppColors.priceCrimson,
                                    borderRadius: DesignTokens.borderRadiusFull,
                                  ),
                                  child: const Text(
                                    'Tôi',
                                    style: TextStyle(
                                      color: Colors.white,
                                      fontSize: 10,
                                      fontWeight: FontWeight.w700,
                                    ),
                                  ),
                                ),
                            ],
                          ),
                          const SizedBox(height: 2),
                          Text(
                            _formatBidTimestamp(bid.createdAt),
                            style: AppTypography.caption.copyWith(
                              fontSize: 10.5,
                              color: AppColors.textMuted,
                            ),
                          ),
                          if (bid.triggeredAntiSniping)
                            const Text(
                              '⏱️ Gia hạn thêm 30 giây',
                              style: TextStyle(
                                fontSize: 10.5,
                                color: AppColors.ctaTerracotta,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    Text(
                      VndFormatter.format(bid.bidAmount),
                      style: AppTypography.priceMedium.copyWith(
                        color: isTop
                            ? AppColors.priceCrimson
                            : AppColors.textCharcoal,
                        fontSize: 14.5,
                      ),
                    ),
                  ],
                ),
              );
            },
          ),
          if (hasMoreBids) ...[
            const SizedBox(height: 6),
            Center(
              child: TextButton(
                key: const Key('btn_toggle_bid_history'),
                onPressed: () {
                  setState(() {
                    _isBidHistoryExpanded = !_isBidHistoryExpanded;
                  });
                },
                style: TextButton.styleFrom(
                  foregroundColor: AppColors.pineDeep,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 6,
                  ),
                  minimumSize: const Size(0, 34),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      _isBidHistoryExpanded
                          ? 'Thu gọn'
                          : 'Xem thêm (${bids.length - 3} lượt)',
                      style: AppTypography.bodySmall.copyWith(
                        color: AppColors.pineDeep,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(width: 4),
                    Icon(
                      _isBidHistoryExpanded
                          ? Icons.keyboard_arrow_up
                          : Icons.keyboard_arrow_down,
                      size: 18,
                      color: AppColors.pineDeep,
                    ),
                  ],
                ),
              ),
            ),
          ],
        ],
      ],
    );
  }

  Widget _buildBottomActionBar(
    BuildContext context,
    LiveAuctionViewModel vm,
    AuctionDetailModel auction,
  ) {
    final currentUserId =
        vm.currentUserId ?? ref.watch(authViewModelProvider).currentUser?.id;

    final isCurrentUserSeller =
        auction.isOwner ||
        (currentUserId != null && auction.sellerId == currentUserId);

    final participation = auction.resolveUserParticipation(
      currentUserId: currentUserId,
    );
    final isCurrentUserExactWinner =
        !isCurrentUserSeller &&
        currentUserId != null &&
        auction.winnerId != null &&
        auction.winnerId == currentUserId;
    final isCurrentUserWinner =
        !isCurrentUserSeller &&
        (participation == 'WINNER' || isCurrentUserExactWinner);
    final isCurrentUserLoser =
        !isCurrentUserSeller && !isCurrentUserWinner && participation == 'LOSER';

    if (auction.isCompleted &&
        _notificationRefreshedForAuctionId != auction.id) {
      _notificationRefreshedForAuctionId = auction.id;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        unawaited(ref.read(notificationViewModelProvider).refreshUnreadCount());
      });
    }

    final hasWinnerPaymentTarget =
        (auction.winnerOrderId != null && auction.winnerOrderId! > 0) ||
        (auction.paymentId != null && auction.paymentId! > 0);
    final isWinnerOrderAwaitingPayment =
        !auction.isWinnerOrderCancelled &&
        !auction.isWinnerOrderPaid &&
        (auction.isWinnerOrderPending ||
            hasWinnerPaymentTarget ||
            auction.hasWinner);

    final shouldTrackPaymentCountdown =
        auction.isCompleted &&
        isWinnerOrderAwaitingPayment &&
        (isCurrentUserWinner || isCurrentUserSeller);
    _syncPaymentCountdown(
      vm,
      auction,
      shouldTrack: shouldTrackPaymentCountdown,
    );

    final isPaymentExpired =
        auction.isWinnerOrderCancelled || _isPaymentExpiredLocally;
    final liveRemainingPaymentSec =
        _remainingPaymentSecondsNotifier.value ??
        auction.computeRemainingPaymentSeconds(
          serverNow: ServerTimeService.instance.now(),
        );

    final didCountdownReachZero =
        _wasLiveInCurrentSession || _expiredForAuctionEndsAt != null;
    final shouldShowWinnerDialog =
        didCountdownReachZero &&
        auction.isCompleted &&
        isCurrentUserExactWinner &&
        isWinnerOrderAwaitingPayment &&
        !isPaymentExpired;
    _syncWinnerCongratulationDialog(
      vm,
      auction,
      shouldShow: shouldShowWinnerDialog,
    );

    final isLiveCountdownZero =
        auction.isLive &&
        (_expiredForAuctionEndsAt == auction.auctionEndsAt ||
            !auction.auctionEndsAt.isAfter(ServerTimeService.instance.now()));
    final isSettling =
        auction.isLive && !auction.isCompleted && vm.isSettlingAfterExpiry;
    final needsSettlementRetry =
        auction.isLive &&
        !auction.isCompleted &&
        (vm.settlementFailed || (isLiveCountdownZero && !isSettling));
    final canPlaceBid =
        auction.isLive &&
        !isLiveCountdownZero &&
        !vm.isSubmittingBid &&
        !isSettling &&
        !needsSettlementRetry;

    final quickBid1 = auction.minimumNextBid;
    final quickBid2 = auction.minimumNextBid + auction.minBidIncrement;
    final quickBid3 = auction.minimumNextBid + (auction.minBidIncrement * 2);

    final double? selectedQuickBidAmount;
    if (!canPlaceBid) {
      selectedQuickBidAmount = null;
    } else if (_selectedQuickBidStep == 1) {
      selectedQuickBidAmount = quickBid1;
    } else if (_selectedQuickBidStep == 2) {
      selectedQuickBidAmount = quickBid2;
    } else if (_selectedQuickBidStep == 3) {
      selectedQuickBidAmount = quickBid3;
    } else {
      selectedQuickBidAmount = null;
    }

    return Container(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(22)),
        border: const Border(top: BorderSide(color: AppColors.borderWarm)),
        boxShadow: DesignTokens.bottomNavElevation,
      ),
      child: SafeArea(
        top: false,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (auction.isCompleted) ...[
              if (isCurrentUserWinner)
                _buildWinnerEndedCard(
                  context: context,
                  vm: vm,
                  auction: auction,
                  isPaymentExpired: isPaymentExpired,
                  remainingPaymentSeconds: liveRemainingPaymentSec,
                )
              else if (isCurrentUserSeller)
                _buildSellerEndedCard(
                  context: context,
                  auction: auction,
                  isPaymentExpired: isPaymentExpired,
                  remainingPaymentSeconds: liveRemainingPaymentSec,
                )
              else if (isCurrentUserLoser)
                _buildLoserEndedCard(context, auction)
              else
                _buildViewerEndedCard(context, auction),
            ] else if (auction.isScheduled) ...[
              Container(
                width: double.infinity,
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 11,
                ),
                decoration: BoxDecoration(
                  color: AppColors.creamBadgeSoft,
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: AppColors.creamBadgeBorder),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    const Icon(
                      Icons.schedule_rounded,
                      size: 18,
                      color: AppColors.pineDeep,
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'Phiên đấu giá đã được duyệt và đang chờ người bán mở phiên',
                        style: AppTypography.bodySmall.copyWith(
                          color: AppColors.pineDeep,
                          fontWeight: FontWeight.w700,
                          height: 1.35,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              if (isCurrentUserSeller) ...[
                const SizedBox(height: 10),
                SizedBox(
                  width: double.infinity,
                  height: 50,
                  child: ElevatedButton.icon(
                    key: const Key('btn_start_scheduled_auction_now'),
                    onPressed: _isStartingAuction
                        ? null
                        : () =>
                            _handleStartScheduledAuction(context, vm, auction),
                    icon: _isStartingAuction
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(
                              strokeWidth: 2.2,
                              color: Colors.white,
                            ),
                          )
                        : const Icon(
                            Icons.play_arrow_rounded,
                            color: Colors.white,
                          ),
                    label: Text(
                      _isStartingAuction
                          ? 'Đang mở phiên đấu giá...'
                          : 'Mở đấu giá ngay',
                      style: AppTypography.bodyMedium.copyWith(
                        color: Colors.white,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppColors.ctaTerracotta,
                      foregroundColor: Colors.white,
                      shape: const StadiumBorder(),
                    ),
                  ),
                ),
              ] else ...[
                const SizedBox(height: 10),
                if (auction.isWatching) ...[
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: () =>
                              _handleToggleReservation(context, vm, true),
                          icon: const Icon(
                            Icons.notifications_off_outlined,
                            size: 17,
                          ),
                          label: const Text('Hủy giữ chỗ'),
                          style: OutlinedButton.styleFrom(
                            foregroundColor: AppColors.textMuted,
                            side: const BorderSide(color: AppColors.borderWarm),
                            shape: const StadiumBorder(),
                            minimumSize: const Size.fromHeight(44),
                          ),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: ElevatedButton.icon(
                          onPressed: () => context.push(AppRoutes.myAuctions),
                          icon: const Icon(Icons.gavel_rounded, size: 17),
                          label: const Text('Đấu giá của tôi'),
                          style: ElevatedButton.styleFrom(
                            backgroundColor: AppColors.pineBanner,
                            foregroundColor: Colors.white,
                            shape: const StadiumBorder(),
                            minimumSize: const Size.fromHeight(44),
                          ),
                        ),
                      ),
                    ],
                  ),
                ] else ...[
                  SizedBox(
                    width: double.infinity,
                    height: 48,
                    child: ElevatedButton.icon(
                      onPressed: () =>
                          _handleToggleReservation(context, vm, true),
                      icon: const Icon(
                        Icons.notifications_active_outlined,
                        color: Colors.white,
                      ),
                      label: Text(
                        'Nhận thông báo khi mở phiên',
                        style: AppTypography.bodyMedium.copyWith(
                          color: Colors.white,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.pineBanner,
                        foregroundColor: Colors.white,
                        shape: const StadiumBorder(),
                      ),
                    ),
                  ),
                ],
              ],
            ] else if (isCurrentUserSeller) ...[
              if (needsSettlementRetry)
                SizedBox(
                  width: double.infinity,
                  height: 48,
                  child: ElevatedButton.icon(
                    key: const Key('btn_reload_settlement'),
                    onPressed: () => unawaited(vm.retrySettlement()),
                    icon: const Icon(Icons.refresh_rounded, size: 19),
                    label: Text(
                      'Tải lại kết quả phiên',
                      style: AppTypography.bodyMedium.copyWith(
                        color: Colors.white,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppColors.pineDeep,
                      foregroundColor: Colors.white,
                      shape: const StadiumBorder(),
                    ),
                  ),
                )
              else
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 12,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.creamBadgeSoft,
                    borderRadius: DesignTokens.borderRadiusFull,
                    border: Border.all(color: AppColors.creamBadgeBorder),
                  ),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      if (isSettling)
                        const SizedBox(
                          width: 16,
                          height: 16,
                          child: CircularProgressIndicator(
                            strokeWidth: 2,
                            color: AppColors.pineDeep,
                          ),
                        )
                      else
                        const Icon(
                          Icons.storefront_rounded,
                          size: 18,
                          color: AppColors.pineDeep,
                        ),
                      const SizedBox(width: 8),
                      Text(
                        isSettling
                            ? 'Đang chốt phiên đấu giá...'
                            : 'Đây là phiên đấu giá của bạn',
                        style: AppTypography.bodyMedium.copyWith(
                          color: AppColors.pineDeep,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                  ),
                ),
              if (auction.canCloseEarly && !isLiveCountdownZero && !isSettling) ...[
                const SizedBox(height: 10),
                SizedBox(
                  width: double.infinity,
                  height: 44,
                  child: OutlinedButton.icon(
                    onPressed: () =>
                        SellerCloseEarlyModal.show(context, auction.id),
                    icon: const Icon(Icons.gavel_rounded, size: 17),
                    label: const Text('Chốt phiên sớm'),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: AppColors.pineDeep,
                      side: const BorderSide(color: AppColors.pineDeep),
                      shape: const StadiumBorder(),
                    ),
                  ),
                ),
              ],
            ] else ...[
              if (auction.isLive && !isSettling && !needsSettlementRetry) ...[
                SizedBox(
                  height: 36,
                  child: ListView(
                    scrollDirection: Axis.horizontal,
                    children: [
                      _buildQuickBidPill(
                        pillKey: const Key('quick_bid_step_1'),
                        label:
                            '+Bước giá tối thiểu • ${VndFormatter.format(quickBid1)}',
                        isSelected: _selectedQuickBidStep == 1,
                        enabled: canPlaceBid,
                        onTap: () => _selectQuickBidStep(1),
                      ),
                      const SizedBox(width: 8),
                      _buildQuickBidPill(
                        pillKey: const Key('quick_bid_step_2'),
                        label: '+2x bước giá • ${VndFormatter.format(quickBid2)}',
                        isSelected: _selectedQuickBidStep == 2,
                        enabled: canPlaceBid,
                        onTap: () => _selectQuickBidStep(2),
                      ),
                      const SizedBox(width: 8),
                      _buildQuickBidPill(
                        pillKey: const Key('quick_bid_step_3'),
                        label: '+3x bước giá • ${VndFormatter.format(quickBid3)}',
                        isSelected: _selectedQuickBidStep == 3,
                        enabled: canPlaceBid,
                        onTap: () => _selectQuickBidStep(3),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 10),
              ],
              if (needsSettlementRetry)
                SizedBox(
                  width: double.infinity,
                  height: 50,
                  child: ElevatedButton.icon(
                    key: const Key('btn_reload_settlement'),
                    onPressed: () => unawaited(vm.retrySettlement()),
                    icon: const Icon(Icons.refresh_rounded, color: Colors.white),
                    label: Text(
                      'Tải lại kết quả phiên',
                      style: AppTypography.bodyMedium.copyWith(
                        color: Colors.white,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppColors.pineDeep,
                      foregroundColor: Colors.white,
                      shape: const StadiumBorder(),
                    ),
                  ),
                )
              else
                SizedBox(
                  width: double.infinity,
                  height: 50,
                  child: ElevatedButton(
                    key: const Key('btn_place_bid_main'),
                    onPressed: canPlaceBid
                        ? () {
                            if (selectedQuickBidAmount != null) {
                              _confirmAndSubmitQuickBid(
                                context,
                                vm,
                                selectedQuickBidAmount,
                              );
                              return;
                            }
                            final allowed = requireAuthOrPrompt(
                              context,
                              ref,
                              featureTitle: 'Đăng nhập để đặt giá thầu',
                              description:
                                  'Đăng nhập tài khoản izithrift để tham gia đấu giá trực tiếp và giữ vị trí dẫn đầu.',
                              intendedTarget: PendingNavigationTarget(
                                route: AppRoutes.auctionRoomPath(auction.id),
                                returnToCaller: true,
                              ),
                              icon: Icons.gavel_rounded,
                            );
                            if (allowed) {
                              BidPlacementBottomSheet.show(context, auction.id);
                            }
                          }
                        : null,
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppColors.ctaTerracotta,
                      foregroundColor: Colors.white,
                      disabledBackgroundColor: AppColors.borderWarm,
                      disabledForegroundColor: AppColors.textMuted,
                      shape: const StadiumBorder(),
                    ),
                    child: vm.isSubmittingBid || isSettling
                        ? Row(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              const SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2.2,
                                  color: Colors.white,
                                ),
                              ),
                              if (isSettling) ...[
                                const SizedBox(width: 10),
                                Text(
                                  'Đang chốt phiên đấu giá...',
                                  style: AppTypography.bodyMedium.copyWith(
                                    color: AppColors.textMuted,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                              ],
                            ],
                          )
                        : Row(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              const Icon(
                                Icons.gavel_rounded,
                                color: Colors.white,
                                size: 19,
                              ),
                              const SizedBox(width: 8),
                              Flexible(
                                child: Text(
                                  (selectedQuickBidAmount ??
                                              auction.minimumNextBid) >
                                          0
                                      ? 'TRẢ GIÁ NGAY • ${VndFormatter.format(selectedQuickBidAmount ?? auction.minimumNextBid)}'
                                      : 'TRẢ GIÁ NGAY',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: AppTypography.bodyMedium.copyWith(
                                    color: Colors.white,
                                    fontWeight: FontWeight.w800,
                                    fontFeatures: const [
                                      FontFeature.tabularFigures(),
                                    ],
                                  ),
                                ),
                              ),
                            ],
                          ),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _buildWinnerEndedCard({
    required BuildContext context,
    required LiveAuctionViewModel vm,
    required AuctionDetailModel auction,
    required bool isPaymentExpired,
    required int? remainingPaymentSeconds,
  }) {
    if (auction.isWinnerOrderPaid) {
      return Container(
        key: const Key('winner_ended_card'),
        width: double.infinity,
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: AppColors.verifiedLeafBg,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: AppColors.verifiedLeaf, width: 1.2),
        ),
        child: Column(
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const Icon(
                  Icons.check_circle_rounded,
                  color: AppColors.pineDeep,
                  size: 20,
                ),
                const SizedBox(width: 6),
                Flexible(
                  child: Text(
                    'Bạn đã thanh toán đơn thắng đấu giá',
                    textAlign: TextAlign.center,
                    style: AppTypography.bodyMedium.copyWith(
                      fontWeight: FontWeight.w800,
                      color: AppColors.pineDeep,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              'Giá trúng thầu: ${VndFormatter.format(auction.effectiveFinalPrice)}',
              style: AppTypography.bodySmall.copyWith(
                color: AppColors.textCharcoal,
                fontWeight: FontWeight.w700,
              ),
            ),
            if (auction.winnerOrderId != null) ...[
              const SizedBox(height: 10),
              SizedBox(
                width: double.infinity,
                height: 46,
                child: ElevatedButton.icon(
                  onPressed: () => context.push(
                    AppRoutes.orderDetailPath(auction.winnerOrderId!),
                  ),
                  icon: const Icon(Icons.receipt_long_rounded, size: 18),
                  label: const Text(
                    'Xem chi tiết đơn hàng',
                    style: TextStyle(fontWeight: FontWeight.w800),
                  ),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.pineDeep,
                    foregroundColor: Colors.white,
                    shape: const StadiumBorder(),
                  ),
                ),
              ),
            ],
          ],
        ),
      );
    }

    if (isPaymentExpired) {
      return Container(
        key: const Key('winner_ended_card'),
        width: double.infinity,
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: AppColors.priceCrimsonSoft,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: AppColors.priceCrimsonBorder, width: 1.2),
        ),
        child: Column(
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const Icon(
                  Icons.timer_off_rounded,
                  color: AppColors.priceCrimson,
                  size: 20,
                ),
                const SizedBox(width: 6),
                Flexible(
                  child: Text(
                    'Đã quá hạn thanh toán 12 giờ. Đơn hàng đã tự động huỷ.',
                    textAlign: TextAlign.center,
                    style: AppTypography.bodySmall.copyWith(
                      fontWeight: FontWeight.w800,
                      color: AppColors.priceCrimson,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            SizedBox(
              width: double.infinity,
              height: 46,
              child: ElevatedButton.icon(
                key: const Key('btn_winner_pay_now'),
                onPressed: null,
                icon: const Icon(Icons.lock_clock_rounded, size: 18),
                label: const Text(
                  'Xác nhận để thanh toán',
                  style: TextStyle(fontWeight: FontWeight.w800),
                ),
                style: ElevatedButton.styleFrom(
                  disabledBackgroundColor: AppColors.borderWarm,
                  disabledForegroundColor: AppColors.textMuted,
                  shape: const StadiumBorder(),
                ),
              ),
            ),
          ],
        ),
      );
    }

    final fallbackPaymentSec = remainingPaymentSeconds ?? 43200;

    return Container(
      key: const Key('winner_ended_card'),
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.verifiedLeafBg,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: AppColors.verifiedLeaf, width: 1.2),
      ),
      child: Column(
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(
                Icons.emoji_events_rounded,
                color: AppColors.pineDeep,
                size: 20,
              ),
              const SizedBox(width: 6),
              Flexible(
                child: Text(
                  'Chúc mừng! Bạn đã thắng phiên đấu giá',
                  textAlign: TextAlign.center,
                  style: AppTypography.bodyMedium.copyWith(
                    fontWeight: FontWeight.w800,
                    color: AppColors.pineDeep,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            'Giá chốt: ${VndFormatter.format(auction.effectiveFinalPrice)}',
            style: AppTypography.bodySmall.copyWith(
              color: AppColors.textCharcoal,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 8),
          RepaintBoundary(
            child: ValueListenableBuilder<int?>(
              valueListenable: _remainingPaymentSecondsNotifier,
              builder: (context, liveSeconds, _) {
                final effectivePaymentSec = liveSeconds ?? fallbackPaymentSec;
                final isUrgent = effectivePaymentSec <= 60;
                return Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 6,
                  ),
                  decoration: BoxDecoration(
                    color: isUrgent
                        ? AppColors.priceCrimsonSoft
                        : AppColors.creamBadgeSoft,
                    borderRadius: DesignTokens.borderRadiusFull,
                    border: Border.all(
                      color: isUrgent
                          ? AppColors.priceCrimsonBorder
                          : AppColors.creamBadgeBorder,
                    ),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        Icons.timer_outlined,
                        size: 16,
                        color: isUrgent
                            ? AppColors.priceCrimson
                            : AppColors.pineDeep,
                      ),
                      const SizedBox(width: 6),
                      Text(
                        'Hạn thanh toán: ${_formatMmSs(effectivePaymentSec)}',
                        key: const Key('winner_payment_countdown'),
                        style: AppTypography.countdownTimer.copyWith(
                          fontSize: 13,
                          fontWeight: FontWeight.w800,
                          color: isUrgent
                              ? AppColors.priceCrimson
                              : AppColors.pineDeep,
                        ),
                      ),
                    ],
                  ),
                );
              },
            ),
          ),
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            height: 48,
            child: ElevatedButton.icon(
              key: const Key('btn_winner_pay_now'),
              onPressed: _isNavigatingToPayment
                  ? null
                  : () => _navigateToWinnerCheckout(context, vm, auction),
              icon: _isNavigatingToPayment
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                        strokeWidth: 2.2,
                        color: Colors.white,
                      ),
                    )
                  : const Icon(Icons.shopping_cart_checkout_rounded),
              label: const Text(
                'Xác nhận để thanh toán',
                style: TextStyle(fontWeight: FontWeight.w800),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.ctaTerracotta,
                foregroundColor: Colors.white,
                shape: const StadiumBorder(),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildSellerEndedCard({
    required BuildContext context,
    required AuctionDetailModel auction,
    required bool isPaymentExpired,
    required int? remainingPaymentSeconds,
  }) {
    if (auction.isEndedNoBid) {
      return Column(
        children: [
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: BoxDecoration(
              color: AppColors.surfaceSection,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: AppColors.borderWarm),
            ),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const Icon(
                  Icons.info_outline_rounded,
                  size: 18,
                  color: AppColors.textMuted,
                ),
                const SizedBox(width: 8),
                Flexible(
                  child: Text(
                    'Phiên kết thúc — chưa có lượt trả giá',
                    textAlign: TextAlign.center,
                    style: AppTypography.bodySmall.copyWith(
                      color: AppColors.textCharcoal,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
              ],
            ),
          ),
          if (auction.canRelist) ...[
            const SizedBox(height: 10),
            _buildSellerRelistButton(context, auction),
          ],
        ],
      );
    }

    if (auction.isWinnerOrderPaid) {
      return Container(
        width: double.infinity,
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: AppColors.verifiedLeafBg,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: AppColors.verifiedLeaf),
        ),
        child: Column(
          children: [
            Text(
              'Phiên đã chốt — Người thắng đã thanh toán',
              textAlign: TextAlign.center,
              style: AppTypography.bodyMedium.copyWith(
                color: AppColors.pineDeep,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              'Giá chốt cuối cùng: ${VndFormatter.format(auction.effectiveFinalPrice)}',
              style: AppTypography.bodySmall.copyWith(
                color: AppColors.textCharcoal,
                fontWeight: FontWeight.w700,
              ),
            ),
            if (auction.winnerOrderId != null) ...[
              const SizedBox(height: 10),
              SizedBox(
                width: double.infinity,
                height: 44,
                child: ElevatedButton.icon(
                  onPressed: () => context.push(
                    AppRoutes.orderDetailPath(auction.winnerOrderId!),
                  ),
                  icon: const Icon(Icons.local_shipping_outlined, size: 18),
                  label: const Text(
                    'Xem đơn bán & chuẩn bị hàng',
                    style: TextStyle(fontWeight: FontWeight.w800),
                  ),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.pineDeep,
                    foregroundColor: Colors.white,
                    shape: const StadiumBorder(),
                  ),
                ),
              ),
            ],
          ],
        ),
      );
    }

    if (isPaymentExpired) {
      return Column(
        children: [
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: BoxDecoration(
              color: AppColors.priceCrimsonSoft,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: AppColors.priceCrimsonBorder),
            ),
            child: Column(
              children: [
                Text(
                  'Đã quá hạn thanh toán 12 giờ. Đơn hàng đã tự động huỷ.',
                  textAlign: TextAlign.center,
                  style: AppTypography.bodySmall.copyWith(
                    color: AppColors.priceCrimson,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  'Sản phẩm đã được mở khoá để bạn đăng bán lại.',
                  textAlign: TextAlign.center,
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textCharcoal,
                  ),
                ),
              ],
            ),
          ),
          if (auction.canRelist) ...[
            const SizedBox(height: 10),
            _buildSellerRelistButton(context, auction),
          ],
        ],
      );
    }

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.creamBadgeSoft,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: AppColors.creamBadgeBorder),
      ),
      child: Column(
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(
                Icons.hourglass_top_rounded,
                size: 18,
                color: AppColors.pineDeep,
              ),
              const SizedBox(width: 6),
              Flexible(
                child: Text(
                  'Phiên đã chốt — đang chờ người thắng thanh toán',
                  textAlign: TextAlign.center,
                  style: AppTypography.bodySmall.copyWith(
                    color: AppColors.pineDeep,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            'Giá chốt cuối cùng: ${VndFormatter.format(auction.effectiveFinalPrice)}',
            style: AppTypography.bodySmall.copyWith(
              color: AppColors.textCharcoal,
              fontWeight: FontWeight.w700,
            ),
          ),
          RepaintBoundary(
            child: ValueListenableBuilder<int?>(
              valueListenable: _remainingPaymentSecondsNotifier,
              builder: (context, liveSeconds, _) {
                final effectiveSeconds = liveSeconds ?? remainingPaymentSeconds;
                if (effectiveSeconds == null) {
                  return const SizedBox.shrink();
                }
                return Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 5,
                    ),
                    decoration: BoxDecoration(
                      color: AppColors.surfaceCard,
                      borderRadius: DesignTokens.borderRadiusFull,
                      border: Border.all(color: AppColors.creamBadgeBorder),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(
                          Icons.timer_outlined,
                          size: 15,
                          color: AppColors.ctaTerracotta,
                        ),
                        const SizedBox(width: 6),
                        Text(
                          'Còn lại: ${_formatMmSs(effectiveSeconds)}',
                          key: const Key('seller_payment_countdown'),
                          style: AppTypography.countdownTimer.copyWith(
                            fontSize: 13,
                            fontWeight: FontWeight.w800,
                            color: AppColors.ctaTerracotta,
                          ),
                        ),
                      ],
                    ),
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildSellerRelistButton(
    BuildContext context,
    AuctionDetailModel auction,
  ) {
    return SizedBox(
      width: double.infinity,
      height: 48,
      child: ElevatedButton.icon(
        onPressed: () async {
          final newA = await SellerRelistAuctionModal.show(context, auction.id);
          if (context.mounted && newA != null) {
            context.pushReplacement(AppRoutes.auctionRoomPath(newA.id));
          }
        },
        icon: const Icon(Icons.replay_rounded),
        label: const Text('Tái đăng phiên đấu giá (M-AC-06)'),
        style: ElevatedButton.styleFrom(
          backgroundColor: AppColors.pineBanner,
          foregroundColor: Colors.white,
          shape: const StadiumBorder(),
        ),
      ),
    );
  }

  Widget _buildLoserEndedCard(
    BuildContext context,
    AuctionDetailModel auction,
  ) {
    final winnerLabel = auction.winnerName;
    return Container(
      key: const Key('loser_ended_card'),
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.creamBadgeSoft,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: AppColors.creamBadgeBorder, width: 1.2),
      ),
      child: Column(
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(
                Icons.sentiment_dissatisfied_rounded,
                color: AppColors.ctaTerracotta,
                size: 20,
              ),
              const SizedBox(width: 6),
              Flexible(
                child: Text(
                  auction.hasWinner
                      ? 'Rất tiếc, bạn chưa thắng phiên đấu giá này'
                      : 'Phiên đấu giá kết thúc — Chưa có người thắng',
                  textAlign: TextAlign.center,
                  style: AppTypography.bodyMedium.copyWith(
                    color: AppColors.textCharcoal,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 6),
          if (auction.hasWinner) ...[
            if (winnerLabel != null && winnerLabel.isNotEmpty)
              Text(
                'Người thắng: $winnerLabel',
                textAlign: TextAlign.center,
                style: AppTypography.bodySmall.copyWith(
                  color: AppColors.textCharcoal,
                  fontWeight: FontWeight.w700,
                ),
              ),
            const SizedBox(height: 2),
            Text(
              'Giá chốt cuối cùng: ${VndFormatter.format(auction.effectiveFinalPrice)}',
              textAlign: TextAlign.center,
              style: AppTypography.bodyMedium.copyWith(
                color: AppColors.priceCrimson,
                fontWeight: FontWeight.w800,
              ),
            ),
          ] else
            Text(
              'Giá khởi điểm: ${VndFormatter.format(auction.startingPrice)}',
              textAlign: TextAlign.center,
              style: AppTypography.bodySmall.copyWith(
                color: AppColors.textMuted,
                fontWeight: FontWeight.w700,
              ),
            ),
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            height: 46,
            child: ElevatedButton.icon(
              key: const Key('btn_explore_other_auctions'),
              onPressed: () => context.go(AppRoutes.auctions),
              icon: const Icon(Icons.gavel_rounded, size: 18),
              label: const Text(
                'Khám phá phiên khác',
                style: TextStyle(fontWeight: FontWeight.w800),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.pineDeep,
                foregroundColor: Colors.white,
                shape: const StadiumBorder(),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildViewerEndedCard(
    BuildContext context,
    AuctionDetailModel auction,
  ) {
    final winnerLabel = auction.winnerName;
    return Container(
      key: const Key('spectator_ended_card'),
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.surfaceSection,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: auction.hasWinner
              ? AppColors.pineDeep.withValues(alpha: 0.35)
              : AppColors.borderWarm,
          width: 1.2,
        ),
      ),
      child: Column(
        children: [
          Text(
            auction.hasWinner
                ? '🏆 Kết quả phiên đấu giá'
                : 'Phiên đấu giá kết thúc — Chưa có người thắng',
            textAlign: TextAlign.center,
            style: AppTypography.bodyMedium.copyWith(
              color: auction.hasWinner
                  ? AppColors.pineDeep
                  : AppColors.textCharcoal,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 6),
          if (auction.hasWinner) ...[
            if (winnerLabel != null && winnerLabel.isNotEmpty)
              Text(
                'Người thắng cuộc: $winnerLabel',
                textAlign: TextAlign.center,
                style: AppTypography.bodySmall.copyWith(
                  color: AppColors.textCharcoal,
                  fontWeight: FontWeight.w700,
                ),
              ),
            const SizedBox(height: 2),
            Text(
              'Giá chốt cuối cùng: ${VndFormatter.format(auction.effectiveFinalPrice)}',
              textAlign: TextAlign.center,
              style: AppTypography.bodyMedium.copyWith(
                color: AppColors.priceCrimson,
                fontWeight: FontWeight.w900,
              ),
            ),
          ] else
            Text(
              'Chưa có lượt trả giá hợp lệ • Giá khởi điểm: ${VndFormatter.format(auction.startingPrice)}',
              textAlign: TextAlign.center,
              style: AppTypography.bodySmall.copyWith(
                color: AppColors.textMuted,
                fontWeight: FontWeight.w600,
              ),
            ),
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            height: 46,
            child: ElevatedButton.icon(
              key: const Key('btn_spectator_explore_other_auctions'),
              onPressed: () => context.go(AppRoutes.auctions),
              icon: const Icon(Icons.gavel_rounded, size: 18),
              label: const Text(
                'Khám phá phiên khác',
                style: TextStyle(fontWeight: FontWeight.w800),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.pineDeep,
                foregroundColor: Colors.white,
                shape: const StadiumBorder(),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildQuickBidPill({
    Key? pillKey,
    required String label,
    required bool isSelected,
    required bool enabled,
    required VoidCallback onTap,
  }) {
    return ChoiceChip(
      key: pillKey,
      selected: isSelected,
      showCheckmark: false,
      onSelected: enabled ? (_) => onTap() : null,
      backgroundColor: AppColors.creamBadgeSoft,
      selectedColor: AppColors.pineDeep,
      disabledColor: AppColors.surfaceSection,
      side: BorderSide(
        color: isSelected ? AppColors.pineDeep : AppColors.creamBadgeBorder,
        width: isSelected ? 1.5 : 1.0,
      ),
      shape: const StadiumBorder(),
      padding: const EdgeInsets.symmetric(horizontal: 6),
      label: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (isSelected) ...[
            const Icon(
              Icons.check_circle_rounded,
              size: 14,
              color: Colors.white,
            ),
            const SizedBox(width: 5),
          ],
          Text(
            label,
            style: AppTypography.caption.copyWith(
              color: !enabled
                  ? AppColors.textMuted
                  : (isSelected ? Colors.white : AppColors.pineDeep),
              fontWeight: FontWeight.w800,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ],
      ),
    );
  }
}
