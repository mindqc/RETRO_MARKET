import '../../../core/utils/safe_json_parser.dart';
import 'auction_bid_item_model.dart';

/// Full detail model for the Live Bidding Room (M-AC-03)
class AuctionDetailModel {
  static const String fallbackProductTitle = 'Sản phẩm đấu giá retro';

  final int id;
  final String auctionCode;
  final int productId;
  final int sellerId;
  final int? sessionId;
  final double startingPrice;
  final double minBidIncrement;
  final double minimumNextBid;
  final double currentHighestBid;
  final double? finalPrice;
  final bool hasReservePrice;
  final bool reservePriceMet;
  final double? reservePrice;
  final int bidCount;
  final int watchCount;
  final String status;
  final DateTime? auctionStartsAt;
  final DateTime auctionEndsAt;
  final int extendedCount;
  final DateTime? lastExtendedAt;
  final bool closedEarlyBySeller;
  final DateTime? closedAt;
  final DateTime? serverTime;

  // Product
  final String productTitle;
  final String? productSlug;
  final String? productDescription;
  final String? primaryImageUrl;
  final List<String> productImages;
  final String? categoryName;
  final String? condition;
  final bool authenticityGuarantee;

  // Seller
  final String? sellerDisplayName;
  final String? sellerAvatarUrl;
  final String? sellerShopSlug;
  final double sellerTrustScore;

  // Leading & Winner
  final int? leadingBidderId;
  final String? leadingBidderName;
  final String? leadingBidderAvatarUrl;
  final int? winnerId;
  final String? winnerDisplayName;
  final String? winnerAvatarUrl;
  final int? orderId;
  final int? paymentId;
  final String? winnerOrderStatus;
  final DateTime? paymentDeadlineAt;
  final int? remainingPaymentSeconds;
  final DateTime? fetchedAt;

  // User state
  final String? myBidStatus;
  final String? userParticipation; // WINNER, LOSER, SPECTATOR
  final bool isOwner;
  final bool isWatching;
  final bool isLeading;
  final bool isOutbid;

  // Bid history
  final List<AuctionBidItemModel> recentBids;

  const AuctionDetailModel({
    required this.id,
    required this.auctionCode,
    required this.productId,
    required this.sellerId,
    this.sessionId,
    required this.startingPrice,
    required this.minBidIncrement,
    required this.minimumNextBid,
    required this.currentHighestBid,
    this.finalPrice,
    this.hasReservePrice = false,
    this.reservePriceMet = false,
    this.reservePrice,
    required this.bidCount,
    required this.watchCount,
    required this.status,
    this.auctionStartsAt,
    required this.auctionEndsAt,
    this.extendedCount = 0,
    this.lastExtendedAt,
    this.closedEarlyBySeller = false,
    this.closedAt,
    this.serverTime,
    required this.productTitle,
    this.productSlug,
    this.productDescription,
    this.primaryImageUrl,
    this.productImages = const [],
    this.categoryName,
    this.condition,
    this.authenticityGuarantee = false,
    this.sellerDisplayName,
    this.sellerAvatarUrl,
    this.sellerShopSlug,
    this.sellerTrustScore = 100.0,
    this.leadingBidderId,
    this.leadingBidderName,
    this.leadingBidderAvatarUrl,
    this.winnerId,
    this.winnerDisplayName,
    this.winnerAvatarUrl,
    this.orderId,
    this.paymentId,
    this.winnerOrderStatus,
    this.paymentDeadlineAt,
    this.remainingPaymentSeconds,
    this.fetchedAt,
    this.myBidStatus,
    this.userParticipation,
    this.isOwner = false,
    this.isWatching = false,
    this.isLeading = false,
    this.isOutbid = false,
    this.recentBids = const [],
  });

  bool get isLive => status == 'LIVE' || status == 'ACTIVE';
  bool get isScheduled => status == 'SCHEDULED';
  bool get isCompleted =>
      status == 'ENDED' ||
      status == 'COMPLETED' ||
      status == 'ENDED_SOLD' ||
      status == 'ENDED_UNSOLD' ||
      status == 'UNSOLD' ||
      status == 'ENDED_NO_BID' ||
      status == 'WINNER_DEFAULTED' ||
      status == 'CANCELLED';

  int? get winnerOrderId => orderId;
  DateTime? get paymentDeadline => paymentDeadlineAt;

