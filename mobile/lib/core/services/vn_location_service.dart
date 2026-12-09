import 'dart:convert';

import 'package:flutter/services.dart';

/// Tỉnh / Thành phố Việt Nam (34 đơn vị hành chính cấp tỉnh).
class VnProvince {
  final String id;
  final String name;
  final String searchKey;

  const VnProvince({
    required this.id,
    required this.name,
    required this.searchKey,
  });

  factory VnProvince.fromJson(Map<String, dynamic> json) {
    final id = (json['id'] ?? '').toString().trim();
    final name = (json['name'] ?? '').toString().trim();
    return VnProvince(
      id: id,
      name: name,
      searchKey: VnLocationService.normalizeVietnamese(name),
    );
  }
}

/// Phường / Xã / Đặc khu Việt Nam (3.321 đơn vị hành chính cấp xã).
class VnWard {
  final String id;
  final String name;
  final String provinceId;
  final String provinceName;
  final String searchKey;

  const VnWard({
    required this.id,
    required this.name,
    required this.provinceId,
    required this.provinceName,
    required this.searchKey,
  });

  factory VnWard.fromJson(Map<String, dynamic> json) {
    final id = (json['id'] ?? '').toString().trim();
    final name = (json['name'] ?? '').toString().trim();
    final provinceId = (json['province_id'] ?? '').toString().trim();
    final provinceName = (json['province_name'] ?? '').toString().trim();
    return VnWard(
      id: id,
      name: name,
      provinceId: provinceId,
      provinceName: provinceName,
      searchKey: VnLocationService.normalizeVietnamese(name),
    );
  }
}

/// Service đọc và cache 1 lần duy nhất danh sách 34 Tỉnh/Thành phố và 3.321 Phường/Xã
/// từ `assets/locations/provinces.json` và `assets/locations/wards.json`.
class VnLocationService {
  VnLocationService._();

  static final VnLocationService instance = VnLocationService._();

  static const String _provincesAssetPath = 'assets/locations/provinces.json';
  static const String _wardsAssetPath = 'assets/locations/wards.json';

  static final RegExp _combiningMarksRegex = RegExp(r'[\u0300-\u036f]');
  static final RegExp _multiSpaceRegex = RegExp(r'\s+');

  static const Map<String, String> _diacriticMap = {
    'à': 'a', 'á': 'a', 'ả': 'a', 'ã': 'a', 'ạ': 'a',
    'ă': 'a', 'ằ': 'a', 'ắ': 'a', 'ẳ': 'a', 'ẵ': 'a', 'ặ': 'a',
    'â': 'a', 'ầ': 'a', 'ấ': 'a', 'ẩ': 'a', 'ẫ': 'a', 'ậ': 'a',
    'è': 'e', 'é': 'e', 'ẻ': 'e', 'ẽ': 'e', 'ẹ': 'e',
    'ê': 'e', 'ề': 'e', 'ế': 'e', 'ể': 'e', 'ễ': 'e', 'ệ': 'e',
    'ì': 'i', 'í': 'i', 'ỉ': 'i', 'ĩ': 'i', 'ị': 'i',
    'ò': 'o', 'ó': 'o', 'ỏ': 'o', 'õ': 'o', 'ọ': 'o',
    'ô': 'o', 'ồ': 'o', 'ố': 'o', 'ổ': 'o', 'ỗ': 'o', 'ộ': 'o',
    'ơ': 'o', 'ờ': 'o', 'ớ': 'o', 'ở': 'o', 'ỡ': 'o', 'ợ': 'o',
    'ù': 'u', 'ú': 'u', 'ủ': 'u', 'ũ': 'u', 'ụ': 'u',
    'ư': 'u', 'ừ': 'u', 'ứ': 'u', 'ử': 'u', 'ữ': 'u', 'ự': 'u',
    'ỳ': 'y', 'ý': 'y', 'ỷ': 'y', 'ỹ': 'y', 'ỵ': 'y',
    'đ': 'd',
  };

  bool _isLoaded = false;
  Future<void>? _loadingFuture;

  List<VnProvince> _provinces = const [];
  Map<String, List<VnWard>> _wardsByProvinceId = const {};

  bool get isLoaded => _isLoaded;

  List<VnProvince> get provinces => _provinces;

  /// Chuẩn hóa chuỗi tiếng Việt để tìm kiếm không phân biệt hoa/thường và có/không dấu.
  static String normalizeVietnamese(String input) {
    if (input.isEmpty) return '';
    final lower = input.toLowerCase().replaceAll(_combiningMarksRegex, '');
    final buffer = StringBuffer();
    for (var i = 0; i < lower.length; i++) {
      final ch = lower[i];
      buffer.write(_diacriticMap[ch] ?? ch);
    }
    return buffer.toString().trim().replaceAll(_multiSpaceRegex, ' ');
  }

