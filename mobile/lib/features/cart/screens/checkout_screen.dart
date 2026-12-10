import 'dart:async';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/error/api_exception.dart';
import '../../../core/router/app_routes.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/theme/design_tokens.dart';
import '../../../core/utils/product_image_resolver.dart';
import '../../../core/utils/vnd_formatter.dart';
import '../../../core/widgets/condition_badge.dart';
import '../../../core/widgets/state_feedback_views.dart';
import '../../catalog/viewmodels/product_detail_view_model.dart';
import '../../orders/utils/inventory_refresh_helper.dart';
import '../../profile/models/user_address_model.dart';
import '../../profile/repositories/address_repository.dart';
import '../models/cart_item_model.dart';
import '../models/checkout_preview_model.dart';
import '../models/payment_session_model.dart';
import '../viewmodels/cart_view_model.dart';
import '../viewmodels/checkout_view_model.dart';

/// Unified Checkout Screen ("Thanh toán") with 7 ordered sections and in-place quick payment.
class CheckoutScreen extends ConsumerStatefulWidget {
  final String source;
  final List<int>? cartItemIds;
  final int? productId;
  final int? auctionId;
  final int? quantity;

  const CheckoutScreen({
    super.key,
    this.source = 'CART',
    this.cartItemIds,
    this.productId,
    this.auctionId,
    this.quantity,
  });

