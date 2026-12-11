import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/constants/api_endpoints.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/network/api_envelope.dart';
import '../../../core/network/dio_client.dart';
import '../../../core/utils/safe_json_parser.dart';
import '../models/seller_bank_account_model.dart';
import '../models/seller_dashboard_model.dart';
import '../models/seller_product_form_payload.dart';
import '../models/seller_product_item_model.dart';
import '../models/seller_wallet_overview_model.dart';
import '../models/seller_wallet_stats_model.dart';
import '../models/wallet_transaction_model.dart';

/// Unified Repository for Seller Channel operations (M-SL-01, M-SL-02, M-SL-03, M-SL-04, M-SL-08).
class SellerChannelRepository {
  static const int _maxSingleImageBytes = 5 * 1024 * 1024; // 5MB

  final DioClient dioClient;

  SellerChannelRepository({required this.dioClient});

  ({String extension, DioMediaType contentType}) _detectImageType(
    Uint8List bytes,
    XFile file,
  ) {
    // Detect by magic bytes first (reliable on Flutter Web where XFile.name may lack extension)
    if (bytes.length >= 8 &&
        bytes[0] == 0x89 &&
        bytes[1] == 0x50 &&
        bytes[2] == 0x4E &&
        bytes[3] == 0x47) {
      return (extension: 'png', contentType: DioMediaType('image', 'png'));
    }
    if (bytes.length >= 12 &&
        bytes[0] == 0x52 &&
        bytes[1] == 0x49 &&
        bytes[2] == 0x46 &&
        bytes[3] == 0x46 &&
        bytes[8] == 0x57 &&
        bytes[9] == 0x45 &&
        bytes[10] == 0x42 &&
        bytes[11] == 0x50) {
      return (extension: 'webp', contentType: DioMediaType('image', 'webp'));
    }
    if (bytes.length >= 3 &&
        bytes[0] == 0xFF &&
        bytes[1] == 0xD8 &&
        bytes[2] == 0xFF) {
      return (extension: 'jpg', contentType: DioMediaType('image', 'jpeg'));
    }

    final lowerMime = (file.mimeType ?? '').toLowerCase();
    final lowerName = file.name.toLowerCase();
    if (lowerMime.contains('png') || lowerName.endsWith('.png')) {
      return (extension: 'png', contentType: DioMediaType('image', 'png'));
    }
    if (lowerMime.contains('webp') || lowerName.endsWith('.webp')) {
      return (extension: 'webp', contentType: DioMediaType('image', 'webp'));
    }
    return (extension: 'jpg', contentType: DioMediaType('image', 'jpeg'));
  }

  String _sanitizeImageFilename(
    String rawName,
    String fallbackBaseName,
    String extension,
  ) {
    final trimmed = rawName.trim();
    if (trimmed.isEmpty) {
      return '$fallbackBaseName.$extension';
    }
    final dotIndex = trimmed.lastIndexOf('.');
    final base = (dotIndex > 0 ? trimmed.substring(0, dotIndex) : trimmed)
        .replaceAll(RegExp(r'[^a-zA-Z0-9_-]'), '_');
    final safeBase = base.isEmpty ? fallbackBaseName : base;
    return '$safeBase.$extension';
  }

  Future<MultipartFile> _buildWebSafeImagePart(
    XFile file,
    String fallbackBaseName,
    String humanLabel,
  ) async {
    final bytes = await file.readAsBytes();
    if (bytes.isEmpty) {
      throw ApiException.fromResponse(
        statusCode: 422,
        data: {
          'error_code': 'EMPTY_IMAGE',
          'message':
              '$humanLabel không hợp lệ hoặc bị trống. Vui lòng chọn lại ảnh khác.',
        },
      );
    }
    if (bytes.length > _maxSingleImageBytes) {
      final sizeMb = (bytes.length / (1024 * 1024)).toStringAsFixed(1);
      throw ApiException.fromResponse(
        statusCode: 422,
        data: {
          'error_code': 'IMAGE_TOO_LARGE',
          'message':
              '$humanLabel có dung lượng ${sizeMb}MB vượt quá giới hạn 5MB. Vui lòng chọn ảnh nhẹ hơn.',
        },
      );
    }

    final detected = _detectImageType(bytes, file);
    final filename = _sanitizeImageFilename(
      file.name,
      fallbackBaseName,
      detected.extension,
    );

    // Always use MultipartFile.fromBytes so uploads work identically on Flutter Web & Mobile
    return MultipartFile.fromBytes(
      bytes,
      filename: filename,
      contentType: detected.contentType,
    );
  }

