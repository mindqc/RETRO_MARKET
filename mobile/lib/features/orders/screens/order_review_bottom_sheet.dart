import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../models/order_model.dart';

/// Modal BottomSheet allowing the buyer to rate the shop (1-5 stars) and leave a comment
/// right after confirming order receipt (`POST /api/v1/orders/{id}/review`).
class OrderReviewBottomSheet extends StatefulWidget {
  final OrderModel order;
  final Future<String?> Function(int rating, String comment) onSubmitReview;

  const OrderReviewBottomSheet({
    super.key,
    required this.order,
    required this.onSubmitReview,
  });

  /// Returns `true` if the review was submitted successfully, `false`/`null` if dismissed via "Để sau".
  static Future<bool?> show(
    BuildContext context, {
    required OrderModel order,
    required Future<String?> Function(int rating, String comment) onSubmitReview,
  }) {
    return showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (sheetContext) => OrderReviewBottomSheet(
        order: order,
        onSubmitReview: onSubmitReview,
      ),
    );
  }

  @override
  State<OrderReviewBottomSheet> createState() => _OrderReviewBottomSheetState();
}

class _OrderReviewBottomSheetState extends State<OrderReviewBottomSheet> {
  final TextEditingController _commentController = TextEditingController();
  int _selectedRating = 5;
  bool _isSubmitting = false;
  String? _errorMessage;

  static const Map<int, String> _ratingLabels = {
    1: 'Rất tệ',
    2: 'Chưa hài lòng',
    3: 'Bình thường',
    4: 'Hài lòng',
    5: 'Tuyệt vời',
  };

  @override
  void dispose() {
    _commentController.dispose();
    super.dispose();
  }

