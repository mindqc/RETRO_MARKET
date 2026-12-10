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
import '../../../core/widgets/retro_product_image.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../models/seller_product_item_model.dart';
import '../viewmodels/seller_auctions_view_model.dart';

/// Dedicated Seller Auctions Manager Screen with 4 lifecycle tabs:
/// 0: Chờ mở phiên (SCHEDULED)
/// 1: Đang chạy (LIVE)
/// 2: Chờ duyệt (PENDING)
/// 3: Đã kết thúc (ENDED / SOLD)
class SellerAuctionsScreen extends ConsumerStatefulWidget {
  final int initialTabIndex;

  const SellerAuctionsScreen({
    super.key,
    this.initialTabIndex = 0,
  });

  @override
  ConsumerState<SellerAuctionsScreen> createState() =>
      _SellerAuctionsScreenState();
}

class _SellerAuctionsScreenState extends ConsumerState<SellerAuctionsScreen>
    with SingleTickerProviderStateMixin {
  static const List<_AuctionTabConfig> _tabs = [
    _AuctionTabConfig(
      tab: SellerAuctionTab.scheduled,
      label: 'Chờ mở phiên',
      emptyTitle: 'Chưa có phiên chờ mở',
      emptyMessage:
          'Các sản phẩm đấu giá đã được duyệt và chọn "Chủ động mở phiên" sẽ hiển thị tại đây.',
      emptyIcon: Icons.schedule_rounded,
    ),
    _AuctionTabConfig(
      tab: SellerAuctionTab.live,
      label: 'Đang chạy',
      emptyTitle: 'Chưa có phiên đang chạy',
      emptyMessage:
          'Hiện chưa có phiên đấu giá trực tiếp nào của bạn đang diễn ra.',
      emptyIcon: Icons.gavel_rounded,
    ),
    _AuctionTabConfig(
      tab: SellerAuctionTab.pending,
      label: 'Chờ duyệt',
      emptyTitle: 'Không có phiên chờ duyệt',
      emptyMessage:
          'Các sản phẩm đấu giá mới gửi đăng sẽ chờ quản trị viên phê duyệt tại mục này.',
      emptyIcon: Icons.hourglass_top_rounded,
    ),
    _AuctionTabConfig(
      tab: SellerAuctionTab.ended,
      label: 'Đã kết thúc',
      emptyTitle: 'Chưa có phiên đã kết thúc',
      emptyMessage:
          'Lịch sử các phiên đấu giá đã hoàn tất hoặc hết thời gian sẽ hiển thị tại đây.',
      emptyIcon: Icons.history_rounded,
    ),
  ];

  late TabController _tabController;
  Timer? _countdownTimer;
  DateTime _now = DateTime.now();

  int _clampTabIndex(int index) {
    if (index < 0) return 0;
    if (index >= _tabs.length) return _tabs.length - 1;
    return index;
  }

  @override
  void initState() {
    super.initState();
    _tabController = TabController(
      length: _tabs.length,
      vsync: this,
      initialIndex: _clampTabIndex(widget.initialTabIndex),
    );

    _countdownTimer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      final vm = ref.read(sellerAuctionsViewModelProvider);
      if (vm.hasLiveAuctions) {
        setState(() {
          _now = DateTime.now();
        });
      }
    });

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref.read(sellerAuctionsViewModelProvider).loadAuctions();
    });
  }

  @override
  void didUpdateWidget(covariant SellerAuctionsScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.initialTabIndex != widget.initialTabIndex) {
      final targetIndex = _clampTabIndex(widget.initialTabIndex);
      if (_tabController.index != targetIndex) {
        _tabController.animateTo(targetIndex);
      }
    }
  }

  @override
  void dispose() {
    _countdownTimer?.cancel();
    _tabController.dispose();
    super.dispose();
  }

  Future<void> _refresh() async {
    await ref.read(sellerAuctionsViewModelProvider).loadAuctions(force: true);
  }

  Future<void> _openAuctionRoom(int auctionId) async {
    await context.push(AppRoutes.auctionRoomPath(auctionId));
    if (mounted) {
      await _refresh();
    }
  }

  Future<void> _handleStartAuction(
    SellerProductItemModel item,
    SellerAuctionsViewModel vm,
  ) async {
    final startedAuctionId = await vm.startAuction(
      item.id,
      fallbackAuctionId: item.auctionId,
    );
    if (!mounted) return;

    if (startedAuctionId != null && startedAuctionId > 0) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            backgroundColor: AppColors.pineDeep,
            behavior: SnackBarBehavior.floating,
            content: Text('Đã mở phiên đấu giá thành công!'),
          ),
        );
      await _openAuctionRoom(startedAuctionId);
    } else {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            backgroundColor: AppColors.priceCrimson,
            behavior: SnackBarBehavior.floating,
            content: Text(
              vm.actionErrorMessage ?? 'Không thể mở phiên đấu giá lúc này.',
            ),
          ),
        );
    }
  }

  String _formatRemainingDuration(SellerProductItemModel item) {
    final endsAt = item.auctionEndsAt;
    if (endsAt == null) {
      final mins = item.auctionDurationMinutes ?? 15;
      return 'Thời lượng $mins phút';
    }
    final remaining = endsAt.difference(_now);
    if (remaining <= Duration.zero) {
      return 'Sắp kết thúc';
    }
    final hours = remaining.inHours;
    final minutes = remaining.inMinutes.remainder(60);
    final seconds = remaining.inSeconds.remainder(60);
    String twoDigits(int n) => n.toString().padLeft(2, '0');
    return 'Còn lại ${twoDigits(hours)}:${twoDigits(minutes)}:${twoDigits(seconds)}';
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerAuctionsViewModelProvider);

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        elevation: 0,
        scrolledUnderElevation: 0,
        title: Text(
          'Quản lý Đấu giá',
          style: AppTypography.headingMedium.copyWith(fontSize: 20),
        ),
        actions: [
          TextButton.icon(
            onPressed: () async {
              await context.push(
                AppRoutes.sellerCreateListingPath(tab: 'auction'),
              );
              if (mounted) {
                await _refresh();
              }
            },
            style: TextButton.styleFrom(
              foregroundColor: AppColors.pineDeep,
            ),
            icon: const Icon(Icons.add_rounded, size: 18),
            label: const Text(
              'Tạo phiên',
              style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
            ),
          ),
          const SizedBox(width: 4),
        ],
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(48),
          child: Container(
            decoration: const BoxDecoration(
              border: Border(bottom: BorderSide(color: AppColors.borderWarm)),
            ),
            child: TabBar(
              controller: _tabController,
              isScrollable: true,
              tabAlignment: TabAlignment.start,
              indicatorColor: AppColors.pineDeep,
              indicatorWeight: 2.8,
              labelColor: AppColors.pineDeep,
              unselectedLabelColor: AppColors.textMuted,
              labelStyle: AppTypography.labelStrong.copyWith(fontSize: 13),
              unselectedLabelStyle: AppTypography.bodySmall.copyWith(
                fontSize: 13,
                fontWeight: FontWeight.w500,
              ),
              tabs: _tabs.map((cfg) {
                final count = vm.countForTab(cfg.tab);
                return Tab(
                  text: count > 0 ? '${cfg.label} ($count)' : cfg.label,
                );
              }).toList(),
            ),
          ),
        ),
      ),
      body: SafeArea(
        child: vm.state.when(
          initial: () => const Center(
            child: CircularProgressIndicator(color: AppColors.pineDeep),
          ),
          loading: () => const Center(
            child: CircularProgressIndicator(color: AppColors.pineDeep),
          ),
          error: (msg, err) => RetroErrorRetryView(
            errorMessage: msg,
            onRetry: _refresh,
          ),
          empty: (_) => _buildTabViews(vm),
          success: (_) => _buildTabViews(vm),
        ),
      ),
    );
  }

  Widget _buildTabViews(SellerAuctionsViewModel vm) {
    return TabBarView(
      controller: _tabController,
      children: _tabs.map((cfg) {
        final items = vm.itemsForTab(cfg.tab);
        return RefreshIndicator(
          color: AppColors.ctaTerracotta,
          onRefresh: _refresh,
          child: items.isEmpty
              ? ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  children: [
                    SizedBox(
                      height: MediaQuery.of(context).size.height * 0.62,
                      child: RetroEmptyStateView(
                        title: cfg.emptyTitle,
                        message: cfg.emptyMessage,
                        icon: cfg.emptyIcon,
                        actionLabel: 'Làm mới',
                        onAction: _refresh,
                      ),
                    ),
                  ],
                )
              : ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(16, 14, 16, 32),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 12),
                  itemBuilder: (context, index) => _buildAuctionCard(
                    items[index],
                    cfg.tab,
                    vm,
                  ),
                ),
        );
      }).toList(),
    );
  }

  Widget _buildAuctionCard(
    SellerProductItemModel item,
    SellerAuctionTab tab,
    SellerAuctionsViewModel vm,
  ) {
    final durationMinutes = item.auctionDurationMinutes ?? 15;

    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: tab == SellerAuctionTab.live
              ? AppColors.priceCrimsonBorder
              : AppColors.borderWarm,
          width: tab == SellerAuctionTab.live ? 1.2 : 1.0,
        ),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.all(14),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                ClipRRect(
                  borderRadius: DesignTokens.borderRadiusMd,
                  child: SizedBox(
                    width: 86,
                    height: 86,
                    child: RetroProductImage(
                      imageUrl: item.primaryImageUrl,
                      title: item.title,
                      categoryName: item.categoryName,
                      productId: item.id,
                      fit: BoxFit.cover,
                    ),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        item.title,
                        style: AppTypography.labelStrong.copyWith(
                          fontSize: 14.5,
                          color: AppColors.textCharcoal,
                        ),
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      const SizedBox(height: 6),
                      _buildPriceAndMetaBlock(item, tab, durationMinutes),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 6,
                        runSpacing: 5,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          ConditionBadge(
                            condition: item.condition,
                            conditionPercent: item.conditionPercent,
                            isCompact: true,
                          ),
                          _buildTabStatusBadge(item, tab),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const Divider(height: 1, color: AppColors.borderSubtle),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            child: _buildTabFooterAction(item, tab, vm),
          ),
        ],
      ),
    );
  }

  Widget _buildPriceAndMetaBlock(
    SellerProductItemModel item,
    SellerAuctionTab tab,
    int durationMinutes,
  ) {
    switch (tab) {
      case SellerAuctionTab.scheduled:
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Text(
                  'Giá khởi điểm: ',
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textMuted,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                Flexible(
                  child: Text(
                    VndFormatter.format(item.effectiveStartingPrice),
                    style: AppTypography.priceDisplay.copyWith(
                      fontSize: 15,
                      color: AppColors.priceCrimson,
                    ),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 3),
            Row(
              children: [
                const Icon(
                  Icons.timer_outlined,
                  size: 13.5,
                  color: AppColors.pineDeep,
                ),
                const SizedBox(width: 4),
                Text(
                  'Thời lượng phiên: $durationMinutes phút',
                  style: AppTypography.caption.copyWith(
                    color: AppColors.pineDeep,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ],
        );

      case SellerAuctionTab.live:
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Text(
                  'Giá hiện tại: ',
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textMuted,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                Flexible(
                  child: Text(
                    VndFormatter.format(item.effectiveCurrentPrice),
                    style: AppTypography.priceDisplay.copyWith(
                      fontSize: 15.5,
                      color: AppColors.priceCrimson,
                    ),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 4),
            Row(
              children: [
                const Icon(
                  Icons.access_time_filled_rounded,
                  size: 13.5,
                  color: AppColors.ctaTerracotta,
                ),
                const SizedBox(width: 4),
                Flexible(
                  child: Text(
                    _formatRemainingDuration(item),
                    style: AppTypography.caption.copyWith(
                      color: AppColors.ctaTerracotta,
                      fontWeight: FontWeight.w800,
                    ),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                if (item.bidCount > 0) ...[
                  Text(
                    ' • ${item.bidCount} lượt đặt',
                    style: AppTypography.caption.copyWith(
                      color: AppColors.textMuted,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ],
            ),
          ],
        );

      case SellerAuctionTab.pending:
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Text(
                  'Giá khởi điểm: ',
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textMuted,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                Flexible(
                  child: Text(
                    VndFormatter.format(item.effectiveStartingPrice),
                    style: AppTypography.priceDisplay.copyWith(
                      fontSize: 15,
                      color: AppColors.priceCrimson,
                    ),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 3),
            Text(
              'Thời lượng dự kiến: $durationMinutes phút',
              style: AppTypography.caption.copyWith(
                color: AppColors.textMuted,
                fontWeight: FontWeight.w600,
              ),
            ),
          ],
        );

      case SellerAuctionTab.ended:
        final hasWinning = item.hasWinningOrder;
        final label = hasWinning ? 'Giá chốt: ' : 'Giá cuối: ';
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Text(
                  label,
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textMuted,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                Flexible(
                  child: Text(
                    VndFormatter.format(item.effectiveCurrentPrice),
                    style: AppTypography.priceDisplay.copyWith(
                      fontSize: 15,
                      color: hasWinning
                          ? AppColors.verifiedLeaf
                          : AppColors.textCharcoal,
                    ),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
            if (item.bidCount > 0) ...[
              const SizedBox(height: 3),
              Text(
                '${item.bidCount} lượt đấu giá',
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ],
          ],
        );
    }
  }

  Widget _buildTabStatusBadge(
    SellerProductItemModel item,
    SellerAuctionTab tab,
  ) {
    switch (tab) {
      case SellerAuctionTab.scheduled:
        return _buildPillBadge(
          label: 'Đã duyệt • Chờ mở phiên',
          bgColor: const Color(0xFFFFF7ED),
          borderColor: const Color(0xFFFDBA74),
          textColor: const Color(0xFF9A3412),
        );
      case SellerAuctionTab.live:
        return _buildPillBadge(
          label: 'Đang đấu giá trực tiếp',
          bgColor: AppColors.priceCrimsonSoft,
          borderColor: AppColors.priceCrimsonBorder,
          textColor: AppColors.priceCrimson,
        );
      case SellerAuctionTab.pending:
        return _buildPillBadge(
          label: 'Đang chờ kiểm duyệt',
          bgColor: AppColors.creamBadgeSoft,
          borderColor: AppColors.creamBadgeBorder,
          textColor: AppColors.creamBadgeText,
        );
      case SellerAuctionTab.ended:
        final hasWin = item.hasWinningOrder;
        return _buildPillBadge(
          label: hasWin ? 'Đã chốt • Có người thắng' : 'Đã kết thúc',
          bgColor: hasWin
              ? AppColors.verifiedLeaf.withValues(alpha: 0.12)
              : AppColors.surfaceWarm,
          borderColor: hasWin
              ? AppColors.verifiedLeaf.withValues(alpha: 0.35)
              : AppColors.borderWarm,
          textColor: hasWin ? AppColors.verifiedLeaf : AppColors.textMuted,
        );
    }
  }

  Widget _buildPillBadge({
    required String label,
    required Color bgColor,
    required Color borderColor,
    required Color textColor,
  }) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
      decoration: BoxDecoration(
        color: bgColor,
        borderRadius: DesignTokens.borderRadiusFull,
        border: Border.all(color: borderColor),
      ),
      child: Text(
        label,
        style: AppTypography.caption.copyWith(
          color: textColor,
          fontSize: 10.5,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }

  Widget _buildTabFooterAction(
    SellerProductItemModel item,
    SellerAuctionTab tab,
    SellerAuctionsViewModel vm,
  ) {
    switch (tab) {
      case SellerAuctionTab.scheduled:
        final isStarting = vm.isStartingAuction(item.id);
        return Row(
          children: [
            const Icon(
              Icons.bolt_rounded,
              size: 16,
              color: Color(0xFF9A3412),
            ),
            const SizedBox(width: 6),
            Expanded(
              child: Text(
                'Sẵn sàng lên sàn bất cứ lúc nào',
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
            const SizedBox(width: 8),
            ElevatedButton.icon(
              key: Key('btn_seller_auction_start_${item.id}'),
              onPressed: isStarting ? null : () => _handleStartAuction(item, vm),
              icon: isStarting
                  ? const SizedBox(
                      width: 14,
                      height: 14,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : const Icon(Icons.play_arrow_rounded, size: 17),
              label: Text(
                isStarting ? 'Đang mở...' : 'Mở đấu giá ngay',
                style: const TextStyle(
                  fontSize: 12.5,
                  fontWeight: FontWeight.w700,
                ),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.ctaTerracotta,
                foregroundColor: Colors.white,
                elevation: 0,
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 9,
                ),
                shape: const StadiumBorder(),
              ),
            ),
          ],
        );

      case SellerAuctionTab.live:
        final auctionId = item.auctionId;
        return Row(
          children: [
            const Icon(
              Icons.podcasts_rounded,
              size: 15,
              color: AppColors.priceCrimson,
            ),
            const SizedBox(width: 6),
            Expanded(
              child: Text(
                'Phiên đang mở cho người mua đặt giá',
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
            const SizedBox(width: 8),
            ElevatedButton.icon(
              key: Key('btn_seller_auction_watch_${item.id}'),
              onPressed: (auctionId != null && auctionId > 0)
                  ? () => _openAuctionRoom(auctionId)
                  : null,
              icon: const Icon(Icons.gavel_rounded, size: 15),
              label: const Text(
                'Theo dõi phiên',
                style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.pineDeep,
                foregroundColor: AppColors.textLight,
                elevation: 0,
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 9,
                ),
                shape: const StadiumBorder(),
              ),
            ),
          ],
        );

      case SellerAuctionTab.pending:
        return Row(
          children: [
            const Icon(
              Icons.hourglass_top_rounded,
              size: 16,
              color: AppColors.creamBadgeText,
            ),
            const SizedBox(width: 6),
            Expanded(
              child: Text(
                'Đang chờ kiểm duyệt từ quản trị viên',
                style: AppTypography.caption.copyWith(
                  color: AppColors.creamBadgeText,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
          ],
        );

      case SellerAuctionTab.ended:
        final auctionId = item.auctionId;
        final hasWin = item.hasWinningOrder;
        return Wrap(
          alignment: WrapAlignment.end,
          spacing: 8,
          runSpacing: 8,
          children: [
            if (hasWin)
              OutlinedButton.icon(
                key: Key('btn_seller_auction_order_${item.id}'),
                onPressed: () async {
                  final route = (item.winningOrderId != null &&
                          item.winningOrderId! > 0)
                      ? AppRoutes.sellerOrderDetailPath(item.winningOrderId!)
                      : AppRoutes.sellerOrdersPath('PREPARING');
                  await context.push(route);
                  if (mounted) {
                    await _refresh();
                  }
                },
                icon: const Icon(Icons.receipt_long_outlined, size: 15),
                label: const Text(
                  'Xem đơn bán',
                  style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
                ),
                style: OutlinedButton.styleFrom(
                  foregroundColor: AppColors.ctaTerracotta,
                  side: const BorderSide(color: AppColors.ctaTerracotta),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 13,
                    vertical: 9,
                  ),
                  shape: const StadiumBorder(),
                ),
              ),
            if (auctionId != null && auctionId > 0)
              ElevatedButton.icon(
                key: Key('btn_seller_auction_detail_${item.id}'),
                onPressed: () => _openAuctionRoom(auctionId),
                icon: const Icon(Icons.visibility_outlined, size: 15),
                label: const Text(
                  'Xem chi tiết phiên',
                  style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.pineDeep,
                  foregroundColor: AppColors.textLight,
                  elevation: 0,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 9,
                  ),
                  shape: const StadiumBorder(),
                ),
              ),
          ],
        );
    }
  }
}

class _AuctionTabConfig {
  final SellerAuctionTab tab;
  final String label;
  final String emptyTitle;
  final String emptyMessage;
  final IconData emptyIcon;

  const _AuctionTabConfig({
    required this.tab,
    required this.label,
    required this.emptyTitle,
    required this.emptyMessage,
    required this.emptyIcon,
  });
}
