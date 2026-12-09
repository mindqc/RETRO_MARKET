import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/izithrift_global_app_bar.dart';
import '../../../core/widgets/retro_product_card.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../models/product_filter_query.dart';
import '../models/product_summary_model.dart';
import '../models/taxonomy_model.dart';
import '../viewmodels/catalog_search_view_model.dart';
import '../widgets/product_filter_bottom_sheet.dart';

/// Display mode separating Browse ("Hàng mới lên kệ"), dedicated Search,
/// and Quick-Filter Results ("Sản phẩm đã lọc").
enum ProductCatalogDisplayMode {
  search,
  browse,
  filtered,
}

class _ActiveFilterChipData {
  final String label;
  final VoidCallback? onRemove;

  const _ActiveFilterChipData({
    required this.label,
    this.onRemove,
  });
}

/// M-DS-02: Product Browse, Search & Filtered Results Screen
class ProductSearchScreen extends ConsumerStatefulWidget {
  final String? initialKeyword;
  final ProductCatalogDisplayMode displayMode;
  final String? screenTitle;
  final bool autoFocusSearch;
  final String? initialSort;
  final ProductFilterQuery? initialQuery;

  const ProductSearchScreen({
    super.key,
    this.initialKeyword,
    this.displayMode = ProductCatalogDisplayMode.search,
    this.screenTitle,
    this.autoFocusSearch = false,
    this.initialSort,
    this.initialQuery,
  });

  @override
  ConsumerState<ProductSearchScreen> createState() =>
      _ProductSearchScreenState();
}

class _ProductSearchScreenState extends ConsumerState<ProductSearchScreen> {
  static const List<String> _suggestedKeywords = [
    'Denim Jacket',
    'Áo khoác Varsity',
    'Levi\'s 501',
    'Đồng hồ cơ',
    'Túi da thật',
    'Sneaker Retro',
    'Cardigan len',
    'Flannel 90s',
  ];

  late TextEditingController _searchController;
  final FocusNode _searchFocusNode = FocusNode();
  final ScrollController _scrollController = ScrollController();

  /// Tracks whether the user has actively submitted a search query when
  /// entering dedicated Search mode with `autoFocusSearch = true`.
  late bool _hasSubmittedSearch;

  bool get _isSearchMode =>
      widget.displayMode == ProductCatalogDisplayMode.search;
  bool get _isBrowseMode =>
      widget.displayMode == ProductCatalogDisplayMode.browse;
  bool get _isFilteredMode =>
      widget.displayMode == ProductCatalogDisplayMode.filtered;

  bool _isCategoryOrBrandWithoutKeyword(ProductFilterQuery? query) {
    if (query == null) return false;
    final hasFacet = query.categoryId != null || query.brandId != null;
    final hasKeyword = (widget.initialKeyword?.trim().isNotEmpty ?? false) ||
        (query.q?.trim().isNotEmpty ?? false);
    return hasFacet && !hasKeyword;
  }

  bool _isPureBrandQuery(ProductFilterQuery query) {
    return query.brandId != null &&
        query.categoryId == null &&
        (widget.initialKeyword?.trim().isEmpty ?? true) &&
        (query.q?.trim().isEmpty ?? true) &&
        (query.listingType?.isEmpty ?? true) &&
        (query.condition?.isEmpty ?? true) &&
        (query.verificationLevel?.isEmpty ?? true) &&
        query.minPrice == null &&
        query.maxPrice == null;
  }

