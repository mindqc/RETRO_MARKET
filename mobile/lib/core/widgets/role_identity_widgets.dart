import 'package:flutter/material.dart';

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

/// Slim banner placed directly beneath the AppBar on Order Detail and Dispute Detail screens
/// so the user immediately knows whether they are acting as Buyer or Seller (Shop).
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
    final String primaryText = isSeller
        ? 'Bạn đang xem với vai trò: Người bán (Shop)'
        : 'Bạn đang xem với vai trò: Người mua';

    final String trimmedCounterparty = counterpartyName?.trim() ?? '';
    final String effectiveCounterpartyLabel = counterpartyLabel ??
        (isSeller ? 'Khách mua' : 'Shop');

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
            child: Icon(style.icon, size: 14, color: style.foreground),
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
