import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/services/secure_token_storage.dart';
import '../../../core/state/base_view_model.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../../orders/screens/seller_orders_screen.dart';
import '../models/notification_item_model.dart';
import '../repositories/communication_engagement_repository.dart';

/// Supported Notification Filter Tabs (M-NT-01)
enum NotificationTabFilter {
  all,
  auction,
  order,
  shopPromo,
  system,
}

extension NotificationTabFilterExtension on NotificationTabFilter {
  String get label {
    switch (this) {
      case NotificationTabFilter.all:
        return 'Tất cả';
      case NotificationTabFilter.auction:
        return 'Đấu giá';
      case NotificationTabFilter.order:
        return 'Đơn hàng & Đánh giá';
      case NotificationTabFilter.shopPromo:
        return 'Khuyến mãi Shop';
      case NotificationTabFilter.system:
        return 'Chương trình izithrift';
    }
  }

  String? get categoryQueryParam {
    switch (this) {
      case NotificationTabFilter.all:
        return null;
      case NotificationTabFilter.auction:
        return 'AUCTION';
      case NotificationTabFilter.order:
        return 'ORDER';
      case NotificationTabFilter.shopPromo:
        return 'SHOP_PROMO';
      case NotificationTabFilter.system:
        return 'SYSTEM';
    }
  }
}

/// ViewModel for In-App Notification Center (M-NT-01)
class NotificationViewModel extends BaseViewModel<List<NotificationItemModel>> {
  final CommunicationEngagementRepository repository;
  final SecureTokenStorage tokenStorage;

  final List<NotificationItemModel> _notifications = [];
  int _unreadCount = 0;
  bool _isMarkingAllRead = false;
  bool _isDisposed = false;
  NotificationTabFilter _selectedTab = NotificationTabFilter.all;

  NotificationViewModel({
    required this.repository,
    required this.tokenStorage,
  });

  Future<bool> _hasValidAuthToken() async {
    final token =
        (tokenStorage.cachedAccessToken ?? await tokenStorage.getAccessToken())
            ?.trim();
    return token != null && token.isNotEmpty;
  }

  List<NotificationItemModel> get notifications =>
      List.unmodifiable(_notifications);
  int get unreadCount => _unreadCount;
  bool get isMarkingAllRead => _isMarkingAllRead;
  NotificationTabFilter get selectedTab => _selectedTab;

  /// Filtered items based on active tab
  List<NotificationItemModel> get filteredNotifications {
    if (_selectedTab == NotificationTabFilter.all) {
      return List.unmodifiable(_notifications);
    }
    return _notifications.where((n) {
      switch (_selectedTab) {
        case NotificationTabFilter.order:
          return n.isOrderType;
        case NotificationTabFilter.auction:
          return n.isAuctionType;
        case NotificationTabFilter.shopPromo:
          return n.isShopPromoType;
        case NotificationTabFilter.system:
          return n.isSystemType;
        case NotificationTabFilter.all:
          return true;
      }
    }).toList();
  }

  /// Changes the active filter tab and refreshes or filters notifications
  void selectTab(NotificationTabFilter tab) {
    if (_selectedTab == tab) return;
    _selectedTab = tab;
    notifyListeners();
  }

  /// Silently fetches notifications to keep the global AppBar unread badge synchronized.
  Future<void> refreshUnreadCount() async {
    if (_isDisposed) return;
    if (!await _hasValidAuthToken()) {
      _unreadCount = 0;
      _notifications.clear();
      return;
    }

    try {
      final res = await repository.fetchNotifications(perPage: 20);
      if (_isDisposed) return;
      final items = res['items'] as List<NotificationItemModel>;
      _unreadCount = res['unread_count'] as int? ?? 0;
      _notifications
        ..clear()
        ..addAll(items);
      setSuccess(List.unmodifiable(_notifications));
    } catch (_) {
      // Silently ignore background badge refresh errors
    }
  }

  /// Fetches notifications from backend
  Future<void> fetchNotifications({bool refresh = false}) async {
    if (_isDisposed) return;
    if (!await _hasValidAuthToken()) {
      _unreadCount = 0;
      _notifications.clear();
      setSuccess(const []);
      return;
    }

    if (!refresh || _notifications.isEmpty) {
      setLoading();
    }
    try {
      final res = await repository.fetchNotifications(perPage: 30);
      if (_isDisposed) return;
      final items = res['items'] as List<NotificationItemModel>;
      _unreadCount = res['unread_count'] as int? ?? 0;

      _notifications
        ..clear()
        ..addAll(items);
      setSuccess(List.unmodifiable(_notifications));
    } catch (e) {
      if (_isDisposed) return;
      setError(e.toString());
    }
  }

  /// Marks a single notification as read via POST /api/v1/notifications/{id}/read
  /// and decrements the unread badge counter.
  Future<void> markAsRead(int notificationId) async {
    final index = _notifications.indexWhere((n) => n.id == notificationId);
    final wasUnread = index != -1 && !_notifications[index].isRead;

    if (wasUnread) {
      _notifications[index] = _notifications[index].copyWith(
        isRead: true,
        readAt: DateTime.now(),
      );
      if (_unreadCount > 0) _unreadCount--;
      notifyListeners();
    }

    if (wasUnread || index == -1) {
      try {
        await repository.markNotificationAsRead(notificationId);
      } catch (_) {
        // Optimistic update; silently ignore network failure
      }
    }
  }

