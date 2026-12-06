import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/condition_badge.dart';
import '../../../core/widgets/izithrift_global_app_bar.dart';
import '../../../core/widgets/retro_design_primitives.dart';
import '../../../core/widgets/retro_product_image.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../models/cart_item_model.dart';
import '../models/cart_model.dart';
import '../models/cart_seller_group_model.dart';
import '../viewmodels/cart_view_model.dart';

/// M-CR-01: Grouped Shopping Cart Screen.
class ShoppingCartScreen extends ConsumerStatefulWidget {
  const ShoppingCartScreen({super.key});

  @override
  ConsumerState<ShoppingCartScreen> createState() => _ShoppingCartScreenState();
}

class _ShoppingCartScreenState extends ConsumerState<ShoppingCartScreen> {
  Timer? _auctionCountdownTimer;

  @override
  void initState() {
    super.initState();

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).hideCurrentSnackBar();
      ref.read(cartViewModelProvider).loadCart();
    });
  }

  @override
  void dispose() {
    _auctionCountdownTimer?.cancel();
    _auctionCountdownTimer = null;
    super.dispose();
  }

  void _syncAuctionCountdownTimer(CartModel? cart) {
    final bool hasExpiredAuctionItems =
        cart?.sellerGroups.any(
          (g) => g.items.any(
            (i) => i.isAuctionItem && i.isPaymentDeadlineExpired,
          ),
        ) ??
        false;

    if (hasExpiredAuctionItems) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        ref.read(cartViewModelProvider).pruneExpiredAuctionItems();
      });
    }

    final bool hasActiveAuctionItems =
        cart?.sellerGroups.any(
          (g) => g.items.any(
            (i) =>
                i.isAuctionItem &&
                (i.computeRemainingPaymentSeconds() ?? 0) > 0,
          ),
        ) ??
        false;

    if (hasActiveAuctionItems) {
      _auctionCountdownTimer ??= Timer.periodic(
        const Duration(seconds: 1),
        (_) {
          if (!mounted) {
            _auctionCountdownTimer?.cancel();
            _auctionCountdownTimer = null;
            return;
          }
          final pruned =
              ref.read(cartViewModelProvider).pruneExpiredAuctionItems();
          if (!pruned && mounted) {
            setState(() {});
          }
        },
      );
    } else {
      _auctionCountdownTimer?.cancel();
      _auctionCountdownTimer = null;
    }
  }

  String _formatAuctionCountdown(int totalSeconds) {
    final safe = totalSeconds < 0 ? 0 : totalSeconds;
    final hours = (safe ~/ 3600).toString().padLeft(2, '0');
    final minutes = ((safe % 3600) ~/ 60).toString().padLeft(2, '0');
    final seconds = (safe % 60).toString().padLeft(2, '0');
    return '$hours:$minutes:$seconds';
  }

  void _openCartItemDetail(CartItemModel item) {
    if (!mounted) return;
    if (item.isAuctionItem && item.auctionId != null && item.auctionId! > 0) {
      context.push(AppRoutes.auctionRoomPath(item.auctionId!));
    } else if (item.productId > 0) {
      context.push(AppRoutes.productDetailPath(item.productId));
    }
  }

  Future<void> _openAuctionItemCheckout(CartItemModel item) async {
    if (!mounted) return;
    final hasAuctionId = item.auctionId != null && item.auctionId! > 0;
    final result = await context.push(
      AppRoutes.checkout,
      extra: <String, dynamic>{
        'source': hasAuctionId ? 'AUCTION' : 'CART',
        'productId': item.productId,
        'quantity': 1,
        if (hasAuctionId) 'auctionId': item.auctionId,
      },
    );
    if (mounted && result != 'OUT_OF_STOCK_REFRESHED') {
      unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(cartViewModelProvider);
    _syncAuctionCountdownTimer(vm.state.data);

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: IzithriftGlobalAppBar.subPage(
        activeDestination: IzithriftUpperNavDestination.cart,
        showNotificationsAction: false,
        showCartAction: true,
        titleWidget: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              'Giỏ hàng',
              style: AppTypography.headingSmall.copyWith(
                fontSize: 17,
                color: AppColors.pineDeep,
                fontWeight: FontWeight.w700,
              ),
            ),
            const SizedBox(width: 8),
            vm.state.maybeWhen(
              success: (cart) => cart.isEmpty
                  ? const SizedBox.shrink()
                  : _buildCartCountBadge(cart),
              orElse: () => const SizedBox.shrink(),
            ),
          ],
        ),
        extraActions: [
          RetroHeaderIconButton(
            tooltip: 'Làm mới giỏ hàng',
            icon: Icons.refresh_rounded,
            onPressed: () {
              ref.read(cartViewModelProvider).loadCart();
            },
          ),
        ],
      ),
      bottomNavigationBar: vm.state.maybeWhen(
        success: (cart) => !cart.isEmpty ? _buildBottomBar(cart, vm) : null,
        orElse: () => null,
      ),
      body: SafeArea(
        child: RefreshIndicator(
          color: AppColors.ctaTerracotta,
          onRefresh: () =>
              ref.read(cartViewModelProvider).loadCart(silent: true),
          child: vm.state.when(
            initial: () => _buildLoading(),
            loading: () => _buildLoading(),
            error: (msg, err) => RetroErrorRetryView(
              errorMessage: msg,
              onRetry: () => ref.read(cartViewModelProvider).loadCart(),
            ),
            empty: (msg) => RetroEmptyStateView(
              title: 'Giỏ hàng đang trống',
              message:
                  msg ??
                  'Những món đồ vintage bạn yêu thích '
                      'sẽ xuất hiện ở đây.',
              icon: Icons.shopping_bag_outlined,
              actionLabel: 'Khám phá ngay',
              onAction: () => context.go(AppRoutes.home),
            ),
            success: (cart) => _buildCartContent(cart, vm),
          ),
        ),
      ),
    );
  }

  Widget _buildCartCountBadge(CartModel cart) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
      decoration: BoxDecoration(
        color: AppColors.creamBadgeBg,
        borderRadius: DesignTokens.borderRadiusFull,
        border: Border.all(color: AppColors.creamBadgeBorder),
      ),
      child: Text(
        '${cart.sellerGroups.fold<int>(0, (total, group) => total + group.items.length)}',
        style: AppTypography.caption.copyWith(
          color: AppColors.creamBadgeText,
          fontSize: 12,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
  }

  Widget _buildLoading() {
    return const Center(
      child: CircularProgressIndicator(color: AppColors.ctaTerracotta),
    );
  }

  Widget _buildCartContent(CartModel cart, CartViewModel vm) {
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(
        DesignTokens.spaceMd,
        DesignTokens.spaceSm,
        DesignTokens.spaceMd,
        28,
      ),
      children: [
        _buildCartHero(cart, vm),
        if (vm.selectionErrorMessage != null) ...[
          const SizedBox(height: DesignTokens.spaceSm),
          _buildSelectionErrorBanner(vm),
        ],
        const SizedBox(height: DesignTokens.spaceLg),
        _buildSectionHeading(cart),
        const SizedBox(height: DesignTokens.spaceSm),
        ...cart.sellerGroups.map(
          (group) => Padding(
            padding: const EdgeInsets.only(bottom: DesignTokens.spaceMd),
            child: _buildSellerGroupCard(group, vm),
          ),
        ),
        _buildShoppingTip(),
      ],
    );
  }

  Widget _buildSectionHeading(CartModel cart) {
    return Row(
      children: [
        const Icon(
          Icons.shopping_bag_outlined,
          size: 18,
          color: AppColors.pineDeep,
        ),
        const SizedBox(width: 7),
        Expanded(
          child: Text(
            'Món đồ đã chọn',
            style: AppTypography.headingSmall.copyWith(
              color: AppColors.pineDeep,
              fontSize: 16,
            ),
          ),
        ),
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
          decoration: BoxDecoration(
            color: AppColors.creamBadgeSoft,
            borderRadius: DesignTokens.borderRadiusFull,
            border: Border.all(color: AppColors.creamBadgeBorder),
          ),
          child: Text(
            '${cart.sellerGroups.length} cửa hàng',
            style: AppTypography.caption.copyWith(
              color: AppColors.creamBadgeText,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildCartHero(CartModel cart, CartViewModel vm) {
    final selectedCount = cart.computedSelectedCount;
    final totalItems = cart.sellerGroups.fold<int>(
      0,
      (total, group) => total + group.items.length,
    );
    final syncing = vm.isSyncingSelection;

    return RetroPineSpotlightContainer(
      padding: const EdgeInsets.all(18),
      child: Stack(
        children: [
          Positioned(
            right: -10,
            top: -14,
            child: Icon(
              Icons.shopping_bag_rounded,
              size: 98,
              color: Colors.white.withValues(alpha: 0.06),
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(
                      color: AppColors.creamBadgeBg.withValues(alpha: 0.16),
                      shape: BoxShape.circle,
                      border: Border.all(
                        color: AppColors.creamBadgeBg.withValues(alpha: 0.3),
                      ),
                    ),
                    child: const Icon(
                      Icons.shopping_bag_outlined,
                      color: AppColors.creamBadgeBg,
                      size: 21,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      'Túi đồ vintage của bạn',
                      style: AppTypography.headingSmall.copyWith(
                        color: AppColors.textLight,
                        fontSize: 17,
                      ),
                    ),
                  ),
                  const Icon(
                    Icons.auto_awesome_rounded,
                    color: AppColors.starGold,
                    size: 19,
                  ),
                ],
              ),
              const SizedBox(height: 14),
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '$selectedCount/$totalItems sản phẩm',
                          style: AppTypography.headingLarge.copyWith(
                            color: Colors.white,
                            fontSize: 22,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          syncing
                              ? 'Đang cập nhật lựa chọn...'
                              : selectedCount > 0
                                  ? 'Sẵn sàng cho chuyến săn đồ tiếp theo'
                                  : 'Chọn món đồ bạn muốn sở hữu',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.creamBadgeBg,
                            fontSize: 11.5,
                          ),
                        ),
                      ],
                    ),
                  ),
                  if (syncing)
                    const Padding(
                      padding: EdgeInsets.only(bottom: 4),
                      child: SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: AppColors.creamBadgeBg,
                        ),
                      ),
                    )
                  else
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 5,
                      ),
                      decoration: BoxDecoration(
                        color: AppColors.creamBadgeBg,
                        borderRadius: DesignTokens.borderRadiusFull,
                      ),
                      child: const Text(
                        'PRE-LOVED',
                        style: TextStyle(
                          color: AppColors.creamBadgeText,
                          fontSize: 9.5,
                          fontWeight: FontWeight.w900,
                          letterSpacing: 1.0,
                        ),
                      ),
                    ),
                ],
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildSelectionErrorBanner(CartViewModel vm) {
    return Container(
      key: const Key('cart_selection_error_banner'),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.priceCrimsonSoft,
        borderRadius: DesignTokens.borderRadiusMd,
        border: Border.all(color: AppColors.priceCrimsonBorder),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(
            Icons.sync_problem_rounded,
            color: AppColors.priceCrimson,
            size: 19,
          ),
          const SizedBox(width: 9),
          Expanded(
            child: Text(
              vm.selectionErrorMessage!,
              style: const TextStyle(
                color: AppColors.priceCrimson,
                fontSize: 12,
                height: 1.4,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          IconButton(
            padding: EdgeInsets.zero,
            constraints: const BoxConstraints(minWidth: 28, minHeight: 28),
            icon: const Icon(
              Icons.close_rounded,
              color: AppColors.priceCrimson,
              size: 17,
            ),
            onPressed: () => vm.clearSelectionError(),
          ),
        ],
      ),
    );
  }

  Widget _buildSellerGroupCard(CartSellerGroupModel group, CartViewModel vm) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: group.isAllSelected
              ? AppColors.pineDeep.withValues(alpha: 0.45)
              : AppColors.borderWarm,
        ),
        boxShadow: DesignTokens.cardElevation,
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        children: [
          _buildSellerHeader(group, vm),
          ...group.items.asMap().entries.map((entry) {
            final index = entry.key;
            final item = entry.value;

            return Column(
              children: [
                if (index > 0)
                  const Divider(
                    height: 1,
                    indent: 14,
                    endIndent: 14,
                    color: AppColors.borderSubtle,
                  ),
                _buildCartItemTile(item, vm),
              ],
            );
          }),
        ],
      ),
    );
  }

  Widget _buildSellerHeader(CartSellerGroupModel group, CartViewModel vm) {
    return Container(
      padding: const EdgeInsets.fromLTRB(6, 8, 12, 8),
      decoration: const BoxDecoration(
        color: AppColors.surfaceSection,
        border: Border(bottom: BorderSide(color: AppColors.borderSubtle)),
      ),
      child: Row(
        children: [
          Checkbox(
            key: Key('checkbox_seller_${group.sellerId}'),
            value: group.isAllSelected,
            activeColor: AppColors.pineDeep,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(5),
            ),
            onChanged: group.hasAvailableItems
                ? (_) => vm.toggleSellerGroupSelection(group.sellerId)
                : null,
          ),
          Expanded(
            child: InkWell(
              onTap: () =>
                  context.push(AppRoutes.sellerStorefrontPath(group.sellerId)),
              borderRadius: BorderRadius.circular(10),
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 2),
                child: Row(
                  children: [
                    Container(
                      width: 34,
                      height: 34,
                      decoration: BoxDecoration(
                        gradient: const RadialGradient(
                          colors: [
                            AppColors.categoryCircleStart,
                            AppColors.categoryCircleEnd,
                          ],
                        ),
                        shape: BoxShape.circle,
                        border: Border.all(color: AppColors.creamBadgeBorder),
                      ),
                      child: const Icon(
                        Icons.storefront_rounded,
                        size: 17,
                        color: AppColors.pineDeep,
                      ),
                    ),
                    const SizedBox(width: 9),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            group.shopName,
                            style: AppTypography.bodyMedium.copyWith(
                              fontWeight: FontWeight.w800,
                              color: AppColors.pineDeep,
                            ),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                          Text(
                            '${group.items.length} món đồ',
                            style: AppTypography.caption.copyWith(
                              color: AppColors.textMuted,
                              fontSize: 10.5,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const Icon(
                      Icons.chevron_right_rounded,
                      color: AppColors.textMuted,
                      size: 20,
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildCartItemTile(CartItemModel item, CartViewModel vm) {
    final bool isSoldOut = item.isSoldOut;

    return Container(
      key: Key('cart_item_tile_${item.id}'),
      color: isSoldOut
          ? AppColors.surfaceWarm.withValues(alpha: 0.45)
          : Colors.transparent,
      padding: const EdgeInsets.fromLTRB(6, 12, 12, 12),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Checkbox(
            key: Key('checkbox_item_${item.id}'),
            value: item.effectiveIsSelected,
            activeColor: AppColors.pineDeep,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(5),
            ),
            onChanged: isSoldOut
                ? null
                : (_) => vm.toggleItemSelection(item.id),
          ),
          Expanded(
            child: Material(
              color: Colors.transparent,
              child: InkWell(
                key: Key('cart_item_detail_tap_${item.id}'),
                borderRadius: BorderRadius.circular(10),
                onTap: () => _openCartItemDetail(item),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    _buildProductImage(item),
                    const SizedBox(width: 11),
                    Expanded(child: _buildProductInformation(item, vm)),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildProductImage(CartItemModel item) {
    final bool isSoldOut = item.isSoldOut;
    final BorderRadius imageRadius = BorderRadius.circular(10);

    return SizedBox(
      width: 96,
      height: 96,
      child: Stack(
        children: [
          Opacity(
            opacity: isSoldOut ? 0.55 : 1.0,
            child: ClipRRect(
              borderRadius: imageRadius,
              child: Container(
                width: 96,
                height: 96,
                color: AppColors.surfaceWarm,
                child: RetroProductImage(
                  imageUrl: item.primaryImageUrl,
                  title: item.title,
                  productId: item.productId,
                  width: 96,
                  height: 96,
                  fit: BoxFit.cover,
                  useStaticPlaceholder: true,
                ),
              ),
            ),
          ),
          if (isSoldOut)
            Positioned.fill(
              child: Container(
                decoration: BoxDecoration(
                  color: AppColors.darkFrostOverlay,
                  borderRadius: imageRadius,
                ),
                alignment: Alignment.center,
                padding: const EdgeInsets.symmetric(horizontal: 6),
                child: Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 7,
                    vertical: 4,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.priceCrimson,
                    borderRadius: DesignTokens.borderRadiusFull,
                  ),
                  child: const Text(
                    'Đã bán hết',
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      color: Colors.white,
                      fontSize: 10,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _buildProductInformation(CartItemModel item, CartViewModel vm) {
    final bool isSoldOut = item.isSoldOut;
    final bool isAuctionItem = item.isAuctionItem;
    final bool showDeleteButton = item.canDelete && !isAuctionItem;
    final int? remainingPaymentSec = isAuctionItem
        ? item.computeRemainingPaymentSeconds()
        : null;
    final bool isAuctionExpired =
        isAuctionItem && (remainingPaymentSec != null && remainingPaymentSec <= 0);
    final bool isAuctionUrgent =
        isAuctionItem &&
        remainingPaymentSec != null &&
        remainingPaymentSec > 0 &&
        remainingPaymentSec <= 1800;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(
              child: Opacity(
                opacity: isSoldOut ? 0.55 : 1.0,
                child: Text(
                  item.title,
                  style: AppTypography.bodySmall.copyWith(
                    fontWeight: FontWeight.w700,
                    color: isSoldOut
                        ? AppColors.textMuted
                        : AppColors.textCharcoal,
                    height: 1.35,
                  ),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            ),
            if (showDeleteButton)
              InkWell(
                key: Key('btn_delete_item_${item.id}'),
                borderRadius: BorderRadius.circular(8),
                onTap: () => _confirmRemoveItem(item, vm),
                child: const Padding(
                  padding: EdgeInsets.all(5),
                  child: Icon(
                    Icons.delete_outline_rounded,
                    size: 19,
                    color: AppColors.textMuted,
                  ),
                ),
              ),
          ],
        ),
        const SizedBox(height: 6),
        Wrap(
          spacing: 6,
          runSpacing: 5,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            if (isAuctionItem)
              Container(
                key: Key('badge_auction_won_item_${item.auctionId ?? item.id}'),
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: AppColors.pineDeep,
                  borderRadius: DesignTokens.borderRadiusFull,
                  border: Border.all(color: AppColors.starGold, width: 0.9),
                ),
                child: const Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(
                      Icons.emoji_events_rounded,
                      size: 12,
                      color: AppColors.starGold,
                    ),
                    SizedBox(width: 4),
                    Text(
                      'Thắng đấu giá',
                      style: TextStyle(
                        color: AppColors.starGold,
                        fontSize: 10.5,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
              )
            else
              Container(
                key: Key('badge_buy_now_item_${item.id}'),
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: const Color(0xFFE6F7F1),
                  borderRadius: DesignTokens.borderRadiusFull,
                  border: Border.all(
                    color: const Color(0xFF148F68).withValues(alpha: 0.25),
                    width: 0.8,
                  ),
                ),
                child: const Text(
                  'Mua ngay',
                  style: TextStyle(
                    color: Color(0xFF148F68),
                    fontSize: 10.5,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
            Opacity(
              opacity: isSoldOut ? 0.55 : 1.0,
              child: ConditionBadge(condition: item.condition, isCompact: true),
            ),
            if (isSoldOut && !isAuctionItem)
              Container(
                key: Key('badge_sold_out_item_${item.id}'),
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: AppColors.priceCrimsonSoft,
                  borderRadius: DesignTokens.borderRadiusFull,
                  border: Border.all(color: AppColors.priceCrimsonBorder),
                ),
                child: const Text(
                  'Đã bán hết',
                  style: TextStyle(
                    color: AppColors.priceCrimson,
                    fontSize: 10.5,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
          ],
        ),
        if (isAuctionItem && remainingPaymentSec != null) ...[
          const SizedBox(height: 6),
          Container(
            key: Key('auction_deadline_timer_${item.auctionId ?? item.id}'),
            padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
            decoration: BoxDecoration(
              color: (isAuctionExpired || isAuctionUrgent)
                  ? AppColors.priceCrimsonSoft
                  : AppColors.creamBadgeSoft,
              borderRadius: DesignTokens.borderRadiusFull,
              border: Border.all(
                color: (isAuctionExpired || isAuctionUrgent)
                    ? AppColors.priceCrimsonBorder
                    : AppColors.creamBadgeBorder,
              ),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  isAuctionExpired
                      ? Icons.timer_off_outlined
                      : Icons.timer_outlined,
                  size: 13.5,
                  color: (isAuctionExpired || isAuctionUrgent)
                      ? AppColors.priceCrimson
                      : AppColors.pineDeep,
                ),
                const SizedBox(width: 5),
                Flexible(
                  child: Text(
                    isAuctionExpired
                        ? 'Đã hết hạn thanh toán 12 giờ'
                        : 'Còn lại: ${_formatAuctionCountdown(remainingPaymentSec)} (Hạn 12 giờ)',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppTypography.caption.copyWith(
                      fontSize: 11,
                      fontWeight: FontWeight.w800,
                      color: (isAuctionExpired || isAuctionUrgent)
                          ? AppColors.priceCrimson
                          : AppColors.pineDeep,
                      fontFeatures: const [FontFeature.tabularFigures()],
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
        const SizedBox(height: 7),
        Opacity(
          opacity: isSoldOut ? 0.55 : 1.0,
          child: Text(
            VndFormatter.format(item.unitPrice),
            style: AppTypography.priceSmall.copyWith(
              color: isSoldOut ? AppColors.textMuted : AppColors.priceCrimson,
              fontSize: 15.5,
              decoration: isSoldOut ? TextDecoration.lineThrough : null,
            ),
          ),
        ),
        const SizedBox(height: 8),
        if (isAuctionItem)
          Row(
            children: [
              Container(
                key: Key('locked_qty_auction_${item.auctionId ?? item.id}'),
                padding: const EdgeInsets.symmetric(
                  horizontal: 10,
                  vertical: 5,
                ),
                decoration: BoxDecoration(
                  color: AppColors.surfaceSection,
                  borderRadius: DesignTokens.borderRadiusFull,
                  border: Border.all(color: AppColors.borderWarm),
                ),
                child: const Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(
                      Icons.lock_outline_rounded,
                      size: 13,
                      color: AppColors.textMuted,
                    ),
                    SizedBox(width: 4),
                    Text(
                      'Số lượng: 1',
                      style: TextStyle(
                        fontSize: 11.5,
                        fontWeight: FontWeight.w700,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          )
        else
          Row(
            children: [
              Opacity(
                opacity: isSoldOut ? 0.45 : 1.0,
                child: _buildQuantityStepper(item, vm),
              ),
              const Spacer(),
              Flexible(
                child: Text(
                  isSoldOut
                      ? 'Không thể chọn mua'
                      : 'Kho: ${item.availableQuantity}',
                  textAlign: TextAlign.end,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppTypography.caption.copyWith(
                    fontSize: 10.5,
                    color: isSoldOut
                        ? AppColors.priceCrimson
                        : AppColors.textMuted,
                    fontWeight: isSoldOut ? FontWeight.w700 : FontWeight.w500,
                  ),
                ),
              ),
            ],
          ),
      ],
    );
  }

  Widget _buildQuantityStepper(CartItemModel item, CartViewModel vm) {
    final bool isSoldOut = item.isSoldOut;
    final canDecrement = !isSoldOut;
    final canIncrement =
        !isSoldOut && item.quantity < item.availableQuantity;

    return Container(
      decoration: BoxDecoration(
        color: AppColors.creamBadgeSoft,
        borderRadius: DesignTokens.borderRadiusFull,
        border: Border.all(color: AppColors.creamBadgeBorder),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          InkWell(
            key: Key('btn_qty_minus_${item.id}'),
            borderRadius: DesignTokens.borderRadiusFull,
            onTap: canDecrement
                ? () {
                    if (item.quantity == 1) {
                      _confirmRemoveItem(item, vm);
                    } else {
                      vm.updateQuantity(item.id, item.quantity - 1);
                    }
                  }
                : null,
            child: SizedBox(
              width: 32,
              height: 32,
              child: Icon(
                Icons.remove_rounded,
                size: 15,
                color: canDecrement
                    ? AppColors.pineDeep
                    : AppColors.textMuted.withValues(alpha: 0.35),
              ),
            ),
          ),
          Container(
            constraints: const BoxConstraints(minWidth: 30),
            alignment: Alignment.center,
            padding: const EdgeInsets.symmetric(vertical: 4),
            color: AppColors.surfaceCard,
            child: Text(
              '${item.quantity}',
              style: const TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w800,
                color: AppColors.textCharcoal,
              ),
            ),
          ),
          InkWell(
            key: Key('btn_qty_plus_${item.id}'),
            borderRadius: DesignTokens.borderRadiusFull,
            onTap: canIncrement
                ? () => vm.updateQuantity(item.id, item.quantity + 1)
                : null,
            child: SizedBox(
              width: 32,
              height: 32,
              child: Icon(
                Icons.add_rounded,
                size: 15,
                color: canIncrement
                    ? AppColors.pineDeep
                    : AppColors.textMuted.withValues(alpha: 0.35),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildShoppingTip() {
    return const Padding(
      padding: EdgeInsets.fromLTRB(20, 16, 20, 32),
      child: Text(
        'Mỗi món đồ secondhand là một câu chuyện được viết tiếp — cảm ơn bạn đã tin dùng izithrift.',
        textAlign: TextAlign.center,
        style: TextStyle(
          fontFamily: 'Georgia',
          fontStyle: FontStyle.italic,
          fontSize: 14.5,
          height: 1.4,
          fontWeight: FontWeight.w600,
          color: Color(0xFF9A3412),
        ),
      ),
    );
  }

  void _confirmRemoveItem(CartItemModel item, CartViewModel vm) {
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
        ),
        title: Text(
          'Xóa sản phẩm?',
          style: AppTypography.headingSmall.copyWith(color: AppColors.pineDeep),
        ),
        content: Text('Bạn muốn bỏ "${item.title}" khỏi giỏ hàng?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('Giữ lại'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.priceCrimson,
              foregroundColor: Colors.white,
            ),
            onPressed: () {
              Navigator.pop(ctx);
              vm.removeItem(item.id);
            },
            child: const Text('Xóa'),
          ),
        ],
      ),
    );
  }

  Widget _buildBottomBar(CartModel cart, CartViewModel vm) {
    final selectedCount = cart.computedSelectedCount;
    final subtotal = cart.computedSelectedSubtotal;
    final syncing = vm.isSyncingSelection;
    final canCheckout = selectedCount > 0 && !syncing;

    return Container(
      padding: const EdgeInsets.fromLTRB(8, 12, 14, 10),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        border: const Border(top: BorderSide(color: AppColors.borderWarm)),
        boxShadow: DesignTokens.bottomNavElevation,
      ),
      child: SafeArea(
        top: false,
        child: Row(
          children: [
            Checkbox(
              key: const Key('checkbox_select_all'),
              value: cart.isAllSelected,
              activeColor: AppColors.pineDeep,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(5),
              ),
              onChanged: cart.hasAvailableItems
                  ? (_) => vm.toggleSelectAll()
                  : null,
            ),
            const Text(
              'Tất cả',
              style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700),
            ),
            const SizedBox(width: 6),
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(
                    syncing ? 'Đang đồng bộ' : 'Tạm tính',
                    style: const TextStyle(
                      fontSize: 10.5,
                      color: AppColors.textMuted,
                    ),
                  ),
                  const SizedBox(height: 2),
                  FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: Alignment.centerRight,
                    child: Text(
                      VndFormatter.format(subtotal),
                      style: AppTypography.priceLarge.copyWith(
                        color: AppColors.priceCrimson,
                        fontSize: 17.5,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 10),
            SizedBox(
              height: 44,
              child: ElevatedButton(
                key: const Key('btn_proceed_checkout'),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.ctaTerracotta,
                  foregroundColor: AppColors.textLight,
                  disabledBackgroundColor:
                      AppColors.ctaTerracotta.withValues(alpha: 0.35),
                  disabledForegroundColor: Colors.white70,
                  padding: const EdgeInsets.symmetric(horizontal: 18),
                  shape: const StadiumBorder(),
                  elevation: canCheckout ? 1 : 0,
                ),
                onPressed: canCheckout
                    ? () async {
                        final isSyncOk = await vm.ensureSelectionSynchronized();

                        if (!isSyncOk) {
                          if (mounted) {
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(
                                backgroundColor: AppColors.priceCrimson,
                                content: Text(
                                  vm.selectionErrorMessage ??
                                      'Không thể đồng bộ giỏ hàng. '
                                          'Vui lòng thử lại.',
                                ),
                              ),
                            );
                          }
                          return;
                        }

                        final latestCart = vm.state.data ?? cart;
                        final selectedItems = latestCart.sellerGroups
                            .expand((g) => g.items)
                            .where((i) => i.effectiveIsSelected)
                            .toList();
                        if (selectedItems.isEmpty) return;

                        if (selectedItems.length == 1 &&
                            selectedItems.first.isAuctionItem) {
                          await _openAuctionItemCheckout(selectedItems.first);
                          return;
                        }

                        final selectedIds = latestCart.selectedCartItemIds;
                        if (selectedIds.isEmpty) return;

                        if (mounted) {
                          context.push(
                            AppRoutes.checkout,
                            extra: {
                              'source': 'CART',
                              'cartItemIds': selectedIds,
                            },
                          ).then((result) {
                            if (mounted &&
                                result != 'OUT_OF_STOCK_REFRESHED') {
                              ref
                                  .read(cartViewModelProvider)
                                  .loadCart(silent: true);
                            }
                          });
                        }
                      }
                    : null,
                child: Text(
                  syncing ? 'Đang xử lý' : 'Mua hàng ($selectedCount)',
                  style: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
