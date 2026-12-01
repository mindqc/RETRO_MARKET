import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/izithrift_global_app_bar.dart';
import '../../../core/widgets/retro_design_primitives.dart';
import '../../../core/widgets/retro_product_image.dart';
import '../../../core/widgets/retro_shop_avatar.dart';
import '../../catalog/models/product_summary_model.dart';
import '../models/featured_seller_model.dart';
import '../viewmodels/home_view_model.dart';

/// M-HM-02: Curated Collections & Featured Stores
class FeaturedSellersAndCollectionsScreen extends ConsumerStatefulWidget {
  const FeaturedSellersAndCollectionsScreen({super.key});

  @override
  ConsumerState<FeaturedSellersAndCollectionsScreen> createState() =>
      _FeaturedSellersAndCollectionsScreenState();
}

class _FeaturedSellersAndCollectionsScreenState
    extends ConsumerState<FeaturedSellersAndCollectionsScreen> {
  static const int _sellersPerPage = 4;

  String _selectedRegion = 'Tất cả';
  int _currentPage = 1;

  final ScrollController _scrollController = ScrollController();
  final GlobalKey _sellerSectionKey = GlobalKey();

  final List<Map<String, dynamic>> _curatedCollections = const [
    {
      'title': 'Áo dạ & Măng tô thập niên 90s',
      'subtitle': 'Hơn 120 mẫu áo dạ tuyển chọn từ bãi Nhật và Hàn',
      'tag': 'MÙA ĐÔNG 2026',
      'icon': Icons.dry_cleaning_rounded,
      'color': AppColors.pineDeep,
    },
    {
      'title': 'Đồng hồ cơ Thụy Sỹ & Nhật Bản cổ',
      'subtitle': 'Seiko, Citizen, Omega cơ khí lên dây cót nguyên bản',
      'tag': 'COLLECTORS',
      'icon': Icons.watch_rounded,
      'color': AppColors.priceCrimson,
    },
    {
      'title': 'Denim & Workwear phong cách Mỹ',
      'subtitle': 'Quần bò Levi\'s 501, áo khoác Carhartt rách bụi bặm',
      'tag': 'VINTAGE HERITAGE',
      'icon': Icons.checkroom_rounded,
      'color': AppColors.ctaTerracotta,
    },
    {
      'title': 'Túi xách & Phụ kiện da thật vintage',
      'subtitle': 'Da bò thuộc thảo mộc, cặp táp da đanh bóng patina',
      'tag': 'HANDMADE & LEATHER',
      'icon': Icons.shopping_bag_rounded,
      'color': AppColors.vintageBrown,
    },
  ];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final homeVM = ref.read(homeViewModelProvider);
      if (homeVM.state.data == null && !homeVM.state.isLoading) {
        homeVM.loadHomeFeed();
      }
    });
  }

  @override
  void dispose() {
    _scrollController.dispose();
    super.dispose();
  }

  List<FeaturedSellerModel> _filterSellersByRegion(
    List<FeaturedSellerModel> sellers,
  ) {
    if (_selectedRegion == 'Tất cả' || sellers.isEmpty) {
      return sellers;
    }

    final List<String> keywords;
    switch (_selectedRegion) {
      case 'TP. Hồ Chí Minh':
        keywords = const [
          'hồ chí minh',
          'ho chi minh',
          'tp.hcm',
          'tphcm',
          'hcm',
          'sài gòn',
          'sai gon',
          'quận',
          'quan',
          'thủ đức',
          'thu duc',
          'bình thạnh',
          'binh thanh',
          'phú nhuận',
          'phu nhuan',
        ];
        break;
      case 'Hà Nội':
        keywords = const [
          'hà nội',
          'ha noi',
          'hanoi',
          'hoàn kiếm',
          'đống đa',
          'cầu giấy',
          'tây hồ',
          'ba đình',
        ];
        break;
      case 'Đà Nẵng':
        keywords = const [
          'đà nẵng',
          'da nang',
          'danang',
          'hải châu',
          'sơn trà',
          'thanh khê',
        ];
        break;
      default:
        return sellers;
    }

    return sellers.where((seller) {
      final haystack =
          '${seller.region ?? ''} ${seller.shopName} ${seller.shopSlug} ${seller.bio ?? ''}'
              .toLowerCase();
      return keywords.any(haystack.contains);
    }).toList();
  }

  void _goToPage(int page, int totalPages) {
    final targetPage = page.clamp(1, totalPages);
    if (targetPage == _currentPage) return;

    setState(() {
      _currentPage = targetPage;
    });

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final sectionContext = _sellerSectionKey.currentContext;
      if (sectionContext != null) {
        Scrollable.ensureVisible(
          sectionContext,
          duration: const Duration(milliseconds: 360),
          curve: Curves.easeOutCubic,
          alignment: 0.02,
        );
      }
    });
  }

  List<int> _buildPaginationTokens(int currentPage, int totalPages) {
    if (totalPages <= 5) {
      return List<int>.generate(totalPages, (index) => index + 1);
    }

    final pages = <int>{1, totalPages};
    for (int p = currentPage - 1; p <= currentPage + 1; p++) {
      if (p > 1 && p < totalPages) {
        pages.add(p);
      }
    }
    if (currentPage <= 2) {
      pages.add(3);
    }
    if (currentPage >= totalPages - 1) {
      pages.add(totalPages - 2);
    }

    final sorted = pages.toList()..sort();
    final tokens = <int>[];
    for (int i = 0; i < sorted.length; i++) {
      final page = sorted[i];
      if (i > 0 && page - sorted[i - 1] > 1) {
        tokens.add(-1); // Ellipsis marker
      }
      tokens.add(page);
    }
    return tokens;
  }

  @override
  Widget build(BuildContext context) {
    final homeVM = ref.watch(homeViewModelProvider);
    final allSellers = homeVM.state.data?.featuredSellers ?? const <FeaturedSellerModel>[];
    final filteredSellers = _filterSellersByRegion(allSellers);
    final totalPages = filteredSellers.isEmpty
        ? 1
        : (filteredSellers.length / _sellersPerPage).ceil();
    final safePage = _currentPage.clamp(1, totalPages);
    final startIndex = (safePage - 1) * _sellersPerPage;
    final endIndex =
        (startIndex + _sellersPerPage).clamp(0, filteredSellers.length);
    final pagedSellers = filteredSellers.isEmpty
        ? const <FeaturedSellerModel>[]
        : filteredSellers.sublist(startIndex, endIndex);

    if (pagedSellers.isNotEmpty) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        ref
            .read(homeViewModelProvider)
            .ensureFeaturedProductsForSellers(pagedSellers);
      });
    }

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: IzithriftGlobalAppBar.subPage(
        showBrandMark: true,
        showNotificationsAction: false,
        showCartAction: true,
        extraActions: [
          RetroHeaderIconButton(
            icon: Icons.favorite_border_rounded,
            tooltip: 'Đã lưu',
            onPressed: () => context.push(AppRoutes.favorites),
          ),
        ],
      ),
      body: RetroAmbientSnowflakes(
        child: RefreshIndicator(
          color: AppColors.pineDeep,
          onRefresh: () => ref.read(homeViewModelProvider).refresh(),
          child: ListView(
            controller: _scrollController,
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 36),
            children: [
              Text(
                'Tiệm đồ si & Bộ sưu tập',
                style: AppTypography.headingMedium.copyWith(
                  fontSize: 20,
                  color: AppColors.pineDeep,
                ),
              ),
              const SizedBox(height: 10),
              _buildHeroBanner(),
              const SizedBox(height: 22),
              _buildRegionSelector(),
              const SizedBox(height: 24),
              _buildCollectionSection(context),
              const SizedBox(height: 28),
              _buildSellerSection(
                context: context,
                homeVM: homeVM,
                pagedSellers: pagedSellers,
                totalSellersCount: filteredSellers.length,
                currentPage: safePage,
                totalPages: totalPages,
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildHeroBanner() {
    return RetroPineSpotlightContainer(
      padding: const EdgeInsets.all(20),
      child: Stack(
        children: [
          Positioned(
            right: -12,
            bottom: -24,
            child: Icon(
              Icons.eco_rounded,
              size: 130,
              color: AppColors.creamBadgeBg.withValues(alpha: 0.08),
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 10,
                  vertical: 5,
                ),
                decoration: BoxDecoration(
                  color: AppColors.creamBadgeBg,
                  borderRadius: DesignTokens.borderRadiusFull,
                ),
                child: const Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(
                      Icons.auto_awesome_rounded,
                      color: AppColors.pineDeep,
                      size: 12,
                    ),
                    SizedBox(width: 5),
                    Text(
                      'CURATED WITH LOVE',
                      style: TextStyle(
                        color: AppColors.creamBadgeText,
                        fontSize: 9.5,
                        letterSpacing: 1.0,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),
              const Text(
                'Tìm kho báu\nvintage.',
                style: TextStyle(
                  fontFamily: AppTypography.fontHeading,
                  fontSize: 28,
                  height: 1.08,
                  fontWeight: FontWeight.w800,
                  color: Colors.white,
                ),
              ),
              const SizedBox(height: 8),
              Text(
                'Những món đồ có câu chuyện. Những tiệm đồ si tuyển chọn có gu riêng.',
                style: TextStyle(
                  color: Colors.white.withValues(alpha: 0.84),
                  fontSize: 13,
                  height: 1.45,
                ),
              ),
              const SizedBox(height: 14),
              const Row(
                children: [
                  Text(
                    'THE RETRO DIRECTORY',
                    style: TextStyle(
                      color: AppColors.creamBadgeBg,
                      fontWeight: FontWeight.w800,
                      fontSize: 10,
                      letterSpacing: 1.3,
                    ),
                  ),
                  SizedBox(width: 6),
                  Icon(
                    Icons.arrow_forward_rounded,
                    size: 14,
                    color: AppColors.creamBadgeBg,
                  ),
                ],
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildRegionSelector() {
    const regions = ['Tất cả', 'TP. Hồ Chí Minh', 'Hà Nội', 'Đà Nẵng'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const RetroSectionHeader(
          title: 'Khám phá quanh bạn',
          icon: Icons.location_on_outlined,
          iconColor: AppColors.ctaTerracotta,
        ),
        const SizedBox(height: 12),
        SizedBox(
          height: 40,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            itemCount: regions.length,
            separatorBuilder: (_, _) => const SizedBox(width: 8),
            itemBuilder: (context, index) {
              final region = regions[index];
              final selected = _selectedRegion == region;

              return InkWell(
                onTap: () => setState(() {
                  _selectedRegion = region;
                  _currentPage = 1;
                }),
                borderRadius: DesignTokens.borderRadiusFull,
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 180),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 16,
                    vertical: 9,
                  ),
                  decoration: BoxDecoration(
                    color: selected
                        ? AppColors.ctaTerracotta
                        : AppColors.surfaceCard,
                    borderRadius: DesignTokens.borderRadiusFull,
                    border: Border.all(
                      color: selected
                          ? AppColors.ctaTerracotta
                          : AppColors.borderWarm,
                    ),
                    boxShadow: selected ? null : DesignTokens.cardElevation,
                  ),
                  child: Text(
                    region,
                    style: TextStyle(
                      color: selected ? Colors.white : AppColors.textCharcoal,
                      fontSize: 12.5,
                      fontWeight: selected ? FontWeight.w700 : FontWeight.w600,
                    ),
                  ),
                ),
              );
            },
          ),
        ),
      ],
    );
  }

  Widget _buildCollectionSection(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const RetroSectionHeader(
          title: 'Bộ sưu tập tuyển chọn',
          subtitle: 'Những chủ đề dành cho người có gu vintage',
          icon: Icons.auto_awesome_rounded,
          iconColor: AppColors.starGold,
        ),
        const SizedBox(height: 14),
        GridView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          itemCount: _curatedCollections.length,
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 2,
            crossAxisSpacing: 12,
            mainAxisSpacing: 12,
            mainAxisExtent: 248,
          ),
          itemBuilder: (context, index) => _buildUniformCollectionCard(
            context,
            _curatedCollections[index],
          ),
        ),
      ],
    );
  }

  Widget _buildUniformCollectionCard(
    BuildContext context,
    Map<String, dynamic> col,
  ) {
    final color = col['color'] as Color;
    final icon = col['icon'] as IconData;
    final radius = BorderRadius.circular(DesignTokens.radiusLg);

    return Material(
      color: Colors.white,
      borderRadius: radius,
      child: InkWell(
        onTap: () => context.push(AppRoutes.search),
        borderRadius: radius,
        child: Ink(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: radius,
            border: Border.all(color: AppColors.borderWarm, width: 1),
            boxShadow: DesignTokens.cardElevation,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                height: 76,
                width: double.infinity,
                decoration: BoxDecoration(
                  gradient: const RadialGradient(
                    colors: [
                      AppColors.categoryCircleStart,
                      AppColors.categoryCircleEnd,
                    ],
                  ),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: AppColors.creamBadgeBorder),
                ),
                child: Icon(icon, color: color, size: 34),
              ),
              const SizedBox(height: 10),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: color.withValues(alpha: 0.1),
                  borderRadius: DesignTokens.borderRadiusFull,
                ),
                child: Text(
                  col['tag'] as String,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 9,
                    letterSpacing: 0.6,
                    fontWeight: FontWeight.w800,
                    color: color,
                  ),
                ),
              ),
              const SizedBox(height: 8),
              Text(
                col['title'] as String,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontFamily: AppTypography.fontHeading,
                  fontSize: 13.5,
                  fontWeight: FontWeight.w700,
                  height: 1.24,
                  color: AppColors.textCharcoal,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                col['subtitle'] as String,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 11,
                  height: 1.3,
                  color: AppColors.textMuted,
                ),
              ),
              const Spacer(),
              const Row(
                children: [
                  Text(
                    'Khám phá',
                    style: TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w700,
                      color: AppColors.pineDeep,
                    ),
                  ),
                  SizedBox(width: 4),
                  Icon(
                    Icons.arrow_forward_rounded,
                    color: AppColors.pineDeep,
                    size: 13,
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildSellerSection({
    required BuildContext context,
    required HomeViewModel homeVM,
    required List<FeaturedSellerModel> pagedSellers,
    required int totalSellersCount,
    required int currentPage,
    required int totalPages,
  }) {
    return Container(
      key: _sellerSectionKey,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const RetroSectionHeader(
            title: 'Những tiệm đáng ghé',
            subtitle: 'Gặp những người đứng sau các món đồ vintage',
            icon: Icons.storefront_rounded,
            iconColor: AppColors.starGold,
          ),
          const SizedBox(height: 14),
          if (pagedSellers.isEmpty)
            RetroSectionContainer(
              backgroundColor: Colors.white,
              child: Column(
                children: [
                  Container(
                    width: 56,
                    height: 56,
                    decoration: const BoxDecoration(
                      shape: BoxShape.circle,
                      gradient: RadialGradient(
                        colors: [
                          AppColors.categoryCircleStart,
                          AppColors.categoryCircleEnd,
                        ],
                      ),
                    ),
                    child: const Icon(
                      Icons.storefront_rounded,
                      size: 26,
                      color: AppColors.pineDeep,
                    ),
                  ),
                  const SizedBox(height: 12),
                  Text(
                    _selectedRegion == 'Tất cả'
                        ? 'Đang cập nhật danh sách các tiệm đồ si tuyển chọn.'
                        : 'Chưa có tiệm nổi bật tại $_selectedRegion.',
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      color: AppColors.textMuted,
                      fontSize: 13,
                      height: 1.45,
                    ),
                  ),
                  if (_selectedRegion != 'Tất cả') ...[
                    const SizedBox(height: 10),
                    TextButton(
                      onPressed: () => setState(() {
                        _selectedRegion = 'Tất cả';
                        _currentPage = 1;
                      }),
                      style: TextButton.styleFrom(
                        foregroundColor: AppColors.pineDeep,
                      ),
                      child: const Text(
                        'Xem tất cả khu vực',
                        style: TextStyle(fontWeight: FontWeight.w700),
                      ),
                    ),
                  ],
                ],
              ),
            )
          else ...[
            ...pagedSellers.map(
              (seller) => _buildSellerCard(context, homeVM, seller),
            ),
            if (totalSellersCount > 0) ...[
              const SizedBox(height: 12),
              _buildPaginationBar(
                currentPage: currentPage,
                totalPages: totalPages,
              ),
            ],
          ],
        ],
      ),
    );
  }

  Widget _buildSellerCard(
    BuildContext context,
    HomeViewModel homeVM,
    FeaturedSellerModel seller,
  ) {
    final featuredProducts = homeVM.featuredProductsForSeller(seller, limit: 3);
    final bioText = seller.bio?.trim() ?? '';

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              GestureDetector(
                onTap: () => context.push(
                  AppRoutes.sellerStorefrontPath(seller.targetSellerId),
                ),
                child: RetroShopAvatar(
                  sellerId: seller.targetSellerId,
                  shopName: seller.shopName,
                  avatarUrl: seller.avatarUrl,
                  size: 46,
                  borderColor: AppColors.creamBadgeBorder,
                  borderWidth: 1.5,
                ),
              ),
              const SizedBox(width: 11),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      seller.shopName,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.headingSmall.copyWith(
                        fontSize: 15,
                        fontWeight: FontWeight.w700,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Row(
                      children: [
                        const Icon(
                          Icons.star_rounded,
                          color: AppColors.starGold,
                          size: 14,
                        ),
                        const SizedBox(width: 3),
                        Expanded(
                          child: Text(
                            '${seller.trustScore.toStringAsFixed(0)} uy tín • ${seller.completedOrdersCount} đơn',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppTypography.caption.copyWith(
                              fontSize: 11.5,
                              color: AppColors.textMuted,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 5),
                    const RetroVerifiedShopChip(fontSize: 10.5),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Material(
                color: AppColors.pineDeep,
                shape: const StadiumBorder(),
                clipBehavior: Clip.antiAlias,
                child: InkWell(
                  onTap: () => context.push(
                    AppRoutes.sellerStorefrontPath(seller.targetSellerId),
                  ),
                  child: const Padding(
                    padding: EdgeInsets.symmetric(horizontal: 11, vertical: 7),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          'Ghé tiệm',
                          style: TextStyle(
                            color: Colors.white,
                            fontSize: 11.5,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        SizedBox(width: 3),
                        Icon(
                          Icons.arrow_forward_rounded,
                          size: 13,
                          color: Colors.white,
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ],
          ),
          if (bioText.isNotEmpty) ...[
            const SizedBox(height: 9),
            Text(
              bioText,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: AppTypography.caption.copyWith(
                fontSize: 12,
                color: AppColors.textMuted,
                height: 1.35,
              ),
            ),
          ],
          if (featuredProducts.isNotEmpty) ...[
            const SizedBox(height: 11),
            Divider(
              height: 1,
              color: AppColors.borderWarm.withValues(alpha: 0.7),
            ),
            const SizedBox(height: 10),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: List<Widget>.generate(3, (index) {
                final hasProduct = index < featuredProducts.length;
                return Expanded(
                  child: Padding(
                    padding: EdgeInsets.only(
                      left: index == 0 ? 0 : 4,
                      right: index == 2 ? 0 : 4,
                    ),
                    child: hasProduct
                        ? _buildShopProductTile(
                            context,
                            featuredProducts[index],
                          )
                        : const SizedBox.shrink(),
                  ),
                );
              }),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildShopProductTile(
    BuildContext context,
    ProductSummaryModel product,
  ) {
    final tileRadius = BorderRadius.circular(10);

    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: () => context.push(AppRoutes.productDetailPath(product.id)),
        borderRadius: tileRadius,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            AspectRatio(
              aspectRatio: 1,
              child: Container(
                decoration: BoxDecoration(
                  color: AppColors.surfaceSection,
                  borderRadius: tileRadius,
                  border: Border.all(
                    color: AppColors.borderWarm.withValues(alpha: 0.85),
                    width: 1,
                  ),
                ),
                clipBehavior: Clip.antiAlias,
                child: RetroProductImage(
                  imageUrl: product.primaryThumbnailUrl ?? product.primaryImageUrl,
                  title: product.displayTitle,
                  categoryName: product.categoryName,
                  productId: product.id,
                  fit: BoxFit.cover,
                ),
              ),
            ),
            const SizedBox(height: 6),
            Text(
              VndFormatter.format(product.price),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w700,
                color: AppColors.priceCrimson,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildPaginationBar({
    required int currentPage,
    required int totalPages,
  }) {
    final tokens = _buildPaginationTokens(currentPage, totalPages);
    final canGoPrev = currentPage > 1;
    final canGoNext = currentPage < totalPages;

    return Center(
      child: Wrap(
        alignment: WrapAlignment.center,
        crossAxisAlignment: WrapCrossAlignment.center,
        spacing: 6,
        runSpacing: 6,
        children: [
          _buildPaginationArrowButton(
            icon: Icons.chevron_left_rounded,
            enabled: canGoPrev,
            tooltip: 'Trang trước',
            onTap: () => _goToPage(currentPage - 1, totalPages),
          ),
          ...tokens.map((token) {
            if (token == -1) {
              return const Padding(
                padding: EdgeInsets.symmetric(horizontal: 4),
                child: Text(
                  '...',
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w700,
                    color: AppColors.textMuted,
                  ),
                ),
              );
            }
            final isActive = token == currentPage;
            return _buildPaginationPageButton(
              page: token,
              isActive: isActive,
              onTap: () => _goToPage(token, totalPages),
            );
          }),
          _buildPaginationArrowButton(
            icon: Icons.chevron_right_rounded,
            enabled: canGoNext,
            tooltip: 'Trang sau',
            onTap: () => _goToPage(currentPage + 1, totalPages),
          ),
        ],
      ),
    );
  }

  Widget _buildPaginationArrowButton({
    required IconData icon,
    required bool enabled,
    required String tooltip,
    required VoidCallback onTap,
  }) {
    final radius = BorderRadius.circular(10);

    return Tooltip(
      message: tooltip,
      child: Material(
        color: enabled ? Colors.white : AppColors.surfaceSection,
        borderRadius: radius,
        child: InkWell(
          onTap: enabled ? onTap : null,
          borderRadius: radius,
          child: Container(
            width: 36,
            height: 36,
            decoration: BoxDecoration(
              borderRadius: radius,
              border: Border.all(
                color: enabled
                    ? AppColors.borderWarm
                    : AppColors.borderWarm.withValues(alpha: 0.5),
              ),
            ),
            child: Icon(
              icon,
              size: 20,
              color: enabled
                  ? AppColors.pineDeep
                  : AppColors.textMuted.withValues(alpha: 0.45),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildPaginationPageButton({
    required int page,
    required bool isActive,
    required VoidCallback onTap,
  }) {
    final radius = BorderRadius.circular(10);

    return Material(
      color: isActive ? AppColors.pineDeep : Colors.white,
      borderRadius: radius,
      child: InkWell(
        onTap: onTap,
        borderRadius: radius,
        child: Container(
          constraints: const BoxConstraints(minWidth: 36, minHeight: 36),
          decoration: BoxDecoration(
            borderRadius: radius,
            border: Border.all(
              color: isActive ? AppColors.pineDeep : AppColors.borderWarm,
            ),
          ),
          child: Center(
            widthFactor: 1.0,
            heightFactor: 1.0,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 10),
              child: Text(
                '$page',
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: isActive ? FontWeight.w800 : FontWeight.w600,
                  color: isActive ? Colors.white : AppColors.textCharcoal,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
