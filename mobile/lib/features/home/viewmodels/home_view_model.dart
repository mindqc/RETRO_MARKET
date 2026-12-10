import 'dart:async';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/constants/api_endpoints.dart';
import '../../../core/router/app_routes.dart';
import '../../../core/services/server_time_service.dart';
import '../../../core/state/base_view_model.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../auctions/repositories/auction_repository.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../../auth/widgets/auth_login_bottom_sheet.dart';
import '../../catalog/models/category_model.dart';
import '../../catalog/models/product_filter_query.dart';
import '../../catalog/models/product_summary_model.dart';
import '../../catalog/repositories/home_catalog_repository.dart';
import '../models/auction_summary_model.dart';
import '../models/featured_seller_model.dart';
import '../models/home_feed_model.dart';

/// ViewModel for Home Discovery Feed (M-HM-01, M-HM-02) & Promotional Banner Carousel (Task 2C)
class HomeViewModel extends BaseViewModel<HomeFeedModel> {
  final HomeCatalogRepository repository;
  final Ref ref;

  static const List<HomeBannerModel> fallbackBanners = [
    HomeBannerModel(
      id: 1,
      badgeText: 'BỘ SƯU TẬP MÙA ĐÔNG',
      title: 'Sống chất hơn\nvới đồ si tuyển chọn!',
      subtitle: 'Hàng vintage nguyên bản cho mùa lễ hội ấm áp',
      ctaLabel: 'Khám phá ngay',
      fallbackAsset: ProductImageResolver.assetVarsityJacket,
      tagLabel: 'Retro 90s',
      targetType: 'DISCOVER',
      themeKey: 'pine',
      sortOrder: 1,
    ),
    HomeBannerModel(
      id: 2,
      badgeText: 'ĐẤU GIÁ GIỜ VÀNG',
      title: 'Săn món vintage hiếm\ntheo thời gian thực!',
      subtitle: 'Gia hạn 30 giây công bằng, bảo vệ thanh toán an toàn',
      ctaLabel: 'Vào phòng đấu giá',
      fallbackAsset: ProductImageResolver.assetFilmCamera,
      tagLabel: 'LIVE BID',
      targetType: 'AUCTION',
      themeKey: 'burgundy',
      sortOrder: 2,
    ),
    HomeBannerModel(
      id: 3,
      badgeText: 'TIỆM ĐỒ SI UY TÍN',
      title: 'Ghé các shop tuyển chọn\nưu đãi đến 30% mùa lễ!',
      subtitle: 'Tuyển tập tiệm vintage có đánh giá 5 sao gần bạn',
      ctaLabel: 'Xem tiệm nổi bật',
      fallbackAsset: ProductImageResolver.assetLeatherBag,
      tagLabel: 'Shop Uy Tín',
      targetType: 'SELLER',
      themeKey: 'vintageBrown',
      sortOrder: 3,
    ),
    HomeBannerModel(
      id: 4,
      badgeText: 'DENIM & STREETWEAR',
      title: 'Áo khoác & quần jeans\nđộc bản mỗi ngày!',
      subtitle: 'Denim Jacket',
      ctaLabel: 'Săn ngay',
      fallbackAsset: ProductImageResolver.assetDenimJeans,
      tagLabel: 'Unique 1/1',
      targetType: 'SEARCH',
      themeKey: 'terracotta',
      sortOrder: 4,
    ),
  ];

  List<HomeBannerModel> _banners = List<HomeBannerModel>.unmodifiable(
    fallbackBanners,
  );
  final Map<int, List<ProductSummaryModel>> _sellerPreviewProductsCache = {};
  final Set<int> _loadingSellerPreviewIds = {};
  final Set<int> _attemptedSellerPreviewIds = {};
  bool _isRefreshing = false;

  HomeViewModel({
    required this.repository,
    required this.ref,
  });

  List<HomeBannerModel> get banners => _banners;
  bool get isRefreshing => _isRefreshing;

