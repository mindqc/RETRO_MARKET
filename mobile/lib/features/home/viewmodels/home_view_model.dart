import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/constants/api_endpoints.dart';
import '../../../core/demo/retro_demo_marketplace_store.dart';
import '../../../core/router/app_routes.dart';
import '../../../core/services/server_time_service.dart';
import '../../../core/state/base_view_model.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../auctions/repositories/auction_repository.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../../auth/widgets/auth_login_bottom_sheet.dart';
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

  HomeViewModel({
    required this.repository,
    required this.ref,
  });

  List<HomeBannerModel> get banners => _banners;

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

  /// Resolves up to [limit] featured products belonging to [seller],
  /// combining API-embedded products, cached storefront products, current home
  /// feed items, and matching demo catalog items.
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

    if (results.length < limit) {
      final demoProducts = ref.read(retroDemoStoreProvider).demoCatalogProducts;
      for (final p in demoProducts) {
        if (results.length >= limit) break;
        if (_matchesSeller(p, seller)) {
          addCandidate(p);
        }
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
              .timeout(const Duration(seconds: 4));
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
                final product = ProductSummaryModel.fromJson(
                  item is Map<String, dynamic>
                      ? item
                      : Map<String, dynamic>.from(item),
                );
                if (!product.isSoldOut) {
                  parsed.add(product);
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

  /// Loads promotional banners from GET /api/v1/banners with graceful fallback.
  Future<void> _loadBannersWithFallback() async {
    try {
      final fetched = await repository
          .fetchBanners()
          .timeout(const Duration(seconds: 4));
      if (fetched.isNotEmpty) {
        _banners = List<HomeBannerModel>.unmodifiable(fetched);
      } else {
        _banners = List<HomeBannerModel>.unmodifiable(fallbackBanners);
      }
    } catch (_) {
      if (_banners.isEmpty) {
        _banners = List<HomeBannerModel>.unmodifiable(fallbackBanners);
      }
    }
  }

  /// Fetches real live auctions directly from GET /api/v1/auctions (never demo data).
  Future<List<AuctionSummaryModel>> _fetchRealLiveAuctions() async {
    try {
      final currentUserId = ref.read(authViewModelProvider).currentUser?.id;
      final res = await ref
          .read(auctionRepositoryProvider)
          .fetchHubAuctions(
            tab: 'live',
            page: 1,
            perPage: 6,
            currentUserId: currentUserId,
          )
          .timeout(const Duration(seconds: 4));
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
    } catch (_) {
      return const <AuctionSummaryModel>[];
    }
  }

  /// Builds a fallback feed for non-auction sections when GET /api/v1/home is unreachable,
  /// keeping liveAuctions strictly sourced from real API data (never demo auctions).
  HomeFeedModel _buildDemoFallbackFeed({
    List<AuctionSummaryModel> realAuctions = const <AuctionSummaryModel>[],
  }) {
    final demoStore = ref.read(retroDemoStoreProvider);
    return HomeFeedModel(
      categories: RetroDemoMarketplaceStore.fallbackCategories,
      liveAuctions: realAuctions,
      featuredSellers: RetroDemoMarketplaceStore.fallbackFeaturedSellers,
      latestProducts: demoStore.demoCatalogProducts,
    );
  }

  List<AuctionSummaryModel> _filterActiveLiveAuctions(
    List<AuctionSummaryModel> auctions,
  ) {
    final now = ServerTimeService.instance.now();
    return auctions
        .where((auction) => auction.isLive && auction.endsAt.isAfter(now))
        .toList();
  }

  /// Fetches aggregated home feed from GET /api/v1/home and banners from GET /api/v1/banners
  Future<void> loadHomeFeed() async {
    setLoading();
    final bannersFuture = _loadBannersWithFallback();
    try {
      final feed = await repository.fetchHomeFeed();
      await bannersFuture;
      final feedLiveAuctions = _filterActiveLiveAuctions(feed.liveAuctions);
      final realAuctions = feedLiveAuctions.isNotEmpty
          ? feedLiveAuctions
          : _filterActiveLiveAuctions(await _fetchRealLiveAuctions());
      final isFeedEmpty = feed.categories.isEmpty &&
          realAuctions.isEmpty &&
          feed.featuredSellers.isEmpty &&
          feed.latestProducts.isEmpty;
      if (isFeedEmpty) {
        setSuccess(_buildDemoFallbackFeed(realAuctions: realAuctions));
      } else {
        setSuccess(feed.copyWith(liveAuctions: realAuctions));
      }
    } catch (_) {
      await bannersFuture;
      final realAuctions = _filterActiveLiveAuctions(
        await _fetchRealLiveAuctions(),
      );
      setSuccess(_buildDemoFallbackFeed(realAuctions: realAuctions));
    }
  }

  /// Pull-to-refresh without clearing the screen
  Future<void> refresh() async {
    _sellerPreviewProductsCache.clear();
    _attemptedSellerPreviewIds.clear();
    final bannersFuture = _loadBannersWithFallback();
    try {
      final feed = await repository.fetchHomeFeed();
      await bannersFuture;
      final feedLiveAuctions = _filterActiveLiveAuctions(feed.liveAuctions);
      final realAuctions = feedLiveAuctions.isNotEmpty
          ? feedLiveAuctions
          : _filterActiveLiveAuctions(await _fetchRealLiveAuctions());
      final isFeedEmpty = feed.categories.isEmpty &&
          realAuctions.isEmpty &&
          feed.featuredSellers.isEmpty &&
          feed.latestProducts.isEmpty;
      setSuccess(
        isFeedEmpty
            ? _buildDemoFallbackFeed(realAuctions: realAuctions)
            : feed.copyWith(liveAuctions: realAuctions),
      );
    } catch (e) {
      await bannersFuture;
      if (state.data != null) {
        setSuccess(state.data!);
      } else {
        final realAuctions = _filterActiveLiveAuctions(
          await _fetchRealLiveAuctions(),
        );
        setSuccess(_buildDemoFallbackFeed(realAuctions: realAuctions));
      }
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

    // Handle demo catalog products cleanly via RetroDemoMarketplaceStore
    final demoStore = ref.read(retroDemoStoreProvider);
    final isDemoItem = demoStore.demoCatalogProducts.any((p) => p.id == productId);
    if (isDemoItem) {
      demoStore.toggleLocalFavorite(productId);
      final currentFeed = state.data;
      if (currentFeed != null) {
        final idx = currentFeed.latestProducts.indexWhere((p) => p.id == productId);
        if (idx != -1) {
          final updated = List<ProductSummaryModel>.from(currentFeed.latestProducts);
          final orig = updated[idx];
          updated[idx] = orig.copyWith(isFavorited: demoStore.isProductFavorited(productId));
          setSuccess(currentFeed.copyWith(latestProducts: updated));
        }
      }
      return true;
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
      if (result['favorite_count'] != null) {
        final serverCount = (result['favorite_count'] as num).toInt();
        final serverFavorited = result['is_favorited'] as bool? ?? nextFavorited;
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
