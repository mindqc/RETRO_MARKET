import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:dio/dio.dart';

import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_envelope.dart';
import '../../../core/network/dio_client.dart';
import '../models/seller_dashboard_model.dart';
import '../models/seller_product_form_payload.dart';
import '../models/seller_product_item_model.dart';
import '../models/seller_wallet_overview_model.dart';

/// Unified Repository for Seller Channel operations (M-SL-01, M-SL-02, M-SL-03, M-SL-04, M-SL-08).
class SellerChannelRepository {
  final DioClient dioClient;

  SellerChannelRepository({required this.dioClient});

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
      final filename = file.name.trim().isNotEmpty
          ? file.name.trim()
          : 'product_image_${i + 1}.jpg';
      formData.files.add(
        MapEntry(
          'images[]',
          MultipartFile.fromBytes(
            await file.readAsBytes(),
            filename: filename,
          ),
        ),
      );
    }

    if (payload.labelImageFile != null) {
      final labelFile = payload.labelImageFile!;
      formData.files.add(
        MapEntry(
          'label_image',
          MultipartFile.fromBytes(
            await labelFile.readAsBytes(),
            filename: labelFile.name.trim().isNotEmpty
                ? labelFile.name.trim()
                : 'label_image.jpg',
          ),
        ),
      );
    }

    if (payload.verificationImageFile != null) {
      final verifyFile = payload.verificationImageFile!;
      formData.files.add(
        MapEntry(
          'verification_image',
          MultipartFile.fromBytes(
            await verifyFile.readAsBytes(),
            filename: verifyFile.name.trim().isNotEmpty
                ? verifyFile.name.trim()
                : 'verification_image.jpg',
          ),
        ),
      );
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
}

/// Riverpod provider for SellerChannelRepository
final sellerChannelRepositoryProvider = Provider<SellerChannelRepository>((
  ref,
) {
  final dioClient = ref.watch(dioClientProvider);
  return SellerChannelRepository(dioClient: dioClient);
});