  bool _matchesSeller(ProductSummaryModel product, FeaturedSellerModel seller) {
    final targetId = seller.targetSellerId;
    if (product.sellerId != null && product.sellerId! > 0) {
      if (product.sellerId == targetId ||
          (seller.id > 0 && product.sellerId == seller.id) ||
          (seller.userId > 0 && product.sellerId == seller.userId)) {
        return true;
      }
    }

    final sellerSlug = seller.shopSlug.trim().toLowerCase();
    final productSlug = product.sellerShopSlug?.trim().toLowerCase() ?? '';
    if (sellerSlug.isNotEmpty &&
        productSlug.isNotEmpty &&
        sellerSlug == productSlug) {
      return true;
    }

    final sellerName = seller.shopName.trim().toLowerCase();
    if (sellerName.isNotEmpty && sellerName != 'tiệm đồ si retro') {
      final pShop = product.sellerShopName?.trim().toLowerCase() ?? '';
      final pDisplay = product.sellerDisplayName?.trim().toLowerCase() ?? '';
      if (pShop == sellerName || pDisplay == sellerName) {
        return true;
      }
    }
    return false;
  }

  /// Resolves up to [limit] real featured products belonging to [seller],
  /// combining API-embedded products, cached storefront products, and current home feed items.
  List<ProductSummaryModel> featuredProductsForSeller(
    FeaturedSellerModel seller, {
    int limit = 3,
  }) {
    final results = <ProductSummaryModel>[];
    final seenIds = <int>{};

    void addCandidate(ProductSummaryModel product) {
      if (results.length >= limit) return;
      if (product.id <= 0 || !seenIds.add(product.id)) return;
      results.add(product);
    }

    for (final p in seller.featuredProducts) {
      addCandidate(p);
    }

    final cached = _sellerPreviewProductsCache[seller.targetSellerId];
    if (cached != null) {
      for (final p in cached) {
        addCandidate(p);
      }
    }

    final feedProducts = state.data?.latestProducts ?? const <ProductSummaryModel>[];
    for (final p in feedProducts) {
      if (results.length >= limit) break;
      if (_matchesSeller(p, seller)) {
        addCandidate(p);
      }
    }

    return results;
  }

  /// Lazily loads up to [limit] preview products from GET /api/v1/sellers/{id}
  /// for visible shops that do not yet have enough products in memory.
  Future<void> ensureFeaturedProductsForSellers(
    List<FeaturedSellerModel> sellers, {
    int limit = 3,
  }) async {
    final toFetch = <FeaturedSellerModel>[];
    for (final seller in sellers) {
      final sellerId = seller.targetSellerId;
      if (sellerId <= 0) continue;
      if (featuredProductsForSeller(seller, limit: limit).length >= limit) {
        continue;
      }
      if (_loadingSellerPreviewIds.contains(sellerId) ||
          _attemptedSellerPreviewIds.contains(sellerId)) {
        continue;
      }
      _loadingSellerPreviewIds.add(sellerId);
      _attemptedSellerPreviewIds.add(sellerId);
      toFetch.add(seller);
    }

    if (toFetch.isEmpty) return;

    bool didUpdate = false;
    await Future.wait(
      toFetch.map((seller) async {
        final sellerId = seller.targetSellerId;
        try {
          final response = await repository.dioClient
              .get<Map<String, dynamic>>(ApiEndpoints.sellerDetail(sellerId))
              .timeout(const Duration(seconds: 30));
          final rawData = response.data?['data'];
          final Map<String, dynamic> data;
          if (rawData is Map<String, dynamic>) {
            data = rawData;
          } else if (rawData is Map) {
            data = Map<String, dynamic>.from(rawData);
          } else {
            data = const <String, dynamic>{};
          }

          final rawProducts = data['products'] ?? data['active_listings'];
          final parsed = <ProductSummaryModel>[];
          if (rawProducts is List) {
            for (final item in rawProducts) {
              if (item is Map) {
                try {
                  final product = ProductSummaryModel.fromJson(
                    item is Map<String, dynamic>
                        ? item
                        : Map<String, dynamic>.from(item),
                  );
                  if (!product.isSoldOut) {
                    parsed.add(product);
                  }
                } catch (_) {
                  // Skip malformed product item
                }
              }
            }
          }

          if (parsed.isNotEmpty) {
            _sellerPreviewProductsCache[sellerId] = parsed.take(limit).toList();
            didUpdate = true;
          }
        } catch (_) {
          // Silently fall back to already-available products or hide preview row.
        } finally {
          _loadingSellerPreviewIds.remove(sellerId);
        }
      }),
    );

    if (didUpdate) {
      notifyListeners();
    }
  }

