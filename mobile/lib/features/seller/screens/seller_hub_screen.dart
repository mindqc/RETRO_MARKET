import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/retro_design_primitives.dart';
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

class _SellerHubScreenState extends ConsumerState<SellerHubScreen>
    with WidgetsBindingObserver {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(sellerHubViewModelProvider).loadDashboard();
    });
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && mounted) {
      ref.read(sellerHubViewModelProvider).refresh();
    }
  }

  Future<void> _navigateAndRefresh(String route) async {
    await context.push(route);
    if (mounted) {
      await ref.read(sellerHubViewModelProvider).refresh();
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
        title: Text(
          'Kênh người bán',
          style: AppTypography.headingMedium.copyWith(fontSize: 20),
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
          onRefresh: () => ref.read(sellerHubViewModelProvider).refresh(),
          child: vm.state.when(
            initial: () => const Center(
              child: CircularProgressIndicator(color: AppColors.pineDeep),
            ),
            loading: () => const Center(
              child: CircularProgressIndicator(color: AppColors.pineDeep),
            ),
            error: (msg, err) => RetroErrorRetryView(
              errorMessage: msg,
              onRetry: () =>
                  ref.read(sellerHubViewModelProvider).loadDashboard(),
            ),
            empty: (msg) => RetroEmptyStateView(
              title: 'Chưa có thông tin',
              message: msg ?? 'Không có thông tin bảng điều khiển.',
              icon: Icons.storefront_outlined,
              actionLabel: 'Tải lại',
              onAction: () =>
                  ref.read(sellerHubViewModelProvider).loadDashboard(),
            ),
            success: (data) => _buildHubContent(
              data,
              sellerUserId: currentUser?.id,
              sellerDisplayName: currentUser?.displayName,
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildHubContent(
    SellerDashboardModel data, {
    int? sellerUserId,
    String? sellerDisplayName,
  }) {
    final displayTitle = (sellerDisplayName != null &&
            sellerDisplayName.trim().isNotEmpty)
        ? sellerDisplayName.trim()
        : data.shopName;

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
      children: [
        // 1. Wallet & Trust Spotlight Card
        _buildWalletAndTrustCard(data, displayTitle: displayTitle),
        const SizedBox(height: 18),

        // 2. Quick 4-Stat Grid (Chờ giao hàng, Đang bán, Đã bán hết, Đấu giá đang chạy)
        const RetroSectionHeader(
          title: 'Tổng quan hoạt động',
          subtitle: 'Chạm vào từng ô để mở danh sách chi tiết',
          icon: Icons.insights_rounded,
          iconColor: AppColors.ctaTerracotta,
        ),
        const SizedBox(height: 12),
        _buildFourStatsGrid(data),
        const SizedBox(height: 20),

        // 3. Quick Create Actions
        Row(
          children: [
            Expanded(
              child: ElevatedButton.icon(
                onPressed: () => _navigateAndRefresh(
                  AppRoutes.sellerCreateListingPath(tab: 'buy_now'),
                ),
                icon: const Icon(Icons.add_circle_outline_rounded, size: 18),
                label: const Text(
                  'Đăng bán đồ',
                  style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.ctaTerracotta,
                  foregroundColor: AppColors.textLight,
                  elevation: 0,
                  padding: const EdgeInsets.symmetric(vertical: 12),
                  shape: const StadiumBorder(),
                ),
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: OutlinedButton.icon(
                key: const Key('btn_create_new_auction'),
                onPressed: () => _navigateAndRefresh(
                  AppRoutes.sellerCreateListingPath(tab: 'auction'),
                ),
                icon: const Icon(Icons.gavel_rounded, size: 18),
                label: const Text(
                  'Tạo đấu giá',
                  style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700),
                ),
                style: OutlinedButton.styleFrom(
                  foregroundColor: AppColors.pineDeep,
                  backgroundColor: AppColors.surfaceCard,
                  side: const BorderSide(color: AppColors.pineDeep, width: 1.2),
                  padding: const EdgeInsets.symmetric(vertical: 12),
                  shape: const StadiumBorder(),
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 22),

        // 4. Seller Management Sections
        const RetroSectionHeader(
          title: 'Quản lý cửa hàng',
          icon: Icons.storefront_outlined,
          iconColor: AppColors.pineDeep,
        ),
        const SizedBox(height: 10),
        _buildManagementMenu(data, sellerUserId: sellerUserId),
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
              OutlinedButton(
                key: const Key('btn_open_wallet_ledger'),
                onPressed: () => _navigateAndRefresh(AppRoutes.sellerWallet),
                style: OutlinedButton.styleFrom(
                  foregroundColor: AppColors.creamBadgeBg,
                  side: BorderSide(
                    color: AppColors.creamBadgeBg.withValues(alpha: 0.55),
                  ),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 11,
                    vertical: 6,
                  ),
                  minimumSize: Size.zero,
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  shape: const StadiumBorder(),
                ),
                child: const Text(
                  'Sổ cái ví',
                  style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700),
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
                    color: Colors.white.withValues(alpha: 0.10),
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(
                      color: AppColors.creamBadgeBg.withValues(alpha: 0.24),
                    ),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          const Icon(
                            Icons.account_balance_wallet_outlined,
                            size: 14,
                            color: AppColors.creamBadgeBg,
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
                        style: AppTypography.headingMedium.copyWith(
                          color: AppColors.textLight,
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

  Widget _buildFourStatsGrid(SellerDashboardModel data) {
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
                  'Chuẩn bị: ${data.ordersToProcessCount} • Đang giao: ${data.shippingOrdersCount}',
              count: data.ordersToProcessCount,
              icon: Icons.local_shipping_outlined,
              accentColor: AppColors.ctaTerracotta,
              highlight: data.ordersToProcessCount > 0,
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
              count: data.activeAuctionsCount,
              icon: Icons.gavel_rounded,
              accentColor: AppColors.statusWarning,
              onTap: () => _navigateAndRefresh(
                AppRoutes.sellerListingsPath('AUCTION'),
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

  Widget _buildManagementMenu(
    SellerDashboardModel data, {
    int? sellerUserId,
  }) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusBanner,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        children: [
          _buildMenuTile(
            icon: Icons.receipt_long_outlined,
            iconColor: AppColors.ctaTerracotta,
            title: 'Quản lý Đơn bán',
            subtitle:
                'Chuẩn bị hàng (${data.ordersToProcessCount}) • Đang giao (${data.shippingOrdersCount}) • Đã giao (${data.deliveredOrdersCount}) • Hoàn thành (${data.completedOrdersCount})',
            onTap: () => _navigateAndRefresh(
              AppRoutes.sellerOrdersPath('PREPARING'),
            ),
          ),
          const Divider(height: 1, indent: 66, color: AppColors.borderSubtle),
          _buildMenuTile(
            icon: Icons.inventory_2_outlined,
            iconColor: AppColors.pineDeep,
            title: 'Quản lý Sản phẩm của tôi',
            subtitle:
                'Đang bán (${data.activeProductsCount}) • Tạm ẩn (${data.hiddenProductsCount}) • Đấu giá (${data.activeAuctionsCount})',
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
            const Divider(height: 1, indent: 66, color: AppColors.borderSubtle),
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
    );
  }

  Widget _buildMenuTile({
    required IconData icon,
    required Color iconColor,
    required String title,
    required String subtitle,
    required VoidCallback onTap,
  }) {
    return ListTile(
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
    );
  }
}
