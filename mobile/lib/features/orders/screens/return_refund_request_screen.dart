import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../models/order_model.dart';
import '../repositories/order_fulfillment_repository.dart';
import '../viewmodels/dispute_view_model.dart';

/// Clean Return / Refund Request Screen with mandatory unboxing video upload
/// and optional defect photos (Flutter Web & Mobile safe).
class ReturnRefundRequestScreen extends ConsumerStatefulWidget {
  final int orderId;
  final OrderModel? initialOrder;

  const ReturnRefundRequestScreen({
    super.key,
    required this.orderId,
    this.initialOrder,
  });

  @override
  ConsumerState<ReturnRefundRequestScreen> createState() =>
      _ReturnRefundRequestScreenState();
}

class _ReturnRefundRequestScreenState
    extends ConsumerState<ReturnRefundRequestScreen> {
  static const int _maxVideoBytes = 50 * 1024 * 1024; // 50 MB
  static const int _maxImageBytes = 5 * 1024 * 1024; // 5 MB
  static const int _maxExtraImages = 5;

  static const List<({String code, String label, IconData icon})> _reasonOptions =
      [
        (
          code: 'ITEM_NOT_AS_DESCRIBED',
          label: 'Sản phẩm không đúng mô tả',
          icon: Icons.description_outlined,
        ),
        (
          code: 'DAMAGED_DEFECTIVE',
          label: 'Hàng lỗi / rách / hư hỏng',
          icon: Icons.broken_image_outlined,
        ),
        (
          code: 'MISSING_WRONG_SIZE',
          label: 'Thiếu phụ kiện / sai size',
          icon: Icons.straighten_rounded,
        ),
        (
          code: 'COUNTERFEIT_FAKE',
          label: 'Nghi ngờ hàng giả / hàng nhái',
          icon: Icons.gpp_maybe_outlined,
        ),
        (
          code: 'OTHER',
          label: 'Lý do khác',
          icon: Icons.more_horiz_rounded,
        ),
      ];

  final ImagePicker _picker = ImagePicker();
  final TextEditingController _descController = TextEditingController();

  OrderModel? _order;
  bool _isLoadingOrder = false;

  String? _selectedReasonCode;
  DisputeUploadFile? _selectedVideo;
  final List<DisputeUploadFile> _extraImages = [];
  bool _isPickingVideo = false;
  bool _isPickingImage = false;
  bool _submittingGuard = false;

  String? _reasonError;
  String? _descError;
  String? _videoError;

  @override
  void initState() {
    super.initState();
    _order = widget.initialOrder;
    if (_order == null) {
      _loadOrderSummary();
    }
    _descController.addListener(() {
      if (_descError != null && _descController.text.trim().length >= 10) {
        setState(() => _descError = null);
      } else {
        setState(() {});
      }
    });
  }

  @override
  void dispose() {
    _descController.dispose();
    super.dispose();
  }

  Future<void> _loadOrderSummary() async {
    setState(() => _isLoadingOrder = true);
    try {
      final fetched = await ref
          .read(orderFulfillmentRepositoryProvider)
          .fetchOrderDetail(widget.orderId);
      if (mounted) {
        setState(() {
          _order = fetched;
          _isLoadingOrder = false;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() => _isLoadingOrder = false);
      }
    }
  }

  String _formatFileSize(int bytes) {
    if (bytes < 1024) return '$bytes B';
    if (bytes < 1024 * 1024) {
      return '${(bytes / 1024).toStringAsFixed(1)} KB';
    }
    return '${(bytes / (1024 * 1024)).toStringAsFixed(2)} MB';
  }

  String _ensureVideoFileName(String rawName) {
    final trimmed = rawName.trim();
    if (trimmed.isEmpty) return 'unbox_video.mp4';
    final lower = trimmed.toLowerCase();
    if (lower.endsWith('.mp4') ||
        lower.endsWith('.mov') ||
        lower.endsWith('.webm') ||
        lower.endsWith('.m4v')) {
      return trimmed;
    }
    return '$trimmed.mp4';
  }

  Future<void> _pickUnboxingVideo() async {
    if (_isPickingVideo || _submittingGuard) return;
    setState(() {
      _isPickingVideo = true;
      _videoError = null;
    });

    try {
      final XFile? picked = await _picker.pickVideo(
        source: ImageSource.gallery,
      );
      if (picked == null) return;

      final bytes = await picked.readAsBytes();
      if (!mounted) return;

      if (bytes.isEmpty) {
        setState(() {
          _videoError = 'Không đọc được dữ liệu video. Vui lòng chọn tệp khác.';
        });
        return;
      }

      if (bytes.lengthInBytes > _maxVideoBytes) {
        setState(() {
          _videoError =
              'Video vượt quá giới hạn 50MB (${_formatFileSize(bytes.lengthInBytes)}). Vui lòng chọn video ngắn hơn.';
        });
        return;
      }

      final rawName = picked.name.trim().isNotEmpty
          ? picked.name.trim()
          : 'unbox_video.mp4';
      final lower = rawName.toLowerCase();
      final hasKnownExtension = lower.contains('.');
      final isAllowedVideoExt = lower.endsWith('.mp4') ||
          lower.endsWith('.mov') ||
          lower.endsWith('.webm') ||
          lower.endsWith('.m4v');

      if (hasKnownExtension && !isAllowedVideoExt) {
        setState(() {
          _videoError =
              'Định dạng video không hỗ trợ. Vui lòng chọn tệp MP4, MOV hoặc WEBM.';
        });
        return;
      }

      setState(() {
        _selectedVideo = DisputeUploadFile(
          bytes: bytes,
          fileName: _ensureVideoFileName(rawName),
        );
        _videoError = null;
      });
    } catch (e) {
      if (mounted) {
        setState(() {
          _videoError = 'Không thể chọn video từ thiết bị. Vui lòng thử lại.';
        });
      }
    } finally {
      if (mounted) {
        setState(() => _isPickingVideo = false);
      }
    }
  }

  Future<void> _pickDefectImage() async {
    if (_isPickingImage ||
        _submittingGuard ||
        _extraImages.length >= _maxExtraImages) {
      return;
    }

    setState(() => _isPickingImage = true);
    try {
      final XFile? picked = await _picker.pickImage(
        source: ImageSource.gallery,
        imageQuality: 85,
        maxWidth: 1600,
      );
      if (picked == null) return;

      final bytes = await picked.readAsBytes();
      if (!mounted) return;

      if (bytes.isEmpty) return;
      if (bytes.lengthInBytes > _maxImageBytes) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            backgroundColor: AppColors.priceCrimson,
            content: Text('Ảnh chụp vượt quá 5MB. Vui lòng chọn ảnh nhỏ hơn.'),
          ),
        );
        return;
      }

      final rawName = picked.name.trim().isNotEmpty
          ? picked.name.trim()
          : 'defect_${_extraImages.length + 1}.jpg';

      setState(() {
        _extraImages.add(DisputeUploadFile(bytes: bytes, fileName: rawName));
      });
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            backgroundColor: AppColors.priceCrimson,
            content: Text('Không thể chọn ảnh từ thiết bị.'),
          ),
        );
      }
    } finally {
      if (mounted) {
        setState(() => _isPickingImage = false);
      }
    }
  }

  bool _validateForm() {
    String? rErr;
    String? dErr;
    String? vErr;

    if (_selectedReasonCode == null || _selectedReasonCode!.isEmpty) {
      rErr = 'Vui lòng chọn 1 lý do khiếu nại.';
    }
    if (_descController.text.trim().length < 10) {
      dErr = 'Vui lòng nhập mô tả chi tiết (tối thiểu 10 ký tự).';
    }
    if (_selectedVideo == null) {
      vErr = 'Vui lòng tải lên video mở hàng (unbox) để xác minh yêu cầu.';
    }

    setState(() {
      _reasonError = rErr;
      _descError = dErr;
      _videoError = vErr;
    });

    return rErr == null && dErr == null && vErr == null;
  }

  Future<void> _handleSubmit() async {
    if (_submittingGuard) return;
    if (!_validateForm()) return;

    setState(() => _submittingGuard = true);
    try {
      final vm = ref.read(disputeViewModelProvider);
      final dispute = await vm.openDispute(
        orderId: widget.orderId,
        reasonCategory: _selectedReasonCode!,
        description: _descController.text.trim(),
        videoFile: _selectedVideo,
        imageFiles: List<DisputeUploadFile>.from(_extraImages),
      );

      if (!mounted) return;

      if (dispute != null) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            backgroundColor: AppColors.pineDeep,
            duration: Duration(seconds: 4),
            content: Text(
              'Đã gửi yêu cầu Trả hàng / Hoàn tiền thành công! Yêu cầu của bạn đang được xử lý.',
            ),
          ),
        );
        Navigator.of(context).pop(dispute);
      }
    } finally {
      if (mounted) {
        setState(() => _submittingGuard = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(disputeViewModelProvider);
    final bool isBusy = _submittingGuard || vm.isSubmitting;

    return Scaffold(
      backgroundColor: AppColors.canvasParchment,
      appBar: AppBar(
        backgroundColor: AppColors.canvasParchment,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        title: Text(
          'Yêu cầu Trả hàng / Hoàn tiền',
          style: AppTypography.headingMedium.copyWith(fontSize: 18),
        ),
      ),
      bottomNavigationBar: _buildStickySubmitBar(isBusy),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // 1. Order Summary Card
              _buildOrderSummaryCard(),
              const SizedBox(height: 16),

              // 2. Reason Category Selection (Mandatory)
              _buildSectionCard(
                title: 'Lý do khiếu nại',
                requiredBadge: true,
                subtitle: 'Chọn lý do phù hợp nhất với vấn đề bạn gặp phải',
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: _reasonOptions.map((opt) {
                        final bool isSelected =
                            _selectedReasonCode == opt.code;
                        return InkWell(
                          borderRadius: DesignTokens.borderRadiusMd,
                          onTap: isBusy
                              ? null
                              : () {
                                  setState(() {
                                    _selectedReasonCode = opt.code;
                                    _reasonError = null;
                                  });
                                },
                          child: AnimatedContainer(
                            duration: const Duration(milliseconds: 160),
                            padding: const EdgeInsets.symmetric(
                              horizontal: 12,
                              vertical: 10,
                            ),
                            decoration: BoxDecoration(
                              color: isSelected
                                  ? AppColors.pineDeep
                                  : AppColors.surfaceWarm,
                              borderRadius: DesignTokens.borderRadiusMd,
                              border: Border.all(
                                color: isSelected
                                    ? AppColors.pineDeep
                                    : AppColors.borderWarm,
                                width: isSelected ? 1.4 : 1,
                              ),
                            ),
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Icon(
                                  isSelected
                                      ? Icons.check_circle_rounded
                                      : opt.icon,
                                  size: 16,
                                  color: isSelected
                                      ? Colors.white
                                      : AppColors.pineDeep,
                                ),
                                const SizedBox(width: 7),
                                Flexible(
                                  child: Text(
                                    opt.label,
                                    style: TextStyle(
                                      fontSize: 12.5,
                                      fontWeight: isSelected
                                          ? FontWeight.w700
                                          : FontWeight.w600,
                                      color: isSelected
                                          ? Colors.white
                                          : AppColors.textCharcoal,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        );
                      }).toList(),
                    ),
                    if (_reasonError != null) ...[
                      const SizedBox(height: 8),
                      _buildFieldError(_reasonError!),
                    ],
                  ],
                ),
              ),
              const SizedBox(height: 16),

              // 3. Detailed Description (Mandatory, >= 10 chars)
              _buildSectionCard(
                title: 'Mô tả chi tiết',
                requiredBadge: true,
                subtitle: 'Tối thiểu 10 ký tự để hỗ trợ xác minh nhanh chóng',
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    TextFormField(
                      key: const Key('input_return_refund_description'),
                      controller: _descController,
                      enabled: !isBusy,
                      maxLines: 4,
                      maxLength: 2000,
                      style: AppTypography.bodySmall.copyWith(
                        fontSize: 13.5,
                        color: AppColors.textCharcoal,
                        height: 1.45,
                      ),
                      decoration: InputDecoration(
                        filled: true,
                        fillColor: AppColors.surfaceWarm,
                        hintText:
                            'Mô tả rõ tình trạng sản phẩm nhận được, lỗi rách/ố bẩn, sai size hoặc khác biệt so với mô tả của shop...',
                        hintStyle: AppTypography.bodySmall.copyWith(
                          color: AppColors.textMuted,
                          fontSize: 12.5,
                        ),
                        counterStyle: AppTypography.caption.copyWith(
                          color: AppColors.textMuted,
                        ),
                        contentPadding: const EdgeInsets.all(14),
                        border: OutlineInputBorder(
                          borderRadius: DesignTokens.borderRadiusMd,
                          borderSide:
                              const BorderSide(color: AppColors.borderWarm),
                        ),
                        enabledBorder: OutlineInputBorder(
                          borderRadius: DesignTokens.borderRadiusMd,
                          borderSide: BorderSide(
                            color: _descError != null
                                ? AppColors.priceCrimson
                                : AppColors.borderWarm,
                          ),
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
                    if (_descError != null) ...[
                      const SizedBox(height: 4),
                      _buildFieldError(_descError!),
                    ],
                  ],
                ),
              ),
              const SizedBox(height: 16),

              // 4. Unboxing Video Upload (Mandatory) + Optional Defect Photos
              _buildSectionCard(
                title: 'Video mở hàng (unbox)',
                requiredBadge: true,
                subtitle:
                    'Định dạng MP4, MOV hoặc WEBM (tối đa 50MB). Quay liền mạch từ lúc nguyên kiện.',
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (_selectedVideo == null)
                      _buildVideoPickerEmptyBox(isBusy)
                    else
                      _buildSelectedVideoCard(_selectedVideo!, isBusy),
                    if (_videoError != null) ...[
                      const SizedBox(height: 8),
                      _buildFieldError(_videoError!),
                    ],
                    const SizedBox(height: 18),
                    const Divider(height: 1, color: AppColors.borderSubtle),
                    const SizedBox(height: 14),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                'Ảnh chụp lỗi bổ sung (Không bắt buộc)',
                                style: AppTypography.labelStrong.copyWith(
                                  fontSize: 13,
                                  color: AppColors.textCharcoal,
                                ),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                'Đính kèm cận cảnh vị trí lỗi nếu có (tối đa $_maxExtraImages ảnh)',
                                style: AppTypography.caption.copyWith(
                                  color: AppColors.textMuted,
                                ),
                              ),
                            ],
                          ),
                        ),
                        Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 8,
                            vertical: 3,
                          ),
                          decoration: BoxDecoration(
                            color: AppColors.creamBadgeSoft,
                            borderRadius: DesignTokens.borderRadiusFull,
                          ),
                          child: Text(
                            '${_extraImages.length}/$_maxExtraImages',
                            style: AppTypography.caption.copyWith(
                              fontWeight: FontWeight.w700,
                              color: AppColors.creamBadgeText,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 10,
                      runSpacing: 10,
                      children: [
                        ..._extraImages.asMap().entries.map((entry) {
                          final idx = entry.key;
                          final img = entry.value;
                          return Stack(
                            children: [
                              ClipRRect(
                                borderRadius: DesignTokens.borderRadiusMd,
                                child: Container(
                                  width: 74,
                                  height: 74,
                                  decoration: BoxDecoration(
                                    border:
                                        Border.all(color: AppColors.borderWarm),
                                    borderRadius: DesignTokens.borderRadiusMd,
                                  ),
                                  child: Image.memory(
                                    img.bytes,
                                    fit: BoxFit.cover,
                                    errorBuilder: (_, _, _) => const Center(
                                      child: Icon(
                                        Icons.image_outlined,
                                        color: AppColors.textMuted,
                                      ),
                                    ),
                                  ),
                                ),
                              ),
                              Positioned(
                                top: 4,
                                right: 4,
                                child: InkWell(
                                  onTap: isBusy
                                      ? null
                                      : () => setState(
                                          () => _extraImages.removeAt(idx),
                                        ),
                                  child: Container(
                                    padding: const EdgeInsets.all(3),
                                    decoration: const BoxDecoration(
                                      color: AppColors.textCharcoal,
                                      shape: BoxShape.circle,
                                    ),
                                    child: const Icon(
                                      Icons.close,
                                      size: 12,
                                      color: Colors.white,
                                    ),
                                  ),
                                ),
                              ),
                            ],
                          );
                        }),
                        if (_extraImages.length < _maxExtraImages)
                          InkWell(
                            borderRadius: DesignTokens.borderRadiusMd,
                            onTap: (isBusy || _isPickingImage)
                                ? null
                                : _pickDefectImage,
                            child: Container(
                              width: 74,
                              height: 74,
                              decoration: BoxDecoration(
                                color: AppColors.surfaceWarm,
                                borderRadius: DesignTokens.borderRadiusMd,
                                border: Border.all(color: AppColors.borderWarm),
                              ),
                              child: _isPickingImage
                                  ? const Center(
                                      child: SizedBox(
                                        width: 18,
                                        height: 18,
                                        child: CircularProgressIndicator(
                                          strokeWidth: 2,
                                          color: AppColors.pineDeep,
                                        ),
                                      ),
                                    )
                                  : const Column(
                                      mainAxisAlignment:
                                          MainAxisAlignment.center,
                                      children: [
                                        Icon(
                                          Icons.add_photo_alternate_outlined,
                                          size: 20,
                                          color: AppColors.pineDeep,
                                        ),
                                        SizedBox(height: 3),
                                        Text(
                                          'Thêm ảnh',
                                          style: TextStyle(
                                            fontSize: 10.5,
                                            fontWeight: FontWeight.w700,
                                            color: AppColors.pineDeep,
                                          ),
                                        ),
                                      ],
                                    ),
                            ),
                          ),
                      ],
                    ),
                  ],
                ),
              ),

              if (vm.submitErrorMessage != null) ...[
                const SizedBox(height: 14),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 12,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.priceCrimsonSoft,
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(color: AppColors.priceCrimsonBorder),
                  ),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Icon(
                        Icons.error_outline_rounded,
                        size: 18,
                        color: AppColors.priceCrimson,
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          vm.submitErrorMessage!,
                          style: AppTypography.bodySmall.copyWith(
                            color: AppColors.priceCrimson,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildOrderSummaryCard() {
    if (_isLoadingOrder && _order == null) {
      return Container(
        padding: const EdgeInsets.all(20),
        decoration: BoxDecoration(
          color: AppColors.surfaceCard,
          borderRadius: DesignTokens.borderRadiusLg,
          border: Border.all(color: AppColors.borderWarm),
        ),
        child: const Center(
          child: SizedBox(
            width: 22,
            height: 22,
            child: CircularProgressIndicator(
              strokeWidth: 2,
              color: AppColors.pineDeep,
            ),
          ),
        ),
      );
    }

    final order = _order;
    final firstItem =
        (order != null && order.items.isNotEmpty) ? order.items.first : null;
    final int extraCount =
        (order != null && order.items.length > 1) ? order.items.length - 1 : 0;

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                Icons.receipt_long_rounded,
                size: 16,
                color: AppColors.pineDeep,
              ),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  order != null
                      ? 'Đơn hàng ${order.orderCode}'
                      : 'Đơn hàng #${widget.orderId}',
                  style: AppTypography.labelStrong.copyWith(
                    fontSize: 13,
                    color: AppColors.pineDeep,
                  ),
                ),
              ),
              if (order != null && order.shopName.isNotEmpty)
                Text(
                  order.shopName,
                  style: AppTypography.caption.copyWith(
                    color: AppColors.textMuted,
                    fontWeight: FontWeight.w600,
                  ),
                ),
            ],
          ),
          const SizedBox(height: 10),
          const Divider(height: 1, color: AppColors.borderSubtle),
          const SizedBox(height: 10),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ClipRRect(
                borderRadius: DesignTokens.borderRadiusMd,
                child: Container(
                  width: 64,
                  height: 64,
                  color: AppColors.surfaceWarm,
                  child: _buildProductThumbnail(firstItem?.primaryImageUrl),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      firstItem?.productTitle ?? 'Sản phẩm trong đơn hàng',
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.bodySmall.copyWith(
                        fontWeight: FontWeight.w700,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                    if (extraCount > 0) ...[
                      const SizedBox(height: 3),
                      Text(
                        'và $extraCount sản phẩm khác',
                        style: AppTypography.caption.copyWith(
                          color: AppColors.textMuted,
                        ),
                      ),
                    ],
                    const SizedBox(height: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 5,
                      ),
                      decoration: BoxDecoration(
                        color: AppColors.priceCrimsonSoft,
                        borderRadius: DesignTokens.borderRadiusSm,
                        border:
                            Border.all(color: AppColors.priceCrimsonBorder),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            'Hoàn dự kiến: ',
                            style: AppTypography.caption.copyWith(
                              color: AppColors.textCharcoal,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                          Text(
                            order != null
                                ? VndFormatter.format(order.totalAmount)
                                : '—',
                            style: AppTypography.bodySmall.copyWith(
                              color: AppColors.priceCrimson,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildProductThumbnail(String? rawUrl) {
    const fallback = Center(
      child: Icon(
        Icons.inventory_2_outlined,
        size: 24,
        color: AppColors.textMuted,
      ),
    );

    final normalized = ProductImageResolver.normalizeImageUrl(rawUrl);
    if (normalized == null ||
        ProductImageResolver.isGenericOrBrokenUrl(normalized)) {
      return fallback;
    }

    if (ProductImageResolver.isLocalAsset(normalized)) {
      return Image.asset(
        normalized,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => fallback,
      );
    }

    return CachedNetworkImage(
      imageUrl: normalized,
      fit: BoxFit.cover,
      errorWidget: (_, _, _) => fallback,
    );
  }

  Widget _buildVideoPickerEmptyBox(bool isBusy) {
    return InkWell(
      key: const Key('btn_pick_unboxing_video'),
      borderRadius: DesignTokens.borderRadiusMd,
      onTap: (isBusy || _isPickingVideo) ? null : _pickUnboxingVideo,
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 20),
        decoration: BoxDecoration(
          color: AppColors.surfaceWarm,
          borderRadius: DesignTokens.borderRadiusMd,
          border: Border.all(
            color: _videoError != null
                ? AppColors.priceCrimson
                : AppColors.pineDeep.withValues(alpha: 0.35),
            width: 1.3,
          ),
        ),
        child: _isPickingVideo
            ? const Column(
                children: [
                  SizedBox(
                    width: 24,
                    height: 24,
                    child: CircularProgressIndicator(
                      strokeWidth: 2.2,
                      color: AppColors.pineDeep,
                    ),
                  ),
                  SizedBox(height: 10),
                  Text(
                    'Đang đọc tệp video...',
                    style: TextStyle(
                      fontSize: 12.5,
                      fontWeight: FontWeight.w600,
                      color: AppColors.pineDeep,
                    ),
                  ),
                ],
              )
            : Column(
                children: [
                  Container(
                    width: 48,
                    height: 48,
                    decoration: BoxDecoration(
                      color: AppColors.verifiedLeafBg,
                      shape: BoxShape.circle,
                      border: Border.all(
                        color: AppColors.pineDeep.withValues(alpha: 0.2),
                      ),
                    ),
                    child: const Icon(
                      Icons.video_call_rounded,
                      color: AppColors.pineDeep,
                      size: 26,
                    ),
                  ),
                  const SizedBox(height: 10),
                  Text(
                    'Tải lên video mở hàng (MP4, MOV, WEBM)',
                    textAlign: TextAlign.center,
                    style: AppTypography.labelStrong.copyWith(
                      fontSize: 13.5,
                      color: AppColors.pineDeep,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    'Bấm để chọn video từ thiết bị của bạn (tối đa 50MB)',
                    textAlign: TextAlign.center,
                    style: AppTypography.caption.copyWith(
                      color: AppColors.textMuted,
                    ),
                  ),
                ],
              ),
      ),
    );
  }

  Widget _buildSelectedVideoCard(DisputeUploadFile video, bool isBusy) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.verifiedLeafBg,
        borderRadius: DesignTokens.borderRadiusMd,
        border: Border.all(
          color: AppColors.verifiedLeaf.withValues(alpha: 0.38),
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(
                  color: AppColors.pineDeep,
                  borderRadius: DesignTokens.borderRadiusMd,
                ),
                child: const Icon(
                  Icons.play_circle_filled_rounded,
                  color: Colors.white,
                  size: 26,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      video.fileName,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.labelStrong.copyWith(
                        fontSize: 13,
                        color: AppColors.pineDeep,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Row(
                      children: [
                        Text(
                          _formatFileSize(video.sizeInBytes),
                          style: AppTypography.caption.copyWith(
                            color: AppColors.textMuted,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        const SizedBox(width: 8),
                        const Icon(
                          Icons.check_circle_rounded,
                          size: 13,
                          color: AppColors.verifiedLeaf,
                        ),
                        const SizedBox(width: 3),
                        Text(
                          'Đã sẵn sàng',
                          style: AppTypography.caption.copyWith(
                            color: AppColors.verifiedLeaf,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            mainAxisAlignment: MainAxisAlignment.end,
            children: [
              OutlinedButton.icon(
                onPressed: isBusy ? null : _pickUnboxingVideo,
                icon: const Icon(Icons.swap_horiz_rounded, size: 15),
                label: const Text('Chọn lại'),
                style: OutlinedButton.styleFrom(
                  foregroundColor: AppColors.pineDeep,
                  side: const BorderSide(color: AppColors.pineDeep),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 6,
                  ),
                  minimumSize: const Size(0, 32),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  shape: const StadiumBorder(),
                  textStyle: const TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
              const SizedBox(width: 8),
              OutlinedButton.icon(
                onPressed: isBusy
                    ? null
                    : () => setState(() => _selectedVideo = null),
                icon: const Icon(Icons.delete_outline_rounded, size: 15),
                label: const Text('Xóa'),
                style: OutlinedButton.styleFrom(
                  foregroundColor: AppColors.priceCrimson,
                  side: const BorderSide(color: AppColors.priceCrimson),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 6,
                  ),
                  minimumSize: const Size(0, 32),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  shape: const StadiumBorder(),
                  textStyle: const TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildSectionCard({
    required String title,
    required Widget child,
    bool requiredBadge = false,
    String? subtitle,
  }) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: DesignTokens.borderRadiusLg,
        border: Border.all(color: AppColors.borderWarm),
        boxShadow: DesignTokens.cardElevation,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Text(
                title,
                style: AppTypography.headingSmall.copyWith(
                  fontSize: 14.5,
                  color: AppColors.pineDeep,
                ),
              ),
              if (requiredBadge) ...[
                const SizedBox(width: 6),
                const Text(
                  '*',
                  style: TextStyle(
                    color: AppColors.priceCrimson,
                    fontWeight: FontWeight.w800,
                    fontSize: 15,
                  ),
                ),
              ],
            ],
          ),
          if (subtitle != null) ...[
            const SizedBox(height: 3),
            Text(
              subtitle,
              style: AppTypography.caption.copyWith(
                color: AppColors.textMuted,
              ),
            ),
          ],
          const SizedBox(height: 12),
          child,
        ],
      ),
    );
  }

  Widget _buildFieldError(String message) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Icon(
          Icons.info_outline_rounded,
          size: 14,
          color: AppColors.priceCrimson,
        ),
        const SizedBox(width: 5),
        Expanded(
          child: Text(
            message,
            style: const TextStyle(
              fontSize: 11.5,
              fontWeight: FontWeight.w600,
              color: AppColors.priceCrimson,
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildStickySubmitBar(bool isBusy) {
    return Container(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
      decoration: const BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
        border: Border(top: BorderSide(color: AppColors.borderWarm)),
        boxShadow: DesignTokens.bottomNavElevation,
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          width: double.infinity,
          height: 48,
          child: ElevatedButton.icon(
            key: const Key('btn_submit_return_refund'),
            onPressed: isBusy ? null : _handleSubmit,
            icon: isBusy
                ? const SizedBox(
                    width: 18,
                    height: 18,
                    child: CircularProgressIndicator(
                      strokeWidth: 2.2,
                      color: Colors.white,
                    ),
                  )
                : const Icon(Icons.assignment_return_outlined, size: 19),
            label: Text(
              isBusy
                  ? 'Đang tải video & gửi yêu cầu...'
                  : 'Gửi yêu cầu Trả hàng / Hoàn tiền',
              style: const TextStyle(
                fontWeight: FontWeight.w800,
                fontSize: 14,
              ),
            ),
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.priceCrimson,
              foregroundColor: Colors.white,
              disabledBackgroundColor:
                  AppColors.priceCrimson.withValues(alpha: 0.55),
              disabledForegroundColor: Colors.white,
              elevation: 0,
              shape: const StadiumBorder(),
            ),
          ),
        ),
      ),
    );
  }
}