  bool _isTimeoutOrConnectionError(Object error) {
    if (error is TimeoutException) return true;
    if (error is DioException) {
      return error.type == DioExceptionType.connectionTimeout ||
          error.type == DioExceptionType.receiveTimeout ||
          error.type == DioExceptionType.sendTimeout ||
          error.type == DioExceptionType.connectionError ||
          error.type == DioExceptionType.cancel;
    }
    final msg = error.toString().toLowerCase();
    return msg.contains('timeout') ||
        msg.contains('timed out') ||
        msg.contains('socketexception') ||
        msg.contains('connection') ||
        msg.contains('canceled');
  }

  /// Loads promotional banners from GET /api/v1/banners with isolated try/catch.
  Future<void> _loadBannersWithFallback() async {
    try {
      final fetched = await repository
          .fetchBanners()
          .timeout(const Duration(seconds: 30));
      if (fetched.isNotEmpty) {
        _banners = List<HomeBannerModel>.unmodifiable(fetched);
      } else if (_banners.isEmpty) {
        _banners = List<HomeBannerModel>.unmodifiable(fallbackBanners);
      }
    } catch (_) {
      if (_banners.isEmpty) {
        _banners = List<HomeBannerModel>.unmodifiable(fallbackBanners);
      }
    }
  }

  /// Fetches aggregated GET /api/v1/home independently so a failure never crashes other sections.
  Future<HomeFeedModel?> _fetchHomeEndpointSafely({
    void Function(Object error)? onError,
  }) async {
    try {
      return await repository
          .fetchHomeFeed()
          .timeout(const Duration(seconds: 30));
    } catch (error) {
      onError?.call(error);
      return null;
    }
  }

  /// Fetches real APPROVED FIXED_PRICE products from GET /api/v1/products (synced with Catalog).
  Future<List<ProductSummaryModel>?> _fetchLatestFixedPriceProductsSafely({
    void Function(Object error)? onError,
  }) async {
    try {
      final res = await repository
          .searchProducts(
            const ProductFilterQuery(
              listingType: 'FIXED_PRICE',
              sort: 'newest',
              page: 1,
              perPage: 24,
            ),
          )
          .timeout(const Duration(seconds: 30));
      return res.items;
    } catch (error) {
      onError?.call(error);
      return null;
    }
  }

  /// Fetches real categories from GET /api/v1/catalog/taxonomy independently (deduplicated via repository).
  Future<List<CategoryModel>?> _fetchTaxonomyCategoriesSafely({
    void Function(Object error)? onError,
  }) async {
    try {
      final taxonomy = await repository
          .fetchTaxonomy()
          .timeout(const Duration(seconds: 30));
      return taxonomy.categories;
    } catch (error) {
      onError?.call(error);
      return null;
    }
  }

  /// Fetches real live auctions directly from GET /api/v1/auctions?tab=live
  /// using the shared AuctionRepository so Home matches the Auctions tab.
  Future<List<AuctionSummaryModel>?> _fetchRealLiveAuctionsSafely({
    void Function(Object error)? onError,
  }) async {
    try {
      final currentUserId = ref.read(authViewModelProvider).currentUser?.id;
      final res = await ref
          .read(auctionRepositoryProvider)
          .fetchHubAuctions(
            tab: 'live',
            page: 1,
            perPage: 10,
            currentUserId: currentUserId,
          )
          .timeout(const Duration(seconds: 30));
      return res.items
          .map(
            (card) => AuctionSummaryModel(
              id: card.id,
              productId: card.productId,
              title: card.productTitle,
              currentBid: card.currentHighestBid > 0
                  ? card.currentHighestBid
                  : card.startingPrice,
              startingPrice: card.startingPrice,
              bidCount: card.bidCount,
              watchCount: card.watchCount,
              startsAt: card.auctionStartsAt,
              endsAt: card.auctionEndsAt,
              primaryImageUrl: card.primaryImageUrl,
              status: card.status,
              extendedCount: card.extendedCount,
              isOwner: card.isOwner,
              sellerDisplayName: card.sellerDisplayName,
              categoryName: card.categoryName,
              condition: card.condition,
            ),
          )
          .toList();
    } catch (error) {
      onError?.call(error);
      return null;
    }
  }