  bool get isWinnerParticipation =>
      userParticipation?.toUpperCase() == 'WINNER';
  bool get isLoserParticipation =>
      userParticipation?.toUpperCase() == 'LOSER';
  bool get isSpectatorParticipation =>
      userParticipation?.toUpperCase() == 'SPECTATOR';

  /// Resolves user's ended-auction role: 'WINNER', 'LOSER', or 'SPECTATOR'.
  /// Prefers explicit backend `user_participation`, with deterministic local fallback.
  String resolveUserParticipation({int? currentUserId}) {
    final normalized = userParticipation?.trim().toUpperCase();
    if (normalized == 'WINNER' ||
        normalized == 'LOSER' ||
        normalized == 'SPECTATOR') {
      return normalized ?? '';
    }

    final isWinner =
        (currentUserId != null &&
            winnerId != null &&
            winnerId == currentUserId) ||
        myBidStatus?.toUpperCase() == 'WON';
    if (isWinner) return 'WINNER';

    final normalizedBidStatus = myBidStatus?.toUpperCase();
    final participatedAsBidder =
        isOutbid ||
        normalizedBidStatus == 'OUTBID' ||
        normalizedBidStatus == 'LOST' ||
        normalizedBidStatus == 'LOSER' ||
        (currentUserId != null &&
            recentBids.any((b) => b.bidderId == currentUserId));
    if (participatedAsBidder) return 'LOSER';

    return 'SPECTATOR';
  }

  String? get normalizedWinnerOrderStatus => winnerOrderStatus?.toUpperCase();

  bool get isWinnerOrderPaid => const {
    'PAID',
    'PREPARING',
    'SHIPPED',
    'DELIVERED',
    'COMPLETED',
  }.contains(normalizedWinnerOrderStatus);

  bool get isWinnerOrderCancelled =>
      status == 'WINNER_DEFAULTED' ||
      normalizedWinnerOrderStatus == 'CANCELLED' ||
      normalizedWinnerOrderStatus == 'EXPIRED';

  bool get isWinnerOrderPending =>
      !isWinnerOrderCancelled &&
      !isWinnerOrderPaid &&
      (normalizedWinnerOrderStatus == 'PENDING_PAYMENT' ||
          normalizedWinnerOrderStatus == 'PENDING' ||
          ((status == 'COMPLETED' ||
                  status == 'ENDED' ||
                  status == 'ENDED_SOLD') &&
              winnerId != null));

  bool get isEndedNoBid =>
      status == 'ENDED_UNSOLD' ||
      status == 'UNSOLD' ||
      status == 'ENDED_NO_BID' ||
      status == 'CANCELLED' ||
      (isCompleted &&
          winnerId == null &&
          recentBids.isEmpty &&
          bidCount == 0);

  bool get hasWinner =>
      isCompleted &&
      !isEndedNoBid &&
      (winnerId != null || recentBids.isNotEmpty || bidCount > 0);

  /// Resolves the best display name for the auction winner from winner object,
  /// leading bidder, or highest bid in recentBids.
  String? get winnerName {
    final direct = winnerDisplayName?.trim();
    if (direct != null && direct.isNotEmpty) return direct;
    final lead = leadingBidderName?.trim();
    if (lead != null && lead.isNotEmpty) return lead;
    if (recentBids.isNotEmpty) {
      final topName = recentBids.first.bidderName.trim();
      if (topName.isNotEmpty) return topName;
    }
    return null;
  }

  double get effectiveFinalPrice =>
      finalPrice ?? (currentHighestBid > 0 ? currentHighestBid : startingPrice);

  bool get hasPaymentDeadline =>
      remainingPaymentSeconds != null || paymentDeadlineAt != null;

  /// Computes remaining payment seconds (>= 0), or null if no deadline metadata was provided.
  int? computeRemainingPaymentSeconds({
    DateTime? serverNow,
    DateTime? localNow,
  }) {
    if (isWinnerOrderCancelled || isWinnerOrderPaid) return 0;
    if (remainingPaymentSeconds != null) {
      if (remainingPaymentSeconds! <= 0) return 0;
      final anchor = fetchedAt ?? DateTime.now();
      final elapsed = (localNow ?? DateTime.now()).difference(anchor).inSeconds;
      final rem = remainingPaymentSeconds! - (elapsed > 0 ? elapsed : 0);
      return rem > 0 ? rem : 0;
    }
    if (paymentDeadlineAt != null) {
      final current = serverNow ?? DateTime.now();
      final rem = paymentDeadlineAt!.difference(current).inSeconds;
      return rem > 0 ? rem : 0;
    }
    return null;
  }