  /// Kiểm tra một [searchKey] (đã chuẩn hóa) có khớp với truy vấn [normalizedQuery] hay không.
  static bool matchesNormalizedQuery(String searchKey, String normalizedQuery) {
    if (normalizedQuery.isEmpty) return true;
    if (searchKey.contains(normalizedQuery)) return true;
    final tokens = normalizedQuery.split(' ');
    if (tokens.length <= 1) return false;
    return tokens.every((token) => token.isEmpty || searchKey.contains(token));
  }

  /// Đọc và cache 2 file JSON đúng 1 lần duy nhất (chống gọi trùng khi nhiều màn hình cùng gọi).
  Future<void> ensureLoaded() {
    if (_isLoaded) return Future.value();
    if (_loadingFuture != null) return _loadingFuture!;

    final future = _loadAssets();
    _loadingFuture = future;
    return future;
  }

  Future<void> _loadAssets() async {
    try {
      final results = await Future.wait<String>([
        rootBundle.loadString(_provincesAssetPath),
        rootBundle.loadString(_wardsAssetPath),
      ]);

      final provincesRaw = jsonDecode(results[0]) as List<dynamic>;
      final wardsRaw = jsonDecode(results[1]) as List<dynamic>;

      final parsedProvinces = provincesRaw
          .whereType<Map<String, dynamic>>()
          .map(VnProvince.fromJson)
          .where((p) => p.id.isNotEmpty && p.name.isNotEmpty)
          .toList(growable: false);

      final groupedWards = <String, List<VnWard>>{};
      for (final raw in wardsRaw) {
        if (raw is! Map<String, dynamic>) continue;
        final ward = VnWard.fromJson(raw);
        if (ward.id.isEmpty || ward.name.isEmpty || ward.provinceId.isEmpty) {
          continue;
        }
        groupedWards.putIfAbsent(ward.provinceId, () => <VnWard>[]).add(ward);
      }

      _provinces = List<VnProvince>.unmodifiable(parsedProvinces);
      _wardsByProvinceId = Map<String, List<VnWard>>.unmodifiable(
        groupedWards.map(
          (key, value) => MapEntry(key, List<VnWard>.unmodifiable(value)),
        ),
      );
      _isLoaded = true;
    } catch (_) {
      _loadingFuture = null;
      rethrow;
    }
  }

  /// Trả về danh sách Phường/Xã theo [provinceId].
  List<VnWard> wardsForProvince(String? provinceId) {
    if (provinceId == null || provinceId.isEmpty) return const [];
    return _wardsByProvinceId[provinceId] ?? const [];
  }

  /// Tìm kiếm danh sách Tỉnh/Thành phố theo từ khóa (có dấu hoặc không dấu).
  List<VnProvince> searchProvinces(String query) {
    final normalized = normalizeVietnamese(query);
    if (normalized.isEmpty) return _provinces;
    return _provinces
        .where((p) => matchesNormalizedQuery(p.searchKey, normalized))
        .toList(growable: false);
  }

  /// Tìm kiếm danh sách Phường/Xã thuộc [provinceId] theo từ khóa (có dấu hoặc không dấu).
  List<VnWard> searchWards(String provinceId, String query) {
    final wards = wardsForProvince(provinceId);
    final normalized = normalizeVietnamese(query);
    if (normalized.isEmpty) return wards;
    return wards
        .where((w) => matchesNormalizedQuery(w.searchKey, normalized))
        .toList(growable: false);
  }

  /// Tìm tỉnh theo tên đã lưu trước đó (hỗ trợ cả tên cũ như "TP. Hồ Chí Minh", "Hà Nội"...).
  VnProvince? findProvinceByName(String? name) {
    if (name == null || name.trim().isEmpty || _provinces.isEmpty) return null;
    final normalized = _stripProvincePrefix(normalizeVietnamese(name));
    if (normalized.isEmpty) return null;

    for (final province in _provinces) {
      if (province.searchKey == normalizeVietnamese(name)) {
        return province;
      }
    }
    for (final province in _provinces) {
      final candidate = _stripProvincePrefix(province.searchKey);
      if (candidate == normalized ||
          candidate.contains(normalized) ||
          normalized.contains(candidate)) {
        return province;
      }
    }
    return null;
  }

  /// Tìm phường/xã theo tên trong một tỉnh.
  VnWard? findWardByName(String provinceId, String? name) {
    if (name == null || name.trim().isEmpty) return null;
    final wards = wardsForProvince(provinceId);
    if (wards.isEmpty) return null;

    final normalized = normalizeVietnamese(name);
    for (final ward in wards) {
      if (ward.searchKey == normalized) {
        return ward;
      }
    }
    return null;
  }

  static String _stripProvincePrefix(String normalized) {
    var result = normalized;
    for (final prefix in const ['thanh pho ', 'tp. ', 'tp.', 'tp ', 'tinh ']) {
      if (result.startsWith(prefix)) {
        result = result.substring(prefix.length).trim();
      }
    }
    return result;
  }
}
