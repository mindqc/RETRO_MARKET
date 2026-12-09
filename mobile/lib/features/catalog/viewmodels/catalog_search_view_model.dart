import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/router/app_routes.dart';
import '../../../core/network/api_envelope.dart';
import '../../../core/state/base_view_model.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/design_tokens.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../models/product_filter_query.dart';
import '../models/product_summary_model.dart';
import '../models/taxonomy_model.dart';
import '../repositories/home_catalog_repository.dart';

class _CachedSearchEntry {
  final List<ProductSummaryModel> items;
  final PaginationMeta? meta;
  final DateTime cachedAt;

  const _CachedSearchEntry({
    required this.items,
    required this.meta,
    required this.cachedAt,
  });
}

/// ViewModel managing Catalog Taxonomy, Multi-Filter Search & Pagination (M-DS-01, M-DS-02, M-DS-03)
class CatalogSearchViewModel extends BaseViewModel<List<ProductSummaryModel>> {
  final HomeCatalogRepository repository;
  final Ref ref;

  static const Duration _cacheTtl = Duration(seconds: 60);
  static const Duration _keywordDebounceDuration = Duration(milliseconds: 350);

  TaxonomyModel? _taxonomy;
  bool _isLoadingTaxonomy = false;
  String? _taxonomyError;
  Future<void>? _inFlightTaxonomyFuture;
  ProductFilterQuery _currentQuery = const ProductFilterQuery();
  PaginationMeta? _paginationMeta;
  bool _isLoadingMore = false;
  bool _isSwitchingQuery = false;
  int _activeSearchToken = 0;
  String? _inFlightCacheKey;
  Timer? _keywordDebounceTimer;
  String? _filterValidationError;
  String? _selectedBrandName;

  final Map<String, List<ProductSummaryModel>> _resultCache = {};
  final Map<String, _CachedSearchEntry> _resultCacheEntries = {};

  static const String recentKeywordsKey = 'recent_search_keywords';
  static const int maxRecentKeywords = 10;
  List<String> _recentKeywords = [];

  CatalogSearchViewModel({required this.repository, required this.ref});

  TaxonomyModel? get taxonomy => _taxonomy;
  bool get isLoadingTaxonomy => _isLoadingTaxonomy;
  String? get taxonomyError => _taxonomyError;
  ProductFilterQuery get currentQuery => _currentQuery;
  String? get selectedBrandName => _selectedBrandName ?? _currentQuery.brandName;
  List<ProductSummaryModel> get products =>
      _isSwitchingQuery ? const [] : (state.data ?? []);
  bool get isLoadingResults => _isSwitchingQuery || state.isLoading;
  PaginationMeta? get paginationMeta => _paginationMeta;
  bool get isLoadingMore => _isLoadingMore;
  bool get hasMorePages =>
      _paginationMeta != null &&
      _paginationMeta!.currentPage < _paginationMeta!.lastPage;
  String? get filterValidationError => _filterValidationError;
  List<String> get recentKeywords => List.unmodifiable(_recentKeywords);

  String? _lookupBrandName(int brandId) {
    final brands = _taxonomy?.brands;
    if (brands == null) return null;
    for (final brand in brands) {
      if (brand.id == brandId) return brand.name;
    }
    return null;
  }

  String _buildCacheKey(ProductFilterQuery query) {
    final normalizedKeyword = (query.q ?? '').trim().toLowerCase();
    return [
      'cat=${query.categoryId ?? ''}',
      'brand=${query.brandId ?? ''}',
      'q=$normalizedKeyword',
      'type=${query.listingType ?? ''}',
      'cond=${query.condition ?? ''}',
      'ver=${query.verificationLevel ?? ''}',
      'min=${query.minPrice ?? ''}',
      'max=${query.maxPrice ?? ''}',
      'sort=${query.sort ?? 'newest'}',
    ].join('|');
  }

  _CachedSearchEntry? _getValidCacheEntry(String cacheKey) {
    final entry = _resultCacheEntries[cacheKey];
    if (entry == null) return null;
    if (DateTime.now().difference(entry.cachedAt) > _cacheTtl) {
      _resultCacheEntries.remove(cacheKey);
      _resultCache.remove(cacheKey);
      return null;
    }
    return entry;
  }

  void _storeCacheEntry(
    String cacheKey,
    List<ProductSummaryModel> items,
    PaginationMeta? meta,
  ) {
    final frozenItems = List<ProductSummaryModel>.unmodifiable(items);
    _resultCache[cacheKey] = frozenItems;
    _resultCacheEntries[cacheKey] = _CachedSearchEntry(
      items: frozenItems,
      meta: meta,
      cachedAt: DateTime.now(),
    );
  }