  void _applyInitialNavigationQuery(CatalogSearchViewModel searchVM) {
    if (_isBrowseMode) {
      final browseQuery = widget.initialQuery ??
          ProductFilterQuery(sort: widget.initialSort ?? 'newest');
      if (_isPureBrandQuery(browseQuery)) {
        _searchController.clear();
        searchVM.setBrand(browseQuery.brandId, brandName: browseQuery.brandName);
      } else if (_isCategoryOrBrandWithoutKeyword(browseQuery)) {
        _searchController.clear();
        searchVM.clearKeyword();
        searchVM.search(browseQuery.copyWith(clearQ: true));
      } else {
        searchVM.search(browseQuery);
      }
      return;
    }

    if (_isFilteredMode) {
      final filteredQuery = widget.initialQuery ??
          ProductFilterQuery(sort: widget.initialSort ?? 'newest');
      if (_isPureBrandQuery(filteredQuery)) {
        _searchController.clear();
        searchVM.setBrand(
          filteredQuery.brandId,
          brandName: filteredQuery.brandName,
        );
      } else if (_isCategoryOrBrandWithoutKeyword(filteredQuery)) {
        _searchController.clear();
        searchVM.clearKeyword();
        searchVM.search(filteredQuery.copyWith(clearQ: true));
      } else {
        searchVM.search(filteredQuery);
      }
      return;
    }

    // Dedicated Search mode
    if (widget.initialKeyword != null &&
        widget.initialKeyword!.trim().isNotEmpty) {
      final kw = widget.initialKeyword!.trim();
      _searchController.text = kw;
      _hasSubmittedSearch = true;
      searchVM.setKeyword(kw);
    } else if (widget.initialQuery != null) {
      final query = widget.initialQuery!;
      if (_isPureBrandQuery(query)) {
        _searchController.clear();
        _hasSubmittedSearch = true;
        searchVM.setBrand(query.brandId, brandName: query.brandName);
      } else if (_isCategoryOrBrandWithoutKeyword(query)) {
        _searchController.clear();
        searchVM.clearKeyword();
        _hasSubmittedSearch = true;
        searchVM.search(query.copyWith(clearQ: true));
      } else {
        final qText = query.q?.trim() ?? '';
        _searchController.text = qText;
        _hasSubmittedSearch = true;
        searchVM.search(qText.isEmpty ? query.copyWith(clearQ: true) : query);
      }
    } else if (widget.autoFocusSearch) {
      // Fresh dedicated search entry from Home search bar:
      // Focus keyboard immediately & prioritize keyword suggestions.
      _searchController.clear();
      _searchFocusNode.requestFocus();
    } else {
      // Legacy / pre-populated search navigation (e.g. category/brand tile tap).
      final existingQ = searchVM.currentQuery.q?.trim() ?? '';
      if (existingQ.isEmpty) {
        _searchController.clear();
      } else if (_searchController.text != existingQ) {
        _searchController.text = existingQ;
      }
      if (searchVM.products.isEmpty && !searchVM.state.isLoading) {
        searchVM.search();
      }
    }
  }

