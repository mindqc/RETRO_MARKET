import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/retro_design_primitives.dart';
import '../../../core/widgets/role_identity_widgets.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../models/seller_dashboard_model.dart';
import '../viewmodels/seller_hub_view_model.dart';

/// M-SL-01: Seller Channel Hub Screen (Seller Dashboard)
/// Displays Wallet & Trust card (Available Balance, Safe Held Balance, Trust Score, Shop Rating),
/// 4 quick-stat grid tiles, and shortcuts to Seller Orders & My Products management.
class SellerHubScreen extends ConsumerStatefulWidget {
  const SellerHubScreen({super.key});

  @override
  ConsumerState<SellerHubScreen> createState() => _SellerHubScreenState();
}

class _SellerHubScreenState extends ConsumerState<SellerHubScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref.read(sellerHubViewModelProvider).loadDashboard();
    });
  }

  Future<void> _navigateAndRefresh(String route) async {
    await context.push(route);
    if (mounted) {
      await ref.read(sellerHubViewModelProvider).refresh(force: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(sellerHubViewModelProvider);
    final currentUser = ref.watch(authViewModelProvider).currentUser;

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        elevation: 0,
        scrolledUnderElevation: 0,
        title: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Flexible(
              child: Text(
                'Kênh người bán',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: AppTypography.headingMedium.copyWith(fontSize: 20),
              ),
            ),
            const SizedBox(width: 8),
            const RoleBadgePill.seller(label: 'Shop', showIcon: true),
          ],
        ),
        actions: [
          RetroHeaderIconButton(
            icon: Icons.history_edu_outlined,
            tooltip: 'Sổ cái ví',
            onPressed: () => _navigateAndRefresh(AppRoutes.sellerWallet),
          ),
          const SizedBox(width: 4),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('btn_create_new_listing'),
        backgroundColor: AppColors.ctaTerracotta,
        foregroundColor: AppColors.textLight,
        elevation: 3,
        shape: const StadiumBorder(),
        icon: const Icon(Icons.add_rounded),
        label: const Text(
          'Đăng bán mới',
          style: TextStyle(fontWeight: FontWeight.w700),
        ),
        onPressed: () => _navigateAndRefresh(AppRoutes.sellerCreateListing),
      ),
      body: SafeArea(
        child: RefreshIndicator(
          color: AppColors.ctaTerracotta,
          onRefresh: () =>
              ref.read(sellerHubViewModelProvider).refresh(force: true),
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
                  .read(sellerHubViewModelProvider)
                  .loadDashboard(force: true),
            ),
            empty: (msg) => RetroEmptyStateView(
              title: 'Chưa có thông tin',
              message: msg ?? 'Không có thông tin bảng điều khiển.',
              icon: Icons.storefront_outlined,
              actionLabel: 'Tải lại',
              onAction: () => ref
                  .read(sellerHubViewModelProvider)
                  .loadDashboard(force: true),
            ),
            success: (data) => _buildHubContent(
              data,
              vm,
              sellerUserId: currentUser?.id,
              sellerDisplayName: currentUser?.displayName,
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildHubContent(
    SellerDashboardModel data,
    SellerHubViewModel vm, {
    int? sellerUserId,
    String? sellerDisplayName,
  }) {
    final displayTitle = (sellerDisplayName != null &&
            sellerDisplayName.trim().isNotEmpty)
        ? sellerDisplayName.trim()
        : data.shopName;

    final liveAuctionsCount = vm.hasLoadedAuctions
        ? vm.liveAuctionsCount
        : data.activeAuctionsCount;

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
      children: [
        // 1. Wallet & Trust Spotlight Card
        _buildWalletAndTrustCard(data, displayTitle: displayTitle),
        if (data.availableBalance < 0) ...[
          const SizedBox(height: 12),
          _buildNegativeBalanceBanner(),
        ],
        const SizedBox(height: 18),

        // 2. Quick 4-Stat Grid (Đơn cần xử lý, Đang bán, Đã bán hết, Đấu giá đang chạy)
        const RetroSectionHeader(
          title: 'Tổng quan hoạt động',
          subtitle: 'Chạm vào từng ô để mở danh sách chi tiết',
          icon: Icons.insights_rounded,
          iconColor: AppColors.ctaTerracotta,
        ),
        const SizedBox(height: 12),
        _buildFourStatsGrid(data, liveAuctionsCount: liveAuctionsCount),
        const SizedBox(height: 18),

        // 3. Khối "Quản lý Đơn bán" (4 ô lối tắt + Xem tất cả)
        _buildShortcutCategoryCard(
          key: const Key('card_seller_orders_management'),
          title: 'Quản lý Đơn bán',
          headerIcon: Icons.receipt_long_outlined,
          headerIconColor: AppColors.ctaTerracotta,
          onViewAll: () => _navigateAndRefresh(
            AppRoutes.sellerOrdersPath('PREPARING'),
          ),
          items: [
            _ShortcutTileData(
              key: const Key('shortcut_order_preparing'),
              icon: Icons.inventory_2_outlined,
              label: 'Chuẩn bị đơn',
              count: data.preparingCount,
              accentColor: AppColors.ctaTerracotta,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerOrdersPath('PREPARING'),
              ),
            ),
            _ShortcutTileData(
              key: const Key('shortcut_order_shipping'),
              icon: Icons.local_shipping_outlined,
              label: 'Theo dõi đơn',
              count: data.shippingCount,
              accentColor: AppColors.pineDeep,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerOrdersPath('SHIPPING'),
              ),
            ),
            _ShortcutTileData(
              key: const Key('shortcut_order_completed'),
              icon: Icons.task_alt_rounded,
              label: 'Đơn đã bán',
              count: data.completedCount,
              accentColor: AppColors.verifiedLeaf,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerOrdersPath('COMPLETED'),
              ),
            ),
            _ShortcutTileData(
              key: const Key('shortcut_order_cancelled_dispute'),
              icon: Icons.report_problem_outlined,
              label: 'Hủy / Khiếu nại',
              count: data.cancelledOrDisputedOrdersCount,
              accentColor: AppColors.priceCrimson,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerOrdersPath('CANCELLED'),
              ),
            ),
          ],
        ),
        const SizedBox(height: 16),

        // 4. Khối "Quản lý Đấu giá" (4 ô lối tắt + Xem tất cả)
        _buildShortcutCategoryCard(
          key: const Key('card_seller_auctions_management'),
          title: 'Quản lý Đấu giá',
          headerIcon: Icons.gavel_rounded,
          headerIconColor: AppColors.pineDeep,
          onViewAll: () => _navigateAndRefresh(
            AppRoutes.sellerAuctionsPath(tabIndex: 0),
          ),
          items: [
            _ShortcutTileData(
              key: const Key('shortcut_auction_scheduled'),
              icon: Icons.schedule_rounded,
              label: 'Chờ mở phiên',
              count: vm.scheduledAuctionsCount,
              accentColor: AppColors.ctaTerracotta,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerAuctionsPath(tabIndex: 0),
              ),
            ),
            _ShortcutTileData(
              key: const Key('shortcut_auction_live'),
              icon: Icons.podcasts_rounded,
              label: 'Đang chạy',
              count: liveAuctionsCount,
              accentColor: AppColors.priceCrimson,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerAuctionsPath(tabIndex: 1),
              ),
            ),
            _ShortcutTileData(
              key: const Key('shortcut_auction_pending'),
              icon: Icons.hourglass_top_rounded,
              label: 'Chờ duyệt',
              count: vm.pendingAuctionsCount,
              accentColor: AppColors.primaryVintageBrown,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerAuctionsPath(tabIndex: 2),
              ),
            ),
            _ShortcutTileData(
              key: const Key('shortcut_auction_ended'),
              icon: Icons.history_rounded,
              label: 'Đã kết thúc',
              count: vm.endedAuctionsCount,
              accentColor: AppColors.pineDeep,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerAuctionsPath(tabIndex: 3),
              ),
            ),
          ],
        ),
        const SizedBox(height: 20),

        // 5. Khối "Tiện ích cửa hàng"
        const RetroSectionHeader(
          title: 'Tiện ích cửa hàng',
          icon: Icons.storefront_outlined,
          iconColor: AppColors.pineDeep,
        ),
        const SizedBox(height: 10),
        _buildStoreUtilitiesMenu(
          data,
          liveAuctionsCount: liveAuctionsCount,
          sellerUserId: sellerUserId,
        ),
      ],
    );
  }

  Widget _buildWalletAndTrustCard(
    SellerDashboardModel data, {
    required String displayTitle,
  }) {
    final slugLabel = data.shopSlug != null && data.shopSlug!.isNotEmpty
        ? '@${data.shopSlug}'
        : null;

    return RetroPineSpotlightContainer(
      padding: const EdgeInsets.all(18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Header: Shop identity + Wallet Ledger button
          Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: AppColors.creamBadgeBg.withValues(alpha: 0.16),
                  border: Border.all(
                    color: AppColors.creamBadgeBg.withValues(alpha: 0.35),
                  ),
                ),
                child: const Icon(
                  Icons.storefront_rounded,
                  color: AppColors.creamBadgeBg,
                  size: 20,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      displayTitle,
                      style: AppTypography.headingSmall.copyWith(
                        color: AppColors.textLight,
                        fontSize: 16,
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    if (slugLabel != null)
                      Text(
                        slugLabel,
                        style: AppTypography.caption.copyWith(
                          color: AppColors.creamBadgeBg.withValues(alpha: 0.85),
                          fontSize: 11.5,
                        ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                  ],
                ),
              ),
              OutlinedButton.icon(
                key: const Key('btn_open_wallet_ledger'),
                onPressed: () => _navigateAndRefresh(AppRoutes.sellerWallet),
                style: OutlinedButton.styleFrom(
                  backgroundColor: Colors.white,
                  foregroundColor: const Color(0xFF0F766E),
                  side: BorderSide(
                    color: const Color(0xFF0F766E).withValues(alpha: 0.35),
                    width: 1.2,
                  ),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 11,
                    vertical: 7,
                  ),
                  minimumSize: Size.zero,
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  shape: const StadiumBorder(),
                ),
                icon: const Icon(
                  Icons.account_balance_wallet_outlined,
                  size: 14,
                  color: Color(0xFF0F766E),
                ),
                label: const Text(
                  'Sổ cái ví',
                  style: TextStyle(
                    fontSize: 11.5,
                    fontWeight: FontWeight.w700,
                    color: Color(0xFF0F766E),
                  ),
                ),
              ),
            ],
          ),

          const SizedBox(height: 14),

          // Highlighted Sales Metric: Doanh số
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.14),
              borderRadius: DesignTokens.borderRadiusMd,
              border: Border.all(
                color: AppColors.creamBadgeBg.withValues(alpha: 0.34),
              ),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    const Icon(
                      Icons.trending_up_rounded,
                      size: 16,
                      color: AppColors.creamBadgeBg,
                    ),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        'Doanh số',
                        style: AppTypography.caption.copyWith(
                          color: AppColors.textLight.withValues(alpha: 0.92),
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 8,
                        vertical: 3,
                      ),
                      decoration: BoxDecoration(
                        color: Colors.black.withValues(alpha: 0.18),
                        borderRadius: DesignTokens.borderRadiusFull,
                      ),
                      child: Text(
                        '${data.completedOrdersCount} đơn hoàn thành',
                        style: AppTypography.caption.copyWith(
                          color: AppColors.creamBadgeBg,
                          fontSize: 10.5,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                Text(
                  VndFormatter.format(data.effectiveTotalSales),
                  key: const Key('txt_seller_total_sales'),
                  style: AppTypography.headingMedium.copyWith(
                    color: AppColors.textLight,
                    fontSize: 22,
                    fontWeight: FontWeight.w800,
                  ),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ],
            ),
          ),

          const SizedBox(height: 10),

          // 2 Financial Metrics side-by-side: Số dư khả dụng & Tiền chờ giải ngân
          Row(
            children: [
              Expanded(
                child: Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: data.availableBalance < 0
                        ? AppColors.priceCrimson.withValues(alpha: 0.24)
                        : Colors.white.withValues(alpha: 0.10),
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(
                      color: data.availableBalance < 0
                          ? const Color(0xFFFCA5A5).withValues(alpha: 0.65)
                          : AppColors.creamBadgeBg.withValues(alpha: 0.24),
                    ),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Icon(
                            data.availableBalance < 0
                                ? Icons.warning_amber_rounded
                                : Icons.account_balance_wallet_outlined,
                            size: 14,
                            color: data.availableBalance < 0
                                ? const Color(0xFFFCA5A5)
                                : AppColors.creamBadgeBg,
                          ),
                          const SizedBox(width: 5),
                          Expanded(
                            child: Text(
                              'Số dư khả dụng',
                              style: AppTypography.caption.copyWith(
                                color: AppColors.textLight.withValues(alpha: 0.88),
                                fontSize: 11,
                              ),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 6),
                      Text(
                        VndFormatter.format(data.availableBalance),
                        key: const Key('txt_hub_available_balance'),
                        style: AppTypography.headingMedium.copyWith(
                          color: data.availableBalance < 0
                              ? const Color(0xFFFECACA)
                              : AppColors.textLight,
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                        ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.08),
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(
                      color: AppColors.creamBadgeBg.withValues(alpha: 0.20),
                    ),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          const Icon(
                            Icons.verified_user_outlined,
                            size: 14,
                            color: AppColors.creamBadgeBg,
                          ),
                          const SizedBox(width: 5),
                          Expanded(
                            child: Text(
                              'Tiền chờ giải ngân',
                              style: AppTypography.caption.copyWith(
                                color: AppColors.textLight.withValues(alpha: 0.88),
                                fontSize: 11,
                              ),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 6),
                      Text(
                        VndFormatter.format(data.escrowHeldBalance),
                        style: AppTypography.headingMedium.copyWith(
                          color: AppColors.creamBadgeBg,
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                        ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),

          const SizedBox(height: 12),

          // Trust Score & Shop Rating Strip
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            decoration: BoxDecoration(
              color: Colors.black.withValues(alpha: 0.16),
              borderRadius: DesignTokens.borderRadiusMd,
            ),
            child: Row(
              children: [
                Expanded(
                  child: Row(
                    children: [
                      const Icon(
                        Icons.shield_outlined,
                        size: 16,
                        color: AppColors.creamBadgeBg,
                      ),
                      const SizedBox(width: 6),
                      Flexible(
                        child: Text(
                          'Điểm uy tín: ${data.trustScore.toStringAsFixed(0)}/100',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.textLight,
                            fontWeight: FontWeight.w700,
                            fontSize: 12,
                          ),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ],
                  ),
                ),
                Container(
                  width: 1,
                  height: 16,
                  color: Colors.white.withValues(alpha: 0.22),
                  margin: const EdgeInsets.symmetric(horizontal: 10),
                ),
                Expanded(
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.end,
                    children: [
                      const Icon(
                        Icons.star_rounded,
                        size: 16,
                        color: AppColors.starGold,
                      ),
                      const SizedBox(width: 4),
                      Flexible(
                        child: Text(
                          '${data.averageRating.toStringAsFixed(1)} (${data.reviewCount} đánh giá)',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.creamBadgeBg,
                            fontWeight: FontWeight.w700,
                            fontSize: 12,
                          ),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildNegativeBalanceBanner() {
    return Material(
      key: const Key('banner_hub_negative_balance'),
      color: const Color(0xFFFFF1F2),
      borderRadius: DesignTokens.borderRadiusLg,
      child: InkWell(
        onTap: () => _navigateAndRefresh(AppRoutes.sellerWallet),
        borderRadius: DesignTokens.borderRadiusLg,
        child: Container(
          width: double.infinity,
          padding: const EdgeInsets.all(13),
          decoration: BoxDecoration(
            borderRadius: DesignTokens.borderRadiusLg,
            border: Border.all(
              color: AppColors.priceCrimson.withValues(alpha: 0.42),
              width: 1.1,
            ),
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 32,
                height: 32,
                decoration: const BoxDecoration(
                  color: AppColors.priceCrimsonSoft,
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.error_outline_rounded,
                  color: AppColors.priceCrimson,
                  size: 18,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Số dư ví đang âm do khấu trừ hoàn tiền khiếu nại. Tính năng rút tiền tạm khóa và doanh thu đơn mới sẽ tự động bù trừ.',
                  style: AppTypography.caption.copyWith(
                    color: const Color(0xFF9F1239),
                    fontWeight: FontWeight.w600,
                    fontSize: 12,
                    height: 1.45,
                  ),
                ),
              ),
              const SizedBox(width: 6),
              const Padding(
                padding: EdgeInsets.only(top: 6),
                child: Icon(
                  Icons.chevron_right_rounded,
                  size: 18,
                  color: AppColors.priceCrimson,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildFourStatsGrid(
    SellerDashboardModel data, {
    required int liveAuctionsCount,
  }) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final cardWidth = (constraints.maxWidth - 12) / 2;
        return Wrap(
          spacing: 12,
          runSpacing: 12,
          children: [
            _buildStatTile(
              key: const Key('tile_stat_pending_shipment'),
              width: cardWidth,
              title: 'Đơn cần xử lý',
              subtitle:
                  'Chuẩn bị: ${data.preparingCount} • Theo dõi: ${data.shippingCount}',
              count: data.preparingCount,
              icon: Icons.local_shipping_outlined,
              accentColor: AppColors.ctaTerracotta,
              highlight: data.preparingCount > 0,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerOrdersPath('PREPARING'),
              ),
            ),
            _buildStatTile(
              key: const Key('tile_stat_active_products'),
              width: cardWidth,
              title: 'Đang bán',
              subtitle: 'Sản phẩm còn hàng',
              count: data.activeProductsCount,
              icon: Icons.checkroom_outlined,
              accentColor: AppColors.pineDeep,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerListingsPath('ACTIVE'),
              ),
            ),
            _buildStatTile(
              key: const Key('tile_stat_sold_out_products'),
              width: cardWidth,
              title: 'Đã bán hết',
              subtitle: 'Hết tồn kho / Đã bán',
              count: data.soldOutProductsCount,
              icon: Icons.inventory_2_outlined,
              accentColor: AppColors.primaryVintageBrown,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerListingsPath('SOLD_OUT'),
              ),
            ),
            _buildStatTile(
              key: const Key('tile_stat_active_auctions'),
              width: cardWidth,
              title: 'Đấu giá đang chạy',
              subtitle: 'Phiên đấu giá trực tiếp',
              count: liveAuctionsCount,
              icon: Icons.gavel_rounded,
              accentColor: AppColors.statusWarning,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerAuctionsPath(tabIndex: 1),
              ),
            ),
          ],
        );
      },
    );
  }

  Widget _buildStatTile({
    Key? key,
    required double width,
    required String title,
    required String subtitle,
    required int count,
    required IconData icon,
    required Color accentColor,
    bool highlight = false,
    required VoidCallback onTap,
  }) {
    return Material(
      key: key,
      color: highlight ? AppColors.ctaTerracottaSoft : AppColors.surfaceCard,
      borderRadius: DesignTokens.borderRadiusLg,
      child: InkWell(
        onTap: onTap,
        borderRadius: DesignTokens.borderRadiusLg,
        child: Container(
          width: width,
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            borderRadius: DesignTokens.borderRadiusLg,
            border: Border.all(
              color: highlight
                  ? AppColors.priceCrimsonBorder
                  : AppColors.borderWarm,
              width: highlight ? 1.2 : 1.0,
            ),
            boxShadow: DesignTokens.cardElevation,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Container(
                    width: 38,
                    height: 38,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: accentColor.withValues(alpha: 0.12),
                    ),
                    child: Icon(icon, size: 20, color: accentColor),
                  ),
                  Text(
                    '$count',
                    style: AppTypography.headingMedium.copyWith(
                      color: highlight ? accentColor : AppColors.textCharcoal,
                      fontSize: 24,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Text(
                title,
                style: AppTypography.labelStrong.copyWith(
                  color: AppColors.textCharcoal,
                  fontSize: 13.5,
                ),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
              const SizedBox(height: 2),
              Text(
                subtitle,
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                  fontSize: 11,
                ),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildShortcutCategoryCard({
    Key? key,
    required String title,
    required IconData headerIcon,
    required Color headerIconColor,
    required VoidCallback onViewAll,
    required List<_ShortcutTileData> items,
  }) {
    return Container(
      key: key,
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusBanner,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 12, 10, 10),
            child: Row(
              children: [
                Container(
                  width: 30,
                  height: 30,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: headerIconColor.withValues(alpha: 0.12),
                  ),
                  child: Icon(headerIcon, size: 17, color: headerIconColor),
                ),
                const SizedBox(width: 9),
                Expanded(
                  child: Text(
                    title,
                    style: AppTypography.headingSmall.copyWith(
                      fontSize: 15.5,
                      color: AppColors.textCharcoal,
                    ),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                InkWell(
                  onTap: onViewAll,
                  borderRadius: DesignTokens.borderRadiusFull,
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 6,
                      vertical: 4,
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          'Xem tất cả',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.pineDeep,
                            fontWeight: FontWeight.w700,
                            fontSize: 12,
                          ),
                        ),
                        const SizedBox(width: 2),
                        const Icon(
                          Icons.chevron_right_rounded,
                          size: 17,
                          color: AppColors.pineDeep,
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
          const Divider(height: 1, color: AppColors.borderSubtle),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 10),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: items
                  .map((item) => Expanded(child: _buildShortcutTile(item)))
                  .toList(),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildShortcutTile(_ShortcutTileData item) {
    final hasCount = item.count > 0;
    final badgeLabel = item.count > 99 ? '99+' : '${item.count}';

    return InkWell(
      key: item.key,
      onTap: item.onTap,
      borderRadius: DesignTokens.borderRadiusMd,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 3, vertical: 6),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Stack(
              clipBehavior: Clip.none,
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(
                    color: item.accentColor.withValues(alpha: 0.11),
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(
                      color: hasCount
                          ? item.accentColor.withValues(alpha: 0.35)
                          : AppColors.borderSubtle,
                    ),
                  ),
                  child: Icon(
                    item.icon,
                    size: 21,
                    color: item.accentColor,
                  ),
                ),
                Positioned(
                  top: -6,
                  right: -8,
                  child: Container(
                    constraints: const BoxConstraints(minWidth: 20),
                    padding: const EdgeInsets.symmetric(
                      horizontal: 5,
                      vertical: 2,
                    ),
                    decoration: BoxDecoration(
                      color: hasCount
                          ? item.accentColor
                          : AppColors.surfaceWarm,
                      borderRadius: DesignTokens.borderRadiusFull,
                      border: Border.all(
                        color: hasCount
                            ? AppColors.surfaceCard
                            : AppColors.borderWarm,
                        width: 1.4,
                      ),
                    ),
                    child: Text(
                      badgeLabel,
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        fontSize: 10,
                        fontWeight: FontWeight.w800,
                        color: hasCount
                            ? AppColors.textLight
                            : AppColors.textMuted,
                        height: 1.1,
                      ),
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Text(
              item.label,
              textAlign: TextAlign.center,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: AppTypography.caption.copyWith(
                color: AppColors.textCharcoal,
                fontSize: 11.5,
                fontWeight: FontWeight.w600,
                height: 1.25,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildStoreUtilitiesMenu(
    SellerDashboardModel data, {
    required int liveAuctionsCount,
    int? sellerUserId,
  }) {
    return Container(
      decoration: BoxDecoration(
        borderRadius: DesignTokens.borderRadiusBanner,
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Material(
        color: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
          side: const BorderSide(color: AppColors.borderWarm),
        ),
        clipBehavior: Clip.antiAlias,
        child: Column(
          children: [
            _buildMenuTile(
              icon: Icons.inventory_2_outlined,
              iconColor: AppColors.pineDeep,
              title: 'Quản lý sản phẩm của tôi',
              subtitle:
                  'Đang bán (${data.activeProductsCount}) • Tạm ẩn (${data.hiddenProductsCount}) • Đấu giá ($liveAuctionsCount)',
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerListingsPath('ALL'),
              ),
            ),
            const Divider(height: 1, indent: 66, color: AppColors.borderSubtle),
            _buildMenuTile(
              icon: Icons.account_balance_wallet_outlined,
              iconColor: AppColors.primaryVintageBrown,
              title: 'Sổ cái ví & Doanh thu',
              subtitle:
                  'Doanh số hoàn thành: ${VndFormatter.format(data.effectiveTotalSales)} (${data.completedOrdersCount} đơn)',
              onTap: () => _navigateAndRefresh(AppRoutes.sellerWallet),
            ),
            if (sellerUserId != null && sellerUserId > 0) ...[
              const Divider(
                height: 1,
                indent: 66,
                color: AppColors.borderSubtle,
              ),
              _buildMenuTile(
                icon: Icons.storefront_outlined,
                iconColor: AppColors.pineDeep,
                title: 'Xem gian hàng công khai',
                subtitle: 'Xem tiệm đồ si của bạn từ góc nhìn người mua',
                onTap: () => context.push(
                  AppRoutes.sellerStorefrontPath(sellerUserId),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _buildMenuTile({
    required IconData icon,
    required Color iconColor,
    required String title,
    required String subtitle,
    required VoidCallback onTap,
  }) {
    return Material(
      type: MaterialType.transparency,
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
        leading: Container(
          width: 40,
          height: 40,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: iconColor.withValues(alpha: 0.10),
          ),
          child: Icon(icon, color: iconColor, size: 20),
        ),
        title: Text(
          title,
          style: AppTypography.labelStrong.copyWith(fontSize: 14),
        ),
        subtitle: Text(
          subtitle,
          style: AppTypography.caption.copyWith(color: AppColors.textMuted),
        ),
        trailing: const Icon(
          Icons.chevron_right_rounded,
          color: AppColors.textMuted,
        ),
        onTap: onTap,
      ),
    );
  }
}

class _ShortcutTileData {
  final Key? key;
  final IconData icon;
  final String label;
  final int count;
  final Color accentColor;
  final VoidCallback onTap;

  const _ShortcutTileData({
    this.key,
    required this.icon,
    required this.label,
    required this.count,
    required this.accentColor,
    required this.onTap,
  });
}
