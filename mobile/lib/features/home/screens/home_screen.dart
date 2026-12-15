import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_router.dart';
import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../../core/widgets/fashion_category_icon.dart';
import '../../../core/widgets/izithrift_global_app_bar.dart';
import '../../../core/widgets/main_navigation_shell.dart';
import '../../../core/widgets/retro_auction_card.dart';
import '../../../core/widgets/retro_design_primitives.dart';
import '../../../core/widgets/retro_product_card.dart';
import '../../../core/widgets/retro_shop_avatar.dart';
import '../../../core/widgets/seasonal_animations.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../auth/widgets/auth_login_bottom_sheet.dart';
import '../../catalog/models/category_model.dart';
import '../../catalog/models/product_filter_query.dart';
import '../../catalog/models/product_summary_model.dart';
import '../../catalog/repositories/home_catalog_repository.dart';
import '../../catalog/viewmodels/catalog_search_view_model.dart';
import '../../catalog/widgets/product_filter_bottom_sheet.dart';
import '../models/auction_summary_model.dart';
import '../models/featured_seller_model.dart';
import '../models/home_feed_model.dart';
import '../viewmodels/home_view_model.dart';

class _FashionCategoryStyle {
  final FashionCategoryGlyph glyph;
  final Color iconColor;
  final Color tileTint;

  const _FashionCategoryStyle({
    required this.glyph,
    required this.iconColor,
    required this.tileTint,
  });
}

class _HomeCategoryEntry {
  final int id;
  final String name;

  const _HomeCategoryEntry({
    required this.id,
    required this.name,
  });
}

class _NearbyShopCardData {
  final int sellerId;
  final String shopName;
  final String district;
  final String distanceLabel;
  final String specialtyTag;
  final String? avatarUrl;
  final String? coverImageUrl;
  final String fallbackCoverAsset;
  final double ratingAvg;
  final int completedOrdersCount;
  final int activeItemsCount;

  const _NearbyShopCardData({
    required this.sellerId,
    required this.shopName,
    required this.district,
    required this.distanceLabel,
    required this.specialtyTag,
    this.avatarUrl,
    this.coverImageUrl,
    required this.fallbackCoverAsset,
    required this.ratingAvg,
    required this.completedOrdersCount,
    required this.activeItemsCount,
  });
}

const List<_FashionCategoryStyle> _kCategoryStylePalette = [
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.americanTee,
    iconColor: Color(0xFFB34B2E),
    tileTint: Color(0xFFFAF0EB),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.boxyTee,
    iconColor: Color(0xFF1A4B38),
    tileTint: Color(0xFFEDF5F1),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.flareJeans,
    iconColor: Color(0xFF2E4D7B),
    tileTint: Color(0xFFEEF3FA),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.denimJacket,
    iconColor: Color(0xFF395273),
    tileTint: Color(0xFFEFF2F7),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.vintageShirt,
    iconColor: Color(0xFF9C6621),
    tileTint: Color(0xFFFAF4E6),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.trousers,
    iconColor: Color(0xFF6B4C35),
    tileTint: Color(0xFFF6F0EA),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.sneakers,
    iconColor: Color(0xFFA63434),
    tileTint: Color(0xFFFBEEEE),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.leatherBag,
    iconColor: Color(0xFF7B4A2D),
    tileTint: Color(0xFFF7EFE9),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.watch,
    iconColor: Color(0xFF8C6B1F),
    tileTint: Color(0xFFFBF6E5),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.accessories,
    iconColor: Color(0xFF28635A),
    tileTint: Color(0xFFECF6F4),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.sweater,
    iconColor: Color(0xFF873A43),
    tileTint: Color(0xFFF9EEF0),
  ),
  _FashionCategoryStyle(
    glyph: FashionCategoryGlyph.outerwear,
    iconColor: Color(0xFF3D5937),
    tileTint: Color(0xFFF0F5EE),
  ),
];

_FashionCategoryStyle _resolveCategoryStyle(String name, int index) {
  final n = name.toLowerCase();
  if (n.contains('boxy')) return _kCategoryStylePalette[1];
  if (n.contains('thun') || n.contains('tee') || n.contains('t-shirt')) {
    return _kCategoryStylePalette[0];
  }
  if ((n.contains('denim') || n.contains('bò') || n.contains('jean')) &&
      (n.contains('áo') ||
          n.contains('ao') ||
          n.contains('khoác') ||
          n.contains('khoac') ||
          n.contains('jacket'))) {
    return _kCategoryStylePalette[3];
  }
  if (n.contains('jean') || n.contains('flare') || n.contains('denim')) {
    return _kCategoryStylePalette[2];
  }
  if (n.contains('sơ mi') ||
      n.contains('so mi') ||
      n.contains('shirt') ||
      n.contains('flannel')) {
    return _kCategoryStylePalette[4];
  }
  if (n.contains('len') ||
      n.contains('sweater') ||
      n.contains('hoodie') ||
      n.contains('cardigan') ||
      n.contains('nỉ')) {
    return _kCategoryStylePalette[10];
  }
  if (n.contains('khoác') ||
      n.contains('khoac') ||
      n.contains('outerwear') ||
      n.contains('jacket') ||
      n.contains('coat') ||
      n.contains('varsity') ||
      n.contains('blazer')) {
    return _kCategoryStylePalette[11];
  }
  if (n.contains('quần') ||
      n.contains('quan') ||
      n.contains('trouser') ||
      n.contains('pant') ||
      n.contains('short') ||
      n.contains('kaki')) {
    return _kCategoryStylePalette[5];
  }
  if (n.contains('giày') ||
      n.contains('giay') ||
      n.contains('sneaker') ||
      n.contains('boot') ||
      n.contains('shoe') ||
      n.contains('dép')) {
    return _kCategoryStylePalette[6];
  }
  if (n.contains('túi') ||
      n.contains('tui') ||
      n.contains('bag') ||
      n.contains('balo') ||
      n.contains('ba lô') ||
      n.contains('ví')) {
    return _kCategoryStylePalette[7];
  }
  if (n.contains('đồng hồ') || n.contains('dong ho') || n.contains('watch')) {
    return _kCategoryStylePalette[8];
  }
  if (n.contains('phụ kiện') ||
      n.contains('phu kien') ||
      n.contains('accessor') ||
      n.contains('kính') ||
      n.contains('mũ') ||
      n.contains('nón')) {
    return _kCategoryStylePalette[9];
  }
  return _kCategoryStylePalette[index % _kCategoryStylePalette.length];
}

/// M-HM-01: Home Discovery Feed Screen (Tab 1 Root)
/// Redesigned layout:
/// 1. Search Bar + Dedicated Filter Trigger
/// 2. Contained Horizontal Secondhand Fashion Categories + Scroll Progress Bar
/// 3. Cozy Vintage Seasonal Hero Banner
/// 4. Featured Auctions ("Đấu giá nổi bật") — Horizontal Carousel
/// 5. New Arrivals ("Hàng mới lên kệ") — Horizontal Product Carousel
/// 6. Nearby Thrift Shops ("Tiệm đồ si ở gần bạn") — Actual Storefront Cards Carousel
/// 7. Discovery Feed ("Bạn có thể đang tìm kiếm") — Filterable, Paginated 2-Col Product Grid
class HomeScreen extends ConsumerStatefulWidget {
  const HomeScreen({super.key});

