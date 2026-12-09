import '../../../core/services/server_time_service.dart';
import '../../../core/utils/safe_json_parser.dart';

/// Summary model for live/scheduled auctions on the Home feed (M-HM-01)
class AuctionSummaryModel {
  final int id;
  final int productId;
  final String title;
  final double currentBid;
  final double? startingPrice;
  final int bidCount;
  final int watchCount;
  final DateTime? startsAt;
  final DateTime endsAt;
  final String? primaryImageUrl;
  final String status;
  final int extendedCount;
  final bool isOwner;
  final String? sellerDisplayName;
  final String? categoryName;
  final String? condition;

  const AuctionSummaryModel({
    required this.id,
    required this.productId,
    required this.title,
    required this.currentBid,
    this.startingPrice,
    required this.bidCount,
    this.watchCount = 0,
    this.startsAt,
    required this.endsAt,
    this.primaryImageUrl,
    this.status = 'LIVE',
    this.extendedCount = 0,
    this.isOwner = false,
    this.sellerDisplayName,
    this.categoryName,
    this.condition,
  });

  bool get isScheduled => status.toUpperCase() == 'SCHEDULED';
  bool get isLive {
    final normalized = status.toUpperCase();
    return normalized == 'LIVE' || normalized == 'ACTIVE';
  }
  bool get isEndingSoon {
    if (!isLive) return false;
    final diff = endsAt.difference(ServerTimeService.instance.now());
    return diff.inSeconds > 0 && diff.inMinutes <= 10;
  }

  static int _parseInt(dynamic raw, {int defaultValue = 0}) {
    if (raw == null) return defaultValue;
    if (raw is int) return raw;
    if (raw is num) return raw.toInt();
    final parsed = num.tryParse(raw.toString().trim());
    return parsed?.toInt() ?? defaultValue;
  }

  static double? _parseNullableDouble(dynamic raw) {
    if (raw == null) return null;
    if (raw is num) return raw.toDouble();
    final str = raw.toString().trim();
    if (str.isEmpty) return null;
    return num.tryParse(str)?.toDouble();
  }

  factory AuctionSummaryModel.fromJson(Map<String, dynamic> json) {
    final Map<String, dynamic>? pMap = json['product'] is Map
        ? Map<String, dynamic>.from(json['product'] as Map)
        : null;

    String? title;
    String? imageUrl;
    String? catName;
    String? cond;
    if (pMap != null) {
      title = SafeJsonParser.toNullableString(pMap['title'] ?? pMap['name']);
      cond = SafeJsonParser.toNullableString(pMap['condition']);
      if (pMap['category'] is Map) {
        catName = SafeJsonParser.toNullableString(
          (pMap['category'] as Map)['name'],
        );
      }
      catName ??= SafeJsonParser.toNullableString(pMap['category_name']);
      if (pMap['primary_image'] is Map) {
        final imgMap = pMap['primary_image'] as Map;
        imageUrl = SafeJsonParser.toNullableString(
          imgMap['image_url'] ?? imgMap['url'],
        );
      }
      imageUrl ??= SafeJsonParser.toNullableString(
        pMap['primary_image_url'] ?? pMap['image_url'],
      );
    }

    title ??= SafeJsonParser.toStringValue(
      json['product_title'] ?? json['title'],
      defaultValue: 'Phiên đấu giá retro',
    );
    imageUrl ??= SafeJsonParser.toNullableString(
      json['primary_image_url'] ?? json['image_url'],
    );
    catName ??= SafeJsonParser.toNullableString(json['category_name']);
    cond ??= SafeJsonParser.toNullableString(json['condition']);

    String? sName;
    if (json['seller'] is Map) {
      final sMap = json['seller'] as Map;
      if (sMap['seller_profile'] is Map) {
        sName = SafeJsonParser.toNullableString(
          (sMap['seller_profile'] as Map)['shop_name'],
        );
      }
      sName ??= SafeJsonParser.toNullableString(
        sMap['shop_name'] ?? sMap['display_name'] ?? sMap['name'],
      );
    }
    sName ??= SafeJsonParser.toNullableString(json['seller_display_name']);

    final double? startPrice = _parseNullableDouble(json['starting_price']);
    final double? rawBid = _parseNullableDouble(
      json['current_bid'] ??
          json['current_highest_bid'] ??
          json['current_price'],
    );
    final double bid = (rawBid != null && rawBid > 0)
        ? rawBid
        : (startPrice ?? 0.0);

    final DateTime? starts = SafeJsonParser.toNullableDateTime(
      json['auction_starts_at'] ?? json['starts_at'],
    );
    final DateTime ends =
        SafeJsonParser.toNullableDateTime(
          json['auction_ends_at'] ?? json['end_time'] ?? json['ends_at'],
        ) ??
        DateTime.now().add(const Duration(hours: 24));

    return AuctionSummaryModel(
      id: _parseInt(json['id']),
      productId: _parseInt(json['product_id'] ?? pMap?['id']),
      title: title,
      currentBid: bid,
      startingPrice: startPrice,
      bidCount: _parseInt(json['bid_count'] ?? json['total_bids']),
      watchCount: _parseInt(json['watch_count']),
      startsAt: starts,
      endsAt: ends,
      primaryImageUrl: imageUrl,
      status: SafeJsonParser.toStringValue(
        json['status'],
        defaultValue: 'LIVE',
      ),
      extendedCount: _parseInt(
        json['extended_count'] ?? json['extension_count'],
      ),
      isOwner: SafeJsonParser.toBool(json['is_owner'], defaultValue: false),
      sellerDisplayName: sName,
      categoryName: catName,
      condition: cond,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'product_id': productId,
      'title': title,
      'current_bid': currentBid,
      'starting_price': startingPrice,
      'bid_count': bidCount,
      'watch_count': watchCount,
      'auction_starts_at': startsAt?.toIso8601String(),
      'auction_ends_at': endsAt.toIso8601String(),
      'primary_image_url': primaryImageUrl,
      'status': status,
      'extended_count': extendedCount,
      'is_owner': isOwner,
      'seller_display_name': sellerDisplayName,
      'category_name': categoryName,
      'condition': condition,
    };
  }
}
