import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/demo/retro_demo_marketplace_store.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/state/base_view_model.dart';
import '../models/seller_product_form_payload.dart';
import '../models/seller_product_item_model.dart';
import '../repositories/seller_channel_repository.dart';

/// ViewModel managing product form creation (M-SL-03), auction creation, and editing/resubmission (M-SL-04).
/// Enforces BR-PR-01 (Auction quantity locked to 1), BR-PR-03 (Mandatory defect info >= 5 chars),
/// DEC-05 (Rejection reason display & clearing upon resubmission), and strict PENDING_REVIEW moderation.
class SellerProductFormViewModel
    extends BaseViewModel<SellerProductItemModel?> {
  final SellerChannelRepository repository;
  final RetroDemoMarketplaceStore? demoStore;

  int? editingProductId;
  String? currentRejectionReason;
  String title = '';
  String description = '';
  int categoryId = 0;
  String categoryName = '';
  int? brandId;
  String? brandName;
  String listingType = 'FIXED_PRICE'; // FIXED_PRICE / AUCTION
  double price = 0.0;
  int quantity = 1;
  String condition =
      'GOOD'; // NEW_WITH_TAGS, LIKE_NEW, GOOD, FAIR, VINTAGE_WORN
  int conditionPercent = 85;
  String? color;
  String defectInfo = '';
  String location = 'Quận 1, TP. Hồ Chí Minh';
  String shippingNote = 'Giao hàng toàn quốc • Cho kiểm tra trước khi nhận';
  List<String> imageUrls = [];
  List<XFile> imageFiles = [];

  // Layer 1 product verification
  String? labelImageUrl;
  XFile? labelImageFile;
  String? verificationImageUrl;
  XFile? verificationImageFile;
  bool authenticityCommitted = false;

  bool get hasLabelImage =>
      labelImageFile != null ||
      (labelImageUrl != null && labelImageUrl!.trim().isNotEmpty);

  bool get hasVerificationImage =>
      verificationImageFile != null ||
      (verificationImageUrl != null && verificationImageUrl!.trim().isNotEmpty);

  bool get isLayer1VerificationComplete =>
      hasLabelImage && hasVerificationImage && authenticityCommitted;

  // Auction specific
  double? startingPrice;
  double? minBidIncrement;
  double? reservePrice;
  DateTime? auctionStartsAt;
  DateTime? auctionEndsAt;
  String auctionLaunchMode = 'IMMEDIATE'; // IMMEDIATE / MANUAL
  int auctionDurationMinutes = 15;

  bool isSubmitting = false;

  SellerProductFormViewModel({
    required this.repository,
    this.demoStore,
  });

  /// Initializes an empty form for creating a fixed-price or general listing (M-SL-03)
  void initForCreate({String initialListingType = 'FIXED_PRICE'}) {
    editingProductId = null;
    currentRejectionReason = null;
    title = '';
    description = '';
    categoryId = 0;
    categoryName = '';
    brandId = null;
    brandName = null;
    listingType = initialListingType.toUpperCase();
    price = 0.0;
    quantity = 1;
    condition = 'GOOD';
    conditionPercent = defaultPercentForCondition('GOOD');
    color = null;
    defectInfo = '';
    location = 'Quận 1, TP. Hồ Chí Minh';
    shippingNote = 'Giao hàng toàn quốc • Cho kiểm tra trước khi nhận';
    imageUrls = [];
    imageFiles = [];
    labelImageUrl = null;
    labelImageFile = null;
    verificationImageUrl = null;
    verificationImageFile = null;
    authenticityCommitted = false;
    startingPrice = null;
    minBidIncrement = listingType == 'AUCTION' ? 20000.0 : null;
    reservePrice = null;
    auctionLaunchMode = 'IMMEDIATE';
    auctionDurationMinutes = 15;
    if (listingType == 'AUCTION') {
      final start = DateTime.now();
      auctionStartsAt = start;
      auctionEndsAt = start.add(Duration(minutes: auctionDurationMinutes));
    } else {
      auctionStartsAt = null;
      auctionEndsAt = null;
    }
    isSubmitting = false;
    notifyListeners();
  }

  /// Initializes form with existing product details for editing / resubmitting (M-SL-04 / DEC-05)
  void initForEdit(SellerProductItemModel product) {
    editingProductId = product.id;
    currentRejectionReason = product.rejectionReason;
    title = product.title;
    description = product.description ?? '';
    categoryId = product.categoryId ?? 0;
    categoryName = product.categoryName ?? '';
    brandId = product.brandId;
    brandName = product.brandName;
    listingType = product.listingType;
    price = product.price;
    quantity = product.listingType == 'AUCTION' ? 1 : product.availableQuantity;
    condition = product.condition;
    conditionPercent =
        product.conditionPercent ?? defaultPercentForCondition(product.condition);
    color = product.color;
    defectInfo = product.defectInfo ?? '';
    imageUrls = product.imageUrls.isNotEmpty
        ? List<String>.from(product.imageUrls)
        : (product.primaryImageUrl != null ? [product.primaryImageUrl!] : []);
    imageFiles = [];
    labelImageUrl = null;
    labelImageFile = null;
    verificationImageUrl = null;
    verificationImageFile = null;
    authenticityCommitted = false;
    startingPrice = product.startingPrice;
    minBidIncrement = product.bidIncrement;
    reservePrice = product.reservePrice;
    auctionStartsAt = product.auctionStartsAt;
    auctionEndsAt = product.auctionEndsAt;
    auctionLaunchMode = product.auctionLaunchMode ?? 'IMMEDIATE';
    auctionDurationMinutes = product.auctionDurationMinutes ?? 15;
    isSubmitting = false;
    notifyListeners();
  }

  /// Asynchronously loads product details by ID for editing/resubmission (P9-01 / Option 2)
  Future<SellerProductItemModel?> loadProductForEdit(int productId) async {
    setLoading();
    try {
      final product = await repository.fetchProductDetail(productId);
      initForEdit(product);
      setSuccess(product);
      return product;
    } catch (e) {
      setError('Lỗi khi tải thông tin bài đăng: $e');
      return null;
    }
  }

  /// Toggles listing type and enforces BR-PR-01
  void setListingType(String type) {
    listingType = type.toUpperCase();
    if (listingType == 'AUCTION') {
      // BR-PR-01: Auction total quantity must strictly be 1
      quantity = 1;
    }
    notifyListeners();
  }

  void setAuctionLaunchMode(String mode) {
    final normalized = mode.trim().toUpperCase();
    auctionLaunchMode = normalized == 'MANUAL' ? 'MANUAL' : 'IMMEDIATE';
    notifyListeners();
  }

  void setAuctionDurationMinutes(int minutes) {
    final safeMinutes = minutes < 1 ? 15 : minutes;
    auctionDurationMinutes = safeMinutes;
    final now = DateTime.now();
    auctionStartsAt = now;
    auctionEndsAt = now.add(Duration(minutes: safeMinutes));
    notifyListeners();
  }

  static int defaultPercentForCondition(String cond) {
    switch (cond.toUpperCase()) {
      case 'NEW_WITH_TAGS':
        return 100;
      case 'LIKE_NEW':
        return 95;
      case 'GOOD':
        return 85;
      case 'FAIR':
        return 70;
      case 'VINTAGE_WORN':
        return 60;
      default:
        return 85;
    }
  }

  void setCondition(String cond, {int? percent}) {
    condition = cond.toUpperCase();
    conditionPercent = percent ?? defaultPercentForCondition(condition);
    notifyListeners();
  }

  void setConditionPercent(int percent) {
    conditionPercent = percent.clamp(1, 100);
    notifyListeners();
  }

  void setQuantity(int value) {
    quantity = listingType == 'AUCTION' ? 1 : (value < 1 ? 1 : value);
    notifyListeners();
  }

  void setColor(String? value) {
    final trimmed = value?.trim();
    color = (trimmed != null && trimmed.isNotEmpty) ? trimmed : null;
    notifyListeners();
  }

  void setCategory(int id, String name) {
    categoryId = id;
    categoryName = name;
    notifyListeners();
  }

  void setBrand(int? id, String? name) {
    brandId = id;
    brandName = name;
    notifyListeners();
  }

  void setLocation(String value) {
    location = value.trim();
    notifyListeners();
  }

  void setShippingNote(String value) {
    shippingNote = value.trim();
    notifyListeners();
  }

  void addImageUrl(String url) {
    if (imageUrls.length + imageFiles.length < 10) {
      imageUrls.add(url);
      notifyListeners();
    }
  }

  void setPrimaryImageUrl(int index) {
    if (index > 0 && index < imageUrls.length) {
      final picked = imageUrls.removeAt(index);
      imageUrls.insert(0, picked);
      notifyListeners();
    }
  }

  void addImageFiles(Iterable<XFile> files) {
    final remaining = [
      8 - imageFiles.length,
      10 - imageUrls.length - imageFiles.length,
    ].reduce((a, b) => a < b ? a : b);
    if (remaining <= 0) return;
    imageFiles.addAll(files.take(remaining));
    notifyListeners();
  }

  void setPrimaryImageFile(int index) {
    if (index > 0 && index < imageFiles.length) {
      final picked = imageFiles.removeAt(index);
      imageFiles.insert(0, picked);
      notifyListeners();
    }
  }

  void removeImageFile(int index) {
    if (index >= 0 && index < imageFiles.length) {
      imageFiles.removeAt(index);
      notifyListeners();
    }
  }

  void removeImageUrl(int index) {
    if (index >= 0 && index < imageUrls.length) {
      imageUrls.removeAt(index);
      notifyListeners();
    }
  }

  void setLabelImageFile(XFile? file) {
    labelImageFile = file;
    if (file != null) {
      labelImageUrl = null;
    }
    notifyListeners();
  }

  void setLabelImageUrl(String? url) {
    final trimmed = url?.trim();
    labelImageUrl = (trimmed != null && trimmed.isNotEmpty) ? trimmed : null;
    if (labelImageUrl != null) {
      labelImageFile = null;
    }
    notifyListeners();
  }

  void clearLabelImage() {
    labelImageFile = null;
    labelImageUrl = null;
    notifyListeners();
  }

  void setVerificationImageFile(XFile? file) {
    verificationImageFile = file;
    if (file != null) {
      verificationImageUrl = null;
    }
    notifyListeners();
  }

  void setVerificationImageUrl(String? url) {
    final trimmed = url?.trim();
    verificationImageUrl =
        (trimmed != null && trimmed.isNotEmpty) ? trimmed : null;
    if (verificationImageUrl != null) {
      verificationImageFile = null;
    }
    notifyListeners();
  }

  void clearVerificationImage() {
    verificationImageFile = null;
    verificationImageUrl = null;
    notifyListeners();
  }

  void setAuthenticityCommitted(bool value) {
    authenticityCommitted = value;
    notifyListeners();
  }

  /// Validates and submits product or auction listing.
  /// Strict Moderation Policy: Newly submitted listings ALWAYS enter PENDING_REVIEW
  /// (never auto-published to public marketplace feeds).
  Future<SellerProductItemModel?> submit({
    required bool submitForReview,
  }) async {
    final composedDescription = _composeEnrichedDescription();

    final resolvedDefectInfo = (editingProductId != null &&
            !submitForReview &&
            defectInfo.trim().length < 5)
        ? (defectInfo.trim().isNotEmpty
            ? defectInfo.trim()
            : 'Không có khuyết điểm đáng kể')
        : defectInfo;

    final validImageUrls = imageUrls
        .map((u) => u.trim())
        .where(
          (u) =>
              u.isNotEmpty &&
              !u.startsWith('assets/') &&
              (u.startsWith('http://') ||
                  u.startsWith('https://') ||
                  u.startsWith('/')),
        )
        .take(8)
        .toList();

    final payload = SellerProductFormPayload(
      title: title,
      description: composedDescription,
      categoryId: categoryId,
      brandId: brandId,
      brandName: brandName?.trim(),
      listingType: listingType,
      price: listingType == 'AUCTION' ? (startingPrice ?? price) : price,
      availableQuantity: listingType == 'AUCTION' ? 1 : quantity,
      condition: condition,
      conditionPercent: conditionPercent,
      color: color?.trim(),
      defectInfo: resolvedDefectInfo,
      imageUrls: validImageUrls,
      imageFiles: imageFiles,
      labelImageUrl: labelImageUrl,
      labelImageFile: labelImageFile,
      verificationImageUrl: verificationImageUrl,
      verificationImageFile: verificationImageFile,
      authenticityCommitted: authenticityCommitted,
      requireVerification: editingProductId == null && submitForReview,
      submitForReview: submitForReview,
      startingPrice: startingPrice,
      minBidIncrement: minBidIncrement,
      reservePrice: reservePrice,
      auctionStartsAt: auctionStartsAt,
      auctionEndsAt: auctionEndsAt,
      launchMode: auctionLaunchMode,
      durationMinutes: auctionDurationMinutes,
    );

    final validationError = payload.validate();
    if (validationError != null) {
      setError(validationError);
      return null;
    }

    isSubmitting = true;
    notifyListeners();

    try {
      SellerProductItemModel result;
      if (editingProductId != null) {
        result = await repository.updateAndResubmitProduct(
          editingProductId!,
          payload,
        );
        currentRejectionReason = null;
      } else {
        result = await repository.createProduct(payload);
      }

      isSubmitting = false;
      setSuccess(result);
      return result;
    } catch (e) {
      String errorMessage;
      if (e is ApiException) {
        if (e.fieldErrors.isNotEmpty) {
          final firstFieldMsg = e.fieldErrors.values
              .expand((messages) => messages)
              .map((msg) => msg.trim())
              .firstWhere((msg) => msg.isNotEmpty, orElse: () => '');
          errorMessage = firstFieldMsg.isNotEmpty ? firstFieldMsg : e.message;
        } else {
          errorMessage = e.message;
        }
      } else {
        errorMessage = 'Lỗi khi gửi bài đăng lên máy chủ: $e';
      }

      isSubmitting = false;
      setError(errorMessage);
      return null;
    }
  }

  String _composeEnrichedDescription() {
    if (editingProductId != null) {
      return description.trim();
    }
    final buffer = StringBuffer(description.trim());
    if (location.isNotEmpty && !description.contains('Khu vực:')) {
      if (buffer.isNotEmpty) buffer.write('\n\n');
      buffer.write('Khu vực: $location');
    }
    if (shippingNote.isNotEmpty && !description.contains('Giao hàng:')) {
      if (buffer.isNotEmpty) buffer.write('\n');
      buffer.write('Giao hàng: $shippingNote');
    }
    return buffer.toString();
  }
}

/// Riverpod provider for SellerProductFormViewModel
final sellerProductFormViewModelProvider =
    ChangeNotifierProvider.autoDispose<SellerProductFormViewModel>((ref) {
      final repo = ref.watch(sellerChannelRepositoryProvider);
      final demoStore = ref.read(retroDemoStoreProvider);
      return SellerProductFormViewModel(
        repository: repo,
        demoStore: demoStore,
      );
    });