  @override
  ConsumerState<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends ConsumerState<HomeScreen>
    with WidgetsBindingObserver {
  static const int _feedBatchSize = 14;

  final ScrollController _categoryScrollController = ScrollController();
  final ValueNotifier<double> _categoryScrollProgress = ValueNotifier<double>(0.0);

  final PageController _bannerPageController = PageController();
  Timer? _bannerAutoScrollTimer;
  Timer? _autoRefreshTimer;
  final ValueNotifier<int> _currentBannerIndex = ValueNotifier<int>(0);
  bool _isBannerUserInteracting = false;

  String _selectedSecondhandFilter = 'Tất cả';
  int _visibleFeedCount = _feedBatchSize;

  static const List<String> _secondhandFilters = [
    'Tất cả',
    'Áo & Tee',
    'Denim & Quần',
    'Giày & Túi',
    'Phụ kiện',
    'Dưới 300K',
  ];

  bool get _isTabVisible {
    if (!mounted) return false;
    if (ref.read(activeMainNavBranchProvider) != 0) return false;
    final route = ModalRoute.of(context);
    return route == null || route.isCurrent;
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _categoryScrollController.addListener(_onCategoryScroll);
    _startBannerAutoScroll();
    _startAutoRefreshPolling();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      ref.read(homeViewModelProvider).loadHomeFeed();
      ref.read(catalogSearchViewModelProvider).loadTaxonomy();
    });
  }

  void _startAutoRefreshPolling() {
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = Timer.periodic(
      const Duration(seconds: 15),
      (_) {
        if (!_isTabVisible) return;
        ref.read(homeViewModelProvider).silentRefresh();
      },
    );
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && _isTabVisible) {
      ref.read(homeViewModelProvider).silentRefresh();
    }
  }

  void _startBannerAutoScroll() {
    _bannerAutoScrollTimer?.cancel();
    _bannerAutoScrollTimer = Timer.periodic(
      const Duration(seconds: 4),
      (_) {
        if (!mounted ||
            _isBannerUserInteracting ||
            !_bannerPageController.hasClients) {
          return;
        }
        final bannerCount = ref.read(homeViewModelProvider).banners.length;
        if (bannerCount <= 1) return;
        final nextIndex = (_currentBannerIndex.value + 1) % bannerCount;
        _bannerPageController.animateToPage(
          nextIndex,
          duration: const Duration(milliseconds: 420),
          curve: Curves.easeOutCubic,
        );
      },
    );
  }

  void _pauseBannerAutoScroll() {
    _isBannerUserInteracting = true;
    _bannerAutoScrollTimer?.cancel();
    _bannerAutoScrollTimer = null;
  }

  void _resumeBannerAutoScroll() {
    if (!mounted) return;
    _isBannerUserInteracting = false;
    _startBannerAutoScroll();
  }

  void _onCategoryScroll() {
    if (!_categoryScrollController.hasClients) return;
    final maxExtent = _categoryScrollController.position.maxScrollExtent;
    if (maxExtent <= 0) return;
    final nextProgress =
        (_categoryScrollController.offset / maxExtent).clamp(0.0, 1.0);
    if ((nextProgress - _categoryScrollProgress.value).abs() >= 0.015) {
      _categoryScrollProgress.value = nextProgress;
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = null;
    _bannerAutoScrollTimer?.cancel();
    _bannerAutoScrollTimer = null;
    _bannerPageController.dispose();
    _currentBannerIndex.dispose();
    _categoryScrollController.removeListener(_onCategoryScroll);
    _categoryScrollController.dispose();
    _categoryScrollProgress.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final homeVM = ref.watch(homeViewModelProvider);
    final state = homeVM.state;
    final feed = state.data;

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: const IzithriftGlobalAppBar(
        activeDestination: IzithriftUpperNavDestination.home,
      ),
      body: RetroAmbientSnowflakes(
        child: Builder(
          builder: (context) {
            if (state.isError && feed == null) {
              return RetroErrorRetryView(
                errorMessage:
                    state.errorMessage ?? 'Đã xảy ra sự cố nạp dữ liệu.',
                onRetry: homeVM.loadHomeFeed,
              );
            }
            return _buildContent(
              context,
              ref,
              feed ?? const HomeFeedModel(),
              homeVM,
            );
          },
        ),
      ),
    );
  }

  /// Builds the carousel auction list strictly from real backend LIVE auctions.
  List<AuctionSummaryModel> _resolveCarouselAuctions(HomeFeedModel feed) {
    return List<AuctionSummaryModel>.from(feed.liveAuctions);
  }

  /// Builds New Arrivals horizontal carousel items strictly from real backend products.
  List<ProductSummaryModel> _resolveNewArrivals(HomeFeedModel feed) {
    return feed.latestProducts.take(10).toList();
  }

  /// Builds the product discovery feed strictly from real backend products.
  List<ProductSummaryModel> _resolveDiscoveryProducts(HomeFeedModel feed) {
    final merged = <ProductSummaryModel>[];
    final seenIds = <int>{};
    for (final item in feed.latestProducts) {
      if (item.id > 0 && seenIds.add(item.id)) {
        merged.add(item);
      }
    }
    return merged;
  }

  /// Maps real backend featured sellers to storefront card view models (zero mock shops).
  List<_NearbyShopCardData> _resolveNearbyShops(
    List<FeaturedSellerModel> backendSellers,
    HomeViewModel homeVM,
  ) {
    final result = <_NearbyShopCardData>[];
    final seenIds = <int>{};

    const coverAssets = [
      ProductImageResolver.assetDenimJeans,
      ProductImageResolver.assetVarsityJacket,
      ProductImageResolver.assetLeatherBag,
      ProductImageResolver.assetRetroSneakers,
      ProductImageResolver.assetMechanicalWatch,
      ProductImageResolver.assetFlannelShirt,
      ProductImageResolver.assetKnitCardigan,
      ProductImageResolver.assetFilmCamera,
    ];

    for (var i = 0; i < backendSellers.length; i++) {
      final s = backendSellers[i];
      final targetId = s.targetSellerId;
      if (targetId <= 0 || !seenIds.add(targetId)) continue;

      final sellerProducts = homeVM.featuredProductsForSeller(s, limit: 3);
      String? coverUrl;
      for (final p in sellerProducts) {
        final candidate = p.primaryThumbnailUrl ?? p.primaryImageUrl;
        if (candidate != null &&
            candidate.trim().isNotEmpty &&
            (candidate.startsWith('http://') ||
                candidate.startsWith('https://'))) {
          coverUrl = candidate.trim();
          break;
        }
      }

      final activeCount = s.activeListingsCount > 0
          ? s.activeListingsCount
          : sellerProducts.length;

      result.add(
        _NearbyShopCardData(
          sellerId: targetId,
          shopName: s.shopName,
          district: (s.region != null && s.region!.trim().isNotEmpty)
              ? s.region!.trim()
              : 'TP. Hồ Chí Minh',
          distanceLabel: ProductImageResolver.nearbyDistanceLabel(
            sellerId: targetId,
          ),
          specialtyTag: 'Đồ si tuyển chọn',
          avatarUrl: s.avatarUrl,
          coverImageUrl: coverUrl,
          fallbackCoverAsset: coverAssets[i % coverAssets.length],
          ratingAvg: s.ratingAvg > 0 ? s.ratingAvg : 5.0,
          completedOrdersCount: s.completedOrdersCount,
          activeItemsCount: activeCount,
        ),
      );
    }

    return result;
  }

  Widget _buildContent(
    BuildContext context,
    WidgetRef ref,
    HomeFeedModel feed,
    HomeViewModel homeVM,
  ) {
    final carouselAuctions = _resolveCarouselAuctions(feed);
    final newArrivals = _resolveNewArrivals(feed);
    final nearbyShops = _resolveNearbyShops(feed.featuredSellers, homeVM);
    final discoveryProducts = _resolveDiscoveryProducts(feed);
    final isInitialLoading = homeVM.state.isLoading &&
        carouselAuctions.isEmpty &&
        newArrivals.isEmpty &&
        nearbyShops.isEmpty;

    return RefreshIndicator(
      onRefresh: () async {
        await Future.wait([
          homeVM.refresh(),
          ref
              .read(catalogSearchViewModelProvider)
              .loadTaxonomy(forceRefresh: true),
        ]);
      },
      color: AppColors.ctaTerracotta,
      backgroundColor: AppColors.surfaceCard,
      child: CustomScrollView(
        slivers: [
          // ── 1. Search Bar + Adjacent Dedicated Filter Button ─────────────
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(
                DesignTokens.spaceLg,
                DesignTokens.spaceMd,
                DesignTokens.spaceLg,
                DesignTokens.spaceMd,
              ),
              child: Row(
                children: [
                  Expanded(
                    child: RetroSearchPill(
                      placeholder: 'Tìm kiếm sản phẩm, thương hiệu...',
                      showTrailingFilter: false,
                      onTap: () => context.push(
                        '${AppRoutes.search}?mode=search&autofocus=true',
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Material(
                    color: AppColors.surfaceCard,
                    borderRadius: DesignTokens.borderRadiusFull,
                    child: InkWell(
                      onTap: () => _openQuickFilterBottomSheet(context),
                      borderRadius: DesignTokens.borderRadiusFull,
                      child: Ink(
                        width: 46,
                        height: 46,
                        decoration: BoxDecoration(
                          color: AppColors.surfaceCard,
                          shape: BoxShape.circle,
                          border: Border.all(
                            color: AppColors.borderWarm,
                            width: 1,
                          ),
                          boxShadow: DesignTokens.cardElevation,
                        ),
                        child: const Icon(
                          Icons.tune_rounded,
                          color: AppColors.pineDeep,
                          size: 21,
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),

          // ── 2. Visually Contained Fashion Categories + Scroll Indicator ──
          SliverToBoxAdapter(
            child: _buildCategoriesContainer(context, feed.categories),
          ),
          const SliverToBoxAdapter(
            child: SizedBox(height: DesignTokens.spaceMd + 2),
          ),

          // ── 3. Promotional Hero Banner Carousel (Auto-slide 4s + Dots) ───
          SliverToBoxAdapter(
            child: _buildHeroBannerCarousel(context, homeVM.banners),
          ),
          const SliverToBoxAdapter(
            child: SizedBox(height: DesignTokens.spaceLg + 4),
          ),

          // ── 4. Live Auctions ("Đấu giá đang diễn ra") — Horizontal Carousel
          if (carouselAuctions.isNotEmpty) ...[
            SliverToBoxAdapter(
              child: _buildAuctionCarouselModule(context, ref, carouselAuctions),
            ),
            const SliverToBoxAdapter(
              child: SizedBox(height: DesignTokens.spaceLg + 4),
            ),
          ],

          if (isInitialLoading)
            const SliverToBoxAdapter(
              child: Padding(
                padding: EdgeInsets.symmetric(vertical: 40),
                child: Center(
                  child: CircularProgressIndicator(color: AppColors.pineDeep),
                ),
              ),
            )
          else ...[
            // ── 5. New Arrivals ("Hàng mới lên kệ") — Horizontal Carousel ──
            if (newArrivals.isNotEmpty) ...[
              SliverToBoxAdapter(
                child: _buildNewArrivalsCarouselSection(
                  context,
                  newArrivals,
                  homeVM,
                ),
              ),
              const SliverToBoxAdapter(
                child: SizedBox(height: DesignTokens.spaceXl),
              ),
            ],

            // ── 6. Nearby Thrift Shops ("Tiệm đồ si ở gần bạn") — Store Cards
            if (nearbyShops.isNotEmpty) ...[
              SliverToBoxAdapter(
                child: _buildNearbyThriftShopsSection(context, nearbyShops),
              ),
              const SliverToBoxAdapter(
                child: SizedBox(height: DesignTokens.spaceXl),
              ),
            ],

            // ── 7. Discovery Feed ("Bạn có thể đang tìm kiếm") — Lazy SliverGrid
            if (discoveryProducts.isNotEmpty)
              ..._buildSecondhandDiscoveryFeedSlivers(
                context,
                discoveryProducts,
                homeVM,
              ),
          ],

          const SliverToBoxAdapter(
            child: SizedBox(height: DesignTokens.space2xl),
          ),
        ],
      ),
    );
  }

  /// Opens the standalone "Bộ lọc sản phẩm" bottom sheet directly on Home.
  /// Only after the user taps "Áp dụng bộ lọc" does it navigate to the
  /// dedicated "Sản phẩm đã lọc" results screen.
  void _openQuickFilterBottomSheet(BuildContext context) {
    final searchVM = ref.read(catalogSearchViewModelProvider);
    searchVM.loadTaxonomy();
    ProductFilterBottomSheet.show(
      context,
      title: 'Bộ lọc sản phẩm',
      initialQuery: const ProductFilterQuery(sort: 'newest'),
      taxonomy: searchVM.taxonomy,
      onApply: (selectedQuery) {
        if (!mounted) return;
        context.push(
          '${AppRoutes.search}?mode=filtered&title=${Uri.encodeComponent('Sản phẩm đã lọc')}',
          extra: selectedQuery,
        );
      },
    );
  }

  // ---------------------------------------------------------------------------
  // 2. Visually Contained Compact Categories Card + Horizontal Scroll Indicator
  // ---------------------------------------------------------------------------
  List<_HomeCategoryEntry> _resolveHomeCategories(
    List<CategoryModel> taxonomyCategories,
    List<dynamic> backendCategories,
  ) {
    final entries = <_HomeCategoryEntry>[];
    final seenIds = <int>{};

    void appendCategoryModel(CategoryModel category) {
      if (category.id > 0 && seenIds.add(category.id)) {
        entries.add(_HomeCategoryEntry(id: category.id, name: category.name));
      }
      for (final child in category.children) {
        appendCategoryModel(child);
      }
    }

    if (taxonomyCategories.isNotEmpty) {
      for (final category in taxonomyCategories) {
        appendCategoryModel(category);
      }
    } else if (backendCategories.isNotEmpty) {
      for (final item in backendCategories) {
        if (item is CategoryModel) {
          appendCategoryModel(item);
        } else {
          final id = item.id as int?;
          final name = item.name as String?;
          if (id != null &&
              id > 0 &&
              name != null &&
              name.trim().isNotEmpty &&
              seenIds.add(id)) {
            entries.add(_HomeCategoryEntry(id: id, name: name.trim()));
          }
        }
      }
    }

    return entries;
  }

  Widget _buildCategoriesContainer(
    BuildContext context,
    List<dynamic> backendCategories,
  ) {
    return Consumer(
      builder: (context, innerRef, _) {
        final taxonomyCategories = innerRef.watch(
          catalogSearchViewModelProvider.select(
            (vm) => vm.taxonomy?.categories ?? const <CategoryModel>[],
          ),
        );
        final categories =
            _resolveHomeCategories(taxonomyCategories, backendCategories);
        if (categories.isEmpty) {
          return const SizedBox.shrink();
        }
        return _buildCategoriesCardContent(context, categories);
      },
    );
  }

  Widget _buildCategoriesCardContent(
    BuildContext context,
    List<_HomeCategoryEntry> categories,
  ) {

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: DesignTokens.spaceLg),
      child: Container(
        padding: const EdgeInsets.fromLTRB(12, 11, 12, 10),
        decoration: BoxDecoration(
          color: AppColors.surfaceCard,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: AppColors.borderWarm),
          boxShadow: DesignTokens.cardElevation,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // Header row with "Khác" 2-option navigation menu
            Row(
              children: [
                const Icon(
                  Icons.checkroom_rounded,
                  size: 15,
                  color: AppColors.pineDeep,
                ),
                const SizedBox(width: 6),
                Text(
                  'Danh mục sản phẩm',
                  style: AppTypography.bodySmall.copyWith(
                    fontWeight: FontWeight.w800,
                    fontSize: 13,
                    color: AppColors.pineDeep,
                  ),
                ),
                const Spacer(),
                InkWell(
                  onTap: () => _showMoreNavigationSheet(context),
                  borderRadius: DesignTokens.borderRadiusFull,
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 6,
                      vertical: 2,
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          'Khác',
                          style: AppTypography.caption.copyWith(
                            fontSize: 11.5,
                            fontWeight: FontWeight.w700,
                            color: AppColors.ctaTerracotta,
                          ),
                        ),
                        const SizedBox(width: 2),
                        const Icon(
                          Icons.grid_view_rounded,
                          size: 13,
                          color: AppColors.ctaTerracotta,
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),

            // Horizontally scrollable categories from API taxonomy
            SizedBox(
              height: 76,
              child: ListView.separated(
                controller: _categoryScrollController,
                scrollDirection: Axis.horizontal,
                physics: const BouncingScrollPhysics(),
                itemCount: categories.length,
                separatorBuilder: (_, _) => const SizedBox(width: 8),
                itemBuilder: (context, index) {
                  final category = categories[index];
                  final style = _resolveCategoryStyle(category.name, index);
                  return SizedBox(
                    width: 68,
                    child: Material(
                      color: Colors.transparent,
                      child: InkWell(
                        borderRadius: BorderRadius.circular(14),
                        onTap: () {
                          final query =
                              ProductFilterQuery(categoryId: category.id);
                          ref
                              .read(catalogSearchViewModelProvider)
                              .search(query);
                          context.push(
                            '${AppRoutes.search}?mode=filtered&title=${Uri.encodeComponent(category.name)}',
                            extra: query,
                          );
                        },
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Container(
                              width: 44,
                              height: 44,
                              decoration: BoxDecoration(
                                color: style.tileTint,
                                borderRadius: BorderRadius.circular(14),
                                border: Border.all(
                                  color: style.iconColor.withValues(alpha: 0.22),
                                ),
                              ),
                              alignment: Alignment.center,
                              child: FashionCategoryIcon(
                                glyph: style.glyph,
                                color: style.iconColor,
                                size: 22,
                              ),
                            ),
                            const SizedBox(height: 5),
                            Text(
                              category.name,
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              textAlign: TextAlign.center,
                              style: AppTypography.caption.copyWith(
                                fontSize: 10,
                                fontWeight: FontWeight.w700,
                                color: AppColors.textCharcoal,
                                height: 1.12,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  );
                },
              ),
            ),
            const SizedBox(height: 8),

            // Subtle horizontal scroll progress indicator
            Center(
              child: SizedBox(
                width: 68,
                height: 4,
                child: LayoutBuilder(
                  builder: (context, constraints) {
                    const thumbWidth = 24.0;
                    final travel =
                        (constraints.maxWidth - thumbWidth).clamp(0.0, 68.0);
                    return Stack(
                      children: [
                        Container(
                          width: constraints.maxWidth,
                          height: 4,
                          decoration: BoxDecoration(
                            color: AppColors.borderWarm.withValues(alpha: 0.75),
                            borderRadius: DesignTokens.borderRadiusFull,
                          ),
                        ),
                        RepaintBoundary(
                          child: ValueListenableBuilder<double>(
                            valueListenable: _categoryScrollProgress,
                            builder: (context, progress, child) {
                              return Transform.translate(
                                offset: Offset(travel * progress, 0),
                                child: child,
                              );
                            },
                            child: Container(
                              width: thumbWidth,
                              height: 4,
                              decoration: BoxDecoration(
                                color: AppColors.pineDeep,
                                borderRadius: DesignTokens.borderRadiusFull,
                              ),
                            ),
                          ),
                        ),
                      ],
                    );
                  },
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// Displays the "Khác" navigation sheet with exactly 2 clear routes:
  /// 1. Danh mục sản phẩm (/discover?tab=categories)
  /// 2. Thương hiệu phổ biến (/discover?tab=brands)
  void _showMoreNavigationSheet(BuildContext context) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: AppColors.canvasParchment,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (sheetCtx) {
        return SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(18, 12, 18, 22),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: AppColors.borderWarm,
                      borderRadius: DesignTokens.borderRadiusFull,
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                Text(
                  'Khám phá thêm',
                  style: AppTypography.headingMedium.copyWith(
                    fontSize: 18,
                    color: AppColors.pineDeep,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  'Chọn khu vực bạn muốn duyệt trên izithrift',
                  style: AppTypography.caption.copyWith(
                    fontSize: 12,
                    color: AppColors.textMuted,
                  ),
                ),
                const SizedBox(height: 14),
                _buildMoreNavigationOption(
                  context: sheetCtx,
                  title: 'Danh mục sản phẩm',
                  subtitle: 'Duyệt toàn bộ nhóm quần áo, giày, túi & phụ kiện đồ si',
                  icon: Icons.checkroom_rounded,
                  accentColor: AppColors.pineDeep,
                  onTap: () {
                    Navigator.of(sheetCtx).pop();
                    context.push(AppRoutes.discoverPath(tab: 'categories'));
                  },
                ),
                const SizedBox(height: 10),
                _buildMoreNavigationOption(
                  context: sheetCtx,
                  title: 'Thương hiệu phổ biến',
                  subtitle: 'Khám phá các nhãn hiệu vintage & secondhand được săn đón',
                  icon: Icons.workspace_premium_outlined,
                  accentColor: AppColors.ctaTerracotta,
                  onTap: () {
                    Navigator.of(sheetCtx).pop();
                    context.push(AppRoutes.discoverPath(tab: 'brands'));
                  },
                ),
              ],
            ),
          ),
        );
      },
    );
  }

  Widget _buildMoreNavigationOption({
    required BuildContext context,
    required String title,
    required String subtitle,
    required IconData icon,
    required Color accentColor,
    required VoidCallback onTap,
  }) {
    return Material(
      color: AppColors.surfaceCard,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Ink(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
          decoration: BoxDecoration(
            color: AppColors.surfaceCard,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: AppColors.borderWarm),
            boxShadow: DesignTokens.cardElevation,
          ),
          child: Row(
            children: [
              Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(
                  color: accentColor.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(
                    color: accentColor.withValues(alpha: 0.24),
                  ),
                ),
                child: Icon(icon, color: accentColor, size: 21),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: AppTypography.bodyMedium.copyWith(
                        fontSize: 14.5,
                        fontWeight: FontWeight.w700,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      subtitle,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.caption.copyWith(
                        fontSize: 11.5,
                        color: AppColors.textMuted,
                        height: 1.3,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Icon(
                Icons.arrow_forward_ios_rounded,
                size: 14,
                color: accentColor,
              ),
            ],
          ),
        ),
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // 3. Promotional Hero Banner Carousel (PageView.builder + 4s Auto-Slide + Dots)
  // ---------------------------------------------------------------------------
  List<Color> _bannerGradientColors(String themeKey, int index) {
    switch (themeKey.toLowerCase()) {
      case 'burgundy':
        return const [
          Color(0xFF4F1D24),
          Color(0xFF873A43),
          Color(0xFFA24B54),
        ];
      case 'vintagebrown':
      case 'vintage_brown':
      case 'gold':
        return const [
          Color(0xFF4E3928),
          Color(0xFF7B5B3F),
          Color(0xFF9C7652),
        ];
      case 'terracotta':
        return const [
          Color(0xFF6B2D1C),
          Color(0xFFA84227),
          Color(0xFFC65335),
        ];
      case 'pine':
        return const [
          Color(0xFF103728),
          AppColors.pineDeep,
          Color(0xFF1F6349),
        ];
      default:
        final palettes = <List<Color>>[
          const [Color(0xFF103728), AppColors.pineDeep, Color(0xFF1F6349)],
          const [Color(0xFF4F1D24), Color(0xFF873A43), Color(0xFFA24B54)],
          const [Color(0xFF4E3928), Color(0xFF7B5B3F), Color(0xFF9C7652)],
          const [Color(0xFF6B2D1C), Color(0xFFA84227), Color(0xFFC65335)],
        ];
        return palettes[index % palettes.length];
    }
  }

  IconData _bannerBadgeIcon(String? targetType) {
    switch (targetType?.toUpperCase()) {
      case 'AUCTION':
        return Icons.gavel_rounded;
      case 'SELLER':
      case 'SHOP':
      case 'STORE':
        return Icons.storefront_rounded;
      case 'PRODUCT':
      case 'SEARCH':
        return Icons.local_offer_rounded;
      default:
        return Icons.park_rounded;
    }
  }

  void _handleBannerTap(BuildContext context, HomeBannerModel banner) {
    final deepLink = banner.deepLinkRoute?.trim();
    if (deepLink != null && deepLink.startsWith('/')) {
      final parsedPath = Uri.tryParse(deepLink)?.path ?? deepLink;
      final useGo = deepLink == AppRoutes.auctions ||
          deepLink == AppRoutes.messages ||
          deepLink == AppRoutes.home ||
          deepLink == AppRoutes.profile;
      if (!AppRouter.isGuestAllowedLocation(parsedPath)) {
        final allowed = requireAuthOrPrompt(
          context,
          ref,
          featureTitle: 'Đăng nhập để tiếp tục',
          description:
              'Vui lòng đăng nhập tài khoản izithrift để truy cập tính năng này.',
          intendedTarget: PendingNavigationTarget(
            route: deepLink,
            useGo: useGo,
          ),
        );
        if (!allowed) return;
      }
      if (useGo) {
        context.go(deepLink);
      } else {
        context.push(deepLink);
      }
      return;
    }

    final targetType = banner.targetType?.trim().toUpperCase();
    final targetId = banner.targetId;

    switch (targetType) {
      case 'AUCTION':
        if (targetId != null && targetId > 0) {
          context.push(AppRoutes.auctionRoomPath(targetId));
        } else {
          context.go(AppRoutes.auctions);
        }
        return;

      case 'PRODUCT':
        if (targetId != null && targetId > 0) {
          context.push(AppRoutes.productDetailPath(targetId));
        } else {
          context.push(AppRoutes.discover);
        }
        return;

      case 'SELLER':
      case 'SHOP':
      case 'STORE':
        if (targetId != null && targetId > 0) {
          context.push(AppRoutes.sellerStorefrontPath(targetId));
        } else {
          context.push(AppRoutes.featuredSellers);
        }
        return;

      case 'CATEGORY':
        if (targetId != null && targetId > 0) {
          final query = ProductFilterQuery(categoryId: targetId);
          ref.read(catalogSearchViewModelProvider).search(query);
          context.push(
            '${AppRoutes.search}?mode=filtered&title=${Uri.encodeComponent(banner.title.replaceAll('\n', ' '))}',
            extra: query,
          );
        } else {
          context.push(AppRoutes.discoverPath(tab: 'categories'));
        }
        return;

      case 'BRAND':
        context.push(AppRoutes.discoverPath(tab: 'brands'));
        return;

      case 'SEARCH':
        final keyword = (banner.subtitle != null && banner.subtitle!.isNotEmpty)
            ? banner.subtitle!
            : banner.title.replaceAll('\n', ' ');
        final searchVM = ref.read(catalogSearchViewModelProvider);
        searchVM.addRecentKeyword(keyword);
        searchVM.search(ProductFilterQuery(q: keyword));
        context.push(AppRoutes.search);
        return;

      case 'ORDER':
        if (targetId != null && targetId > 0) {
          context.push(AppRoutes.orderDetailPath(targetId));
        } else {
          context.push(AppRoutes.myOrders);
        }
        return;

      default:
        context.push(AppRoutes.discover);
        return;
    }
  }

  Widget _buildBannerArtwork(HomeBannerModel banner, int index) {
    const defaultAssets = [
      ProductImageResolver.assetVarsityJacket,
      ProductImageResolver.assetFilmCamera,
      ProductImageResolver.assetLeatherBag,
      ProductImageResolver.assetDenimJeans,
    ];
    final assetPath =
        banner.fallbackAsset ?? defaultAssets[index % defaultAssets.length];
    final hasNetworkImage =
        banner.imageUrl != null &&
        banner.imageUrl!.trim().isNotEmpty &&
        (banner.imageUrl!.startsWith('http://') ||
            banner.imageUrl!.startsWith('https://'));

    final Widget imageWidget = hasNetworkImage
        ? Image.network(
            banner.imageUrl!,
            fit: BoxFit.cover,
            cacheWidth: 500,
            errorBuilder: (_, _, _) => Image.asset(
              assetPath,
              fit: BoxFit.cover,
              cacheWidth: 500,
            ),
          )
        : Image.asset(
            assetPath,
            fit: BoxFit.cover,
            cacheWidth: 500,
          );

    return Container(
      width: 104,
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: AppColors.starGold.withValues(alpha: 0.42),
          width: 1.2,
        ),
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(13),
        child: Stack(
          fit: StackFit.expand,
          children: [
            imageWidget,
            DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [
                    Colors.transparent,
                    Colors.black.withValues(alpha: 0.50),
                  ],
                ),
              ),
            ),
            if (banner.tagLabel != null && banner.tagLabel!.isNotEmpty)
              Align(
                alignment: Alignment.bottomCenter,
                child: Container(
                  margin: const EdgeInsets.only(bottom: 6),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 7,
                    vertical: 2,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.pineDeep.withValues(alpha: 0.88),
                    borderRadius: DesignTokens.borderRadiusFull,
                  ),
                  child: Text(
                    banner.tagLabel!,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontFamily: AppTypography.fontBody,
                      fontSize: 9.5,
                      fontWeight: FontWeight.w700,
                      color: AppColors.starGold,
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _buildBannerSlideCard(
    BuildContext context,
    HomeBannerModel banner,
    int index,
  ) {
    final gradientColors = _bannerGradientColors(banner.themeKey, index);

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: DesignTokens.spaceLg),
      child: GestureDetector(
        key: Key('home_banner_slide_$index'),
        onTap: () => _handleBannerTap(context, banner),
        child: Container(
          decoration: BoxDecoration(
            borderRadius: DesignTokens.borderRadiusBanner,
            boxShadow: DesignTokens.bannerElevation,
          ),
          child: ClipRRect(
            borderRadius: DesignTokens.borderRadiusBanner,
            child: SnowfallOverlay(
              maxFlakes: 8,
              child: Container(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    colors: gradientColors,
                    stops: const [0.0, 0.55, 1.0],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                ),
                child: Stack(
                  clipBehavior: Clip.antiAlias,
                  children: [
                    Positioned(
                      right: -22,
                      bottom: -26,
                      child: Container(
                        width: 155,
                        height: 155,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          gradient: RadialGradient(
                            colors: [
                              AppColors.starGold.withValues(alpha: 0.28),
                              Colors.transparent,
                            ],
                          ),
                        ),
                      ),
                    ),
                    Positioned(
                      top: 10,
                      right: 108,
                      child: Icon(
                        Icons.auto_awesome_rounded,
                        size: 18,
                        color: AppColors.starGold.withValues(alpha: 0.72),
                      ),
                    ),
                    Positioned(
                      right: 14,
                      top: 14,
                      bottom: 14,
                      child: _buildBannerArtwork(banner, index),
                    ),
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 14, 128, 14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 9,
                              vertical: 3.5,
                            ),
                            decoration: BoxDecoration(
                              color: AppColors.creamBadgeBg,
                              borderRadius: DesignTokens.borderRadiusFull,
                            ),
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Icon(
                                  _bannerBadgeIcon(banner.targetType),
                                  size: 11,
                                  color: AppColors.pineDeep,
                                ),
                                const SizedBox(width: 4),
                                Flexible(
                                  child: Text(
                                    banner.badgeText.toUpperCase(),
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      fontFamily: AppTypography.fontBody,
                                      fontSize: 9.5,
                                      fontWeight: FontWeight.w800,
                                      color: AppColors.pineDeep,
                                      letterSpacing: 0.3,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 6),
                          Expanded(
                            child: Align(
                              alignment: Alignment.centerLeft,
                              child: Text(
                                banner.title,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontFamily: AppTypography.fontHeading,
                                  fontSize: 18,
                                  fontWeight: FontWeight.w800,
                                  color: Colors.white,
                                  height: 1.18,
                                  letterSpacing: -0.3,
                                ),
                              ),
                            ),
                          ),
                          const SizedBox(height: 8),
                          Material(
                            color: AppColors.ctaTerracotta,
                            borderRadius: DesignTokens.borderRadiusFull,
                            child: InkWell(
                              onTap: () => _handleBannerTap(context, banner),
                              borderRadius: DesignTokens.borderRadiusFull,
                              child: Padding(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 13,
                                  vertical: 7,
                                ),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Text(
                                      banner.ctaLabel,
                                      style: const TextStyle(
                                        fontFamily: AppTypography.fontBody,
                                        fontSize: 12,
                                        fontWeight: FontWeight.w700,
                                        color: Colors.white,
                                      ),
                                    ),
                                    const SizedBox(width: 5),
                                    const Icon(
                                      Icons.arrow_forward_rounded,
                                      size: 14,
                                      color: Colors.white,
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildHeroBannerCarousel(
    BuildContext context,
    List<HomeBannerModel> banners,
  ) {
    final slides = banners.isNotEmpty ? banners : HomeViewModel.fallbackBanners;
    return Column(
      children: [
        SizedBox(
          height: 172,
          child: Listener(
            onPointerDown: (_) => _pauseBannerAutoScroll(),
            onPointerUp: (_) => _resumeBannerAutoScroll(),
            onPointerCancel: (_) => _resumeBannerAutoScroll(),
            child: PageView.builder(
              key: const Key('home_banner_carousel'),
              controller: _bannerPageController,
              itemCount: slides.length,
              onPageChanged: (index) {
                if (!mounted) return;
                _currentBannerIndex.value = index;
              },
              itemBuilder: (context, index) =>
                  _buildBannerSlideCard(context, slides[index], index),
            ),
          ),
        ),
        if (slides.length > 1) ...[
          const SizedBox(height: 10),
          ValueListenableBuilder<int>(
            valueListenable: _currentBannerIndex,
            builder: (context, currentIndex, _) {
              final activeIndex = currentIndex.clamp(0, slides.length - 1);
              return Row(
                key: const Key('home_banner_dot_indicators'),
                mainAxisAlignment: MainAxisAlignment.center,
                children: List.generate(slides.length, (index) {
                  final isActive = index == activeIndex;
                  return GestureDetector(
                    onTap: () {
                      if (!_bannerPageController.hasClients) return;
                      _bannerPageController.animateToPage(
                        index,
                        duration: const Duration(milliseconds: 320),
                        curve: Curves.easeOutCubic,
                      );
                    },
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 220),
                      margin: const EdgeInsets.symmetric(horizontal: 3.5),
                      width: isActive ? 22 : 7,
                      height: 7,
                      decoration: BoxDecoration(
                        color: isActive
                            ? AppColors.pineDeep
                            : AppColors.borderWarm,
                        borderRadius: DesignTokens.borderRadiusFull,
                      ),
                    ),
                  );
                }),
              );
            },
          ),
        ],
      ],
    );
  }

  // ---------------------------------------------------------------------------
  // 4. Live Auctions ("Đấu giá đang diễn ra") — Distinctive Live Header + Carousel
  // ---------------------------------------------------------------------------
  Widget _buildAuctionCarouselModule(
    BuildContext context,
    WidgetRef ref,
    List<AuctionSummaryModel> auctions,
  ) {
    final screenWidth = MediaQuery.sizeOf(context).width;
    final cardWidth = (screenWidth * 0.45).clamp(158.0, 184.0);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: DesignTokens.spaceLg),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              Container(
                padding: const EdgeInsets.all(7),
                decoration: BoxDecoration(
                  color: AppColors.priceCrimsonSoft,
                  borderRadius: BorderRadius.circular(11),
                  border: Border.all(color: AppColors.priceCrimsonBorder),
                ),
                child: const Icon(
                  Icons.gavel_rounded,
                  size: 17,
                  color: AppColors.priceCrimson,
                ),
              ),
              const SizedBox(width: 9),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: Text(
                            'Đấu giá đang diễn ra',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppTypography.headingMedium.copyWith(
                              fontSize: 18.5,
                              color: AppColors.textCharcoal,
                            ),
                          ),
                        ),
                        const SizedBox(width: 6),
                        Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 6,
                            vertical: 2,
                          ),
                          decoration: BoxDecoration(
                            color: AppColors.priceCrimson,
                            borderRadius: DesignTokens.borderRadiusFull,
                          ),
                          child: const Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(Icons.circle, size: 6, color: Colors.white),
                              SizedBox(width: 3),
                              Text(
                                'LIVE',
                                style: TextStyle(
                                  fontFamily: AppTypography.fontBody,
                                  fontSize: 9,
                                  fontWeight: FontWeight.w800,
                                  color: Colors.white,
                                  letterSpacing: 0.4,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 1),
                    Text(
                      '${auctions.length} phiên đang mở — đặt giá theo thời gian thực',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.caption.copyWith(
                        fontSize: 11,
                        color: AppColors.textMuted,
                      ),
                    ),
                  ],
                ),
              ),
              _buildSectionActionPill(
                label: 'Xem tất cả',
                color: AppColors.priceCrimson,
                onTap: () => context.go(AppRoutes.auctions),
              ),
            ],
          ),
        ),
        const SizedBox(height: DesignTokens.spaceMd),
        SizedBox(
          height: 222,
          child: ListView.separated(
            padding: const EdgeInsets.symmetric(horizontal: DesignTokens.spaceLg),
            scrollDirection: Axis.horizontal,
            physics: const BouncingScrollPhysics(),
            itemCount: auctions.length,
            separatorBuilder: (_, _) => const SizedBox(width: 11),
            itemBuilder: (context, index) {
              final auction = auctions[index];
              return SizedBox(
                width: cardWidth,
                child: RetroAuctionCard(
                  id: auction.id,
                  title: auction.title,
                  currentBid: auction.currentBid,
                  startingPrice: auction.startingPrice,
                  bidCount: auction.bidCount,
                  watchCount: auction.watchCount,
                  startsAt: auction.startsAt,
                  endsAt: auction.endsAt,
                  primaryImageUrl: auction.primaryImageUrl,
                  categoryName: auction.categoryName,
                  status: auction.status,
                  extendedCount: auction.extendedCount,
                  isOwner: auction.isOwner,
                  compactCarousel: true,
                  onTap: () => context.push(AppRoutes.auctionRoomPath(auction.id)),
                ),
              );
            },
          ),
        ),
      ],
    );
  }

  // ---------------------------------------------------------------------------
  // 5. New Arrivals ("Hàng mới lên kệ") — Gold Ribbon Editorial Header + Carousel
  // ---------------------------------------------------------------------------
  Widget _buildNewArrivalsCarouselSection(
    BuildContext context,
    List<ProductSummaryModel> products,
    HomeViewModel homeVM,
  ) {
    final screenWidth = MediaQuery.sizeOf(context).width;
    final cardWidth = (screenWidth * 0.43).clamp(154.0, 178.0);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: DesignTokens.spaceLg),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              Container(
                width: 4.5,
                height: 32,
                decoration: BoxDecoration(
                  gradient: const LinearGradient(
                    colors: [AppColors.starGold, AppColors.ctaTerracotta],
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                  ),
                  borderRadius: DesignTokens.borderRadiusFull,
                ),
              ),
              const SizedBox(width: 9),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'MỚI TUYỂN CHỌN HÔM NAY',
                      style: AppTypography.caption.copyWith(
                        fontSize: 9.5,
                        fontWeight: FontWeight.w800,
                        color: AppColors.ctaTerracotta,
                        letterSpacing: 0.7,
                      ),
                    ),
                    Text(
                      'Hàng mới lên kệ',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.headingMedium.copyWith(
                        fontSize: 18.5,
                        color: AppColors.pineDeep,
                      ),
                    ),
                  ],
                ),
              ),
              _buildSectionActionPill(
                label: 'Xem tất cả',
                color: AppColors.pineDeep,
                onTap: () => context.push(
                  '${AppRoutes.search}?mode=browse&title=${Uri.encodeComponent('Hàng mới lên kệ')}&sort=newest',
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: DesignTokens.spaceMd),
        SizedBox(
          height: 254,
          child: ListView.separated(
            padding: const EdgeInsets.symmetric(horizontal: DesignTokens.spaceLg),
            scrollDirection: Axis.horizontal,
            physics: const BouncingScrollPhysics(),
            itemCount: products.length,
            separatorBuilder: (_, _) => const SizedBox(width: 11),
            itemBuilder: (context, index) {
              final product = products[index];
              return SizedBox(
                width: cardWidth,
                child: RetroProductCard(
                  id: product.id,
                  title: product.displayTitle,
                  price: product.price,
                  primaryImageUrl: product.primaryImageUrl,
                  condition: product.condition,
                  categoryName: product.categoryName,
                  showConditionPercent: true,
                  sellerId: product.sellerId,
                  sellerName: product.displaySellerName,
                  sellerAvatarUrl: product.sellerAvatarUrl,
                  isOwner: product.isOwner,
                  isLiked: product.isFavorited,
                  onTap: () => context.push(
                    AppRoutes.productDetailPath(product.id),
                  ),
                  onLikeToggle: () =>
                      homeVM.toggleFavorite(context, product.id),
                ),
              );
            },
          ),
        ),
      ],
    );
  }

  // ---------------------------------------------------------------------------
  // 6. Nearby Thrift Shops ("Tiệm đồ si ở gần bạn") — Actual Storefront Cards
  // ---------------------------------------------------------------------------
  Widget _buildNearbyThriftShopsSection(
    BuildContext context,
    List<_NearbyShopCardData> shops,
  ) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: DesignTokens.spaceLg),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              Container(
                width: 34,
                height: 34,
                decoration: BoxDecoration(
                  color: AppColors.pineDeep,
                  shape: BoxShape.circle,
                  boxShadow: DesignTokens.cardElevation,
                ),
                child: const Icon(
                  Icons.storefront_rounded,
                  size: 17,
                  color: AppColors.creamBadgeBg,
                ),
              ),
              const SizedBox(width: 9),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Tiệm đồ si ở gần bạn',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.headingMedium.copyWith(
                        fontSize: 18.5,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                    const SizedBox(height: 1),
                    Text(
                      'Ghé thăm ${shops.length} tiệm secondhand uy tín quanh khu vực của bạn',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.caption.copyWith(
                        fontSize: 11,
                        color: AppColors.textMuted,
                      ),
                    ),
                  ],
                ),
              ),
              _buildSectionActionPill(
                label: 'Xem tất cả',
                color: AppColors.ctaTerracotta,
                onTap: () => context.push(AppRoutes.featuredSellers),
              ),
            ],
          ),
        ),
        const SizedBox(height: DesignTokens.spaceMd),

        // Horizontally scrollable thrift shop cards (Store cards, NOT product cards)
        SizedBox(
          height: 216,
          child: ListView.separated(
            padding: const EdgeInsets.symmetric(horizontal: DesignTokens.spaceLg),
            scrollDirection: Axis.horizontal,
            physics: const BouncingScrollPhysics(),
            itemCount: shops.length,
            separatorBuilder: (_, _) => const SizedBox(width: 12),
            itemBuilder: (context, index) {
              return _buildNearbyShopCard(context, shops[index], index);
            },
          ),
        ),
      ],
    );
  }

  Widget _buildNearbyShopCard(
    BuildContext context,
    _NearbyShopCardData shop,
    int index,
  ) {
    final Widget coverWidget = (shop.coverImageUrl != null &&
            shop.coverImageUrl!.isNotEmpty)
        ? Image.network(
            shop.coverImageUrl!,
            fit: BoxFit.cover,
            cacheWidth: 500,
            errorBuilder: (_, _, _) => Image.asset(
              shop.fallbackCoverAsset,
              fit: BoxFit.cover,
              cacheWidth: 500,
            ),
          )
        : Image.asset(
            shop.fallbackCoverAsset,
            fit: BoxFit.cover,
            cacheWidth: 500,
          );

    return SizedBox(
      width: 220,
      child: Material(
        color: AppColors.surfaceCard,
        borderRadius: BorderRadius.circular(16),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () => context.push(
            AppRoutes.sellerStorefrontPath(shop.sellerId),
          ),
          borderRadius: BorderRadius.circular(16),
          child: Ink(
            decoration: BoxDecoration(
              color: AppColors.surfaceCard,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: AppColors.borderWarm),
              boxShadow: DesignTokens.cardElevation,
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                // Store Cover Photo + Distance Pill + Verified Badge
                SizedBox(
                  height: 82,
                  child: Stack(
                    fit: StackFit.expand,
                    children: [
                      coverWidget,
                      DecoratedBox(
                        decoration: BoxDecoration(
                          gradient: LinearGradient(
                            begin: Alignment.topCenter,
                            end: Alignment.bottomCenter,
                            colors: [
                              Colors.black.withValues(alpha: 0.14),
                              Colors.black.withValues(alpha: 0.52),
                            ],
                          ),
                        ),
                      ),
                      Positioned(
                        top: 8,
                        left: 8,
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 7,
                            vertical: 3,
                          ),
                          decoration: BoxDecoration(
                            color: Colors.white.withValues(alpha: 0.94),
                            borderRadius: DesignTokens.borderRadiusFull,
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              const Icon(
                                Icons.location_on_rounded,
                                size: 11,
                                color: AppColors.ctaTerracotta,
                              ),
                              const SizedBox(width: 2.5),
                              Text(
                                shop.distanceLabel,
                                style: const TextStyle(
                                  fontFamily: AppTypography.fontBody,
                                  fontSize: 10,
                                  fontWeight: FontWeight.w800,
                                  color: AppColors.textCharcoal,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                      Positioned(
                        top: 8,
                        right: 8,
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 6.5,
                            vertical: 3,
                          ),
                          decoration: BoxDecoration(
                            color: AppColors.pineDeep.withValues(alpha: 0.9),
                            borderRadius: DesignTokens.borderRadiusFull,
                          ),
                          child: const Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(
                                Icons.verified_rounded,
                                size: 10.5,
                                color: AppColors.starGold,
                              ),
                              SizedBox(width: 3),
                              Text(
                                'Uy tín',
                                style: TextStyle(
                                  fontFamily: AppTypography.fontBody,
                                  fontSize: 9.5,
                                  fontWeight: FontWeight.w700,
                                  color: Colors.white,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                      // Friendly illustrated shop avatar anchored bottom-left of cover
                      Positioned(
                        left: 10,
                        bottom: 7,
                        child: Row(
                          children: [
                            RetroShopAvatar(
                              sellerId: shop.sellerId,
                              shopName: shop.shopName,
                              avatarUrl: shop.avatarUrl,
                              size: 32,
                              borderColor: Colors.white,
                              borderWidth: 1.8,
                            ),
                            if (shop.activeItemsCount > 0) ...[
                              const SizedBox(width: 7),
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 7,
                                  vertical: 2.5,
                                ),
                                decoration: BoxDecoration(
                                  color: Colors.black.withValues(alpha: 0.45),
                                  borderRadius: DesignTokens.borderRadiusFull,
                                ),
                                child: Text(
                                  '${shop.activeItemsCount} món đang bán',
                                  style: const TextStyle(
                                    fontFamily: AppTypography.fontBody,
                                    fontSize: 9.5,
                                    fontWeight: FontWeight.w600,
                                    color: Colors.white,
                                  ),
                                ),
                              ),
                            ],
                          ],
                        ),
                      ),
                    ],
                  ),
                ),

                // Store Details Body
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(11, 9, 11, 9),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              shop.shopName,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppTypography.bodyMedium.copyWith(
                                fontSize: 13.5,
                                fontWeight: FontWeight.w800,
                                color: AppColors.textCharcoal,
                                height: 1.15,
                              ),
                            ),
                            const SizedBox(height: 2.5),
                            Text(
                              shop.district,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppTypography.caption.copyWith(
                                fontSize: 10.8,
                                color: AppColors.textMuted,
                              ),
                            ),
                            const SizedBox(height: 6),
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 7.5,
                                vertical: 2.5,
                              ),
                              decoration: BoxDecoration(
                                color: AppColors.creamBadgeSoft,
                                borderRadius: DesignTokens.borderRadiusFull,
                                border: Border.all(
                                  color: AppColors.creamBadgeBorder,
                                ),
                              ),
                              child: Text(
                                shop.specialtyTag,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: AppTypography.caption.copyWith(
                                  fontSize: 10,
                                  fontWeight: FontWeight.w700,
                                  color: AppColors.creamBadgeText,
                                ),
                              ),
                            ),
                          ],
                        ),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Wrap(
                              spacing: 6,
                              runSpacing: 4,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    const Icon(
                                      Icons.star_rounded,
                                      size: 13,
                                      color: AppColors.starGold,
                                    ),
                                    const SizedBox(width: 2.5),
                                    Text(
                                      shop.ratingAvg.toStringAsFixed(1),
                                      style: AppTypography.caption.copyWith(
                                        fontSize: 11,
                                        fontWeight: FontWeight.w800,
                                        color: AppColors.textCharcoal,
                                      ),
                                    ),
                                  ],
                                ),
                                Text(
                                  '• ${shop.completedOrdersCount} đơn',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: AppTypography.caption.copyWith(
                                    fontSize: 10.5,
                                    color: AppColors.textMuted,
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 4),
                            Text(
                              'Ghé tiệm →',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppTypography.caption.copyWith(
                                fontSize: 10.5,
                                fontWeight: FontWeight.w800,
                                color: AppColors.pineDeep,
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // 7. "Bạn có thể đang tìm kiếm" — Filterable, Progressively Paginated Grid
  // ---------------------------------------------------------------------------
  List<ProductSummaryModel> _filterSecondhandItems(
    List<ProductSummaryModel> products,
  ) {
    if (_selectedSecondhandFilter == 'Tất cả') return products;
    return products.where((item) {
      final cat = (item.categoryName ?? '').toLowerCase();
      final title = item.title.toLowerCase();
      switch (_selectedSecondhandFilter) {
        case 'Áo & Tee':
          return cat.contains('tee') ||
              cat.contains('shirt') ||
              cat.contains('sweater') ||
              cat.contains('outerwear') ||
              cat.contains('áo') ||
              title.contains('tee') ||
              title.contains('áo') ||
              title.contains('sweater') ||
              title.contains('cardigan');
        case 'Denim & Quần':
          return cat.contains('jeans') ||
              cat.contains('denim') ||
              cat.contains('trousers') ||
              cat.contains('quần') ||
              title.contains('jeans') ||
              title.contains('denim') ||
              title.contains('quần');
        case 'Giày & Túi':
          return cat.contains('sneakers') ||
              cat.contains('bags') ||
              cat.contains('túi') ||
              cat.contains('giày') ||
              title.contains('sneakers') ||
              title.contains('giày') ||
              title.contains('túi') ||
              title.contains('boots');
        case 'Phụ kiện':
          return cat.contains('watches') ||
              cat.contains('accessories') ||
              cat.contains('phụ kiện') ||
              cat.contains('đồ cổ') ||
              title.contains('đồng hồ') ||
              title.contains('máy ảnh') ||
              title.contains('kính') ||
              title.contains('thắt lưng') ||
              title.contains('mũ');
        case 'Dưới 300K':
          return item.price <= 300000;
        default:
          return true;
      }
    }).toList();
  }

  List<Widget> _buildSecondhandDiscoveryFeedSlivers(
    BuildContext context,
    List<ProductSummaryModel> allProducts,
    HomeViewModel homeVM,
  ) {
    final filtered = _filterSecondhandItems(allProducts);
    final displayItems = filtered.isEmpty ? allProducts : filtered;
    final visibleItems = displayItems.take(_visibleFeedCount).toList();
    final remainingCount = displayItems.length - visibleItems.length;

    return [
      SliverToBoxAdapter(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
        // Distinctive Discovery Feed Editorial Header
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: DesignTokens.spaceLg),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 8.5,
                      vertical: 3,
                    ),
                    decoration: BoxDecoration(
                      color: AppColors.pineDeep.withValues(alpha: 0.1),
                      borderRadius: DesignTokens.borderRadiusFull,
                      border: Border.all(
                        color: AppColors.pineDeep.withValues(alpha: 0.2),
                      ),
                    ),
                    child: const Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(
                          Icons.explore_outlined,
                          size: 12,
                          color: AppColors.pineDeep,
                        ),
                        SizedBox(width: 4),
                        Text(
                          'GỢI Ý DÀNH CHO BẠN',
                          style: TextStyle(
                            fontFamily: AppTypography.fontBody,
                            fontSize: 9.5,
                            fontWeight: FontWeight.w800,
                            color: AppColors.pineDeep,
                            letterSpacing: 0.5,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const Spacer(),
                  _buildSectionActionPill(
                    label: 'Tìm thêm',
                    color: AppColors.pineDeep,
                    onTap: () => context.push(
                      '${AppRoutes.search}?mode=search&autofocus=true',
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 6),
              Row(
                crossAxisAlignment: CrossAxisAlignment.baseline,
                textBaseline: TextBaseline.alphabetic,
                children: [
                  Expanded(
                    child: Text(
                      'Bạn có thể đang tìm kiếm',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.headingMedium.copyWith(
                        fontSize: 20,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Text(
                    '${displayItems.length} món',
                    style: AppTypography.caption.copyWith(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w700,
                      color: AppColors.textMuted,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
        const SizedBox(height: DesignTokens.spaceSm + 2),

        // Filter Chips Strip
        SizedBox(
          height: 36,
          child: ListView.separated(
            padding: const EdgeInsets.symmetric(
              horizontal: DesignTokens.spaceLg,
            ),
            scrollDirection: Axis.horizontal,
            itemCount: _secondhandFilters.length,
            separatorBuilder: (_, _) => const SizedBox(width: 8),
            itemBuilder: (context, index) {
              final label = _secondhandFilters[index];
              final isSelected = _selectedSecondhandFilter == label;
              return ChoiceChip(
                label: Text(label),
                selected: isSelected,
                onSelected: (_) {
                  setState(() {
                    _selectedSecondhandFilter = label;
                    _visibleFeedCount = _feedBatchSize;
                  });
                },
                selectedColor: AppColors.pineDeep,
                backgroundColor: AppColors.surfaceCard,
                showCheckmark: false,
                labelStyle: AppTypography.caption.copyWith(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: isSelected ? Colors.white : AppColors.textCharcoal,
                ),
                side: BorderSide(
                  color: isSelected ? AppColors.pineDeep : AppColors.borderWarm,
                ),
                padding: const EdgeInsets.symmetric(horizontal: 10),
              );
            },
          ),
        ),
        const SizedBox(height: DesignTokens.spaceMd),
          ],
        ),
      ),

      // Lazy 2-Column Compact Product SliverGrid (avoids shrinkWrap layout cost)
      SliverPadding(
        padding: const EdgeInsets.symmetric(horizontal: DesignTokens.spaceMd),
        sliver: SliverGrid(
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 2,
            childAspectRatio: 0.70,
            crossAxisSpacing: 9,
            mainAxisSpacing: 10,
          ),
          delegate: SliverChildBuilderDelegate(
            (context, index) {
              final product = visibleItems[index];
              final distance = ProductImageResolver.nearbyDistanceLabel(
                productId: product.id,
                sellerId: product.sellerId,
              );
              return RetroProductCard(
                id: product.id,
                title: product.displayTitle,
                price: product.price,
                primaryImageUrl: product.primaryImageUrl,
                condition: product.condition,
                categoryName: product.categoryName,
                distanceLabel: distance,
                showConditionPercent: true,
                sellerId: product.sellerId,
                sellerName: product.displaySellerName,
                sellerAvatarUrl: product.sellerAvatarUrl,
                isOwner: product.isOwner,
                isLiked: product.isFavorited,
                onTap: () => context.push(
                  AppRoutes.productDetailPath(product.id),
                ),
                onLikeToggle: () => homeVM.toggleFavorite(context, product.id),
              );
            },
            childCount: visibleItems.length,
          ),
        ),
      ),

      // Progressive Pagination Footer
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(
            DesignTokens.spaceLg,
            16,
            DesignTokens.spaceLg,
            0,
          ),
          child: Column(
            children: [
              Text(
                'Đang hiển thị ${visibleItems.length} / ${displayItems.length} sản phẩm',
                style: AppTypography.caption.copyWith(
                  color: AppColors.textMuted,
                  fontWeight: FontWeight.w600,
                ),
              ),
              if (remainingCount > 0) ...[
                const SizedBox(height: 10),
                SizedBox(
                  width: double.infinity,
                  child: OutlinedButton.icon(
                    style: OutlinedButton.styleFrom(
                      foregroundColor: AppColors.pineDeep,
                      backgroundColor: AppColors.surfaceCard,
                      side: const BorderSide(
                        color: AppColors.pineDeep,
                        width: 1.25,
                      ),
                      shape: const StadiumBorder(),
                      padding: const EdgeInsets.symmetric(vertical: 12),
                    ),
                    onPressed: () {
                      setState(() {
                        _visibleFeedCount = (_visibleFeedCount + _feedBatchSize)
                            .clamp(0, displayItems.length);
                      });
                    },
                    icon: const Icon(Icons.expand_more_rounded, size: 19),
                    label: Text(
                      'Xem thêm sản phẩm (còn $remainingCount món)',
                      style: const TextStyle(
                        fontFamily: AppTypography.fontBody,
                        fontWeight: FontWeight.w700,
                        fontSize: 13,
                      ),
                    ),
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    ];
  }

  Widget _buildSectionActionPill({
    required String label,
    required Color color,
    required VoidCallback onTap,
  }) {
    return InkWell(
      onTap: onTap,
      borderRadius: DesignTokens.borderRadiusFull,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              label,
              style: AppTypography.caption.copyWith(
                fontSize: 12,
                fontWeight: FontWeight.w700,
                color: color,
              ),
            ),
            const SizedBox(width: 2),
            Icon(Icons.arrow_forward_ios_rounded, size: 11, color: color),
          ],
        ),
      ),
    );
  }
}