  Future<void> _handleSubmit() async {
    if (_isSubmitting) return;
    setState(() {
      _isSubmitting = true;
      _errorMessage = null;
    });

    final error = await widget.onSubmitReview(
      _selectedRating,
      _commentController.text.trim(),
    );

    if (!mounted) return;

    if (error == null) {
      Navigator.of(context).pop(true);
    } else {
      setState(() {
        _isSubmitting = false;
        _errorMessage = error;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final bottomInset = MediaQuery.of(context).viewInsets.bottom;

    return Padding(
      padding: EdgeInsets.only(bottom: bottomInset),
      child: Container(
        decoration: const BoxDecoration(
          color: AppColors.surfaceCard,
          borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
          border: Border(top: BorderSide(color: AppColors.borderWarm)),
        ),
        child: SafeArea(
          top: false,
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // Handle bar
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: AppColors.borderWarm,
                      borderRadius: DesignTokens.borderRadiusFull,
                    ),
                  ),
                ),
                const SizedBox(height: 16),

                // Header
                Row(
                  children: [
                    Container(
                      width: 44,
                      height: 44,
                      decoration: BoxDecoration(
                        color: AppColors.verifiedLeafBg,
                        shape: BoxShape.circle,
                        border: Border.all(
                          color: AppColors.verifiedLeaf.withValues(alpha: 0.35),
                        ),
                      ),
                      child: const Icon(
                        Icons.star_rounded,
                        color: AppColors.starGold,
                        size: 26,
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Đánh giá Shop',
                            style: AppTypography.headingSmall.copyWith(
                              color: AppColors.pineDeep,
                              fontSize: 17,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            '${widget.order.shopName} • #${widget.order.orderCode}',
                            style: AppTypography.caption.copyWith(
                              color: AppColors.textMuted,
                              fontWeight: FontWeight.w600,
                            ),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 14),

                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 10,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.verifiedLeafBg,
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(
                      color: AppColors.verifiedLeaf.withValues(alpha: 0.28),
                    ),
                  ),
                  child: const Row(
                    children: [
                      Icon(
                        Icons.check_circle_rounded,
                        size: 18,
                        color: AppColors.verifiedLeaf,
                      ),
                      SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Đơn hàng đã chuyển sang trạng thái Hoàn thành. Hãy chia sẻ trải nghiệm mua sắm của bạn nhé!',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                            color: AppColors.pineDeep,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 18),

                // Star Rating Selector (1 - 5 stars)
                const Text(
                  'Mức độ hài lòng của bạn',
                  textAlign: TextAlign.center,
                  style: TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w700,
                    color: AppColors.textCharcoal,
                  ),
                ),
                const SizedBox(height: 8),
                Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: List.generate(5, (index) {
                    final star = index + 1;
                    final isSelected = star <= _selectedRating;
                    return IconButton(
                      key: Key('btn_review_star_$star'),
                      onPressed: _isSubmitting
                          ? null
                          : () => setState(() => _selectedRating = star),
                      padding: const EdgeInsets.symmetric(horizontal: 4),
                      constraints: const BoxConstraints(
                        minWidth: 44,
                        minHeight: 44,
                      ),
                      icon: Icon(
                        isSelected
                            ? Icons.star_rounded
                            : Icons.star_outline_rounded,
                        size: 38,
                        color: isSelected
                            ? AppColors.starGold
                            : AppColors.borderWarm,
                      ),
                    );
                  }),
                ),
                Text(
                  '$_selectedRating/5 sao — ${_ratingLabels[_selectedRating] ?? ''}',
                  textAlign: TextAlign.center,
                  style: AppTypography.bodySmall.copyWith(
                    color: AppColors.pineDeep,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 16),

                // Comment Input
                TextField(
                  key: const Key('input_review_comment'),
                  controller: _commentController,
                  enabled: !_isSubmitting,
                  maxLines: 4,
                  minLines: 3,
                  maxLength: 500,
                  textInputAction: TextInputAction.newline,
                  decoration: InputDecoration(
                    labelText: 'Nhận xét về sản phẩm & shop (không bắt buộc)',
                    hintText:
                        'Sản phẩm đúng mô tả, đóng gói cẩn thận, giao hàng nhanh...',
                    filled: true,
                    fillColor: AppColors.surfaceWarm,
                    border: OutlineInputBorder(
                      borderRadius: DesignTokens.borderRadiusMd,
                      borderSide: const BorderSide(color: AppColors.borderWarm),
                    ),
                    enabledBorder: OutlineInputBorder(
                      borderRadius: DesignTokens.borderRadiusMd,
                      borderSide: const BorderSide(color: AppColors.borderWarm),
                    ),
                    focusedBorder: OutlineInputBorder(
                      borderRadius: DesignTokens.borderRadiusMd,
                      borderSide: const BorderSide(
                        color: AppColors.pineDeep,
                        width: 1.5,
                      ),
                    ),
                  ),
                ),

                if (_errorMessage != null && _errorMessage!.isNotEmpty) ...[
                  const SizedBox(height: 8),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 8,
                    ),
                    decoration: BoxDecoration(
                      color: AppColors.ctaTerracottaSoft,
                      borderRadius: DesignTokens.borderRadiusMd,
                      border: Border.all(color: AppColors.priceCrimsonBorder),
                    ),
                    child: Text(
                      _errorMessage!,
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppColors.priceCrimson,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                ],

                const SizedBox(height: 16),

                // Action buttons: Để sau & Gửi đánh giá
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        key: const Key('btn_review_later'),
                        style: OutlinedButton.styleFrom(
                          foregroundColor: AppColors.pineDeep,
                          side: const BorderSide(color: AppColors.borderWarm),
                          shape: const StadiumBorder(),
                          padding: const EdgeInsets.symmetric(vertical: 13),
                        ),
                        onPressed: _isSubmitting
                            ? null
                            : () => Navigator.of(context).pop(false),
                        child: const Text(
                          'Để sau',
                          style: TextStyle(fontWeight: FontWeight.w700),
                        ),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      flex: 2,
                      child: ElevatedButton.icon(
                        key: const Key('btn_submit_review'),
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.ctaTerracotta,
                          foregroundColor: AppColors.textLight,
                          elevation: 0,
                          shape: const StadiumBorder(),
                          padding: const EdgeInsets.symmetric(vertical: 13),
                        ),
                        onPressed: _isSubmitting ? null : _handleSubmit,
                        icon: _isSubmitting
                            ? const SizedBox(
                                width: 16,
                                height: 16,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                  color: Colors.white,
                                ),
                              )
                            : const Icon(Icons.send_rounded, size: 17),
                        label: Text(
                          _isSubmitting ? 'Đang gửi...' : 'Gửi đánh giá',
                          style: const TextStyle(fontWeight: FontWeight.bold),
                        ),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