  bool get canCloseEarly => isOwner && isLive && bidCount > 0;
  bool get canRelist =>
      isOwner &&
      (status == 'ENDED_UNSOLD' ||
          status == 'UNSOLD' ||
          status == 'ENDED_NO_BID' ||
          status == 'WINNER_DEFAULTED');

  factory AuctionDetailModel.fromJson(
    Map<String, dynamic> json, {
    int? currentUserId,
  }) {
    final nowLocal = DateTime.now();
    // Determine whether json is top-level show payload: { "auction": {...}, "recent_bids": [...], ... }
    // or direct AuctionDetailResource: { "id": 1, "auction_code": "...", ... }
    final Map<String, dynamic> aMap = (json['auction'] is Map)
        ? Map<String, dynamic>.from(json['auction'] as Map)
        : json;

    final id = SafeJsonParser.toInt(aMap['id']);
    final code = SafeJsonParser.toStringValue(aMap['auction_code']);
    final pId = SafeJsonParser.toInt(aMap['product_id']);
    final sId = SafeJsonParser.toInt(aMap['seller_id']);
    final sessId = SafeJsonParser.toNullableInt(aMap['session_id']);

    final sPrice = SafeJsonParser.toDouble(
      aMap['starting_price'],
      defaultValue: 0.0,
    );
    final minInc = SafeJsonParser.toDouble(
      aMap['min_bid_increment'],
      defaultValue: 10000.0,
    );
    final curHighest = SafeJsonParser.toDouble(
      aMap['current_highest_bid'],
      defaultValue: sPrice,
    );
    final finalPr = SafeJsonParser.toNullableDouble(
      aMap['final_price'] ?? json['final_price'],
    );

    final minNext = SafeJsonParser.toDouble(
      json['minimum_next_bid'] ?? aMap['minimum_next_bid'],
      defaultValue: curHighest + minInc,
    );

    final hasRes = SafeJsonParser.toBool(
      json['has_reserve_price'] ?? aMap['has_reserve_price'],
      defaultValue: false,
    );
    final resMet = SafeJsonParser.toBool(
      json['reserve_price_met'] ?? aMap['reserve_price_met'],
      defaultValue: false,
    );
    final resPrice = SafeJsonParser.toNullableDouble(
      json['reserve_price'] ?? aMap['reserve_price'],
    );

    final bCount = SafeJsonParser.toInt(aMap['bid_count'], defaultValue: 0);
    final wCount = SafeJsonParser.toInt(aMap['watch_count'], defaultValue: 0);
    final stat = SafeJsonParser.toStringValue(
      aMap['status'] ?? json['status'],
      defaultValue: 'LIVE',
    ).toUpperCase();

    final aStarts = SafeJsonParser.toNullableDateTime(
      aMap['auction_starts_at'],
    );
    final aEnds =
        SafeJsonParser.toNullableDateTime(aMap['auction_ends_at']) ??
        DateTime.now().add(const Duration(hours: 1));
    final extCount = SafeJsonParser.toInt(
      aMap['extended_count'],
      defaultValue: 0,
    );
    final lastExt = SafeJsonParser.toNullableDateTime(aMap['last_extended_at']);
    final closedEarly = SafeJsonParser.toBool(
      aMap['closed_early_by_seller'],
      defaultValue: false,
    );
    final closedAt = SafeJsonParser.toNullableDateTime(aMap['closed_at']);

    final sTime = SafeJsonParser.toNullableDateTime(
      json['server_time'] ?? aMap['server_time'],
    );

    // Product info
    String pTitle = fallbackProductTitle;
    String? pSlug;
    String? pDesc;
    String? primImg;
    List<String> imgs = [];
    String? catName;
    String? cond;
    bool authGuar = false;

    if (aMap['product'] is Map) {
      final pData = aMap['product'] as Map;
      pTitle = SafeJsonParser.toStringValue(
        pData['title'],
        defaultValue: pTitle,
      );
      pSlug = SafeJsonParser.toNullableString(pData['slug']);
      pDesc = SafeJsonParser.toNullableString(pData['description']);
      primImg = SafeJsonParser.toNullableString(pData['primary_image_url']);
      catName = SafeJsonParser.toNullableString(pData['category_name']);
      cond = SafeJsonParser.toNullableString(pData['condition']);
      authGuar = SafeJsonParser.toBool(
        pData['authenticity_guarantee'],
        defaultValue: false,
      );

      if (pData['images'] is List) {
        for (final item in pData['images'] as List) {
          if (item is Map) {
            final url = SafeJsonParser.toNullableString(item['image_url']);
            if (url != null && url.isNotEmpty) imgs.add(url);
          } else if (item is String && item.isNotEmpty) {
            imgs.add(item);
          }
        }
      }
    }
    if (imgs.isEmpty && primImg != null && primImg.isNotEmpty) {
      imgs.add(primImg);
    }

    // Seller info
    String? sName;
    String? sAvatar;
    String? sSlug;
    double sTrust = 100.0;
    if (aMap['seller'] is Map) {
      final sData = aMap['seller'] as Map;
      sName = SafeJsonParser.toNullableString(sData['display_name']);
      sAvatar = SafeJsonParser.toNullableString(sData['avatar_url']);
      sSlug = SafeJsonParser.toNullableString(sData['shop_slug']);
      sTrust = SafeJsonParser.toDouble(
        sData['trust_score'],
        defaultValue: 100.0,
      );
    }

    // Leading bidder
    int? leadId;
    String? leadName;
    String? leadAvatar;
    if (aMap['leading_bidder'] is Map) {
      final lData = aMap['leading_bidder'] as Map;
      leadId = SafeJsonParser.toNullableInt(lData['id']);
      leadName = SafeJsonParser.toNullableString(
        lData['display_name'] ?? lData['full_name'] ?? lData['name'],
      );
      leadAvatar = SafeJsonParser.toNullableString(lData['avatar_url']);
    }

    // Winner
    int? winId;
    String? winName;
    String? winAvatar;
    if (aMap['winner'] is Map) {
      final wData = aMap['winner'] as Map;
      winId = SafeJsonParser.toNullableInt(wData['id']);
      winName = SafeJsonParser.toNullableString(
        wData['display_name'] ?? wData['full_name'] ?? wData['name'],
      );
      winAvatar = SafeJsonParser.toNullableString(wData['avatar_url']);
    }
    winId ??= SafeJsonParser.toNullableInt(
      aMap['winner_id'] ?? json['winner_id'],
    );
    winName ??= SafeJsonParser.toNullableString(
      json['winner_name'] ??
          aMap['winner_name'] ??
          json['winner_display_name'] ??
          aMap['winner_display_name'],
    );

    // Order & Payment
    int? ordId;
    int? payId;
    String? ordStatus;
    DateTime? payDeadline;
    int? remPaySec;
    final rawOrder = aMap['order'] ?? json['order'];
    if (rawOrder is Map) {
      final oData = Map<String, dynamic>.from(rawOrder);
      ordId = SafeJsonParser.toNullableInt(oData['id']);
      ordStatus = SafeJsonParser.toNullableString(
        oData['winner_order_status'] ?? oData['order_status'] ?? oData['status'],
      );
      payDeadline = SafeJsonParser.toNullableDateTime(
        oData['payment_deadline'] ?? oData['payment_expires_at'],
      );
      remPaySec = SafeJsonParser.toNullableInt(
        oData['remaining_payment_seconds'],
      );
      if (oData['latest_payment'] is Map) {
        payId = SafeJsonParser.toNullableInt(
          (oData['latest_payment'] as Map)['id'],
        );
      } else if (oData['payments'] is List &&
          (oData['payments'] as List).isNotEmpty) {
        final pFirst = (oData['payments'] as List).first;
        if (pFirst is Map) {
          payId = SafeJsonParser.toNullableInt(pFirst['id']);
        }
      }
      payId ??= SafeJsonParser.toNullableInt(oData['payment_id']);
    }
    ordId ??= SafeJsonParser.toNullableInt(
      json['winner_order_id'] ??
          aMap['winner_order_id'] ??
          json['order_id'] ??
          aMap['order_id'],
    );
    ordStatus ??= SafeJsonParser.toNullableString(
      json['winner_order_status'] ?? aMap['winner_order_status'],
    );
    payDeadline ??= SafeJsonParser.toNullableDateTime(
      json['payment_deadline'] ??
          aMap['payment_deadline'] ??
          json['payment_expires_at'] ??
          aMap['payment_expires_at'],
    );
    remPaySec ??= SafeJsonParser.toNullableInt(
      json['remaining_payment_seconds'] ?? aMap['remaining_payment_seconds'],
    );
    payId ??= SafeJsonParser.toNullableInt(
      json['payment_id'] ?? aMap['payment_id'],
    );

    final rawParticipation = SafeJsonParser.toNullableString(
      json['user_participation'] ?? aMap['user_participation'],
    )?.toUpperCase();

    // User permissions & status
    final isOwnerVal = json['is_owner'] != null
        ? SafeJsonParser.toBool(json['is_owner'])
        : (currentUserId != null && sId == currentUserId);

    final isWatchVal = SafeJsonParser.toBool(
      json['is_watching'] ?? aMap['is_watching'],
      defaultValue: false,
    );

    final isLeadVal = json['is_leading'] != null
        ? SafeJsonParser.toBool(json['is_leading'])
        : (currentUserId != null && leadId == currentUserId);

    // Recent bids
    List<AuctionBidItemModel> bids = [];
    final rawBidsList = json['recent_bids'] ?? aMap['recent_bids'];
    if (rawBidsList is List) {
      for (final b in rawBidsList) {
        if (b is Map<String, dynamic>) {
          bids.add(
            AuctionBidItemModel.fromJson(b, currentUserId: currentUserId),
          );
        } else if (b is Map) {
          bids.add(
            AuctionBidItemModel.fromJson(
              Map<String, dynamic>.from(b),
              currentUserId: currentUserId,
            ),
          );
        }
      }
    }

    return AuctionDetailModel(
      id: id,
      auctionCode: code,
      productId: pId,
      sellerId: sId,
      sessionId: sessId,
      startingPrice: sPrice,
      minBidIncrement: minInc,
      minimumNextBid: minNext,
      currentHighestBid: curHighest,
      finalPrice: finalPr,
      hasReservePrice: hasRes,
      reservePriceMet: resMet,
      reservePrice: resPrice,
      bidCount: bCount,
      watchCount: wCount,
      status: stat,
      auctionStartsAt: aStarts,
      auctionEndsAt: aEnds,
      extendedCount: extCount,
      lastExtendedAt: lastExt,
      closedEarlyBySeller: closedEarly,
      closedAt: closedAt,
      serverTime: sTime,
      productTitle: pTitle,
      productSlug: pSlug,
      productDescription: pDesc,
      primaryImageUrl: primImg,
      productImages: imgs,
      categoryName: catName,
      condition: cond,
      authenticityGuarantee: authGuar,
      sellerDisplayName: sName,
      sellerAvatarUrl: sAvatar,
      sellerShopSlug: sSlug,
      sellerTrustScore: sTrust,
      leadingBidderId: leadId,
      leadingBidderName: leadName,
      leadingBidderAvatarUrl: leadAvatar,
      winnerId: winId,
      winnerDisplayName: winName,
      winnerAvatarUrl: winAvatar,
      orderId: ordId,
      paymentId: payId,
      winnerOrderStatus: ordStatus?.toUpperCase(),
      paymentDeadlineAt: payDeadline,
      remainingPaymentSeconds: remPaySec,
      fetchedAt: nowLocal,
      myBidStatus: SafeJsonParser.toNullableString(
        json['my_bid_status'] ?? aMap['my_bid_status'],
      ),
      userParticipation: rawParticipation,
      isOwner: isOwnerVal,
      isWatching: isWatchVal,
      isLeading: isLeadVal,
      isOutbid:
          !isLeadVal &&
          currentUserId != null &&
          bids.any((b) => b.bidderId == currentUserId),
      recentBids: bids,
    );
  }

