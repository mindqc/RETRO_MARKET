import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_envelope.dart';
import '../../../core/network/dio_client.dart';
import '../../../core/utils/safe_json_parser.dart';
import '../../home/models/home_feed_model.dart';
import '../models/product_detail_model.dart';
import '../models/product_filter_query.dart';
import '../models/product_summary_model.dart';
import '../models/taxonomy_model.dart';

/// Promotional banner item model for Home Hero Carousel (GET /api/v1/banners)
class HomeBannerModel {
  final int id;
  final String title;
  final String? subtitle;
  final String badgeText;
  final String ctaLabel;
  final String? imageUrl;
  final String? fallbackAsset;
  final String? tagLabel;
  final String? targetType;
  final int? targetId;
  final String? deepLinkRoute;
  final String themeKey;
  final int sortOrder;

  const HomeBannerModel({
    required this.id,
    required this.title,
    this.subtitle,
    this.badgeText = 'IZITHRIFT NỔI BẬT',
    this.ctaLabel = 'Khám phá ngay',
    this.imageUrl,
    this.fallbackAsset,
    this.tagLabel,
    this.targetType,
    this.targetId,
    this.deepLinkRoute,
    this.themeKey = 'pine',
    this.sortOrder = 0,
  });

  factory HomeBannerModel.fromJson(Map<String, dynamic> json) {
    final targetTypeRaw = SafeJsonParser.toNullableString(
      json['target_type'] ?? json['link_type'] ?? json['action_type'],
    )?.toUpperCase();
    final targetIdRaw = SafeJsonParser.toNullableInt(
      json['target_id'] ?? json['reference_id'],
    );
    final deepLinkRaw = SafeJsonParser.toNullableString(
      json['deep_link_route'] ?? json['deep_link'] ?? json['link_url'],
    );

    return HomeBannerModel(
      id: SafeJsonParser.toInt(json['id']),
      title: SafeJsonParser.toStringValue(
        json['title'],
        defaultValue: 'Khám phá đồ si tuyển chọn!',
      ),
      subtitle: SafeJsonParser.toNullableString(
        json['subtitle'] ?? json['description'],
      ),
      badgeText: SafeJsonParser.toStringValue(
        json['badge_text'] ?? json['badge'] ?? json['eyebrow'],
        defaultValue: 'CHƯƠNG TRÌNH IZITHRIFT',
      ),
      ctaLabel: SafeJsonParser.toStringValue(
        json['cta_label'] ?? json['cta_text'] ?? json['button_text'],
        defaultValue: 'Khám phá ngay',
      ),
      imageUrl: SafeJsonParser.toNullableString(
        json['image_url'] ?? json['banner_image_url'] ?? json['image'],
      ),
      fallbackAsset: SafeJsonParser.toNullableString(json['fallback_asset']),
      tagLabel: SafeJsonParser.toNullableString(
        json['tag_label'] ?? json['tag'],
      ),
      targetType: targetTypeRaw,
      targetId: targetIdRaw,
      deepLinkRoute: deepLinkRaw,
      themeKey: SafeJsonParser.toStringValue(
        json['theme_key'] ?? json['theme'],
        defaultValue: 'pine',
      ),
      sortOrder: SafeJsonParser.toInt(
        json['sort_order'] ?? json['display_order'] ?? json['position'],
        defaultValue: 0,
      ),
    );
  }
}

/// Repository for Home Discovery, Catalog Taxonomy, and Product Search & Detail (P7-05, P7-06)
class HomeCatalogRepository {
  final DioClient dioClient;
  Future<TaxonomyModel>? _inFlightTaxonomyFuture;

  HomeCatalogRepository({required this.dioClient});

  Map<String, dynamic> _asStringMap(dynamic raw) {
    if (raw is Map<String, dynamic>) return raw;
    if (raw is Map) return Map<String, dynamic>.from(raw);
    return <String, dynamic>{};
  }

  /// Fetches aggregated Home Discovery feed (M-HM-01)
  /// GET /api/v1/home
  Future<HomeFeedModel> fetchHomeFeed() async {
    final response = await dioClient.get<Map<String, dynamic>>(ApiEndpoints.home);
    final data = _asStringMap(response.data?['data']);
    return HomeFeedModel.fromJson(data);
  }