  @override
  ConsumerState<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends ConsumerState<CheckoutScreen> {
  static const String _outOfStockRefreshedResult = 'OUT_OF_STOCK_REFRESHED';

  final TextEditingController _noteController = TextEditingController();
  final TextEditingController _voucherController = TextEditingController();
  bool _isPlaceOrderLocked = false;

  List<int>? _resolveCheckoutCartItemIds() {
    final passedIds = widget.cartItemIds
        ?.where((id) => id != 0)
        .toSet()
        .toList();
    if (passedIds != null && passedIds.isNotEmpty) {
      return passedIds;
    }
    if (widget.source.trim().toUpperCase() == 'CART') {
      final selectedFromCart = ref
          .read(cartViewModelProvider)
          .selectedItemIds
          .where((id) => id != 0)
          .toSet()
          .toList();
      if (selectedFromCart.isNotEmpty) {
        return selectedFromCart;
      }
    }
    return null;
  }

  @override
  void initState() {
    super.initState();

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final vm = ref.read(checkoutViewModelProvider);
      vm.resetIdempotencyKey();
      vm.loadCheckoutPreview(
        source: widget.source,
        cartItemIds: _resolveCheckoutCartItemIds(),
        productId: widget.productId,
        auctionId: widget.auctionId,
        quantity: widget.quantity,
      );
    });
  }

  @override
  void didUpdateWidget(covariant CheckoutScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    final hasChangedItems =
        oldWidget.source != widget.source ||
        oldWidget.productId != widget.productId ||
        oldWidget.auctionId != widget.auctionId ||
        oldWidget.quantity != widget.quantity ||
        !_areIntListsEqual(oldWidget.cartItemIds, widget.cartItemIds);

    if (hasChangedItems) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        final vm = ref.read(checkoutViewModelProvider);
        vm.resetIdempotencyKey();
        vm.loadCheckoutPreview(
          source: widget.source,
          cartItemIds: _resolveCheckoutCartItemIds(),
          productId: widget.productId,
          auctionId: widget.auctionId,
          quantity: widget.quantity,
        );
      });
    }
  }

  bool _areIntListsEqual(List<int>? a, List<int>? b) {
    if (identical(a, b)) return true;
    if (a == null || b == null) return a == b;
    if (a.length != b.length) return false;
    for (int i = 0; i < a.length; i++) {
      if (a[i] != b[i]) return false;
    }
    return true;
  }

  @override
  void dispose() {
    _noteController.dispose();
    _voucherController.dispose();
    super.dispose();
  }

  static const Color _shopeeCanvasBg = Color(0xFFF5F6F5);
  static const Color _thinDividerColor = Color(0xFFEEEEEE);

  @override
  Widget build(BuildContext context) {
    final vm = ref.watch(checkoutViewModelProvider);

    return Scaffold(
      backgroundColor: _shopeeCanvasBg,
      appBar: AppBar(
        backgroundColor: AppColors.surfaceCard,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        titleSpacing: 4,
        bottom: const PreferredSize(
          preferredSize: Size.fromHeight(1),
          child: Divider(height: 1, thickness: 1, color: _thinDividerColor),
        ),
        leading: IconButton(
          icon: const Icon(
            Icons.arrow_back_rounded,
            color: AppColors.textCharcoal,
          ),
          onPressed: () => context.pop(),
        ),
        title: Text(
          'Thanh toán',
          style: AppTypography.headingSmall.copyWith(
            fontSize: 17.5,
            fontWeight: FontWeight.w800,
            color: AppColors.textCharcoal,
          ),
        ),
      ),
      bottomNavigationBar: vm.state.maybeWhen(
        success: (preview) => _buildBottomActionBar(preview, vm),
        orElse: () => null,
      ),
      body: SafeArea(
        child: vm.state.when(
          initial: () => _buildLoading(),
          loading: () => _buildLoading(),
          error: (msg, err) => RetroErrorRetryView(
            errorMessage: msg,
            onRetry: () => ref
                .read(checkoutViewModelProvider)
                .loadCheckoutPreview(
                  source: widget.source,
                  cartItemIds: _resolveCheckoutCartItemIds(),
                  productId: widget.productId,
                  auctionId: widget.auctionId,
                  quantity: widget.quantity,
                ),
          ),
          empty: (msg) => RetroEmptyStateView(
            title: 'Không có sản phẩm',
            message: msg ?? 'Không tìm thấy sản phẩm hợp lệ để thanh toán.',
            actionLabel: 'Quay lại',
            onAction: () => context.pop(),
          ),
          success: (preview) => _buildCheckoutBody(preview, vm),
        ),
      ),
    );
  }

  Widget _buildLoading() {
    return const Center(
      child: CircularProgressIndicator(color: AppColors.accent),
    );
  }

  Widget _buildFlatCard({required Widget child}) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: BorderRadius.circular(12),
      ),
      clipBehavior: Clip.antiAlias,
      child: child,
    );
  }

  Widget _buildThinDivider() {
    return const Divider(
      height: 1,
      thickness: 1,
      color: _thinDividerColor,
    );
  }

  /// Compact 3-card Shopee-style Checkout layout with 8px vertical gaps & 12px horizontal padding.
  Widget _buildCheckoutBody(
    CheckoutPreviewModel preview,
    CheckoutViewModel vm,
  ) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(12, 8, 12, 16),
      children: [
        // Card 1 — Địa chỉ nhận hàng
        _buildAddressCard(vm),
        const SizedBox(height: 8),

        // Card 2 — Cụm Đơn hàng hợp nhất (Sản phẩm, Ghi chú, Voucher, Vận chuyển, Tổng số tiền)
        _buildUnifiedOrderCard(preview, vm),
        const SizedBox(height: 8),

        // Card 3 — Gộp Phương thức thanh toán & Chi tiết thanh toán
        _buildPaymentAndSummaryCard(preview, vm),
      ],
    );
  }

  // ===========================================================================
  // CARD 1 — ĐỊA CHỈ NHẬN HÀNG
  // ===========================================================================

  Widget _buildAddressCard(CheckoutViewModel vm) {
    final address = vm.selectedAddress;

    return _buildFlatCard(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Icon(
                  Icons.location_on_rounded,
                  color: AppColors.accent,
                  size: 17,
                ),
                const SizedBox(width: 6),
                const Expanded(
                  child: Text(
                    'Địa chỉ nhận hàng',
                    style: TextStyle(
                      fontWeight: FontWeight.w800,
                      fontSize: 13.5,
                      color: AppColors.textCharcoal,
                    ),
                  ),
                ),
                InkWell(
                  key: const Key('btn_change_shipping_address'),
                  onTap: () => _openAddressBottomSheet(vm),
                  borderRadius: BorderRadius.circular(6),
                  child: const Padding(
                    padding: EdgeInsets.symmetric(horizontal: 4, vertical: 2),
                    child: Text(
                      'Thay đổi',
                      style: TextStyle(
                        color: AppColors.accent,
                        fontWeight: FontWeight.w700,
                        fontSize: 12.5,
                      ),
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            address != null
                ? _buildAddressInformation(address)
                : _buildMissingAddress(vm),
          ],
        ),
      ),
    );
  }

  Widget _buildAddressInformation(UserAddressModel address) {
    return Padding(
      padding: const EdgeInsets.only(left: 23),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 6,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(
                address.recipientName,
                style: const TextStyle(
                  fontWeight: FontWeight.w700,
                  fontSize: 13.5,
                  color: AppColors.textCharcoal,
                ),
              ),
              Text(
                '| ${address.recipientPhone}',
                style: AppTypography.bodySmall.copyWith(
                  color: AppColors.textMuted,
                  fontSize: 12.5,
                  fontWeight: FontWeight.w600,
                ),
              ),
              if (address.isDefault)
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 6,
                    vertical: 1.5,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.primarySoft,
                    borderRadius: BorderRadius.circular(4),
                  ),
                  child: const Text(
                    'Mặc định',
                    style: TextStyle(
                      color: AppColors.primary,
                      fontSize: 10,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            address.fullAddress,
            style: AppTypography.bodySmall.copyWith(
              color: AppColors.textMuted,
              fontSize: 12.5,
              height: 1.38,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildMissingAddress(CheckoutViewModel vm) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
      decoration: BoxDecoration(
        color: AppColors.accentSoft,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        children: [
          const Icon(
            Icons.location_off_outlined,
            color: AppColors.accent,
            size: 18,
          ),
          const SizedBox(width: 8),
          const Expanded(
            child: Text(
              'Chưa có địa chỉ nhận hàng. Thêm địa chỉ để đặt đơn.',
              style: TextStyle(
                color: AppColors.textCharcoal,
                fontSize: 12,
                height: 1.3,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          const SizedBox(width: 8),
          SizedBox(
            height: 30,
            child: ElevatedButton(
              onPressed: () =>
                  _openAddressBottomSheet(vm, startWithAddForm: true),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.accent,
                foregroundColor: Colors.white,
                padding: const EdgeInsets.symmetric(horizontal: 12),
                elevation: 0,
                shape: const StadiumBorder(),
              ),
              child: const Text(
                'Thêm mới',
                style: TextStyle(fontWeight: FontWeight.w700, fontSize: 11.5),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _openAddressBottomSheet(
    CheckoutViewModel vm, {
    bool startWithAddForm = false,
  }) async {
    final addressRepo = ref.read(addressRepositoryProvider);
    final selected = await showModalBottomSheet<UserAddressModel>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surfaceCard,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (sheetContext) => _CheckoutAddressBottomSheet(
        addressRepository: addressRepo,
        currentAddressId: vm.selectedAddress?.id,
        startWithAddForm: startWithAddForm,
      ),
    );

    if (!mounted || selected == null) return;
    vm.updateShippingAddress(selected);
  }

  // ===========================================================================
  // CARD 2 — CỤM ĐƠN HÀNG HỢP NHẤT (5 PHẦN NGĂN CÁCH BỞI DIVIDER MẢNH)
  // ===========================================================================

  Widget _buildUnifiedOrderCard(
    CheckoutPreviewModel preview,
    CheckoutViewModel vm,
  ) {
    return _buildFlatCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // Phần 1: Tên shop & danh sách Sản phẩm mua
          _buildProductsSection(preview),
          _buildThinDivider(),

          // Phần 2: Ghi chú cho shop (1 hàng ngang gọn)
          _buildInlineNoteSection(vm),
          _buildThinDivider(),

          // Phần 3: Izi Voucher (1 hàng gọn)
          _buildInlineVoucherSection(vm),
          _buildThinDivider(),

          // Phần 4: Phương thức vận chuyển (mỏng, tiết kiệm chiều cao)
          _buildCompactShippingSection(vm),
          _buildThinDivider(),

          // Phần 5: Tổng số tiền (X sản phẩm) — 1 dòng chốt cuối card
          _buildOrderCardTotalRow(preview, vm),
        ],
      ),
    );
  }

  Widget _buildProductsSection(CheckoutPreviewModel preview) {
    final isAuctionSource = preview.source.toUpperCase() == 'AUCTION';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: preview.orderGroups.asMap().entries.map((groupEntry) {
        final groupIndex = groupEntry.key;
        final group = groupEntry.value;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (groupIndex > 0) _buildThinDivider(),
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 10, 12, 4),
              child: Row(
                children: [
                  const Icon(
                    Icons.storefront_rounded,
                    color: AppColors.primary,
                    size: 16,
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      group.shopName,
                      style: const TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 13.5,
                        color: AppColors.textCharcoal,
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ],
              ),
            ),
            ...group.items.asMap().entries.map((itemEntry) {
              final idx = itemEntry.key;
              final item = itemEntry.value;

              return Column(
                children: [
                  if (idx > 0)
                    const Divider(
                      height: 1,
                      thickness: 1,
                      indent: 12,
                      endIndent: 12,
                      color: _thinDividerColor,
                    ),
                  _buildCheckoutProductRow(
                    item,
                    forceAuctionBadge: isAuctionSource,
                  ),
                ],
              );
            }),
          ],
        );
      }).toList(),
    );
  }

  Widget _buildCheckoutProductRow(
    CartItemModel item, {
    bool forceAuctionBadge = false,
  }) {
    final showAuctionBadge = item.isAuctionItem || forceAuctionBadge;

    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(8),
            child: Container(
              width: 68,
              height: 68,
              color: AppColors.surfaceWarm,
              child: _buildCheckoutItemThumbnail(item.primaryImageUrl),
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  item.title,
                  style: AppTypography.bodySmall.copyWith(
                    fontWeight: FontWeight.w600,
                    fontSize: 13,
                    color: AppColors.textCharcoal,
                    height: 1.3,
                  ),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: 5),
                Wrap(
                  spacing: 6,
                  runSpacing: 4,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    if (showAuctionBadge)
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 6,
                          vertical: 2,
                        ),
                        decoration: BoxDecoration(
                          color: AppColors.primarySoft,
                          borderRadius: BorderRadius.circular(4),
                        ),
                        child: const Text(
                          'Thắng đấu giá',
                          style: TextStyle(
                            color: AppColors.primary,
                            fontSize: 10,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                    ConditionBadge(
                      condition: item.condition,
                      isCompact: true,
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      VndFormatter.format(item.itemSubtotal),
                      style: AppTypography.priceSmall.copyWith(
                        color: AppColors.textCharcoal,
                        fontSize: 14,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    Text(
                      'x${item.quantity}',
                      style: AppTypography.caption.copyWith(
                        color: AppColors.textMuted,
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildCheckoutItemThumbnail(String? rawImageUrl) {
    const Widget placeholder = Center(
      child: Icon(
        Icons.checkroom_outlined,
        color: AppColors.textMuted,
        size: 22,
      ),
    );

    final normalized = ProductImageResolver.normalizeImageUrl(rawImageUrl);
    if (normalized == null ||
        normalized.isEmpty ||
        ProductImageResolver.isGenericOrBrokenUrl(normalized)) {
      return placeholder;
    }

    if (ProductImageResolver.isLocalAsset(normalized)) {
      return Image.asset(
        normalized,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => placeholder,
      );
    }

    return CachedNetworkImage(
      imageUrl: normalized,
      fit: BoxFit.cover,
      placeholder: (_, _) => const Center(
        child: SizedBox(
          width: 16,
          height: 16,
          child: CircularProgressIndicator(
            strokeWidth: 2,
            color: AppColors.accent,
          ),
        ),
      ),
      errorWidget: (_, _, _) => placeholder,
    );
  }

  /// Phần 2: Ghi chú cho shop — 1 hàng ngang mảnh gọn.
  Widget _buildInlineNoteSection(CheckoutViewModel vm) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
      child: Row(
        children: [
          const Text(
            'Lời nhắn cho Shop',
            style: TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: AppColors.textCharcoal,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: TextField(
              key: const Key('input_order_note'),
              controller: _noteController,
              maxLines: 1,
              textAlign: TextAlign.end,
              textInputAction: TextInputAction.done,
              style: AppTypography.bodySmall.copyWith(
                fontSize: 13,
                color: AppColors.textCharcoal,
              ),
              decoration: InputDecoration(
                hintText: 'Lưu ý cho Người bán...',
                hintStyle: AppTypography.bodySmall.copyWith(
                  fontSize: 12.5,
                  color: AppColors.textMuted,
                ),
                border: InputBorder.none,
                enabledBorder: InputBorder.none,
                focusedBorder: InputBorder.none,
                isDense: true,
                contentPadding: const EdgeInsets.symmetric(vertical: 6),
              ),
              onChanged: (value) {
                vm.orderNote = value.trim();
              },
            ),
          ),
        ],
      ),
    );
  }

  /// Phần 3: Izi Voucher — nằm gọn trên 1 hàng + thông báo nhỏ bên dưới nếu có.
  Widget _buildInlineVoucherSection(CheckoutViewModel vm) {
    final appliedCode = vm.appliedVoucherCode;
    final errorMsg = vm.voucherErrorMessage;

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                Icons.confirmation_number_outlined,
                color: AppColors.accent,
                size: 18,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: SizedBox(
                  height: 36,
                  child: TextField(
                    key: const Key('input_izi_voucher'),
                    controller: _voucherController,
                    textCapitalization: TextCapitalization.characters,
                    style: AppTypography.bodySmall.copyWith(
                      fontSize: 12.5,
                      color: AppColors.textCharcoal,
                      fontWeight: FontWeight.w700,
                    ),
                    decoration: InputDecoration(
                      hintText: 'Nhập mã Izi Voucher (VD: IZI30K, FREESHIP)',
                      hintStyle: AppTypography.caption.copyWith(
                        color: AppColors.textMuted,
                        fontSize: 11.5,
                      ),
                      filled: true,
                      fillColor: _shopeeCanvasBg,
                      isDense: true,
                      contentPadding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 9,
                      ),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(8),
                        borderSide: const BorderSide(color: _thinDividerColor),
                      ),
                      enabledBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(8),
                        borderSide: const BorderSide(color: _thinDividerColor),
                      ),
                      focusedBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(8),
                        borderSide: const BorderSide(
                          color: AppColors.primary,
                          width: 1.2,
                        ),
                      ),
                    ),
                    onChanged: (_) => vm.clearVoucherError(),
                    onSubmitted: (value) {
                      FocusScope.of(context).unfocus();
                      vm.applyVoucher(value);
                    },
                  ),
                ),
              ),
              const SizedBox(width: 8),
              SizedBox(
                height: 36,
                child: ElevatedButton(
                  key: const Key('btn_apply_izi_voucher'),
                  onPressed: () {
                    FocusScope.of(context).unfocus();
                    vm.applyVoucher(_voucherController.text);
                  },
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.primary,
                    foregroundColor: Colors.white,
                    elevation: 0,
                    padding: const EdgeInsets.symmetric(horizontal: 12),
                    minimumSize: const Size(0, 36),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(8),
                    ),
                  ),
                  child: const Text(
                    'Áp dụng',
                    style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12),
                  ),
                ),
              ),
            ],
          ),
          if (errorMsg != null) ...[
            const SizedBox(height: 6),
            Padding(
              padding: const EdgeInsets.only(left: 26),
              child: Text(
                errorMsg,
                style: AppTypography.caption.copyWith(
                  color: AppColors.accent,
                  fontSize: 11.5,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          ],
          if (appliedCode != null) ...[
            const SizedBox(height: 6),
            Padding(
              padding: const EdgeInsets.only(left: 26),
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
                decoration: BoxDecoration(
                  color: AppColors.primarySoft,
                  borderRadius: BorderRadius.circular(6),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(
                      Icons.check_circle_rounded,
                      size: 14,
                      color: AppColors.primary,
                    ),
                    const SizedBox(width: 5),
                    Flexible(
                      child: Text(
                        'Đã áp dụng $appliedCode (-${VndFormatter.format(vm.effectiveDiscountAmount)})',
                        style: AppTypography.caption.copyWith(
                          color: AppColors.primary,
                          fontWeight: FontWeight.w700,
                          fontSize: 11.5,
                        ),
                      ),
                    ),
                    const SizedBox(width: 6),
                    InkWell(
                      key: const Key('btn_clear_izi_voucher'),
                      onTap: () {
                        _voucherController.clear();
                        vm.clearVoucher();
                      },
                      child: const Icon(
                        Icons.close_rounded,
                        size: 15,
                        color: AppColors.primary,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }

  /// Phần 4: Phương thức vận chuyển — mỏng, tiết kiệm chiều cao.
  Widget _buildCompactShippingSection(CheckoutViewModel vm) {
    final isFast =
        vm.selectedShippingMethod == CheckoutViewModel.shippingMethodFast;
    final isExpress =
        vm.selectedShippingMethod == CheckoutViewModel.shippingMethodExpress;

    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            children: [
              Icon(
                Icons.local_shipping_outlined,
                color: AppColors.primary,
                size: 16,
              ),
              SizedBox(width: 6),
              Text(
                'Phương thức vận chuyển',
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w700,
                  color: AppColors.textCharcoal,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          _buildCompactRadioTile(
            optionKey: const Key('shipping_method_fast'),
            title: 'Nhanh',
            subtitle: 'Dự kiến 2–3 ngày',
            trailingText: VndFormatter.format(CheckoutViewModel.shippingFeeFast),
            isSelected: isFast,
            onTap: () => vm.selectShippingMethod(
              CheckoutViewModel.shippingMethodFast,
            ),
          ),
          const SizedBox(height: 6),
          _buildCompactRadioTile(
            optionKey: const Key('shipping_method_express'),
            title: 'Hỏa tốc',
            subtitle: 'Nhận trong ngày',
            trailingText: VndFormatter.format(
              CheckoutViewModel.shippingFeeExpress,
            ),
            isSelected: isExpress,
            onTap: () => vm.selectShippingMethod(
              CheckoutViewModel.shippingMethodExpress,
            ),
          ),
        ],
      ),
    );
  }

  /// Phần 5: Tổng số tiền (X sản phẩm) — 1 dòng chốt cuối card Đơn hàng.
  Widget _buildOrderCardTotalRow(
    CheckoutPreviewModel preview,
    CheckoutViewModel vm,
  ) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 11),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            'Tổng số tiền (${preview.itemsCount} sản phẩm)',
            style: const TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: AppColors.textCharcoal,
            ),
          ),
          Text(
            VndFormatter.format(vm.effectiveGrandTotal),
            style: AppTypography.priceSmall.copyWith(
              color: AppColors.accent,
              fontSize: 15,
              fontWeight: FontWeight.w800,
            ),
          ),
        ],
      ),
    );
  }

  // ===========================================================================
  // CARD 3 — GỘP PHƯƠNG THỨC THANH TOÁN & CHI TIẾT THANH TOÁN
  // ===========================================================================

  Widget _buildPaymentAndSummaryCard(
    CheckoutPreviewModel preview,
    CheckoutViewModel vm,
  ) {
    final current = vm.selectedPaymentMethod;
    final subtotal = preview.totalItemSubtotal;
    final shippingFee = vm.effectiveShippingFee;
    final protectionFee = preview.totalBuyerProtectionFee;
    final discountAmount = vm.effectiveDiscountAmount;
    final grandTotal = vm.effectiveGrandTotal;

    return _buildFlatCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // Nửa trên: Phương thức thanh toán
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Row(
                  children: [
                    Icon(
                      Icons.account_balance_wallet_outlined,
                      color: AppColors.primary,
                      size: 16,
                    ),
                    SizedBox(width: 6),
                    Text(
                      'Phương thức thanh toán',
                      style: TextStyle(
                        fontSize: 13.5,
                        fontWeight: FontWeight.w800,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                _buildCompactRadioTile(
                  optionKey: const Key('payment_method_vnpay'),
                  leadingIcon: Icons.qr_code_scanner_rounded,
                  title: 'VN-Pay',
                  isSelected: current == CheckoutViewModel.paymentMethodVnPay,
                  onTap: () => vm.selectPaymentMethod(
                    CheckoutViewModel.paymentMethodVnPay,
                  ),
                ),
                const SizedBox(height: 6),
                _buildCompactRadioTile(
                  optionKey: const Key('payment_method_bank_transfer'),
                  leadingIcon: Icons.account_balance_outlined,
                  title: 'Ngân hàng',
                  isSelected:
                      current == CheckoutViewModel.paymentMethodBankTransfer,
                  onTap: () => vm.selectPaymentMethod(
                    CheckoutViewModel.paymentMethodBankTransfer,
                  ),
                ),
                const SizedBox(height: 6),
                _buildCompactRadioTile(
                  optionKey: const Key('payment_method_cod'),
                  leadingIcon: Icons.payments_outlined,
                  title: 'Thanh toán khi nhận hàng (COD)',
                  isSelected: current == CheckoutViewModel.paymentMethodCod,
                  onTap: () => vm.selectPaymentMethod(
                    CheckoutViewModel.paymentMethodCod,
                  ),
                ),
              ],
            ),
          ),

          _buildThinDivider(),

          // Nửa dưới: Chi tiết thanh toán
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Row(
                  children: [
                    Icon(
                      Icons.receipt_long_outlined,
                      color: AppColors.primary,
                      size: 16,
                    ),
                    SizedBox(width: 6),
                    Text(
                      'Chi tiết thanh toán',
                      style: TextStyle(
                        fontSize: 13.5,
                        fontWeight: FontWeight.w800,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                _buildSummaryRow(
                  label: 'Tiền hàng',
                  value: VndFormatter.format(subtotal),
                ),
                const SizedBox(height: 7),
                _buildSummaryRow(
                  label: 'Phí vận chuyển',
                  value: VndFormatter.format(shippingFee),
                ),
                if (protectionFee > 0) ...[
                  const SizedBox(height: 7),
                  _buildSummaryRow(
                    label: 'Phí bảo vệ người mua',
                    value: VndFormatter.format(protectionFee),
                  ),
                ],
                if (discountAmount > 0) ...[
                  const SizedBox(height: 7),
                  _buildSummaryRow(
                    label: vm.appliedVoucherCode != null
                        ? 'Ưu đãi của izithrift (${vm.appliedVoucherCode})'
                        : 'Ưu đãi của izithrift',
                    value: '-${VndFormatter.format(discountAmount)}',
                    valueColor: AppColors.primary,
                    isValueBold: true,
                  ),
                ],
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 9),
                  child: Divider(
                    height: 1,
                    thickness: 1,
                    color: _thinDividerColor,
                  ),
                ),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text(
                      'Tổng thanh toán',
                      style: TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w800,
                        color: AppColors.textCharcoal,
                      ),
                    ),
                    Text(
                      VndFormatter.format(grandTotal),
                      style: AppTypography.priceLarge.copyWith(
                        color: AppColors.accent,
                        fontSize: 16.5,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildSummaryRow({
    required String label,
    required String value,
    Color? valueColor,
    bool isValueBold = false,
  }) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Expanded(
          child: Text(
            label,
            style: AppTypography.bodySmall.copyWith(
              fontSize: 12.5,
              color: AppColors.textMuted,
              fontWeight: FontWeight.w500,
            ),
          ),
        ),
        const SizedBox(width: 12),
        Text(
          value,
          style: AppTypography.bodySmall.copyWith(
            fontSize: 12.5,
            color: valueColor ?? AppColors.textCharcoal,
            fontWeight: isValueBold ? FontWeight.w800 : FontWeight.w600,
          ),
        ),
      ],
    );
  }

  /// Slim radio tile used for Shipping and Payment options to save vertical height.
  Widget _buildCompactRadioTile({
    required Key optionKey,
    IconData? leadingIcon,
    required String title,
    String? subtitle,
    String? trailingText,
    required bool isSelected,
    required VoidCallback onTap,
  }) {
    return Material(
      color: isSelected ? AppColors.primarySoft : _shopeeCanvasBg,
      borderRadius: BorderRadius.circular(8),
      child: InkWell(
        key: optionKey,
        borderRadius: BorderRadius.circular(8),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(8),
            border: Border.all(
              color: isSelected ? AppColors.primary : _thinDividerColor,
              width: isSelected ? 1.2 : 1.0,
            ),
          ),
          child: Row(
            children: [
              Icon(
                isSelected
                    ? Icons.radio_button_checked_rounded
                    : Icons.radio_button_unchecked_rounded,
                size: 18,
                color: isSelected ? AppColors.primary : AppColors.textMuted,
              ),
              const SizedBox(width: 8),
              if (leadingIcon != null) ...[
                Icon(
                  leadingIcon,
                  size: 17,
                  color: isSelected ? AppColors.primary : AppColors.textMuted,
                ),
                const SizedBox(width: 8),
              ],
              Expanded(
                child: subtitle != null
                    ? Row(
                        children: [
                          Text(
                            title,
                            style: AppTypography.bodySmall.copyWith(
                              fontSize: 13,
                              fontWeight: FontWeight.w700,
                              color: AppColors.textCharcoal,
                            ),
                          ),
                          const SizedBox(width: 6),
                          Expanded(
                            child: Text(
                              '• $subtitle',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppTypography.caption.copyWith(
                                fontSize: 11.5,
                                color: AppColors.textMuted,
                              ),
                            ),
                          ),
                        ],
                      )
                    : Text(
                        title,
                        style: AppTypography.bodySmall.copyWith(
                          fontSize: 13,
                          fontWeight: FontWeight.w700,
                          color: AppColors.textCharcoal,
                        ),
                      ),
              ),
              if (trailingText != null) ...[
                const SizedBox(width: 8),
                Text(
                  trailingText,
                  style: AppTypography.bodySmall.copyWith(
                    fontSize: 13,
                    fontWeight: FontWeight.w800,
                    color: isSelected
                        ? AppColors.primary
                        : AppColors.textCharcoal,
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  // ===========================================================================
  // STICKY BOTTOM BAR & ORDER SUBMISSION FLOW
  // ===========================================================================

  Widget _buildBottomActionBar(
    CheckoutPreviewModel preview,
    CheckoutViewModel vm,
  ) {
    final bool hasValidCheckout =
        preview.orderGroups.isNotEmpty &&
        preview.itemsCount > 0 &&
        preview.orderGroups.any((group) => group.items.isNotEmpty);
    final bool isSubmitting = _isPlaceOrderLocked || vm.isSubmittingOrder;

    return Container(
      padding: const EdgeInsets.fromLTRB(14, 10, 14, 10),
      decoration: const BoxDecoration(
        color: AppColors.surfaceCard,
        border: Border(top: BorderSide(color: _thinDividerColor)),
      ),
      child: SafeArea(
        top: false,
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          children: [
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'Tổng thanh toán',
                    style: TextStyle(
                      fontSize: 11.5,
                      color: AppColors.textMuted,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const SizedBox(height: 1),
                  Text(
                    VndFormatter.format(vm.effectiveGrandTotal),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppTypography.priceLarge.copyWith(
                      color: AppColors.accent,
                      fontSize: 18,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 12),
            SizedBox(
              height: 44,
              child: ElevatedButton(
                key: const Key('btn_place_order'),
                onPressed: isSubmitting || !hasValidCheckout
                    ? null
                    : () => _handlePlaceOrder(vm),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.accent,
                  foregroundColor: Colors.white,
                  disabledBackgroundColor:
                      AppColors.accent.withValues(alpha: 0.45),
                  padding: const EdgeInsets.symmetric(horizontal: 26),
                  elevation: 0,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(10),
                  ),
                ),
                child: isSubmitting
                    ? const SizedBox(
                        width: 19,
                        height: 19,
                        child: CircularProgressIndicator(
                          color: Colors.white,
                          strokeWidth: 2.2,
                        ),
                      )
                    : const Text(
                        'Đặt hàng',
                        style: TextStyle(
                          fontWeight: FontWeight.w800,
                          fontSize: 14.5,
                        ),
                      ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _handlePlaceOrder(CheckoutViewModel vm) async {
    if (_isPlaceOrderLocked || vm.isSubmittingOrder) return;

    if (vm.selectedAddress == null || vm.selectedAddress!.id <= 0) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            backgroundColor: AppColors.accent,
            content: Text('Vui lòng thêm hoặc chọn địa chỉ nhận hàng.'),
          ),
        );
      await _openAddressBottomSheet(vm, startWithAddForm: true);
      return;
    }

    setState(() => _isPlaceOrderLocked = true);
    try {
      final selectedMethod = vm.selectedPaymentMethod;
      final session = await vm.placeOrder();
      if (!mounted) return;

      if (session != null && (session.isCod || vm.isCodSelected)) {
        InventoryRefreshHelper.refreshAll(
          ref,
          context,
          productId: widget.productId,
        );
        unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));

        final bool isMultiOrderCod = session.orderCount > 1;
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              backgroundColor: AppColors.primary,
              showCloseIcon: true,
              closeIconColor: Colors.white,
              content: Text(
                isMultiOrderCod
                    ? 'Đặt hàng thành công ${session.orderCount} đơn hàng COD!'
                    : 'Đặt hàng thành công! Đơn hàng COD đã được chuyển sang Chuẩn bị hàng.',
              ),
              duration: const Duration(seconds: 3),
            ),
          );

        if (isMultiOrderCod) {
          context.go(AppRoutes.myPurchasesPath('PREPARING'));
        } else if (session.orderId > 0) {
          context.pushReplacement(AppRoutes.orderDetailPath(session.orderId));
        } else {
          context.go(AppRoutes.myPurchasesPath('PREPARING'));
        }
      } else if (session != null &&
          selectedMethod == CheckoutViewModel.paymentMethodVnPay) {
        InventoryRefreshHelper.refreshAll(
          ref,
          context,
          productId: widget.productId,
        );
        unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));

        await _launchVnPayCheckout(session);
      } else if (session != null && session.paymentId > 0) {
        InventoryRefreshHelper.refreshAll(
          ref,
          context,
          productId: widget.productId,
        );
        unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));

        await _showQuickPaymentBottomSheet(
          vm: vm,
          session: session,
          paymentMethod: selectedMethod,
        );
      } else if (vm.isOutOfStockConflict) {
        final shouldRefresh = await _showOutOfStockConflictDialog(vm);
        if (shouldRefresh == true && mounted) {
          await _refreshUpstreamAndReturn();
        }
      } else {
        final errText = vm.errorMessage ??
            'Không thể đặt hàng lúc này. Vui lòng thử lại.';
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              backgroundColor: AppColors.statusDanger,
              content: Text(errText),
            ),
          );
      }
    } finally {
      if (mounted) {
        setState(() => _isPlaceOrderLocked = false);
      }
    }
  }

  /// Redirects directly to the VNPay gateway URL returned by the order creation API.
  Future<void> _launchVnPayCheckout(PaymentSessionModel session) async {
    final rawUrl = session.paymentUrl?.trim();
    final uri = (rawUrl != null && rawUrl.isNotEmpty)
        ? Uri.tryParse(rawUrl)
        : null;

    if (uri == null || (uri.scheme != 'http' && uri.scheme != 'https')) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            backgroundColor: AppColors.statusDanger,
            content: Text(
              'Không nhận được liên kết thanh toán VNPay từ máy chủ. Vui lòng thử lại sau.',
            ),
          ),
        );
      return;
    }

    final launched = await launchUrl(
      uri,
      mode: kIsWeb
          ? LaunchMode.platformDefault
          : LaunchMode.externalApplication,
      webOnlyWindowName: kIsWeb ? '_self' : null,
    );

    if (!launched && mounted) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          const SnackBar(
            backgroundColor: AppColors.statusDanger,
            content: Text(
              'Không thể mở trang thanh toán VNPay. Vui lòng thử lại.',
            ),
          ),
        );
    }
  }

  /// Quick payment BottomSheet for VN-Pay & Bank Transfer right on CheckoutScreen.
  Future<void> _showQuickPaymentBottomSheet({
    required CheckoutViewModel vm,
    required PaymentSessionModel session,
    required String paymentMethod,
  }) async {
    final isVnPay = paymentMethod == CheckoutViewModel.paymentMethodVnPay;
    final methodLabel = isVnPay ? 'VN-Pay' : 'Chuyển khoản Ngân hàng';
    final qrPayload =
        'IZITHRIFT_${isVnPay ? "VNPAY" : "BANK"}|ORDER:${session.orderCode}|PAY:${session.paymentCode}|AMT:${session.amount.toStringAsFixed(0)}';

    final confirmedSession = await showModalBottomSheet<PaymentSessionModel?>(
      context: context,
      isScrollControlled: true,
      isDismissible: true,
      enableDrag: true,
      backgroundColor: AppColors.surfaceCard,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (sheetContext) {
        bool isConfirming = false;
        String? sheetError;

        return StatefulBuilder(
          builder: (ctx, setSheetState) {
            return SafeArea(
              top: false,
              child: Padding(
                padding: EdgeInsets.fromLTRB(
                  20,
                  16,
                  20,
                  20 + MediaQuery.of(ctx).viewInsets.bottom,
                ),
                child: SingleChildScrollView(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Center(
                        child: Container(
                          width: 40,
                          height: 4,
                          decoration: BoxDecoration(
                            color: AppColors.borderWarm,
                            borderRadius: BorderRadius.circular(2),
                          ),
                        ),
                      ),
                      const SizedBox(height: 14),
                      Row(
                        children: [
                          Container(
                            width: 40,
                            height: 40,
                            decoration: const BoxDecoration(
                              color: AppColors.primarySoft,
                              shape: BoxShape.circle,
                            ),
                            child: Icon(
                              isVnPay
                                  ? Icons.qr_code_scanner_rounded
                                  : Icons.account_balance_rounded,
                              color: AppColors.primary,
                              size: 21,
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  'Thanh toán qua $methodLabel',
                                  style: AppTypography.headingSmall.copyWith(
                                    color: AppColors.textCharcoal,
                                    fontSize: 16.5,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                                Text(
                                  'Mã đơn: ${session.orderCode}',
                                  style: AppTypography.caption.copyWith(
                                    color: AppColors.textMuted,
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          IconButton(
                            key: const Key('btn_close_quick_payment'),
                            tooltip: 'Đóng',
                            onPressed: isConfirming
                                ? null
                                : () => Navigator.of(sheetContext).pop(null),
                            icon: const Icon(
                              Icons.close,
                              color: AppColors.textMuted,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 16),
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 14,
                          vertical: 12,
                        ),
                        decoration: BoxDecoration(
                          color: AppColors.canvasParchment,
                          borderRadius: DesignTokens.borderRadiusMd,
                          border: Border.all(color: AppColors.borderWarm),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Text(
                              'Số tiền thanh toán',
                              style: TextStyle(
                                color: AppColors.textMuted,
                                fontSize: 13,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                            Text(
                              VndFormatter.format(session.amount),
                              style: AppTypography.priceLarge.copyWith(
                                color: AppColors.accent,
                                fontSize: 18,
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                      Center(
                        child: Container(
                          padding: const EdgeInsets.all(14),
                          decoration: BoxDecoration(
                            color: Colors.white,
                            borderRadius: DesignTokens.borderRadiusLg,
                            border: Border.all(
                              color: AppColors.primary,
                              width: 1.8,
                            ),
                            boxShadow: DesignTokens.cardElevation,
                          ),
                          child: QrImageView(
                            key: const Key('quick_payment_qr_code'),
                            data: qrPayload,
                            version: QrVersions.auto,
                            size: 190,
                            backgroundColor: Colors.white,
                            errorCorrectionLevel: QrErrorCorrectLevel.M,
                          ),
                        ),
                      ),
                      const SizedBox(height: 12),
                      Center(
                        child: OutlinedButton.icon(
                          key: const Key('btn_copy_qr_code'),
                          onPressed: () {
                            Clipboard.setData(ClipboardData(text: qrPayload));
                            ScaffoldMessenger.of(context)
                              ..hideCurrentSnackBar()
                              ..showSnackBar(
                                const SnackBar(
                                  behavior: SnackBarBehavior.floating,
                                  content: Text('Đã sao chép mã QR thanh toán'),
                                  duration: Duration(seconds: 2),
                                ),
                              );
                          },
                          icon: const Icon(
                            Icons.copy_rounded,
                            size: 18,
                            color: Color(0xFF148F68),
                          ),
                          label: const Text(
                            'Sao chép mã QR',
                            style: TextStyle(
                              color: Color(0xFF148F68),
                              fontWeight: FontWeight.w700,
                              fontSize: 13.5,
                            ),
                          ),
                          style: OutlinedButton.styleFrom(
                            foregroundColor: const Color(0xFF148F68),
                            side: const BorderSide(
                              color: Color(0xFF148F68),
                              width: 1.3,
                            ),
                            padding: const EdgeInsets.symmetric(
                              horizontal: 18,
                              vertical: 10,
                            ),
                            shape: const StadiumBorder(),
                          ),
                        ),
                      ),
                      const SizedBox(height: 12),
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 10,
                        ),
                        decoration: BoxDecoration(
                          color: AppColors.primarySoft,
                          borderRadius: DesignTokens.borderRadiusMd,
                        ),
                        child: Row(
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    isVnPay
                                        ? 'Cổng VN-Pay QR (Mô phỏng)'
                                        : 'Nội dung chuyển khoản',
                                    style: AppTypography.caption.copyWith(
                                      color: AppColors.textMuted,
                                      fontSize: 11,
                                    ),
                                  ),
                                  const SizedBox(height: 2),
                                  Text(
                                    session.transferContent,
                                    style: AppTypography.bodySmall.copyWith(
                                      color: AppColors.primary,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            IconButton(
                              tooltip: 'Sao chép',
                              icon: const Icon(
                                Icons.copy_rounded,
                                size: 18,
                                color: AppColors.primary,
                              ),
                              onPressed: () {
                                Clipboard.setData(
                                  ClipboardData(text: session.transferContent),
                                );
                                ScaffoldMessenger.of(context).showSnackBar(
                                  const SnackBar(
                                    content: Text('Đã sao chép nội dung thanh toán.'),
                                    duration: Duration(seconds: 2),
                                  ),
                                );
                              },
                            ),
                          ],
                        ),
                      ),
                      if (sheetError != null) ...[
                        const SizedBox(height: 10),
                        Text(
                          sheetError!,
                          textAlign: TextAlign.center,
                          style: AppTypography.caption.copyWith(
                            color: AppColors.statusDanger,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                      const SizedBox(height: 18),
                      SizedBox(
                        height: 48,
                        child: ElevatedButton.icon(
                          key: const Key('btn_confirm_quick_payment'),
                          onPressed: isConfirming
                              ? null
                              : () async {
                                  setSheetState(() {
                                    isConfirming = true;
                                    sheetError = null;
                                  });
                                  final result = await vm.confirmQuickPayment(
                                    session.paymentId,
                                  );
                                  if (!ctx.mounted) return;
                                  if (result != null) {
                                    Navigator.of(sheetContext).pop(result);
                                  } else {
                                    setSheetState(() {
                                      isConfirming = false;
                                      sheetError = vm.errorMessage ??
                                          'Không thể xác nhận thanh toán. Vui lòng thử lại.';
                                    });
                                  }
                                },
                          icon: isConfirming
                              ? const SizedBox(
                                  width: 18,
                                  height: 18,
                                  child: CircularProgressIndicator(
                                    strokeWidth: 2,
                                    color: Colors.white,
                                  ),
                                )
                              : const Icon(Icons.check_circle_rounded, size: 20),
                          label: Text(
                            isConfirming
                                ? 'Đang xác nhận...'
                                : 'Xác nhận đã thanh toán',
                            style: const TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: 14.5,
                            ),
                          ),
                          style: ElevatedButton.styleFrom(
                            backgroundColor: AppColors.accent,
                            foregroundColor: Colors.white,
                            elevation: 0,
                            shape: const StadiumBorder(),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            );
          },
        );
      },
    );

    if (!mounted || confirmedSession == null) return;

    InventoryRefreshHelper.refreshAll(
      ref,
      context,
      productId: widget.productId,
    );
    unawaited(ref.read(cartViewModelProvider).loadCart(silent: true));

    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        const SnackBar(
          backgroundColor: AppColors.primary,
          content: Text(
            'Thanh toán thành công! Đơn hàng đã chuyển sang Chuẩn bị hàng.',
          ),
          duration: Duration(seconds: 3),
        ),
      );

    final targetOrderId = confirmedSession.orderId > 0
        ? confirmedSession.orderId
        : session.orderId;

    if (targetOrderId > 0) {
      context.pushReplacement(AppRoutes.orderDetailPath(targetOrderId));
    } else {
      context.go(AppRoutes.myPurchases);
    }
  }

  Future<bool?> _showOutOfStockConflictDialog(CheckoutViewModel vm) {
    final message = vm.outOfStockConflictMessage ??
        'Rất tiếc, sản phẩm này vừa có người khác mua mất!';

    return showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => AlertDialog(
        key: const Key('dialog_out_of_stock_conflict'),
        backgroundColor: AppColors.surfaceCard,
        shape: RoundedRectangleBorder(
          borderRadius: DesignTokens.borderRadiusBanner,
        ),
        title: Row(
          children: [
            Container(
              width: 36,
              height: 36,
              decoration: BoxDecoration(
                color: AppColors.accentSoft,
                shape: BoxShape.circle,
                border: Border.all(color: AppColors.priceCrimsonBorder),
              ),
              child: const Icon(
                Icons.inventory_2_outlined,
                color: AppColors.accent,
                size: 19,
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                'Sản phẩm vừa hết hàng',
                style: AppTypography.headingSmall.copyWith(
                  color: AppColors.textCharcoal,
                  fontSize: 16.5,
                ),
              ),
            ),
          ],
        ),
        content: Text(
          message,
          style: AppTypography.bodyMedium.copyWith(
            color: AppColors.textCharcoal,
            height: 1.45,
          ),
        ),
        actionsPadding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
        actions: [
          SizedBox(
            width: double.infinity,
            child: ElevatedButton(
              key: const Key('btn_out_of_stock_refresh'),
              onPressed: () => Navigator.of(dialogContext).pop(true),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.accent,
                foregroundColor: Colors.white,
                shape: const StadiumBorder(),
                padding: const EdgeInsets.symmetric(vertical: 12),
                elevation: 0,
              ),
              child: const Text(
                'Cập nhật lại',
                style: TextStyle(
                  fontWeight: FontWeight.w800,
                  fontSize: 14,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _refreshUpstreamAndReturn() async {
    final normalizedSource = widget.source.trim().toUpperCase();

    InventoryRefreshHelper.refreshAll(
      ref,
      context,
      productId: widget.productId,
      includeOrders: false,
    );

    if (normalizedSource == 'BUY_NOW' &&
        widget.productId != null &&
        widget.productId! > 0) {
      try {
        await ref
            .read(productDetailViewModelProvider)
            .loadProductDetail(widget.productId!);
      } catch (_) {}
    } else {
      try {
        await ref.read(cartViewModelProvider).loadCart(silent: true);
      } catch (_) {}
    }

    if (!mounted) return;
    final router = GoRouter.maybeOf(context);
    if (router != null && router.canPop()) {
      context.pop(_outOfStockRefreshedResult);
    } else {
      await Navigator.of(context).maybePop(_outOfStockRefreshedResult);
    }
  }
}

/// BottomSheet for selecting an existing shipping address or adding a new one right inside Checkout.
class _CheckoutAddressBottomSheet extends StatefulWidget {
  final AddressRepository addressRepository;
  final int? currentAddressId;
  final bool startWithAddForm;

  const _CheckoutAddressBottomSheet({
    required this.addressRepository,
    this.currentAddressId,
    this.startWithAddForm = false,
  });

  @override
  State<_CheckoutAddressBottomSheet> createState() =>
      _CheckoutAddressBottomSheetState();
}

class _CheckoutAddressBottomSheetState
    extends State<_CheckoutAddressBottomSheet> {
  final _formKey = GlobalKey<FormState>();
  final _nameController = TextEditingController();
  final _phoneController = TextEditingController();
  final _detailAddressController = TextEditingController();

  bool _isAddingNew = false;
  bool _isLoadingList = true;
  bool _isSaving = false;
  bool _setAsDefault = true;
  String? _errorMessage;
  List<UserAddressModel> _addresses = const [];

  @override
  void initState() {
    super.initState();
    _isAddingNew = widget.startWithAddForm;
    _loadAddresses();
  }

  @override
  void dispose() {
    _nameController.dispose();
    _phoneController.dispose();
    _detailAddressController.dispose();
    super.dispose();
  }

  Future<void> _loadAddresses() async {
    setState(() {
      _isLoadingList = true;
      _errorMessage = null;
    });
    try {
      final list = await widget.addressRepository.listAddresses();
      if (!mounted) return;
      setState(() {
        _addresses = list;
        _isLoadingList = false;
        if (list.isEmpty) {
          _isAddingNew = true;
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _isLoadingList = false;
        _errorMessage = _extractError(e);
      });
    }
  }

  String _extractError(Object e) {
    if (e is DioException) {
      if (e.error is ApiException) return (e.error as ApiException).message;
      final data = e.response?.data;
      if (data is Map && data['message'] != null) {
        return data['message'].toString();
      }
      return e.message ?? 'Không thể kết nối máy chủ.';
    }
    if (e is ApiException) return e.message;
    return 'Đã xảy ra lỗi. Vui lòng thử lại.';
  }

  String _truncate(String value, int maxLength) {
    final trimmed = value.trim();
    if (trimmed.length <= maxLength) return trimmed;
    return trimmed.substring(0, maxLength).trim();
  }

  /// Splits a single "Địa chỉ chi tiết" string into (street, districtWard, provinceCity)
  /// cleanly without fabricating fake text or duplicating segments.
  ({String street, String districtWard, String provinceCity}) _parseDetailAddress(
    String raw,
  ) {
    final segments = raw
        .split(',')
        .map((s) => s.trim())
        .where((s) => s.isNotEmpty)
        .toList();

    if (segments.length >= 3) {
      final province = _truncate(segments.last, 100);
      final street = _truncate(segments.first, 255);
      final middle = _truncate(
        segments.sublist(1, segments.length - 1).join(', '),
        100,
      );
      return (street: street, districtWard: middle, provinceCity: province);
    }

    if (segments.length == 2) {
      final street = _truncate(segments[0], 255);
      final area = _truncate(segments[1], 100);
      return (street: street, districtWard: area, provinceCity: area);
    }

    final single = _truncate(raw, 255);
    final shortSingle = _truncate(raw, 100);
    return (
      street: single,
      districtWard: shortSingle,
      provinceCity: shortSingle,
    );
  }

  Future<void> _submitNewAddress() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;

    final cleanPhone = _phoneController.text.replaceAll(RegExp(r'[\s\-\.]'), '');
    final parsed = _parseDetailAddress(_detailAddressController.text);

    setState(() {
      _isSaving = true;
      _errorMessage = null;
    });

    try {
      final created = await widget.addressRepository.createAddress(
        recipientName: _nameController.text.trim(),
        recipientPhone: cleanPhone,
        provinceCity: parsed.provinceCity,
        districtWard: parsed.districtWard,
        streetAddress: parsed.street,
        isDefault: _setAsDefault,
      );
      if (!mounted) return;
      Navigator.of(context).pop(created);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _isSaving = false;
        _errorMessage = _extractError(e);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final bottomInset = MediaQuery.of(context).viewInsets.bottom;

    return SafeArea(
      top: false,
      child: Padding(
        padding: EdgeInsets.fromLTRB(20, 14, 20, 16 + bottomInset),
        child: ConstrainedBox(
          constraints: BoxConstraints(
            maxHeight: MediaQuery.of(context).size.height * 0.78,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Center(
                child: Container(
                  width: 40,
                  height: 4,
                  decoration: BoxDecoration(
                    color: AppColors.borderWarm,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
              ),
              const SizedBox(height: 14),
              Row(
                children: [
                  if (_isAddingNew && _addresses.isNotEmpty)
                    IconButton(
                      padding: EdgeInsets.zero,
                      constraints: const BoxConstraints(
                        minWidth: 32,
                        minHeight: 32,
                      ),
                      icon: const Icon(
                        Icons.arrow_back_rounded,
                        color: AppColors.textCharcoal,
                        size: 20,
                      ),
                      onPressed: () => setState(() {
                        _isAddingNew = false;
                        _errorMessage = null;
                      }),
                    ),
                  Expanded(
                    child: Text(
                      _isAddingNew ? 'Thêm địa chỉ mới' : 'Chọn địa chỉ nhận hàng',
                      style: AppTypography.headingSmall.copyWith(
                        color: AppColors.textCharcoal,
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  IconButton(
                    icon: const Icon(
                      Icons.close_rounded,
                      color: AppColors.textMuted,
                    ),
                    onPressed: () => Navigator.of(context).pop(),
                  ),
                ],
              ),
              const Divider(height: 16, color: AppColors.borderSubtle),
              if (_errorMessage != null) ...[
                Container(
                  margin: const EdgeInsets.only(bottom: 12),
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: AppColors.accentSoft,
                    borderRadius: DesignTokens.borderRadiusMd,
                    border: Border.all(color: AppColors.priceCrimsonBorder),
                  ),
                  child: Text(
                    _errorMessage!,
                    style: AppTypography.caption.copyWith(
                      color: AppColors.statusDanger,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
              ],
              if (_isAddingNew)
                Flexible(child: _buildAddAddressForm())
              else
                Flexible(child: _buildSavedAddressList()),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildSavedAddressList() {
    if (_isLoadingList) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: 36),
        child: Center(
          child: CircularProgressIndicator(color: AppColors.primary),
        ),
      );
    }

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Flexible(
          child: ListView.separated(
            shrinkWrap: true,
            itemCount: _addresses.length,
            separatorBuilder: (_, _) => const SizedBox(height: 10),
            itemBuilder: (_, index) {
              final addr = _addresses[index];
              final isSelected = addr.id == widget.currentAddressId;

              return Material(
                color: isSelected
                    ? AppColors.primarySoft
                    : AppColors.canvasParchment,
                borderRadius: DesignTokens.borderRadiusMd,
                child: InkWell(
                  borderRadius: DesignTokens.borderRadiusMd,
                  onTap: () => Navigator.of(context).pop(addr),
                  child: Container(
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      borderRadius: DesignTokens.borderRadiusMd,
                      border: Border.all(
                        color: isSelected
                            ? AppColors.primary
                            : AppColors.borderWarm,
                        width: isSelected ? 1.5 : 1.0,
                      ),
                    ),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Padding(
                          padding: const EdgeInsets.only(top: 2),
                          child: Icon(
                            isSelected
                                ? Icons.radio_button_checked_rounded
                                : Icons.radio_button_unchecked_rounded,
                            color: isSelected
                                ? AppColors.primary
                                : AppColors.textMuted,
                            size: 20,
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Wrap(
                                spacing: 8,
                                runSpacing: 4,
                                crossAxisAlignment: WrapCrossAlignment.center,
                                children: [
                                  Text(
                                    addr.recipientName,
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w800,
                                      fontSize: 14,
                                      color: AppColors.textCharcoal,
                                    ),
                                  ),
                                  Text(
                                    addr.recipientPhone,
                                    style: AppTypography.caption.copyWith(
                                      color: AppColors.textMuted,
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                  if (addr.isDefault)
                                    Container(
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 7,
                                        vertical: 2,
                                      ),
                                      decoration: BoxDecoration(
                                        color: AppColors.primarySoft,
                                        borderRadius:
                                            DesignTokens.borderRadiusFull,
                                      ),
                                      child: const Text(
                                        'Mặc định',
                                        style: TextStyle(
                                          color: AppColors.primary,
                                          fontSize: 10,
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                    ),
                                ],
                              ),
                              const SizedBox(height: 5),
                              Text(
                                addr.fullAddress,
                                style: AppTypography.bodySmall.copyWith(
                                  color: AppColors.textCharcoal,
                                  height: 1.4,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              );
            },
          ),
        ),
        const SizedBox(height: 14),
        SizedBox(
          height: 46,
          child: OutlinedButton.icon(
            key: const Key('btn_switch_to_add_address'),
            onPressed: () => setState(() {
              _isAddingNew = true;
              _errorMessage = null;
            }),
            icon: const Icon(Icons.add_location_alt_outlined, size: 19),
            label: const Text(
              'Thêm địa chỉ mới',
              style: TextStyle(fontWeight: FontWeight.w800, fontSize: 14),
            ),
            style: OutlinedButton.styleFrom(
              foregroundColor: AppColors.primary,
              side: const BorderSide(color: AppColors.primary, width: 1.3),
              shape: const StadiumBorder(),
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildAddAddressForm() {
    return SingleChildScrollView(
      child: Form(
        key: _formKey,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            TextFormField(
              key: const Key('input_new_address_name'),
              controller: _nameController,
              textCapitalization: TextCapitalization.words,
              decoration: _inputDecoration(
                label: 'Họ và tên người nhận',
                hint: 'VD: Nguyễn Văn A',
              ),
              validator: (val) {
                final v = val?.trim() ?? '';
                if (v.length < 2) return 'Vui lòng nhập họ tên hợp lệ.';
                return null;
              },
            ),
            const SizedBox(height: 12),
            TextFormField(
              key: const Key('input_new_address_phone'),
              controller: _phoneController,
              keyboardType: TextInputType.phone,
              decoration: _inputDecoration(
                label: 'Số điện thoại',
                hint: 'VD: 0901234567',
              ),
              validator: (val) {
                final clean =
                    (val ?? '').replaceAll(RegExp(r'[\s\-\.]'), '').trim();
                if (!RegExp(r'^[0-9]{10,11}$').hasMatch(clean)) {
                  return 'Số điện thoại phải gồm 10–11 chữ số.';
                }
                return null;
              },
            ),
            const SizedBox(height: 12),
            TextFormField(
              key: const Key('input_new_address_detail'),
              controller: _detailAddressController,
              maxLines: 2,
              minLines: 2,
              decoration: _inputDecoration(
                label: 'Địa chỉ chi tiết',
                hint: 'Số nhà, tên đường, Phường/Xã, Quận/Huyện, Tỉnh/TP',
              ),
              validator: (val) {
                final v = val?.trim() ?? '';
                if (v.length < 5) {
                  return 'Vui lòng nhập địa chỉ nhận hàng chi tiết.';
                }
                return null;
              },
            ),
            const SizedBox(height: 8),
            CheckboxListTile(
              value: _setAsDefault,
              onChanged: (val) => setState(() => _setAsDefault = val ?? true),
              contentPadding: EdgeInsets.zero,
              controlAffinity: ListTileControlAffinity.leading,
              activeColor: AppColors.primary,
              dense: true,
              title: const Text(
                'Đặt làm địa chỉ mặc định',
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  color: AppColors.textCharcoal,
                ),
              ),
            ),
            const SizedBox(height: 12),
            SizedBox(
              height: 48,
              child: ElevatedButton(
                key: const Key('btn_save_new_address'),
                onPressed: _isSaving ? null : _submitNewAddress,
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.accent,
                  foregroundColor: Colors.white,
                  elevation: 0,
                  shape: const StadiumBorder(),
                ),
                child: _isSaving
                    ? const SizedBox(
                        width: 20,
                        height: 20,
                        child: CircularProgressIndicator(
                          strokeWidth: 2.2,
                          color: Colors.white,
                        ),
                      )
                    : const Text(
                        'Lưu và áp dụng địa chỉ',
                        style: TextStyle(
                          fontWeight: FontWeight.w800,
                          fontSize: 14.5,
                        ),
                      ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  InputDecoration _inputDecoration({
    required String label,
    required String hint,
  }) {
    return InputDecoration(
      labelText: label,
      hintText: hint,
      labelStyle: const TextStyle(
        color: AppColors.textMuted,
        fontSize: 13,
        fontWeight: FontWeight.w600,
      ),
      hintStyle: const TextStyle(color: AppColors.textMuted, fontSize: 12.5),
      filled: true,
      fillColor: AppColors.canvasParchment,
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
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
        borderSide: const BorderSide(color: AppColors.primary, width: 1.5),
      ),
    );
  }
}
