import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/widgets/izithrift_global_app_bar.dart';
import '../../../core/widgets/role_identity_widgets.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../cart/viewmodels/cart_view_model.dart';
import '../models/notification_item_model.dart';
import '../viewmodels/notification_view_model.dart';

/// Visual styling tokens per notification category or sentiment.
class _NotificationVisualStyle {
  final IconData icon;
  final Color accentColor;
  final Color backgroundColor;
  final String categoryLabel;
  final Color? cardUnreadBackgroundColor;
  final Color? cardBorderColor;
  final Color? titleColor;
  final bool isSentimentStyled;

  const _NotificationVisualStyle({
    required this.icon,
    required this.accentColor,
    required this.backgroundColor,
    required this.categoryLabel,
    this.cardUnreadBackgroundColor,
    this.cardBorderColor,
    this.titleColor,
    this.isSentimentStyled = false,
  });
}

/// M-NT-01: In-App Notification Center Screen with Deep-Link Navigation
class NotificationCenterScreen extends ConsumerStatefulWidget {
  const NotificationCenterScreen({super.key});

  @override
  ConsumerState<NotificationCenterScreen> createState() =>
      _NotificationCenterScreenState();
}

class _NotificationCenterScreenState
    extends ConsumerState<NotificationCenterScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(notificationViewModelProvider).fetchNotifications();
    });
  }

  _NotificationVisualStyle _resolveVisualStyle(NotificationItemModel item) {
    final sentiment = item.resolvedSentiment;
    if (sentiment == 'POSITIVE') {
      return _NotificationVisualStyle(
        icon: Icons.check_circle_outline,
        accentColor: const Color(0xFF059669),
        backgroundColor: const Color(0xFFD1FAE5),
        categoryLabel: item.displayCategoryLabel,
        cardUnreadBackgroundColor: const Color(0xFFECFDF5),
        cardBorderColor: const Color(0xFF6EE7B7),
        titleColor: const Color(0xFF065F46),
        isSentimentStyled: true,
      );
    }
    if (sentiment == 'NEGATIVE') {
      return _NotificationVisualStyle(
        icon: Icons.cancel_outlined,
        accentColor: const Color(0xFFDC2626),
        backgroundColor: const Color(0xFFFEE2E2),
        categoryLabel: item.displayCategoryLabel,
        cardUnreadBackgroundColor: const Color(0xFFFEF2F2),
        cardBorderColor: const Color(0xFFFCA5A5),
        titleColor: const Color(0xFF991B1B),
        isSentimentStyled: true,
      );
    }
    if (sentiment == 'WARNING') {
      return _NotificationVisualStyle(
        icon: Icons.assignment_late_outlined,
        accentColor: const Color(0xFFD97706),
        backgroundColor: const Color(0xFFFEF3C7),
        categoryLabel: item.displayCategoryLabel,
        cardUnreadBackgroundColor: const Color(0xFFFFFBEB),
        cardBorderColor: const Color(0xFFFCD34D),
        titleColor: const Color(0xFF92400E),
        isSentimentStyled: true,
      );
    }
    if (item.isAuctionType) {
      return const _NotificationVisualStyle(
        icon: Icons.gavel_rounded,
        accentColor: AppColors.priceCrimson,
        backgroundColor: AppColors.priceCrimsonSoft,
        categoryLabel: 'Đấu giá',
      );
    }
    if (item.isDisputeNotification) {
      return const _NotificationVisualStyle(
        icon: Icons.assignment_return_outlined,
        accentColor: Color(0xFFC25E00),
        backgroundColor: Color(0xFFFFF3E0),
        categoryLabel: 'Khiếu nại / Trả hàng',
      );
    }
    if (item.isReviewType) {
      return const _NotificationVisualStyle(
        icon: Icons.star_rate_rounded,
        accentColor: AppColors.statusWarning,
        backgroundColor: AppColors.creamBadgeSoft,
        categoryLabel: 'Đánh giá shop',
      );
    }
    if (item.isOrderType) {
      return const _NotificationVisualStyle(
        icon: Icons.local_shipping_outlined,
        accentColor: AppColors.pineDeep,
        backgroundColor: AppColors.verifiedLeafBg,
        categoryLabel: 'Đơn hàng',
      );
    }
    if (item.isShopPromoType) {
      return const _NotificationVisualStyle(
        icon: Icons.local_offer_rounded,
        accentColor: Color(0xFF873A43),
        backgroundColor: Color(0xFFF9ECEE),
        categoryLabel: 'Khuyến mãi Shop',
      );
    }
    return const _NotificationVisualStyle(
      icon: Icons.campaign_rounded,
      accentColor: Color(0xFF1D5D8F),
      backgroundColor: Color(0xFFEAF4FB),
      categoryLabel: 'Chương trình izithrift',
    );
  }

  Future<void> _handleMarkAllAsRead(NotificationViewModel notifVm) async {
    await notifVm.markAllAsRead();
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        const SnackBar(
          content: Text('Đã đánh dấu tất cả thông báo là đã đọc.'),
          backgroundColor: AppColors.pineDeep,
          duration: Duration(seconds: 2),
        ),
      );
  }

  bool _isAuctionWonNotification(NotificationItemModel item) {
    if (item.isSellerOrderNotification) return false;
    final rawType = item.type.trim().toUpperCase();
    final lowerTitle = item.title.toLowerCase();
    return rawType == 'AUCTION_WON' ||
        rawType.contains('AUCTION_WON') ||
        (item.isAuctionType &&
            (lowerTitle.contains('thắng phiên đấu giá') ||
                lowerTitle.contains('trúng đấu giá') ||
                lowerTitle.contains('thắng đấu giá')));
  }

  Future<void> _refreshCartQuietly() async {
    if (!mounted) return;
    try {
      await ref.read(cartViewModelProvider).loadCart(silent: true);
    } catch (_) {
      // Ignore background cart refresh errors
    }
  }

  Future<void> _openAuctionWonCheckout(
    BuildContext context,
    NotificationItemModel item,
    NotificationViewModel notifVm,
  ) async {
    unawaited(notifVm.markAsRead(item.id));
    await _refreshCartQuietly();
    if (!context.mounted) return;

    final int? targetId = item.targetId;
    final hasValidAuctionId = targetId != null && targetId > 0;
    await context.push(
      AppRoutes.checkout,
      extra: <String, dynamic>{
        'source': hasValidAuctionId ? 'AUCTION' : 'CART',
        if (hasValidAuctionId) 'auctionId': targetId,
      },
    );
  }

  void _handleTileTap(
    BuildContext context,
    NotificationItemModel item,
    NotificationViewModel notifVm,
  ) {
    if (item.isDisputeNotification) {
      notifVm.handleNotificationTap(context, item);
      return;
    }

    if (item.isSellerOrderNotification) {
      notifVm.handleNotificationTap(context, item);
      return;
    }

    if (!_isAuctionWonNotification(item)) {
      if (!item.isOrderType) {
        final auctionId = item.auctionId;
        if (auctionId != null && auctionId > 0) {
          unawaited(notifVm.markAsRead(item.id));
          context.push(AppRoutes.auctionRoomPath(auctionId));
          return;
        }
        if (item.listingType == 'AUCTION') {
          unawaited(notifVm.markAsRead(item.id));
          context.go(AppRoutes.auctions);
          return;
        }
      }
      notifVm.handleNotificationTap(context, item);
      return;
    }

    final resolvedRoute = notifVm.resolveNavigationRoute(item);
    final rawTargetType = item.targetType?.trim().toUpperCase();
    final int? targetId = item.targetId;

    // Never jump straight to VietQR from an auction-won notification;
    // route to the won auction room (whose primary CTA leads to Checkout) or directly to Checkout.
    if (resolvedRoute != null && resolvedRoute.startsWith('/payment-qr')) {
      unawaited(_openAuctionWonCheckout(context, item, notifVm));
      return;
    }

    if (resolvedRoute != null && resolvedRoute.startsWith('/auctions/')) {
      notifVm.handleNotificationTap(context, item);
      return;
    }

    if ((rawTargetType == 'AUCTION' ||
            rawTargetType == 'AUCTION_RESULT' ||
            rawTargetType == 'AUCTION_BID') &&
        targetId != null &&
        targetId > 0) {
      unawaited(notifVm.markAsRead(item.id));
      context.push(AppRoutes.auctionRoomPath(targetId));
      return;
    }

    unawaited(_openAuctionWonCheckout(context, item, notifVm));
  }

  @override
  Widget build(BuildContext context) {
    final notifVm = ref.watch(notificationViewModelProvider);
    final hasUnread = notifVm.unreadCount > 0;

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: IzithriftGlobalAppBar.subPage(
        title: 'Thông Báo',
        activeDestination: IzithriftUpperNavDestination.notifications,
        showNotificationsAction: false,
        showCartAction: false,
        extraActions: [
          TextButton.icon(
            key: const Key('btn_mark_all_notifications_read'),
            onPressed: (hasUnread && !notifVm.isMarkingAllRead)
                ? () => _handleMarkAllAsRead(notifVm)
                : null,
            icon: Icon(
              Icons.done_all_rounded,
              size: 16,
              color: hasUnread ? AppColors.pineDeep : AppColors.textMuted,
            ),
            label: Text(
              'Đánh dấu đã đọc tất cả',
              style: AppTypography.labelStrong.copyWith(
                color: hasUnread ? AppColors.pineDeep : AppColors.textMuted,
                fontSize: 12,
              ),
            ),
            style: TextButton.styleFrom(
              foregroundColor: AppColors.pineDeep,
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
              shape: const StadiumBorder(),
            ),
          ),
        ],
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(50),
          child: _buildFilterTabBar(notifVm),
        ),
      ),
      body: Builder(
        builder: (context) {
          if (notifVm.isLoading && notifVm.notifications.isEmpty) {
            return const Center(
              child: CircularProgressIndicator(color: AppColors.pineDeep),
            );
          }

          if (notifVm.isError && notifVm.notifications.isEmpty) {
            return RetroErrorRetryView(
              errorMessage: notifVm.errorMessage ?? 'Không thể tải thông báo',
              onRetry: () => notifVm.fetchNotifications(),
            );
          }

          final list = notifVm.filteredNotifications;

          if (list.isEmpty) {
            return RefreshIndicator(
              onRefresh: () => notifVm.fetchNotifications(refresh: true),
              color: AppColors.pineDeep,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                children: [
                  SizedBox(height: MediaQuery.of(context).size.height * 0.18),
                  const RetroEmptyStateView(
                    icon: Icons.notifications_none_rounded,
                    title: 'Chưa có thông báo nào',
                    message:
                        'Các cập nhật về đấu giá, đơn hàng, đánh giá shop, khuyến mãi và chương trình izithrift sẽ hiển thị tại đây.',
                  ),
                ],
              ),
            );
          }

          return RefreshIndicator(
            onRefresh: () => notifVm.fetchNotifications(refresh: true),
            color: AppColors.pineDeep,
            child: ListView.separated(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
              itemCount: list.length,
              separatorBuilder: (_, _) => const SizedBox(height: 10),
              itemBuilder: (context, index) =>
                  _buildNotificationTile(context, list[index], notifVm),
            ),
          );
        },
      ),
    );
  }

  Widget _buildFilterTabBar(NotificationViewModel notifVm) {
    return Container(
      height: 50,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
      decoration: const BoxDecoration(
        color: AppColors.canvasParchment,
        border: Border(bottom: BorderSide(color: AppColors.borderWarm)),
      ),
      child: ListView(
        scrollDirection: Axis.horizontal,
        children: NotificationTabFilter.values.map((tab) {
          final isSelected = notifVm.selectedTab == tab;
          return Padding(
            padding: const EdgeInsets.only(right: 8),
            child: ChoiceChip(
              label: Text(
                tab.label,
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: isSelected ? FontWeight.w700 : FontWeight.w500,
                  color: isSelected
                      ? AppColors.creamBadgeBg
                      : AppColors.textCharcoal,
                ),
              ),
              selected: isSelected,
              selectedColor: AppColors.pineDeep,
              backgroundColor: AppColors.surfaceCard,
              shape: StadiumBorder(
                side: BorderSide(
                  color: isSelected ? AppColors.pineDeep : AppColors.borderWarm,
                ),
              ),
              onSelected: (_) => notifVm.selectTab(tab),
            ),
          );
        }).toList(),
      ),
    );
  }

  Widget _buildNotificationTile(
    BuildContext context,
    NotificationItemModel item,
    NotificationViewModel notifVm,
  ) {
    final style = _resolveVisualStyle(item);
    final isAuctionWon = _isAuctionWonNotification(item);
    final hasSentimentStyle = style.isSentimentStyled;
    final isRead = item.isRead;
    final roleKey = item.perspectiveRoleKey;

    final Color cardBgColor = isRead
        ? AppColors.surfaceCard.withValues(alpha: 0.72)
        : (hasSentimentStyle && style.cardUnreadBackgroundColor != null
            ? style.cardUnreadBackgroundColor!
            : style.backgroundColor.withValues(alpha: 0.48));
    final Color cardBorderColor = isRead
        ? (hasSentimentStyle && style.cardBorderColor != null
            ? style.cardBorderColor!.withValues(alpha: 0.65)
            : AppColors.borderWarm.withValues(alpha: 0.75))
        : (hasSentimentStyle && style.cardBorderColor != null
            ? style.cardBorderColor!
            : style.accentColor.withValues(alpha: 0.48));

    return Material(
      color: cardBgColor,
      borderRadius: DesignTokens.borderRadiusLg,
      child: InkWell(
        key: Key('notification_tile_${item.id}'),
        borderRadius: DesignTokens.borderRadiusLg,
        onTap: () => _handleTileTap(context, item, notifVm),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            borderRadius: DesignTokens.borderRadiusLg,
            border: Border.all(
              color: cardBorderColor,
              width: isRead ? 1 : 1.35,
            ),
            boxShadow: isRead ? null : DesignTokens.cardElevation,
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // Category / Sentiment Icon
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(
                  color: hasSentimentStyle
                      ? style.backgroundColor
                      : (isRead
                          ? style.backgroundColor.withValues(alpha: 0.55)
                          : style.backgroundColor),
                  shape: BoxShape.circle,
                  border: Border.all(
                    color: hasSentimentStyle && style.cardBorderColor != null
                        ? style.cardBorderColor!
                        : style.accentColor
                            .withValues(alpha: isRead ? 0.16 : 0.32),
                  ),
                ),
                child: Icon(
                  style.icon,
                  color: hasSentimentStyle
                      ? style.accentColor
                      : (isRead
                          ? style.accentColor.withValues(alpha: 0.58)
                          : style.accentColor),
                  size: 21,
                ),
              ),
              const SizedBox(width: 12),

              // Content
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          child: Wrap(
                            spacing: 5,
                            runSpacing: 4,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            children: [
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 8,
                                  vertical: 2,
                                ),
                                decoration: BoxDecoration(
                                  color: hasSentimentStyle
                                      ? style.backgroundColor
                                      : (isRead
                                          ? style.backgroundColor
                                              .withValues(alpha: 0.5)
                                          : style.backgroundColor),
                                  borderRadius: DesignTokens.borderRadiusFull,
                                  border: Border.all(
                                    color: hasSentimentStyle &&
                                            style.cardBorderColor != null
                                        ? style.cardBorderColor!
                                        : style.accentColor.withValues(
                                            alpha: isRead ? 0.15 : 0.28,
                                          ),
                                  ),
                                ),
                                child: Text(
                                  style.categoryLabel,
                                  style: AppTypography.caption.copyWith(
                                    fontSize: 10,
                                    fontWeight: isRead
                                        ? FontWeight.w600
                                        : FontWeight.w800,
                                    color: hasSentimentStyle
                                        ? style.accentColor
                                        : (isRead
                                            ? style.accentColor
                                                .withValues(alpha: 0.65)
                                            : style.accentColor),
                                  ),
                                ),
                              ),
                              if (roleKey == 'SELLER')
                                RoleBadgePill.seller(
                                  label: 'Bán hàng',
                                  showIcon: true,
                                  isMuted: isRead,
                                )
                              else if (roleKey == 'BUYER')
                                RoleBadgePill.buyer(
                                  label: 'Mua hàng',
                                  showIcon: true,
                                  isMuted: isRead,
                                ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 6),
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              item.formattedTime,
                              style: AppTypography.caption.copyWith(
                                color: AppColors.textMuted
                                    .withValues(alpha: isRead ? 0.72 : 1.0),
                                fontSize: 11,
                              ),
                            ),
                            if (!isRead) ...[
                              const SizedBox(width: 6),
                              Container(
                                width: 8,
                                height: 8,
                                decoration: BoxDecoration(
                                  color: style.accentColor,
                                  shape: BoxShape.circle,
                                ),
                              ),
                            ],
                          ],
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      item.title,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.labelStrong.copyWith(
                        fontSize: 14,
                        fontWeight: isRead ? FontWeight.w600 : FontWeight.w800,
                        color: hasSentimentStyle && style.titleColor != null
                            ? (isRead
                                ? style.titleColor!.withValues(alpha: 0.78)
                                : style.titleColor!)
                            : (isRead
                                ? AppColors.textMuted
                                : AppColors.textCharcoal),
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      item.body,
                      maxLines: 3,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.bodySmall.copyWith(
                        color: isRead
                            ? AppColors.textMuted.withValues(alpha: 0.78)
                            : AppColors.textCharcoal.withValues(alpha: 0.82),
                        height: 1.4,
                      ),
                    ),
                    if (isAuctionWon) ...[
                      const SizedBox(height: 10),
                      SizedBox(
                        height: 36,
                        child: ElevatedButton.icon(
                          key: Key(
                            'btn_notification_auction_won_checkout_${item.id}',
                          ),
                          onPressed: () =>
                              _openAuctionWonCheckout(context, item, notifVm),
                          icon: const Icon(
                            Icons.shopping_cart_checkout_rounded,
                            size: 16,
                          ),
                          label: const Text(
                            'Xác nhận để thanh toán',
                            style: TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                          style: ElevatedButton.styleFrom(
                            backgroundColor: AppColors.ctaTerracotta,
                            foregroundColor: Colors.white,
                            padding: const EdgeInsets.symmetric(
                              horizontal: 14,
                              vertical: 0,
                            ),
                            shape: const StadiumBorder(),
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