  /// Marks all notifications as read via POST /api/v1/notifications/read-all
  Future<bool> markAllAsRead() async {
    if (_isMarkingAllRead) return false;
    _isMarkingAllRead = true;
    final now = DateTime.now();
    for (int i = 0; i < _notifications.length; i++) {
      if (!_notifications[i].isRead) {
        _notifications[i] = _notifications[i].copyWith(
          isRead: true,
          readAt: now,
        );
      }
    }
    _unreadCount = 0;
    notifyListeners();

    try {
      await repository.markAllNotificationsAsRead();
      return true;
    } catch (_) {
      // Optimistic update; keep UI responsive
      return false;
    } finally {
      _isMarkingAllRead = false;
      if (!_isDisposed) {
        notifyListeners();
      }
    }
  }

  /// Resolves the target GoRouter path for a notification based on
  /// `deepLinkRoute` or `target_type` / `target_id`.
  String? resolveNavigationRoute(NotificationItemModel notification) {
    if (notification.isSellerOrderNotification) {
      final tab = Uri.encodeQueryComponent(notification.sellerOrdersTargetTab);
      return '${AppRoutes.sellerOrders}?tab=$tab';
    }

    final deepLink = notification.deepLinkRoute?.trim();
    if (deepLink != null && deepLink.startsWith('/')) {
      return deepLink;
    }

    final rawTargetType = notification.targetType?.trim().toUpperCase();
    final targetId = notification.targetId;
    final rawType = notification.type.toUpperCase();

    if (rawTargetType != null) {
      switch (rawTargetType) {
        case 'AUCTION':
        case 'AUCTION_BID':
        case 'AUCTION_RESULT':
        case 'BID':
          return (targetId != null && targetId > 0)
              ? AppRoutes.auctionRoomPath(targetId)
              : AppRoutes.auctions;

        case 'ORDER_REVIEW':
        case 'REVIEW':
          return (targetId != null && targetId > 0)
              ? AppRoutes.orderReviewPath(targetId)
              : AppRoutes.myOrders;

        case 'SELLER_REVIEW':
        case 'SHOP_REVIEW':
          return (targetId != null && targetId > 0)
              ? AppRoutes.sellerReviewsPath(targetId)
              : AppRoutes.myOrders;

        case 'ORDER':
        case 'DELIVERY':
        case 'SHIPMENT':
        case 'PAYMENT':
          if (targetId != null && targetId > 0) {
            if (notification.isReviewType) {
              return AppRoutes.orderReviewPath(targetId);
            }
            if (rawType.contains('SELLER_ORDER')) {
              return AppRoutes.sellerOrderDetailPath(targetId);
            }
            return AppRoutes.orderDetailPath(targetId);
          }
          return AppRoutes.myOrders;

        case 'DISPUTE':
          return (targetId != null && targetId > 0)
              ? AppRoutes.disputeDetailPath(targetId)
              : AppRoutes.myOrders;

        case 'PRODUCT':
          return (targetId != null && targetId > 0)
              ? AppRoutes.productDetailPath(targetId)
              : AppRoutes.discover;

        case 'SELLER':
        case 'SHOP':
        case 'STORE':
        case 'SHOP_PROMO':
          return (targetId != null && targetId > 0)
              ? AppRoutes.sellerStorefrontPath(targetId)
              : AppRoutes.featuredSellers;

        case 'CONVERSATION':
        case 'CHAT':
        case 'MESSAGE':
          return (targetId != null && targetId > 0)
              ? AppRoutes.chatRoomPath(targetId)
              : AppRoutes.messages;

        case 'CAMPAIGN':
        case 'PLATFORM':
        case 'PROMOTION':
        case 'BANNER':
        case 'SYSTEM':
          return AppRoutes.discover;

        default:
          break;
      }
    }

    if (notification.isAuctionType) return AppRoutes.auctions;
    if (notification.isOrderType) return AppRoutes.myOrders;
    if (notification.isShopPromoType) return AppRoutes.featuredSellers;
    return AppRoutes.discover;
  }

  /// Handles tap on a notification: calls POST /api/v1/notifications/{id}/read
  /// and navigates to the resolved target screen.
  void handleNotificationTap(
    BuildContext context,
    NotificationItemModel notification,
  ) {
    markAsRead(notification.id);

    // Seller order notifications always open SellerOrdersScreen on the right status tab
    // and scroll/highlight the matching order instead of opening buyer order detail.
    if (notification.isSellerOrderNotification) {
      Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => SellerOrdersScreen(
            initialTab: notification.sellerOrdersTargetTab,
            highlightOrderId: notification.orderId,
          ),
        ),
      );
      return;
    }

    final targetRoute = resolveNavigationRoute(notification);
    if (targetRoute == null || targetRoute.isEmpty) return;

    if (targetRoute == AppRoutes.auctions ||
        targetRoute == AppRoutes.messages ||
        targetRoute == AppRoutes.home) {
      context.go(targetRoute);
    } else {
      context.push(targetRoute);
    }
  }

  @override
  void dispose() {
    _isDisposed = true;
    super.dispose();
  }
}

/// Persistent Riverpod provider for NotificationViewModel so the global AppBar
/// bell icon always displays live `unread_count` while authenticated.
final notificationViewModelProvider =
    ChangeNotifierProvider<NotificationViewModel>((ref) {
      final repo = ref.watch(communicationEngagementRepositoryProvider);
      final tokenStorage = ref.watch(secureTokenStorageProvider);
      final isAuthenticated = ref.watch(
        authViewModelProvider.select((vm) => vm.isAuthenticated),
      );
      final vm = NotificationViewModel(
        repository: repo,
        tokenStorage: tokenStorage,
      );
      final hasCachedToken =
          (tokenStorage.cachedAccessToken?.trim().isNotEmpty ?? false);
      if (isAuthenticated && hasCachedToken) {
        Future.microtask(() => vm.refreshUnreadCount());
      }
      return vm;
    });