  @override
  void initState() {
    super.initState();
    final initialText = widget.initialKeyword?.trim() ??
        widget.initialQuery?.q?.trim() ??
        '';
    _searchController = TextEditingController(
      text: _isCategoryOrBrandWithoutKeyword(widget.initialQuery)
          ? ''
          : initialText,
    );
    _hasSubmittedSearch = !widget.autoFocusSearch || initialText.isNotEmpty;
    _scrollController.addListener(_onScroll);

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final searchVM = ref.read(catalogSearchViewModelProvider);
      searchVM.loadRecentKeywords();
      if (searchVM.taxonomy == null) {
        searchVM.loadTaxonomy();
      }
      _applyInitialNavigationQuery(searchVM);
    });
  }

  @override
  void didUpdateWidget(covariant ProductSearchScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    final queryChanged =
        oldWidget.initialQuery?.categoryId != widget.initialQuery?.categoryId ||
            oldWidget.initialQuery?.brandId != widget.initialQuery?.brandId ||
            oldWidget.initialQuery?.q != widget.initialQuery?.q ||
            oldWidget.initialKeyword != widget.initialKeyword;
    if (queryChanged) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        _applyInitialNavigationQuery(ref.read(catalogSearchViewModelProvider));
      });
    }
  }

  @override
  void dispose() {
    _scrollController.removeListener(_onScroll);
    _scrollController.dispose();
    _searchFocusNode.dispose();
    _searchController.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (!_scrollController.hasClients) return;
    if (_scrollController.position.pixels >=
        _scrollController.position.maxScrollExtent - 200) {
      ref.read(catalogSearchViewModelProvider).loadNextPage();
    }
  }

  void _openFilterBottomSheet(CatalogSearchViewModel searchVM) {
    _searchFocusNode.unfocus();
    final isFreshSearchEntry =
        _isSearchMode && widget.autoFocusSearch && !_hasSubmittedSearch;
    final baseQuery = isFreshSearchEntry
        ? ProductFilterQuery(
            q: _searchController.text.trim().isEmpty
                ? null
                : _searchController.text.trim(),
            sort: 'newest',
          )
        : searchVM.currentQuery;

    ProductFilterBottomSheet.show(
      context,
      initialQuery: baseQuery,
      taxonomy: searchVM.taxonomy,
      onApply: (newQuery) {
        if (!mounted) return;
        if (_isSearchMode) {
          setState(() => _hasSubmittedSearch = true);
        }
        searchVM.search(newQuery);
      },
    );
  }

  void _submitSearchKeyword(CatalogSearchViewModel searchVM, String rawValue) {
    final trimmed = rawValue.trim();
    _searchFocusNode.unfocus();
    if (trimmed.isEmpty) {
      setState(() {
        _hasSubmittedSearch = !widget.autoFocusSearch;
      });
      if (!widget.autoFocusSearch) {
        searchVM.setKeyword(null);
      }
      return;
    }

    final isFirstDedicatedSearch =
        _isSearchMode && widget.autoFocusSearch && !_hasSubmittedSearch;
    _searchController.text = trimmed;
    _searchController.selection = TextSelection.fromPosition(
      TextPosition(offset: trimmed.length),
    );
    setState(() => _hasSubmittedSearch = true);

    if (isFirstDedicatedSearch) {
      searchVM.addRecentKeyword(trimmed);
      searchVM.search(ProductFilterQuery(q: trimmed));
    } else {
      searchVM.setKeyword(trimmed);
    }
  }

  String _resolvedAppBarTitle() {
    final custom = widget.screenTitle?.trim();
    if (custom != null && custom.isNotEmpty) return custom;
    if (_isBrowseMode) return 'Hàng mới lên kệ';
    if (_isFilteredMode) return 'Sản phẩm đã lọc';
    return 'Tìm kiếm';
  }

  String _conditionLabel(String condition) {
    switch (condition.toUpperCase()) {
      case 'NEW_WITH_TAGS':
        return 'Mới nguyên tag';
      case 'LIKE_NEW':
        return 'Như mới (95%+)';
      case 'GOOD':
        return 'Tốt (85%-90%)';
      case 'FAIR':
        return 'Chấp nhận được';
      case 'VINTAGE_WORN':
        return 'Vintage Worn';
      default:
        return condition;
    }
  }

  String _sortLabel(String sort) {
    switch (sort) {
      case 'price_asc':
        return 'Giá tăng dần';
      case 'price_desc':
        return 'Giá giảm dần';
      case 'popular':
        return 'Phổ biến nhất';
      case 'newest':
      default:
        return 'Mới nhất';
    }
  }

  String _priceRangeLabel(double? minPrice, double? maxPrice) {
    if (minPrice != null && maxPrice != null) {
      return 'Giá: ${VndFormatter.formatCompact(minPrice)} – ${VndFormatter.formatCompact(maxPrice)}';
    }
    if (minPrice != null) {
      return 'Từ ${VndFormatter.formatCompact(minPrice)}';
    }
    return 'Đến ${VndFormatter.formatCompact(maxPrice)}';
  }

  String? _resolveCategoryName(TaxonomyModel? taxonomy, int? categoryId) {
    if (categoryId == null) return null;
    if (taxonomy != null) {
      for (final c in taxonomy.categories) {
        if (c.id == categoryId) return c.name;
        for (final child in c.children) {
          if (child.id == categoryId) return child.name;
        }
      }
    }
    return 'Danh mục #$categoryId';
  }

  String? _resolveBrandName(
    CatalogSearchViewModel searchVM,
    ProductFilterQuery query,
  ) {
    final brandId = query.brandId;
    if (brandId == null) return null;
    final explicitName = query.brandName?.trim();
    if (explicitName != null && explicitName.isNotEmpty) return explicitName;
    final vmName = searchVM.selectedBrandName?.trim();
    if (vmName != null && vmName.isNotEmpty) return vmName;
    final taxonomy = searchVM.taxonomy;
    if (taxonomy != null) {
      for (final b in taxonomy.brands) {
        if (b.id == brandId) return b.name;
      }
    }
    return 'Thương hiệu #$brandId';
  }

  List<_ActiveFilterChipData> _buildActiveFilterChips(
    CatalogSearchViewModel searchVM,
    ProductFilterQuery query, {
    bool excludeQuickToolbarChips = false,
  }) {
    final chips = <_ActiveFilterChipData>[];

    if (query.categoryId != null) {
      final catName =
          _resolveCategoryName(searchVM.taxonomy, query.categoryId) ??
              'Danh mục';
      chips.add(
        _ActiveFilterChipData(
          label: catName,
          onRemove: () => searchVM.search(query.copyWith(clearCategory: true)),
        ),
      );
    }

    if (query.brandId != null) {
      final brandName = _resolveBrandName(searchVM, query) ?? 'Thương hiệu';
      chips.add(
        _ActiveFilterChipData(
          label: brandName,
          onRemove: () => searchVM.setBrand(null),
        ),
      );
    }

    if (query.minPrice != null || query.maxPrice != null) {
      chips.add(
        _ActiveFilterChipData(
          label: _priceRangeLabel(query.minPrice, query.maxPrice),
          onRemove: () => searchVM.search(query.copyWith(clearPriceRange: true)),
        ),
      );
    }

    if (!excludeQuickToolbarChips &&
        query.listingType != null &&
        query.listingType!.isNotEmpty) {
      final label = query.listingType == 'AUCTION' ? 'Đấu giá' : 'Mua ngay';
      chips.add(
        _ActiveFilterChipData(
          label: label,
          onRemove: () =>
              searchVM.search(query.copyWith(clearListingType: true)),
        ),
      );
    }

    if (query.condition != null &&
        query.condition!.isNotEmpty &&
        (!excludeQuickToolbarChips || query.condition != 'LIKE_NEW')) {
      chips.add(
        _ActiveFilterChipData(
          label: _conditionLabel(query.condition!),
          onRemove: () => searchVM.search(query.copyWith(clearCondition: true)),
        ),
      );
    }

    final currentSort = query.sort ?? 'newest';
    if (currentSort != 'newest') {
      chips.add(
        _ActiveFilterChipData(
          label: 'Sắp xếp: ${_sortLabel(currentSort)}',
          onRemove: () => searchVM.search(query.copyWith(sort: 'newest')),
        ),
      );
    } else if (_isFilteredMode && chips.isEmpty) {
      chips.add(
        const _ActiveFilterChipData(
          label: 'Sắp xếp: Mới nhất',
          onRemove: null,
        ),
      );
    }

    return chips;
  }

  @override
  Widget build(BuildContext context) {
    final searchVM = ref.watch(catalogSearchViewModelProvider);
    final currentQuery = searchVM.currentQuery;
    final products = searchVM.products;
    final state = searchVM.state;

    final bool showSearchDiscoveryEmptyCanvas = _isSearchMode &&
        widget.autoFocusSearch &&
        !_hasSubmittedSearch &&
        _searchController.text.trim().isEmpty;

    final activeChips = showSearchDiscoveryEmptyCanvas
        ? const <_ActiveFilterChipData>[]
        : _buildActiveFilterChips(
            searchVM,
            currentQuery,
            excludeQuickToolbarChips: _isSearchMode,
          );

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: _isSearchMode
          ? _buildSearchAppBar(searchVM)
          : _buildCatalogAppBar(searchVM, currentQuery),
      body: Column(
        children: [
          if (_isSearchMode && !showSearchDiscoveryEmptyCanvas)
            _buildSearchQuickFilterToolbar(searchVM, currentQuery),

          if (activeChips.isNotEmpty)
            _buildActiveFilterChipsBar(searchVM, activeChips),

          Expanded(
            child: showSearchDiscoveryEmptyCanvas
                ? _buildDedicatedSearchSuggestionsView(searchVM)
                : _buildResultsBody(
                    context: context,
                    searchVM: searchVM,
                    currentQuery: currentQuery,
                    products: products,
                    isLoading: searchVM.isLoadingResults,
                    isError: state.isError,
                    isEmpty: state.isEmpty,
                    errorMessage: state.errorMessage,
                  ),
          ),
        ],
      ),
    );
  }

  PreferredSizeWidget _buildCatalogAppBar(
    CatalogSearchViewModel searchVM,
    ProductFilterQuery currentQuery,
  ) {
    return IzithriftGlobalAppBar.subPage(
      title: _resolvedAppBarTitle(),
      showNotificationsAction: false,
      showCartAction: false,
      extraActions: [
        _buildCompactAppBarFilterButton(searchVM, currentQuery),
      ],
    );
  }

  Widget _buildCompactAppBarFilterButton(
    CatalogSearchViewModel searchVM,
    ProductFilterQuery currentQuery,
  ) {
    final activeCount = currentQuery.activeFilterCount;
    final hasActive = activeCount > 0;

    return Padding(
      padding: const EdgeInsets.only(right: 4),
      child: Material(
        color: hasActive ? AppColors.pineDeep : AppColors.surfaceCard,
        shape: const StadiumBorder(),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () => _openFilterBottomSheet(searchVM),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 7),
            decoration: BoxDecoration(
              borderRadius: DesignTokens.borderRadiusFull,
              border: Border.all(
                color: hasActive ? AppColors.pineDeep : AppColors.borderWarm,
              ),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  Icons.tune_rounded,
                  size: 16,
                  color: hasActive ? Colors.white : AppColors.pineDeep,
                ),
                const SizedBox(width: 5),
                Text(
                  hasActive ? 'Lọc ($activeCount)' : 'Lọc',
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                    color: hasActive ? Colors.white : AppColors.pineDeep,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  PreferredSizeWidget _buildSearchAppBar(CatalogSearchViewModel searchVM) {
    return IzithriftGlobalAppBar.subPage(
      showNotificationsAction: false,
      showCartAction: false,
      titleWidget: Padding(
        padding: const EdgeInsets.only(right: 4),
        child: SizedBox(
          height: 40,
          child: TextField(
            controller: _searchController,
            focusNode: _searchFocusNode,
            autofocus: widget.autoFocusSearch,
            textInputAction: TextInputAction.search,
            onSubmitted: (value) => _submitSearchKeyword(searchVM, value),
            onChanged: (value) {
              final trimmed = value.trim();
              setState(() {
                if (trimmed.isNotEmpty) {
                  _hasSubmittedSearch = true;
                } else if (widget.autoFocusSearch) {
                  _hasSubmittedSearch = false;
                }
              });
              if (trimmed.isNotEmpty) {
                searchVM.onKeywordChanged(trimmed);
              } else if (!widget.autoFocusSearch) {
                searchVM.onKeywordChanged('');
              } else {
                searchVM.cancelSearchDebounce();
              }
            },
            style: AppTypography.bodyMedium.copyWith(fontSize: 13.5),
            decoration: InputDecoration(
              hintText: 'Tìm kiếm sản phẩm, thương hiệu...',
              hintStyle: AppTypography.bodyMedium.copyWith(
                color: AppColors.textMuted,
                fontSize: 13.5,
              ),
              prefixIcon: const Icon(
                Icons.search_rounded,
                color: AppColors.pineDeep,
                size: 19,
              ),
              suffixIcon: _searchController.text.isNotEmpty
                  ? IconButton(
                      icon: const Icon(
                        Icons.close_rounded,
                        size: 18,
                        color: AppColors.textMuted,
                      ),
                      onPressed: () {
                        searchVM.cancelSearchDebounce();
                        _searchController.clear();
                        setState(() {
                          _hasSubmittedSearch = !widget.autoFocusSearch;
                        });
                        if (!widget.autoFocusSearch) {
                          searchVM.setKeyword(null);
                        } else {
                          _searchFocusNode.requestFocus();
                        }
                      },
                    )
                  : IconButton(
                      icon: const Icon(
                        Icons.tune_rounded,
                        size: 19,
                        color: AppColors.pineDeep,
                      ),
                      onPressed: () => _openFilterBottomSheet(searchVM),
                    ),
              filled: true,
              fillColor: AppColors.canvasParchment,
              contentPadding: const EdgeInsets.symmetric(vertical: 8),
              border: OutlineInputBorder(
                borderRadius: DesignTokens.borderRadiusFull,
                borderSide: const BorderSide(color: AppColors.borderWarm),
              ),
              enabledBorder: OutlineInputBorder(
                borderRadius: DesignTokens.borderRadiusFull,
                borderSide: const BorderSide(color: AppColors.borderWarm),
              ),
              focusedBorder: OutlineInputBorder(
                borderRadius: DesignTokens.borderRadiusFull,
                borderSide: const BorderSide(
                  color: AppColors.pineBanner,
                  width: 1.4,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildActiveFilterChipsBar(
    CatalogSearchViewModel searchVM,
    List<_ActiveFilterChipData> chips,
  ) {
    final removableCount = chips.where((c) => c.onRemove != null).length;

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 10),
      decoration: BoxDecoration(
        color: AppColors.canvasParchment,
        border: Border(
          bottom: BorderSide(
            color: AppColors.borderWarm.withValues(alpha: 0.65),
          ),
        ),
      ),
      child: SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        child: Row(
          children: [
            ...chips.map((chip) {
              return Padding(
                padding: const EdgeInsets.only(right: 8),
                child: Container(
                  padding: EdgeInsets.fromLTRB(
                    11,
                    6,
                    chip.onRemove != null ? 6 : 11,
                    6,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.creamBadgeBg,
                    borderRadius: DesignTokens.borderRadiusFull,
                    border: Border.all(color: AppColors.creamBadgeBorder),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        chip.label,
                        style: const TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                          color: AppColors.pineDeep,
                        ),
                      ),
                      if (chip.onRemove != null) ...[
                        const SizedBox(width: 4),
                        InkWell(
                          onTap: chip.onRemove,
                          borderRadius: DesignTokens.borderRadiusFull,
                          child: const Padding(
                            padding: EdgeInsets.all(2),
                            child: Icon(
                              Icons.close_rounded,
                              size: 14,
                              color: AppColors.pineDeep,
                            ),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              );
            }),
            if (removableCount >= 2)
              InkWell(
                onTap: () => searchVM.search(
                  const ProductFilterQuery(sort: 'newest'),
                ),
                borderRadius: DesignTokens.borderRadiusFull,
                child: const Padding(
                  padding: EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                  child: Text(
                    'Xóa tất cả',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: AppColors.ctaTerracotta,
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _buildSearchQuickFilterToolbar(
    CatalogSearchViewModel searchVM,
    ProductFilterQuery currentQuery,
  ) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 6, 16, 10),
      child: Row(
        children: [
          InkWell(
            onTap: () => _openFilterBottomSheet(searchVM),
            borderRadius: DesignTokens.borderRadiusFull,
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              decoration: BoxDecoration(
                color: currentQuery.hasActiveFilters
                    ? AppColors.pineDeep
                    : AppColors.surfaceCard,
                borderRadius: DesignTokens.borderRadiusFull,
                border: Border.all(
                  color: currentQuery.hasActiveFilters
                      ? AppColors.pineDeep
                      : AppColors.borderWarm,
                ),
                boxShadow: DesignTokens.cardElevation,
              ),
              child: Row(
                children: [
                  Icon(
                    Icons.tune_rounded,
                    size: 15,
                    color: currentQuery.hasActiveFilters
                        ? AppColors.creamBadgeBg
                        : AppColors.textCharcoal,
                  ),
                  const SizedBox(width: 5),
                  Text(
                    currentQuery.hasActiveFilters
                        ? 'Bộ lọc (${currentQuery.activeFilterCount})'
                        : 'Bộ lọc',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: currentQuery.hasActiveFilters
                          ? Colors.white
                          : AppColors.textCharcoal,
                    ),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  _buildQuickFilterChip(
                    label: 'Mua ngay',
                    isActive: currentQuery.listingType == 'FIXED_PRICE',
                    onTap: () {
                      final next = currentQuery.listingType == 'FIXED_PRICE'
                          ? null
                          : 'FIXED_PRICE';
                      searchVM.search(
                        currentQuery.copyWith(
                          listingType: next,
                          clearListingType: next == null,
                        ),
                      );
                    },
                  ),
                  const SizedBox(width: 8),
                  _buildQuickFilterChip(
                    label: 'Đấu giá',
                    isActive: currentQuery.listingType == 'AUCTION',
                    onTap: () {
                      final next = currentQuery.listingType == 'AUCTION'
                          ? null
                          : 'AUCTION';
                      searchVM.search(
                        currentQuery.copyWith(
                          listingType: next,
                          clearListingType: next == null,
                        ),
                      );
                    },
                  ),
                  const SizedBox(width: 8),
                  _buildQuickFilterChip(
                    label: 'Độ mới 95%+',
                    isActive: currentQuery.condition == 'LIKE_NEW',
                    onTap: () {
                      final next = currentQuery.condition == 'LIKE_NEW'
                          ? null
                          : 'LIKE_NEW';
                      searchVM.search(
                        currentQuery.copyWith(
                          condition: next,
                          clearCondition: next == null,
                        ),
                      );
                    },
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildDedicatedSearchSuggestionsView(CatalogSearchViewModel searchVM) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
      children: [
        if (searchVM.recentKeywords.isNotEmpty) ...[
          _buildRecentSearchesSection(searchVM),
          const SizedBox(height: 14),
        ],
        Container(
          width: double.infinity,
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: AppColors.surfaceCard,
            borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
            border: Border.all(color: AppColors.borderWarm),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Icon(
                    Icons.local_fire_department_rounded,
                    size: 17,
                    color: AppColors.ctaTerracotta,
                  ),
                  const SizedBox(width: 6),
                  Text(
                    'Từ khóa gợi ý',
                    style: AppTypography.labelMedium.copyWith(
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                      color: AppColors.pineDeep,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: _suggestedKeywords.map((kw) {
                  return InkWell(
                    onTap: () => _submitSearchKeyword(searchVM, kw),
                    borderRadius: DesignTokens.borderRadiusFull,
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 12,
                        vertical: 8,
                      ),
                      decoration: BoxDecoration(
                        color: AppColors.surfaceSection,
                        borderRadius: DesignTokens.borderRadiusFull,
                        border: Border.all(color: AppColors.borderWarm),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(
                            Icons.search_rounded,
                            size: 14,
                            color: AppColors.pineDeep,
                          ),
                          const SizedBox(width: 5),
                          Text(
                            kw,
                            style: const TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w600,
                              color: AppColors.textCharcoal,
                            ),
                          ),
                        ],
                      ),
                    ),
                  );
                }).toList(),
              ),
            ],
          ),
        ),
        const SizedBox(height: 22),
        Center(
          child: Text(
            'Nhập tên món đồ, thương hiệu hoặc chọn từ khóa gợi ý ở trên.',
            textAlign: TextAlign.center,
            style: AppTypography.caption.copyWith(
              fontSize: 12.5,
              color: AppColors.textMuted,
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildResultsBody({
    required BuildContext context,
    required CatalogSearchViewModel searchVM,
    required ProductFilterQuery currentQuery,
    required List<ProductSummaryModel> products,
    required bool isLoading,
    required bool isError,
    required bool isEmpty,
    required String? errorMessage,
  }) {
    if (isLoading && products.isEmpty) {
      return _buildLoadingSkeletonGrid();
    }
    if (isError && products.isEmpty) {
      return RetroErrorRetryView(
        errorMessage: errorMessage ?? 'Đã xảy ra sự cố tải sản phẩm.',
        onRetry: () => searchVM.search(null, true),
      );
    }
    if (isEmpty || products.isEmpty) {
      return RetroEmptyStateView(
        title: _isFilteredMode
            ? 'Không có sản phẩm khớp bộ lọc'
            : 'Không tìm thấy sản phẩm',
        message: errorMessage ??
            (_isFilteredMode
                ? 'Thử nới lỏng khoảng giá hoặc xóa bớt điều kiện lọc để xem thêm món đồ.'
                : 'Hãy thử tìm kiếm với từ khóa khác hoặc điều chỉnh bộ lọc.'),
        icon: _isFilteredMode
            ? Icons.filter_alt_off_rounded
            : Icons.search_off_rounded,
        actionLabel:
            currentQuery.hasActiveFilters ? 'Xóa bộ lọc' : null,
        onAction: currentQuery.hasActiveFilters
            ? () => searchVM.resetFilters()
            : null,
      );
    }

    return Column(
      children: [
        if (_isSearchMode &&
            searchVM.recentKeywords.isNotEmpty &&
            _searchController.text.trim().isEmpty &&
            currentQuery.brandId == null &&
            currentQuery.categoryId == null)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
            child: _buildRecentSearchesSection(searchVM),
          ),
        Expanded(
          child: _buildProductGrid(context, searchVM, products),
        ),
      ],
    );
  }

  Widget _buildQuickFilterChip({
    required String label,
    required bool isActive,
    required VoidCallback onTap,
  }) {
    return InkWell(
      onTap: onTap,
      borderRadius: DesignTokens.borderRadiusFull,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 8),
        decoration: BoxDecoration(
          color: isActive ? AppColors.creamBadgeBg : AppColors.surfaceCard,
          borderRadius: DesignTokens.borderRadiusFull,
          border: Border.all(
            color: isActive ? AppColors.creamBadgeBorder : AppColors.borderWarm,
          ),
        ),
        child: Text(
          label,
          style: AppTypography.bodySmall.copyWith(
            fontSize: 12,
            fontWeight: isActive ? FontWeight.w700 : FontWeight.w600,
            color: isActive ? AppColors.creamBadgeText : AppColors.textCharcoal,
          ),
        ),
      ),
    );
  }

  Widget _buildLoadingSkeletonGrid() {
    return LayoutBuilder(
      builder: (context, constraints) {
        final crossAxisCount = constraints.maxWidth >= 1100
            ? 4
            : constraints.maxWidth >= 680
                ? 3
                : 2;
        final cardAspectRatio = crossAxisCount == 4
            ? 0.72
            : crossAxisCount == 3
                ? 0.72
                : 0.70;

        return GridView.builder(
          physics: const NeverScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 24),
          itemCount: crossAxisCount * 3,
          gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: crossAxisCount,
            childAspectRatio: cardAspectRatio,
            crossAxisSpacing: DesignTokens.spaceMd,
            mainAxisSpacing: DesignTokens.spaceMd,
          ),
          itemBuilder: (context, index) {
            return Container(
              decoration: BoxDecoration(
                color: AppColors.surfaceCard,
                borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
                border: Border.all(color: AppColors.borderWarm),
              ),
              clipBehavior: Clip.antiAlias,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    flex: 6,
                    child: Container(
                      color: AppColors.surfaceSection,
                      child: const Center(
                        child: SizedBox(
                          width: 22,
                          height: 22,
                          child: CircularProgressIndicator(
                            strokeWidth: 2,
                            color: AppColors.borderWarm,
                          ),
                        ),
                      ),
                    ),
                  ),
                  Expanded(
                    flex: 4,
                    child: Padding(
                      padding: const EdgeInsets.all(10),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Container(
                            height: 11,
                            width: double.infinity,
                            decoration: BoxDecoration(
                              color: AppColors.surfaceSection,
                              borderRadius: BorderRadius.circular(6),
                            ),
                          ),
                          Container(
                            height: 11,
                            width: 90,
                            decoration: BoxDecoration(
                              color: AppColors.surfaceSection,
                              borderRadius: BorderRadius.circular(6),
                            ),
                          ),
                          Container(
                            height: 14,
                            width: 76,
                            decoration: BoxDecoration(
                              color: AppColors.creamBadgeSoft,
                              borderRadius: BorderRadius.circular(6),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            );
          },
        );
      },
    );
  }

  Widget _buildProductGrid(
    BuildContext context,
    CatalogSearchViewModel searchVM,
    List<ProductSummaryModel> productList,
  ) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final crossAxisCount = constraints.maxWidth >= 1100
            ? 4
            : constraints.maxWidth >= 680
                ? 3
                : 2;
        final cardAspectRatio = crossAxisCount == 4
            ? 0.72
            : crossAxisCount == 3
                ? 0.72
                : 0.70;

        return RefreshIndicator(
          onRefresh: () => searchVM.search(null, true),
          color: AppColors.ctaTerracotta,
          child: GridView.builder(
            controller: _scrollController,
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 24),
            itemCount: productList.length + (searchVM.isLoadingMore ? 1 : 0),
            gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
              crossAxisCount: crossAxisCount,
              childAspectRatio: cardAspectRatio,
              crossAxisSpacing: DesignTokens.spaceMd,
              mainAxisSpacing: DesignTokens.spaceMd,
            ),
            itemBuilder: (context, index) {
              if (index == productList.length) {
                return const Center(
                  child: Padding(
                    padding: EdgeInsets.all(16.0),
                    child: CircularProgressIndicator(
                      color: AppColors.ctaTerracotta,
                    ),
                  ),
                );
              }

              final product = productList[index];
              return RetroProductCard(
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
                onTap: () =>
                    context.push(AppRoutes.productDetailPath(product.id)),
                onLikeToggle: () =>
                    searchVM.toggleFavorite(context, product.id),
              );
            },
          ),
        );
      },
    );
  }

  Widget _buildRecentSearchesSection(CatalogSearchViewModel searchVM) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.surfaceSection,
        borderRadius: BorderRadius.circular(DesignTokens.radiusLg),
        border: Border.all(color: AppColors.borderWarm),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Row(
                children: [
                  const Icon(
                    Icons.history_rounded,
                    size: 17,
                    color: AppColors.textMuted,
                  ),
                  const SizedBox(width: 6),
                  Text(
                    'Tìm kiếm gần đây',
                    style: AppTypography.labelMedium.copyWith(
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ],
              ),
              InkWell(
                onTap: () => searchVM.clearAllRecentKeywords(),
                child: const Padding(
                  padding: EdgeInsets.symmetric(horizontal: 4, vertical: 2),
                  child: Text(
                    'Xóa tất cả',
                    style: TextStyle(
                      fontSize: 12,
                      color: AppColors.ctaTerracotta,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: searchVM.recentKeywords.map((kw) {
              return InputChip(
                label: Text(
                  kw,
                  style: const TextStyle(
                    fontSize: 12,
                    color: AppColors.textCharcoal,
                  ),
                ),
                backgroundColor: AppColors.surfaceCard,
                side: const BorderSide(color: AppColors.borderWarm),
                shape: const StadiumBorder(),
                deleteIcon: const Icon(
                  Icons.close_rounded,
                  size: 14,
                  color: AppColors.textMuted,
                ),
                onDeleted: () => searchVM.removeRecentKeyword(kw),
                onPressed: () => _submitSearchKeyword(searchVM, kw),
              );
            }).toList(),
          ),
        ],
      ),
    );
  }
}
