import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/demo/retro_demo_marketplace_store.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/router/app_routes.dart';
import '../../../core/state/base_view_model.dart';
import '../../../core/theme/app_colors.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../../auth/widgets/auth_login_bottom_sheet.dart';
import '../../cart/viewmodels/cart_view_model.dart';
import '../models/product_detail_model.dart';
import '../models/product_summary_model.dart';
import '../models/review_item_model.dart';
import '../repositories/home_catalog_repository.dart';
import '../repositories/seller_storefront_repository.dart';

/// ViewModel for Product Detail screen (M-PD-01) and Defect Verification (M-PD-02)
class ProductDetailViewModel extends BaseViewModel<ProductDetailModel> {
  final HomeCatalogRepository repository;
  final SellerStorefrontRepository? sellerStorefrontRepository;
  final Ref ref;

  int _currentImageIndex = 0;
  int _selectedQuantity = 1;
  bool _isAddingToCart = false;
  bool _isLoadingSellerExtras = false;
  List<ReviewItemModel> _sellerReviews = const [];
  int _sellerReviewCount = 0;
  double? _sellerAverageRating;
  List<ProductSummaryModel> _sellerOtherProducts = const [];

  ProductDetailViewModel({
    required this.repository,
    this.sellerStorefrontRepository,
    required this.ref,
  });

  int get currentImageIndex => _currentImageIndex;
  int get selectedQuantity => _selectedQuantity;
  bool get isAddingToCart => _isAddingToCart;
  bool get isLoadingSellerExtras => _isLoadingSellerExtras;
  List<ReviewItemModel> get sellerReviews => _sellerReviews;
  int get sellerReviewCount => _sellerReviewCount;
  double? get sellerAverageRating => _sellerAverageRating;
  List<ProductSummaryModel> get sellerOtherProducts => _sellerOtherProducts;

  void setImageIndex(int index) {
    if (_currentImageIndex != index) {
      _currentImageIndex = index;
      notifyListeners();
    }
  }

  void setQuantity(int qty) {
    if (qty > 0) {
      final maxAvailable = state.data?.availableQuantity ?? 1;
      _selectedQuantity = qty <= maxAvailable ? qty : maxAvailable;
      notifyListeners();
    }
  }

  /// Loads product detail from GET /api/v1/products/{id}, with demo-compatible fallback,
  /// then loads seller reviews and other active listings from the same shop.
  Future<void> loadProductDetail(int productId) async {
    _currentImageIndex = 0;
    _selectedQuantity = 1;
    _sellerReviews = const [];
    _sellerReviewCount = 0;
    _sellerAverageRating = null;
    _sellerOtherProducts = const [];
    _isLoadingSellerExtras = false;

    final demoFallback =
        ref.read(retroDemoStoreProvider).getDemoProductDetail(productId);
    if (demoFallback != null) {
      setSuccess(demoFallback);
      await _loadSellerReviewsAndOtherProducts(demoFallback);
      return;
    }
    await runCatching(
      () async {
        try {
          return await repository.fetchProductDetail(productId);
        } catch (_) {
          final fallback =
              ref.read(retroDemoStoreProvider).getDemoProductDetail(productId);
          if (fallback != null) return fallback;
          rethrow;
        }
      },
      emptyMessage: 'Không tìm thấy sản phẩm hoặc sản phẩm đã bị ẩn.',
    );

    final loaded = state.data;
    if (loaded != null) {
      await _loadSellerReviewsAndOtherProducts(loaded);
    }
  }

  /// Silently refreshes the currently displayed product detail to reflect updated stock immediately.
  Future<void> refreshCurrentProduct({int? productId, bool silent = true}) async {
    if (isDisposed) return;
    final current = state.data;
    final targetId = current?.id ?? productId;
    if (targetId == null || targetId <= 0) return;

    if (!silent) {
      await loadProductDetail(targetId);
      return;
    }

    try {
      final fresh = await repository.fetchProductDetail(targetId);
      if (isDisposed) return;
      if (fresh.availableQuantity <= 0) {
        _selectedQuantity = 1;
      } else if (_selectedQuantity > fresh.availableQuantity) {
        _selectedQuantity = fresh.availableQuantity;
      }
      setSuccess(fresh);
    } catch (_) {
      // Keep existing detail visible on transient background refresh errors.
    }
  }