  List<AuctionSummaryModel> _filterActiveLiveAuctions(
    List<AuctionSummaryModel> auctions,
  ) {
    final now = ServerTimeService.instance.now();
    return auctions
        .where((auction) => auction.isLive && auction.endsAt.isAfter(now))
        .toList();
  }

  List<AuctionSummaryModel> _mergeUniqueAuctions(
    List<AuctionSummaryModel> primary,
    List<AuctionSummaryModel> secondary,
  ) {
    final merged = <AuctionSummaryModel>[];
    final seenIds = <int>{};
    for (final auction in [...primary, ...secondary]) {
      if (auction.id > 0 && seenIds.add(auction.id)) {
        merged.add(auction);
      }
    }
    return merged;
  }

  List<ProductSummaryModel> _mergeFixedPriceProducts(
    List<ProductSummaryModel> primary,
    List<ProductSummaryModel> secondary,
  ) {
    final merged = <ProductSummaryModel>[];
    final seenIds = <int>{};
    for (final product in [...primary, ...secondary]) {
      if (product.id <= 0) continue;
      if (product.listingType.toUpperCase() == 'AUCTION') continue;
      if (seenIds.add(product.id)) {
        merged.add(product);
      }
    }
    return merged;
  }

  /// Derives real seller cards from real backend products if /api/v1/home
  /// did not return featured_sellers (never fabricates mock shops).
  List<FeaturedSellerModel> _deriveRealSellersFromProducts(
    List<ProductSummaryModel> products,
  ) {
    final bySellerId = <int, List<ProductSummaryModel>>{};
    for (final product in products) {
      final sid = product.sellerId;
      if (sid == null || sid <= 0) continue;
      bySellerId.putIfAbsent(sid, () => <ProductSummaryModel>[]).add(product);
    }

    final sellers = <FeaturedSellerModel>[];
    bySellerId.forEach((sellerId, sellerProducts) {
      final sample = sellerProducts.first;
      final resolvedShopName =
          (sample.displaySellerName?.trim().isNotEmpty == true)
              ? sample.displaySellerName!.trim()
              : 'Cửa hàng Vintage';
      sellers.add(
        FeaturedSellerModel(
          id: sellerId,
          userId: sellerId,
          shopName: resolvedShopName,
          shopSlug: sample.sellerShopSlug ?? '',
          avatarUrl: sample.sellerAvatarUrl,
          region: 'TP.HCM',
          activeProductsCount: sellerProducts.length,
          featuredProducts: sellerProducts.take(3).toList(),
        ),
      );
    });
    return sellers;
  }