  AuctionDetailModel copyWith({
    double? currentHighestBid,
    double? finalPrice,
    double? minimumNextBid,
    int? bidCount,
    int? watchCount,
    DateTime? auctionEndsAt,
    int? extendedCount,
    DateTime? lastExtendedAt,
    DateTime? serverTime,
    String? productTitle,
    String? productSlug,
    String? productDescription,
    String? primaryImageUrl,
    List<String>? productImages,
    String? categoryName,
    String? condition,
    bool? authenticityGuarantee,
    String? sellerDisplayName,
    String? sellerAvatarUrl,
    String? sellerShopSlug,
    double? sellerTrustScore,
    bool? isOwner,
    bool? isWatching,
    bool? isLeading,
    bool? isOutbid,
    List<AuctionBidItemModel>? recentBids,
    String? status,
    bool? reservePriceMet,
    int? leadingBidderId,
    String? leadingBidderName,
    String? leadingBidderAvatarUrl,
    int? winnerId,
    String? winnerDisplayName,
    int? orderId,
    int? paymentId,
    String? winnerOrderStatus,
    DateTime? paymentDeadlineAt,
    int? remainingPaymentSeconds,
    DateTime? fetchedAt,
    String? userParticipation,
  }) {
    final resolvedWatchCount = watchCount ??
        (isWatching != null
            ? (isWatching
                  ? this.watchCount + 1
                  : (this.watchCount > 0 ? this.watchCount - 1 : 0))
            : this.watchCount);

    return AuctionDetailModel(
      id: id,
      auctionCode: auctionCode,
      productId: productId,
      sellerId: sellerId,
      sessionId: sessionId,
      startingPrice: startingPrice,
      minBidIncrement: minBidIncrement,
      minimumNextBid: minimumNextBid ?? this.minimumNextBid,
      currentHighestBid: currentHighestBid ?? this.currentHighestBid,
      finalPrice: finalPrice ?? this.finalPrice,
      hasReservePrice: hasReservePrice,
      reservePriceMet: reservePriceMet ?? this.reservePriceMet,
      reservePrice: reservePrice,
      bidCount: bidCount ?? this.bidCount,
      watchCount: resolvedWatchCount,
      status: status ?? this.status,
      auctionStartsAt: auctionStartsAt,
      auctionEndsAt: auctionEndsAt ?? this.auctionEndsAt,
      extendedCount: extendedCount ?? this.extendedCount,
      lastExtendedAt: lastExtendedAt ?? this.lastExtendedAt,
      closedEarlyBySeller: closedEarlyBySeller,
      closedAt: closedAt,
      serverTime: serverTime ?? this.serverTime,
      productTitle: productTitle ?? this.productTitle,
      productSlug: productSlug ?? this.productSlug,
      productDescription: productDescription ?? this.productDescription,
      primaryImageUrl: primaryImageUrl ?? this.primaryImageUrl,
      productImages: productImages ?? this.productImages,
      categoryName: categoryName ?? this.categoryName,
      condition: condition ?? this.condition,
      authenticityGuarantee:
          authenticityGuarantee ?? this.authenticityGuarantee,
      sellerDisplayName: sellerDisplayName ?? this.sellerDisplayName,
      sellerAvatarUrl: sellerAvatarUrl ?? this.sellerAvatarUrl,
      sellerShopSlug: sellerShopSlug ?? this.sellerShopSlug,
      sellerTrustScore: sellerTrustScore ?? this.sellerTrustScore,
      leadingBidderId: leadingBidderId ?? this.leadingBidderId,
      leadingBidderName: leadingBidderName ?? this.leadingBidderName,
      leadingBidderAvatarUrl:
          leadingBidderAvatarUrl ?? this.leadingBidderAvatarUrl,
      winnerId: winnerId ?? this.winnerId,
      winnerDisplayName: winnerDisplayName ?? this.winnerDisplayName,
      winnerAvatarUrl: winnerAvatarUrl,
      orderId: orderId ?? this.orderId,
      paymentId: paymentId ?? this.paymentId,
      winnerOrderStatus: winnerOrderStatus ?? this.winnerOrderStatus,
      paymentDeadlineAt: paymentDeadlineAt ?? this.paymentDeadlineAt,
      remainingPaymentSeconds:
          remainingPaymentSeconds ?? this.remainingPaymentSeconds,
      fetchedAt: fetchedAt ?? this.fetchedAt,
      myBidStatus: myBidStatus,
      userParticipation: userParticipation ?? this.userParticipation,
      isOwner: isOwner ?? this.isOwner,
      isWatching: isWatching ?? this.isWatching,
      isLeading: isLeading ?? this.isLeading,
      isOutbid: isOutbid ?? this.isOutbid,
      recentBids: recentBids ?? this.recentBids,
    );
  }
}