  /// Fetches promotional hero banners for the Home Carousel (Task 2C)
  /// GET /api/v1/banners
  Future<List<HomeBannerModel>> fetchBanners() async {
    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.banners,
    );
    final body = response.data ?? {};
    final dynamic rawData = body['data'];

    final List<dynamic> rawList;
    if (rawData is List) {
      rawList = rawData;
    } else if (rawData is Map) {
      final map = Map<String, dynamic>.from(rawData);
      final candidate = map['banners'] ?? map['items'] ?? map['data'];
      rawList = candidate is List ? candidate : const [];
    } else if (body['banners'] is List) {
      rawList = body['banners'] as List;
    } else {
      rawList = const [];
    }

    final banners = <HomeBannerModel>[];
    for (final item in rawList) {
      if (item is Map) {
        try {
          banners.add(HomeBannerModel.fromJson(_asStringMap(item)));
        } catch (_) {
          // Skip malformed banner item
        }
      }
    }
    banners.sort((a, b) => a.sortOrder.compareTo(b.sortOrder));
    return banners;
  }

  /// Fetches category taxonomy tree and brands directory (M-DS-01)
  /// GET /api/v1/catalog/taxonomy
  /// Deduplicates concurrent calls by sharing the active in-flight Future.
  Future<TaxonomyModel> fetchTaxonomy({bool forceRefresh = false}) {
    if (!forceRefresh && _inFlightTaxonomyFuture != null) {
      return _inFlightTaxonomyFuture!;
    }

    final future = _fetchTaxonomyFromApi();
    _inFlightTaxonomyFuture = future;
    future.whenComplete(() {
      if (identical(_inFlightTaxonomyFuture, future)) {
        _inFlightTaxonomyFuture = null;
      }
    });
    return future;
  }

  Future<TaxonomyModel> _fetchTaxonomyFromApi() async {
    final response = await dioClient.get<Map<String, dynamic>>(ApiEndpoints.taxonomy);
    final data = _asStringMap(response.data?['data']);
    return TaxonomyModel.fromJson(data);
  }

  /// Searches and filters public approved products with pagination (M-DS-02, M-DS-03)
  /// GET /api/v1/products
  Future<PaginatedResponse<ProductSummaryModel>> searchProducts(ProductFilterQuery query) async {
    final params = query.toQueryParameters();
    if (query.brandId != null) {
      params['brand_id'] = query.brandId.toString();
    }
    return dioClient.getPaginated<ProductSummaryModel>(
      ApiEndpoints.products,
      queryParameters: params,
      fromJsonItem: (item) => ProductSummaryModel.fromJson(_asStringMap(item)),
    );
  }

  /// Fetches comprehensive product detail with images, seller snapshot, and DEC-04 price (M-PD-01)
  /// GET /api/v1/products/{id}
  Future<ProductDetailModel> fetchProductDetail(int productId) async {
    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.productDetail(productId),
    );
    final data = _asStringMap(response.data?['data']);
    return ProductDetailModel.fromJson(data);
  }

  /// Toggles favorite status for a product (optimistic sync with backend)
  /// POST /api/v1/products/{id}/favorite
  Future<Map<String, dynamic>> toggleFavorite(int productId) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.toggleFavorite(productId),
    );
    return _asStringMap(response.data?['data']);
  }

  /// Adds a product to the user's cart (M-CR-01 / OF-01)
  /// POST /api/v1/cart/items
  Future<Map<String, dynamic>> addToCart({required int productId, int quantity = 1}) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.cartItems,
      data: {
        'product_id': productId,
        'quantity': quantity,
      },
    );
    return _asStringMap(response.data?['data']);
  }
}

/// Riverpod provider for HomeCatalogRepository
final homeCatalogRepositoryProvider = Provider<HomeCatalogRepository>((ref) {
  final dioClient = ref.watch(dioClientProvider);
  return HomeCatalogRepository(dioClient: dioClient);
});