  Future<FormData> _buildProductFormData(
    SellerProductFormPayload payload,
  ) async {
    final rawFields = payload.toMap();
    final formData = FormData();

    rawFields.forEach((key, value) {
      if (value == null) return;
      if (value is bool) {
        formData.fields.add(MapEntry(key, value ? '1' : '0'));
      } else if (value is List) {
        for (final item in value) {
          if (item != null) {
            formData.fields.add(MapEntry('$key[]', item.toString()));
          }
        }
      } else {
        formData.fields.add(MapEntry(key, value.toString()));
      }
    });

    for (var i = 0; i < payload.imageFiles.length; i++) {
      final file = payload.imageFiles[i];
      final part = await _buildWebSafeImagePart(
        file,
        'product_image_${i + 1}',
        'Ảnh sản phẩm #${i + 1}',
      );
      formData.files.add(MapEntry('images[]', part));
    }

    if (payload.labelImageFile != null) {
      final part = await _buildWebSafeImagePart(
        payload.labelImageFile!,
        'label_image',
        'Ảnh tem/mác sản phẩm',
      );
      formData.files.add(MapEntry('label_image', part));
    }

    if (payload.verificationImageFile != null) {
      final part = await _buildWebSafeImagePart(
        payload.verificationImageFile!,
        'verification_image',
        'Ảnh định danh sản phẩm',
      );
      formData.files.add(MapEntry('verification_image', part));
    }

    return formData;
  }

