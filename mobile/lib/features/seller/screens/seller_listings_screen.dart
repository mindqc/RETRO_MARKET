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
import '../../../core/widgets/status_pill_badge.dart';
import '../models/seller_product_item_model.dart';
import '../viewmodels/seller_listings_view_model.dart';

/// M-SL-02: Seller Listings Manager Screen
/// Supports 7-state tab navigation, condition badges, rejection inspection (DEC-05),
/// auction relisting (DEC-02), and optimistic visibility toggling.
class SellerListingsScreen extends ConsumerStatefulWidget {
  final String? initialStatus;

  const SellerListingsScreen({super.key, this.initialStatus});

  @override
  ConsumerState<SellerListingsScreen> createState() =>
      _SellerListingsScreenState();
}

class _SellerListingsScreenState extends ConsumerState<SellerListingsScreen>
    with SingleTickerProviderStateMixin {
  late TabController _tabController;
  int _lastTabIndex = 0;

  static const List<_StatusTabInfo> _tabs = [
    _StatusTabInfo('Tất cả', 'ALL'),
    _StatusTabInfo('Đang bán', 'ACTIVE'),
    _StatusTabInfo('Chờ duyệt', 'PENDING_REVIEW'),
    _StatusTabInfo('Bản nháp', 'DRAFT'),
    _StatusTabInfo('Đấu giá', 'AUCTION'),
    _StatusTabInfo('Tạm ẩn', 'HIDDEN'),
    _StatusTabInfo('Hết hàng', 'SOLD_OUT'),
  ];

  String _normalizeInitialStatus(String? raw) {
    final upper = raw?.trim().toUpperCase() ?? '';
    if (upper == 'ALL' || upper.isEmpty) return 'ALL';
    if (upper == 'DRAFT') return 'DRAFT';
    if (upper == 'PENDING' || upper == 'PENDING_REVIEW') {
      return 'PENDING_REVIEW';
    }
    if (upper == 'SOLD' || upper == 'SOLD_OUT') return 'SOLD_OUT';
    if (upper == 'HIDDEN') return 'HIDDEN';
    if (upper == 'AUCTION') return 'AUCTION';
    return 'ACTIVE';
  }

  @override
  void initState() {
    super.initState();
    final normalized = _normalizeInitialStatus(widget.initialStatus);
    int initialIndex = _tabs.indexWhere((t) => t.statusKey == normalized);
    if (initialIndex < 0) initialIndex = 0;
    _lastTabIndex = initialIndex;

    _tabController = TabController(
      length: _tabs.length,
      vsync: this,
      initialIndex: initialIndex,
    );

    _tabController.addListener(() {
      if (!mounted || _tabController.indexIsChanging) return;
      if (_tabController.index == _lastTabIndex) return;
      _lastTabIndex = _tabController.index;
      final status = _tabs[_tabController.index].statusKey;
      ref.read(sellerListingsViewModelProvider).setStatusFilter(status);
    });

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final initialStatus = _tabs[initialIndex].statusKey;
      ref.read(sellerListingsViewModelProvider).initAndLoad(initialStatus);
    });
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  Future<void> _openEditListing(
    SellerProductItemModel item,
    SellerListingsViewModel vm,
  ) async {
    await context.push(
      AppRoutes.sellerEditListingPath(item.id),
      extra: item,
    );
    if (mounted) {
      vm.loadProducts(refresh: true, force: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerListingsViewModelProvider);

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        elevation: 0,
        scrolledUnderElevation: 0,
        title: Text(
          'Sản phẩm của tôi',
          style: AppTypography.headingMedium.copyWith(fontSize: 20),
        ),
        actions: [
          TextButton.icon(
            onPressed: () async {
              await context.push(
                AppRoutes.sellerCreateListingPath(tab: 'auction'),
              );
              if (mounted) {
                ref
                    .read(sellerListingsViewModelProvider)
                    .loadProducts(refresh: true, force: true);
              }
            },
            style: TextButton.styleFrom(
              foregroundColor: AppColors.pineDeep,
            ),
            icon: const Icon(Icons.gavel_rounded, size: 16),
            label: const Text(
              'Tạo đấu giá',
              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
            ),
          ),
          const SizedBox(width: 4),
        ],
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(46),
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
              tabs: _tabs.map((tab) => Tab(text: tab.title)).toList(),
            ),
          ),
        ),
      ),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('fab_create_listing'),
        backgroundColor: AppColors.ctaTerracotta,
        foregroundColor: AppColors.textLight,
        elevation: 3,
        shape: const StadiumBorder(),
        icon: const Icon(Icons.add_rounded),
        label: const Text(
          'Đăng bán mới',
          style: TextStyle(fontWeight: FontWeight.w700),
        ),
        onPressed: () async {
          await context.push(AppRoutes.sellerCreateListing);
          if (mounted) {
            ref
                .read(sellerListingsViewModelProvider)
                .loadProducts(refresh: true, force: true);
          }
        },
      ),
      body: SafeArea(
        child: RefreshIndicator(
          color: AppColors.ctaTerracotta,
          onRefresh: () => ref
              .read(sellerListingsViewModelProvider)
              .loadProducts(refresh: true, force: true),
          child: vm.state.when(
            initial: () => const Center(
              child: CircularProgressIndicator(color: AppColors.pineDeep),
            ),
            loading: () => const Center(
              child: CircularProgressIndicator(color: AppColors.pineDeep),
            ),
            error: (msg, err) => RetroErrorRetryView(
              errorMessage: msg,
              onRetry: () => ref
                  .read(sellerListingsViewModelProvider)
                  .loadProducts(refresh: true, force: true),
            ),
            empty: (msg) => RetroEmptyStateView(
              title: 'Chưa có sản phẩm',
              message: msg ?? 'Không có sản phẩm nào trong mục này.',
              icon: Icons.inventory_2_outlined,
              actionLabel: 'Tải lại',
              onAction: () => ref
                  .read(sellerListingsViewModelProvider)
                  .loadProducts(refresh: true, force: true),
            ),
            success: (items) => _buildProductList(items, vm),
          ),
        ),
      ),
    );
  }

  Widget _buildProductList(
    List<SellerProductItemModel> items,
    SellerListingsViewModel vm,
  ) {
    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 92),
      itemCount: items.length,
      separatorBuilder: (_, _) => const SizedBox(height: 12),
      itemBuilder: (context, index) => _buildProductCard(items[index], vm),
    );
  }

  Widget _buildProductCard(
    SellerProductItemModel item,
    SellerListingsViewModel vm,
  ) {
    final isAuction = item.listingType == 'AUCTION';
    final isRejected = item.status == 'REJECTED';

    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(
          color: isRejected
              ? AppColors.priceCrimsonBorder
              : AppColors.borderWarm,
          width: isRejected ? 1.3 : 1,
        ),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Rejected warning strip (DEC-05)
          if (isRejected && item.rejectionReason != null)
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
              decoration: const BoxDecoration(
                color: AppColors.priceCrimsonSoft,
                borderRadius: BorderRadius.vertical(
                  top: Radius.circular(DesignTokens.radiusLg - 1),
                ),
                border: Border(
                  bottom: BorderSide(color: AppColors.priceCrimsonBorder),
                ),
              ),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(
                    Icons.warning_amber_rounded,
                    size: 17,
                    color: AppColors.priceCrimson,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Lý do từ chối: ${item.rejectionReason}',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.priceCrimson,
                        fontWeight: FontWeight.w700,
                      ),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ],
              ),
            ),

          Padding(
            padding: const EdgeInsets.all(14),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                // Thumbnail (using unified RetroProductImage with asset & fallback support)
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

                // Details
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
                      const SizedBox(height: 5),
                      Row(
                        children: [
                          Text(
                            VndFormatter.format(item.price),
                            style: AppTypography.priceDisplay.copyWith(
                              fontSize: 15.5,
                              color: AppColors.priceCrimson,
                            ),
                          ),
                          const SizedBox(width: 8),
                          if (isAuction)
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 7,
                                vertical: 2,
                              ),
                              decoration: BoxDecoration(
                                color: AppColors.pineDeep,
                                borderRadius: DesignTokens.borderRadiusFull,
                              ),
                              child: Text(
                                '🔨 Đấu giá',
                                style: AppTypography.caption.copyWith(
                                  color: AppColors.creamBadgeBg,
                                  fontSize: 10,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ),
                        ],
                      ),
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
                          if (item.canSellerStartAuction)
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 9,
                                vertical: 3,
                              ),
                              decoration: BoxDecoration(
                                color: const Color(0xFFFFF7ED),
                                borderRadius: DesignTokens.borderRadiusFull,
                                border: Border.all(
                                  color: const Color(0xFFFDBA74),
                                ),
                              ),
                              child: Text(
                                'Đã duyệt • Chờ mở phiên',
                                style: AppTypography.caption.copyWith(
                                  color: const Color(0xFF9A3412),
                                  fontSize: 10.5,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            )
                          else
                            StatusPillBadge(
                              status: item.status,
                              isCompact: true,
                            ),
                          if (!isAuction)
                            Text(
                              'Kho: ${item.availableQuantity}',
                              style: AppTypography.caption.copyWith(
                                color: AppColors.textMuted,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          if (item.color != null && item.color!.trim().isNotEmpty)
                            Text(
                              'Màu: ${item.color!.trim()}',
                              style: AppTypography.caption.copyWith(
                                color: AppColors.textMuted,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),

          const Divider(height: 1, color: AppColors.borderSubtle),

          // Contextual Action Buttons
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            child: _buildContextActions(item, vm),
          ),
        ],
      ),
    );
  }

  Future<void> _handleStartAuction(
    SellerProductItemModel item,
    SellerListingsViewModel vm,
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
      await context.push(AppRoutes.auctionRoomPath(startedAuctionId));
      if (mounted) {
        vm.loadProducts(refresh: true, force: true);
      }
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

  Widget _buildContextActions(
    SellerProductItemModel item,
    SellerListingsViewModel vm,
  ) {
    // Published AUCTION listings (status != DRAFT): completely lock Hide / Quick Edit / Edit
    if (item.isPublishedAuction) {
      final isStarting = vm.isStartingAuction(item.id);

      // APPROVED + SCHEDULED: show primary "Mở đấu giá ngay" button
      if (item.canSellerStartAuction) {
        return Row(
          children: [
            const Icon(
              Icons.schedule_rounded,
              size: 15,
              color: Color(0xFF9A3412),
            ),
            const SizedBox(width: 6),
            Expanded(
              child: Text(
                'Đã duyệt • Chờ mở phiên',
                style: AppTypography.caption.copyWith(
                  color: const Color(0xFF9A3412),
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
            const SizedBox(width: 8),
            ElevatedButton.icon(
              key: Key('btn_start_auction_${item.id}'),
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
      }

      // LIVE or ENDED auction: show only "Xem phiên đấu giá"
      if ((item.isAuctionLive || item.isAuctionEnded) &&
          item.auctionId != null &&
          item.auctionId! > 0) {
        return Row(
          mainAxisAlignment: MainAxisAlignment.end,
          children: [
            ElevatedButton.icon(
              key: Key('btn_view_auction_${item.id}'),
              onPressed: () async {
                await context.push(AppRoutes.auctionRoomPath(item.auctionId!));
                if (mounted) {
                  vm.loadProducts(refresh: true, force: true);
                }
              },
              icon: const Icon(Icons.gavel_rounded, size: 15),
              label: const Text(
                'Xem phiên đấu giá',
                style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.pineDeep,
                foregroundColor: AppColors.textLight,
                elevation: 0,
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 8,
                ),
                shape: const StadiumBorder(),
              ),
            ),
          ],
        );
      }

      // PENDING_REVIEW / PENDING_APPROVAL auction: waiting indicator only (no edit/hide)
      if (item.status == 'PENDING_REVIEW' ||
          item.status == 'PENDING_APPROVAL') {
        return Row(
          children: [
            const Icon(
              Icons.hourglass_top_rounded,
              size: 15,
              color: AppColors.creamBadgeText,
            ),
            const SizedBox(width: 6),
            Expanded(
              child: Text(
                'Đang chờ kiểm duyệt • Không thể chỉnh sửa',
                style: AppTypography.caption.copyWith(
                  color: AppColors.creamBadgeText,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          ],
        );
      }

      // Fallback for other published auction states (e.g. REJECTED/SOLD): view auction if available, never edit/hide
      if (item.auctionId != null && item.auctionId! > 0) {
        return Row(
          mainAxisAlignment: MainAxisAlignment.end,
          children: [
            ElevatedButton.icon(
              key: Key('btn_view_auction_${item.id}'),
              onPressed: () async {
                await context.push(AppRoutes.auctionRoomPath(item.auctionId!));
                if (mounted) {
                  vm.loadProducts(refresh: true, force: true);
                }
              },
              icon: const Icon(Icons.gavel_rounded, size: 15),
              label: const Text(
                'Xem phiên đấu giá',
                style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.pineDeep,
                foregroundColor: AppColors.textLight,
                elevation: 0,
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 8,
                ),
                shape: const StadiumBorder(),
              ),
            ),
          ],
        );
      }

      return Row(
        children: [
          const Icon(
            Icons.lock_outline_rounded,
            size: 15,
            color: AppColors.textMuted,
          ),
          const SizedBox(width: 6),
          Expanded(
            child: Text(
              'Sản phẩm đấu giá đã đăng không thể chỉnh sửa hoặc ẩn',
              style: AppTypography.caption.copyWith(
                color: AppColors.textMuted,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        ],
      );
    }

    final editButton = ElevatedButton.icon(
      key: Key('btn_edit_listing_${item.id}'),
      onPressed: () => _openEditListing(item, vm),
      icon: const Icon(Icons.edit_outlined, size: 15),
      label: const Text(
        'Chỉnh sửa',
        style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
      ),
      style: ElevatedButton.styleFrom(
        backgroundColor: AppColors.pineDeep,
        foregroundColor: AppColors.textLight,
        elevation: 0,
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
        shape: const StadiumBorder(),
      ),
    );

    // 1. REJECTED: Inspect reason & resubmit (DEC-05)
    if (item.status == 'REJECTED') {
      return Row(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          ElevatedButton.icon(
            key: Key('btn_resubmit_${item.id}'),
            icon: const Icon(Icons.edit_note_rounded, size: 18),
            label: const Text('Chỉnh sửa & Gửi duyệt lại'),
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.priceCrimson,
              foregroundColor: AppColors.textLight,
              elevation: 0,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              textStyle: const TextStyle(
                fontWeight: FontWeight.w700,
                fontSize: 12.5,
              ),
              shape: const StadiumBorder(),
            ),
            onPressed: () => _openEditListing(item, vm),
          ),
        ],
      );
    }

    // 2. Can Relist (Unsold Auction DEC-02)
    if (item.canRelist) {
      return Row(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          OutlinedButton.icon(
            key: Key('btn_relist_${item.id}'),
            icon: const Icon(Icons.replay_rounded, size: 15),
            label: const Text('Tái đăng'),
            style: OutlinedButton.styleFrom(
              foregroundColor: AppColors.ctaTerracotta,
              side: const BorderSide(color: AppColors.ctaTerracotta),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              textStyle: const TextStyle(
                fontSize: 12.5,
                fontWeight: FontWeight.w700,
              ),
              shape: const StadiumBorder(),
            ),
            onPressed: () => _showRelistConfirmDialog(item, vm),
          ),
          const SizedBox(width: 8),
          editButton,
        ],
      );
    }

    // 3. DRAFT: Edit or Delete
    if (item.status == 'DRAFT') {
      return Row(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          OutlinedButton(
            key: Key('btn_delete_draft_${item.id}'),
            style: OutlinedButton.styleFrom(
              foregroundColor: AppColors.priceCrimson,
              side: const BorderSide(color: AppColors.priceCrimsonBorder),
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
              shape: const StadiumBorder(),
            ),
            onPressed: () => _confirmDeleteDraft(item.id, vm),
            child: const Text('Xóa nháp', style: TextStyle(fontSize: 12)),
          ),
          const SizedBox(width: 8),
          editButton,
        ],
      );
    }

    // 4. APPROVED or HIDDEN: Toggle visibility + Quick Edit Price/Stock + Full Edit
    if (item.status == 'APPROVED' || item.status == 'HIDDEN') {
      final isApproved = item.status == 'APPROVED';
      return Wrap(
        alignment: WrapAlignment.end,
        spacing: 8,
        runSpacing: 8,
        children: [
          OutlinedButton.icon(
            key: Key('btn_toggle_visibility_${item.id}'),
            icon: Icon(
              isApproved
                  ? Icons.visibility_off_outlined
                  : Icons.visibility_outlined,
              size: 15,
            ),
            label: Text(isApproved ? 'Ẩn bài' : 'Hiện lại'),
            style: OutlinedButton.styleFrom(
              foregroundColor: isApproved
                  ? AppColors.primaryVintageBrown
                  : AppColors.verifiedLeaf,
              side: BorderSide(
                color:
                    isApproved ? AppColors.borderWarm : AppColors.verifiedLeaf,
              ),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              shape: const StadiumBorder(),
            ),
            onPressed: () async {
              final ok = await vm.toggleVisibility(item.id, item.status);
              if (mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(
                      ok
                          ? (isApproved
                              ? 'Đã ẩn sản phẩm thành công'
                              : 'Đã hiện lại sản phẩm')
                          : (vm.actionErrorMessage ??
                              'Không thể cập nhật trạng thái sản phẩm'),
                    ),
                  ),
                );
              }
            },
          ),
          OutlinedButton.icon(
            key: Key('btn_quick_edit_${item.id}'),
            icon: const Icon(Icons.tune_rounded, size: 15),
            label: const Text('Sửa nhanh'),
            style: OutlinedButton.styleFrom(
              foregroundColor: AppColors.ctaTerracotta,
              side: const BorderSide(color: AppColors.ctaTerracotta),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              shape: const StadiumBorder(),
            ),
            onPressed: () => _showQuickEditSheet(item, vm),
          ),
          editButton,
        ],
      );
    }

    // 5. PENDING_REVIEW / PENDING_APPROVAL: Moderation hint + Chỉnh sửa
    if (item.status == 'PENDING_REVIEW' || item.status == 'PENDING_APPROVAL') {
      return Row(
        children: [
          const Icon(
            Icons.hourglass_top_rounded,
            size: 15,
            color: AppColors.creamBadgeText,
          ),
          const SizedBox(width: 6),
          Expanded(
            child: Text(
              'Đang chờ duyệt',
              style: AppTypography.caption.copyWith(
                color: AppColors.creamBadgeText,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          editButton,
        ],
      );
    }

    // Default for SOLD / SOLD_OUT / AUCTION / ARCHIVED: always provide Chỉnh sửa
    return Row(
      mainAxisAlignment: MainAxisAlignment.end,
      children: [
        editButton,
      ],
    );
  }

  void _confirmDeleteDraft(int productId, SellerListingsViewModel vm) {
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
          side: const BorderSide(color: AppColors.borderWarm),
        ),
        title: Text(
          'Xác nhận xóa bản nháp',
          style: AppTypography.headingSmall.copyWith(fontSize: 17),
        ),
        content: Text(
          'Bạn có chắc chắn muốn xóa bài đăng nháp này không? Thao tác này không thể hoàn tác.',
          style: AppTypography.bodySmall.copyWith(color: AppColors.textMuted),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('Hủy'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.priceCrimson,
              foregroundColor: AppColors.textLight,
              shape: const StadiumBorder(),
              elevation: 0,
            ),
            onPressed: () async {
              Navigator.pop(ctx);
              final ok = await vm.deleteDraft(productId);
              if (mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(ok ? 'Đã xóa bản nháp' : 'Xóa thất bại'),
                  ),
                );
              }
            },
            child: const Text('Xóa'),
          ),
        ],
      ),
    );
  }

  void _showRelistConfirmDialog(
    SellerProductItemModel item,
    SellerListingsViewModel vm,
  ) {
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
          side: const BorderSide(color: AppColors.borderWarm),
        ),
        title: Text(
          'Tái đăng đấu giá',
          style: AppTypography.headingSmall.copyWith(fontSize: 17),
        ),
        content: Text(
          'Bạn có muốn mở lại phiên đấu giá cho sản phẩm "${item.title}" với cấu hình tương tự không?',
          style: AppTypography.bodySmall.copyWith(color: AppColors.textMuted),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('Đóng'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.pineDeep,
              foregroundColor: AppColors.textLight,
              shape: const StadiumBorder(),
              elevation: 0,
            ),
            onPressed: () async {
              Navigator.pop(ctx);
              final ok = await vm.relistProduct(item.id, {
                'starting_price': item.startingPrice ?? item.price,
                'min_bid_increment': item.bidIncrement ?? 10000,
                'duration_hours': 24,
              });
              if (mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(
                      ok
                          ? 'Đã tái đăng đấu giá thành công'
                          : 'Lỗi khi tái đăng',
                    ),
                  ),
                );
              }
            },
            child: const Text('Tái đăng ngay'),
          ),
        ],
      ),
    );
  }

  Future<void> _showQuickEditSheet(
    SellerProductItemModel item,
    SellerListingsViewModel vm,
  ) async {
    if (item.isPublishedAuction) {
      return;
    }
    final isAuction = item.listingType == 'AUCTION';
    final priceController = TextEditingController(
      text: item.price.toStringAsFixed(0),
    );
    final qtyController = TextEditingController(
      text: '${item.availableQuantity}',
    );
    bool isSaving = false;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (ctx, setModalState) {
            return Padding(
              padding: EdgeInsets.only(
                bottom: MediaQuery.of(ctx).viewInsets.bottom,
              ),
              child: Container(
                decoration: const BoxDecoration(
                  color: AppColors.surfaceCard,
                  borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
                ),
                padding: const EdgeInsets.fromLTRB(20, 14, 20, 24),
                child: SafeArea(
                  top: false,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Center(
                        child: Container(
                          width: 40,
                          height: 4,
                          decoration: BoxDecoration(
                            color: AppColors.borderWarm,
                            borderRadius: DesignTokens.borderRadiusFull,
                          ),
                        ),
                      ),
                      const SizedBox(height: 14),
                      Text(
                        'Chỉnh sửa nhanh sản phẩm',
                        style: AppTypography.headingSmall.copyWith(fontSize: 17),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        item.title,
                        style: AppTypography.caption.copyWith(
                          color: AppColors.textMuted,
                        ),
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      const SizedBox(height: 16),
                      Text(
                        'Giá bán (VNĐ)',
                        style: AppTypography.labelStrong.copyWith(fontSize: 13),
                      ),
                      const SizedBox(height: 6),
                      TextField(
                        controller: priceController,
                        keyboardType: TextInputType.number,
                        decoration: InputDecoration(
                          filled: true,
                          fillColor: AppColors.surfaceWarm,
                          hintText: 'Nhập giá mới',
                          suffixText: 'đ',
                          border: OutlineInputBorder(
                            borderRadius: DesignTokens.borderRadiusMd,
                            borderSide:
                                const BorderSide(color: AppColors.borderWarm),
                          ),
                        ),
                      ),
                      if (!isAuction) ...[
                        const SizedBox(height: 12),
                        Text(
                          'Số lượng tồn kho',
                          style:
                              AppTypography.labelStrong.copyWith(fontSize: 13),
                        ),
                        const SizedBox(height: 6),
                        TextField(
                          controller: qtyController,
                          keyboardType: TextInputType.number,
                          decoration: InputDecoration(
                            filled: true,
                            fillColor: AppColors.surfaceWarm,
                            hintText: 'Nhập số lượng còn lại',
                            border: OutlineInputBorder(
                              borderRadius: DesignTokens.borderRadiusMd,
                              borderSide:
                                  const BorderSide(color: AppColors.borderWarm),
                            ),
                          ),
                        ),
                      ],
                      const SizedBox(height: 18),
                      Row(
                        children: [
                          Expanded(
                            child: OutlinedButton(
                              onPressed: isSaving
                                  ? null
                                  : () => Navigator.of(ctx).pop(),
                              style: OutlinedButton.styleFrom(
                                foregroundColor: AppColors.textCharcoal,
                                side:
                                    const BorderSide(color: AppColors.borderWarm),
                                shape: const StadiumBorder(),
                                padding:
                                    const EdgeInsets.symmetric(vertical: 12),
                              ),
                              child: const Text('Hủy'),
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            flex: 2,
                            child: ElevatedButton(
                              style: ElevatedButton.styleFrom(
                                backgroundColor: AppColors.pineDeep,
                                foregroundColor: AppColors.textLight,
                                shape: const StadiumBorder(),
                                padding:
                                    const EdgeInsets.symmetric(vertical: 12),
                                elevation: 0,
                              ),
                              onPressed: isSaving
                                  ? null
                                  : () async {
                                      final parsedPrice = double.tryParse(
                                        priceController.text
                                            .replaceAll(RegExp(r'[^0-9]'), ''),
                                      );
                                      final parsedQty = isAuction
                                          ? null
                                          : int.tryParse(
                                              qtyController.text.trim(),
                                            );
                                      if (parsedPrice == null ||
                                          parsedPrice < 1000) {
                                        ScaffoldMessenger.of(context)
                                            .showSnackBar(
                                          const SnackBar(
                                            content: Text(
                                              'Giá bán phải lớn hơn hoặc bằng 1.000đ.',
                                            ),
                                          ),
                                        );
                                        return;
                                      }
                                      setModalState(() => isSaving = true);
                                      final ok = await vm.quickUpdateProduct(
                                        item.id,
                                        price: parsedPrice,
                                        availableQuantity: parsedQty,
                                      );
                                      if (ctx.mounted) {
                                        Navigator.of(ctx).pop();
                                      }
                                      if (mounted) {
                                        ScaffoldMessenger.of(context)
                                            .showSnackBar(
                                          SnackBar(
                                            content: Text(
                                              ok
                                                  ? 'Đã cập nhật giá & tồn kho thành công.'
                                                  : (vm.actionErrorMessage ??
                                                      'Cập nhật thất bại.'),
                                            ),
                                          ),
                                        );
                                      }
                                    },
                              child: isSaving
                                  ? const SizedBox(
                                      width: 18,
                                      height: 18,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2,
                                        color: Colors.white,
                                      ),
                                    )
                                  : const Text(
                                      'Lưu thay đổi',
                                      style: TextStyle(
                                        fontWeight: FontWeight.w700,
                                      ),
                                    ),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
            );
          },
        );
      },
    );

    priceController.dispose();
    qtyController.dispose();
  }
}

class _StatusTabInfo {
  final String title;
  final String statusKey;

  const _StatusTabInfo(this.title, this.statusKey);
}
