import '../../../core/utils/safe_json_parser.dart';
import '../../catalog/models/product_summary_model.dart';

/// Featured vintage seller model displayed on Home & Discovery (M-HM-01, M-HM-02)
class FeaturedSellerModel {
  final int id;
  final int userId;
  final String shopName;
  final String shopSlug;
  final String? bio;
  final double trustScore;
  final int completedOrdersCount;
  final String? avatarUrl;
  final double ratingAvg;
  final int ratingCount;
  final String? region;
  final int activeProductsCount;
  final List<ProductSummaryModel> featuredProducts;

  const FeaturedSellerModel({
    required this.id,
    required this.userId,
    required this.shopName,
    required this.shopSlug,
    this.bio,
    this.trustScore = 100.0,
    this.completedOrdersCount = 0,
    this.avatarUrl,
    this.ratingAvg = 5.0,
    this.ratingCount = 0,
    this.region,
    this.activeProductsCount = 0,
    this.featuredProducts = const [],
  });

  double get rating => ratingAvg;
  int get activeListingsCount =>
      activeProductsCount > 0 ? activeProductsCount : featuredProducts.length;
  String get name => shopName;
  String get displayName => shopName;
  int get targetSellerId => userId > 0 ? userId : id;

  static int _parseInt(dynamic raw, {int defaultValue = 0}) {
    if (raw == null) return defaultValue;
    if (raw is int) return raw;
    if (raw is num) return raw.toInt();
    final parsed = num.tryParse(raw.toString().trim());
    return parsed?.toInt() ?? defaultValue;
  }

  static double _parseDouble(dynamic raw, {double defaultValue = 0.0}) {
    if (raw == null) return defaultValue;
    if (raw is num) return raw.toDouble();
    final parsed = num.tryParse(raw.toString().trim());
    return parsed?.toDouble() ?? defaultValue;
  }

  static Map<String, dynamic>? _asMap(dynamic raw) {
    if (raw is Map<String, dynamic>) return raw;
    if (raw is Map) return Map<String, dynamic>.from(raw);
    return null;
  }

  static String? _firstValidShopName(Iterable<dynamic> candidates) {
    for (final raw in candidates) {
      final candidate = SafeJsonParser.toNullableString(raw)?.trim();
      if (candidate == null || candidate.isEmpty) continue;
      if (ProductSummaryModel.isTechnicalIdentifier(candidate)) continue;
      return candidate;
    }
    return null;
  }

  static String? _humanizeSlug(String slug) {
    final trimmed = slug.trim();
    if (trimmed.isEmpty || ProductSummaryModel.isTechnicalIdentifier(trimmed)) {
      return null;
    }
    final words = trimmed
        .split(RegExp(r'[-_]+'))
        .where((w) => w.isNotEmpty)
        .map((w) => '${w[0].toUpperCase()}${w.substring(1)}')
        .join(' ');
    return words.isEmpty ? null : words;
  }

  factory FeaturedSellerModel.fromJson(Map<String, dynamic> json) {
    final userMap = _asMap(json['user']);
    final userProfileMap = _asMap(userMap?['profile']);
    final sellerProfileMap = _asMap(
      json['seller_profile'] ?? userMap?['seller_profile'],
    );

    final avatar = SafeJsonParser.toNullableString(
      userProfileMap?['avatar_url'] ??
          userMap?['avatar_url'] ??
          sellerProfileMap?['avatar_url'] ??
          json['avatar_url'],
    );

    final slug = SafeJsonParser.toStringValue(
      json['shop_slug'] ??
          sellerProfileMap?['shop_slug'] ??
          userMap?['shop_slug'],
    );

    final resolvedShopName = _firstValidShopName([
          json['shop_name'],
          sellerProfileMap?['shop_name'],
          json['display_name'],
          json['name'],
          json['full_name'],
          sellerProfileMap?['display_name'],
          userProfileMap?['shop_name'],
          userProfileMap?['display_name'],
          userMap?['display_name'],
          userMap?['full_name'],
          userMap?['name'],
        ]) ??
        _humanizeSlug(slug) ??
        'Tiệm đồ si Retro';

    final resolvedId = _parseInt(json['id']);
    final resolvedUserId = _parseInt(
      json['user_id'] ?? userMap?['id'] ?? json['id'],
    );

    final resolvedBio = SafeJsonParser.toNullableString(
      json['bio'] ?? sellerProfileMap?['bio'] ?? userProfileMap?['bio'],
    );

    final resolvedRegion = SafeJsonParser.toNullableString(
      json['region'] ??
          json['city'] ??
          json['district'] ??
          json['location'] ??
          sellerProfileMap?['city'] ??
          userProfileMap?['city'],
    );

    final rawProducts = json['featured_products'] ??
        json['products'] ??
        json['preview_products'] ??
        json['sample_products'] ??
        json['active_listings'];
    final List<ProductSummaryModel> parsedProducts = [];
    if (rawProducts is List) {
      for (final item in rawProducts) {
        final itemMap = _asMap(item);
        if (itemMap != null) {
          try {
            parsedProducts.add(ProductSummaryModel.fromJson(itemMap));
          } catch (_) {
            // Skip malformed nested product without breaking seller card
          }
        }
      }
    }

    final resolvedActiveProducts = _parseInt(
      json['active_listings_count'] ??
          json['products_count'] ??
          json['active_products_count'] ??
          sellerProfileMap?['active_listings_count'],
      defaultValue: parsedProducts.length,
    );

    return FeaturedSellerModel(
      id: resolvedId > 0 ? resolvedId : resolvedUserId,
      userId: resolvedUserId,
      shopName: resolvedShopName,
      shopSlug: slug,
      bio: resolvedBio,
      trustScore: _parseDouble(
        json['trust_score'] ?? sellerProfileMap?['trust_score'],
        defaultValue: 100.0,
      ),
      completedOrdersCount: _parseInt(
        json['completed_orders_count'] ??
            sellerProfileMap?['completed_orders_count'],
        defaultValue: 0,
      ),
      avatarUrl: avatar,
      ratingAvg: _parseDouble(
        json['rating_avg'] ??
            json['average_rating'] ??
            sellerProfileMap?['average_rating'],
        defaultValue: 5.0,
      ),
      ratingCount: _parseInt(
        json['rating_count'] ??
            json['review_count'] ??
            sellerProfileMap?['review_count'],
        defaultValue: 0,
      ),
      region: resolvedRegion,
      activeProductsCount: resolvedActiveProducts,
      featuredProducts: parsedProducts,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'user_id': userId,
      'shop_name': shopName,
      'shop_slug': shopSlug,
      'bio': bio,
      'trust_score': trustScore,
      'completed_orders_count': completedOrdersCount,
      'avatar_url': avatarUrl,
      'rating_avg': ratingAvg,
      'rating_count': ratingCount,
      'region': region,
    };
  }
}