  Future<void> _loadSellerReviewsAndOtherProducts(
    ProductDetailModel product,
  ) async {
    final seller = product.seller;
    if (seller == null || seller.id <= 0) return;

    if (isDisposed) return;
    _isLoadingSellerExtras = true;
    notifyListeners();

    List<ReviewItemModel> reviews = const [];
    int reviewCount = 0;
    double? avgRating = seller.averageRating > 0 ? seller.averageRating : null;
    List<ProductSummaryModel> otherProducts = const [];

    final storefrontRepo = sellerStorefrontRepository;
    if (storefrontRepo != null) {
      // 1. Fetch seller reviews via GET /api/v1/sellers/{id}/reviews
      try {
        final paginated = await storefrontRepo.fetchSellerReviews(
          seller.id,
          page: 1,
          perPage: 5,
        );
        reviews = paginated.items;
        reviewCount = paginated.meta.total > 0
            ? paginated.meta.total
            : reviews.length;
      } catch (_) {
        // Non-fatal: fallback handled below
      }

      // 2. Fetch seller storefront active listings via GET /api/v1/sellers/{id}
      try {
        final storefront = await storefrontRepo.fetchSellerStorefront(
          seller.id,
          tab: 'approved',
          page: 1,
          perPage: 10,
        );
        if (storefront.averageRating > 0) {
          avgRating = storefront.averageRating;
        }
        if (storefront.reviewCount > reviewCount) {
          reviewCount = storefront.reviewCount;
        }
        if (reviews.isEmpty && storefront.reviews.isNotEmpty) {
          reviews = storefront.reviews;
          if (reviewCount == 0) reviewCount = reviews.length;
        }
        otherProducts = storefront.activeListings
            .where((item) => item.id != product.id && !item.isSoldOut)
            .toList();
      } catch (_) {
        // Non-fatal: fallback handled below
      }
    }

    // Fallback for offline/demo listings when API returns empty
    if (otherProducts.isEmpty && product.relatedProducts.isNotEmpty) {
      otherProducts = product.relatedProducts
          .where((item) => item.id != product.id)
          .toList();
    }
    if (otherProducts.isEmpty) {
      final demoStore = ref.read(retroDemoStoreProvider);
      final demoSeller = demoStore.getDemoSellerStorefront(seller.id);
      if (demoSeller != null) {
        otherProducts = demoSeller.activeListings
            .where((item) => item.id != product.id)
            .toList();
        if (reviews.isEmpty && demoSeller.reviews.isNotEmpty) {
          reviews = demoSeller.reviews;
          reviewCount = demoSeller.reviewCount > 0
              ? demoSeller.reviewCount
              : reviews.length;
        }
      }
    }

    if (isDisposed || state.data?.id != product.id) return;

    _sellerReviews = reviews;
    _sellerReviewCount = reviewCount;
    _sellerAverageRating = avgRating;
    _sellerOtherProducts = otherProducts;
    _isLoadingSellerExtras = false;
    notifyListeners();
  }

