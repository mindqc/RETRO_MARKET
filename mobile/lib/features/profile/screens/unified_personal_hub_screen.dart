import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/theme/seasonal_decor_provider.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/izithrift_global_app_bar.dart';
import '../../../core/widgets/izithrift_logo.dart';
import '../../../core/widgets/retro_design_primitives.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../viewmodels/profile_view_model.dart';

/// M-PF-01: Unified Personal Hub Screen (Profile Tab: /profile)
/// Clean soft-white (#FAFAFA) design preserving Deep Pine Green & Terracotta brand tokens.
class UnifiedPersonalHubScreen extends ConsumerStatefulWidget {
  const UnifiedPersonalHubScreen({super.key});

  @override
  ConsumerState<UnifiedPersonalHubScreen> createState() =>
      _UnifiedPersonalHubScreenState();
}

class _UnifiedPersonalHubScreenState
    extends ConsumerState<UnifiedPersonalHubScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (ref.read(authViewModelProvider).isAuthenticated) {
        ref.read(profileViewModelProvider).loadProfileSummary();
      }
    });
  }

  Future<void> _reloadProfile() async {
    if (ref.read(authViewModelProvider).isAuthenticated) {
      await ref.read(profileViewModelProvider).loadProfileSummary();
    }
  }

  @override
  Widget build(BuildContext context) {
    final authVm = ref.watch(authViewModelProvider);
    final profileVm = ref.watch(profileViewModelProvider);
    final isSeasonal = ref.watch(seasonalDecorProvider);

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: const IzithriftGlobalAppBar(
        activeDestination: IzithriftUpperNavDestination.profile,
      ),
      body: RetroAmbientSnowflakes(
        enabled: isSeasonal,
        child: SafeArea(
          child: RefreshIndicator(
            color: AppColors.ctaTerracotta,
            onRefresh: _reloadProfile,
            child: SingleChildScrollView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(
                DesignTokens.spaceLg,
                DesignTokens.spaceMd,
                DesignTokens.spaceLg,
                DesignTokens.space2xl,
              ),
              child: authVm.isAuthenticated
                  ? _buildAuthenticatedHub(authVm, profileVm)
                  : _buildGuestPrompt(),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildGuestPrompt() {
    return Column(
      children: [
        const SizedBox(height: DesignTokens.spaceXl),
        RetroSectionContainer(
          padding: const EdgeInsets.all(DesignTokens.space2xl),
          child: Column(
            children: [
              const IzithriftLogo.iconOnly(iconSize: 72),
              const SizedBox(height: DesignTokens.spaceLg),
              Text(
                'Tham gia cộng đồng izithrift',
                textAlign: TextAlign.center,
                style: AppTypography.headingLarge.copyWith(
                  color: AppColors.pineDeep,
                ),
              ),
              const SizedBox(height: DesignTokens.spaceSm),
              Text(
                'Đăng nhập để quản lý hồ sơ, sổ địa chỉ nhận hàng, theo dõi đơn mua và mở Kênh người bán của riêng bạn.',
                textAlign: TextAlign.center,
                style: AppTypography.bodyMedium.copyWith(
                  color: AppColors.textMuted,
                  height: 1.5,
                ),
              ),
              const SizedBox(height: DesignTokens.spaceXl),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.pineDeep,
                    foregroundColor: AppColors.textLight,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    shape: const StadiumBorder(),
                  ),
                  onPressed: () => context.push(AppRoutes.login),
                  child: const Text(
                    'Đăng nhập / Đăng ký',
                    style: TextStyle(fontWeight: FontWeight.w700),
                  ),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildAuthenticatedHub(
    AuthViewModel authVm,
    ProfileViewModel profileVm,
  ) {
    final summary = profileVm.profileSummary;
    final user = summary?.user ?? authVm.currentUser!;
    final sellerProfile = user.sellerProfile;
    final bio = user.profile?.bio?.trim();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        // 1. User Profile Card (Avatar, Display Name, Bio, Trust Score) + 2 Management Actions
        Container(
          padding: const EdgeInsets.all(DesignTokens.spaceLg),
          decoration: BoxDecoration(
            color: AppColors.surfaceCard,
            borderRadius: DesignTokens.borderRadiusBanner,
            border: Border.all(color: AppColors.borderWarm),
            boxShadow: DesignTokens.cardElevation,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  _buildAvatar(user.profile?.avatarUrl, user.displayName),
                  const SizedBox(width: DesignTokens.spaceMd),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          user.displayName,
                          style: AppTypography.headingSmall.copyWith(
                            color: AppColors.pineDeep,
                            fontSize: 18,
                          ),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                        const SizedBox(height: 2),
                        Text(
                          sellerProfile?.shopSlug != null &&
                                  sellerProfile!.shopSlug!.isNotEmpty
                              ? '@${sellerProfile.shopSlug} • ${user.email}'
                              : user.email,
                          style: AppTypography.caption.copyWith(
                            color: AppColors.textMuted,
                          ),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                        const SizedBox(height: 8),
                        Wrap(
                          spacing: 8,
                          runSpacing: 6,
                          crossAxisAlignment: WrapCrossAlignment.center,
                          children: [
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 9,
                                vertical: 4,
                              ),
                              decoration: BoxDecoration(
                                color: AppColors.verifiedLeafBg,
                                borderRadius: DesignTokens.borderRadiusFull,
                                border: Border.all(
                                  color: AppColors.pineDeep
                                      .withValues(alpha: 0.2),
                                ),
                              ),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  const Icon(
                                    Icons.verified_user_outlined,
                                    size: 13,
                                    color: AppColors.pineDeep,
                                  ),
                                  const SizedBox(width: 4),
                                  Text(
                                    'Uy tín: ${sellerProfile?.trustScore.toStringAsFixed(0) ?? '100'} điểm',
                                    style: AppTypography.caption.copyWith(
                                      fontWeight: FontWeight.w700,
                                      color: AppColors.pineDeep,
                                      fontSize: 11,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            if ((sellerProfile?.reviewCount ?? 0) > 0)
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 8,
                                  vertical: 4,
                                ),
                                decoration: BoxDecoration(
                                  color: AppColors.creamBadgeSoft,
                                  borderRadius: DesignTokens.borderRadiusFull,
                                  border: Border.all(
                                    color: AppColors.creamBadgeBorder,
                                  ),
                                ),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    const Icon(
                                      Icons.star_rounded,
                                      size: 13,
                                      color: AppColors.starGold,
                                    ),
                                    const SizedBox(width: 3),
                                    Text(
                                      '${sellerProfile!.averageRating.toStringAsFixed(1)} (${sellerProfile.reviewCount})',
                                      style: AppTypography.caption.copyWith(
                                        fontWeight: FontWeight.w700,
                                        color: AppColors.creamBadgeText,
                                        fontSize: 11,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              if (bio != null && bio.isNotEmpty) ...[
                const SizedBox(height: 12),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 10,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.canvasParchment,
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(color: AppColors.borderSubtle),
                  ),
                  child: Text(
                    bio,
                    style: AppTypography.bodySmall.copyWith(
                      color: AppColors.textCharcoal,
                      height: 1.4,
                    ),
                    maxLines: 3,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
              const SizedBox(height: 14),
              const Divider(height: 1, color: AppColors.borderSubtle),
              const SizedBox(height: 12),

              // 2 Core Profile Management Actions: Chỉnh sửa hồ sơ & Sổ địa chỉ nhận hàng
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      key: const Key('btn_profile_edit'),
                      onPressed: () async {
                        await context.push(AppRoutes.editProfile);
                        await _reloadProfile();
                      },
                      icon: const Icon(Icons.edit_outlined, size: 16),
                      label: const Text(
                        'Chỉnh sửa hồ sơ',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontSize: 12.5,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      style: OutlinedButton.styleFrom(
                        foregroundColor: AppColors.pineDeep,
                        side: const BorderSide(color: AppColors.pineDeep),
                        padding: const EdgeInsets.symmetric(
                          horizontal: 10,
                          vertical: 10,
                        ),
                        shape: const StadiumBorder(),
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: OutlinedButton.icon(
                      key: const Key('btn_profile_addresses'),
                      onPressed: () => context.push(AppRoutes.addresses),
                      icon: const Icon(Icons.location_on_outlined, size: 16),
                      label: const Text(
                        'Sổ địa chỉ',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontSize: 12.5,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      style: OutlinedButton.styleFrom(
                        foregroundColor: AppColors.ctaTerracotta,
                        side: const BorderSide(color: AppColors.ctaTerracotta),
                        padding: const EdgeInsets.symmetric(
                          horizontal: 10,
                          vertical: 10,
                        ),
                        shape: const StadiumBorder(),
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),

        const SizedBox(height: DesignTokens.spaceLg),

        // 2. Prominent Entry #1: Kênh người bán (Seller Dashboard)
        Material(
          color: Colors.transparent,
          child: InkWell(
            key: const Key('entry_seller_dashboard'),
            onTap: () async {
              await context.push(AppRoutes.sellerHub);
              await _reloadProfile();
            },
            borderRadius: DesignTokens.borderRadiusBanner,
            child: RetroPineSpotlightContainer(
              padding: const EdgeInsets.all(DesignTokens.spaceLg),
              child: Row(
                children: [
                  Container(
                    width: 48,
                    height: 48,
                    decoration: BoxDecoration(
                      color: AppColors.creamBadgeBg.withValues(alpha: 0.16),
                      shape: BoxShape.circle,
                      border: Border.all(
                        color: AppColors.creamBadgeBg.withValues(alpha: 0.35),
                      ),
                    ),
                    child: const Icon(
                      Icons.storefront_rounded,
                      color: AppColors.creamBadgeBg,
                      size: 24,
                    ),
                  ),
                  const SizedBox(width: DesignTokens.spaceMd),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Kênh người bán',
                          style: AppTypography.headingSmall.copyWith(
                            color: AppColors.textLight,
                            fontSize: 16.5,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          'Khả dụng: ${VndFormatter.format(sellerProfile?.walletBalance ?? 0)} • Tạm giữ an toàn: ${VndFormatter.format(sellerProfile?.escrowHeldBalance ?? 0)}',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.creamBadgeBg,
                            fontSize: 11.5,
                            fontWeight: FontWeight.w600,
                          ),
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 8),
                  Container(
                    padding: const EdgeInsets.all(7),
                    decoration: BoxDecoration(
                      color: Colors.white.withValues(alpha: 0.16),
                      shape: BoxShape.circle,
                    ),
                    child: const Icon(
                      Icons.arrow_forward_rounded,
                      color: AppColors.creamBadgeBg,
                      size: 18,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),

        const SizedBox(height: DesignTokens.spaceMd),

        // 3. Prominent Entry #2: Đơn mua của tôi
        Container(
          decoration: BoxDecoration(
            color: AppColors.surfaceCard,
            borderRadius: DesignTokens.borderRadiusBanner,
            border: Border.all(color: AppColors.borderWarm),
            boxShadow: DesignTokens.cardElevation,
          ),
          child: Column(
            children: [
              InkWell(
                key: const Key('entry_my_orders'),
                borderRadius: const BorderRadius.vertical(
                  top: Radius.circular(DesignTokens.radiusBanner),
                ),
                onTap: () => context.push(AppRoutes.myOrders),
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 14, 14, 12),
                  child: Row(
                    children: [
                      Container(
                        width: 42,
                        height: 42,
                        decoration: BoxDecoration(
                          color: AppColors.ctaTerracottaSoft,
                          shape: BoxShape.circle,
                          border: Border.all(
                            color: AppColors.priceCrimsonBorder,
                          ),
                        ),
                        child: const Icon(
                          Icons.shopping_bag_outlined,
                          color: AppColors.ctaTerracotta,
                          size: 21,
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Đơn mua của tôi',
                              style: AppTypography.headingSmall.copyWith(
                                color: AppColors.textCharcoal,
                                fontSize: 16,
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              'Theo dõi thanh toán, vận chuyển & đánh giá',
                              style: AppTypography.caption.copyWith(
                                color: AppColors.textMuted,
                              ),
                            ),
                          ],
                        ),
                      ),
                      Text(
                        'Xem tất cả',
                        style: AppTypography.caption.copyWith(
                          color: AppColors.ctaTerracotta,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      const Icon(
                        Icons.chevron_right_rounded,
                        size: 18,
                        color: AppColors.ctaTerracotta,
                      ),
                    ],
                  ),
                ),
              ),
              const Divider(height: 1, color: AppColors.borderSubtle),
              Padding(
                padding: const EdgeInsets.symmetric(
                  vertical: DesignTokens.spaceMd,
                  horizontal: DesignTokens.spaceXs,
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceAround,
                  children: [
                    _buildOrderStatusItem(
                      label: 'Chờ thanh toán',
                      count: summary?.pendingPaymentCount ?? 0,
                      icon: Icons.payment_outlined,
                      onTap: () => context.push(
                        AppRoutes.myPurchasesPath('PENDING_PAYMENT'),
                      ),
                    ),
                    _buildOrderStatusItem(
                      label: 'Chờ giao',
                      count: (summary?.paidCount ?? 0) +
                          (summary?.preparingCount ?? 0),
                      icon: Icons.inventory_2_outlined,
                      onTap: () => context.push(
                        AppRoutes.myPurchasesPath('PAID'),
                      ),
                    ),
                    _buildOrderStatusItem(
                      label: 'Đang giao',
                      count: summary?.shippedCount ?? 0,
                      icon: Icons.local_shipping_outlined,
                      onTap: () => context.push(
                        AppRoutes.myPurchasesPath('SHIPPED'),
                      ),
                    ),
                    _buildOrderStatusItem(
                      label: 'Khiếu nại',
                      count: summary?.disputedCount ?? 0,
                      icon: Icons.report_problem_outlined,
                      badgeColor: AppColors.statusDanger,
                      onTap: () => context.push(AppRoutes.myOrders),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),

        const SizedBox(height: DesignTokens.spaceXl),

        // 4. Clean Secondary Account Utilities
        const RetroSectionHeader(
          title: 'Tiện ích tài khoản',
          icon: Icons.tune_rounded,
          iconColor: AppColors.pineDeep,
        ),
        const SizedBox(height: DesignTokens.spaceSm),
        Container(
          decoration: BoxDecoration(
            borderRadius: DesignTokens.borderRadiusLg,
            boxShadow: DesignTokens.cardElevation,
          ),
          child: Material(
            color: AppColors.surfaceCard,
            shape: RoundedRectangleBorder(
              borderRadius: DesignTokens.borderRadiusLg,
              side: const BorderSide(color: AppColors.borderWarm),
            ),
            clipBehavior: Clip.antiAlias,
            child: Column(
              children: [
                _buildMenuItem(
                  icon: Icons.location_on_outlined,
                  title: 'Sổ địa chỉ nhận hàng',
                  subtitle: 'Thêm, sửa, xóa và chọn địa chỉ giao mặc định',
                  onTap: () => context.push(AppRoutes.addresses),
                ),
                const Divider(
                  height: 1,
                  indent: 66,
                  color: AppColors.borderSubtle,
                ),
                _buildMenuItem(
                  icon: Icons.gavel_rounded,
                  title: 'Phiên đấu giá của tôi',
                  subtitle: 'Theo dõi lượt trả giá và phiên đã thắng',
                  onTap: () => context.push(AppRoutes.myAuctions),
                ),
                const Divider(
                  height: 1,
                  indent: 66,
                  color: AppColors.borderSubtle,
                ),
                _buildMenuItem(
                  icon: Icons.favorite_border_rounded,
                  title: 'Món đồ đã thích (${summary?.favoritesCount ?? 0})',
                  subtitle: 'Danh sách yêu thích và tiệm đang theo dõi',
                  onTap: () => context.push(AppRoutes.favorites),
                ),
                const Divider(
                  height: 1,
                  indent: 66,
                  color: AppColors.borderSubtle,
                ),
                _buildMenuItem(
                  icon: Icons.settings_outlined,
                  title: 'Cài đặt ứng dụng & Bảo mật',
                  subtitle: 'Đổi mật khẩu, giao diện và đăng xuất',
                  onTap: () => context.push(AppRoutes.settings),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildAvatar(String? url, String displayName) {
    if (url != null && url.isNotEmpty) {
      return Container(
        padding: const EdgeInsets.all(2),
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          border: Border.all(color: AppColors.starGold, width: 1.5),
        ),
        child: ClipOval(
          child: CachedNetworkImage(
            imageUrl: url,
            width: 60,
            height: 60,
            fit: BoxFit.cover,
            errorWidget: (_, _, _) => _buildFallbackAvatar(displayName),
          ),
        ),
      );
    }
    return _buildFallbackAvatar(displayName);
  }

  Widget _buildFallbackAvatar(String name) {
    final initial = name.isNotEmpty ? name[0].toUpperCase() : 'U';
    return Container(
      width: 62,
      height: 62,
      decoration: BoxDecoration(
        gradient: const RadialGradient(
          colors: [
            AppColors.categoryCircleStart,
            AppColors.categoryCircleEnd,
          ],
        ),
        shape: BoxShape.circle,
        border: Border.all(color: AppColors.pineDeep.withValues(alpha: 0.25)),
      ),
      child: Center(
        child: Text(
          initial,
          style: AppTypography.headingMedium.copyWith(
            color: AppColors.pineDeep,
          ),
        ),
      ),
    );
  }

  Widget _buildOrderStatusItem({
    required String label,
    required int count,
    required IconData icon,
    Color? badgeColor,
    required VoidCallback onTap,
  }) {
    return InkWell(
      onTap: onTap,
      borderRadius: DesignTokens.borderRadiusMd,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
        child: Column(
          children: [
            Badge(
              isLabelVisible: count > 0,
              label: Text('$count'),
              backgroundColor: badgeColor ?? AppColors.ctaTerracotta,
              child: Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(
                  color: AppColors.primaryForestGreenLight,
                  shape: BoxShape.circle,
                  border: Border.all(color: AppColors.borderWarm),
                ),
                child: Icon(icon, size: 20, color: AppColors.pineDeep),
              ),
            ),
            const SizedBox(height: 6),
            Text(
              label,
              style: AppTypography.caption.copyWith(
                fontSize: 11,
                fontWeight: FontWeight.w600,
                color: AppColors.textCharcoal,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildMenuItem({
    required IconData icon,
    required String title,
    String? subtitle,
    required VoidCallback onTap,
  }) {
    return ListTile(
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
      leading: Container(
        width: 38,
        height: 38,
        decoration: const BoxDecoration(
          color: AppColors.primaryForestGreenLight,
          shape: BoxShape.circle,
        ),
        child: Icon(icon, color: AppColors.pineDeep, size: 19),
      ),
      title: Text(
        title,
        style: AppTypography.bodyMedium.copyWith(fontWeight: FontWeight.w700),
      ),
      subtitle: subtitle != null
          ? Text(
              subtitle,
              style: AppTypography.caption.copyWith(color: AppColors.textMuted),
            )
          : null,
      trailing: const Icon(
        Icons.chevron_right_rounded,
        size: 20,
        color: AppColors.textMuted,
      ),
      onTap: onTap,
    );
  }
}