  /// Loads all Home sections with isolated try/catch per API source.
  /// When [silent] is true, runs lightweight sequential requests to avoid
  /// saturating single-threaded `php artisan serve` and preserves existing data.
  Future<({HomeFeedModel feed, bool anySucceeded, bool hadTimeoutOrConnectionError})>
      _fetchAggregatedHomeData({bool silent = false}) async {
    var hadTimeoutOrConnectionError = false;
    void trackError(Object error) {
      if (_isTimeoutOrConnectionError(error)) {
        hadTimeoutOrConnectionError = true;
      }
    }

    HomeFeedModel? homeFeed;
    List<ProductSummaryModel>? catalogProducts;
    List<CategoryModel>? taxonomyCategories;
    List<AuctionSummaryModel>? hubLiveAuctions;

    if (silent) {
      // Sequential lightweight refresh for single-threaded backend safety.
      homeFeed = await _fetchHomeEndpointSafely(onError: trackError);
      catalogProducts = await _fetchLatestFixedPriceProductsSafely(
        onError: trackError,
      );
      hubLiveAuctions = await _fetchRealLiveAuctionsSafely(
        onError: trackError,
      );
      taxonomyCategories = state.data?.categories;
    } else {
      final bannersFuture = _loadBannersWithFallback();
      final homeFuture = _fetchHomeEndpointSafely(onError: trackError);
      final productsFuture =
          _fetchLatestFixedPriceProductsSafely(onError: trackError);
      final taxonomyFuture = _fetchTaxonomyCategoriesSafely(onError: trackError);
      final auctionsFuture = _fetchRealLiveAuctionsSafely(onError: trackError);

      await bannersFuture;
      homeFeed = await homeFuture;
      catalogProducts = await productsFuture;
      taxonomyCategories = await taxonomyFuture;
      hubLiveAuctions = await auctionsFuture;
    }

    final anySucceeded = homeFeed != null ||
        catalogProducts != null ||
        (!silent && taxonomyCategories != null) ||
        hubLiveAuctions != null;

    final existingFeed = state.data;

    final categories =
        (taxonomyCategories != null && taxonomyCategories.isNotEmpty)
            ? taxonomyCategories
            : (homeFeed != null && homeFeed.categories.isNotEmpty
                ? homeFeed.categories
                : (existingFeed?.categories ?? const <CategoryModel>[]));

    final liveAuctions = (hubLiveAuctions != null || homeFeed != null)
        ? _mergeUniqueAuctions(
            _filterActiveLiveAuctions(
              hubLiveAuctions ?? const <AuctionSummaryModel>[],
            ),
            _filterActiveLiveAuctions(
              homeFeed?.liveAuctions ?? const <AuctionSummaryModel>[],
            ),
          )
        : (existingFeed?.liveAuctions ?? const <AuctionSummaryModel>[]);

    final latestProducts = (catalogProducts != null || homeFeed != null)
        ? _mergeFixedPriceProducts(
            catalogProducts ?? const <ProductSummaryModel>[],
            homeFeed?.latestProducts ?? const <ProductSummaryModel>[],
          )
        : (existingFeed?.latestProducts ?? const <ProductSummaryModel>[]);

    final backendSellers = homeFeed?.featuredSellers ?? const <FeaturedSellerModel>[];
    final featuredSellers = backendSellers.isNotEmpty
        ? backendSellers
        : (latestProducts.isNotEmpty
            ? _deriveRealSellersFromProducts(latestProducts)
            : (existingFeed?.featuredSellers ?? const <FeaturedSellerModel>[]));

    return (
      feed: HomeFeedModel(
        categories: categories,
        liveAuctions: liveAuctions,
        featuredSellers: featuredSellers,
        latestProducts: latestProducts,
      ),
      anySucceeded: anySucceeded,
      hadTimeoutOrConnectionError: hadTimeoutOrConnectionError,
    );
  }

  /// Fetches real Home feed sections (categories, live auctions,
  /// featured sellers, and approved fixed-price products).
  /// When [silent] is true, fetches fresh data in background without showing
  /// a loading overlay or clearing the current list.
  Future<void> loadHomeFeed({bool silent = false}) async {
    if (_isRefreshing) return;
    _isRefreshing = true;

    if (!silent) {
      setLoading();
    }

    try {
      var result = await _fetchAggregatedHomeData(silent: silent);

      if (!silent && !result.anySucceeded && result.hadTimeoutOrConnectionError) {
        await Future<void>.delayed(const Duration(milliseconds: 500));
        if (isDisposed) return;
        result = await _fetchAggregatedHomeData(silent: false);
      }

      if (isDisposed) return;
      if (result.anySucceeded) {
        if (silent) {
          _sellerPreviewProductsCache.clear();
          _attemptedSellerPreviewIds.clear();
        }
        setSuccess(result.feed);
      } else if (state.data != null) {
        if (!silent) {
          setSuccess(state.data!);
        }
      } else if (!silent) {
        setError('Không thể tải dữ liệu Trang chủ. Vui lòng kiểm tra kết nối và thử lại.');
      }
    } finally {
      _isRefreshing = false;
    }
  }

  /// Silent background refresh without loading overlay or list flash.
  Future<void> silentRefresh() => loadHomeFeed(silent: true);