  /// Optimistic favorite toggle with guest login guard (DEC-01)
  Future<bool> toggleFavorite(BuildContext context) async {
    final authVM = ref.read(authViewModelProvider);
    if (!authVM.isAuthenticated) {
      showGuestLoginPrompt(
        context,
        featureTitle: 'Đăng nhập để lưu đồ yêu thích',
        description:
            'Đăng nhập tài khoản izithrift để lưu món đồ vintage này vào danh sách yêu thích của bạn.',
        icon: Icons.favorite_outline_rounded,
      );
      return false;
    }

    final currentProduct = state.data;
    if (currentProduct == null) return false;

    final bool newFavoriteStatus = !currentProduct.isFavorited;
    final int newCount = newFavoriteStatus
        ? currentProduct.favoriteCount + 1
        : (currentProduct.favoriteCount > 0 ? currentProduct.favoriteCount - 1 : 0);

    // Optimistic UI update
    setSuccess(currentProduct.copyWith(
      isFavorited: newFavoriteStatus,
      favoriteCount: newCount,
    ));

    final demoStore = ref.read(retroDemoStoreProvider);
    if (demoStore.getDemoProductDetail(currentProduct.id) != null) {
      demoStore.toggleLocalFavorite(currentProduct.id);
      return demoStore.isProductFavorited(currentProduct.id);
    }

    try {
      final res = await repository.toggleFavorite(currentProduct.id);
      final bool serverFav = res['is_favorited'] as bool? ?? newFavoriteStatus;
      final int serverCount = res['favorite_count'] as int? ?? newCount;
      if (state.data != null) {
        setSuccess(state.data!.copyWith(
          isFavorited: serverFav,
          favoriteCount: serverCount,
        ));
      }
      return serverFav;
    } catch (e) {
      // Revert optimistic update
      setSuccess(currentProduct);
      final cleanMessage = _extractCleanErrorMessage(
        e,
        fallback: 'Không thể cập nhật yêu thích. Vui lòng thử lại.',
      );
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(cleanMessage),
            backgroundColor: AppColors.statusDanger,
            behavior: SnackBarBehavior.floating,
          ),
        );
      }
      return currentProduct.isFavorited;
    }
  }

  String _extractCleanErrorMessage(
    Object error, {
    String fallback = 'Không thể thêm vào giỏ hàng. Vui lòng thử lại.',
  }) {
    if (error is ApiException) {
      final msg = error.message.trim();
      if (msg.isNotEmpty) return msg;
    }
    if (error is DioException) {
      if (error.error is ApiException) {
        final msg = (error.error as ApiException).message.trim();
        if (msg.isNotEmpty) return msg;
      }
      final data = error.response?.data;
      if (data is Map) {
        final serverMsg = data['message']?.toString().trim();
        if (serverMsg != null && serverMsg.isNotEmpty) {
          return serverMsg;
        }
      }
      final dioMsg = error.message?.trim();
      if (dioMsg != null &&
          dioMsg.isNotEmpty &&
          !dioMsg.contains('DioException') &&
          !dioMsg.contains('ApiException') &&
          !dioMsg.startsWith('This exception was thrown')) {
        return dioMsg;
      }
    }
    return fallback;
  }

  /// Adds product to user's cart (OF-01 / BR-AC-02 self-purchase forbidden)
  Future<bool> addToCart(BuildContext context, {int? quantity}) async {
    final currentProduct = state.data;
    if (currentProduct == null) return false;

    final authVM = ref.read(authViewModelProvider);
    final currentUserId = authVM.currentUser?.id;
    final bool isOwnProduct = currentProduct.isOwner ||
        (currentUserId != null &&
            currentProduct.sellerId != null &&
            currentProduct.sellerId == currentUserId);

    // BR-AC-02: Self-transaction forbidden
    if (isOwnProduct) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Bạn không thể mua sản phẩm do chính mình đăng bán.'),
            backgroundColor: AppColors.statusDanger,
          ),
        );
      }
      return false;
    }

    if (!authVM.isAuthenticated) {
      showGuestLoginPrompt(
        context,
        featureTitle: 'Đăng nhập để thêm vào giỏ hàng',
        description:
            'Đăng nhập tài khoản izithrift để lưu sản phẩm vào giỏ hàng và thanh toán an toàn cùng izithrift Đảm Bảo.',
        icon: Icons.add_shopping_cart_rounded,
      );
      return false;
    }

    if (currentProduct.isSoldOut) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Sản phẩm đã bán hết'),
            backgroundColor: AppColors.statusDanger,
          ),
        );
      }
      return false;
    }

    final int qtyToAdd = quantity ?? _selectedQuantity;
    if (qtyToAdd > currentProduct.availableQuantity) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Số lượng yêu cầu ($qtyToAdd) vượt quá số lượng còn lại (${currentProduct.availableQuantity}).'),
            backgroundColor: AppColors.statusDanger,
          ),
        );
      }
      return false;
    }

    _isAddingToCart = true;
    notifyListeners();

    try {
      await repository.addToCart(productId: currentProduct.id, quantity: qtyToAdd);
      _isAddingToCart = false;
      notifyListeners();

      // Sync global cart badge immediately
      unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));

      if (context.mounted) {
        final messenger = ScaffoldMessenger.of(context);
        messenger
          ..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              content: Text('Đã thêm $qtyToAdd sản phẩm vào giỏ hàng!'),
              backgroundColor: AppColors.secondaryPineGreen,
              behavior: SnackBarBehavior.floating,
              duration: const Duration(seconds: 3),
              showCloseIcon: true,
              closeIconColor: Colors.white,
              action: SnackBarAction(
                label: 'Xem giỏ',
                textColor: AppColors.surfaceCard,
                onPressed: () {
                  messenger.hideCurrentSnackBar();
                  if (context.mounted) {
                    context.push(AppRoutes.cart);
                  }
                },
              ),
            ),
          );
      }
      return true;
    } catch (e) {
      _isAddingToCart = false;
      notifyListeners();

      // Refresh cart count so user immediately sees existing items reflected on the cart badge
      unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));

      final cleanMessage = _extractCleanErrorMessage(e);
      if (context.mounted) {
        final messenger = ScaffoldMessenger.of(context);
        messenger
          ..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              content: Text(cleanMessage),
              backgroundColor: AppColors.statusDanger,
              behavior: SnackBarBehavior.floating,
            ),
          );
      }
      return false;
    }
  }

  /// Guest authentication bottom sheet per DEC-01 with preserved return path
  void showGuestLoginPrompt(
    BuildContext context, {
    String featureTitle = 'Đăng nhập để tiếp tục mua sắm',
    String description =
        'Đăng nhập hoặc tạo tài khoản izithrift để lưu đồ yêu thích, thêm vào giỏ hàng, mua ngay và trò chuyện cùng chủ tiệm.',
    PendingNavigationTarget? intendedTarget,
    IconData icon = Icons.shopping_bag_outlined,
  }) {
    final target = intendedTarget ??
        PendingNavigationTarget(
          route: AppRoutes.productDetailPath(state.data?.id ?? 0),
          returnToCaller: true,
        );
    showAuthLoginBottomSheet(
      context,
      providerRef: ref,
      featureTitle: featureTitle,
      description: description,
      intendedTarget: target,
      icon: icon,
      primaryButtonLabel: 'Đăng nhập ngay',
    );
  }
}

/// Riverpod provider for ProductDetailViewModel
final productDetailViewModelProvider = ChangeNotifierProvider.autoDispose<ProductDetailViewModel>((ref) {
  final repo = ref.watch(homeCatalogRepositoryProvider);
  final storefrontRepo = ref.watch(sellerStorefrontRepositoryProvider);
  return ProductDetailViewModel(
    repository: repo,
    sellerStorefrontRepository: storefrontRepo,
    ref: ref,
  );
});
