import 'package:flutter/material.dart';

import '../theme/app_colors.dart';
import '../theme/app_typography.dart';
import '../theme/design_tokens.dart';

/// StatusPillBadge renders standardized status labels across Product, Auction, and Order states.
class StatusPillBadge extends StatelessWidget {
  final String status;
  final bool isCompact;

  const StatusPillBadge({
    super.key,
    required this.status,
    this.isCompact = false,
  });

  @override
  Widget build(BuildContext context) {
    final config = _resolveStatus(status);

    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: isCompact ? 8 : 10,
        vertical: isCompact ? 2.5 : 4,
      ),
      decoration: BoxDecoration(
        color: config.backgroundColor,
        borderRadius: DesignTokens.borderRadiusFull,
        border: Border.all(color: config.borderColor, width: 1),
      ),
      child: Text(
        config.label,
        style: (isCompact ? AppTypography.caption : AppTypography.bodySmall)
            .copyWith(
          color: config.textColor,
          fontWeight: FontWeight.w700,
          fontSize: isCompact ? 10.5 : 11.5,
        ),
      ),
    );
  }

  static _StatusConfig _resolveStatus(String rawStatus) {
    switch (rawStatus.toUpperCase()) {
      // Product States
      case 'DRAFT':
        return const _StatusConfig(
          'Bản nháp',
          AppColors.surfaceWarm,
          AppColors.textMuted,
          AppColors.borderWarm,
        );
      case 'PENDING_APPROVAL':
      case 'PENDING_REVIEW':
        return const _StatusConfig(
          'Đang chờ duyệt',
          AppColors.creamBadgeSoft,
          AppColors.creamBadgeText,
          AppColors.creamBadgeBorder,
        );
      case 'APPROVED':
        return const _StatusConfig(
          'Đã duyệt',
          AppColors.verifiedLeafBg,
          AppColors.verifiedLeaf,
          Color(0xFFB7DEC4),
        );
      case 'HIDDEN':
        return const _StatusConfig(
          'Đã ẩn',
          AppColors.surfaceWarm,
          AppColors.textMuted,
          AppColors.borderWarm,
        );
      case 'REJECTED':
        return const _StatusConfig(
          'Bị từ chối',
          AppColors.priceCrimsonSoft,
          AppColors.priceCrimson,
          AppColors.priceCrimsonBorder,
        );
      case 'SUSPENDED':
        return const _StatusConfig(
          'Tạm ngưng',
          AppColors.priceCrimsonSoft,
          AppColors.ctaTerracotta,
          AppColors.priceCrimsonBorder,
        );
      case 'SOLD':
        return const _StatusConfig(
          'Đã bán',
          AppColors.creamBadgeBg,
          AppColors.pineDeep,
          AppColors.creamBadgeBorder,
        );
      case 'ARCHIVED':
        return const _StatusConfig(
          'Đã lưu trữ',
          AppColors.surfaceWarm,
          AppColors.textMuted,
          AppColors.borderWarm,
        );

      // Auction States
      case 'SCHEDULED':
        return const _StatusConfig(
          'Sắp diễn ra',
          AppColors.creamBadgeSoft,
          AppColors.pineDeep,
          AppColors.creamBadgeBorder,
        );
      case 'LIVE':
      case 'ACTIVE':
        return const _StatusConfig(
          'Đang đấu giá',
          AppColors.priceCrimsonSoft,
          AppColors.priceCrimson,
          AppColors.priceCrimsonBorder,
        );
      case 'ENDED':
        return const _StatusConfig(
          'Đã kết thúc',
          AppColors.surfaceWarm,
          AppColors.textCharcoal,
          AppColors.borderWarm,
        );
      case 'ENDED_PENDING_PAYMENT':
        return const _StatusConfig(
          'Chờ thanh toán',
          AppColors.creamBadgeSoft,
          AppColors.creamBadgeText,
          AppColors.creamBadgeBorder,
        );
      case 'UNSOLD':
      case 'ENDED_UNSOLD':
        return const _StatusConfig(
          'Không có người mua',
          AppColors.surfaceWarm,
          AppColors.textMuted,
          AppColors.borderWarm,
        );
      case 'WINNER_DEFAULTED':
        return const _StatusConfig(
          'Người thắng bỏ cọc',
          AppColors.priceCrimsonSoft,
          AppColors.priceCrimson,
          AppColors.priceCrimsonBorder,
        );

      // Order States
      case 'PENDING_PAYMENT':
        return const _StatusConfig(
          'Chờ thanh toán',
          AppColors.creamBadgeSoft,
          AppColors.creamBadgeText,
          AppColors.creamBadgeBorder,
        );
      case 'PAID':
        return const _StatusConfig(
          'Đã thanh toán',
          AppColors.verifiedLeafBg,
          AppColors.verifiedLeaf,
          Color(0xFFB7DEC4),
        );
      case 'HELD':
      case 'ESCROW_HELD':
        return const _StatusConfig(
          'Tạm giữ tiền an toàn',
          AppColors.verifiedLeafBg,
          AppColors.pineDeep,
          Color(0xFFB7DEC4),
        );
      case 'CONFIRMED':
        return const _StatusConfig(
          'Đã xác nhận (COD)',
          AppColors.verifiedLeafBg,
          AppColors.pineDeep,
          Color(0xFFB7DEC4),
        );
      case 'PREPARING':
        return const _StatusConfig(
          'Chuẩn bị hàng',
          AppColors.creamBadgeSoft,
          AppColors.primaryVintageBrown,
          AppColors.creamBadgeBorder,
        );
      case 'SHIPPING':
      case 'SHIPPED':
        return const _StatusConfig(
          'Đang giao',
          Color(0xFFE7F2F8),
          Color(0xFF0E6390),
          Color(0xFFB5D8EB),
        );
      case 'DELIVERED':
        return const _StatusConfig(
          'Đã giao',
          AppColors.verifiedLeafBg,
          AppColors.verifiedLeaf,
          Color(0xFFB7DEC4),
        );
      case 'COMPLETED':
        return const _StatusConfig(
          'Hoàn thành',
          AppColors.verifiedLeafBg,
          AppColors.verifiedLeaf,
          Color(0xFFB7DEC4),
        );
      case 'REFUND_PENDING':
        return const _StatusConfig(
          'Chờ hoàn tiền',
          AppColors.creamBadgeSoft,
          AppColors.creamBadgeText,
          AppColors.creamBadgeBorder,
        );
      case 'CANCELLED':
        return const _StatusConfig(
          'Đã hủy',
          AppColors.surfaceWarm,
          AppColors.textMuted,
          AppColors.borderWarm,
        );
      case 'DISPUTED':
        return const _StatusConfig(
          'Đang khiếu nại',
          AppColors.priceCrimsonSoft,
          AppColors.priceCrimson,
          AppColors.priceCrimsonBorder,
        );

      // Payment, Escrow & Dispute States
      case 'UNPAID':
        return const _StatusConfig(
          'Chưa thanh toán',
          AppColors.creamBadgeSoft,
          AppColors.creamBadgeText,
          AppColors.creamBadgeBorder,
        );
      case 'PENDING':
        return const _StatusConfig(
          'Đang chờ xử lý',
          AppColors.creamBadgeSoft,
          AppColors.creamBadgeText,
          AppColors.creamBadgeBorder,
        );
      case 'NONE':
        return const _StatusConfig(
          'Không có',
          AppColors.surfaceWarm,
          AppColors.textMuted,
          AppColors.borderWarm,
        );
      case 'RELEASED':
        return const _StatusConfig(
          'Đã giải ngân',
          AppColors.verifiedLeafBg,
          AppColors.verifiedLeaf,
          Color(0xFFB7DEC4),
        );
      case 'REFUNDED':
        return const _StatusConfig(
          'Đã hoàn tiền',
          Color(0xFFE7F2F8),
          Color(0xFF0E6390),
          Color(0xFFB5D8EB),
        );
      case 'FROZEN':
      case 'DISPUTE_FROZEN':
        return const _StatusConfig(
          'Đang đóng băng',
          AppColors.priceCrimsonSoft,
          AppColors.priceCrimson,
          AppColors.priceCrimsonBorder,
        );
      case 'FAILED':
        return const _StatusConfig(
          'Thất bại',
          AppColors.priceCrimsonSoft,
          AppColors.priceCrimson,
          AppColors.priceCrimsonBorder,
        );
      case 'EXPIRED':
        return const _StatusConfig(
          'Hết hạn',
          AppColors.surfaceWarm,
          AppColors.textMuted,
          AppColors.borderWarm,
        );
      case 'OPEN':
        return const _StatusConfig(
          'Mới mở khiếu nại',
          AppColors.priceCrimsonSoft,
          AppColors.priceCrimson,
          AppColors.priceCrimsonBorder,
        );
      case 'UNDER_REVIEW':
        return const _StatusConfig(
          'Admin đang xem xét',
          AppColors.creamBadgeSoft,
          AppColors.creamBadgeText,
          AppColors.creamBadgeBorder,
        );
      case 'NEED_MORE_INFO':
      case 'NEED_MORE_EVIDENCE':
        return const _StatusConfig(
          'Cần bổ sung chứng cứ',
          Color(0xFFFFF3E0),
          Color(0xFFC25E00),
          Color(0xFFFFCC80),
        );
      case 'RETURN_APPROVED':
        return const _StatusConfig(
          'Chờ người bán phản hồi',
          Color(0xFFFFF3E0),
          Color(0xFFC25E00),
          Color(0xFFFFCC80),
        );
      case 'PARTIAL_OFFERED':
        return const _StatusConfig(
          'Đề xuất hoàn một phần',
          Color(0xFFEDE7F6),
          Color(0xFF5E35B1),
          Color(0xFFD1C4E9),
        );
      case 'WAITING_FOR_RETURN':
        return const _StatusConfig(
          'Chờ người mua trả hàng',
          Color(0xFFE7F2F8),
          Color(0xFF0E6390),
          Color(0xFFB5D8EB),
        );
      case 'RETURNING':
        return const _StatusConfig(
          'Đang gửi hàng hoàn',
          Color(0xFFE7F2F8),
          Color(0xFF0E6390),
          Color(0xFFB5D8EB),
        );
      case 'RETURN_DELIVERED':
        return const _StatusConfig(
          'Đã hoàn hàng tới Shop',
          Color(0xFFE7F2F8),
          Color(0xFF0E6390),
          Color(0xFFB5D8EB),
        );
      case 'INSTANT_REFUNDED':
        return const _StatusConfig(
          'Đã hoàn tiền ngay',
          AppColors.verifiedLeafBg,
          AppColors.verifiedLeaf,
          Color(0xFFB7DEC4),
        );
      case 'SELLER_DISPUTING':
        return const _StatusConfig(
          'Shop đang khiếu nại lại',
          AppColors.priceCrimsonSoft,
          AppColors.priceCrimson,
          AppColors.priceCrimsonBorder,
        );
      case 'COMPENSATED':
        return const _StatusConfig(
          'Đã bồi hoàn cho Shop',
          AppColors.verifiedLeafBg,
          AppColors.verifiedLeaf,
          Color(0xFFB7DEC4),
        );
      case 'CLOSED':
        return const _StatusConfig(
          'Đã đóng hồ sơ',
          AppColors.surfaceWarm,
          AppColors.textMuted,
          AppColors.borderWarm,
        );
      case 'RESOLVED':
        return const _StatusConfig(
          'Đã giải quyết',
          AppColors.verifiedLeafBg,
          AppColors.verifiedLeaf,
          Color(0xFFB7DEC4),
        );

      default:
        return _StatusConfig(
          rawStatus,
          AppColors.surfaceWarm,
          AppColors.textMuted,
          AppColors.borderWarm,
        );
    }
  }
}

class _StatusConfig {
  final String label;
  final Color backgroundColor;
  final Color textColor;
  final Color borderColor;

  const _StatusConfig(
    this.label,
    this.backgroundColor,
    this.textColor,
    this.borderColor,
  );
}
