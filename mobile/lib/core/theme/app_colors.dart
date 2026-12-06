import 'package:flutter/material.dart';

/// Color tokens for RETRO MARKET (izithrift).
///
/// Visual identity: Fresh Bright Emerald & Coral Modern Vintage Marketplace
/// - Scaffold Canvas: Soft Warm White (#FDFCFB)
/// - Surface / Card: Crisp White (#FFFFFF)
/// - Subtle Border: Soft Mint-Mist (#E6ECE9)
/// - Primary Brand: Fresh Emerald Green (#148F68, soft #E6F7F1)
/// - Accent / CTA: Vibrant Coral Orange (#F45D22, soft #FFF1EB)
/// - High-Contrast Text: Deep Charcoal-Pine (#1A2421) on light, Pure White (#FFFFFF) on buttons
class AppColors {
  AppColors._();

  // ---------------------------------------------------------------------------
  // Surfaces & Canvas
  // ---------------------------------------------------------------------------
  /// Base warm-white token.
  static const Color warmIvory = Color(0xFFFDFCFB);

  /// Overall scaffold canvas (#FDFCFB).
  static const Color canvasParchment = Color(0xFFFDFCFB);
  static const Color backgroundGray = Color(0xFFFDFCFB);

  /// Crisp white elevated card & header surface (#FFFFFF).
  static const Color surfaceCard = Color(0xFFFFFFFF);

  /// Soft neutral secondary surface (chips, nested inputs, subtle pills).
  static const Color surfaceWarm = Color(0xFFF5F7F6);

  /// Clean elevated section container surface (#FFFFFF).
  static const Color surfaceSection = Color(0xFFFFFFFF);

  /// Warm vintage gold badge / timer tile fill ("Like New", "95%", "01:24:32").
  static const Color creamBadgeBg = Color(0xFFFFF4E0);
  static const Color creamBadgeSoft = Color(0xFFFFFAF0);
  static const Color creamBadgeBorder = Color(0xFFF2D9A8);
  static const Color creamBadgeText = Color(0xFF1A2421);

  /// Soft emerald-tinted fill for circular category badges.
  static const Color categoryCircleStart = Color(0xFFF2FBF8);
  static const Color categoryCircleEnd = Color(0xFFE6F7F1);

  static const Color surfaceDark = Color(0xFF1A2421);

  // ---------------------------------------------------------------------------
  // Brand Palette (Emerald Primary + Coral CTA)
  // ---------------------------------------------------------------------------
  /// Semantic Primary Brand: Fresh Emerald Green (#148F68 / soft #E6F7F1).
  static const Color primary = Color(0xFF148F68);
  static const Color primarySoft = Color(0xFFE6F7F1);

  /// Primary Brand tonal steps mapped to Fresh Emerald Green (#148F68).
  static const Color pineDeep = Color(0xFF148F68);
  static const Color pineBanner = Color(0xFF148F68);
  static const Color pineBannerLight = Color(0xFF1BA97C);
  static const Color brandPine = Color(0xFF148F68);

  /// Primary Forest Green brand tokens mapped to Fresh Emerald Green (#148F68).
  static const Color primaryForestGreen = Color(0xFF148F68);
  static const Color primaryForestGreenDark = Color(0xFF0E6E4F);
  static const Color primaryForestGreenLight = Color(0xFFE6F7F1);

  /// Semantic Accent / Secondary CTA: Vibrant Coral Orange (#F45D22 / soft #FFF1EB).
  static const Color accent = Color(0xFFF45D22);
  static const Color accentSoft = Color(0xFFFFF1EB);
  static const Color secondary = Color(0xFFF45D22);
  static const Color secondarySoft = Color(0xFFFFF1EB);

  /// Primary CTA tokens mapped to Vibrant Coral Orange (#F45D22).
  static const Color primaryTerracotta = Color(0xFFF45D22);
  static const Color primaryTerracottaDark = Color(0xFFD84A14);
  static const Color ctaTerracotta = Color(0xFFF45D22);
  static const Color ctaTerracottaHover = Color(0xFFD84A14);
  static const Color ctaTerracottaSoft = Color(0xFFFFF1EB);

  /// Secondary & price highlight tokens aligned with the Emerald + Coral palette.
  static const Color secondaryPineGreen = Color(0xFF148F68);
  static const Color christmasBerryRed = Color(0xFFD93829);
  static const Color priceCrimson = Color(0xFFF45D22);
  static const Color priceCrimsonSoft = Color(0xFFFFF1EB);
  static const Color priceCrimsonBorder = Color(0xFFFAD1C0);

  /// Accent: Warm Gold & neutral vintage support tones.
  static const Color accentVintageGold = Color(0xFFE0A82E);
  static const Color starGold = Color(0xFFE5AE32);
  static const Color brandGold = Color(0xFFE5AE32);
  static const Color accentBurgundy = christmasBerryRed;
  static const Color primaryVintageBrown = Color(0xFF7A6352);
  static const Color vintageBrown = primaryVintageBrown;

  /// Verified shop emerald ("Shop uy tín").
  static const Color verifiedLeaf = Color(0xFF148F68);
  static const Color verifiedLeafBg = Color(0xFFE6F7F1);

  // ---------------------------------------------------------------------------
  // Typography, Borders & Neutrals
  // ---------------------------------------------------------------------------
  static const Color textCharcoal = Color(0xFF1A2421);
  static const Color textMuted = Color(0xFF5A6964);
  static const Color textLight = Color(0xFFFFFFFF);
  static const Color borderWarm = Color(0xFFE6ECE9);
  static const Color borderSubtle = Color(0xFFEFF3F1);
  static const Color darkFrostOverlay = Color(0x591A2421);

  // Semantic aliases retained for existing screens.
  static const Color textDarkCharcoal = textCharcoal;
  static const Color textCharcoalMuted = textMuted;
  static const Color accentMutedGold = starGold;

  // ---------------------------------------------------------------------------
  // Status Colors
  // ---------------------------------------------------------------------------
  static const Color statusSuccess = Color(0xFF148F68);
  static const Color statusWarning = Color(0xFFE08B15);
  static const Color statusDanger = Color(0xFFD93829);
  static const Color statusInfo = Color(0xFF0E86D4);

  // Auction-specific colors
  static const Color auctionLiveBadge = Color(0xFFF45D22);
  static const Color auctionEndingSoon = Color(0xFFE04810);

  // Backward-compatible alias. Do not use for new UI code.
  // ignore: constant_identifier_names
  static const Color backgroundCream = warmIvory;
}
