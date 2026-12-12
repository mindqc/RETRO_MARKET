import 'package:flutter/material.dart';

import '../theme/app_colors.dart';
import '../theme/app_typography.dart';
import '../theme/design_tokens.dart';

/// Distinguishes Buyer vs. Seller perspective clearly across orders, disputes,
/// and notifications with dedicated Blue (Buyer) and Deep Amber (Seller) palettes.
enum UserPerspectiveRole {
  buyer,
  seller,
}

/// Standardized color and icon palette for Buyer vs. Seller role identity.
class RoleIdentityStyle {
  final Color foreground;
  final Color background;
  final Color border;
  final IconData icon;

  const RoleIdentityStyle({
    required this.foreground,
    required this.background,
    required this.border,
    required this.icon,
  });

  static const RoleIdentityStyle buyer = RoleIdentityStyle(
    foreground: Color(0xFF1D4ED8),
    background: Color(0xFFEFF6FF),
    border: Color(0xFFBFDBFE),
    icon: Icons.person_outline_rounded,
  );

  static const RoleIdentityStyle seller = RoleIdentityStyle(
    foreground: Color(0xFFB45309),
    background: Color(0xFFFEF3C7),
    border: Color(0xFFFDE68A),
    icon: Icons.storefront_rounded,
  );

  static RoleIdentityStyle of(UserPerspectiveRole role) {
    return role == UserPerspectiveRole.seller ? seller : buyer;
  }
}

/// Compact pill badge indicating Buyer (`Khách mua` / `Mua hàng`) or Seller (`Shop` / `Bán hàng`).
class RoleBadgePill extends StatelessWidget {
  final UserPerspectiveRole role;
  final String label;
  final bool showIcon;
  final bool isMuted;

  const RoleBadgePill({
    super.key,
    required this.role,
    required this.label,
    this.showIcon = false,
    this.isMuted = false,
  });

  const RoleBadgePill.buyer({
    super.key,
    this.label = 'Khách mua',
    this.showIcon = false,
    this.isMuted = false,
  }) : role = UserPerspectiveRole.buyer;

  const RoleBadgePill.seller({
    super.key,
    this.label = 'Shop',
    this.showIcon = false,
    this.isMuted = false,
  }) : role = UserPerspectiveRole.seller;

  @override
  Widget build(BuildContext context) {
    final style = RoleIdentityStyle.of(role);
    final fg = isMuted ? style.foreground.withValues(alpha: 0.7) : style.foreground;
    final bg = isMuted ? style.background.withValues(alpha: 0.65) : style.background;
    final border = isMuted ? style.border.withValues(alpha: 0.65) : style.border;

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: DesignTokens.borderRadiusFull,
        border: Border.all(color: border, width: 1),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (showIcon) ...[
            Icon(style.icon, size: 11, color: fg),
            const SizedBox(width: 3),
          ],
          Text(
            label,
            style: AppTypography.caption.copyWith(
              fontSize: 10,
              fontWeight: FontWeight.w800,
              color: fg,
              height: 1.2,
            ),
          ),
        ],
      ),
    );
  }
}

/// Top spotlight header container that visually differentiates Buyer (izithrift Pine Green)
/// and Seller (Deep Amber `#B45309` → `#D97706`) directly inside Order & Dispute header cards.
class RoleHeaderSpotlightContainer extends StatelessWidget {
  final UserPerspectiveRole role;
  final Widget child;
  final EdgeInsetsGeometry padding;

  const RoleHeaderSpotlightContainer({
    super.key,
    required this.role,
    required this.child,
    this.padding = const EdgeInsets.all(DesignTokens.spaceLg),
  });

  @override
  Widget build(BuildContext context) {
    final bool isSeller = role == UserPerspectiveRole.seller;
    final List<Color> gradientColors = isSeller
        ? const [Color(0xFFB45309), Color(0xFFD97706)]
        : const [AppColors.pineDeep, AppColors.pineBanner];
    final Color borderColor = isSeller
        ? const Color(0xFFFDE68A).withValues(alpha: 0.35)
        : AppColors.accentVintageGold.withValues(alpha: 0.25);

    return Container(
      padding: padding,
      decoration: BoxDecoration(
        gradient: LinearGradient(
          colors: gradientColors,
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: DesignTokens.borderRadiusBanner,
        border: Border.all(color: borderColor, width: 1),
        boxShadow: DesignTokens.bannerElevation,
      ),
      child: child,
    );
  }
}

/// Compact pill badge displayed inside dark Buyer/Seller spotlight header cards.
class RoleHeaderContextPill extends StatelessWidget {
  final IconData icon;
  final String label;
  final bool uppercase;

  const RoleHeaderContextPill({
    super.key,
    required this.icon,
    required this.label,
    this.uppercase = true,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: 0.18),
        borderRadius: DesignTokens.borderRadiusFull,
        border: Border.all(
          color: Colors.white.withValues(alpha: 0.32),
          width: 0.9,
        ),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 13, color: Colors.white),
          const SizedBox(width: 5),
          Flexible(
            child: Text(
              uppercase ? label.toUpperCase() : label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: AppTypography.caption.copyWith(
                fontSize: 10.5,
                letterSpacing: uppercase ? 0.8 : 0.1,
                fontWeight: FontWeight.w800,
                color: Colors.white,
                height: 1.2,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Optional compact role context bar using friendly consumer-facing wording.
class RoleContextBanner extends StatelessWidget {
  final UserPerspectiveRole role;
  final String? counterpartyLabel;
  final String? counterpartyName;

  const RoleContextBanner({
    super.key,
    required this.role,
    this.counterpartyLabel,
    this.counterpartyName,
  });

  @override
  Widget build(BuildContext context) {
    final style = RoleIdentityStyle.of(role);
    final bool isSeller = role == UserPerspectiveRole.seller;
    final String primaryText =
        isSeller ? 'Đơn khách đặt' : 'Đơn bạn đặt mua';

    final String trimmedCounterparty = counterpartyName?.trim() ?? '';
    final String effectiveCounterpartyLabel = counterpartyLabel ??
        (isSeller ? 'Khách hàng' : 'Mua từ shop');

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
      decoration: BoxDecoration(
        color: style.background,
        border: Border(
          top: BorderSide(color: style.border, width: 0.8),
          bottom: BorderSide(color: style.border, width: 1.1),
        ),
      ),
      child: Row(
        children: [
          Container(
            width: 24,
            height: 24,
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.85),
              shape: BoxShape.circle,
              border: Border.all(color: style.border),
            ),
            child: Icon(
              isSeller ? Icons.storefront_rounded : Icons.shopping_bag_outlined,
              size: 14,
              color: style.foreground,
            ),
          ),
          const SizedBox(width: 9),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  primaryText,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppTypography.caption.copyWith(
                    fontSize: 12,
                    fontWeight: FontWeight.w800,
                    color: style.foreground,
                    height: 1.25,
                  ),
                ),
                if (trimmedCounterparty.isNotEmpty)
                  Text(
                    '$effectiveCounterpartyLabel: $trimmedCounterparty',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppTypography.caption.copyWith(
                      fontSize: 11,
                      fontWeight: FontWeight.w600,
                      color: style.foreground.withValues(alpha: 0.82),
                      height: 1.25,
                    ),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
