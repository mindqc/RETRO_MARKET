import 'package:image_picker/image_picker.dart';

/// Payload object packaging data for creating (M-SL-03) or updating/resubmitting (M-SL-04) a listing.
/// Enforces BR-PR-01 (Auction quantity locked to 1), BR-PR-03 (Mandatory defect info >= 5 chars, 5 conditions),
/// and NFR-SEC-03 (Max 10 images).
class SellerProductFormPayload {
  final String title;
  final String? description;
  final int categoryId;
  final int? brandId;
  final String? brandName;
  final String listingType; // FIXED_PRICE / AUCTION
  final double price;
  final int availableQuantity;
  final String condition;
  final int? conditionPercent;
  final String? color;
  final String defectInfo;
  final List<String> imageUrls;

  /// Local paths for images selected from the device; uploaded separately as multipart.
  final List<XFile> imageFiles;
  final String? labelImageUrl;
  final XFile? labelImageFile;
  final String? verificationImageUrl;
  final XFile? verificationImageFile;
  final bool authenticityCommitted;
  final bool requireVerification;
  final bool submitForReview;

  // Auction specific
  final double? startingPrice;
  final double? minBidIncrement;
  final double? reservePrice;
  final DateTime? auctionStartsAt;
  final DateTime? auctionEndsAt;
  final String launchMode; // IMMEDIATE / MANUAL
  final int? durationMinutes;

  const SellerProductFormPayload({
    required this.title,
    this.description,
    required this.categoryId,
    this.brandId,
    this.brandName,
    this.listingType = 'FIXED_PRICE',
    required this.price,
    this.availableQuantity = 1,
    required this.condition,
    this.conditionPercent,
    this.color,
    required this.defectInfo,
    this.imageUrls = const [],
    this.imageFiles = const [],
    this.labelImageUrl,
    this.labelImageFile,
    this.verificationImageUrl,
    this.verificationImageFile,
    this.authenticityCommitted = false,
    this.requireVerification = false,
    this.submitForReview = true,
    this.startingPrice,
    this.minBidIncrement,
    this.reservePrice,
    this.auctionStartsAt,
    this.auctionEndsAt,
    this.launchMode = 'IMMEDIATE',
    this.durationMinutes,
  });

  bool get hasLabelImage =>
      labelImageFile != null ||
      (labelImageUrl != null && labelImageUrl!.trim().isNotEmpty);

  bool get hasVerificationImage =>
      verificationImageFile != null ||
      (verificationImageUrl != null && verificationImageUrl!.trim().isNotEmpty);

  bool get hasMultipartFiles =>
      imageFiles.isNotEmpty ||
      labelImageFile != null ||
      verificationImageFile != null;

  /// Client-side validation ensuring strict adherence to Retro Market business rules.
  String? validate() {
    if (title.trim().length < 5) {
      return 'Tiêu đề sản phẩm phải có ít nhất 5 ký tự.';
    }
    if (categoryId <= 0) {
      return 'Vui lòng chọn danh mục cho sản phẩm.';
    }
    final trimmedBrandName = brandName?.trim() ?? '';
    final hasBrand =
        (brandId != null && brandId! > 0) || trimmedBrandName.length >= 2;
    if (!hasBrand) {
      return 'Vui lòng chọn thương hiệu có sẵn hoặc nhập tên thương hiệu (ít nhất 2 ký tự).';
    }
    if (price <= 0) {
      return 'Giá bán sản phẩm phải lớn hơn 0 VNĐ.';
    }

    const validConditions = [
      'NEW_WITH_TAGS',
      'LIKE_NEW',
      'GOOD',
      'FAIR',
      'VINTAGE_WORN',
    ];
    if (!validConditions.contains(condition.toUpperCase())) {
      return 'Tình trạng sản phẩm không hợp lệ (hỗ trợ 5 mức độ mới).';
    }
    if (conditionPercent != null &&
        (conditionPercent! < 1 || conditionPercent! > 100)) {
      return 'Phần trăm độ mới phải nằm trong khoảng từ 1% đến 100%.';
    }
    if (listingType.toUpperCase() != 'AUCTION' && availableQuantity < 1) {
      return 'Số lượng sản phẩm phải lớn hơn hoặc bằng 1.';
    }

    // BR-PR-03: Mandatory defect info with minimum 5 non-whitespace characters
    if (defectInfo.trim().length < 5) {
      return 'Mô tả khuyết điểm là bắt buộc và phải có ít nhất 5 ký tự.';
    }

    if (imageUrls.length > 10) {
      return 'Tối đa chỉ được lưu 10 ảnh URL cho sản phẩm.';
    }
    if (imageFiles.length > 8) {
      return 'Mỗi lần tải lên tối đa 8 ảnh từ thiết bị.';
    }
    if (imageUrls.length + imageFiles.length > 10) {
      return 'Tổng số ảnh cho sản phẩm không được vượt quá 10.';
    }

    if (requireVerification) {
      if (!hasLabelImage) {
        return 'Vui lòng tải lên ảnh tem, mác hoặc chi tiết nhận diện sản phẩm.';
      }
      if (!hasVerificationImage) {
        return 'Vui lòng tải lên ảnh định danh sản phẩm đặt cạnh giấy viết tay tên shop và ngày đăng.';
      }
      if (!authenticityCommitted) {
        return 'Vui lòng tích cam kết hàng thật trước khi đăng bán sản phẩm.';
      }
    }

    // BR-PR-01: Auction constraints
    if (listingType.toUpperCase() == 'AUCTION') {
      if (availableQuantity != 1) {
        return 'Sản phẩm đấu giá bắt buộc phải có số lượng bằng 1.';
      }
      if (startingPrice == null || startingPrice! <= 0) {
        return 'Vui lòng nhập giá khởi điểm hợp lệ cho phiên đấu giá.';
      }
      if (minBidIncrement == null || minBidIncrement! <= 0) {
        return 'Vui lòng nhập bước giá tối thiểu cho phiên đấu giá.';
      }
      if (reservePrice != null && reservePrice! < startingPrice!) {
        return 'Giá bảo lưu không được nhỏ hơn giá khởi điểm.';
      }
      if (auctionStartsAt != null &&
          auctionEndsAt != null &&
          !auctionEndsAt!.isAfter(auctionStartsAt!)) {
        return 'Thời gian kết thúc phiên phải sau thời gian bắt đầu.';
      }
    }

    return null; // Valid
  }

