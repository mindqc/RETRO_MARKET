import '../../../core/utils/safe_json_parser.dart';

/// User Shipping Address model for address book and order checkout (M-PF-03, M-PF-04)
class UserAddressModel {
  final int id;
  final String recipientName;
  final String recipientPhone;
  final String provinceCity;
  final String districtWard;
  final String streetAddress;
  final String? serverFullAddress;
  final bool isDefault;
  final DateTime? createdAt;
  final DateTime? updatedAt;

  const UserAddressModel({
    required this.id,
    required this.recipientName,
    required this.recipientPhone,
    required this.provinceCity,
    required this.districtWard,
    required this.streetAddress,
    this.serverFullAddress,
    this.isDefault = false,
    this.createdAt,
    this.updatedAt,
  });

  /// Formatted full delivery address without duplicating repeated ward/district/city segments.
  String get fullAddress {
    final rawServer = serverFullAddress?.trim();
    if (rawServer != null && rawServer.isNotEmpty) {
      return deduplicateAddressSegments([rawServer]);
    }
    return deduplicateAddressSegments([
      streetAddress,
      districtWard,
      provinceCity,
    ]);
  }

  static String deduplicateAddressSegments(List<String?> rawFields) {
    final kept = <String>[];
    final seen = <String>{};

    for (final field in rawFields) {
      if (field == null || field.trim().isEmpty) continue;
      final parts = field.split(',');
      for (final rawPart in parts) {
        final clean = rawPart.trim().replaceAll(RegExp(r'^[,\s]+|[,\s]+$'), '');
        if (clean.isEmpty) continue;
        final normalized = _normalizeSegment(clean);
        if (normalized.isEmpty || seen.contains(normalized)) continue;
        seen.add(normalized);
        kept.add(clean);
      }
    }

    return kept.join(', ');
  }

  static String _normalizeSegment(String value) {
    return value
        .trim()
        .replaceAll(RegExp(r'^[\s,\.]+|[\s,\.]+$'), '')
        .replaceAll(RegExp(r'[\s\.]+'), ' ')
        .toLowerCase();
  }

  factory UserAddressModel.fromJson(Map<String, dynamic> json) {
    final rawDistrictWard = json['district_ward']?.toString().trim();
    final fallbackDistrictWard = [
      json['ward']?.toString().trim() ?? '',
      json['district']?.toString().trim() ?? '',
    ].where((e) => e.isNotEmpty).join(', ');

    return UserAddressModel(
      id: SafeJsonParser.toInt(json['id']),
      recipientName: json['recipient_name']?.toString() ?? '',
      recipientPhone:
          (json['recipient_phone'] ?? json['phone'])?.toString() ?? '',
      provinceCity:
          (json['province_city'] ?? json['province'])?.toString() ?? '',
      districtWard: (rawDistrictWard != null && rawDistrictWard.isNotEmpty)
          ? rawDistrictWard
          : fallbackDistrictWard,
      streetAddress: json['street_address']?.toString() ?? '',
      serverFullAddress: SafeJsonParser.toNullableString(json['full_address']),
      isDefault: SafeJsonParser.toBool(json['is_default'], defaultValue: false),
      createdAt: SafeJsonParser.toDateTime(json['created_at']),
      updatedAt: SafeJsonParser.toDateTime(json['updated_at']),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'recipient_name': recipientName,
      'recipient_phone': recipientPhone,
      'province_city': provinceCity,
      'district_ward': districtWard,
      'street_address': streetAddress,
      'full_address': fullAddress,
      'is_default': isDefault,
    };
  }

  UserAddressModel copyWith({
    int? id,
    String? recipientName,
    String? recipientPhone,
    String? provinceCity,
    String? districtWard,
    String? streetAddress,
    String? serverFullAddress,
    bool? isDefault,
    DateTime? createdAt,
    DateTime? updatedAt,
  }) {
    return UserAddressModel(
      id: id ?? this.id,
      recipientName: recipientName ?? this.recipientName,
      recipientPhone: recipientPhone ?? this.recipientPhone,
      provinceCity: provinceCity ?? this.provinceCity,
      districtWard: districtWard ?? this.districtWard,
      streetAddress: streetAddress ?? this.streetAddress,
      serverFullAddress: serverFullAddress ?? this.serverFullAddress,
      isDefault: isDefault ?? this.isDefault,
      createdAt: createdAt ?? this.createdAt,
      updatedAt: updatedAt ?? this.updatedAt,
    );
  }
}