  /// Cancels any pending typing debounce timer immediately.
  void cancelSearchDebounce() {
    _keywordDebounceTimer?.cancel();
    _keywordDebounceTimer = null;
  }

  /// Debounced search handler used ONLY while the user is actively typing in the search field.
  void onKeywordChanged(
    String rawKeyword, {
    Duration delay = _keywordDebounceDuration,
  }) {
    cancelSearchDebounce();
    _keywordDebounceTimer = Timer(delay, () {
      if (isDisposed) return;
      final trimmed = rawKeyword.trim();
      final nextQuery = trimmed.isEmpty
          ? _currentQuery.copyWith(clearQ: true)
          : _currentQuery.copyWith(q: trimmed);
      search(nextQuery);
    });
  }

  /// Loads recent search history from SharedPreferences
  Future<void> loadRecentKeywords() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      _recentKeywords = prefs.getStringList(recentKeywordsKey) ?? [];
      notifyListeners();
    } catch (_) {}
  }

  /// Adds a keyword to recent searches (max 10 items, deduplicated)
  Future<void> addRecentKeyword(String keyword) async {
    final trimmed = keyword.trim();
    if (trimmed.isEmpty) return;

    _recentKeywords.removeWhere(
      (k) => k.toLowerCase() == trimmed.toLowerCase(),
    );
    _recentKeywords.insert(0, trimmed);
    if (_recentKeywords.length > maxRecentKeywords) {
      _recentKeywords = _recentKeywords.sublist(0, maxRecentKeywords);
    }
    notifyListeners();

    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setStringList(recentKeywordsKey, _recentKeywords);
    } catch (_) {}
  }

  /// Removes single search keyword from history
  Future<void> removeRecentKeyword(String keyword) async {
    _recentKeywords.remove(keyword);
    notifyListeners();

    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setStringList(recentKeywordsKey, _recentKeywords);
    } catch (_) {}
  }

  /// Clears all search history
  Future<void> clearAllRecentKeywords() async {
    _recentKeywords.clear();
    notifyListeners();

    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove(recentKeywordsKey);
    } catch (_) {}
  }

  /// Loads taxonomy directory (categories & brands), sharing any active in-flight Future
  Future<void> loadTaxonomy({bool forceRefresh = false}) {
    // Reuse loaded taxonomy immediately unless explicitly requested to refresh.
    if (_taxonomy != null && !forceRefresh) {
      return Future<void>.value();
    }

    // Share the single in-flight Future across concurrent callers at startup.
    if (_inFlightTaxonomyFuture != null) {
      return _inFlightTaxonomyFuture!;
    }

    final future = _runLoadTaxonomy(forceRefresh: forceRefresh);
    _inFlightTaxonomyFuture = future;
    future.whenComplete(() {
      if (identical(_inFlightTaxonomyFuture, future)) {
        _inFlightTaxonomyFuture = null;
      }
    });
    return future;
  }

  Future<void> _runLoadTaxonomy({required bool forceRefresh}) async {
    _isLoadingTaxonomy = true;
    _taxonomyError = null;
    notifyListeners();

    try {
      _taxonomy = await repository.fetchTaxonomy(forceRefresh: forceRefresh);
    } catch (error) {
      _taxonomyError = 'Không thể tải danh mục. Vui lòng thử lại.';

      // Preserve any previously loaded taxonomy if refresh fails.
      debugPrint('Taxonomy loading failed: $error');
    } finally {
      _isLoadingTaxonomy = false;
      notifyListeners();
    }
  }

  /// Searches products with the provided filter query (M-DS-02, M-DS-03)
  /// Enforces client-side validation: minPrice <= maxPrice
  /// Immediately clears stale items when switching category/filters, serves valid 60s cache hits instantly.
  Future<bool> search(
    [ProductFilterQuery? newQuery, bool forceRefresh = false]
  ) async {
    cancelSearchDebounce();

    var queryToRun = (newQuery ?? _currentQuery).copyWith(page: 1);
    if (queryToRun.q != null && queryToRun.q!.trim().isEmpty) {
      queryToRun = queryToRun.copyWith(clearQ: true);
    }

    if (!queryToRun.isPriceRangeValid) {
      _filterValidationError = 'Giá tối thiểu không được lớn hơn giá tối đa';
      notifyListeners();
      return false;
    }

    final previousKey = _buildCacheKey(_currentQuery);
    final nextKey = _buildCacheKey(queryToRun);
    final queryChanged = previousKey != nextKey;

    if (queryToRun.brandId == null) {
      _selectedBrandName = null;
    } else if (queryToRun.brandName != null &&
        queryToRun.brandName!.trim().isNotEmpty) {
      _selectedBrandName = queryToRun.brandName!.trim();
    } else if (queryToRun.brandId != _currentQuery.brandId) {
      _selectedBrandName = _lookupBrandName(queryToRun.brandId!);
    }

    _filterValidationError = null;
    _currentQuery = queryToRun;

    // Serve immediately from 60s in-memory cache when not force-refreshing
    if (!forceRefresh) {
      final cached = _getValidCacheEntry(nextKey);
      if (cached != null) {
        _activeSearchToken++;
        _inFlightCacheKey = null;
        _isSwitchingQuery = false;
        _isLoadingMore = false;
        _paginationMeta = cached.meta;
        if (cached.items.isEmpty) {
          setEmpty('Không tìm thấy sản phẩm phù hợp với bộ lọc.');
        } else {
          setSuccess(List<ProductSummaryModel>.from(cached.items));
        }
        return true;
      }

      // Skip firing duplicate network call if the exact same query is already in flight
      if (_inFlightCacheKey == nextKey && (_isSwitchingQuery || state.isLoading)) {
        return true;
      }
    }

    final int requestToken = ++_activeSearchToken;
    _inFlightCacheKey = nextKey;

    // Clear previous category/filter products immediately so stale items never flash
    if (queryChanged || forceRefresh || (state.data?.isEmpty ?? true)) {
      _isSwitchingQuery = true;
      _paginationMeta = null;
      _isLoadingMore = false;
      notifyListeners();
    }

    await runCatching(
      () async {
        final paginated = await repository.searchProducts(queryToRun);
        if (requestToken != _activeSearchToken) {
          return List<ProductSummaryModel>.from(state.data ?? const []);
        }
        _inFlightCacheKey = null;
        _isSwitchingQuery = false;
        _paginationMeta = paginated.meta;
        _storeCacheEntry(nextKey, paginated.items, paginated.meta);
        return paginated.items;
      },
      isEmpty: (list) => list.isEmpty,
      emptyMessage: 'Không tìm thấy sản phẩm phù hợp với bộ lọc.',
    );

    if (requestToken == _activeSearchToken) {
      _inFlightCacheKey = null;
      if (_isSwitchingQuery) {
        _isSwitchingQuery = false;
        notifyListeners();
      }
    }

    return true;
  }

  /// Refreshes the active search/category listing without flashing a loading spinner when silent.
  Future<void> refresh({bool silent = true}) async {
    if (isDisposed) return;
    if (silent && state.data == null && _paginationMeta == null) {
      return;
    }

    final queryToRun = _currentQuery.copyWith(page: 1);
    if (!queryToRun.isPriceRangeValid) return;

    if (!silent) {
      await search(queryToRun, true);
      return;
    }

    try {
      final paginated = await repository.searchProducts(queryToRun);
      if (isDisposed) return;
      _currentQuery = queryToRun;
      _paginationMeta = paginated.meta;
      _storeCacheEntry(_buildCacheKey(queryToRun), paginated.items, paginated.meta);
      if (paginated.items.isEmpty) {
        setEmpty('Không tìm thấy sản phẩm phù hợp với bộ lọc.');
      } else {
        setSuccess(paginated.items);
      }
    } catch (_) {
      // Preserve current results if background refresh fails transiently.
    }
  }

  /// Loads next page for infinite scrolling
  Future<void> loadNextPage() async {
    if (_isLoadingMore || !hasMorePages) return;

    _isLoadingMore = true;
    notifyListeners();

    try {
      final nextPage = _currentQuery.page + 1;
      final nextPageQuery = _currentQuery.copyWith(page: nextPage);
      final paginated = await repository.searchProducts(nextPageQuery);

      _currentQuery = nextPageQuery;
      _paginationMeta = paginated.meta;

      final currentList = List<ProductSummaryModel>.from(products);
      currentList.addAll(paginated.items);
      setSuccess(currentList);
    } catch (e) {
      // Keep existing list on pagination failure
    } finally {
      _isLoadingMore = false;
      notifyListeners();
    }
  }

  /// Update search keyword and search immediately
  Future<bool> setKeyword(String? keyword) {
    final trimmed = keyword?.trim();
    if (trimmed != null && trimmed.isNotEmpty) {
      addRecentKeyword(trimmed);
      return search(_currentQuery.copyWith(q: trimmed));
    }
    return search(_currentQuery.copyWith(clearQ: true));
  }

  /// Synchronously clears any stale search keyword from the active query
  void clearKeyword() {
    cancelSearchDebounce();
    if (_currentQuery.q == null) return;
    _currentQuery = _currentQuery.copyWith(clearQ: true);
    notifyListeners();
  }

  /// Set category filter immediately without debounce (clears stale search keyword & brand filter)
  Future<bool> setCategory(int? categoryId) {
    cancelSearchDebounce();
    if (categoryId == null) {
      return search(_currentQuery.copyWith(clearCategory: true));
    }
    return search(ProductFilterQuery(categoryId: categoryId));
  }

  /// Set brand filter immediately without debounce (clears stale search keyword, category filter & old items)
  Future<bool> setBrand(int? brandId, {String? brandName}) {
    cancelSearchDebounce();
    if (brandId == null) {
      _selectedBrandName = null;
      return search(_currentQuery.copyWith(clearBrand: true));
    }
    final trimmedName = brandName?.trim();
    _selectedBrandName = (trimmedName != null && trimmedName.isNotEmpty)
        ? trimmedName
        : _lookupBrandName(brandId);
    final brandQuery = ProductFilterQuery(
      brandId: brandId,
      brandName: _selectedBrandName,
    );
    if (_buildCacheKey(_currentQuery) != _buildCacheKey(brandQuery)) {
      _isSwitchingQuery = true;
      _paginationMeta = null;
      _isLoadingMore = false;
      notifyListeners();
    }
    return search(brandQuery);
  }

  /// Set sort option ('newest', 'price_asc', 'price_desc', 'popular')
  Future<bool> setSort(String sort) {
    cancelSearchDebounce();
    return search(_currentQuery.copyWith(sort: sort));
  }

  /// Reset all filters while preserving search keyword
  Future<bool> resetFilters() {
    cancelSearchDebounce();
    _filterValidationError = null;
    _selectedBrandName = null;
    return search(_currentQuery.resetFilters());
  }

  @override
  void dispose() {
    cancelSearchDebounce();
    super.dispose();
  }

  /// Optimistic toggle favorite for a product in search results
  Future<bool> toggleFavorite(BuildContext context, int productId) async {
    final authVM = ref.read(authViewModelProvider);
    if (!authVM.isAuthenticated) {
      _showGuestLoginPrompt(context);
      return false;
    }

    final index = products.indexWhere((p) => p.id == productId);
    if (index == -1) return false;

    final original = products[index];
    final bool nextFavorited = !original.isFavorited;
    final int nextCount = nextFavorited
        ? original.favoriteCount + 1
        : (original.favoriteCount > 0 ? original.favoriteCount - 1 : 0);

    final updated = List<ProductSummaryModel>.from(products);
    updated[index] = original.copyWith(
      isFavorited: nextFavorited,
      favoriteCount: nextCount,
    );
    setSuccess(updated);
    final activeCacheKey = _buildCacheKey(_currentQuery);
    if (_resultCacheEntries.containsKey(activeCacheKey)) {
      _storeCacheEntry(activeCacheKey, updated, _paginationMeta);
    }

    try {
      final result = await repository.toggleFavorite(productId);
      if (result['favorite_count'] != null) {
        final serverCount = (result['favorite_count'] as num).toInt();
        final serverFavorited =
            result['is_favorited'] as bool? ?? nextFavorited;
        final synced = List<ProductSummaryModel>.from(products);
        final idx = synced.indexWhere((p) => p.id == productId);
        if (idx != -1) {
          synced[idx] = synced[idx].copyWith(
            isFavorited: serverFavorited,
            favoriteCount: serverCount,
          );
          setSuccess(synced);
          if (_resultCacheEntries.containsKey(activeCacheKey)) {
            _storeCacheEntry(activeCacheKey, synced, _paginationMeta);
          }
        }
      }
      return true;
    } catch (err) {
      final reverted = List<ProductSummaryModel>.from(products);
      final idx = reverted.indexWhere((p) => p.id == productId);
      if (idx != -1) {
        reverted[idx] = original;
        setSuccess(reverted);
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
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(DesignTokens.radiusMd),
        ),
        title: const Text('Yêu cầu đăng nhập'),
        content: const Text(
          'Vui lòng đăng nhập vào tài khoản izithrift để lưu sản phẩm vào danh sách yêu thích và theo dõi cập nhật.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(),
            child: const Text(
              'Để sau',
              style: TextStyle(color: AppColors.textMuted),
            ),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.primaryTerracotta,
              foregroundColor: AppColors.surfaceCard,
            ),
            onPressed: () {
              Navigator.of(ctx).pop();
              context.push(AppRoutes.login);
            },
            child: const Text('Đăng nhập'),
          ),
        ],
      ),
    );
  }
}

/// Riverpod provider for CatalogSearchViewModel
final catalogSearchViewModelProvider =
    ChangeNotifierProvider<CatalogSearchViewModel>((ref) {
      final repository = ref.watch(homeCatalogRepositoryProvider);
      return CatalogSearchViewModel(repository: repository, ref: ref);
    });