  Map<String, dynamic> toMap() {
    final normalizedType = listingType.toUpperCase();
    final resolvedQty = normalizedType == 'AUCTION' ? 1 : availableQuantity;
    final map = <String, dynamic>{
      'title': title.trim(),
      'category_id': categoryId,
      'listing_type': normalizedType,
      'status': submitForReview ? 'PENDING_REVIEW' : 'DRAFT',
      'save_as_draft': !submitForReview,
      'price': price,
      'total_quantity': resolvedQty,
      'available_quantity': resolvedQty,
      'stock_quantity': resolvedQty,
      'quantity': resolvedQty,
      'stock': resolvedQty,
      'condition': condition.toUpperCase(),
      'defect_info': defectInfo.trim(),
      'submit_for_review': submitForReview,
      'authenticity_committed': authenticityCommitted,
    };

    if (conditionPercent != null) {
      map['condition_percent'] = conditionPercent;
    }
    if (color != null && color!.trim().isNotEmpty) {
      map['color'] = color!.trim();
    }

    if (description != null && description!.trim().isNotEmpty) {
      map['description'] = description!.trim();
    }
    if (brandId != null && brandId! > 0) {
      map['brand_id'] = brandId;
    } else if (brandName != null && brandName!.trim().isNotEmpty) {
      map['brand_name'] = brandName!.trim();
    }
    if (imageUrls.isNotEmpty) {
      map['image_urls'] = imageUrls;
    }
    if (labelImageUrl != null && labelImageUrl!.trim().isNotEmpty) {
      map['label_image_url'] = labelImageUrl!.trim();
    }
    if (verificationImageUrl != null &&
        verificationImageUrl!.trim().isNotEmpty) {
      map['verification_image_url'] = verificationImageUrl!.trim();
    }

    if (normalizedType == 'AUCTION') {
      if (startingPrice != null) {
        map['starting_price'] = startingPrice;
      }
      if (minBidIncrement != null) {
        map['min_bid_increment'] = minBidIncrement;
      }
      if (reservePrice != null) {
        map['reserve_price'] = reservePrice;
      }
      if (auctionStartsAt != null) {
        map['auction_starts_at'] = auctionStartsAt!.toIso8601String();
      }
      if (auctionEndsAt != null) {
        map['auction_ends_at'] = auctionEndsAt!.toIso8601String();
      }
      final normalizedLaunchMode =
          launchMode.trim().toUpperCase() == 'MANUAL' ? 'MANUAL' : 'IMMEDIATE';
      map['launch_mode'] = normalizedLaunchMode;

      int resolvedDurationMinutes =
          (durationMinutes != null && durationMinutes! > 0)
              ? durationMinutes!
              : 0;
      if (resolvedDurationMinutes <= 0 &&
          auctionStartsAt != null &&
          auctionEndsAt != null) {
        final computed = auctionEndsAt!.difference(auctionStartsAt!).inMinutes;
        if (computed > 0) {
          resolvedDurationMinutes = computed;
        }
      }
      if (resolvedDurationMinutes <= 0) {
        resolvedDurationMinutes = 15;
      }
      map['duration_minutes'] = resolvedDurationMinutes;
      map['auction_duration_minutes'] = resolvedDurationMinutes;
    }

    return map;
  }
}