  /// Pull-to-refresh without clearing the screen
  Future<void> refresh() async {
    if (_isRefreshing) return;
    _isRefreshing = true;
    try {
      final result = await _fetchAggregatedHomeData(silent: false);
      if (isDisposed) return;
      if (result.anySucceeded) {
        _sellerPreviewProductsCache.clear();
        _attemptedSellerPreviewIds.clear();
        setSuccess(result.feed);
      } else if (state.data != null) {
        setSuccess(state.data!);
      } else {
        setError('Không thể làm mới dữ liệu Trang chủ. Vui lòng thử lại.');
      }
    } finally {
      _isRefreshing = false;
    }
  }

  /// Optimistic toggle favorite for a product on the home feed (DEC-01)
  /// If user is Guest, prompts a modal/dialog to redirect to Login.
  Future<bool> toggleFavorite(BuildContext context, int productId) async {
    final authVM = ref.read(authViewModelProvider);
    if (!authVM.isAuthenticated) {
      _showGuestLoginPrompt(context);
      return false;
    }

    final currentFeed = state.data;
    if (currentFeed == null) return false;

    final index = currentFeed.latestProducts.indexWhere((p) => p.id == productId);
    if (index == -1) return false;

    final original = currentFeed.latestProducts[index];
    final bool nextFavorited = !original.isFavorited;
    final int nextCount = nextFavorited
        ? original.favoriteCount + 1
        : (original.favoriteCount > 0 ? original.favoriteCount - 1 : 0);

    // Optimistically update
    final updatedList = List<ProductSummaryModel>.from(currentFeed.latestProducts);
    updatedList[index] = original.copyWith(
      isFavorited: nextFavorited,
      favoriteCount: nextCount,
    );

    final optimisticFeed = currentFeed.copyWith(
      latestProducts: updatedList,
    );
    setSuccess(optimisticFeed);

    try {
      final result = await repository.toggleFavorite(productId);
      final rawCount = result['favorite_count'];
      if (rawCount != null) {
        final serverCount =
            num.tryParse(rawCount.toString().trim())?.toInt() ?? nextCount;
        final rawFavorited = result['is_favorited'];
        final serverFavorited = rawFavorited is bool
            ? rawFavorited
            : (rawFavorited?.toString().toLowerCase() == 'true'
                ? true
                : (rawFavorited?.toString().toLowerCase() == 'false'
                    ? false
                    : nextFavorited));
        final syncedList = List<ProductSummaryModel>.from(
          state.data?.latestProducts ?? const [],
        );
        final idx = syncedList.indexWhere((p) => p.id == productId);
        if (idx != -1) {
          syncedList[idx] = syncedList[idx].copyWith(
            isFavorited: serverFavorited,
            favoriteCount: serverCount,
          );
          setSuccess(state.data!.copyWith(latestProducts: syncedList));
        }
      }
      return true;
    } catch (err) {
      final revertedList = List<ProductSummaryModel>.from(
        state.data?.latestProducts ?? const [],
      );
      final idx = revertedList.indexWhere((p) => p.id == productId);
      if (idx != -1) {
        revertedList[idx] = original;
        setSuccess(state.data!.copyWith(latestProducts: revertedList));
      }
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Không thể cập nhật yêu thích: $err'),
            backgroundColor: AppColors.statusDanger,
          ),
        );
      }
      return false;
    }
  }

  void _showGuestLoginPrompt(BuildContext context) {
    showAuthLoginBottomSheet(
      context,
      providerRef: ref,
      featureTitle: 'Đăng nhập để lưu đồ yêu thích',
      description:
          'Đăng nhập vào tài khoản izithrift để lưu sản phẩm yêu thích, nhận thông báo giảm giá và theo dõi các tiệm đồ si.',
      intendedTarget: const PendingNavigationTarget(
        route: AppRoutes.home,
        returnToCaller: true,
      ),
      icon: Icons.favorite_outline_rounded,
      primaryButtonLabel: 'Đăng nhập',
    );
  }
}

/// Riverpod provider for HomeViewModel
final homeViewModelProvider = ChangeNotifierProvider<HomeViewModel>((ref) {
  final repository = ref.watch(homeCatalogRepositoryProvider);
  return HomeViewModel(repository: repository, ref: ref);
});