  /// Fetches seller metrics and action item counters (M-SL-01)
  /// GET /api/v1/seller/dashboard
  Future<SellerDashboardModel> fetchDashboard() async {
    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.sellerDashboard,
    );
    final data = response.data?['data'] as Map<String, dynamic>? ?? {};
    return SellerDashboardModel.fromJson(data);
  }

  /// Lists seller products filtered by status with pagination (M-SL-02)
  /// GET /api/v1/seller/products
  Future<PaginatedResponse<SellerProductItemModel>> fetchSellerProducts({
    String? status,
    int page = 1,
    int perPage = 12,
  }) async {
    final queryParams = <String, dynamic>{'page': page, 'per_page': perPage};
    if (status != null && status.toUpperCase() != 'ALL') {
      queryParams['status'] = status.toUpperCase();
    }

    return dioClient.getPaginated<SellerProductItemModel>(
      ApiEndpoints.sellerProducts,
      queryParameters: queryParams,
      fromJsonItem: (item) => SellerProductItemModel.fromJson(
        item is Map<String, dynamic>
            ? item
            : Map<String, dynamic>.from(item as Map),
      ),
    );
  }

  /// Fetches seller auction products (listing_type == 'AUCTION') across all statuses
  /// (SCHEDULED, LIVE, PENDING_REVIEW, ENDED / SOLD) by reusing GET /api/v1/seller/products.
  Future<List<SellerProductItemModel>> fetchSellerAuctionProducts({
    int perPage = 50,
  }) async {
    final byId = <int, SellerProductItemModel>{};

    final allPage = await fetchSellerProducts(
      status: 'ALL',
      page: 1,
      perPage: perPage,
    );
    for (final item in allPage.items) {
      if (item.isAuction) {
        byId[item.id] = item;
      }
    }

    // If seller has more products than a single page, also pull dedicated AUCTION & PENDING_REVIEW slices.
    if (allPage.meta.hasMorePages) {
      final extraPages = await Future.wait<PaginatedResponse<SellerProductItemModel>>([
        fetchSellerProducts(status: 'AUCTION', page: 1, perPage: perPage),
        fetchSellerProducts(status: 'PENDING_REVIEW', page: 1, perPage: perPage),
      ]);
      for (final pageRes in extraPages) {
        for (final item in pageRes.items) {
          if (item.isAuction) {
            byId[item.id] = item;
          }
        }
      }
    }

    return byId.values.toList();
  }

  /// Creates a new product listing (M-SL-03)
  /// POST /api/v1/seller/products
  Future<SellerProductItemModel> createProduct(
    SellerProductFormPayload payload,
  ) async {
    final response = payload.hasMultipartFiles
        ? await dioClient.postMultipart<Map<String, dynamic>>(
            ApiEndpoints.sellerProducts,
            formData: await _buildProductFormData(payload),
          )
        : await dioClient.post<Map<String, dynamic>>(
            ApiEndpoints.sellerProducts,
            data: payload.toMap(),
          );
    final data = response.data?['data'] as Map<String, dynamic>? ?? {};
    return SellerProductItemModel.fromJson(data);
  }

  /// Fetches seller product details for editing or inspecting (P9-01 / Option 2)
  /// GET /api/v1/products/{id}
  Future<SellerProductItemModel> fetchProductDetail(int productId) async {
    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.productDetail(productId),
    );
    final data = response.data?['data'] as Map<String, dynamic>? ?? {};
    final productMap = data['product'] is Map<String, dynamic>
        ? data['product'] as Map<String, dynamic>
        : data;
    return SellerProductItemModel.fromJson(productMap);
  }

  /// Updates or resubmits a product listing (M-SL-04 / DEC-05)
  /// PUT /api/v1/products/{id} (or multipart via /api/v1/seller/products/{id})
  Future<SellerProductItemModel> updateAndResubmitProduct(
    int productId,
    SellerProductFormPayload payload,
  ) async {
    final response = payload.hasMultipartFiles
        ? await dioClient.putMultipart<Map<String, dynamic>>(
            ApiEndpoints.sellerProductDetail(productId),
            formData: await _buildProductFormData(payload),
          )
        : await dioClient.put<Map<String, dynamic>>(
            ApiEndpoints.productDetail(productId),
            data: payload.toMap(),
          );
    final rawData = response.data?['data'] as Map<String, dynamic>? ?? {};
    final data = rawData['product'] is Map<String, dynamic>
        ? rawData['product'] as Map<String, dynamic>
        : rawData;
    return SellerProductItemModel.fromJson(data);
  }

  /// Changes listing visibility or status (APPROVED <-> HIDDEN, ARCHIVED, DRAFT)
  /// PATCH /api/v1/seller/products/{id}/status
  Future<Map<String, dynamic>> updateProductStatus(
    int productId,
    String status,
  ) async {
    final response = await dioClient.patch<Map<String, dynamic>>(
      ApiEndpoints.sellerProductStatus(productId),
      data: {'status': status.toUpperCase()},
    );
    return response.data?['data'] as Map<String, dynamic>? ?? {};
  }

  /// Quick-updates seller product visibility (APPROVED <-> HIDDEN), price, or stock quantity
  /// PATCH /api/v1/seller/products/{id}/status
  Future<SellerProductItemModel> quickUpdateProduct(
    int productId, {
    String? status,
    double? price,
    int? availableQuantity,
  }) async {
    final response = await dioClient.patch<Map<String, dynamic>>(
      ApiEndpoints.sellerProductStatus(productId),
      data: {
        if (status != null && status.trim().isNotEmpty)
          'status': status.trim().toUpperCase(),
        if (price != null) 'price': price,
        if (availableQuantity != null) 'available_quantity': availableQuantity,
      },
    );
    final rawData = response.data?['data'] as Map<String, dynamic>? ?? {};
    final data = rawData['product'] is Map<String, dynamic>
        ? rawData['product'] as Map<String, dynamic>
        : rawData;
    return SellerProductItemModel.fromJson(data);
  }

  /// Relists an expired or cancelled auction product (M-SL-02 / DEC-02)
  /// POST /api/v1/seller/products/{id}/relist
  Future<Map<String, dynamic>> relistAuctionProduct(
    int productId,
    Map<String, dynamic> scheduleData,
  ) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      ApiEndpoints.sellerRelist(productId),
      data: scheduleData,
    );
    return response.data?['data'] as Map<String, dynamic>? ?? {};
  }

  /// Manually starts an approved SCHEDULED auction by its seller.
  /// POST /api/v1/seller/products/{id}/start-auction
  Future<Map<String, dynamic>> startSellerAuction(int productId) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      '${ApiEndpoints.sellerProducts}/$productId/start-auction',
    );
    final rawData = response.data?['data'];
    if (rawData is Map<String, dynamic>) {
      return rawData;
    }
    if (rawData is Map) {
      return Map<String, dynamic>.from(rawData);
    }
    return <String, dynamic>{};
  }

  /// Fetches seller wallet balance, escrow held funds, and append-only ledger (M-SL-08)
  /// GET /api/v1/seller/wallet
  Future<SellerWalletOverviewModel> fetchWalletLedger({
    int page = 1,
    int perPage = 15,
  }) async {
    final response = await dioClient.get<Map<String, dynamic>>(
      ApiEndpoints.sellerWallet,
      queryParameters: {'page': page, 'per_page': perPage},
    );
    final data = response.data?['data'] as Map<String, dynamic>? ?? {};
    return SellerWalletOverviewModel.fromJson(data);
  }

  String get _sellerBankAccountsEndpoint =>
      ApiEndpoints.sellerWallet.replaceFirst('/wallet', '/bank-accounts');

  /// Fetches linked bank accounts for the authenticated seller
  /// GET /api/v1/seller/bank-accounts
  Future<List<SellerBankAccountModel>> fetchBankAccounts() async {
    final response = await dioClient.get<Map<String, dynamic>>(
      _sellerBankAccountsEndpoint,
    );
    final rawData = response.data?['data'];
    final List<SellerBankAccountModel> items = [];
    if (rawData is List) {
      for (final item in rawData) {
        if (item is Map<String, dynamic>) {
          items.add(SellerBankAccountModel.fromJson(item));
        } else if (item is Map) {
          items.add(
            SellerBankAccountModel.fromJson(Map<String, dynamic>.from(item)),
          );
        }
      }
    }
    return items;
  }

  /// Links a new bank account for the authenticated seller
  /// POST /api/v1/seller/bank-accounts
  Future<SellerBankAccountModel> createBankAccount({
    required String bankCode,
    required String bankName,
    required String accountNumber,
    required String accountHolder,
    bool? isDefault,
  }) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      _sellerBankAccountsEndpoint,
      data: {
        'bank_code': bankCode.trim().toUpperCase(),
        'bank_name': bankName.trim(),
        'account_number': accountNumber.replaceAll(RegExp(r'\s+'), ''),
        'account_holder': accountHolder.trim().toUpperCase(),
        if (isDefault != null) 'is_default': isDefault,
      },
    );
    final rawData = response.data?['data'];
    final map = rawData is Map<String, dynamic>
        ? rawData
        : rawData is Map
            ? Map<String, dynamic>.from(rawData)
            : <String, dynamic>{};
    return SellerBankAccountModel.fromJson(map);
  }

  /// Deletes a linked bank account owned by the authenticated seller
  /// DELETE /api/v1/seller/bank-accounts/{id}
  Future<void> deleteBankAccount(int id) async {
    await dioClient.delete<Map<String, dynamic>>(
      '$_sellerBankAccountsEndpoint/$id',
    );
  }

  /// Requests a simulated withdrawal to a linked bank account
  /// POST /api/v1/seller/wallet/withdraw
  Future<({double availableBalance, WalletTransactionModel? transaction})>
      withdrawFunds({
    required int bankAccountId,
    required double amount,
  }) async {
    final response = await dioClient.post<Map<String, dynamic>>(
      '${ApiEndpoints.sellerWallet}/withdraw',
      data: {
        'bank_account_id': bankAccountId,
        'amount': amount,
      },
    );
    final rawData = response.data?['data'];
    final data = rawData is Map<String, dynamic>
        ? rawData
        : rawData is Map
            ? Map<String, dynamic>.from(rawData)
            : <String, dynamic>{};

    final newBalance = SafeJsonParser.toDouble(
      data['available_balance'] ?? data['wallet_balance'],
    );
    WalletTransactionModel? tx;
    final rawTx = data['transaction'];
    if (rawTx is Map<String, dynamic>) {
      tx = WalletTransactionModel.fromJson(rawTx);
    } else if (rawTx is Map) {
      tx = WalletTransactionModel.fromJson(Map<String, dynamic>.from(rawTx));
    }

    return (availableBalance: newBalance, transaction: tx);
  }

  /// Fetches seller revenue & withdrawal stats by period (month | quarter | year)
  /// GET /api/v1/seller/wallet/stats?period=...
  Future<SellerWalletStatsModel> fetchWalletStats({
    String period = 'month',
  }) async {
    final response = await dioClient.get<Map<String, dynamic>>(
      '${ApiEndpoints.sellerWallet}/stats',
      queryParameters: {'period': period},
    );
    final rawData = response.data?['data'];
    final data = rawData is Map<String, dynamic>
        ? rawData
        : rawData is Map
            ? Map<String, dynamic>.from(rawData)
            : <String, dynamic>{};
    return SellerWalletStatsModel.fromJson(data);
  }
}

/// Riverpod provider for SellerChannelRepository
final sellerChannelRepositoryProvider = Provider<SellerChannelRepository>((
  ref,
) {
  final dioClient = ref.watch(dioClientProvider);
  return SellerChannelRepository(dioClient: dioClient);
});
